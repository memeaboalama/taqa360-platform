<?php

namespace Application\Admin\Livewire\Settings\Tabs;

use App\Domain\AppBase\Actions\GeneralSetting\FetchGeneralSettingsAction;
use App\Domain\AppBase\Actions\GeneralSetting\UpdateGeneralSettingAction;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;

class InvoiceIssuer extends Component
{
    use LivewireAlert;

    public $invoice_issuer_name;
    public $invoice_issuer_address;
    public $invoice_issuer_tax_number;

    public function mount(FetchGeneralSettingsAction $fetchGeneralSettingsAction): void
    {
        abort_unless($this->canViewSettings(), 403);
        $settings = $fetchGeneralSettingsAction->handle([
            'invoice_issuer_name',
            'invoice_issuer_address',
            'invoice_issuer_tax_number',
        ]);
        $this->invoice_issuer_name = $settings?->invoice_issuer_name;
        $this->invoice_issuer_address = $settings?->invoice_issuer_address;
        $this->invoice_issuer_tax_number = $settings?->invoice_issuer_tax_number;
    }

    protected function rules(): array
    {
        return [
            'invoice_issuer_name' => 'required|string|max:255',
            'invoice_issuer_address' => 'required|string|max:1000',
            'invoice_issuer_tax_number' => ['required', 'string', 'regex:/^[0-9]{15}$/'],
        ];
    }

    protected function messages(): array
    {
        return ['invoice_issuer_tax_number.regex' => __('admin::home.invoice_issuer_tax_number_format')];
    }

    public function save(UpdateGeneralSettingAction $updateGeneralSettingAction): void
    {
        abort_unless($this->canEditSettings(), 403);
        $data = $this->validate();
        $settings = DB::transaction(fn () => $updateGeneralSettingAction->handle($data));
        $this->invoice_issuer_name = $settings?->invoice_issuer_name;
        $this->invoice_issuer_address = $settings?->invoice_issuer_address;
        $this->invoice_issuer_tax_number = $settings?->invoice_issuer_tax_number;
        $this->alert('success', __('admin::home.data_updated_successfully'));
    }

    private function canViewSettings(): bool
    {
        return Blade::check('AdminHasRole', ['show delivery fees_settings', 'edit delivery fees_settings']);
    }

    private function canEditSettings(): bool
    {
        return Blade::check('AdminHasRole', ['edit delivery fees_settings']);
    }

    public function render()
    {
        return view('admin::livewire.settings.tabs.invoice-issuer');
    }
}
