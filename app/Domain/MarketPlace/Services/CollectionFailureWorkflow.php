<?php

namespace App\Domain\MarketPlace\Services;

use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Domain\MarketPlace\Models\DriverCollectionFailureReport;
use App\Domain\MarketPlace\Models\DriverCollectionFailureReportHistory;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Application\Marketplace\Enums\MerchantOrderHistoryStatuses;
use App\Domain\MarketPlace\Actions\Api\Order\LogOrderHistoryAction;
use App\Domain\Notification\Notifications\OrderDeliveryIssue;
use Domain\MarketPlace\Models\Item;
use Domain\AppBase\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CollectionFailureWorkflow
{
    public const OPEN_STATUSES = ['open', 'retry_requested', 'return_requested', 'driver_returned'];
    public const REASONS = ['payment_refused', 'insufficient_amount', 'unable_to_contact', 'other'];
    public const DELIVERY_REASONS = ['customer_unavailable', 'address_issue', 'customer_refused', 'other'];

    public function report(int $orderId, int $driverId, string $reason, ?string $driverNote, Model $driver): DriverCollectionFailureReport
    {
        $report = DB::transaction(function () use ($orderId, $driverId, $reason, $driverNote, $driver): DriverCollectionFailureReport {
            $driverNote = trim((string) $driverNote);
            $order = MerchantOrder::query()
                ->whereKey($orderId)
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->firstOrFail();
            $this->assertOrderCanBeReported($order);
            if (!in_array($reason, self::REASONS, true)) {
                throw ValidationException::withMessages([
                    'collectionFailureReason' => 'اختر سببًا صحيحًا لتعذر التحصيل.',
                ]);
            }
            if ($reason === 'other' && $driverNote === '') {
                throw ValidationException::withMessages([
                    'collectionFailureNote' => 'أدخل ملاحظة عند اختيار سبب آخر.',
                ]);
            }
            if ($order->collectionFailureReports()->where('status', 'return_completed')->exists()) {
                throw ValidationException::withMessages([
                    'collectionFailure' => 'تم توثيق إرجاع الطلب ولا يمكن فتح بلاغ تحصيل جديد له.',
                ]);
            }

            if (DriverCollectionFailureReport::query()
                ->where('order_id', $orderId)
                ->whereIn('status', self::OPEN_STATUSES)
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages([
                    'collectionFailure' => 'يوجد بلاغ تحصيل مفتوح لهذا الطلب.',
                ]);
            }

            $report = DriverCollectionFailureReport::create([
                'order_id' => $order->id,
                'driver_id' => $driverId,
                'failure_type' => 'collection',
                'reason' => $reason,
                'driver_note' => $driverNote !== '' ? $driverNote : null,
                'status' => 'open',
            ]);
            if (!self::canTransition(null, 'open')) {
                throw ValidationException::withMessages(['report' => 'لا يمكن إنشاء البلاغ في حالته الحالية.']);
            }
            $this->record($report, $driver, 'reported', null, 'open', $driverNote);

            return $report;
        });

        $this->notifyFailureParticipants($report, 'reported');

        return $report;
    }

    public function reportDeliveryFailure(
        int $orderId,
        int $driverId,
        string $reason,
        ?string $driverNote,
        Model $driver
    ): DriverCollectionFailureReport {
        $report = DB::transaction(function () use ($orderId, $driverId, $reason, $driverNote, $driver): DriverCollectionFailureReport {
            $order = MerchantOrder::query()
                ->whereKey($orderId)
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->firstOrFail();
            $status = $order->status instanceof MerchantOrderStatuses
                ? $order->status
                : MerchantOrderStatuses::tryFrom((string) $order->status);

            if ($status !== MerchantOrderStatuses::ON_WAY) {
                throw ValidationException::withMessages([
                    'deliveryFailure' => 'يقبل بلاغ تعذر التسليم للطلب الذي بدأ توصيله فقط.',
                ]);
            }
            if (!in_array($reason, self::DELIVERY_REASONS, true)) {
                throw ValidationException::withMessages([
                    'deliveryFailureReason' => 'اختر سببًا صحيحًا لتعذر التسليم.',
                ]);
            }

            $driverNote = trim((string) $driverNote);
            if ($reason === 'other' && $driverNote === '') {
                throw ValidationException::withMessages([
                    'deliveryFailureNote' => 'أدخل ملاحظة عند اختيار سبب آخر.',
                ]);
            }
            if ($order->collectionFailureReports()->where('status', 'return_completed')->exists()) {
                throw ValidationException::withMessages([
                    'deliveryFailure' => 'تم توثيق إرجاع الطلب ولا يمكن فتح بلاغ جديد له.',
                ]);
            }
            if (DriverCollectionFailureReport::query()
                ->where('order_id', $orderId)
                ->whereIn('status', self::OPEN_STATUSES)
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages([
                    'deliveryFailure' => 'يوجد بلاغ مفتوح لهذا الطلب.',
                ]);
            }

            $report = DriverCollectionFailureReport::create([
                'order_id' => $order->id,
                'driver_id' => $driverId,
                'failure_type' => 'delivery',
                'reason' => $reason,
                'driver_note' => $driverNote !== '' ? $driverNote : null,
                'status' => 'open',
            ]);
            $this->record($report, $driver, 'reported', null, 'open', $driverNote ?: null);

            return $report;
        });

        $this->notifyFailureParticipants($report, 'reported');

        return $report;
    }

    public function decide(int $reportId, string $decision, string $instructions, Model $admin): DriverCollectionFailureReport
    {
        $report = DB::transaction(function () use ($reportId, $decision, $instructions, $admin): DriverCollectionFailureReport {
            $instructions = trim($instructions);
            if ($instructions === '') {
                throw ValidationException::withMessages(['instructions' => 'أدخل تعليمات واضحة للسائق قبل حفظ القرار.']);
            }
            $report = DriverCollectionFailureReport::query()->lockForUpdate()->findOrFail($reportId);
            if (!self::canTransition($report->status, $decision)) {
                throw ValidationException::withMessages(['report' => 'لا يمكن معالجة هذا البلاغ في حالته الحالية.']);
            }

            $order = MerchantOrder::query()->lockForUpdate()->findOrFail($report->order_id);
            $this->assertReportOrderCanBeProcessed($report, $order);
            $this->assertNoConfirmedCollection($order);

            if (!in_array($decision, ['retry_requested', 'return_requested'], true)) {
                throw ValidationException::withMessages(['decision' => 'قرار البلاغ غير صالح.']);
            }

            $previous = $report->status;
            $report->update([
                'status' => $decision,
                'admin_instructions' => $instructions,
                'decided_by' => $admin->getKey(),
                'decided_at' => now(),
            ]);
            $this->record($report, $admin, $decision, $previous, $decision, $instructions);

            return $report->fresh(['order', 'driver']);
        });

        $this->notifyFailureParticipants($report, $decision);

        return $report;
    }

    public function confirmCollection(int $reportId, int $driverId, Model $driver): DriverCollectionFailureReport
    {
        return DB::transaction(function () use ($reportId, $driverId, $driver): DriverCollectionFailureReport {
            $report = DriverCollectionFailureReport::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->findOrFail($reportId);
            if (!self::canTransition($report->status, 'collection_succeeded')) {
                throw ValidationException::withMessages(['report' => 'لا توجد إعادة محاولة بانتظار تأكيد التحصيل.']);
            }
            if ($report->failure_type !== 'collection') {
                throw ValidationException::withMessages(['report' => 'هذا البلاغ ليس بلاغ تعذر تحصيل.']);
            }

            $order = MerchantOrder::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->findOrFail($report->order_id);
            $this->assertOrderCanBeReported($order);
            $this->assertNoConfirmedCollection($order);

            $this->recordCollection($order, $driverId, $driver, 'Cash collection confirmed by driver after retry.');

            $previous = $report->status;
            $report->update(['status' => 'collection_succeeded', 'resolved_at' => now()]);
            $this->record($report, $driver, 'collection_succeeded', $previous, 'collection_succeeded', $report->admin_instructions);

            return $report->fresh(['order', 'driver']);
        });
    }

    public function confirmOrderCollection(int $orderId, int $driverId, Model $driver): Payment
    {
        return DB::transaction(function () use ($orderId, $driverId, $driver): Payment {
            $order = MerchantOrder::query()
                ->whereKey($orderId)
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->firstOrFail();
            $status = $order->status instanceof MerchantOrderStatuses
                ? $order->status
                : MerchantOrderStatuses::tryFrom((string) $order->status);

            if ($status !== MerchantOrderStatuses::PREVIOUS
                || !MerchantOrder::isCashOnDeliveryMethod($order->payment_method)) {
                throw ValidationException::withMessages([
                    'collection' => 'يقبل تأكيد التحصيل لطلب دفع عند الاستلام مكتمل فقط.',
                ]);
            }

            if ($order->collectionFailureReports()
                ->whereIn('status', ['open', 'retry_requested', 'return_requested', 'driver_returned', 'return_completed'])
                ->exists()) {
                throw ValidationException::withMessages([
                    'collection' => 'أكمل معالجة بلاغ تعذر التحصيل قبل تأكيد الاستلام.',
                ]);
            }

            $existingCollection = Payment::query()
                ->where('payable_id', $order->id)
                ->whereIn('payable_type', [
                    $order->getMorphClass(),
                    MerchantOrder::class,
                    'App\\Domain\\MarketPlace\\Models\\MerchantOrder',
                ])
                ->where('source_message', MerchantOrder::COD_COLLECTION_CONFIRMATION_MESSAGE)
                ->whereIn('status', ['paid', 'success'])
                ->latest('id')
                ->first();

            if ($existingCollection) {
                if (app(\App\Domain\MarketPlace\Services\OrderPaymentLedger::class)
                    ->forOrder($order)['payment_status'] !== 'paid') {
                    throw ValidationException::withMessages([
                        'collection' => 'قيمة التحصيل لا تطابق المستحق الحالي؛ اطلب مراجعة الإدارة.',
                    ]);
                }

                return $existingCollection;
            }

            return $this->recordCollection(
                $order,
                $driverId,
                $driver,
                'Cash collection confirmed by driver after delivery.'
            );
        });
    }

    public function completeDeliveryAndCollection(
        int $orderId,
        int $driverId,
        Model $driver,
        bool $deliveryAcknowledged,
        bool $collectionAcknowledged
    ): MerchantOrder {
        $resolvedDeliveryFailure = null;
        $order = DB::transaction(function () use (
            $orderId,
            $driverId,
            $driver,
            $deliveryAcknowledged,
            $collectionAcknowledged,
            &$resolvedDeliveryFailure
        ): MerchantOrder {
            $order = MerchantOrder::query()
                ->whereKey($orderId)
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->firstOrFail();
            $status = $order->status instanceof MerchantOrderStatuses
                ? $order->status
                : MerchantOrderStatuses::tryFrom((string) $order->status);

            if (!MerchantOrder::isCashOnDeliveryMethod($order->payment_method)) {
                throw ValidationException::withMessages([
                    'deliveryConfirmation' => 'هذا الإجراء مخصص لطلبات الدفع عند الاستلام.',
                ]);
            }

            if ($status === MerchantOrderStatuses::PREVIOUS) {
                $paymentStatus = app(\App\Domain\MarketPlace\Services\OrderPaymentLedger::class)
                    ->forOrder($order)['payment_status'];
                if ($paymentStatus === 'paid') {
                    return $order;
                }
                throw ValidationException::withMessages([
                    'deliveryConfirmation' => 'الطلب مكتمل مسبقًا؛ أتمم تأكيد التحصيل من تفاصيل الطلب.',
                ]);
            }

            if ($status !== MerchantOrderStatuses::ON_WAY) {
                throw ValidationException::withMessages([
                    'deliveryConfirmation' => 'لا يمكن تأكيد التسليم قبل بدء التوصيل.',
                ]);
            }

            if (!$deliveryAcknowledged) {
                throw ValidationException::withMessages([
                    'deliveryAcknowledged' => 'أكد تسليم الطلب قبل المتابعة.',
                ]);
            }

            $deliveryFailureReport = $this->assertDeliveryCanBeCompleted($order);
            $resolvedDeliveryFailure = $deliveryFailureReport;

            $ledger = app(\App\Domain\MarketPlace\Services\OrderPaymentLedger::class)->forOrder($order);
            if ($ledger['payment_status'] !== 'paid') {
                if (!$collectionAcknowledged) {
                    throw ValidationException::withMessages([
                        'collectionAcknowledged' => 'أكد تحصيل المبلغ كاملًا قبل إكمال الطلب.',
                    ]);
                }

                if ($ledger['remaining'] <= 0) {
                    throw ValidationException::withMessages([
                        'collectionAcknowledged' => 'لا يوجد مبلغ متبقٍ قابل للتحصيل.',
                    ]);
                }

                if ($ledger['payment_status'] === 'partially_paid') {
                    $existingCollection = Payment::query()
                        ->where('payable_id', $order->id)
                        ->whereIn('payable_type', [
                            $order->getMorphClass(),
                            MerchantOrder::class,
                            'App\\Domain\\MarketPlace\\Models\\MerchantOrder',
                        ])
                        ->where('source_message', MerchantOrder::COD_COLLECTION_CONFIRMATION_MESSAGE)
                        ->whereIn('status', ['paid', 'success'])
                        ->latest('id')
                        ->first();

                    if (!$existingCollection) {
                        throw ValidationException::withMessages([
                            'collectionAcknowledged' => 'تعذر مطابقة التحصيل الجزئي؛ اطلب مراجعة الإدارة.',
                        ]);
                    }

                    $collectedSoFar = round(
                        (float) ($existingCollection->captured ?: $existingCollection->amount) / 100,
                        2
                    );
                    $this->recordCollection(
                        $order,
                        $driverId,
                        $driver,
                        'Cash collection completed by driver at delivery.',
                        $collectedSoFar + $ledger['remaining']
                    );
                } else {
                    $this->recordCollection(
                        $order,
                        $driverId,
                        $driver,
                        'Cash collection confirmed by driver at delivery.',
                        $ledger['remaining']
                    );
                }
            }

            $order->update(['status' => MerchantOrderStatuses::PREVIOUS->value]);
            app(LogOrderHistoryAction::class)->handle(
                $order->id,
                \App\Application\Marketplace\Enums\MerchantOrderHistoryStatuses::COMPLETED->value,
                'Driver confirmed delivery and collection via dashboard.',
                $driver
            );
            $this->resolveDeliveryFailureAfterRetry($deliveryFailureReport, $driver);

            return $order->fresh();
        });

        if ($resolvedDeliveryFailure) {
            $this->notifyFailureParticipants(
                $resolvedDeliveryFailure->fresh(['order', 'driver']),
                'delivery_succeeded'
            );
        }

        return $order;
    }

    public function completePrepaidDelivery(
        int $orderId,
        int $driverId,
        Model $driver,
        bool $deliveryAcknowledged
    ): MerchantOrder {
        $resolvedDeliveryFailure = null;
        $order = DB::transaction(function () use (
            $orderId,
            $driverId,
            $driver,
            $deliveryAcknowledged,
            &$resolvedDeliveryFailure
        ): MerchantOrder {
            $order = MerchantOrder::query()
                ->whereKey($orderId)
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->firstOrFail();
            $status = $order->status instanceof MerchantOrderStatuses
                ? $order->status
                : MerchantOrderStatuses::tryFrom((string) $order->status);

            if (MerchantOrder::isCashOnDeliveryMethod($order->payment_method)) {
                throw ValidationException::withMessages([
                    'deliveryConfirmation' => 'هذا المسار مخصص للطلبات المدفوعة مسبقًا.',
                ]);
            }

            $ledger = app(OrderPaymentLedger::class)->forOrder($order);
            if ($status === MerchantOrderStatuses::PREVIOUS && $ledger['payment_status'] === 'paid') {
                return $order;
            }

            if ($status !== MerchantOrderStatuses::ON_WAY || $ledger['payment_status'] !== 'paid') {
                throw ValidationException::withMessages([
                    'deliveryConfirmation' => 'لا يمكن إكمال الطلب قبل التوصيل أو قبل تسجيل الدفع المسبق.',
                ]);
            }
            $deliveryFailureReport = $this->assertDeliveryCanBeCompleted($order);
            $resolvedDeliveryFailure = $deliveryFailureReport;

            if (!$deliveryAcknowledged) {
                throw ValidationException::withMessages([
                    'deliveryAcknowledged' => 'أكد تسليم الطلب قبل المتابعة.',
                ]);
            }

            $order->update(['status' => MerchantOrderStatuses::PREVIOUS->value]);
            app(LogOrderHistoryAction::class)->handle(
                $order->id,
                \App\Application\Marketplace\Enums\MerchantOrderHistoryStatuses::COMPLETED->value,
                'Driver confirmed prepaid order delivery via dashboard.',
                $driver
            );
            $this->resolveDeliveryFailureAfterRetry($deliveryFailureReport, $driver);

            return $order->fresh();
        });

        if ($resolvedDeliveryFailure) {
            $this->notifyFailureParticipants(
                $resolvedDeliveryFailure->fresh(['order', 'driver']),
                'delivery_succeeded'
            );
        }

        return $order;
    }

    public function retryFailed(int $reportId, int $driverId, string $note, Model $driver): DriverCollectionFailureReport
    {
        $report = DB::transaction(function () use ($reportId, $driverId, $note, $driver): DriverCollectionFailureReport {
            $report = DriverCollectionFailureReport::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->findOrFail($reportId);
            if (!self::canTransition($report->status, 'open')) {
                throw ValidationException::withMessages(['report' => 'لا يمكن إعادة البلاغ للمراجعة من حالته الحالية.']);
            }

            $order = MerchantOrder::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->findOrFail($report->order_id);
            $this->assertReportOrderCanBeProcessed($report, $order);

            $previous = $report->status;
            $report->update([
                'status' => 'open',
                'admin_instructions' => null,
                'decided_by' => null,
                'decided_at' => null,
            ]);
            $this->record($report, $driver, 'retry_failed', $previous, 'open', $note);

            return $report->fresh(['order', 'driver', 'histories.actor']);
        });

        $this->notifyFailureParticipants($report, 'reported');

        return $report;
    }

    public function confirmReturn(int $reportId, int $driverId, Model $driver): DriverCollectionFailureReport
    {
        $report = DB::transaction(function () use ($reportId, $driverId, $driver): DriverCollectionFailureReport {
            $report = DriverCollectionFailureReport::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->findOrFail($reportId);
            if (!self::canTransition($report->status, 'driver_returned')) {
                throw ValidationException::withMessages(['report' => 'لا يوجد توجيه إرجاع بانتظار التوثيق.']);
            }

            $order = MerchantOrder::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->findOrFail($report->order_id);
            $this->assertReportOrderCanBeProcessed($report, $order);

            $previous = $report->status;
            $report->update(['status' => 'driver_returned']);
            $this->record($report, $driver, 'driver_returned', $previous, 'driver_returned', $report->admin_instructions);

            return $report->fresh(['order', 'driver']);
        });

        $this->notifyFailureParticipants($report, 'driver_returned');

        return $report;
    }

    public function confirmMerchantReturn(
        int $reportId,
        int $merchantId,
        Model $merchantActor
    ): DriverCollectionFailureReport {
        $report = DB::transaction(function () use ($reportId, $merchantId, $merchantActor): DriverCollectionFailureReport {
            $report = DriverCollectionFailureReport::query()
                ->lockForUpdate()
                ->findOrFail($reportId);
            if ($report->status !== 'driver_returned') {
                throw ValidationException::withMessages([
                    'report' => 'لا يوجد مرتجع بانتظار تأكيد استلام التاجر.',
                ]);
            }

            $order = MerchantOrder::query()
                ->whereKey($report->order_id)
                ->where('merchant_id', $merchantId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($report->failure_type === 'delivery') {
                $this->assertDeliveryOrderStillOnWay($order);
            } else {
                $status = $order->status instanceof MerchantOrderStatuses
                    ? $order->status
                    : MerchantOrderStatuses::tryFrom((string) $order->status);
                if (!in_array($status, [MerchantOrderStatuses::ON_WAY, MerchantOrderStatuses::PREVIOUS], true)) {
                    throw ValidationException::withMessages([
                        'report' => 'تغيرت حالة الطلب؛ لا يمكن تأكيد استلام المرتجع.',
                    ]);
                }
            }

            if ($merchantActor instanceof \Domain\MarketPlace\Models\MerchantEmployee
                && !$order->scopeForMerchantEmployee($merchantActor)->exists()) {
                abort(403);
            }

            $items = $order->orderItems()->with('item')->get();
            foreach ($items as $orderItem) {
                if (!$orderItem->item || $orderItem->item->stock === null) {
                    continue;
                }

                $item = Item::query()
                    ->whereKey($orderItem->item_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($item->stock !== null) {
                    $item->increment('stock', (int) $orderItem->qty);
                }
            }

            $previous = $report->status;
            $report->update(['status' => 'return_completed', 'resolved_at' => now()]);
            $this->record($report, $merchantActor, 'return_completed', $previous, 'return_completed', null);

            $order->update([
                'status' => MerchantOrderStatuses::CANCELLED->value,
                'driver_id' => null,
            ]);
            app(LogOrderHistoryAction::class)->handle(
                $order->id,
                MerchantOrderHistoryStatuses::USER_CANCELLED->value,
                'Returned order received by merchant; order cancelled and tracked stock restored.',
                $merchantActor
            );

            return $report->fresh(['order', 'driver']);
        });

        $this->notifyFailureParticipants($report, 'return_completed');

        return $report;
    }

    public static function canTransition(?string $from, string $to): bool
    {
        $transitions = [
            null => ['open'],
            'open' => ['retry_requested', 'return_requested'],
            'retry_requested' => ['collection_succeeded', 'delivery_succeeded', 'open'],
            'return_requested' => ['driver_returned'],
            'driver_returned' => ['return_completed'],
        ];

        return in_array($to, $transitions[$from] ?? [], true);
    }

    public function assertOrderCanBeReported(MerchantOrder $order): void
    {
        $status = $order->status instanceof MerchantOrderStatuses
            ? $order->status
            : MerchantOrderStatuses::tryFrom((string) $order->status);

        if (!in_array($status, [MerchantOrderStatuses::ON_WAY, MerchantOrderStatuses::PREVIOUS], true)
            || !MerchantOrder::isCashOnDeliveryMethod($order->payment_method)) {
            throw ValidationException::withMessages(['report' => 'يقبل البلاغ لطلب دفع عند الاستلام قيد التوصيل أو مكتمل فقط.']);
        }
        $this->assertNoConfirmedCollection($order);
    }

    private function assertReportOrderCanBeProcessed(
        DriverCollectionFailureReport $report,
        MerchantOrder $order
    ): void {
        if ($report->failure_type === 'delivery') {
            $status = $order->status instanceof MerchantOrderStatuses
                ? $order->status
                : MerchantOrderStatuses::tryFrom((string) $order->status);
            if ($status !== MerchantOrderStatuses::ON_WAY) {
                throw ValidationException::withMessages([
                    'report' => 'لا يمكن معالجة بلاغ التسليم بعد تغير حالة الطلب.',
                ]);
            }

            return;
        }

        $this->assertOrderCanBeReported($order);
    }

    private function assertDeliveryCanBeCompleted(MerchantOrder $order): ?DriverCollectionFailureReport
    {
        $report = $order->collectionFailureReports()->latest('id')->first();
        if (!$report) {
            return null;
        }

        if ($report->failure_type === 'delivery' && $report->status === 'retry_requested') {
            return $report;
        }
        if ($report->failure_type === 'collection' && $report->status === 'collection_succeeded') {
            return null;
        }
        if (in_array($report->status, ['open', 'retry_requested', 'return_requested', 'driver_returned', 'return_completed'], true)) {
            throw ValidationException::withMessages([
                'deliveryConfirmation' => 'اتبع توجيه الإدارة وأكمل معالجة بلاغ تعذر التسليم قبل إتمام الطلب.',
            ]);
        }

        return null;
    }

    private function assertDeliveryOrderStillOnWay(MerchantOrder $order): void
    {
        $status = $order->status instanceof MerchantOrderStatuses
            ? $order->status
            : MerchantOrderStatuses::tryFrom((string) $order->status);

        if ($status !== MerchantOrderStatuses::ON_WAY) {
            throw ValidationException::withMessages([
                'report' => 'تغيرت حالة الطلب؛ لا يمكن تأكيد استلام المرتجع.',
            ]);
        }
    }

    private function resolveDeliveryFailureAfterRetry(
        ?DriverCollectionFailureReport $report,
        Model $driver
    ): void {
        if (!$report || !self::canTransition($report->status, 'delivery_succeeded')) {
            return;
        }

        $previous = $report->status;
        $report->update(['status' => 'delivery_succeeded', 'resolved_at' => now()]);
        $this->record($report, $driver, 'delivery_succeeded', $previous, 'delivery_succeeded', null);
    }

    private function assertNoConfirmedCollection(MerchantOrder $order): void
    {
        $exists = Payment::query()
            ->where('payable_id', $order->id)
            ->whereIn('payable_type', [$order->getMorphClass(), MerchantOrder::class, 'App\\Domain\\MarketPlace\\Models\\MerchantOrder'])
            ->where('source_message', MerchantOrder::COD_COLLECTION_CONFIRMATION_MESSAGE)
            ->whereIn('status', ['paid', 'success'])
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['report' => 'الطلب مسجل كمحصّل بالفعل.']);
        }
    }

    private function recordCollection(
        MerchantOrder $order,
        int $driverId,
        Model $driver,
        string $description,
        ?float $amountOverride = null
    ): Payment {
        $amount = $amountOverride ?? round((float) ($order->total_after_discount > 0
            ? $order->total_after_discount
            : $order->total_after_vat), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'collection' => 'لا يمكن تسجيل تحصيل لطلب بقيمة صفرية.',
            ]);
        }

        $timestamp = now()->toIso8601String();
        $amountInHalalas = (int) round($amount * 100);
        $amountFormat = number_format($amount, 2) . ' SAR';

        return $order->payment()->updateOrCreate(
            ['payment_id' => 'COD-' . ($order->code ?: $order->id)],
            [
                'status' => 'paid',
                'amount' => $amountInHalalas,
                'currency' => 'SAR',
                'captured' => $amountInHalalas,
                'capturedAt' => $timestamp,
                'description' => $description,
                'amountFormat' => $amountFormat,
                'capturedFormat' => $amountFormat,
                'source_type' => 'cash',
                'source_name' => $driver->name,
                'source_number' => (string) $driverId,
                'source_message' => MerchantOrder::COD_COLLECTION_CONFIRMATION_MESSAGE,
                'user_id' => $order->user_id,
                'channel' => $order->channel,
                'createdAt' => $timestamp,
                'updatedAt' => $timestamp,
            ]
        );
    }

    private function record(
        DriverCollectionFailureReport $report,
        Model $actor,
        string $action,
        ?string $from,
        string $to,
        ?string $note
    ): void {
        DriverCollectionFailureReportHistory::create([
            'report_id' => $report->id,
            'action' => $action,
            'status_from' => $from,
            'status_to' => $to,
            'note' => $note,
            'actor_type' => $actor->getMorphClass(),
            'actor_id' => $actor->getKey(),
            'created_at' => now(),
        ]);
    }

    private function notifyFailureParticipants(DriverCollectionFailureReport $report, string $event): void
    {
        $report->loadMissing(['order.user.device_tokens', 'order.merchant.device_tokens']);
        $order = $report->order;
        if (!$order) {
            return;
        }

        $orderCode = (string) ($order->code ?: $order->id);
        $isDelivery = $report->failure_type === 'delivery';
        $messages = match ($event) {
            'retry_requested' => [
                'title' => ['ar' => 'تحديث بخصوص طلبك', 'en' => 'Order update'],
                'customer' => $isDelivery
                    ? ['ar' => "ستتم إعادة محاولة توصيل الطلب {$orderCode} وفق الترتيب.", 'en' => "Another delivery attempt will be made for order {$orderCode}."]
                    : ['ar' => "ستتم إعادة محاولة تحصيل مبلغ الطلب {$orderCode}.", 'en' => "Collection will be retried for order {$orderCode}."],
                'merchant' => ['ar' => "طلب {$orderCode} بانتظار إعادة المحاولة؛ يرجى متابعة تعليمات الإدارة.", 'en' => "Order {$orderCode} is awaiting another attempt. Please follow the admin instructions."],
            ],
            'return_requested' => [
                'title' => ['ar' => 'تحديث بخصوص طلبك', 'en' => 'Order update'],
                'customer' => ['ar' => "تم توجيه إعادة الطلب {$orderCode}، وسيصلك تحديث بعد استلام التاجر للمرتجع.", 'en' => "Order {$orderCode} is being returned. We will update you after the merchant confirms receipt."],
                'merchant' => ['ar' => "تم توجيه إرجاع الطلب {$orderCode}. يرجى تأكيد استلام الشحنة عند وصولها فعليًا.", 'en' => "Order {$orderCode} is being returned. Confirm receipt when the shipment physically arrives."],
            ],
            'driver_returned' => [
                'title' => ['ar' => 'مرتجع بانتظار الاستلام', 'en' => 'Return awaiting receipt'],
                'customer' => ['ar' => "أعاد السائق الطلب {$orderCode} إلى التاجر، والطلب بانتظار تأكيد استلام المرتجع.", 'en' => "The driver returned order {$orderCode} to the merchant. Receipt confirmation is pending."],
                'merchant' => ['ar' => "أفاد السائق بتسليم مرتجع الطلب {$orderCode}. يرجى تأكيد الاستلام بعد التحقق من الشحنة.", 'en' => "The driver reports returning order {$orderCode}. Confirm receipt after checking the shipment."],
            ],
            'delivery_succeeded' => [
                'title' => ['ar' => 'تم تسليم الطلب', 'en' => 'Order delivered'],
                'customer' => ['ar' => "تم تسليم الطلب {$orderCode} بنجاح بعد إعادة المحاولة.", 'en' => "Order {$orderCode} was successfully delivered after the retry."],
                'merchant' => ['ar' => "أكد السائق تسليم الطلب {$orderCode} بعد إعادة المحاولة.", 'en' => "The driver confirmed order {$orderCode} was delivered after retry."],
            ],
            'return_completed' => [
                'title' => ['ar' => 'تم استلام مرتجع الطلب', 'en' => 'Returned order received'],
                'customer' => ['ar' => "أكد التاجر استلام الطلب {$orderCode} وأُلغي الطلب. تُعالج أي مبالغ مدفوعة مسبقًا عبر مسار الاسترداد المعتاد.", 'en' => "The merchant confirmed receipt of order {$orderCode}; the order is cancelled. Any prepaid amount will be handled through the standard refund process."],
                'merchant' => ['ar' => "تم تأكيد استلام الطلب {$orderCode} وإعادة المخزون المسجل.", 'en' => "Receipt of order {$orderCode} was confirmed and tracked stock restored."],
            ],
            default => [
                'title' => ['ar' => 'تعذر إتمام الطلب', 'en' => 'Order needs attention'],
                'customer' => $isDelivery
                    ? ['ar' => "تعذر تسليم الطلب {$orderCode}، وسيتواصل معك فريق المتابعة لتحديد الخطوة التالية.", 'en' => "Order {$orderCode} could not be delivered. Support will follow up with the next steps."]
                    : ['ar' => "تعذر تحصيل الدفع عند الاستلام للطلب {$orderCode}، وسيتم التواصل معك لتحديد الخطوة التالية.", 'en' => "Payment could not be collected for order {$orderCode}. Support will follow up with the next steps."],
                'merchant' => ['ar' => "ورد بلاغ بتعذر " . ($isDelivery ? 'تسليم' : 'تحصيل') . " الطلب {$orderCode}. يرجى متابعة البلاغ وتعليمات الإدارة.", 'en' => "A " . ($isDelivery ? 'delivery' : 'collection') . " issue was reported for order {$orderCode}. Please follow the report and admin instructions."],
            ],
        };

        foreach ([
            [$order->user, $messages['customer']],
            [$order->merchant, $messages['merchant']],
        ] as [$recipient, $body]) {
            if (!$recipient) {
                continue;
            }

            try {
                $recipient->notify(new OrderDeliveryIssue(
                    $recipient->device_tokens()->pluck('token')->all(),
                    $messages['title'],
                    $body,
                    (int) $order->id,
                    $event
                ));
            } catch (\Throwable $exception) {
                Log::error('Order delivery issue notification failed.', [
                    'order_id' => $order->id,
                    'report_id' => $report->id,
                    'recipient_type' => $recipient->getMorphClass(),
                    'recipient_id' => $recipient->getKey(),
                    'event' => $event,
                    'exception' => $exception,
                ]);
            }
        }
    }
}
