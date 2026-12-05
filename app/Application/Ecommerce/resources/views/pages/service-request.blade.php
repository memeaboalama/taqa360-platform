@extends('ecommerce::layout.store-layout')

@section('title', __('ecommerce::ecommerce.request_service'))

@section('active-nav', config('app.brand') === 'taqa360' ? 'services' : 'home')

@section('content')
    @if (config('app.brand') === 'taqa360')
        @if (request()->boolean('form'))
            @include('ecommerce::partials.taqa-service-request-form')
        @else
            @include('ecommerce::partials.service-request-catalog')
        @endif
    @else
        @include('ecommerce::partials.service-request-form')
    @endif
@endsection
