<?php

namespace Tests\Unit;

use App\Domain\MarketPlace\Models\Cart;
use App\Domain\Ecommerce\Models\WebCart;
use Tests\TestCase;

class WebCartVatCalculationTest extends TestCase
{
    public function test_both_cart_flows_add_the_configured_country_rate_to_the_subtotal(): void
    {
        $country = (object) ['vat' => 14];
        $merchant = (object) ['country' => $country];
        $item = (object) ['merchant' => $merchant];
        $cartItem = (object) ['subtotal' => 120, 'item' => $item];

        $webCart = new class extends WebCart {
            public function validCoupon()
            {
                return false;
            }
        };
        $webCart->service_type_id = 2;
        $webCart->setRelation('cartItems', collect([$cartItem]));

        $apiCart = new class extends Cart {
            public function validCoupon()
            {
                return false;
            }
        };
        $apiCart->service_type_id = 2;
        $apiCart->setRelation('cartItems', collect([$cartItem]));

        foreach ([$webCart, $apiCart] as $cart) {
            $this->assertSame(14.0, $cart->vat_rate);
            $this->assertEqualsWithDelta(16.80, $cart->tax, 0.001);
        }

        $this->assertEqualsWithDelta(136.80, $webCart->total_after_vat, 0.001);
        $this->assertEqualsWithDelta(136.80, $apiCart->total, 0.001);
    }

    public function test_vat_applies_to_discounted_products_only(): void
    {
        foreach ([WebCart::class, Cart::class] as $class) {
            $cart = $this->getMockBuilder($class)->onlyMethods(['validCoupon', 'deliveryFee'])->getMock();
            $cart->method('deliveryFee')->willReturn(\Illuminate\Database\Eloquent\Casts\Attribute::get(fn () => 10));
            $coupon = (object) ['type' => 'percent', 'type_discount' => 'order', 'discount_value' => 10, 'max_discount' => 50];
            $cart->method('validCoupon')->willReturn($coupon);
            $cart->promocode = 'SAVE10';
            $cart->service_type_id = 2;
            $merchant = (object) ['country' => (object) ['vat' => 15]];
            $cart->setRelation('cartItems', collect([(object) ['subtotal' => 50, 'item' => (object) ['merchant' => $merchant]]]));
            $this->assertEquals(5, $cart->discount);
            $this->assertEquals(6.75, $cart->tax);
            $this->assertEquals(51.75, $cart instanceof WebCart ? $cart->total_after_vat : $cart->total);

            $cart->service_type_id = 1;
            $coupon->type_discount = 'delivery';
            $this->assertEquals(7.50, $cart->tax);
            $coupon->type_discount = 'total';
            $this->assertEquals(6.75, $cart->tax);
        }
    }

    public function test_vat_rate_defaults_to_zero_when_cart_has_no_country(): void
    {
        $cart = new WebCart();
        $cart->setRelation('cartItems', collect([(object) ['subtotal' => 120, 'item' => null]]));

        $this->assertSame(0.0, $cart->vat_rate);
        $this->assertSame(0.0, $cart->tax);
    }
}
