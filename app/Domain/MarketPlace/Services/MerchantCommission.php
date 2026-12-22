<?php

namespace App\Domain\MarketPlace\Services;

final class MerchantCommission
{
    public static function rate($service, $package): float
    {
        // An explicit zero on a branch service is a valid commission override.
        $rate = (float) ($service?->commission ?? $package?->commission ?? 0);
        $discount = (float) ($service?->discount_rate ?? 0);

        return $rate * (100 - $discount) / 100;
    }

    public static function amount(float $subtotal, float $merchantDiscount, float $rate): float
    {
        return round(max(0, $subtotal - $merchantDiscount) * $rate / 100, 2);
    }

    public static function forCart($cart, float $rate): float
    {
        $owner = $cart->promocode?->merchant_id ?? null;
        $discount = $owner && (int) $owner === (int) $cart->merchant_id ? (float) $cart->discount : 0.0;

        return self::amount((float) $cart->subtotal, $discount, $rate);
    }
}
