<?php

use Domain\Admin\Models\Admin;
use Domain\MarketPlace\Models\Merchant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $actions = ['show' => 'عرض', 'create' => 'إنشاء', 'edit' => 'تعديل', 'delete' => 'تعطيل'];
        $groups = ['coupons' => 'أكواد الخصم', 'cashbacks' => 'الكاش باك'];
        foreach (['merchant_employee' => Merchant::class, 'admin' => Admin::class] as $guard => $team) {
            $options = $groups;
            if ($guard === 'admin') {
                $options += ['merchant coupons' => 'كوبونات التجار', 'merchant cashbacks' => 'كاش باك المتاجر'];
            }
            foreach ($options as $group => $label) {
                foreach ($actions as $action => $translation) {
                    $key = ['guard_name' => $guard, 'name' => $action.'_'.$group];
                    $permissions = DB::table(config('permission.table_names.permissions'));
                    if (!$permissions->where($key)->exists()) {
                        $permissions->insert($key + [
                            'team_type' => $team,
                            'group_name' => $group,
                            'group_name_ar' => $label,
                            'name_ar' => $translation.'_'.$label,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Existing permissions and employee assignments must survive a rollback.
    }
};
