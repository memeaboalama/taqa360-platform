<?php

use Domain\Admin\Models\Admin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['specifications' => 'المواصفات', 'educators' => 'المزودين'] as $group => $label) {
            $actions = ['show' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'];
            if ($group === 'educators') {
                $actions['approve'] = 'اعتماد أو رفض';
            }
            foreach ($actions as $action => $title) {
                $table = DB::table(config('permission.table_names.permissions'));
                $key = ['guard_name' => 'admin', 'name' => $action.'_'.$group];
                if (!$table->where($key)->exists()) {
                    $table->insert($key + [
                        'team_type' => Admin::class, 'name_ar' => $title.'_'.$label,
                        'group_name' => $group, 'group_name_ar' => $label,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve existing role assignments.
    }
};
