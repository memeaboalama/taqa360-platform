<?php

namespace App\Http\View\Composers;

use App\Domain\Notification\Actions\FetchNotificationFeedAction;
use App\Domain\User\Models\User;
use Domain\MarketPlace\Models\MerchantEmployee;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class NotificationFeedComposer
{
    private const VIEWS = [
        'ecommerce::layout.header' => [
            'audience' => User::class,
            'guards' => ['web'],
        ],
        'ecommerce::partials.store-header' => [
            'audience' => User::class,
            'guards' => ['web'],
        ],
        'marketplace::layout.header' => [
            'audience' => MerchantEmployee::class,
            'guards' => ['merchant', 'merchant_employee'],
        ],
    ];

    public function __construct(private FetchNotificationFeedAction $fetchNotifications) {}

    public function compose(View $view): void
    {
        $view->with('notificationFeed', collect());
        $view->with('notificationUnreadCount', 0);
        $view->with('notificationAudience', null);

        $settings = self::VIEWS[$view->getName()] ?? null;
        if ($settings === null) {
            return;
        }

        foreach ($settings['guards'] as $guard) {
            if (Auth::guard($guard)->check()) {
                $recipient = Auth::guard($guard)->user();
                $view->with('notificationAudience', $settings['audience']);
                $view->with('notificationFeed', $this->fetchNotifications->handle($settings['audience'], $recipient));
                $view->with('notificationUnreadCount', $this->fetchNotifications->unreadCount($settings['audience'], $recipient));

                return;
            }
        }
    }
}
