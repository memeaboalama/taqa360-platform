<?php

namespace Application\Marketplace\Livewire\Finance\Reports\Order\Components;

use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Models\PaymentCorrectionRequest;
use App\Domain\MarketPlace\Services\OrderPaymentLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithPagination;

class CollectionSettlement extends Component
{
    use WithPagination;

    public $code = '';
    public $fromDate = '';
    public $toDate = '';
    public $collectionStatus = '';
    public $settlementStatus = '';

    private const PAGE = 'settlementPage';

    protected $paginationTheme = 'bootstrap';

    public function mount(): void
    {
        $this->code = (string) request()->query('code', '');
    }

    public function applyFilters(): void
    {
        $this->validate([
            'code' => ['nullable', 'string', 'max:255'],
            'fromDate' => ['nullable', 'date'],
            'toDate' => ['nullable', 'date', 'after_or_equal:fromDate'],
            'collectionStatus' => ['nullable', 'in:collected,not_collected'],
            'settlementStatus' => ['nullable', 'in:not_submitted,pending_review,approved'],
        ]);

        $this->resetPage(self::PAGE);
    }

    public function clearFilters(): void
    {
        $this->reset('code', 'fromDate', 'toDate', 'collectionStatus', 'settlementStatus');
        $this->resetValidation();
        $this->dispatchBrowserEvent('merchant-report-code-cleared');
        $this->resetPage(self::PAGE);
    }

    private function merchantId(): ?int
    {
        if (Auth::guard('merchant_employee')->check()) {
            return (int) Auth::guard('merchant_employee')->user()->merchant_id;
        }

        if (Auth::guard('merchant')->check()) {
            return (int) Auth::guard('merchant')->id();
        }

        if (app()->bound('_InitialMerchant') && app('_InitialMerchant')) {
            return (int) app('_InitialMerchant');
        }

        return null;
    }

    private function scopedQuery(): Builder
    {
        $merchantId = $this->merchantId();
        $relations = ['branch', 'settlement'];
        if (Schema::hasTable('merchant_payout_items') && Schema::hasTable('merchant_payout_batches')) {
            $relations[] = 'payoutItems.batch';
        }
        $query = MerchantOrder::query()
            ->where('merchant_id', $merchantId ?: 0)
            ->with($relations);

        if (Auth::guard('merchant_employee')->check()) {
            $query->forMerchantEmployee(Auth::guard('merchant_employee')->user());
        }

        if (filled($this->code)) {
            $query->where('code', 'like', '%' . trim($this->code) . '%');
        }

        if (filled($this->fromDate)) {
            $query->whereDate('created_at', '>=', $this->fromDate);
        }

        if (filled($this->toDate)) {
            $query->whereDate('created_at', '<=', $this->toDate);
        }

        if ($this->collectionStatus === 'collected') {
            $query->where(function (Builder $query): void {
                $query->whereHas('payment', $this->confirmedPaymentConstraint())
                    ->orWhereIn('merchant_orders.id', $this->approvedCollectionCorrections());
            });
        } elseif ($this->collectionStatus === 'not_collected') {
            $query->whereDoesntHave('payment', $this->confirmedPaymentConstraint())
                ->whereNotIn('merchant_orders.id', $this->approvedCollectionCorrections());
        }

        if ($this->settlementStatus === 'approved') {
            $query->whereHas('settlement', fn (Builder $settlement) => $settlement->where('status', 'approved'));
        } elseif ($this->settlementStatus === 'pending_review') {
            $query->whereHas('settlement', fn (Builder $settlement) => $settlement
                ->whereNotIn('status', ['approved', 'returned', 'rejected']));
        } elseif ($this->settlementStatus === 'not_submitted') {
            $query->where(function (Builder $query): void {
                $query->whereDoesntHave('settlement')
                    ->orWhereHas('settlement', fn (Builder $settlement) => $settlement
                        ->whereIn('status', ['returned', 'rejected']));
            });
        }

        return $query;
    }

    private function confirmedPaymentConstraint(): \Closure
    {
        return static function (Builder $payments): void {
            $payments->whereIn('status', ['paid', 'success'])
                ->where(function (Builder $payments): void {
                    $payments->whereNotIn('merchant_orders.payment_method', [
                        'cod',
                        'cash',
                        'cash_on_delivery',
                        'cashondelivery',
                    ])->orWhere('source_message', MerchantOrder::COD_COLLECTION_CONFIRMATION_MESSAGE);
                })
                ->where(function (Builder $payments): void {
                    $payments->where('captured', '>', 0)
                        ->orWhere('amount', '>', 0);
                });
        };
    }

    private function approvedCollectionCorrections(): \Illuminate\Database\Eloquent\Builder
    {
        return PaymentCorrectionRequest::query()
            ->select('order_id')
            ->where('movement_type', 'collection')
            ->where('status', 'approved');
    }

    private function merchantEntitlement(MerchantOrder $order): ?array
    {
        $amount = $order->merchantReportDue;
        if ($amount === null) {
            return null;
        }

        return [
            'amount' => $amount,
            'deductions' => [
                'commission' => $order->commissionFromSub,
                'discount' => $order->merchantFundedDiscount,
                'payment_fee' => $order->reportPaymentCommission,
                'refund' => $order->reportStoreRefund,
            ],
        ];
    }

    private function reportRow(MerchantOrder $order, OrderPaymentLedger $ledger): array
    {
        $financial = $ledger->forOrder($order);
        $entitlement = $this->merchantEntitlement($order);
        $payoutItems = Schema::hasTable('merchant_payout_items') ? $order->payoutItems : collect();
        $paidItem = $payoutItems->first(fn ($item) => $item->batch?->status === 'approved');
        $reservedItem = $payoutItems->first(fn ($item) => $item->batch?->status === 'pending_approval');
        $cashMethod = in_array(strtolower((string) $order->payment_method), ['cod', 'cash', 'cash_on_delivery', 'cashondelivery'], true);
        $payoutBlocked = $order->pendingReturn()->exists()
            || $order->displayStatus()?->value !== 'completed'
            || ($entitlement['amount'] ?? 0) <= 0;
        $payoutStatus = $paidItem
            ? __('marketplace::home.payout_paid') . ' #' . $paidItem->batch_id
            : ($reservedItem ? __('marketplace::home.payout_pending_approval') :
                ($payoutBlocked ? __('marketplace::home.payout_blocked') : (($cashMethod && $order->settlement?->status !== 'approved')
                    ? __('marketplace::home.payout_waiting_remittance')
                    : __('marketplace::home.payout_available'))));

        return [
            'order' => $order,
            'gross' => $financial['due'],
            'collected' => $financial['collected'],
            'refunded' => $financial['refunded'],
            'net_collected' => round($financial['collected'] - $financial['refunded'], 2),
            'collection_status' => $financial['payment_label'],
            'settlement_status' => $financial['settlement_status'],
            'settlement_number' => $financial['settlement_number'],
            'merchant_due' => $entitlement['amount'] ?? null,
            'deductions' => $entitlement['deductions'] ?? null,
            'payout_status' => $payoutStatus,
        ];
    }

    private function periodTotals(OrderPaymentLedger $ledger): array
    {
        $totals = [
            'orders' => 0,
            'gross' => 0.0,
            'collected' => 0.0,
            'refunded' => 0.0,
            'net_collected' => 0.0,
            'merchant_due' => 0.0,
            'merchant_due_defined' => true,
            'payout_waiting_remittance' => 0.0,
            'payout_available' => 0.0,
            'payout_paid' => 0.0,
            'payout_blocked' => 0.0,
        ];

        $this->scopedQuery()
            ->reorder()
            ->chunkById(100, function ($orders) use ($ledger, &$totals): void {
                foreach ($orders as $order) {
                    $financial = $ledger->forOrder($order);
                    $entitlement = $this->merchantEntitlement($order);
                    $totals['orders']++;
                    $totals['gross'] += $financial['due'];
                    $totals['collected'] += $financial['collected'];
                    $totals['refunded'] += $financial['refunded'];
                    $totals['net_collected'] += $financial['collected'] - $financial['refunded'];

                    if ($entitlement === null) {
                        $totals['merchant_due_defined'] = false;
                    } else {
                        $totals['merchant_due'] += $entitlement['amount'];
                    }
                    $payoutItems = Schema::hasTable('merchant_payout_items') ? $order->payoutItems : collect();
                    if ($payoutItems->contains(fn ($item) => $item->batch?->status === 'approved')) {
                        $totals['payout_paid'] += (float) $payoutItems->first(fn ($item) => $item->batch?->status === 'approved')->amount;
                    } elseif ($payoutItems->contains(fn ($item) => $item->batch?->status === 'pending_approval')) {
                        // Reserved in a payout awaiting separate approval.
                    } elseif ($order->pendingReturn()->exists() || $order->displayStatus()?->value !== 'completed') {
                        $totals['payout_blocked'] += (float) ($order->merchantReportDue ?? 0);
                    } elseif (in_array(strtolower((string) $order->payment_method), ['cod', 'cash', 'cash_on_delivery', 'cashondelivery'], true)
                        && $order->settlement?->status !== 'approved') {
                        $totals['payout_waiting_remittance'] += (float) ($order->merchantReportDue ?? 0);
                    } else {
                        $totals['payout_available'] += (float) ($order->merchantReportDue ?? 0);
                    }
                }
            });

        foreach (['gross', 'collected', 'refunded', 'net_collected', 'merchant_due', 'payout_waiting_remittance', 'payout_available', 'payout_paid', 'payout_blocked'] as $amount) {
            $totals[$amount] = round($totals[$amount], 2);
        }

        if (!$totals['merchant_due_defined']) {
            $totals['merchant_due'] = null;
        }

        return $totals;
    }

    public function render(): \Illuminate\Contracts\View\View
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['settlements_financial reports']), 403);
        $ledger = app(OrderPaymentLedger::class);
        $orders = $this->scopedQuery()->orderByDesc('id')->paginate(15, ['*'], self::PAGE);
        $orders->setCollection($orders->getCollection()->map(
            fn (MerchantOrder $order): array => $this->reportRow($order, $ledger)
        ));

        return view('marketplace::livewire.finance.reports.order.components.collection-settlement', [
            'orders' => $orders,
            'totals' => $this->periodTotals($ledger),
        ]);
    }
}
