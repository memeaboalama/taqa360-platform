<?php

namespace App\Domain\Notification\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Kutia\Larafirebase\Messages\FirebaseMessage;

class OrderDeliveryIssue extends Notification
{
    use Queueable;

    public function __construct(
        private array $tokens,
        private array $title,
        private array $body,
        private int $orderId,
        private string $event
    ) {
    }

    public function via($notifiable): array
    {
        return empty($this->tokens) ? ['database'] : ['database', 'firebase'];
    }

    public function toFirebase($notifiable): FirebaseMessage
    {
        $locale = app()->getLocale();

        return (new FirebaseMessage)
            ->withTitle($this->title[$locale] ?? $this->title['ar'])
            ->withBody($this->body[$locale] ?? $this->body['ar'])
            ->withSound('default')
            ->withAdditionalData([
                'order_id' => $this->orderId,
                'type' => 'order_delivery_issue',
                'event' => $this->event,
            ])
            ->asNotification($this->tokens);
    }

    public function toDatabase($notifiable): array
    {
        return [
            'order_id' => $this->orderId,
            'type' => 'order_delivery_issue',
            'event' => $this->event,
            'title' => $this->title,
            'body' => $this->body,
        ];
    }

    public function toArray($notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
