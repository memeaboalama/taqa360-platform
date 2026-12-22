<?php

namespace App\Application\Marketplace\Enums;

enum MerchantOrderStatuses: string
{
    case DRAFT = 'draft';
    case PENDING = 'pending';
    case UPCOMING = 'confirmed';
    case CANCELLED = 'cancelled';

    case CURRENT = 'started-work';
    case READY = 'ready';
    case ON_WAY = 'on-way';
    case WILL_BE_LATE = 'will-be-late';
    case PREVIOUS = 'completed';
    case EXPIRED = 'expired';
    public static function values(): array
    {
        return array_map(fn($case): string => $case->value, self::cases());
    }

    public const AWAITING_DRIVER = 'awaiting_driver';
    public const AWAITING_ACCEPTANCE = 'assigned_driver_awaiting_acceptance';

    public static function filterOptions(): array
    {
        $options = [];
        foreach (self::cases() as $status) {
            $options[$status->value] = $status->trans();
            if ($status === self::UPCOMING) {
                foreach ([self::AWAITING_DRIVER, self::AWAITING_ACCEPTANCE] as $waiting) {
                    $options[$waiting] = __('marketplace::home.' . $waiting);
                }
            }
        }

        return $options;
    }

    public function color(): string
    {
        return match ($this) {
            self::DRAFT => 'bg-purple-transparent',
            self::PENDING => 'bg-warning',
            self::WILL_BE_LATE => 'bg-warning',
            self::CURRENT => 'bg-secondary',
            self::UPCOMING => 'bg-success',
            self::PREVIOUS => 'bg-success',
            self::EXPIRED => 'bg-danger',
            self::CANCELLED => 'bg-danger',
            self::READY => 'bg-primary',
            self::ON_WAY => 'bg-primary',
        };
    }


    public function trans(): string
    {
        return match ($this) {
            self::DRAFT => __('lang.order_status.draft'),
            self::PENDING => __('lang.order_status.pending'),
            self::CURRENT => __('lang.order_status.current'),
            self::UPCOMING => __('lang.order_status.confirmed'),
            self::PREVIOUS => __('marketplace::home.order_completed_label'),
            self::EXPIRED => __('lang.order_status.expired'),
            self::CANCELLED => __('lang.order_status.cancelled'),
            self::ON_WAY => __('lang.order_status.on_way'),
            self::READY => __('lang.order_status.ready'),
            self::WILL_BE_LATE => __('lang.order_status.will-be-late'),
        };
    }
    
    public function isCompleted(): bool
    {return $this == self::PREVIOUS;}
    public function isCancelled(): bool
    {return $this == self::CANCELLED;}
}
