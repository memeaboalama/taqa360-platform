<?php

namespace Tests\Feature;

use App\Domain\MarketPlace\Models\MerchantOrder;
use Application\Admin\Livewire\Finance\Reports\Order\Driver\Table\All as DriverTable;
use Application\Marketplace\Livewire\Finance\Reports\Order\Components\CollectionSettlement;
use Domain\AppBase\Models\Payment;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MerchantReportReconciliationTest extends TestCase
{
    public function test_driver_totals_display_halalas_after_summing(): void
    {
        $columns = array_filter((new DriverTable())->columns(), fn ($column) => $column->hasFooterCallback());
        $this->assertCount(4, $columns);
        foreach (['12.75', '78.30', '451.30'] as $expected) {
            $rows = collect([1, (float) $expected - 1])->map(fn ($amount) => (object) [
                'total_after_vat' => $amount, 'delivery_fee' => $amount,
                'driverCommission' => $amount, 'dueToDriver' => $amount,
            ]);
            foreach ($columns as $column) {
                $this->assertStringContainsString($expected, (string) $column->getFooterContents($rows));
            }
        }
    }

    public function test_legacy_status_and_missing_dates_do_not_break_order_views(): void
    {
        $order = new MerchantOrder();
        foreach (['retired_status', null, ''] as $status) {
            $order->setRawAttributes(['status' => $status, 'created_at' => null]);
            $this->assertSame(__('marketplace::home.unknown_order_status'), $order->status_label);
            $this->assertSame('bg-secondary', $order->status_color);
            $this->assertSame('—', $order->displayOrderDate('Y-m-d'));
            $this->assertNull($order->merchantReportDue);
            $this->assertNull($this->settlement($order));
        }
        $order->setRawAttributes(['status'=>'completed', 'created_at'=>'0000-00-00 00:00:00']);
        $this->assertSame('—', $order->displayOrderDate('Y-m-d'));
        $this->assertSame(__('marketplace::home.order_completed_label'), $order->status_label);
    }

    private function prepareReports(): void
    {
        config(['database.default' => 'reports', 'database.connections.reports' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::statement('CREATE TABLE general_settings (id INTEGER PRIMARY KEY, visa_commission REAL, master_commission REAL,
            mada_commission REAL, apple_commission REAL, stc_commission REAL, updated_at TEXT, created_at TEXT)');
        DB::statement('INSERT INTO general_settings VALUES (1,1,2,3,4,5,NULL,NULL)');
        DB::statement('CREATE TABLE refund_payments (order_id INTEGER, calculated_on TEXT, status TEXT, amount REAL)');
        DB::statement('CREATE TABLE payments (id INTEGER PRIMARY KEY, payable_id INTEGER, payable_type TEXT,
            payment_id TEXT, amount INTEGER, captured INTEGER, status TEXT, source_type TEXT, source_company TEXT)');
        (require app_path('Domain/MarketPlace/Migrations/2026_12_21_000001_create_gateway_rate_history.php'))->up();
        $this->mock(\App\Domain\MarketPlace\Services\OrderPaymentLedger::class)
            ->shouldReceive('forOrder')->andReturn(['remaining' => 0, 'collected' => 276, 'refunded' => 0]);
    }

    private function order(string $method = 'cod', float $vat = 36, float $rate = 10): MerchantOrder
    {
        $order = (new MerchantOrder())->forceFill(['id' => 1, 'status' => 'completed', 'commission_rate' => $rate,
            'commission_amount' => 2.4 * $rate, 'vat' => $vat, 'created_at' => now()->subDay(),
            'payment_method' => $method, 'package_id' => 1]);
        $order->setRelation('orderItems', collect([(object) ['subtotal' => 240.0]]));
        return $order;
    }

    private function settlement(MerchantOrder $order): ?array
    {
        return (new \ReflectionMethod(CollectionSettlement::class, 'merchantEntitlement'))
            ->invoke(new CollectionSettlement(), $order);
    }

    public function test_product_vat_belongs_to_merchant_and_cash_has_no_gateway_fee(): void
    {
        $this->prepareReports();
        DB::table('payments')->insert(['payable_id'=>1, 'payable_type'=>MerchantOrder::class,
            'payment_id'=>'cash', 'status'=>'paid', 'amount'=>27600]);
        foreach (['cod', 'Cash', 'cash_on_delivery', 'cashondelivery'] as $method) {
            $order = $this->order($method);
            $this->assertSame(276.0, $order->merchantGross);
            $this->assertSame(24.0, $order->commissionFromSub);
            $this->assertSame(0.0, $order->reportPaymentCommission);
            $this->assertSame(252.0, $order->merchantReportDue);
            $this->assertSame(252.0, $this->settlement($order)['amount']);
        }
        $legacy = $this->order(rate: 0)->forceFill(['package_id' => null, 'commission_amount' => null]);
        $this->assertSame(276.0, $legacy->merchantReportDue);
        $this->assertSame(276.0, $this->settlement($legacy)['amount']);
        $this->assertSame(216.0, $this->order(vat: 0)->merchantReportDue);
        $this->assertSame(240.0, $this->order(vat: 0, rate: 0)->merchantReportDue);
        $html = view('marketplace::livewire.finance.reports.order.components.due-details', compact('order'))->render();
        foreach (['240.00', '36.00', '276.00', '24.00', '252.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_branch_rate_discount_and_order_price_snapshot(): void
    {
        $this->prepareReports();
        $package = (object) ['commission' => 15];
        $service = (object) ['commission' => 10, 'discount_rate' => 20];
        $calc = \App\Domain\MarketPlace\Services\MerchantCommission::class;
        $this->assertSame(8.0, $calc::rate($service, $package));
        $service->commission = 0;
        $this->assertSame(0.0, $calc::rate($service, $package));
        $this->assertSame(15.0, $calc::rate(null, $package));
        $cart = (object) ['merchant_id'=>5, 'promocode'=>(object) ['merchant_id'=>5], 'discount'=>40, 'subtotal'=>240];
        $this->assertSame(20.0, $calc::forCart($cart, 10));
        $cart->promocode->merchant_id = null;
        $this->assertSame(24.0, $calc::forCart($cart, 10));
        $order = $this->order();
        $order->subtotal = 240;
        $order->setRelation('orderItems', collect([(object) ['subtotal'=>350]]));
        $this->assertSame(252.0, $order->merchantReportDue);
    }

    public function test_confirmed_gateway_aliases_history_and_missing_rates(): void
    {
        $this->prepareReports();
        $payment = ['payable_id'=>1, 'payable_type'=>MerchantOrder::class, 'payment_id'=>'one',
            'status'=>'paid', 'amount'=>10000, 'source_company'=>'MasterCard'];
        DB::table('payments')->insert([$payment, $payment, array_replace($payment, ['status'=>'failed','payment_id'=>'two'])]);
        foreach (['VISA'=>2.30, 'MasterCard'=>3.45, 'master'=>3.45, 'Mada'=>4.60, 'Apple Pay'=>5.75, 'STC-Pay'=>6.90] as $name=>$fee) {
            DB::table('payments')->update(['source_company'=>$name]);
            $order = $this->order('online');
            $this->assertSame($fee, $order->reportPaymentCommission);
            $this->assertSame($order->merchantReportDue, $this->settlement($order)['amount']);
        }
        DB::table('payments')->update(['source_company'=>'visa','source_type'=>'applepay']);
        $this->assertSame(5.75, $this->order('online')->reportPaymentCommission);
        $admin = (new \Domain\Admin\Models\Admin())->forceFill(['id'=>1, 'type'=>'admin']);
        $this->actingAs($admin, 'admin');
        \Livewire\Livewire::test(\Application\Admin\Livewire\Settings\Tabs\Payment::class)
            ->set('apple_commission', null)->call('updatePaymentSettings')->assertHasNoErrors();
        $this->assertSame(1, DB::table('gateway_rate_history')->count());
        $this->assertSame(5.75, $this->order('online')->reportPaymentCommission);
        $new = $this->order('online');
        $new->created_at = now()->addMinute();
        $this->assertNull($new->merchantReportDue);
        $this->assertNull($this->settlement($new));
        $this->assertSame(__('marketplace::home.merchant_due_undefined'), MerchantOrder::reportTotal([$new], 'merchantReportDue'));
    }
}
