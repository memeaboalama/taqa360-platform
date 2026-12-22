<?php

namespace Application\Marketplace\Livewire\Employee\Modal;

use Domain\MarketPlace\Models\MerchantEmployee;
use Illuminate\Support\Facades\Blade;
use Illuminate\Validation\Rule;

trait AuthorizesEmployees
{
    protected function employeeMerchant(string $action, $employeeId = null): int
    {
        abort_unless(Blade::check('MerchantHasRole', [$action.'_employees']), 403);
        $merchant = auth('merchant')->id() ?? auth('merchant_employee')->user()?->merchant_id;
        abort_unless($merchant, 403);
        if ($action !== 'create') {
            abort_unless(is_numeric($employeeId) && MerchantEmployee::where('merchant_id', $merchant)
                ->whereKey($employeeId)->exists(), 404);
        }

        return (int) $merchant;
    }

    protected function employeeRoleRules(): array
    {
        return ['required', 'integer', Rule::exists('roles', 'id')->where('guard_name', 'merchant_employee')
            ->where('team_id', auth('merchant')->id() ?? auth('merchant_employee')->user()?->merchant_id)];
    }
}
