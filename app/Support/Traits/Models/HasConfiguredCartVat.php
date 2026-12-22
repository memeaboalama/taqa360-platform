<?php

namespace App\Support\Traits\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;

trait HasConfiguredCartVat
{
    protected function vatRate(): Attribute
    {
        return new Attribute(
            get: fn() => (float) ($this->cartItems->first()?->item?->merchant?->country?->vat ?? 0)
        );
    }

    protected function tax(): Attribute
    {
        return new Attribute(
            get: function () {
                $subtotal = $this->subtotal;
                $discount = 0;
                if ($subtotal > 0 && $this->promocode && ($coupon = $this->validCoupon())) {
                    // Only the product share of a cart-wide discount reduces the taxable subtotal.
                    $discount = match ($coupon->type_discount) {
                        'order' => $this->discount,
                        'total' => $this->discount * $subtotal / ($subtotal + $this->delivery_fee),
                        default => 0,
                    };
                }

                return round(max(0, $subtotal - $discount) * ($this->vat_rate / 100), 2);
            }
        );
    }
}
