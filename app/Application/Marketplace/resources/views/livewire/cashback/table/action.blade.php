<div>
    <div class="hstack gap-2 fs-15">
        @MerchantHasRole(['edit_cashbacks'])
        <a
            class="btn btn-icon btn-sm btn-info-transparent rounded-pill btn-data-loading"
            data-loading-target="#updateMerchantCashback"
            wire:click="$emit('updateMerchantCashback',{{ $row->id }})"
            title="@lang('admin::home.Edit')"><i class="ri-edit-line"></i></a>
        @endMerchantHasRole

        @MerchantHasRole(['delete_cashbacks'])
        @if($row->status?->value == \App\Support\Enum\StatusEnum::ACTIVE->value)
            <a href="javascript:void(0);" class="btn btn-icon btn-sm btn-warning-transparent rounded-pill" title="{{ __('admin::home.deactivate') }}" wire:click="$emit('deleteMerchantCashback',{{ $row->id }})" ><i class="ri-toggle-line"></i></a>
        @endif
        @endMerchantHasRole
    </div>
</div>
