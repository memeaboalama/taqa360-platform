<?php

namespace Application\Marketplace\Livewire\Promocode\Table;

use Application\Marketplace\Livewire\Concerns\ResolvesOfferMerchant;
use App\Domain\AppBase\Models\Promocode;
use App\Domain\AppBase\Repositories\PromocodeRepository;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Support\Traits\Datatables\TableConfiguration;

class All extends DataTableComponent
{
    use ResolvesOfferMerchant;

    use TableConfiguration;

    protected PromocodeRepository $promocodeRepository;
    public function __construct()
    {
        $this->promocodeRepository = new PromocodeRepository(new Promocode());
        parent::__construct();
    }

    public $listeners = ['refreshMerchantPromocode'];

    public function configure(): void
    {
        $this->setPrimaryKey('id')->setSearchStatus(false);
    }


    public function builder(): Builder
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['show_coupons']), 403);
        return $this->promocodeRepository->builder(condition:['merchant_id' => $this->offerMerchantId()], order:'desc');
    }
    public function refreshMerchantPromocode()
    {
        $this->emit('refreshDatatable');
    }

    public function columns(): array
    {
        return [
            Column::make('#', 'id')
                ->hideIf(true)
                ->sortable()
                ->searchable(),

            Column::make(__('admin::home.Code'), 'code')
                ->sortable()
                ->searchable(),
            Column::make(__('admin::home.actions'), 'action')
                ->label(function ($row, Column $column) {
                    return view('marketplace::livewire.promocode.table.action')->withRow($row);
                }),

            Column::make( __('marketplace::home.coupon_total_uses'), 'usages_left')
                ->sortable()
                ->searchable(),

            Column::make( __('marketplace::home.coupon_user_limit'), 'limit_per_user')
                ->sortable()
                ->searchable(),    
                
            Column::make( __('admin::home.Min Order Value'), 'min_order_value')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo number_format($value, 2);
                })
                ->searchable(),

            Column::make( __('admin::home.Type'), 'type')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo __('marketplace::lang.' . $value);
                })
                ->searchable(),

            Column::make(__('admin::home.Discount Value'), 'discount_value')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo number_format($value, 2);
                })
                ->searchable(),

            Column::make(__('admin::home.Max Discount'), 'max_discount')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo number_format($value, 2);
                })
                ->searchable(),

            Column::make(__('admin::home.Sales Agent'), 'sales_agent_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo  $row->sales_agent?->name;
                })
                ->searchable(),

            Column::make(__('admin::home.Discount type'), 'type_discount')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo __('marketplace::lang.' . $value);
                })
                ->searchable(),
            
            Column::make(__('admin::home.status'), 'status')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    if ($row->expired_at && $row->expired_at->lt(now()->startOfSecond())) {
                        echo '<span class="badge bg-danger">' . __('marketplace::home.promocode_expired') . '</span>';
                        return;
                    }
                    if ($value->value == 'active') {
                        echo '<span class="badge bg-success">' . __("marketplace::lang.$value->value") . '</span>';
                    } else {
                        echo '<span class="badge bg-danger">' . __("marketplace::lang.$value->value") . '</span>';
                    }
                })
                ->searchable(),

            Column::make(__('admin::home.Date'), 'created_at')
                ->format(function ($value, $row, Column $column) {
                    echo $value ? Carbon::parse($value)->format('j F Y') : '—';
                })
                ->sortable()
                ->searchable(),

            Column::make(__('admin::home.Expire At'), 'expired_at')
                ->format(function ($value, $row, Column $column) {
                    echo $value ? Carbon::parse($value)->format('j F Y') : '—';
                })
                ->sortable()
                ->searchable(),

        ];
    }
}
