<?php

namespace App\Application\Admin\Exports\Orders;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class MerchantOrderExport implements FromCollection, WithHeadings, WithColumnFormatting
{
    public $orders;
    /**
     * @return \Illuminate\Support\Collection
     */
    public function __construct($orders, private bool $merchantReport = false)
    {
        $this->orders = $orders;
    }

    public function collection()
    {
        $orders = $this->orders->map(function ($order) {
            return [
                'id' => $order->id,
                'code' => $order->code,
                'userName' => $order->user?->name,
                //    'userPhone' => $order->user?->PhoneNumber,
                'userPhone' => $order->user?->phone_number,
                'Merchant' => $order->merchant?->company_name,
                'Branch Name' => $order->branch?->title,
                //    'Promocode' => $order->promocode,
                'Discount source and code' => $order->discountSourceLabel(),
                'Order Price' => $order->reportSubtotal,
                'product_vat' => (float) $order->vat,
                'Admin Discount' => number_format((float) $order->discount - $order->merchantFundedDiscount, 2),
                'Merchant Discount' => number_format($order->merchantFundedDiscount, 2),
                'Total after Merchant Discount' => number_format((float) $order->reportSubtotal - $order->merchantFundedDiscount, 2),
                'commission percentage' => (float) ($order->commission_rate ?? 0),
                'commission' => number_format($order->commissionFromSub, 2),
                //    'Payment Id' => $order->payment?->payment_id,
                // 'Payment Paid' => $order->payment?->amountFormat,
                // 'Payment Commission' => $order->payment?->PaymentCommission,
                'Payment Id' => $order->refPayment?->payment_id,
                'Payment Paid' => $order->refpayment
                    ? round((float) ($order->refpayment->captured ?: $order->refpayment->amount) / 100, 2)
                    : 0.0,
                //    'Payment Commission' => $order->refpayment?->PaymentCommission,
                'Payment Commission' => $order->PaymentCommission,
                'Due to the merchant' => $order::reportAmount($this->merchantReport ? $order->merchantReportDue : $order->dueToMerchantFromSub),
                'date' => $order->displayOrderDate('Y m d - H:i:s'),
                'status' => $order->operational_status_label,
                'payment_method' => $order->payment_method,
                'cash_back' =>$order->cash_back ,
                //    'discount' => $order->discount,
                //    'Total after Discount' => $order->reportSubtotal - $order->discount,
                'change_status_by' => $order->ordersHistoryLastStatusChangeBy,
            ];
        });
        return collect($orders);
    }
    public function headings(): array
    {
        return [
            "#",
            __('admin::home.code'),
            __('admin::home.userName'),
            __('admin::home.phone'),
            __('admin::home.Merchant'),
            __('admin::home.Branch Name'),
            __('admin::home.Discount source and code'),
            __('admin::home.Order Price'),
            __('marketplace::home.product_vat'),
            __('admin::home.Admin Discount'),
            __('admin::home.Merchant Discount'),
            __('admin::home.Total after discount merchants'),
            __('admin::home.commission percentage'),
            __('admin::home.commission'),
            __('admin::home.Payment Id'),
            __('admin::home.Payment paid'),
            __('admin::home.Payment Commission'),
            __('admin::home.Due to the merchant'),
            __('admin::home.date'),
            __('admin::home.status'),
            __('admin::home.payment_method'),
            __('admin::home.Cash back'),
            __('admin::home.last_status_action'),
            // __('admin::home.discount'),
            // __('admin::home.Total after discount'),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'P' => NumberFormat::FORMAT_NUMBER_00,
        ];
    }
}
