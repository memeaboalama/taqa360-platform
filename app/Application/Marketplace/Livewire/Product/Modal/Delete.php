<?php

namespace Application\Marketplace\Livewire\Product\Modal;

use App\Domain\MarketPlace\Actions\Dashboard\Item\DestroyItemAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;

class Delete extends Component
{
    use \Application\Marketplace\Livewire\Concerns\AuthorizesMerchantProducts;

    use LivewireAlert;

    public int|null $element_id = null;
    public $merchantId;
    protected $listeners = ['deleteProduct'];

    public function mount(?int $merchantId = null): void
    {
        $this->merchantId = $merchantId;
    }

    public function deleteProduct($id): void
    {
        $this->merchantId = $this->productMerchantId('delete', $this->merchantId);
        $this->element_id = $id;
        $this->emit('openModal', '#deleteItem');
    }

    public function destroy(DestroyItemAction $destroyItemAction): void
    {
        $this->merchantId = $this->productMerchantId('delete', $this->merchantId);
        DB::beginTransaction();
        try {
            if (!$destroyItemAction->handle($this->element_id, $this->merchantId)) {
                throw new \RuntimeException('Product not found for this merchant.');
            }
            $this->emit('closeModal', '#deleteItem');
            $this->emit('refreshProducts');
            $this->reset('element_id');
            $this->alert('success', __('admin::main.messages.product_deleted'));
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Delete Product Error: ' . $e->getMessage());
            $this->alert('error', __('admin::main.messages.something_went_wrong'));
        }
    }

    public function render(): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        return view('marketplace::livewire.product.modal.delete');
    }
}