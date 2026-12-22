<?php

namespace Application\Admin\Controllers\Finance\Reports\Driver;

use App\Domain\MarketPlace\Actions\Dashboard\Order\FetchSingleOrderAction;
use App\Domain\AppBase\Models\GeneralSetting;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Salla\ZATCA\GenerateQrCode;
use Salla\ZATCA\Tags\InvoiceDate;
use Salla\ZATCA\Tags\InvoiceTaxAmount;
use Salla\ZATCA\Tags\InvoiceTotalAmount;
use Salla\ZATCA\Tags\Seller;
use Salla\ZATCA\Tags\TaxNumber;

class InvoiceDeliveryController extends Controller
{
    public function index()
    {
        $settings = GeneralSetting::query()->first();
        $invoiceIssuerConfigured = filled($settings?->invoice_issuer_name)
            && filled($settings?->invoice_issuer_address)
            && filled($settings?->invoice_issuer_tax_number)
            && preg_match('/^[0-9]{15}$/', (string) $settings->invoice_issuer_tax_number) === 1;

        return view('admin::pages.finance.reports.driver.invoice.index', compact('invoiceIssuerConfigured'));
    }

    public function show($orderId, FetchSingleOrderAction $fetchSingleOrderAction)
    {
        $order = $fetchSingleOrderAction
            ->getById($orderId);
        if ($order)
        {
            $date = Carbon::parse($order->created_at)->toIso8601String();
            $settings = GeneralSetting::query()->first();
            if (blank($settings?->invoice_issuer_name)
                || blank($settings?->invoice_issuer_address)
                || preg_match('/^[0-9]{15}$/', (string) $settings?->invoice_issuer_tax_number) !== 1) {
                return redirect()->route('admin:settings.index', ['tab' => 'invoice-issuer'])
                    ->with('invoice_issuer_setup_required', true);
            }
            $logoPath = config('brand.brands.' . config('app.brand') . '.logo');
            $logoFile = $logoPath ? public_path($logoPath) : null;
            $invoiceIssuer = [
                'name' => $settings->invoice_issuer_name,
                'address' => $settings->invoice_issuer_address,
                'tax_number' => $settings->invoice_issuer_tax_number,
                'email' => config('invoice.issuer.email', $settings?->support_email),
                'phone' => config('invoice.issuer.phone', $settings?->support_phone),
                'logo' => $logoFile && is_file($logoFile) ? base64_encode(file_get_contents($logoFile)) : null,
            ];

            $displayQRCode = GenerateQrCode::fromArray([
                new Seller($invoiceIssuer['name']),
                new TaxNumber($invoiceIssuer['tax_number'] ?: ''),
                new InvoiceDate($date),
                new InvoiceTotalAmount($order?->delivery_fee),
                new InvoiceTaxAmount($order->deliveryVat)
            ])->render();
            $html = view('admin::pages.pdf.finance.reports.driver.invoice.index', compact('order', 'displayQRCode', 'invoiceIssuer'))->render();
            // Blade templates saved with a UTF-8 BOM cause mPDF to reject the
            // otherwise valid document as malformed UTF-8.
            $html = preg_replace('/^\xEF\xBB\xBF/', '', $html) ?? $html;
            if (!mb_check_encoding($html, 'UTF-8')) {
                $html = iconv('UTF-8', 'UTF-8//IGNORE', $html) ?: '';
            }

            $defaultConfig = (new ConfigVariables())->getDefaults();
            $defaultFontConfig = (new FontVariables())->getDefaults();
            $pdf = new Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                'default_font' => 'dejavusans',
                'fontDir' => $defaultConfig['fontDir'],
                'fontdata' => $defaultFontConfig['fontdata'],
                'autoScriptToLang' => true,
                'autoLangToFont' => true,
            ]);
            $pdf->SetDirectionality('rtl');
            $pdf->WriteHTML($html);

            return response($pdf->Output('Delivery Invoice.pdf', \Mpdf\Output\Destination::STRING_RETURN), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="Delivery Invoice.pdf"',
            ]);
        }else{
            abort(404);
        }

    }
}
