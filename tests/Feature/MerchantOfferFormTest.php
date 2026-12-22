<?php

namespace Tests\Feature;

use App\Domain\AppBase\Models\Promocode;
use Application\Marketplace\Livewire\Promocode\Modal\Create;
use Application\Marketplace\Livewire\Promocode\Modal\Update;
use Domain\MarketPlace\Models\Merchant;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MerchantOfferFormTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'merchant_ui', 'database.connections.merchant_ui' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        $merchant = new Merchant();
        $merchant->id = 8;
        $this->actingAs($merchant, 'merchant');
        DB::statement('CREATE TABLE promocodes (id INTEGER PRIMARY KEY, merchant_id INTEGER, code TEXT,
            usages_left INTEGER, limit_per_user INTEGER, status TEXT, type TEXT, type_discount TEXT,
            min_order_value REAL, max_discount REAL, discount_value REAL, expired_at TEXT,
            is_custom INTEGER, sales_agent_id INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement("INSERT INTO promocodes (id, merchant_id, code, usages_left, limit_per_user, status,
            type, min_order_value, max_discount, discount_value) VALUES (1, 8, 'QA1912', 2, 1, 'active', 'percent', 0, 40, 10)");
    }

    public function test_edit_button_opens_owned_coupon_and_rejects_invalid_limits(): void
    {
        $html = view('marketplace::livewire.promocode.table.action', ['row' => Promocode::findOrFail(1)])->render();
        $this->assertStringContainsString('updateMerchantPromocode', $html);
        Livewire::test(Update::class)
            ->emit('updateMerchantPromocode', 1)
            ->assertEmitted('openModal', '#updateMerchantPromocode')
            ->assertSet('code', 'QA1912')
            ->assertSet('expired_at', null)
            ->set('expired_at', '2030-01-01')
            ->set('limit_per_user', 5)->call('store')->assertHasErrors(['limit_per_user' => 'lte'])
            ->set('limit_per_user', 2)->call('store')->assertHasNoErrors()
            ->assertEmitted('closeModal', '#updateMerchantPromocode');
        $this->assertSame(2, Promocode::findOrFail(1)->limit_per_user);
    }

    public function test_create_rejects_per_user_limit_above_total(): void
    {
        Livewire::test(Create::class)->set('code', 'NEW')
            ->set('usages_left', 2)->set('limit_per_user', 5)->call('store')
            ->assertHasErrors(['limit_per_user' => 'lte']);
        $this->assertSame(1, Promocode::count());
    }

    public function test_another_merchants_coupon_cannot_be_opened(): void
    {
        DB::table('promocodes')->update(['merchant_id' => 9]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(Update::class)->emit('updateMerchantPromocode', 1);
    }

    public function test_cashback_percent_is_capped_on_screen_and_server(): void
    {
        DB::statement('CREATE TABLE cash_backs (id INTEGER PRIMARY KEY, name TEXT)');
        Livewire::test(\Application\Marketplace\Livewire\Cashback\Modal\Create::class)
            ->assertSeeHtml('max="100"')->set('name', 'QA')->set('discount_value', 150)
            ->call('store')->assertHasErrors(['discount_value' => 'max'])
            ->set('type', 'flat')->assertDontSeeHtml('max="100"');
        $this->assertSame(0, DB::table('cash_backs')->count());
    }
}
