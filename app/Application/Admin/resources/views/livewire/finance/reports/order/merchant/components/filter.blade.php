<div class="card-body">
    <style>
        .city-filter-dropdown { position: relative; display: inline-flex }
        .city-filter-dropdown.show { z-index: 1060 }
        .city-filter-menu { top: calc(100% + 6px); left: 0; width: 360px; max-width: calc(100vw - 32px); padding: 0; overflow: hidden }
        [dir="rtl"] .city-filter-menu { right: 0; left: auto }
        .city-filter-search, .city-filter-actions { padding: 12px 14px }
        .city-filter-search { border-bottom: 1px solid var(--bs-border-color, #e5e7eb) }
        .city-filter-options { max-height: 250px; overflow-y: auto; overscroll-behavior: contain; padding: 6px }
        .city-filter-option { display: block; width: 100%; padding: 8px 10px; border: 0; border-radius: 6px; background: transparent; color: inherit; text-align: start; cursor: pointer }
        .city-filter-option:hover, .city-filter-option.is-selected { background: rgba(var(--primary-rgb), .1); color: rgb(var(--primary-rgb)) }
        .city-filter-empty, .city-filter-load-more { display: block; width: 100%; padding: 9px 10px; color: var(--bs-secondary-color, #6c757d); text-align: center }
        .city-filter-load-more { border: 0; border-radius: 6px; background: transparent; cursor: pointer }
        .city-filter-load-more:hover { background: rgba(var(--primary-rgb), .08); color: rgb(var(--primary-rgb)) }
        .city-filter-actions { border-top: 1px solid var(--bs-border-color, #e5e7eb) }
    </style>
    <div class="btn-list">
        <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle" type="button" id="dropdownMenu2"
                data-bs-toggle="dropdown" aria-expanded="false">
            {{ __('admin::home.status') }}
        </button>

        <div class="dropdown-menu" >
            <form class="px-4 py-3" wire:submit.prevent="filterStatus">
                <div class="row gy-3">
                    <div class="col-xl-12 mt-2">
                        <label for="status-filter" class="form-label">{{ __('admin::home.status') }}</label>
                        <select class="form-control" id="status-filter" wire:model.defer="status">
                            <option selected value="">-- {{ __('admin::home.Select') }} --</option>
                            @foreach($statuses as $value)
                                @php($statusValue = $value instanceof \App\Application\Marketplace\Enums\MerchantOrderStatuses ? $value->value : (string) $value)
                                <option value="{{ $statusValue }}">{{ \App\Application\Marketplace\Enums\MerchantOrderStatuses::tryFrom($statusValue)?->trans() ?? $statusValue }}</option>
                            @endforeach
                        </select>
                    </div>

                    @push('js')
                        <script>
                            (function () {
                                function bindLocationLists() {
                                    document.querySelectorAll('[data-lazy-location-options]').forEach(function (list) {
                                        if (list.dataset.locationScrollBound === 'true') return;
                                        list.dataset.locationScrollBound = 'true';
                                        list.addEventListener('scroll', function () {
                                            if (list.scrollTop + list.clientHeight < list.scrollHeight - 36) return;
                                            var button = list.querySelector('[data-location-load-more]');
                                            if (button && !button.disabled) button.click();
                                        });
                                    });
                                }

                                if (document.readyState === 'loading') {
                                    document.addEventListener('DOMContentLoaded', bindLocationLists);
                                } else {
                                    bindLocationLists();
                                }
                                document.addEventListener('livewire:load', bindLocationLists);
                            })();
                        </script>
                    @endpush

                    <button type="submit" class="col-md-12 mt-2 btn btn-primary">
                                    <span class="indicator-label" wire:loading.class="d-none">
                                        {{ __('admin::home.filter') }}
                                    </span>
                        <span class="d-none" wire:loading.class.remove="d-none">
                                        {{ __('admin::home.Wait') }} <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                                    </span>
                    </button>
                </div>
            </form>
            <div class="dropdown-divider"></div>
        </div>

        @if($status != null)
            <a
                class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                wire:click="$emit('removeStatusFilter')">
                {{ __('admin::home.status') }} | {{ $status }} <span><i class="ri-close-circle-line"></i></span>
            </a>
        @endif
        
        <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle" type="button" id="dropdownMenu12"
                data-bs-toggle="dropdown" aria-expanded="false">
            {{ __('admin::home.Cash back') }}
        </button>

        <div class="dropdown-menu" >
            <form class="px-4 py-3" wire:submit.prevent="filterCashBack">
                <div class="row gy-3">
                    <div class="col-xl-12 mt-2">
                        <label for="cashBack-filter" class="form-label">{{ __('admin::home.Cash back') }}</label>
                        <select class="form-control" id="cashBack-filter" wire:model.defer="cashBack_id">
                            <option selected value="">-- {{ __('admin::home.Select') }} --</option>
                            @foreach($cashBack as $valueCashBack)
                                <option value="{{ data_get($valueCashBack, 'id') }}">{{ data_get($valueCashBack, 'name') }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="col-md-12 mt-2 btn btn-primary">
                                    <span class="indicator-label" wire:loading.class="d-none">
                                        {{ __('admin::home.filter') }}
                                    </span>
                        <span class="d-none" wire:loading.class.remove="d-none">
                                        {{ __('admin::home.Wait') }} <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                                    </span>
                    </button>
                </div>
            </form>
            <div class="dropdown-divider"></div>
        </div>

        @if($cashBack_id != null)
            <a
                class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                wire:click="$emit('removeCashBackFilter')">
                {{ __('admin::home.Cash back') }} | {{ $cashBack_name }} <span><i class="ri-close-circle-line"></i></span>
            </a>
        @endif

        <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle" type="button" id="dropdownMenu2"
                data-bs-toggle="dropdown" aria-expanded="false">
            {{ __('admin::home.Merchant Name') }}
        </button>

        <div class="dropdown-menu" wire:ignore.self>
            <div class="row gy-3">
                <livewire:admin::finance.reports.order.merchant.components.search />
            </div>
            <div class="dropdown-divider"></div>
        </div>

        @if($merchant_company_name != null)
            <a
                class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                wire:click="$emit('removeMerchantFilter')">
                {{ __('admin::home.Merchant Name') }} | {{ $merchant_company_name }} <span><i class="ri-close-circle-line"></i></span>
            </a>
        @endif

        <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle" type="button" id="dropdownMenu2"
                data-bs-toggle="dropdown" aria-expanded="false">
            {{ __('admin::home.Branch Name') }}
        </button>

        <div class="dropdown-menu" wire:ignore.self>
            <form class="px-4 py-3" wire:submit.prevent="filterBranch">
                <div class="row gy-3">
                    <div class="col-xl-12 mt-2">
                        <label for="status-filter" class="form-label">{{ __('admin::home.Branch Name') }}</label>
                        <select class="form-control" id="status-filter" wire:model.defer="branch_id">
                            <option selected value="">-- {{ __('admin::home.Select') }} --</option>
                            @foreach($branches as $branch)
                                <option value="{{ data_get($branch, 'id') }}">({{ data_get($branch, 'merchant.company_name') }}) - {{ data_get($branch, 'title') }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="col-md-12 mt-2 btn btn-primary">
                                    <span class="indicator-label" wire:loading.class="d-none">
                                        {{ __('admin::home.filter') }}
                                    </span>
                        <span class="d-none" wire:loading.class.remove="d-none">
                                        {{ __('admin::home.Wait') }} <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                                    </span>
                    </button>
                </div>
            </form>
            <div class="dropdown-divider"></div>
        </div>

        @if($branch_name != null)
            <a
                class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                wire:click="$emit('removeBranchFilter')">
                {{ __('admin::home.Branch Name') }} | {{ $branch_name }} <span><i class="ri-close-circle-line"></i></span>
            </a>
        @endif


        <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle" type="button" id="dropdownMenu2"
                data-bs-toggle="dropdown" aria-expanded="false">
            {{ __('admin::home.date') }}
        </button>

        <div class="dropdown-menu" wire:ignore.self>
            <form class="px-4 py-3" wire:submit.prevent="filterDate">
                <div class="row gy-3">
                    <div class="col-xl-4 mt-2">
                        <label for="date_condition-filter" class="form-label">{{ __('admin::home.Condition') }}</label>
                        <select class="form-control"
                                wire:change="$emit('getBetweenDates')"
                                id="date_condition-filter"
                                wire:model.defer="date_condition">
                            <option value="equal">{{ __('admin::home.is equal to') }}</option>
                            <option value="between">{{ __('admin::home.is between') }}</option>
                            <option value="gt">{{ __('admin::home.is on or after') }}</option>
                        </select>
                    </div>

                    <div class="col-xl-6 mt-2">
                        <div>
                            <label for="date-filter" class="form-label">{{ __('admin::home.date') }}</label>
                            <div class="input-group">
                                <input type="text"
                                       style="cursor: pointer"
                                       class="form-control"
                                       id="date" wire:model.defer="date" placeholder="yyyy-mm-dd">
                                <div class="input-group-text text-muted"> <i class="ri-calendar-line"></i> </div>
                            </div>
                        </div>
                        <div class="@if(!$to_date_visible) d-none @endif">
                            <label for="to_date-filter" class="form-label">{{ __('admin::home.To') }}</label>
                            <div class="input-group">
                                <input type="text"
                                       style="cursor: pointer"
                                       class="form-control form-control-sm"
                                       id="to_date-filter" wire:model.defer="to_date" placeholder="yyyy-mm-dd">
                                <div class="input-group-text text-muted"> <i class="ri-calendar-line"></i> </div>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="col-md-12 mt-2 btn btn-primary">
                                    <span class="indicator-label" wire:loading.class="d-none">
                                        {{ __('admin::home.filter') }}
                                    </span>
                        <span class="d-none" wire:loading.class.remove="d-none">
                                        {{ __('admin::home.Wait') }} <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                                    </span>
                    </button>
                </div>
            </form>
            <div class="dropdown-divider"></div>
        </div>

        @if($date != null)
            <a
                class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                wire:click="$emit('removeDateFilter')">
                {{ __('admin::home.date') }} | {{ $date }} @if($to_date_visible) -> {{ $to_date }} @endif <span><i class="ri-close-circle-line"></i> </span>
            </a>
        @endif


        <div class="city-filter-dropdown dropdown" wire:ignore.self>
            <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle"
                    type="button" id="merchant-report-city-filter-toggle" data-bs-toggle="dropdown"
                    data-bs-auto-close="outside" aria-controls="merchant-report-city-filter-menu"
                    aria-expanded="false" wire:ignore.self>
                {{ __('admin::home.City') }}
            </button>
            <div class="dropdown-menu city-filter-menu" id="merchant-report-city-filter-menu" wire:ignore.self>
                <form wire:submit.prevent="filterCity">
                    <div class="city-filter-search">
                        <label for="merchant-report-city-filter-search" class="form-label">{{ __('admin::home.City') }}</label>
                        <input type="search" class="form-control" id="merchant-report-city-filter-search"
                               wire:model.debounce.300ms="citySearch"
                               placeholder="{{ __('admin::home.search_cities') }}"
                               autocomplete="off" maxlength="100">
                    </div>
                    <div class="city-filter-options" data-lazy-location-options="admin-city" wire:ignore.self>
                        @forelse($cities as $city)
                            <button type="button"
                                    class="city-filter-option {{ (string) $city_id === (string) $city['id'] ? 'is-selected' : '' }}"
                                    wire:click="selectCity({{ $city['id'] }})"
                                    aria-pressed="{{ (string) $city_id === (string) $city['id'] ? 'true' : 'false' }}">
                                {{ $city['title'] }}
                            </button>
                        @empty
                            <div class="city-filter-empty">{{ __('admin::home.no_cities_found') }}</div>
                        @endforelse
                        @if($hasMoreCities)
                            <button type="button" class="city-filter-load-more" data-location-load-more
                                    wire:click="loadMoreCities" wire:loading.attr="disabled"
                                    wire:target="loadMoreCities">
                                <span wire:loading.remove wire:target="loadMoreCities">{{ __('admin::home.load_more_cities') }}</span>
                            </button>
                        @endif
                    </div>
                    <div class="city-filter-actions">
                        <button type="submit" class="w-100 btn btn-primary">{{ __('admin::home.filter') }}</button>
                    </div>
                </form>
            </div>
        </div>

        @if($city_name != null)
            <a
                class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                wire:click="$emit('removeCityFilter')">
                {{ __('admin::home.City') }} | {{ $city_name }} <span><i class="ri-close-circle-line"></i></span>
            </a>
        @endif

        @if($city_id)
            <div wire:key="merchant-report-district-filter-dropdown" class="city-filter-dropdown dropdown" wire:ignore.self>
                <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle"
                        type="button" id="merchant-report-district-filter-toggle" data-bs-toggle="dropdown"
                        data-bs-auto-close="outside" aria-controls="merchant-report-district-filter-menu"
                        aria-expanded="false" wire:ignore.self>
                    {{ __('admin::home.District') }}
                </button>
                <div class="dropdown-menu city-filter-menu" id="merchant-report-district-filter-menu" wire:ignore.self>
                    <form wire:submit.prevent="filterDistrict">
                        <div class="city-filter-search">
                            <label for="merchant-report-district-filter-search" class="form-label">{{ __('admin::home.District') }}</label>
                            <input type="search" class="form-control" id="merchant-report-district-filter-search"
                                   wire:model.debounce.300ms="districtSearch"
                                   placeholder="{{ __('admin::home.search_districts') }}"
                                   autocomplete="off" maxlength="100">
                        </div>
                        <div class="city-filter-options" data-lazy-location-options="admin-district" wire:ignore.self>
                            @forelse($districts as $district)
                                <button type="button"
                                        class="city-filter-option {{ (string) $district_id === (string) $district['id'] ? 'is-selected' : '' }}"
                                        wire:click="$set('district_id', {{ $district['id'] }})"
                                        aria-pressed="{{ (string) $district_id === (string) $district['id'] ? 'true' : 'false' }}">
                                    {{ $district['title'] }}
                                </button>
                            @empty
                                <div class="city-filter-empty">{{ __('admin::home.no_districts_found') }}</div>
                            @endforelse
                            @if($hasMoreDistricts)
                                <button type="button" class="city-filter-load-more" data-location-load-more
                                        wire:click="loadMoreDistricts" wire:loading.attr="disabled"
                                        wire:target="loadMoreDistricts">
                                    <span wire:loading.remove wire:target="loadMoreDistricts">{{ __('admin::home.load_more_districts') }}</span>
                                </button>
                            @endif
                        </div>
                        <div class="city-filter-actions">
                            <button type="submit" class="w-100 btn btn-primary">{{ __('admin::home.filter') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if($district_name != null)
            <a
                class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                wire:click="$emit('removeDistrictFilter')">
                {{ __('admin::home.District') }} | {{ $district_name }} <span><i class="ri-close-circle-line"></i></span>
            </a>
        @endif
    </div>
</div>
