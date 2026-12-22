<?php

namespace Application\Marketplace\Livewire\Promocode\Modal;

use Application\Marketplace\Livewire\Concerns\ResolvesOfferMerchant;
use App\Domain\AppBase\Actions\Promocode\DestroyPromocodeAction;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;

class Delete extends Component
{
    use ResolvesOfferMerchant;

    use LivewireAlert;

    public int|null $element_id = null;
    protected $listeners = ['deleteMerchantPromocode'];

    public function deleteMerchantPromocode($id): void
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['delete_coupons']), 403);
        \App\Domain\AppBase\Models\Promocode::where('merchant_id', $this->offerMerchantId())->findOrFail($id);
        $this->element_id = $id;
        $this->emit('openModal', '#deleteMerchantPromocode');
    }

    public function destroy(DestroyPromocodeAction $destroyPromocodeAction): void
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['delete_coupons']), 403);
        \App\Domain\AppBase\Models\Promocode::where('merchant_id', $this->offerMerchantId())->findOrFail($this->element_id);
        DB::beginTransaction();
        $destroyPromocodeAction->handle($this->element_id);
        $this->emit('closeModal', '#deleteMerchantPromocode');
        $this->emit('refreshDatatable');
        $this->alert('success', __('admin::home.Coupon code Deactivated Successfully'));
        DB::commit();
    }

    public function render(): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        return view('marketplace::livewire.promocode.modal.delete');
    }
}
