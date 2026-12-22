<?php

namespace Tests\Feature;

use App\Domain\AppBase\Models\CashBack;
use App\Domain\AppBase\Models\Promocode;
use App\Domain\MarketPlace\Models\MerchantOrder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class StorefrontOfferRegressionTest extends TestCase
{
    public function test_percentage_limit_and_fixed_cashback_on_all_forms(): void
    {
        foreach ([
            \Application\Admin\Livewire\CashBack\Modal\Create::class,
            \Application\Admin\Livewire\CashBack\Modal\Update::class,
            \Application\Admin\Livewire\CashBack\Modal\Merchants\Create::class,
            \Application\Admin\Livewire\CashBack\Modal\Merchants\Update::class,
            \Application\Marketplace\Livewire\Cashback\Modal\Create::class,
            \Application\Marketplace\Livewire\Cashback\Modal\Update::class,
        ] as $class) {
            $component = new $class();
            foreach (['CashBack', 'cashback'] as $property) {
                if (property_exists($component, $property)) {
                    $component->{$property} = new CashBack();
                }
            }
            foreach (['percent' => [0 => false, 100 => true, 150 => false, '100.01' => false, 'abc' => false], 'flat' => [150 => true]] as $type => $cases) {
                $component->type = $type;
                $rules = (new \ReflectionMethod($component, 'rules'))->invoke($component);
                foreach ($cases as $value => $valid) {
                    $validator = Validator::make(['discount_value' => $value], ['discount_value' => $rules['discount_value']]);
                    $this->assertSame($valid, $validator->passes(), $class.' '.$type.' '.$value);
                }
            }
        }
    }

    public function test_discount_and_commission_are_based_on_the_funding_merchant(): void
    {
        $order = new MerchantOrder();
        $order->setRawAttributes(['merchant_id' => 12, 'commission_rate' => 10, 'subtotal' => 120.25,
            'discount' => 20, 'promocode' => 'SALE', 'promocode_id' => 5]);
        $order->setRelation('orderItems', collect([(object) ['subtotal' => 120.25]]));
        foreach ([12 => 20.0, 19 => 0.0, 0 => 0.0] as $merchant => $funded) {
            $promo = new Promocode();
            $promo->merchant_id = $merchant ?: null;
            $order->setRelation('promocode', $promo);
            $this->assertSame($funded, $order->merchantFundedDiscount);
            $this->assertSame($funded ? 10.03 : 12.03, $order->commissionFromSub);
        }
        $order->setRelation('promocode', null);
        $this->assertSame(0.0, $order->merchantFundedDiscount);
    }

    public function test_order_pagination_renders_for_both_brands(): void
    {
        foreach (['huloolcom', 'taqa360'] as $brand) {
            config(['app.brand' => $brand]);
            $orders = new LengthAwarePaginator(range(1, 10), 11, 10, 1);
            $this->assertStringContainsString('page=2', $orders->links(view()->exists('vendor.pagination.custom') ? 'vendor.pagination.custom' : 'pagination::bootstrap-4')->render());
        }
    }

    public function test_offer_permissions_are_idempotent_and_guard_specific(): void
    {
        config(['database.default' => 'offer_test', 'database.connections.offer_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::connection('offer_test')->getSchemaBuilder()->create('permissions', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'name_ar', 'group_name', 'group_name_ar', 'guard_name', 'team_type'] as $name) {
                $table->string($name);
            }
            $table->timestamps();
            $table->unique(['guard_name', 'name']);
        });
        $migration = require database_path('migrations/2026_12_21_000001_register_offer_permissions.php');
        $migration->up();
        $migration->up();
        $this->assertSame(8, DB::table('permissions')->where('guard_name', 'merchant_employee')->count());
        $this->assertSame(16, DB::table('permissions')->where('guard_name', 'admin')->count());
    }
}
