<?php

namespace App\Domain\Notification\Notifications\Driver;

use App\Domain\MarketPlace\Models\MerchantOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderAssigned extends Notification
{
    use Queueable;

    public function __construct(private MerchantOrder $order, private bool $withdrawn = false)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'order_code' => $this->order->code,
            'title' => __($this->withdrawn ? 'driver::home.assignment_withdrawn_title' : 'driver::home.order_assigned_notification_title'),
            'body' => __($this->withdrawn ? 'driver::home.assignment_withdrawn_body' : 'driver::home.order_assigned_notification_body', [
                'code' => $this->order->code,
            ]),
        ];
    }
}
