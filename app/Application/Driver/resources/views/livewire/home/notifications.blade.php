<div wire:poll.10s>
    @include('shared.notification-dropdown', [
        'notifications' => $notifications,
        'notificationUnreadCount' => $notificationUnreadCount,
        'notificationAudience' => \Domain\Driver\Models\Driver::class,
        'notificationVariant' => 'dashboard',
        'includeNotificationModal' => false,
        'includeNotificationStyles' => true,
    ])
</div>
