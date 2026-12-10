<hr class="my-4">
<h6 class="mb-3">مستندات التوثيق</h6>
<div class="row g-3">
    @foreach([
        'license_copy' => __('admin::home.license_copy'),
        'car_copy' => __('admin::home.car_copy'),
        'residence_permit_copy' => __('admin::home.residence_permit_copy'),
        'iban_copy' => __('admin::home.iban_copy'),
        'car_registration_copy' => __('admin::home.car_registration_copy'),
    ] as $collectionName => $label)
        @php($verificationFile = $verificationFiles->get($collectionName))
        <div class="col-md-6 col-xl-4">
            <div class="border rounded p-3 h-100">
                <div class="fw-semibold mb-2">{{ $label }}</div>
                @if($verificationFile && $verificationFile->display_url)
                    @if(str_starts_with((string) $verificationFile->mime_type, 'image/'))
                        <a href="{{ $verificationFile->display_url }}" target="_blank" rel="noopener noreferrer">
                            <img
                                src="{{ $verificationFile->display_url }}"
                                alt="{{ $label }}"
                                class="img-fluid rounded"
                                style="width: 100%; height: 160px; object-fit: contain; background: #f8f9fa;">
                        </a>
                        <div class="small text-muted mt-2">{{ $verificationFile->original_name }}</div>
                    @else
                        <a href="{{ $verificationFile->display_url }}" target="_blank" rel="noopener noreferrer">
                            <i class="ri-file-line me-1"></i>
                            {{ $verificationFile->original_name ?: 'عرض المستند' }}
                        </a>
                    @endif
                @else
                    <span class="text-muted small">لم يتم رفع المستند بعد</span>
                @endif
            </div>
        </div>
    @endforeach
</div>
