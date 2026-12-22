<?php

namespace Tests\Feature;

use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Domain\AppBase\Actions\Location\FetchCitiesAction;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Repositories\Order\MerchantOrderRepository;
use App\Domain\MarketPlace\Services\OrderPaymentLedger;
use Application\Marketplace\Livewire\Branch\Tabs\Employee;
use Application\Marketplace\Livewire\Employee\Modal\Create;
use Application\Marketplace\Livewire\Employee\Modal\Update;
use Application\Marketplace\Livewire\Finance\Reports\Order\Components\CollectionSettlement;
use Application\Marketplace\Livewire\Finance\Reports\Order\Components\Filter;
use Domain\MarketPlace\Models\Merchant;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

class MerchantOperationsRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'operations', 'database.connections.operations' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        app()->setLocale('ar');
        $merchant = new Merchant();
        $merchant->id = 7;
        $this->actingAs($merchant, 'merchant');
        DB::statement('CREATE TABLE merchant_orders (id INTEGER PRIMARY KEY, merchant_id INTEGER, code TEXT,
            status TEXT, driver_id INTEGER, service_type_id INTEGER, merchant_branch_id INTEGER, created_at TEXT)');
        DB::statement("INSERT INTO merchant_orders VALUES
            (1, 7, 'QA9949', 'confirmed', NULL, 1, NULL, '2026-01-01'),
            (2, 7, 'QA9946', 'confirmed', 3, 1, NULL, '2026-01-01'),
            (3, 7, 'QA9951', 'confirmed', NULL, 2, NULL, '2026-01-01'),
            (4, 7, 'QA9999', 'completed', 3, 1, NULL, '2026-01-01'),
            (5, 8, 'OTHER', 'confirmed', NULL, 1, NULL, '2026-01-01')");
    }

    public function test_six_character_name_can_be_created_and_edited(): void
    {
        foreach ([new Create(), new Update()] as $component) {
            $rules = (new \ReflectionMethod($component, 'rules'))->invoke($component);
            $this->assertTrue(Validator::make(['name' => 'سليمان'], ['name' => $rules['name']])->passes());
            $this->assertFalse(Validator::make(['name' => 'سليم'], ['name' => $rules['name']])->passes());
        }
    }

    public function test_branch_manager_and_active_staff_can_be_selected_and_foreign_staff_cannot(): void
    {
        DB::statement('CREATE TABLE merchant_branches (id INTEGER PRIMARY KEY, merchant_id INTEGER, manager_id INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE merchant_employees (id INTEGER PRIMARY KEY, merchant_id INTEGER, name TEXT, phone TEXT, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE merchant_branch_employees (merchant_branch_id INTEGER, merchant_employee_id INTEGER)');
        DB::statement('INSERT INTO merchant_branches VALUES (1, 7, 1, NULL)');
        DB::statement("INSERT INTO merchant_employees VALUES
            (1, 7, 'ManagerOne', '1', 'active', NULL), (2, 7, 'ActiveTwo', '2', 'active', NULL),
            (3, 8, 'ForeignThree', '3', 'active', NULL), (4, 7, 'DisabledFour', '4', 'inactive', NULL)");
        Livewire::test(Employee::class, ['branch_id' => 1])
            ->assertSee('ManagerOne')->assertSee('ActiveTwo')->assertDontSee('DisabledFour')->assertDontSee('ForeignThree')
            ->set('employees_ids', [3])->call('store')->assertHasErrors(['employees_ids.0'])
            ->set('employees_ids', [1, 2])->call('store')->assertHasNoErrors();
        $this->assertEquals([1, 2], DB::table('merchant_branch_employees')->orderBy('merchant_employee_id')->pluck('merchant_employee_id')->all());
    }

    public function test_operational_status_labels_match_their_filters(): void
    {
        $repository = new MerchantOrderRepository(new MerchantOrder());
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            $options = MerchantOrderStatuses::filterOptions();
            foreach (['awaiting_driver' => 1, 'assigned_driver_awaiting_acceptance' => 2, 'completed' => 4] as $status => $id) {
                $rows = $repository->filterOrders(['merchant_id' => 7, 'status' => $status])->get();
                $this->assertSame([$id], $rows->modelKeys());
                $this->assertSame($options[$status], $rows->first()->operational_status_label);
                $this->assertStringNotContainsString('::', $options[$status]);
                $this->assertStringNotContainsString('lang.order_status', $options[$status]);
            }
        }
    }

    public function test_report_filter_displays_translated_selection_and_clears_all_criteria(): void
    {
        $this->mock(FetchCitiesAction::class)->shouldReceive('handle')->andReturn(new LengthAwarePaginator([], 0, 25));
        Livewire::test(Filter::class)->set('status', 'completed')->call('filterStatus')
            ->assertSee('تم التوصيل')->assertDontSee('| completed')
            ->set('code', 'QA9999')->call('filterCode')->set('to_date_visible', true)
            ->call('clearFilters')->assertSet('filters', [])->assertSet('code', null)
            ->assertSet('status', null)->assertSet('to_date_visible', false)
            ->assertEmitted('refreshOrderReportMerchant', []);
    }

    public function test_settlement_clear_restores_only_current_merchant_results(): void
    {
        $this->mock(OrderPaymentLedger::class)->shouldReceive('forOrder')->andReturn([
            'due' => 10, 'collected' => 0, 'refunded' => 0, 'remaining' => 10, 'payment_label' => 'Pending',
            'settlement_status' => null, 'settlement_number' => null,
        ]);
        Livewire::test(CollectionSettlement::class)->set('code', 'QA9999')->call('applyFilters')
            ->assertSee('QA9999')->assertDontSee('QA9949')
            ->call('gotoPage', 2, 'settlementPage')->call('clearFilters')
            ->assertSet('paginators.settlementPage', 1)->assertSet('code', '')
            ->assertSee('QA9949')->assertSee('QA9999')->assertDontSee('OTHER');
    }
}
