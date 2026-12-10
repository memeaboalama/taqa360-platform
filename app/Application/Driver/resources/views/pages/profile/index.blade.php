@extends('driver::layout.layout')
@section('title', __('driver::home.Driver |Profile'))

@section('content')
    <div class="col-xxl-12 col-xl-12">
        <div class="card custom-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">{{ __('driver::home.profile') }}</h5>
                <a href="{{ route('driver:file') }}" class="btn btn-outline-primary btn-sm">
                    <i class="ri-file-upload-line me-1"></i>استكمال / رفع مستندات التوثيق
                </a>
            </div>
            <div class="card-body">
                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('driver:profile.update') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">{{ __('driver::home.Name') }}</label>
                            <input type="text" name="name" class="form-control" value="{{ old('name', $driver->name) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">{{ __('driver::home.Phone') }}</label>
                            <input type="text" name="phone" class="form-control" value="{{ old('phone', $driver->phone) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">{{ __('driver::home.Email') }}</label>
                            <input type="email" class="form-control" value="{{ $driver->email }}" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">حالة التوثيق</label>
                            <input type="text" class="form-control" value="{{ $driver->status ?? 'pending' }}" disabled>
                        </div>
                    </div>
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="ri-save-line me-1"></i>حفظ التعديلات
                        </button>
                    </div>
                </form>

                @include('driver::pages.profile.partials.verification-files', compact('verificationFiles'))
            </div>
        </div>
    </div>
@endsection
