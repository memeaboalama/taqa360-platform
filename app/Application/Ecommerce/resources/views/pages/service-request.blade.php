@extends('ecommerce::layout.store-layout')

@section('title', __('ecommerce::ecommerce.request_service'))

@section('active-nav', 'home')

@section('content')
    @if (config('app.brand') === 'taqa360')
        @include('ecommerce::partials.service-request-catalog')
    @else
        @include('ecommerce::partials.service-request-form')
    @endif
@endsection
