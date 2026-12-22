<div class="od-switch mt-3" wire:key="switch-driver-{{ $order->id }}-{{ $order->driver_id }}">
    <style>
        .od-switch{border-top:1px solid #e6ebf2;padding-top:14px}
        .od-switch .od-switch-open{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;background:#edf4ff;color:#2054a0;border:1px solid #cfdef4;border-radius:10px;font-weight:700;padding:9px}
        .od-switch .od-switch-open:hover{background:#deebff}
        .od-switch-panel{padding:14px;background:#f6f9fe;border:1px solid #dce6f4;border-radius:12px;text-align:start;display:grid;gap:12px;min-width:0}
        .od-switch-panel select{width:100%;min-width:0;border-radius:8px;font-size:13px}
        .od-switch-panel small{font-size:12px;line-height:1.8;color:#536882}
        .od-switch-summary{display:grid;gap:4px;padding:10px 12px;border-inline-start:3px solid #3478cc;background:white;border-radius:7px;overflow-wrap:anywhere}
        .od-switch-buttons{display:flex;gap:8px;flex-wrap:wrap}
        .od-switch-buttons button{border-radius:8px;padding:8px 12px;font-weight:600}
    </style>
    @if(!$replacingDriverId)
        <button type="button" class="od-switch-open" wire:click="openDriverChange" wire:loading.attr="disabled">
            <i class="ri-user-shared-line" aria-hidden="true"></i> تغيير السائق
        </button>
    @else
        @php $nextDriver = $replacementDrivers->firstWhere('id', (int) $replacementId); @endphp
        <div class="od-switch-panel">
            @if((int) $replacingDriverId !== (int) $order->driver_id)
                <small role="alert">تغيّر السائق المسند. أغلق القائمة وأعد فتحها.</small>
            @elseif($replacementDrivers->isEmpty())
                <small role="status">لا يوجد سائق متاح ضمن نطاق التوصيل حاليًا.</small>
            @else
                <label class="fw-bold mb-0" for="od-driver-replacement">السائق البديل</label>
                <select class="form-select" id="od-driver-replacement" wire:model="replacementId">
                    <option value="">اختر سائقًا ضمن التغطية</option>
                    @foreach($replacementDrivers as $candidate)
                        <option value="{{ $candidate->id }}">{{ $candidate->name }} · {{ $candidate->phone }} @isset($candidate->distance) · {{ number_format($candidate->distance / 1000, 1) }} كم @endisset</option>
                    @endforeach
                </select>
                @if($nextDriver)
                    <div class="od-switch-summary" aria-live="polite">
                        <small>السائق الحالي · {{ $order->driver->name }}</small>
                        <strong>السائق الجديد · {{ $nextDriver->name }}</strong>
                    </div>
                    <small>سيُلغى الإسناد الحالي ويُشعر السائقان. لن تتغير مرحلة تجهيز الطلب. سيُطلب من السائق الجديد قبول التوصيل.</small>
                @endif
            @endif
            @error('replacementId')<span class="text-danger small" role="alert">{{ $message }}</span>@enderror
            <div class="od-switch-buttons">
                @if($nextDriver && (int) $replacingDriverId === (int) $order->driver_id)
                    <button class="btn btn-primary btn-sm flex-grow-1" type="button" wire:click="confirmDriverChange" wire:loading.attr="disabled">تأكيد التغيير</button>
                @endif
                <button class="btn btn-light btn-sm" type="button" wire:click="cancelDriverChange" wire:loading.attr="disabled">إلغاء</button>
            </div>
        </div>
    @endif
</div>
