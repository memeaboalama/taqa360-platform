<?php

namespace App\Domain\Notification\Actions;

use App\Domain\AppBase\Models\NotificationNew;
use App\Domain\AppBase\Models\NotificationRead;
use App\Domain\User\Models\User;
use Domain\Driver\Models\Driver;
use Domain\MarketPlace\Models\MerchantEmployee;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class FetchNotificationFeedAction
{
    private const AUDIENCES = [
        User::class,
        Driver::class,
        MerchantEmployee::class,
    ];

    public function handle(string $audience, ?Model $recipient = null): Collection
    {
        if (! in_array($audience, self::AUDIENCES, true)) {
            throw new InvalidArgumentException('Unsupported notification audience.');
        }

        $notifications = NotificationNew::query()
            ->where('device_type', $audience)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'title', 'body', 'created_at']);

        if ($recipient !== null) {
            $readIds = NotificationRead::query()
                ->where('notifiable_type', $recipient::class)
                ->where('notifiable_id', $recipient->getKey())
                ->where('source', 'feed')
                ->whereIn('notification_id', $notifications->pluck('id')->map(fn ($id) => (string) $id))
                ->pluck('notification_id')
                ->map(fn ($id) => (string) $id)
                ->all();

            $notifications->each(function (NotificationNew $notification) use ($readIds): void {
                $notification->setAttribute('is_read', in_array((string) $notification->getKey(), $readIds, true));
                $notification->setAttribute('notification_source', 'feed');
            });
        }

        return $notifications;
    }

    public function unreadCount(string $audience, Model $recipient): int
    {
        $readIds = NotificationRead::query()
            ->where('notifiable_type', $recipient::class)
            ->where('notifiable_id', $recipient->getKey())
            ->where('source', 'feed')
            ->select('notification_id');

        return NotificationNew::query()
            ->where('device_type', $audience)
            ->whereNotIn('id', $readIds)
            ->count();
    }
}
