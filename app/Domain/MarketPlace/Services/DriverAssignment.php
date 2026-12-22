<?php

namespace App\Domain\MarketPlace\Services;

use App\Application\Marketplace\Enums\MerchantOrderHistoryStatuses as Event;
use App\Application\Marketplace\Enums\MerchantOrderStatuses as Status;
use App\Domain\AppBase\Models\GeneralSetting;
use App\Domain\MarketPlace\Actions\Api\Order\LogOrderHistoryAction;
use App\Domain\MarketPlace\Models\DriverCollectionFailureReport;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\Notification\Notifications\Driver\OrderAssigned;
use Domain\Admin\Models\Admin;
use Domain\Driver\Models\Driver;
use Domain\MarketPlace\Models\TempOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use MatanYadaev\EloquentSpatial\Enums\Srid;
use MatanYadaev\EloquentSpatial\Objects\Point;

final class DriverAssignment
{
    private const BEFORE_PICKUP = [Status::UPCOMING, Status::CURRENT, Status::READY];

    public static function eligible(MerchantOrder $order): bool
    {
        return $order->driver_id && (string) $order->service_type_id !== '2'
            && in_array($order->status, self::BEFORE_PICKUP, true)
            && $order->type_service?->name !== 'without_delivery'
            && !$order->orders_history()->where('action', Event::DRIVER_ON_WAY->value)->exists()
            && !$order->collectionFailureReports()->exists();
    }

    public static function available(): Builder
    {
        return Driver::query()->where('status', 'active')->where('network_status', true)
            ->where('is_complete', true)
            ->whereDoesntHave('orders', fn ($q) => $q
                ->whereIn('status', ['confirmed', 'started-work', 'ready', 'on-way', 'will-be-late'])
                ->whereDoesntHave('collectionFailureReports', fn ($r) =>
                    $r->whereIn('status', DriverCollectionFailureReport::RETRY_ALLOWING_STATUSES)));
    }

    public static function candidates(MerchantOrder $order): Builder
    {
        $query = self::available()->whereKeyNot($order->driver_id);
        $branch = $order->branch;
        $radius = (float) GeneralSetting::query()->value('driver_search_capacity');
        // Without a configured radius only matching branch cities are eligible.
        if ($radius > 0) {
            if (!is_numeric($branch?->latitude) || !is_numeric($branch?->longitude)) {
                return $query->whereRaw('1=0');
            }
            $origin = new Point((float) $branch->latitude, (float) $branch->longitude, Srid::WGS84->value);
            return $query->whereNotNull('location')->whereDistanceSphere('location', $origin, '<=', $radius * 1000)
                ->withDistanceSphere('location', $origin)->orderByDistanceSphere('location', $origin);
        }

        return $branch?->city_id ? $query->where('city_id', $branch->city_id)->orderBy('name') : $query->whereRaw('1=0');
    }

    public function replace(int $orderId, int $expected, int $replacement, Admin $actor): void
    {
        DB::transaction(function () use ($orderId, $expected, $replacement, $actor) {
            $order = MerchantOrder::lockForUpdate()->findOrFail($orderId);
            if ((int) $order->driver_id !== $expected || !self::eligible($order)) {
                throw ValidationException::withMessages(['replacementId'=>'تغيّر إسناد الطلب أو بدأت رحلة التوصيل. حدّث الصفحة.']);
            }

            $drivers = Driver::whereKey([$expected, $replacement])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $old = $drivers->get($expected);
            $new = self::candidates($order)->whereKey($replacement)->lockForUpdate()->first();
            if (!$old || !$new) {
                throw ValidationException::withMessages(['replacementId'=>'السائق المحدد غير متاح الآن. اختر سائقًا آخر.']);
            }

            $order->driver_id = $new->id;
            if ($order->assign_driver_id) {
                $order->assign_driver_id = $new->id;
            }
            $order->save();
            TempOrder::where('order_id', $orderId)->delete();
            $reason = sprintf('تغيير السائق من %s (#%d) إلى %s (#%d) بواسطة %s (#%d)',
                mb_substr($old->name, 0, 52), $old->id, mb_substr($new->name, 0, 52), $new->id,
                mb_substr($actor->name, 0, 52), $actor->id);
            $actor->logOrderHistory()->create([
                'order_id'=>$orderId, 'action'=>Event::DRIVER_ASSIGNED_MANUALLY->value, 'reason'=>$reason,
            ]);
            // Both notifications use the database channel and commit with the assignment.
            $old->notify(new OrderAssigned($order, true));
            $new->notify(new OrderAssigned($order));
        }, 3);
    }

    public function accept(int $orderId, Driver $driver, bool $allowOpenOrder = false): ?MerchantOrder
    {
        return DB::transaction(function () use ($orderId, $driver, $allowOpenOrder) {
            $order = MerchantOrder::lockForUpdate()->find($orderId);
            if (!$order || !in_array($order->status, self::BEFORE_PICKUP, true)
                || (string) $order->service_type_id === '2') {
                return null;
            }
            $assigned = (int) $order->driver_id === (int) $driver->id;
            if (!$assigned) {
                if ($order->driver_id || $order->status === Status::CURRENT) {
                    return null;
                }
                $offers = TempOrder::where('order_id', $orderId);
                $open = $allowOpenOrder && $order->status === Status::UPCOMING && !$offers->exists();
                if (!$open && !$offers->where('driver_id', $driver->id)->where('has_accept', false)->exists()) {
                    return null;
                }
            }
            if ($assigned && $order->isAcceptedByDriver($driver->id)) {
                return $order;
            }
            $driver = Driver::lockForUpdate()->findOrFail($driver->id);
            if (!$assigned && $driver->orders()->whereIn('status', ['confirmed', 'started-work', 'ready', 'on-way', 'will-be-late'])
                ->whereDoesntHave('collectionFailureReports', fn ($q) => $q->whereIn('status', DriverCollectionFailureReport::RETRY_ALLOWING_STATUSES))
                ->lockForUpdate()->first()) {
                return null;
            }
            $order->driver_id = $driver->id;
            if ($order->status === Status::UPCOMING) {
                $order->status = Status::CURRENT;
            }
            if (!$assigned) {
                $order->commission_from_driver = $driver->taken_commission ?? 0;
            }
            $order->save();
            TempOrder::where('order_id', $orderId)->where('driver_id', $driver->id)->update(['has_accept'=>true]);
            app(LogOrderHistoryAction::class)->handle($orderId, Event::DRIVER_ACCEPT->value, 'Driver accepted order', $driver);

            return $order;
        }, 3);
    }

    public function start(int $orderId, Driver $driver, bool $allowPreparing = false): bool
    {
        return DB::transaction(function () use ($orderId, $driver, $allowPreparing) {
            $order = MerchantOrder::where('driver_id', $driver->id)->lockForUpdate()->find($orderId);
            if (!$order || ($order->status !== Status::READY && !($allowPreparing && $order->status === Status::CURRENT))
                || !$order->isAcceptedByDriver($driver->id)) {
                return false;
            }
            $order->update(['status'=>Status::ON_WAY->value]);
            TempOrder::where('order_id', $orderId)->where('driver_id', $driver->id)->where('has_accept', true)
                ->update(['status'=>Status::ON_WAY->value]);
            app(LogOrderHistoryAction::class)->handle($orderId, Event::DRIVER_ON_WAY->value, 'Driver started delivery', $driver);

            return true;
        }, 3);
    }
}
