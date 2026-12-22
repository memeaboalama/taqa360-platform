<details>
    <summary>{{ $order::reportAmount($order->merchantReportDue) }}</summary>
    <div class="text-start text-wrap" style="min-width: 14rem">
        <div>{{ __('admin::home.Order Price') }}: {{ number_format($order->reportSubtotal, 2) }}</div>
        <div>{{ __('marketplace::home.product_vat') }}: {{ number_format((float) $order->vat, 2) }}</div>
        <div>{{ __('marketplace::home.merchant_gross') }}: {{ number_format($order->merchantGross, 2) }}</div>
        <div>{{ __('marketplace::home.report_store_discount') }}: {{ number_format($order->merchantFundedDiscount, 2) }}</div>
        <div>{{ __('marketplace::home.commission') }}: {{ number_format($order->commissionFromSub, 2) }}</div>
        <div>{{ __('marketplace::home.payment_fee') }}: {{ $order->PaymentCommission }}</div>
        <div>{{ __('marketplace::home.report_refunded') }}: {{ number_format($order->reportStoreRefund, 2) }}</div>
        @if($order->reportPaymentCommission === null)
            <small class="d-block">{{ __('marketplace::home.fee_unavailable') }}</small>
        @endif
        @if($order->merchantReportDue === 0.0 && $order->dueToMerchantFromSub != 0)
            <small class="d-block">{{ __('marketplace::home.report_zero_due_note') }}</small>
        @endif
    </div>
</details>
