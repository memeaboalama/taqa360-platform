@extends('admin::layout.layout')
@section('title',__('admin::home.admin') . " | " . __('admin::home.showOrder'))

@include('marketplace::pages.orders.partials.styles')

@section('content')
    <div id="merchant-order-show">
        @if($order->merchant_id && auth('admin')->user()?->type === 'admin')
            <div class="mb-3 text-end">
                <a class="btn btn-outline-primary" href="{{ route('admin:merchant-payouts.index', ['merchant_id' => $order->merchant_id]) }}">صرف مستحقات التجار</a>
            </div>
        @endif
        <livewire:admin::order.table.details :order="$order" :orderServices="$order->services" :orderUser="$orderUser" :address="$address" />
    </div>
@endsection
