<?php

use Domain\MarketPlace\Models\Merchant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $table = DB::table(config('permission.table_names.permissions'));
        $key = ['guard_name' => 'merchant_employee', 'name' => 'delete_employees'];
        if (!$table->where($key)->exists()) {
            $table->insert($key + [
                'team_type' => Merchant::class, 'name_ar' => 'حذف_الموظفين',
                'group_name' => 'employees', 'group_name_ar' => 'الموظفين',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve existing role assignments.
    }
};
