<?php

namespace App\Domain\MarketPlace\Services;

use App\Domain\AppBase\Models\Promocode;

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
        $promo = $cart->promocode_id ? Promocode::query()->find($cart->promocode_id) : null;
        $merchantFunded = $promo
            && ($promo->source ?? 'Coupon') === 'Coupon'
            && $promo->merchant_id
            && (int) $promo->merchant_id === (int) $cart->merchant_id;
        $discount = $merchantFunded ? (float) $cart->discount : 0.0;

        return self::amount((float) $cart->subtotal, $discount, $rate);
    }
}
