@extends('admin::layout.layout')
@section('title',__('admin::home.admin') . " | " . __('admin::home.Invoice Delivery'))

@section('content')
    <div class="row">
        <div class="col-xl-12">
            <div class="card custom-card">
                @unless($invoiceIssuerConfigured)
                    <div class="card-body">
                        <div class="alert alert-warning mb-0" role="alert">
                            <h5 class="alert-heading">{{ __('admin::home.invoice_issuer_setup_required_title') }}</h5>
                            <p class="mb-2">{{ __('admin::home.invoice_issuer_setup_required') }}</p>
                            <a class="btn btn-primary" href="{{ route('admin:settings.index', ['tab' => 'invoice-issuer']) }}">
                                {{ __('admin::home.open_invoice_issuer_settings') }}
                            </a>
                        </div>
                    </div>
                @else
                <div class="row mb-0">
                    <livewire:admin::finance.reports.driver.invoice.components.filter/>
                </div>

                <div class="card-body ">
                    <div class="table-responsive">
                        <livewire:admin::finance.reports.driver.invoice.table.all/>
                    </div>
                </div>
                @endunless
            </div>
        </div>
    </div>
    @push('js')
        <!-- Date & Time Picker JS -->
        <script src="{{ asset('assets/vendor/libs/flatpickr/flatpickr.min.js')}}"></script>
        <script src="{{ asset('assets/vendor/js/date&time_pickers.js')}}"></script>
        <script>
            flatpickr("#to_date-filter", {});
        </script>
    @endpush
@endsection
