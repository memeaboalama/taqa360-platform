@extends('admin::layout.layout')
@section('title', 'صرف مستحقات التجار')
@section('content')
<div class="container-fluid">
    <h3 class="mb-4">صرف مستحقات التجار</h3>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="card custom-card mb-4"><div class="card-body">
        <form method="get" action="{{ route('admin:merchant-payouts.index') }}" class="row g-3 align-items-end">
            <div class="col-md-6"><label class="form-label">المتجر</label><select class="form-select" name="merchant_id" required><option value="">اختر متجرًا</option>@foreach($merchants as $item)<option value="{{ $item->id }}" @selected($merchant?->id === $item->id)>{{ $item->company_name }}</option>@endforeach</select></div>
            <div class="col-md-3"><button class="btn btn-outline-primary">عرض الطلبات الجاهزة</button></div>
        </form>
    </div></div>
    @if($merchant)
    <div class="card custom-card mb-4"><div class="card-header"><h5>الطلبات المتاحة — {{ $merchant->company_name }}</h5></div><div class="card-body">
        @if($orders->isEmpty())<p class="text-muted mb-0">لا توجد طلبات مستوفية للصرف لهذا المتجر.</p>@elseif(auth('admin')->user()?->type !== 'admin')<p class="text-muted mb-0">إجراء تسجيل الصرف واعتماده متاح لمسؤول المنصة.</p>@else
        <form method="post" enctype="multipart/form-data" action="{{ route('admin:merchant-payouts.store') }}">@csrf<input type="hidden" name="merchant_id" value="{{ $merchant->id }}">
            <div class="table-responsive"><table class="table table-bordered"><thead><tr><th>اختيار</th><th>الطلب</th><th>المستحق</th><th>التوريد</th></tr></thead><tbody>
                @foreach($orders as $order)<tr><td><input type="checkbox" name="order_ids[]" value="{{ $order->id }}"></td><td>#{{ $order->code }}</td><td>{{ number_format($order->merchantReportDue, 2) }} ر.س</td><td>{{ $order->settlement?->status === 'approved' ? 'معتمد' : 'مكتمل إلكترونيًا' }}</td></tr>@endforeach
            </tbody></table></div>
            <div class="row g-3"><div class="col-md-4"><label class="form-label">المبلغ الإجمالي يحسب عند الحفظ</label><input class="form-control" value="يحسب من الطلبات المحددة" readonly></div>
                <div class="col-md-4"><label class="form-label">وسيلة الصرف</label><select class="form-select" name="method" required><option value="bank_transfer">تحويل بنكي</option><option value="cash">نقدًا</option><option value="other">أخرى</option></select></div>
                <div class="col-md-4"><label class="form-label">المستفيد</label><input class="form-control" name="beneficiary_name" value="{{ $merchant->approvedIban?->beneficiary_full_name ?? $merchant->company_name }}" required></div>
                <div class="col-md-6"><label class="form-label">الحساب المعتمد / بيانات المستفيد</label><input class="form-control" name="beneficiary_account" value="{{ $merchant->approvedIban?->iban }}" required></div>
                <div class="col-md-3"><label class="form-label">تاريخ الصرف</label><input class="form-control" type="date" name="payout_date" value="{{ now()->toDateString() }}" required></div>
                <div class="col-md-3"><label class="form-label">المرجع</label><input class="form-control" name="reference"></div>
                <div class="col-md-6"><label class="form-label">إثبات الصرف (PDF أو صورة)</label><input class="form-control" type="file" name="proof" accept=".pdf,.jpg,.jpeg,.png" required></div>
            </div><button class="btn btn-primary mt-3">تسجيل الصرف للمراجعة</button>
        </form>@endif
    </div></div>@endif
    <div class="card custom-card"><div class="card-header"><h5>سجل دفعات التجار</h5></div><div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>الدفعة</th><th>المتجر</th><th>الطلبات</th><th>المبلغ</th><th>المرجع</th><th>الحالة</th><th>الإجراء</th></tr></thead><tbody>
        @forelse($batches as $batch)<tr><td>#{{ $batch->id }}</td><td>{{ $batch->merchant?->company_name }}</td><td>{{ $batch->items->pluck('order.code')->filter()->map(fn($code) => '#'.$code)->join(', ') }}</td><td>{{ number_format($batch->amount, 2) }} ر.س</td><td>{{ $batch->reference ?: '—' }}</td><td>{{ $batch->status === 'approved' ? 'تم الصرف' : 'بانتظار الاعتماد' }}</td><td><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin:merchant-payouts.proof', $batch) }}">إثبات الصرف</a> @if($batch->status === 'pending_approval')<form class="d-inline" method="post" action="{{ route('admin:merchant-payouts.approve', $batch) }}">@csrf<button class="btn btn-sm btn-success">اعتماد الصرف</button></form>@endif</td></tr>@empty<tr><td colspan="7" class="text-center text-muted">لا توجد دفعات مسجلة.</td></tr>@endforelse
    </tbody></table></div><div class="card-body">{{ $batches->links() }}</div></div>
</div>
@endsection
