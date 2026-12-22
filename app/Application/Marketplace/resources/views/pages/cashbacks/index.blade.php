@extends('marketplace::layout.layout')

@section('title',__('marketplace::home.Merchant'). " | " . __('admin::home.Cash back'))
@section('content')

    <div class="row">
        <div class="col-xl-12">
            <div class="card custom-card">
                <div class="card-header justify-content-between">
                    <div class="card-title">
                        @lang('admin::home.Cash back')
                    </div>
                    @MerchantHasRole(['create_cashbacks'])
                    <div class="prism-toggle">
                        <button
                            class="btn btn-primary-light m-1"
                            data-bs-toggle="modal"
                            data-bs-target="#createMerchantCashback">{{__('marketplace::home.Add New')}}<i class="bi bi-plus-lg ms-2"></i></button>
                    </div>
                    @endMerchantHasRole
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <livewire:marketplace::cashback.table.all/>
                    </div>
                </div>
                @MerchantHasRole(['create_cashbacks'])
                    <livewire:marketplace::cashback.modal.create/>
                @endMerchantHasRole
                @MerchantHasRole(['edit_cashbacks'])
                    <livewire:marketplace::cashback.modal.update/>
                @endMerchantHasRole
                @MerchantHasRole(['delete_cashbacks'])
                    <livewire:marketplace::cashback.modal.delete/>
                @endMerchantHasRole
            </div>
        </div>
    </div>

@endsection
