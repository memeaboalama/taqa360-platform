@extends('marketplace::layout.layout')
@section('title',__('admin::main.home.admin') . " | " . __('admin::main.lang.products'))

@section('content')

    <div class="row">
        <div class="col-xl-12">
            <div class="card custom-card">
                <div class="card-header justify-content-between">
                    <div class="row mb-0">
                        <livewire:marketplace::product.table.filter/>
                    </div>

                    @MerchantHasRole(['create_products'])
                    <div class="prism-toggle">
                        <button
                            class="btn btn-primary-light m-1"
                            data-bs-toggle="modal"
                            data-bs-target="#createProduct">
                            {{ __('admin::main.actions.create') }} <i class="bi bi-plus-lg ms-2"></i>
                        </button>
                    </div>
                    @endMerchantHasRole
                </div>

                <div class="card-body">
                    <div class="table-responsive">
                        @MerchantHasRole(['show_products'])
                        <livewire:marketplace::product.table.all/>
                        @endMerchantHasRole
                    </div>
                </div>

                @MerchantHasRole(['create_products'])
                <livewire:marketplace::product.modal.create />
                @endMerchantHasRole


                @MerchantHasRole(['show_products'])
                <livewire:marketplace::product.modal.show />
                @endMerchantHasRole

                @MerchantHasRole(['delete_products'])
                <livewire:marketplace::product.modal.delete/>
                @endMerchantHasRole
            </div>
        </div>
    </div>

@endsection
