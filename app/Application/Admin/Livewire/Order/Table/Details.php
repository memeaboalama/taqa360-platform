<?php

namespace Application\Admin\Livewire\Order\Table;

use App\Domain\MarketPlace\Actions\Order\OrderAction;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Services\DriverAssignment;
use App\Domain\MarketPlace\Repositories\Order\MerchantOrderRepository;
use Application\Marketplace\Livewire\Order\Table\Read;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Details extends Read
{
    public $replacementId = null;
    public $replacingDriverId = null;

    public function openDriverChange(): void
    {
        abort_unless($this->canAssignDriver(), 403);
        $order = $this->merchantOrderQuery()->findOrFail($this->order->id);
        $this->cancelDriverChange();
        if (!DriverAssignment::eligible($order)) {
            $this->alert('warning', 'لم يعد تغيير السائق متاحًا لهذا الطلب.');
            return;
        }
        $this->replacingDriverId = (int) $order->driver_id;
    }

    public function cancelDriverChange(): void
    {
        $this->resetErrorBag('replacementId');
        $this->replacementId = $this->replacingDriverId = null;
    }

    public function confirmDriverChange(DriverAssignment $assignment): void
    {
        abort_unless($this->canAssignDriver(), 403);
        $this->validate(['replacementId'=>['required','integer','min:1'], 'replacingDriverId'=>['required','integer','min:1']],
            ['replacementId.*'=>'اختر السائق البديل أولًا.']);
        $assignment->replace($this->order->id, $this->replacingDriverId, $this->replacementId, $this->actionUser());
        $this->cancelDriverChange();
        $this->order->refresh();
        $this->emit('refreshDatatable');
        $this->alert('success', 'تم تغيير السائق وإشعار الطرفين. الطلب بانتظار قبول السائق الجديد.');
    }

    protected function canAssignDriver(): bool
    {
        return \Illuminate\Support\Facades\Blade::check('AdminHasRole', ['assign_order operations']);
    }

    protected function canProcessOrder(string $permission): bool
    {
        return \Illuminate\Support\Facades\Blade::check('AdminHasRole', ['change status_order operations']);
    }

    protected function actionUser()
    {
        return auth('admin')->user();
    }

    protected function merchantOrderQuery(): Builder
    {
        abort_unless(auth('admin')->check(), 403);

        return MerchantOrder::query();
    }

    public function cancelOrder(): void
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['cancel_order operations']), 403);
        $this->merchantOrderQuery()->whereKey($this->order->id)->firstOrFail();
        $this->emit('cancelOrder', $this->order->id);
    }

    public function saveAdminNote(): void
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['edit_order operations']), 403);
        $validated = $this->validate([
            'adminNoteDraft' => ['nullable', 'string', 'max:1500'],
        ]);
        $this->merchantOrderQuery()->whereKey($this->order->id)->firstOrFail();

        $orderRepo = new MerchantOrderRepository(new MerchantOrder());
        $orderAction = new OrderAction($orderRepo);
        $order = DB::transaction(
            fn () => $orderAction->updateAdminNote($this->order->id, $validated['adminNoteDraft'] ?? null)
        );

        if (!$order) {
            $this->alert('error', __('admin::home.something_went_wrong'));
            return;
        }

        $this->order->admin_note = $validated['adminNoteDraft'] ?? null;
        $this->alert('success', __('admin::home.data_updated_successfully'));
    }

    public function render()
    {
        $this->merchantOrderQuery()->whereKey($this->order->id)->firstOrFail();

        // Reload the model after cancellation in the child modal.
        $this->order->refresh();

        $canReplace = $this->canAssignDriver() && DriverAssignment::eligible($this->order);
        return parent::render()->with([
            'canReplaceDriver' => $canReplace,
            'replacementDrivers' => $canReplace && $this->replacingDriverId
                ? DriverAssignment::candidates($this->order)->get() : collect(),
            'adminContext' => true,
            'ordersUrl' => route('admin:merchant.orders.index'),
            'financialReportUrl' => route('admin:finance.reports.orders.merchant.index', [
                'code' => $this->order->code,
            ]),
        ]);
    }
}
