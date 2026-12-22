<?php

namespace App\Support\Repositories\Spatie;

use App\Support\Repositories\Main\EloquentMainRepository;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Spatie\Permission\Models\Permission;

class PermissionRepository extends EloquentMainRepository
{
    public function __construct(Permission $model)
    {
        parent::__construct($model);
    }

    public function registerPermission(array $data): void
    {
        $this->modal->firstOrCreate([
            'guard_name' => $data['guard_name'],
            'name' => $data['name'],
        ], $data);
    }

    public function get($filters)
    {
        $identifier = (LaravelLocalization::getCurrentLocale() == 'ar') ? '_'. LaravelLocalization::getCurrentLocale() : "";
        return $this->modal
            ->where($filters)
            ->get()
            ->map(function ($permission) {
                $row = $permission->toArray();
                // Keep stored permission identifiers stable for existing roles.
                $fixes = [
                    'المطاعم' => 'المتاجر', 'للمطاعم' => 'للمتاجر', 'المطعم' => 'المتجر',
                    'محتوي' => 'محتوى', 'الأعدادات' => 'الإعدادات', 'الاعدادات' => 'الإعدادات',
                    'السائقيين' => 'السائقين', 'الساقين' => 'السائقين',
                    'عرض التفاصيب' => 'عرض التفاصيل', 'الكوبونات المحفظة' => 'كوبونات المحفظة',
                    'المعلومات الاساسية' => 'المعلومات الأساسية', 'الصفحات الثابته' => 'الصفحات الثابتة',
                    'ارصدة' => 'أرصدة', 'ارسال الاشعارات' => 'إرسال الإشعارات',
                ];
                $row['name_ar'] = strtr($row['name_ar'], $fixes);
                $row['group_name_ar'] = strtr($row['group_name_ar'], $fixes);
                $row['display_name'] = str_replace('restaurants', 'stores', $row['name']);

                if ($row['guard_name'] === 'merchant_employee' && $row['name'] === 'show orders_general') {
                    $row['group_name'] = 'orders';
                    $row['group_name_ar'] = 'الطلبات';
                }

                return $row;
            })
            ->groupBy('group_name' .$identifier)->toArray();
    }

    public function getIds($class)
    {
        return $this->modal->where('team_type', $class)->pluck('id','id')->all();
    }
}
