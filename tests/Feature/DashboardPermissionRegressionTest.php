<?php

namespace Tests\Feature;

use App\Domain\MarketPlace\Models\CollectionSetting;
use App\Support\Repositories\Spatie\PermissionRepository;
use Application\Marketplace\Livewire\Product\Modal\Delete;
use Domain\Admin\Models\Admin;
use Domain\MarketPlace\Models\Merchant;
use Domain\MarketPlace\Models\MerchantEmployee;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DashboardPermissionRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'permissions_test', 'database.connections.permissions_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::statement('CREATE TABLE collection_settings (id INTEGER PRIMARY KEY, review_role_ids TEXT, approval_role_ids TEXT, correction_role_ids TEXT)');
        DB::statement('CREATE TABLE permissions (id INTEGER PRIMARY KEY, name TEXT, name_ar TEXT, group_name TEXT, group_name_ar TEXT, guard_name TEXT, team_type TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))');
        DB::statement('CREATE TABLE roles (id INTEGER PRIMARY KEY, team_id INTEGER, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE role_has_permissions (role_id INTEGER, permission_id INTEGER)');
        DB::statement('CREATE TABLE model_has_roles (team_id INTEGER, role_id INTEGER, model_type TEXT, model_id INTEGER)');
        DB::statement('CREATE TABLE model_has_permissions (team_id INTEGER, permission_id INTEGER, model_type TEXT, model_id INTEGER)');
        foreach (['000001_register_offer_permissions', '000002_register_dashboard_permissions',
            '000003_register_merchant_employee_delete_permission',
            '000004_register_admin_catalog_and_provider_permissions'] as $file) {
            $migration = require database_path("migrations/2026_12_21_{$file}.php");
            $migration->up();
            $migration->up();
        }
    }

    private function grant($actor, string $guard, int $team, array $permissions): Role
    {
        setPermissionsTeamId($team);
        $actor->id = 19;
        $actor->exists = true;
        $this->actingAs($actor, $guard);
        $role = Role::create(['name' => 'QA', 'guard_name' => $guard, 'team_id' => $team]);
        $role->syncPermissions($permissions);
        $actor->assignRole($role);

        return $role;
    }

    public function test_role_viewer_cannot_access_refunds_and_create_permission_can_be_revoked(): void
    {
        foreach (['show_roles', 'show_refundpayments', 'create_refundpayments'] as $name) {
            \Spatie\Permission\Models\Permission::findOrCreate($name, 'admin');
        }
        $admin = new Admin();
        $admin->type = 'employee';
        $role = $this->grant($admin, 'admin', 1, ['show_roles']);
        $modal = new \Application\Admin\Livewire\RefundPayment\Modal\Create();
        foreach ([['show_roles'], ['show_refundpayments'], ['create_refundpayments'], []] as $permissions) {
            $role->syncPermissions($permissions);
            $admin->unsetRelation('roles')->unsetRelation('permissions');
            try {
                $modal->boot();
                $this->assertSame(['create_refundpayments'], $permissions);
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
                $this->assertNotContains('create_refundpayments', $permissions);
            }
        }
    }

    public function test_employee_role_is_limited_to_current_merchant_even_if_form_team_changes(): void
    {
        $merchant = new Merchant();
        $merchant->id = 7;
        $this->actingAs($merchant, 'merchant');
        $form = new \Application\Marketplace\Livewire\Employee\Modal\Create();
        $form->merchantId = 8;
        $rules = (new \ReflectionMethod($form, 'employeeRoleRules'))->invoke($form);
        foreach ([[7, 'merchant_employee', true], [8, 'merchant_employee', false], [1, 'admin', false]] as [$team, $guard, $ok]) {
            $id = DB::table('roles')->insertGetId(['name'=>'QA', 'team_id'=>$team, 'guard_name'=>$guard]);
            $this->assertSame($ok, validator(['role'=>(string) $id], ['role'=>$rules])->passes());
        }
    }

    public function test_admin_view_role_cannot_assign_a_driver_or_change_order_status(): void
    {
        $admin = new Admin();
        $admin->type = 'employee';
        $this->grant($admin, 'admin', 1, ['show_settlements']);
        $this->assertTrue(CollectionSetting::adminCan('settlements'));
        $this->assertFalse(CollectionSetting::adminCan('review'));
        $component = new \Application\Admin\Livewire\Order\Table\Details();
        $this->assertFalse((new \ReflectionMethod($component, 'canAssignDriver'))->invoke($component));
        $this->expectException(HttpException::class);
        $component->acceptOrder();
    }

    public function test_admin_can_create_a_review_role_without_approval(): void
    {
        $admin = new Admin();
        $admin->type = 'admin';
        $admin->id = 9;
        $this->actingAs($admin, 'admin');
        $review = DB::table('permissions')->where('name', 'review_settlements')->value('id');
        \Livewire\Livewire::test(\Application\Admin\Livewire\Role\Components\Create::class)
            ->set('name', 'Review')->set('permissions', [(string) $review])->call('store')->assertHasNoErrors();
        $role = Role::where('team_id', 1)->where('guard_name', 'admin')->firstOrFail();
        $this->assertSame(['review_settlements'], $role->permissions->pluck('name')->all());
    }

    public function test_owner_can_save_and_revoke_permissions_but_not_assign_admin_permissions(): void
    {
        $merchant = new Merchant();
        $merchant->id = 7;
        $this->actingAs($merchant, 'merchant');
        app()->instance('_InitialMerchant', 7);
        $product = DB::table('permissions')->where('name', 'show_products')->value('id');
        $admin = DB::table('permissions')->where('name', 'approve_settlements')->value('id');
        \Livewire\Livewire::test(\Application\Marketplace\Livewire\Role\Modal\Create::class)
            ->set('name', 'Products')->set('permissions', [$admin])->call('store')
            ->assertHasErrors(['permissions.0'])
            ->set('permissions', [(string) $product])->call('store')->assertHasNoErrors();
        $role = Role::where('team_id', 7)->firstOrFail();
        $this->assertSame(['show_products'], $role->permissions->pluck('name')->all());
        \Livewire\Livewire::test(\Application\Marketplace\Livewire\Role\Modal\Update::class)
            ->emit('updateRole', $role->id)->assertSet('name', 'Products')
            ->set('permissions', [])->call('store')->assertHasNoErrors();
        $this->assertSame(0, $role->permissions()->count());
    }

    public function test_viewing_products_does_not_allow_deletion_or_reports(): void
    {
        $employee = new MerchantEmployee();
        $employee->merchant_id = 7;
        $this->grant($employee, 'merchant_employee', 7, ['show_products']);
        $this->assertTrue(Blade::check('MerchantHasRole', ['show_products']));
        $this->assertFalse(Blade::check('MerchantHasRole', ['show_financial reports']));
        $html = view('marketplace::livewire.product.table.action', ['row' => (object) ['id' => 1]])->render();
        $this->assertStringContainsString('viewProduct', $html);
        $this->assertStringNotContainsString('deleteProduct', $html);
        $this->expectException(HttpException::class);
        (new Delete())->deleteProduct(1);
    }

    public function test_settlement_review_does_not_grant_approval_correction_or_bank_access(): void
    {
        $admin = new Admin();
        $admin->type = 'employee';
        $this->grant($admin, 'admin', 1, ['review_settlements']);
        $this->assertTrue(CollectionSetting::adminCan('settlements'));
        $this->assertTrue(CollectionSetting::adminCan('review'));
        $this->assertFalse(CollectionSetting::adminCan('approve'));
        $this->assertFalse(CollectionSetting::adminCan('correct'));
        $this->assertFalse(CollectionSetting::adminCan('resolve'));
        $this->assertFalse(Blade::check('AdminHasRole', ['review_bank accounts']));
    }

    public function test_previous_approval_role_still_works(): void
    {
        $admin = new Admin();
        $admin->type = 'employee';
        $role = $this->grant($admin, 'admin', 1, []);
        DB::table('collection_settings')->insert(['id' => 1, 'approval_role_ids' => json_encode([$role->id])]);
        $this->assertTrue(CollectionSetting::adminCan('approve'));
        $this->assertFalse(CollectionSetting::adminCan('review'));
    }

    public function test_merchant_job_permissions_remain_independent_after_role_changes(): void
    {
        $employee = new MerchantEmployee();
        $employee->merchant_id = 7;
        $role = $this->grant($employee, 'merchant_employee', 7, []);
        $jobs = [
            ['show_products', 'create_products', 'edit_products'],
            ['accept_orders', 'prepare_orders', 'receive returns_orders'],
            ['show_coupons', 'create_coupons', 'show_cashbacks', 'edit_cashbacks'],
            ['show_financial reports', 'settlements_financial reports', 'export_financial reports'],
            [],
        ];
        foreach ($jobs as $permissions) {
            $role->syncPermissions($permissions);
            $employee->unsetRelation('roles')->unsetRelation('permissions');
            foreach (array_merge(...$jobs) as $permission) {
                $this->assertSame(in_array($permission, $permissions, true),
                    Blade::check('MerchantHasRole', [$permission]), $permission);
            }
            $this->assertFalse(Blade::check('MerchantHasRole', ['delete_employees']));
        }
    }

    public function test_admin_operational_permissions_do_not_grant_other_actions(): void
    {
        $admin = new Admin();
        $admin->type = 'employee';
        $role = $this->grant($admin, 'admin', 1, []);
        $abilities = ['show_driver custody'=>'view', 'review_settlements'=>'review',
            'approve_settlements'=>'approve', 'correct_settlements'=>'correct', 'resolve_collection failures'=>'resolve'];
        foreach (array_keys($abilities) as $permission) {
            $role->syncPermissions([$permission]);
            $admin->unsetRelation('roles')->unsetRelation('permissions');
            foreach ($abilities as $key => $ability) {
                $this->assertSame($permission === $key, CollectionSetting::adminCan($ability), $ability);
            }
            foreach (['review_bank accounts', 'review_product reviews', 'edit_technical support',
                'edit_collection settings', 'assign_order operations', 'edit_driver files'] as $other) {
                $this->assertFalse(Blade::check('AdminHasRole', [$other]));
            }
        }
    }

    public function test_role_options_are_scoped_and_existing_labels_are_corrected(): void
    {
        DB::table('permissions')->insert(['name' => 'customize coupons for restaurants_coupons',
            'name_ar' => 'تخصيص الكوبون للمطاعم_الكوبونات', 'group_name' => 'coupons',
            'group_name_ar' => 'الكوبونات', 'guard_name' => 'admin', 'team_type' => Admin::class]);
        $repository = app(PermissionRepository::class);
        $merchant = collect($repository->get(['guard_name' => 'merchant_employee', 'team_type' => Merchant::class]))->flatten(1);
        $admin = collect($repository->get(['guard_name' => 'admin', 'team_type' => Admin::class]))->flatten(1);
        $this->assertCount(20, $merchant);
        $this->assertTrue($merchant->contains('name', 'delete_employees'));
        $this->assertTrue($merchant->contains('name', 'prepare_orders'));
        $this->assertFalse($merchant->contains('name', 'approve_settlements'));
        $this->assertTrue($admin->contains('name_ar', 'تخصيص الكوبون للمتاجر_الكوبونات'));
        $this->assertSame(0, DB::table('role_has_permissions')->count());
    }
}
