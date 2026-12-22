<?php

namespace Application\Admin\Livewire\Finance\Reports\Order\Merchant\Table;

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
    protected $model = MerchantOrder::class;
    protected MerchantOrderRepository $orderRepository;
    public $listeners = ['refreshOrderReport'];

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

    public function refreshOrderReport(array $filters = [])
    {
        $this->filters = $filters;
        $this->setBuilder($this->builder());
        $this->emit('prepareMerchantOrderExport', $this->filters);
        $this->emit('prepareMerchantOrderPdf', $this->filters);
        $this->emit('refreshDatatable');
    }


    public function builder(): Builder
    {
        return $this->orderRepository->filterOrders(
            $this->filters,
            ['user', 'merchant', 'branch', 'payment', 'merchant.packages', 'promocode']
        )->withCasts(['status' => 'string', 'created_at' => 'string']);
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

            Column::make(__('admin::home.Merchant'), 'merchant_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo $row->merchant?->company_name;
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
                ->footer(function ($rows) {
                    return __('admin::home.Order Price') . ' : ' . number_format($rows->sum('reportSubtotal'), 2) . ' ' . __('admin::home.SARR');
                })
                ->searchable(),

            Column::make(__('admin::home.code'), 'merchant_id')
                ->hideIf(true),


            Column::make(__('admin::home.Admin Discount'))
                ->label(fn ($row) => number_format((float) $row->discount - $row->merchantFundedDiscount, 2))
                ->footer(fn ($rows) => number_format($rows->sum('discount') - $rows->sum('merchantFundedDiscount'), 2)),

            Column::make(__('admin::home.Discount source and code'))
                ->label(fn ($row) => $row->discountSourceLabel()),

            Column::make(__('admin::home.Merchant Discount'))
                ->label(fn ($row) => number_format($row->merchantFundedDiscount, 2))
                ->footer(fn ($rows) => number_format($rows->sum('merchantFundedDiscount'), 2)),

            Column::make(__('admin::home.Total after discount merchants'))
                ->label(fn ($row) => number_format((float) $row->reportSubtotal - $row->merchantFundedDiscount, 2))
                ->footer(fn ($rows) => number_format($rows->sum('reportSubtotal') - $rows->sum('merchantFundedDiscount'), 2)),

            Column::make(__('admin::home.commission percentage'), 'commission_rate')
            ->sortable()
            ->searchable(),

            Column::make(__('admin::home.commission'))
                ->label(fn ($row) => number_format($row->commissionFromSub, 2))
                ->footer(fn ($rows) => number_format($rows->sum('commissionFromSub'), 2)),

            Column::make(__('admin::home.Payment paid'), 'merchant_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo $row?->refPayment?->amountFormat;
                })
                ->searchable(),
            Column::make(__('admin::home.Payment Commission'), 'merchant_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo $row?->PaymentCommission;
                })

                ->footer(function ($rows) {
                    return __('admin::home.Payment Commission') . ' : ' . MerchantOrder::reportTotal($rows, 'reportPaymentCommission') . ' ' . __('admin::home.SARR');
                })
                ->searchable(),

            Column::make(__('admin::home.RefundpaymentAmount'), 'merchant_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo $row?->refundpaymentSum;
                }),


            Column::make(__('admin::home.Due to the merchant'), 'merchant_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo MerchantOrder::reportAmount($row->merchantReportDue);
                })

                ->footer(function ($rows) {
                    return __('admin::home.Due to the merchant') . ' : ' . MerchantOrder::reportTotal($rows, 'merchantReportDue') . ' ' . __('admin::home.SARR');
                })
                ->searchable(),


            Column::make(__('admin::home.date'), 'created_at')
                ->format(function ($value, $row, Column $column) {
                    echo $row->displayOrderDate('Y m d - h:i');
                })
                ->sortable()
                ->searchable(),

            Column::make(__('admin::home.status'), 'status')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo '<span class="badge ' . $row->status_color . '">' . $row->status_label . '</span>';
                })
                ->searchable(),

            Column::make(__('admin::home.payment_method'), 'payment_method')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    if ($row?->refPayment?->source_company) {
                        echo '<img width="20px"
                                 src="' . asset("images/paymentMethods/") . '/' . $row?->refPayment?->source_company . '.png"
                                 alt="' . $row?->refPayment?->source_company . '"
                            /><span class="mx-2">' . $row?->refPayment?->source_company . '</span>';
                    } else {
                        echo
                        '<img width="20px" src="' . asset("images/paymentMethods/") . '/' . $row?->payment_method . '.png"
                                 alt="' . $row?->payment_method . '"
                            /><span class="mx-2">' . $row?->payment_method . '</span>';
                    }
                })
                ->searchable(),
                Column::make(__('admin::home.Cash back'), 'cash_back')
                ->sortable()
                ->searchable(),
            // Column::make(__('admin::home.Transaction ID'), 'merchant_id')
            //     ->sortable()
            //     ->format(function ($value, $row, Column $column) {
            //         echo $row->refPayment?->payment_id;
            //     })
            //     ->searchable(),

            Column::make(__('admin::home.actions'), 'action')
                ->label(function ($row, Column $column) {
                    return view('admin::livewire.order.table.action')->withRow($row);
                }),

            Column::make(__('admin::home.Payment Id'), 'merchant_id')
                ->sortable()
                ->format(function ($value, $row, Column $column) {
                    echo $row?->refPayment?->payment_id;
                })
                ->searchable(),
        ];
    }
}
