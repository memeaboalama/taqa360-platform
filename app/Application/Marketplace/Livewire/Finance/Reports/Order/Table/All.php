<?php

namespace Application\Marketplace\Livewire\Finance\Reports\Order\Table;

use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Repositories\Order\MerchantOrderRepository;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Support\Traits\Datatables\TableConfiguration;

class All extends DataTableComponent
{
    use TableConfiguration;
    public $filters = [];
    public $merchantId;
    protected $model = MerchantOrder::class;
    protected MerchantOrderRepository $orderRepository;
    public $listeners = ['refreshOrderReportMerchant'];

    public function __construct()
    {
        $this->orderRepository = new MerchantOrderRepository(new MerchantOrder());
        parent::__construct();
    }


    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setSearchStatus(false);
    }

    protected function getMerchantId()
    {
        if (app()->bound('_InitialMerchant') && app('_InitialMerchant')) {
            return app('_InitialMerchant');
        }
        if (\Illuminate\Support\Facades\Auth::guard('merchant')->check()) {
            return \Illuminate\Support\Facades\Auth::guard('merchant')->user()->id;
        }
        if (\Illuminate\Support\Facades\Auth::guard('merchant_employee')->check()) {
            return \Illuminate\Support\Facades\Auth::guard('merchant_employee')->user()->merchant_id;
        }
        return null;
    }

    public function mountComponentUtilities()
    {
        $this->merchantId = $this->getMerchantId();
        $this->filters['merchant_id'] = $this->merchantId;
        if (request()->filled('code')) {
            $this->filters['code'] = request()->query('code');
        }
        $this->emit('prepareMerchantOrderExportMark', $this->filters);
        $this->emit('prepareMerchantOrderPdf', $this->filters);
    }

    public function refreshOrderReportMerchant(array $filters = [])
    {
        $this->filters = $filters;
        $this->merchantId = $this->getMerchantId();
        $this->filters['merchant_id'] = $this->merchantId;
        $this->setBuilder($this->builder());
        $this->resetComputedPage();
        $this->emit('prepareMerchantOrderExportMark', $this->filters);
        $this->emit('prepareMerchantOrderPdf', $this->filters);
        $this->emit('refreshDatatable');
    }


    public function builder(): Builder
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['show_financial reports']), 403);
        $this->merchantId = $this->getMerchantId();
        $this->filters['merchant_id'] = $this->merchantId;
        $query = $this->orderRepository->filterOrders($this->filters,
            ['user', 'merchant', 'branch', 'payment', 'merchant.packages'],
            ['*']);
        if (\Illuminate\Support\Facades\Auth::guard('merchant_employee')->check()) {
            $query->forMerchantEmployee(\Illuminate\Support\Facades\Auth::guard('merchant_employee')->user());
        }

        return $query->withCasts(['status' => 'string', 'created_at' => 'string']);
    }

    public function columns(): array
    {
        return [
            Column::make('#', 'id')
                ->hideIf(true),

            Column::make(__('admin::home.code'), 'code')
                ->sortable()
                ->searchable(),

            Column::make(__('admin::home.userName'), 'user_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo $row->user?->name;
                })
                ->eagerLoadRelations()
                ->searchable(),



            Column::make(__('admin::home.Branch Name'), 'merchant_branch_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo $row->branch?->title;
                })
                ->eagerLoadRelations()
                ->searchable(),


            Column::make(__('marketplace::home.product_vat'), 'vat')
                ->format(fn ($value) => number_format((float) $value, 2))
                ->footer(fn ($rows) => number_format($rows->sum('vat'), 2)),

            Column::make(__('admin::home.Order Price'), 'subtotal')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo number_format($row->reportSubtotal, 2);
                })
                ->footer(function($rows) {
                    return __('admin::home.totalOrder') .' : '. number_format($rows->sum('reportSubtotal'), 2) .' '. __('admin::home.SARR');
                })
                ->searchable(),

            Column::make(__('admin::home.discount'), 'discount')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo number_format($value, 2) ;
                })
                ->footer(function($rows) {
                    return __('admin::home.discount') .' : '. number_format($rows->sum(function($row) { return (float) $row->discount; }), 2).' '. __('admin::home.SARR');
                })
                ->searchable(),   
            Column::make(__('admin::home.Discount source and code'))
                ->label(fn ($row) => $row->discountSourceLabel()),
            Column::make(__('admin::home.Total after discount'), 'merchant_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo number_format((float) $row->reportSubtotal - (float) $row->discount, 2) ;
                })
                ->footer(function($rows) {
                    return __('admin::home.Total after discount') .' : '. number_format($rows->sum(function($row) {return (float) $row->reportSubtotal - (float) $row->discount;}), 2). ' ' . __('admin::home.SARR');
                })
                ->searchable(),           

                Column::make(__('admin::home.commission percentage'), 'commission_rate')
                ->sortable()
                ->searchable(),
    
                Column::make(__('admin::home.commission'))
                ->label(fn ($row) => number_format($row->commissionFromSub, 2))
                ->footer(fn ($rows) => number_format($rows->sum('commissionFromSub'), 2)),

            Column::make(__('admin::home.Due to the merchant'), 'merchant_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    return view('marketplace::livewire.finance.reports.order.components.due-details', ['order' => $row]);
                })
                ->footer(function($rows) {
                    return __('admin::home.Due to the merchant') .' : '. MerchantOrder::reportTotal($rows, 'merchantReportDue'). ' ' . __('admin::home.SARR');
                })
                ->searchable(),


            Column::make(__('admin::home.date'), 'created_at')
                ->format(function ($value, $row, Column $column) {
                    echo $row->displayOrderDate('Y-m-d | h:i');
                })
                ->sortable()
                ->searchable(),

            Column::make(__('admin::home.status'), 'status')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo '<span class="badge ' . $row->status_color . '">' . $row->operational_status_label . '</span>';
                })
                ->searchable(),

            Column::make(__('admin::home.payment_method'), 'payment_method')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo '<img width="20px"
                                 src="'.asset("images/paymentMethods/").'/'.$row?->payment_method.'.png"
                                 alt="'.$row?->payment_method.'"
                            /><span class="mx-2">'.$row->payment_method.'</span>';
                })
                ->searchable(),


            Column::make(__('marketplace::home.actions'), 'action')
                ->label(function ($row, Column $column) {
                    return view('marketplace::livewire.order.table.action')->withRow($row);
                })
        ];
    }
}
