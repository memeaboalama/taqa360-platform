<div>
    <div class="hstack gap-2 fs-15">
        @MerchantHasRole(['edit_coupons'])
        <button type="button"
            class="btn btn-sm btn-outline-primary text-nowrap"
            wire:click="$emit('updateMerchantPromocode',{{ $row->id }})"
            title="@lang('admin::home.Edit')"><i class="ri-edit-line" aria-hidden="true"></i> @lang('admin::home.Edit')</button>
        @endMerchantHasRole

        @MerchantHasRole(['delete_coupons'])
        @if($row->status?->value == \App\Support\Enum\StatusEnum::ACTIVE->value)
            <button type="button" class="btn btn-icon btn-sm btn-warning-transparent rounded-pill" title="{{ __('admin::home.deactivate') }}" wire:click="$emit('deleteMerchantPromocode',{{ $row->id }})" ><i class="ri-toggle-line"></i></button>
        @endif
        @endMerchantHasRole
    </div>
</div>
