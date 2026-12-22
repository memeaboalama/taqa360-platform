@php
    $currency = static fn ($amount) => number_format((float) $amount, 2) . ' ر.س';
    $deliveryTotal = round((float) ($order->delivery_fee ?? 0), 2);
    $deliveryVat = round((float) ($order->deliveryVat ?? 0), 2);
    $deliveryBase = round(max(0, $deliveryTotal - $deliveryVat), 2);
    $deliveryDiscount = round((float) ($order->delivery_fee_discount ?? 0), 2);
    $deliverySubtotal = round($deliveryBase + $deliveryDiscount, 2);
    $invoiceDate = \Illuminate\Support\Carbon::parse($order->created_at);
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<title>فاتورة خدمة التوصيل - {{ $order->code }}</title>
<style>
@font-face{font-family:CairoInvoice;font-style:normal;font-weight:400;src:url("data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/Cairo/Cairo-Regular.ttf'))) }}") format('truetype')}
@font-face{font-family:CairoInvoice;font-style:normal;font-weight:700;src:url("data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/Cairo/Cairo-Bold.ttf'))) }}") format('truetype')}
@page{margin:12mm}*{box-sizing:border-box}body{margin:0;color:#203449;font-family:CairoInvoice,sans-serif;font-size:10pt}.header{width:100%;border-bottom:2px solid #1d6393;padding-bottom:8mm}.header td{vertical-align:top}.logo{width:35mm;height:20mm;object-fit:contain}.issuer{color:#536578;font-size:9pt;line-height:1.8}.title{color:#173b59;font-size:19pt;font-weight:bold;margin:0}.subtitle{color:#65788b;font-size:10pt;margin:1mm 0 4mm}.meta,.party,.lines,.bottom,.summary{width:100%;border-collapse:collapse}.meta{margin:7mm 0 5mm}.meta td{width:50%;padding:2.5mm 3mm;border:1px solid #dce5ed}.label{display:block;color:#718195;font-size:8pt}.value{display:block;margin-top:1mm;font-weight:bold}.party{margin:3mm 0 6mm}.party td{width:50%;padding:3mm;background:#f5f8fb;border:1px solid #e1e8ef}.lines{margin-top:4mm}.lines th{background:#eaf2f8;color:#284c69;font-size:9pt;text-align:right}.lines th,.lines td{padding:3mm;border:1px solid #d9e2ea}.money{direction:ltr;text-align:left;white-space:nowrap}.bottom{margin-top:6mm}.bottom td{vertical-align:top}.summary{width:65%}.summary td{padding:2mm 3mm;border-bottom:1px solid #e3eaf0}.summary tr.total td{border-top:2px solid #1d6393;border-bottom:0;color:#173b59;font-size:12pt;font-weight:bold}.qr{width:35%;text-align:center}.qr img{width:32mm;height:32mm}.note{margin-top:6mm;color:#718195;font-size:8pt}
</style></head>
<body>
<table class="header"><tr><td style="width:57%"><h1 class="title">فاتورة خدمة التوصيل</h1><p class="subtitle">Delivery service invoice</p><div class="issuer">{{ $invoiceIssuer['name'] }}<br>@if(!empty($invoiceIssuer['address'])){{ $invoiceIssuer['address'] }}<br>@endif @if(!empty($invoiceIssuer['phone']))هاتف: {{ $invoiceIssuer['phone'] }}<br>@endif @if(!empty($invoiceIssuer['email'])){{ $invoiceIssuer['email'] }}<br>@endif الرقم الضريبي: {{ $invoiceIssuer['tax_number'] }}</div></td><td style="width:43%;text-align:left">@if(!empty($invoiceIssuer['logo']))<img class="logo" src="data:image/png;base64,{{ $invoiceIssuer['logo'] }}" alt="شعار المنصة">@endif</td></tr></table>
<table class="meta"><tr><td><span class="label">رقم الفاتورة</span><span class="value">DLV-{{ $order->code }}</span></td><td><span class="label">تاريخ الإصدار</span><span class="value">{{ $invoiceDate->format('Y-m-d H:i') }}</span></td></tr><tr><td><span class="label">رقم الطلب</span><span class="value">#{{ $order->code }}</span></td><td><span class="label">المتجر</span><span class="value">{{ $order->merchant?->company_name ?: $order->merchant_name ?: '—' }}</span></td></tr></table>
<table class="party"><tr><td><span class="label">العميل</span><span class="value">{{ $order->client_name ?: $order->user?->name ?: '—' }}</span></td><td><span class="label">الجهة المتحملة لرسوم التوصيل</span><span class="value">{{ $order->delivery_fee_payer_label ?? 'حسب إعداد الطلب' }}</span></td></tr></table>
<table class="lines"><thead><tr><th style="width:12%">م</th><th>البيان</th><th style="width:22%">الكمية</th><th style="width:27%">المبلغ</th></tr></thead><tbody><tr><td>1</td><td>خدمة التوصيل للطلب #{{ $order->code }}</td><td>1</td><td class="money">{{ $currency($deliverySubtotal) }}</td></tr></tbody></table>
<table class="bottom"><tr><td class="summary"><table class="summary"><tr><td>رسوم التوصيل قبل الخصم</td><td class="money">{{ $currency($deliverySubtotal) }}</td></tr><tr><td>خصم التوصيل</td><td class="money">{{ $currency($deliveryDiscount) }}</td></tr><tr><td>المبلغ الخاضع للضريبة</td><td class="money">{{ $currency($deliveryBase) }}</td></tr><tr><td>ضريبة القيمة المضافة (15%)</td><td class="money">{{ $currency($deliveryVat) }}</td></tr><tr class="total"><td>إجمالي خدمة التوصيل</td><td class="money">{{ $currency($deliveryTotal) }}</td></tr></table></td><td class="qr">{!! $displayQRCode !!}<span class="label">رمز التحقق</span></td></tr></table>
<p class="note">هذه الفاتورة توثق رسوم خدمة التوصيل المرتبطة بالطلب، ولا تنشئ حركة تحصيل أو تسوية جديدة.</p>
</body></html>
