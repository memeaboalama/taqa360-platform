<?php

namespace Application\Marketplace\Livewire\Promocode\Modal;

use Application\Marketplace\Livewire\Concerns\ResolvesOfferMerchant;
use App\Domain\AppBase\Actions\Promocode\UpdatePromocodeAction;
use App\Domain\AppBase\Models\Promocode;
use Domain\SalesAgent\Models\SalesAgent;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;

class Update extends Component
{
    use ResolvesOfferMerchant;

    use LivewireAlert;

    public string $status = 'active';
    public string $type = 'percent';
    public string $type_discount = "order";

    public string $code;
    public $usages_left;
    public ?float $min_order_value;
    public float|null $max_discount;
    public float|null $discount_value;
    public $expired_at;
    public ?Promocode $promocode = null;
    public $limit_per_user;
    public $is_custom = 1;
    public $sales_agent_id;
    public $sales_agent_name;
    public $page = "update";



    protected $listeners = ['updateMerchantPromocode', 'selectSalesAgent'];

    public function updateMerchantPromocode(int $id): void
    {

        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['edit_coupons']), 403);
        $this->resetValidation();
        $this->promocode = Promocode::where('merchant_id', $this->offerMerchantId())->findOrFail($id);
        $this->code = $this->promocode->code;
        $this->usages_left = $this->promocode->usages_left;
        $this->limit_per_user = $this->promocode->limit_per_user;
        $this->status = $this->promocode->status?->value ?? 'inactive';
        $this->type = $this->promocode->type ?? 'percent';
        $this->type_discount = $this->promocode->type_discount ?? 'order';
        $this->discount_value = $this->promocode->discount_value;
        $this->max_discount = $this->promocode->max_discount;
        $this->min_order_value = $this->promocode->min_order_value;
        $this->is_custom = $this->promocode->is_custom ?? 1;
        $this->sales_agent_id = $this->promocode->sales_agent_id;
        $this->expired_at = $this->promocode->expired_at?->format('Y-m-d');
        $this->emit('openModal', '#updateMerchantPromocode');
    }


    protected function messages(): array
    {
        return [
            'usages_left.integer' => __('marketplace::home.coupon_positive_count'),
            'usages_left.min' => __('marketplace::home.coupon_positive_count'),
            'limit_per_user.integer' => __('marketplace::home.coupon_positive_count'),
            'limit_per_user.min' => __('marketplace::home.coupon_positive_count'),
            'limit_per_user.lte' => __('marketplace::home.coupon_user_limit_exceeded'),
        ];
    }

    protected function rules(): array
    {
        return [
            'code' => 'required|unique:promocodes,code,' . $this->promocode?->id,
            'usages_left' => 'bail|required|integer|min:1',
            'limit_per_user' => 'bail|required|integer|min:1|lte:usages_left',
            'min_order_value' => 'required',
            'max_discount' => 'required',
            'discount_value' => 'required',
            'type' => 'required|string|in:flat,percent',
            'expired_at' => 'required',
            'status' => 'required|string|in:active,inactive',
            'is_custom' => 'required',
            'sales_agent_id' => 'nullable',
            'type_discount' => 'string|in:delivery,order,total',
        ];
    }

    public function updateStatus($val): void
    {
        $this->status = $val;
    }

    public function store(UpdatePromocodeAction $updatePromocodeAction): void
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['edit_coupons']), 403);
        \App\Domain\AppBase\Models\Promocode::where('merchant_id', $this->offerMerchantId())->findOrFail($this->promocode->id);
        $data = $this->validate();
        DB::beginTransaction();
        $updatePromocodeAction->handle($this->promocode->id, $data);
        $this->emit('refreshDatatable');
        $this->emit('closeModal', '#updateMerchantPromocode');
        $this->alert('success', __('admin::home.Coupon Code Updated Successfully'));
        DB::commit();
    }

    public function customHandle()
    {
        $this->is_custom = !$this->is_custom;
    }

    public function selectSalesAgent(SalesAgent $salesAgent): void
    {
        $this->sales_agent_id = $salesAgent->id;
        $this->sales_agent_name = $salesAgent->name;
    }

    public function render(): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        return view('marketplace::livewire.promocode.modal.update');
    }
}
