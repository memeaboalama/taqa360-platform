<?php

namespace App\Domain\ElmApp\Actions\Order;

use App\Application\Marketplace\Enums\MerchantOrderHistoryStatuses;
use App\Domain\MarketPlace\Actions\Api\Order\LogOrderHistoryAction;
use App\Domain\MarketPlace\Repositories\Order\MerchantOrderRepository;
use App\Domain\Notification\Notifications\Driver\OrderAssigned;
use Illuminate\Database\Eloquent\Model;

class ManuallyAssignDriverAction
{
    private MerchantOrderRepository $merchantOrderRepository;
    private LogOrderHistoryAction $logOrderHistoryAction;

    public function __construct(MerchantOrderRepository $merchantOrderRepository ,LogOrderHistoryAction $logOrderHistoryAction)
    {
        $this->merchantOrderRepository = $merchantOrderRepository;
        $this->logOrderHistoryAction = $logOrderHistoryAction;
    }
    public function handle($order_id, array $data, Model $user, string $reason = 'Driver Assign Manually By Admin')
    { 
        return \Illuminate\Support\Facades\DB::transaction(function () use ($order_id, $data, $user, $reason) {
            $order = \App\Domain\MarketPlace\Models\MerchantOrder::lockForUpdate()->find($order_id);
            if (!$order || $order->driver_id || (string) $order->service_type_id === '2'
                || !in_array($order->status->value, ['confirmed', 'ready'], true)) {
                return null;
            }
            $candidate = \Domain\Driver\Models\Driver::query()->whereKey($data['driver_id'])->where('status', 'active')
                ->whereDoesntHave('orders', fn ($q) => $q->whereIn('status', ['confirmed','started-work','ready','on-way','will-be-late'])
                    ->whereDoesntHave('collectionFailureReports', fn ($r) => $r->whereIn('status',
                        \App\Domain\MarketPlace\Models\DriverCollectionFailureReport::RETRY_ALLOWING_STATUSES)))
                ->lockForUpdate()->first();
            if (!$candidate) {
                return null;
            }
            $updatedOrder = $this->merchantOrderRepository->update($order_id, $data);
            if (!$updatedOrder) {
                return null;
            }

            $this->logOrderHistoryAction->handle(
                $order_id,
                MerchantOrderHistoryStatuses::DRIVER_ASSIGNED_MANUALLY->value,
                $reason,
                $user,
            );

            $updatedOrder->loadMissing('driver');
            $driver = $updatedOrder->driver;
            if ($driver) {
                $driver->notify(new OrderAssigned($updatedOrder));
            }

            return $updatedOrder;
        });
    }

}
