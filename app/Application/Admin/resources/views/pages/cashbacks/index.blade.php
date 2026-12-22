@extends('admin::layout.layout')
@section('title',__('admin::home.admin') . " | " . __('admin::home.Cash back'))

@section('content')

    <div class="row">
        <div class="col-xl-12">
            <div class="card custom-card">
                <div class="card-header justify-content-between">
                    <div class="card-title">
                        @lang('admin::home.Cash back')
                    </div>
                    
                    @AdminHasRole(['create_cashbacks'])
                    <div class="prism-toggle">
                        <button
                            class="btn btn-primary-light m-1"
                            data-bs-toggle="modal"
                            data-bs-target="#createCashBack">{{__('admin::home.Add New')}}<i class="bi bi-plus-lg ms-2"></i></button>
                    </div>
                    @endAdminHasRole
                 
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                         <livewire:admin::cash-back.table.all/> 
                    </div>
                </div>

                @AdminHasRole(['create_cashbacks'])
                <livewire:admin::cash-back.modal.create/> 
                @endAdminHasRole

                @AdminHasRole(['edit_cashbacks'])
                <livewire:admin::cash-back.modal.update/> 
                @endAdminHasRole

                @AdminHasRole(['delete_cashbacks'])
                <livewire:admin::cash-back.modal.delete/> 
                @endAdminHasRole
                @AdminHasRole(['edit_cashbacks'])
                <livewire:admin::cash-back.modal.enable/> 
                @endAdminHasRole


            </div>
        </div>
    </div>

@endsection
