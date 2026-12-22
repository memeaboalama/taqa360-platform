<?php

namespace Application\Marketplace\Livewire\Branch\Tabs;

use App\Domain\MarketPlace\Actions\Dashboard\Branch\UpdateBranchEmployeesAction;
use Domain\MarketPlace\Models\MerchantEmployee;
use Domain\MarketPlace\Models\MerchantBranch;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;


class Employee extends Component
{
    use LivewireAlert;

    public int $branch_id;
    public array $employees_ids = [];

    private function branch(): MerchantBranch
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['choose employees_branches']), 403);
        $merchantId = auth('merchant')->id() ?? auth('merchant_employee')->user()?->merchant_id;
        abort_unless($merchantId, 403);

        return MerchantBranch::where('merchant_id', $merchantId)->findOrFail($this->branch_id);
    }

    public function mount(int $branch_id): void
    {
        $this->branch_id = $branch_id;
        $this->employees_ids = $this->branch()->employees()->active()->pluck('merchant_employee_id')->all();
    }

    public function store(UpdateBranchEmployeesAction $updateBranchEmployeesAction): void
    {
        $branch = $this->branch();
        $data = $this->validate([
            'employees_ids' => 'present|array',
            'employees_ids.*' => [
                'integer', 'distinct',
                \Illuminate\Validation\Rule::exists('merchant_employees', 'id')
                    ->where('merchant_id', $branch->merchant_id)
                    ->where('status', 'active')->whereNull('deleted_at'),
            ],
        ], ['employees_ids.*.exists' => __('marketplace::home.invalid_branch_employees')]);

        DB::transaction(fn () => $updateBranchEmployeesAction->handle($branch->id, $data));
        $this->alert('success', __('marketplace::home.data_updated_successfully'));
    }

    public function render(): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        $branch = $this->branch();
        $employees = MerchantEmployee::active()->where('merchant_id', $branch->merchant_id)
            ->orderBy('name')->get(['id', 'name', 'phone']);

        return view('marketplace::livewire.branch.tabs.employee', compact('branch', 'employees'));
    }
}
