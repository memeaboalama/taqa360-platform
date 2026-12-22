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
        $this->register('merchant_employee', Merchant::class, [
            'products' => ['المنتجات', ['show' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف']],
            'orders' => ['الطلبات', [
                'accept' => 'قبول الطلبات', 'prepare' => 'بدء التجهيز وتحديث الجاهزية',
                'cancel' => 'إلغاء الطلبات', 'receive returns' => 'تأكيد استلام المرتجعات',
            ]],
            'financial reports' => ['التقارير المالية', [
                'show' => 'عرض تقارير الطلبات', 'export' => 'تصدير التقارير',
                'settlements' => 'عرض التحصيل والتسويات والمستحقات',
            ]],
        ]);
        $this->register('admin', Admin::class, [
            'collection settings' => ['إعدادات التحصيل', ['show' => 'عرض', 'edit' => 'تعديل']],
            'driver custody' => ['عهد السائقين', ['show' => 'عرض العهد وكشوف الحساب']],
            'settlements' => ['تسويات السائقين', [
                'show' => 'عرض التسويات والمرفقات', 'review' => 'المراجعة والإرجاع والرفض',
                'approve' => 'اعتماد التسويات', 'correct' => 'تصحيح الحركات المالية',
            ]],
            'collection failures' => ['بلاغات تعذر التحصيل والتسليم', ['show' => 'عرض البلاغات', 'resolve' => 'توجيه إعادة المحاولة أو الإرجاع']],
            'bank accounts' => ['الحسابات البنكية للمتاجر', ['show' => 'عرض الطلبات والشهادات', 'review' => 'اعتماد الطلبات أو رفضها']],
            'driver files' => ['ملفات السائقين', ['show' => 'عرض المستندات', 'edit' => 'تحديث المستندات']],
            'order operations' => ['عمليات الطلبات', [
                'change status' => 'قبول الطلب وبدء التجهيز وتحديث الجاهزية',
                'cancel' => 'إلغاء الطلبات', 'assign' => 'إسناد السائق', 'collect' => 'تأكيد التحصيل النقدي',
                'edit' => 'تعديل الملاحظات وعلامات الطلب',
            ]],
            'product reviews' => ['تقييمات المنتجات', ['show' => 'عرض التقييمات', 'review' => 'اعتماد التقييمات أو رفضها']],
            'technical support' => ['الدعم الفني', ['show' => 'عرض بيانات الدعم', 'edit' => 'تعديل بيانات الدعم']],
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function register(string $guard, string $team, array $groups): void
    {
        foreach ($groups as $group => [$label, $actions]) {
            foreach ($actions as $action => $translation) {
                $key = ['guard_name' => $guard, 'name' => $action.'_'.$group];
                $permissions = DB::table(config('permission.table_names.permissions'));
                if (!$permissions->where($key)->exists()) {
                    $permissions->insert($key + [
                        'team_type' => $team, 'name_ar' => $translation.'_'.$label,
                        'group_name' => $group, 'group_name_ar' => $label,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Keep existing permissions and role assignments intact.
    }
};
