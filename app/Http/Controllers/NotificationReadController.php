<?php

namespace App\Http\Controllers;

use App\Domain\AppBase\Models\NotificationNew;
use App\Domain\AppBase\Models\NotificationRead;
use App\Domain\Notification\Actions\FetchNotificationFeedAction;
use App\Domain\User\Models\User;
use Domain\Driver\Models\Driver;
use Domain\MarketPlace\Models\MerchantEmployee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationReadController extends Controller
{
    public function store(Request $request, string $notification, FetchNotificationFeedAction $feedAction): JsonResponse
    {
        $data = $request->validate([
            'source' => ['required', 'in:feed,database'],
            'audience' => ['required', 'in:' . User::class . ',' . Driver::class . ',' . MerchantEmployee::class],
        ]);

        $guard = match ($data['audience']) {
            User::class => 'web',
            Driver::class => 'driver',
            MerchantEmployee::class => Auth::guard('merchant_employee')->check() ? 'merchant_employee' : 'merchant',
        };
        abort_unless(Auth::guard($guard)->check(), 401);
        $recipient = Auth::guard($guard)->user();

        if ($data['source'] === 'database') {
            abort_unless($data['audience'] === Driver::class && $recipient instanceof Driver, 403);
            $modelNotification = $recipient->notifications()->whereKey($notification)->firstOrFail();
            if ($modelNotification->read_at === null) {
                $modelNotification->markAsRead();
            }

            return response()->json([
                'read' => true,
                'unread_count' => $recipient->unreadNotifications()->count(),
            ]);
        }

        $audience = match (true) {
            $recipient instanceof User => User::class,
            $recipient instanceof Driver => Driver::class,
            $recipient instanceof MerchantEmployee => MerchantEmployee::class,
            default => abort(403),
        };
        abort_unless($data['audience'] === $audience, 403);

        NotificationNew::query()
            ->whereKey($notification)
            ->where('device_type', $audience)
            ->firstOrFail();

        NotificationRead::query()->insertOrIgnore([[
            'notifiable_type' => $recipient::class,
            'notifiable_id' => $recipient->getKey(),
            'source' => 'feed',
            'notification_id' => $notification,
            'read_at' => now(),
        ]]);

        return response()->json([
            'read' => true,
            'unread_count' => $feedAction->unreadCount($audience, $recipient),
        ]);
    }
}
