<?php

namespace App\Domain\MarketPlace\Services;

use App\Domain\AppBase\Models\GeneralSetting;
use App\Domain\MarketPlace\Models\MerchantOrder;
use Domain\AppBase\Models\Payment;
use Illuminate\Support\Facades\DB;

final class GatewayFees
{
    public const FIELDS = ['visa_commission', 'master_commission', 'mada_commission', 'apple_commission', 'stc_commission'];

    public static function preserveCurrentRates(): void
    {
        $settings = GeneralSetting::query()->lockForUpdate()->findOrFail(1);
        DB::table('gateway_rate_history')->insert([
            'valid_until' => now()->startOfSecond()->format('Y-m-d H:i:s.u'),
            'rates' => json_encode($settings->only(self::FIELDS), JSON_THROW_ON_ERROR),
        ]);
    }

    private static function rates(MerchantOrder $order): array
    {
        // The first change after creation holds the rates in force for this order.
        $created = $order->displayOrderDate('Y-m-d H:i:s.u');
        if ($created !== '—') {
            $json = DB::table('gateway_rate_history')
                ->where('valid_until', '>', $created)
                ->orderBy('valid_until')->orderBy('id')->value('rates');
            if ($json !== null) {
                return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            }
        }

        return GeneralSetting::query()->find(1, self::FIELDS)?->only(self::FIELDS) ?? [];
    }

    private static function field(Payment $payment, MerchantOrder $order): ?string
    {
        foreach ([$payment->source_type, $payment->source_company, $order->payment_method] as $source) {
            $field = match (preg_replace('/[^a-z0-9]/', '', strtolower((string) $source))) {
                'visa' => 'visa_commission',
                'master', 'mastercard' => 'master_commission',
                'mada' => 'mada_commission',
                'applepay' => 'apple_commission',
                'stcpay' => 'stc_commission',
                default => null,
            };
            if ($field) {
                return $field;
            }
        }

        return null;
    }

    public static function forOrder(MerchantOrder $order): ?float
    {
        if (MerchantOrder::isCashOnDeliveryMethod($order->payment_method)) {
            return 0.0;
        }

        $payments = Payment::query()->where('payable_id', $order->id)
            ->whereIn('payable_type', [$order->getMorphClass(), MerchantOrder::class])
            ->orderBy('id')->get()
            ->filter(fn (Payment $payment) => OrderPaymentLedger::isConfirmedPayment($order, $payment))
            ->keyBy('payment_id');
        $rates = null;
        $fees = 0;
        foreach ($payments as $payment) {
            $paid = (int) ($payment->captured ?: $payment->amount);
            if ($paid <= 0) {
                continue;
            }
            $field = self::field($payment, $order);
            $rates ??= self::rates($order);
            if (!$field || !isset($rates[$field])) {
                return null;
            }
            // Minor units: one SAR per transaction plus the percentage, then fee VAT.
            $fees += (int) round((100 + $paid * (float) $rates[$field] / 100) * 1.15);
        }

        return $fees / 100;
    }
}
