<?php

namespace App\Domain\MarketPlace\Actions\Dashboard\Order;

use App\Domain\MarketPlace\Repositories\Order\MerchantOrderRepository;
use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Domain\MarketPlace\Models\DriverCollectionFailureReport;
use Domain\MarketPlace\Models\Item;
use Domain\MarketPlace\Models\TempOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelOrderAction
{
    protected MerchantOrderRepository $orderRepository;


    public function __construct(MerchantOrderRepository $orderRepository)
    {
        $this->orderRepository = $orderRepository;
    }


    public function handle(int $id): \Illuminate\Database\Eloquent\Model|null
    {
        return DB::transaction(function () use ($id) {
            $order = $this->orderRepository->builder()->lockForUpdate()->find($id);
            if (!$order) {
                return null;
            }

            $status = $order->status instanceof MerchantOrderStatuses
                ? $order->status
                : MerchantOrderStatuses::tryFrom((string) $order->status);

            if (!in_array($status, [
                MerchantOrderStatuses::PENDING,
                MerchantOrderStatuses::UPCOMING,
                MerchantOrderStatuses::CURRENT,
                MerchantOrderStatuses::READY,
                MerchantOrderStatuses::ON_WAY,
                MerchantOrderStatuses::WILL_BE_LATE,
            ], true)) {
                throw ValidationException::withMessages([
                    'order' => 'لا يمكن إلغاء الطلب في حالته الحالية.',
                ]);
            }

            if ($order->collectionFailureReports()
                ->whereIn('status', DriverCollectionFailureReport::OPEN_STATUSES)
                ->exists()) {
                throw ValidationException::withMessages([
                    'order' => 'لا يمكن إلغاء الطلب أثناء معالجة بلاغ تعذر التنفيذ؛ اتبع مسار الإرجاع أو إعادة المحاولة أولًا.',
                ]);
            }

            $order->update([
                'status' => MerchantOrderStatuses::CANCELLED->value,
                'driver_id' => null,
            ]);
            TempOrder::query()->where('order_id', $order->id)->delete();
            foreach ($order->orderItems as $orderItem) {
                Item::query()->whereKey($orderItem->item_id)
                    ->whereNotNull('stock')
                    ->increment('stock', (int) $orderItem->qty);
            }

            return $order;
        });
    }
}
