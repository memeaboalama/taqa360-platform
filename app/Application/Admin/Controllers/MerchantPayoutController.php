<?php

namespace App\Application\Admin\Controllers;

use App\Domain\MarketPlace\Models\Merchant;
use App\Domain\MarketPlace\Models\MerchantPayoutBatch;
use App\Domain\MarketPlace\Services\MerchantPayoutWorkflow;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MerchantPayoutController extends Controller
{
    public function index(Request $request, MerchantPayoutWorkflow $workflow)
    {
        $this->authorizeAccess();
        $merchants = Merchant::query()->orderBy('company_name')->get(['id', 'company_name']);
        $merchant = $request->filled('merchant_id') ? Merchant::query()->findOrFail($request->integer('merchant_id')) : null;
        $orders = $merchant ? $workflow->eligibleOrders($merchant->id) : collect();
        $batches = MerchantPayoutBatch::query()->with(['merchant', 'items.order'])
            ->latest('id')->paginate(25);

        return view('admin::pages.finance.merchant-payouts.index', compact('merchants', 'merchant', 'orders', 'batches'));
    }

    public function store(Request $request, MerchantPayoutWorkflow $workflow)
    {
        $this->authorizeAccess(true);
        $data = $request->validate([
            'merchant_id' => ['required', 'integer', 'exists:merchants,id'],
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['required', 'integer', 'distinct', 'exists:merchant_orders,id'],
            'method' => ['required', 'in:bank_transfer,cash,other'],
            'beneficiary_name' => ['required', 'string', 'max:255'],
            'beneficiary_account' => ['required', 'string', 'max:2000'],
            'payout_date' => ['required', 'date'],
            'reference' => ['required', 'string', 'max:255'],
            'proof' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        if ($data['method'] === 'bank_transfer') {
            $approvedIban = Merchant::query()->findOrFail($data['merchant_id'])->approvedIban?->iban;
            if (!$approvedIban || !hash_equals((string) $approvedIban, trim($data['beneficiary_account']))) {
                throw ValidationException::withMessages(['beneficiary_account' => 'يجب أن يطابق الحساب البنكي حساب التاجر المعتمد.']);
            }
        }
        $data['proof_path'] = $request->file('proof')->store('merchant-payout-proofs', 'settlement_proofs');
        $workflow->create($data, (int) auth('admin')->id());

        return redirect()->route('admin:merchant-payouts.index', ['merchant_id' => $data['merchant_id']])
            ->with('success', __('admin::home.merchant_payout_created'));
    }

    public function approve(MerchantPayoutBatch $batch, MerchantPayoutWorkflow $workflow)
    {
        $this->authorizeAccess(true);
        $workflow->approve($batch, (int) auth('admin')->id());

        return back()->with('success', __('admin::home.merchant_payout_approved'));
    }

    public function proof(MerchantPayoutBatch $batch)
    {
        $this->authorizeAccess();
        abort_unless($batch->proof_path && Storage::disk('settlement_proofs')->exists($batch->proof_path), 404);
        return Storage::disk('settlement_proofs')->download($batch->proof_path);
    }

    private function authorizeAccess(bool $edit = false): void
    {
        abort_unless(auth('admin')->check() && (auth('admin')->user()->type === 'admin'
            || (!$edit && Blade::check('AdminHasRole', ['show merchant order report_reports']))), 403);
    }
}
