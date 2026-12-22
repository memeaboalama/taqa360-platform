<?php

namespace App\Domain\MarketPlace\Services;

use App\Domain\MarketPlace\Models\CollectionSetting;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Models\OrderSettlement;
use App\Domain\MarketPlace\Models\PaymentCorrectionRequest;
use Domain\AppBase\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class FinancialMovementCorrectionWorkflow
{
    public function preview(int $orderId, string $movementType, int $movementId, ?string $correctedAmount = null): array
    {
        $order = MerchantOrder::query()->findOrFail($orderId);
        $origin = $this->resolveOrigin($order, $movementType, $movementId);
        $currentAmount = $this->effectiveAmount($movementType, $movementId, $origin['amount']);
        $newAmount = $correctedAmount === null || trim($correctedAmount) === ''
            ? $currentAmount
            : $this->validatedAmount($correctedAmount);

        if ($movementType === 'collection') {
            $due = $this->orderDue($order);
            $currentCollected = $this->effectiveCollectedAmount($order);
            $customerDueBefore = max($due - $currentCollected, 0);
            $customerDueAfter = max($due - ($currentCollected + $newAmount - $currentAmount), 0);
            if ($origin['settlement_id'] && MerchantOrder::isCashOnDeliveryMethod($order->payment_method)) {
                $custodyBefore = app(DriverCustodyLedger::class)
                    ->balanceForOrder($order->id, (int) $origin['driver_id']);
                $balanceBefore = $custodyBefore;
                $balanceAfter = $custodyBefore + $newAmount - $currentAmount;
                $balanceLabel = 'driver_custody';
            } else {
                $balanceBefore = $customerDueBefore;
                $balanceAfter = $customerDueAfter;
                $balanceLabel = 'customer_due';
            }
        } else {
            $balanceBefore = app(DriverCustodyLedger::class)
                ->balanceForOrder($order->id, (int) $origin['model']->driver_id);
            $balanceAfter = $balanceBefore + $currentAmount - $newAmount;
            $balanceLabel = 'driver_custody';
            $customerDueBefore = null;
            $customerDueAfter = null;
        }

        return [
            'movement_type' => $movementType,
            'movement_id' => $movementId,
            'original_amount' => round($currentAmount, 2),
            'corrected_amount' => round($newAmount, 2),
            'adjustment_amount' => round($newAmount - $currentAmount, 2),
            'balance_label' => $balanceLabel,
            'balance_before' => round($balanceBefore, 2),
            'balance_after' => round($balanceAfter, 2),
            'customer_due_before' => isset($customerDueBefore) ? round($customerDueBefore, 2) : null,
            'customer_due_after' => isset($customerDueAfter) ? round($customerDueAfter, 2) : null,
            'settlement_id' => $origin['settlement_id'],
        ];
    }

    public function request(
        int $orderId,
        string $movementType,
        int $movementId,
        string $correctedAmount,
        string $reason,
        Model $admin
    ): PaymentCorrectionRequest {
        $this->authorizeCorrection();
        $validated = Validator::make(
            ['correctedAmount' => $correctedAmount, 'reason' => $reason],
            [
                'correctedAmount' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
                'reason' => ['required', 'string', 'max:1000'],
            ]
        )->validate();
        $validated['reason'] = trim($validated['reason']);
        if ($validated['reason'] === '') {
            throw ValidationException::withMessages([
                'reason' => 'سبب التصحيح مطلوب.',
            ]);
        }

        return DB::transaction(function () use ($orderId, $movementType, $movementId, $validated, $admin) {
            $order = MerchantOrder::query()->lockForUpdate()->findOrFail($orderId);
            $origin = $this->resolveOrigin($order, $movementType, $movementId, true);
            $originalAmount = $this->effectiveAmount($movementType, $movementId, $origin['amount']);
            $correctedAmount = $this->validatedAmount((string) $validated['correctedAmount']);
            $this->checkRefundCoverage($order, $movementType, $origin, $correctedAmount);

            if ($this->toMinor($originalAmount) === $this->toMinor($correctedAmount)) {
                throw ValidationException::withMessages([
                    'correctedAmount' => 'القيمة المصححة مطابقة للقيمة الحالية.',
                ]);
            }

            $hasPendingRequest = PaymentCorrectionRequest::query()
                ->where('movement_type', $movementType)
                ->where('movement_id', $movementId)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->exists();
            if ($hasPendingRequest) {
                throw ValidationException::withMessages([
                    'correction' => 'يوجد طلب تصحيح قيد المراجعة لهذه الحركة.',
                ]);
            }

            return PaymentCorrectionRequest::query()->create([
                'order_id' => $order->id,
                'movement_type' => $movementType,
                'movement_id' => $movementId,
                'reason' => trim($validated['reason']),
                'requested_by' => $admin->getKey(),
                'status' => 'pending',
                'original_amount' => $originalAmount,
                'corrected_amount' => $correctedAmount,
                'settlement_id' => $origin['settlement_id'],
            ]);
        });
    }

    public function approve(int $requestId, Model $admin): PaymentCorrectionRequest
    {
        $this->authorizeCorrection();

        return DB::transaction(function () use ($requestId, $admin) {
            $request = PaymentCorrectionRequest::query()->lockForUpdate()->findOrFail($requestId);
            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'correction' => 'لا يمكن اعتماد هذا الطلب في حالته الحالية.',
                ]);
            }
            if ($request->original_amount === null
                || $request->corrected_amount === null
                || trim((string) $request->reason) === '') {
                throw ValidationException::withMessages([
                    'correction' => 'بيانات طلب التصحيح غير مكتملة؛ ألغِ الطلب وقدّم طلبًا جديدًا.',
                ]);
            }

            $order = MerchantOrder::query()->lockForUpdate()->findOrFail($request->order_id);
            $origin = $this->resolveOrigin($order, $request->movement_type, (int) $request->movement_id, true);
            $currentAmount = $this->effectiveAmount(
                $request->movement_type,
                (int) $request->movement_id,
                $origin['amount']
            );
            if ($this->toMinor($currentAmount) !== $this->toMinor((float) $request->original_amount)) {
                throw ValidationException::withMessages([
                    'correction' => 'تغيرت قيمة الحركة منذ تقديم الطلب؛ ألغِ الطلب وقدّم تصحيحًا بالقيمة الحالية.',
                ]);
            }

            $correctedAmount = (float) $request->corrected_amount;
            $this->checkRefundCoverage($order, $request->movement_type, $origin, $correctedAmount);
            $request->update([
                'status' => 'approved',
                'adjustment_amount' => round($correctedAmount - $currentAmount, 2),
                'settlement_id' => $origin['settlement_id'],
                'approved_by' => $admin->getKey(),
                'approved_at' => now(),
            ]);

            return $request->fresh(['requestedBy', 'approvedBy', 'settlement']);
        });
    }

    public function cancel(int $requestId, Model $admin): PaymentCorrectionRequest
    {
        $this->authorizeCorrection();

        $request = DB::transaction(function () use ($requestId, $admin) {
            $request = PaymentCorrectionRequest::query()->lockForUpdate()->findOrFail($requestId);
            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'correction' => 'لا يمكن إلغاء هذا الطلب في حالته الحالية.',
                ]);
            }

            $request->update([
                'status' => 'cancelled',
                'cancelled_by' => $admin->getKey(),
                'cancelled_at' => now(),
            ]);

            return $request;
        });

        return $request->fresh(['requestedBy', 'cancelledBy', 'settlement']);
    }

    private function resolveOrigin(
        MerchantOrder $order,
        string $movementType,
        int $movementId,
        bool $lock = false
    ): array {
        if ($movementType === 'collection') {
            $query = Payment::query()
                ->where('payable_id', $order->id)
                ->whereIn('payable_type', [
                    $order->getMorphClass(),
                    MerchantOrder::class,
                    'App\\Domain\\MarketPlace\\Models\\MerchantOrder',
                ])
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('payments as duplicate')
                        ->whereColumn('duplicate.payable_id', 'payments.payable_id')
                        ->whereColumn('duplicate.payable_type', 'payments.payable_type')
                        ->whereColumn('duplicate.payment_id', 'payments.payment_id')
                        ->whereColumn('duplicate.id', '>', 'payments.id')
                        ->whereIn('duplicate.status', ['paid', 'success']);
                })
                ->whereKey($movementId)
                ->whereIn('status', ['paid', 'success']);
            if ($lock) {
                $query->lockForUpdate();
            }
            $payment = $query->firstOrFail();
            if (!OrderPaymentLedger::isConfirmedPayment($order, $payment)) {
                throw ValidationException::withMessages([
                    'correction' => 'لا يمكن تصحيح حركة غير مؤكدة التحصيل.',
                ]);
            }

            $settlementId = $payment->settlement_id
                ?: OrderSettlement::query()
                    ->where('order_id', $order->id)
                    ->where('status', 'approved')
                    ->latest('id')
                    ->value('id');

            return [
                'model' => $payment,
                'amount' => round((float) ($payment->captured ?: $payment->amount) / 100, 2),
                'settlement_id' => $settlementId ? (int) $settlementId : null,
                'driver_id' => $settlementId
                    ? (int) (OrderSettlement::query()->whereKey($settlementId)->value('driver_id') ?: $order->driver_id)
                    : (int) $order->driver_id,
            ];
        }

        if ($movementType === 'settlement') {
            $query = OrderSettlement::query()
                ->where('order_id', $order->id)
                ->where('status', 'approved')
                ->whereNotNull('driver_id')
                ->whereKey($movementId);
            if ($lock) {
                $query->lockForUpdate();
            }
            $settlement = $query->firstOrFail();

            return [
                'model' => $settlement,
                'amount' => (float) $settlement->amount,
                'settlement_id' => $settlement->id,
                'driver_id' => (int) $settlement->driver_id,
            ];
        }

        throw ValidationException::withMessages([
            'correction' => 'نوع الحركة غير قابل للتصحيح من هذا النموذج.',
        ]);
    }

    private function checkRefundCoverage(MerchantOrder $order, string $type, array $origin, float $amount): void
    {
        if ($type !== 'collection') {
            return;
        }

        $refunds = app(RefundExecutionWorkflow::class)->availableForCollection($order, $origin['model']);
        if ($this->toMinor($amount) < $this->toMinor($refunds['refunded_amount'] + $refunds['pending_amount'])) {
            throw ValidationException::withMessages([
                'correctedAmount' => 'لا يمكن تخفيض التحصيل عن مجموع الاستردادات المنفذة والمحجوزة.',
            ]);
        }
    }

    private function effectiveAmount(string $movementType, int $movementId, float $baseAmount): float
    {
        $adjustment = (float) PaymentCorrectionRequest::query()
            ->where('movement_type', $movementType)
            ->where('movement_id', $movementId)
            ->where('status', 'approved')
            ->sum('adjustment_amount');

        return round($baseAmount + $adjustment, 2);
    }

    private function effectiveCollectedAmount(MerchantOrder $order): float
    {
        $payments = Payment::query()
            ->where('payable_id', $order->id)
            ->whereIn('payable_type', [
                $order->getMorphClass(),
                MerchantOrder::class,
                'App\\Domain\\MarketPlace\\Models\\MerchantOrder',
            ])
            ->whereIn('status', ['paid', 'success'])
            ->get()
            ->filter(fn (Payment $payment): bool => OrderPaymentLedger::isConfirmedPayment($order, $payment));
        $payments = $payments->groupBy('payment_id')
            ->map(fn ($records) => $records->last())
            ->values();

        $baseAmount = $payments->sum(
            fn (Payment $payment): float => round((float) ($payment->captured ?: $payment->amount) / 100, 2)
        );
        $adjustments = (float) PaymentCorrectionRequest::query()
            ->where('order_id', $order->id)
            ->where('movement_type', 'collection')
            ->where('status', 'approved')
            ->sum('adjustment_amount');

        return round($baseAmount + $adjustments, 2);
    }

    private function orderDue(MerchantOrder $order): float
    {
        return round((float) ($order->total_after_discount > 0
            ? $order->total_after_discount
            : $order->total_after_vat), 2);
    }

    private function validatedAmount(string $value): float
    {
        $validated = Validator::make(
            ['amount' => $value],
            ['amount' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'regex:/^\d+(\.\d{1,2})?$/']]
        )->validate();

        return round((float) $validated['amount'], 2);
    }

    private function toMinor(float $amount): int
    {
        return (int) round($amount * 100);
    }

    private function authorizeCorrection(): void
    {
        abort_unless(CollectionSetting::adminCan('correct'), 403);
    }
}
