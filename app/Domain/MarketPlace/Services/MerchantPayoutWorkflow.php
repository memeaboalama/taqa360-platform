<?php

namespace App\Domain\MarketPlace\Services;

use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Models\MerchantPayoutBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchantPayoutWorkflow
{
    public function eligibleOrders(int $merchantId): \Illuminate\Support\Collection
    {
        return MerchantOrder::query()
            ->where('merchant_id', $merchantId)
            ->where('status', MerchantOrderStatuses::PREVIOUS->value)
            ->whereDoesntHave('pendingReturn')
            ->whereDoesntHave('payoutItems.batch', fn ($query) => $query->whereIn('status', ['pending_approval', 'approved']))
            ->with(['settlement', 'payment', 'orderItems'])
            ->orderBy('id')
            ->get()
            ->filter(function (MerchantOrder $order): bool {
                if ($order->merchantReportDue <= 0) {
                    return false;
                }
                if (in_array(strtolower((string) $order->payment_method), ['cod', 'cash', 'cash_on_delivery', 'cashondelivery'], true)) {
                    return $order->settlement?->status === 'approved';
                }
                return true;
            })->values();
    }

    public function create(array $data, int $adminId): MerchantPayoutBatch
    {
        return DB::transaction(function () use ($data, $adminId): MerchantPayoutBatch {
            $orderIds = collect($data['order_ids'])->map(fn ($id) => (int) $id)->unique()->values();
            $orders = MerchantOrder::query()->whereIn('id', $orderIds)->lockForUpdate()->get()->keyBy('id');
            if ($orders->count() !== $orderIds->count()) {
                throw ValidationException::withMessages(['order_ids' => 'One or more orders are unavailable.']);
            }

            $eligible = $this->eligibleOrders((int) $data['merchant_id'])->keyBy('id');
            foreach ($orderIds as $id) {
                if (!$eligible->has($id) || (int) $orders[$id]->merchant_id !== (int) $data['merchant_id']) {
                    throw ValidationException::withMessages(['order_ids' => 'An order is not eligible or is already reserved for payout.']);
                }
            }

            $batch = MerchantPayoutBatch::query()->create([
                'merchant_id' => $data['merchant_id'],
                'amount' => round($orderIds->sum(fn ($id) => $eligible[$id]->merchantReportDue), 2),
                'method' => $data['method'],
                'beneficiary_name' => $data['beneficiary_name'],
                'beneficiary_account' => $data['beneficiary_account'],
                'payout_date' => $data['payout_date'],
                'reference' => $data['reference'] ?? null,
                'proof_path' => $data['proof_path'] ?? null,
                'status' => 'pending_approval',
                'created_by' => $adminId,
            ]);
            foreach ($orderIds as $id) {
                $batch->items()->create(['order_id' => $id, 'amount' => $eligible[$id]->merchantReportDue]);
            }
            return $batch;
        }, 3);
    }

    public function approve(MerchantPayoutBatch $batch, int $adminId): void
    {
        DB::transaction(function () use ($batch, $adminId): void {
            $locked = MerchantPayoutBatch::query()->lockForUpdate()->findOrFail($batch->id);
            if ($locked->status !== 'pending_approval') {
                throw ValidationException::withMessages(['status' => 'Only pending payouts can be approved.']);
            }
            if (round((float) $locked->items()->sum('amount'), 2) !== round((float) $locked->amount, 2)) {
                throw ValidationException::withMessages(['amount' => 'Payout total does not match its order items.']);
            }
            $items = $locked->items()->get();
            $orders = MerchantOrder::query()->whereIn('id', $items->pluck('order_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($items as $item) {
                $order = $orders->get($item->order_id);
                $cashMethod = in_array(strtolower((string) $order?->payment_method), ['cod', 'cash', 'cash_on_delivery', 'cashondelivery'], true);
                if (!$order
                    || (int) $order->merchant_id !== (int) $locked->merchant_id
                    || $order->displayStatus() !== MerchantOrderStatuses::PREVIOUS
                    || $order->pendingReturn()->exists()
                    || ($cashMethod && $order->settlement()->value('status') !== 'approved')
                    || abs((float) ($order->merchantReportDue ?? 0) - (float) $item->amount) > 0.009) {
                    throw ValidationException::withMessages(['orders' => 'A payout order changed or is no longer eligible. Reconcile the batch before approval.']);
                }
            }
            $locked->update(['status' => 'approved', 'approved_by' => $adminId, 'approved_at' => now()]);
        }, 3);
    }
}
