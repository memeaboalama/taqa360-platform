<div class="tab-pane fade p-0 border-0" id="InvoiceIssuer-tab-pane" role="tabpanel" aria-labelledby="InvoiceIssuer-tab" tabindex="0" wire:ignore.self>
    <div class="mt-4">
        <p class="text-muted mb-3">{{ __('admin::home.invoice_issuer_settings_help') }}</p>
        <form wire:submit.prevent="save">
            <div class="row gy-3">
                <div class="col-xl-6">
                    <label for="invoice_issuer_name" class="form-label">{{ __('admin::home.invoice_issuer_name') }} <span class="text-danger">*</span></label>
                    <input id="invoice_issuer_name" type="text" maxlength="255" wire:model.defer="invoice_issuer_name" class="form-control @error('invoice_issuer_name') is-invalid @enderror">
                    @error('invoice_issuer_name')<span class="text-danger">{{ $message }}</span>@enderror
                </div>
                <div class="col-xl-6">
                    <label for="invoice_issuer_tax_number" class="form-label">{{ __('admin::home.invoice_issuer_tax_number') }} <span class="text-danger">*</span></label>
                    <input id="invoice_issuer_tax_number" type="text" inputmode="numeric" maxlength="15" wire:model.defer="invoice_issuer_tax_number" class="form-control @error('invoice_issuer_tax_number') is-invalid @enderror">
                    @error('invoice_issuer_tax_number')<span class="text-danger">{{ $message }}</span>@enderror
                </div>
                <div class="col-12">
                    <label for="invoice_issuer_address" class="form-label">{{ __('admin::home.invoice_issuer_address') }} <span class="text-danger">*</span></label>
                    <textarea id="invoice_issuer_address" rows="3" maxlength="1000" wire:model.defer="invoice_issuer_address" class="form-control @error('invoice_issuer_address') is-invalid @enderror"></textarea>
                    @error('invoice_issuer_address')<span class="text-danger">{{ $message }}</span>@enderror
                </div>
            </div>
            @AdminHasRole(['edit delivery fees_settings'])
            <div class="d-flex justify-content-center mt-4">
                <button type="submit" class="btn btn-primary px-4">@lang('admin::home.Save')</button>
            </div>
            @endAdminHasRole
        </form>
    </div>
</div>
