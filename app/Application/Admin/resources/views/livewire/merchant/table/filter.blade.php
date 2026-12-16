<div>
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
    <div class="col-xl-12">
        <div class="card-body">
            <div class="btn-list">

                <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle" type="button" id="dropdownMenu2"
                        data-bs-toggle="dropdown" aria-expanded="false">
                    {{ __('admin::home.Merchant Name') }}
                </button>

                <div class="dropdown-menu" wire:ignore.self>
                    <div class="row gy-3">
                        <livewire:admin::order.search.merchants />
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
                                        <option value="{{ $value->value }}">{{ $value instanceof \App\Support\Enum\StatusEnum ? $value->label() : $value->trans() }}</option>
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

                @if($status != null)
                    <a
                        class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                        wire:click="$emit('removeStatusFilter')">
                        {{ __('admin::home.status') }} | {{ \App\Support\Enum\StatusEnum::tryFrom($status)?->label() ?? $status }} <span><i class="ri-close-circle-line"></i></span>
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
                                    <label for="to_date-filter" class="form-label">To</label>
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
                            type="button" id="admin-merchant-region-filter-toggle" data-bs-toggle="dropdown"
                            data-bs-auto-close="outside" aria-controls="admin-merchant-region-filter-menu"
                            aria-expanded="false" wire:ignore.self>
                        {{ __('admin::home.Region') }}
                    </button>
                    <div class="dropdown-menu city-filter-menu" id="admin-merchant-region-filter-menu" wire:ignore.self>
                        <form wire:submit.prevent="filterRegion">
                            <div class="city-filter-search">
                                <label for="admin-merchant-region-filter-search" class="form-label">{{ __('admin::home.Region') }}</label>
                                <input id="admin-merchant-region-filter-search" type="search" class="form-control"
                                       wire:model.debounce.300ms="regionSearch"
                                       placeholder="{{ __('admin::home.search_regions') }}" autocomplete="off" maxlength="100">
                            </div>
                            <div class="city-filter-options" data-lazy-location-options="admin-merchant-region" wire:ignore.self>
                                @forelse($regions as $region)
                                    <button type="button"
                                            class="city-filter-option {{ (string) $region_id === (string) $region['id'] ? 'is-selected' : '' }}"
                                            wire:click="$set('region_id', {{ $region['id'] }})"
                                            aria-pressed="{{ (string) $region_id === (string) $region['id'] ? 'true' : 'false' }}">
                                        {{ $region['title'] }}
                                    </button>
                                @empty
                                    <div class="city-filter-empty">{{ __('admin::home.no_regions_found') }}</div>
                                @endforelse
                                @if($hasMoreRegions)
                                    <button type="button" class="city-filter-load-more" data-location-load-more
                                            wire:click="loadMoreRegions" wire:loading.attr="disabled" wire:target="loadMoreRegions">
                                        <span wire:loading.remove wire:target="loadMoreRegions">{{ __('admin::home.load_more_regions') }}</span>
                                        <span wire:loading wire:target="loadMoreRegions">
                                            {{ __('admin::home.Wait') }}
                                            <span class="spinner-border spinner-border-sm align-middle ms-2" aria-hidden="true"></span>
                                        </span>
                                    </button>
                                @endif
                            </div>
                            <div class="city-filter-actions">
                                <button type="submit" class="w-100 btn btn-primary">
                                    <span wire:loading.class="d-none" wire:target="filterRegion">{{ __('admin::home.filter') }}</span>
                                    <span class="d-none" wire:loading.class.remove="d-none" wire:target="filterRegion">
                                        {{ __('admin::home.Wait') }}
                                        <span class="spinner-border spinner-border-sm align-middle ms-2" aria-hidden="true"></span>
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                @if($region_name != null)
                    <a
                        class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                        wire:click="$emit('removeRegionFilter')">
                        {{ __('admin::home.Region Name') }} | {{ $region_name }} <span><i class="ri-close-circle-line"></i></span>
                    </a>
                @endif

                <div class="city-filter-dropdown dropdown" wire:ignore.self>
                    <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle"
                            type="button" id="admin-merchant-city-filter-toggle" data-bs-toggle="dropdown"
                            data-bs-auto-close="outside" aria-controls="admin-merchant-city-filter-menu"
                            aria-expanded="false" wire:ignore.self>
                        {{ __('admin::home.City') }}
                    </button>
                    <div class="dropdown-menu city-filter-menu" id="admin-merchant-city-filter-menu" wire:ignore.self>
                        <form wire:submit.prevent="filterCity">
                            <div class="city-filter-search">
                                <label for="admin-merchant-city-filter-search" class="form-label">{{ __('admin::home.City Name') }}</label>
                                <input id="admin-merchant-city-filter-search" type="search" class="form-control"
                                       wire:model.debounce.300ms="citySearch"
                                       placeholder="{{ __('admin::home.search_cities') }}" autocomplete="off" maxlength="100">
                            </div>
                            <div class="city-filter-options" data-lazy-location-options="admin-merchant-city" wire:ignore.self>
                                @forelse($cities as $city)
                                    <button type="button"
                                            class="city-filter-option {{ (string) $city_id === (string) $city['id'] ? 'is-selected' : '' }}"
                                            wire:click="$set('city_id', {{ $city['id'] }})"
                                            aria-pressed="{{ (string) $city_id === (string) $city['id'] ? 'true' : 'false' }}">
                                        {{ $city['title'] }}
                                    </button>
                                @empty
                                    <div class="city-filter-empty">{{ __('admin::home.no_cities_found') }}</div>
                                @endforelse
                                @if($hasMoreCities)
                                    <button type="button" class="city-filter-load-more" data-location-load-more
                                            wire:click="loadMoreCities" wire:loading.attr="disabled" wire:target="loadMoreCities">
                                        <span wire:loading.remove wire:target="loadMoreCities">{{ __('admin::home.load_more_cities') }}</span>
                                        <span wire:loading wire:target="loadMoreCities">
                                            {{ __('admin::home.Wait') }}
                                            <span class="spinner-border spinner-border-sm align-middle ms-2" aria-hidden="true"></span>
                                        </span>
                                    </button>
                                @endif
                            </div>
                            <div class="city-filter-actions">
                                <button type="submit" class="w-100 btn btn-primary">
                                    <span wire:loading.class="d-none" wire:target="filterCity">{{ __('admin::home.filter') }}</span>
                                    <span class="d-none" wire:loading.class.remove="d-none" wire:target="filterCity">
                                        {{ __('admin::home.Wait') }}
                                        <span class="spinner-border spinner-border-sm align-middle ms-2" aria-hidden="true"></span>
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                @if($city_name != null)
                    <a
                        class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                        wire:click="$emit('removeCityFilter')">
                        {{ __('admin::home.City Name') }} | {{ $city_name }} <span><i class="ri-close-circle-line"></i></span>
                    </a>
                @endif

                {{-- <button class="btn btn-outline-primary rounded-pill btn-wave waves-effect waves-light dropdown-toggle" type="button" id="dropdownMenu2"
                        data-bs-toggle="dropdown" aria-expanded="false">
                    {{ __('admin::home.District') }}
                </button>

                <div class="dropdown-menu" wire:ignore.self>
                    <form class="px-4 py-3" wire:submit.prevent="filterDistrict">
                        <div class="row gy-3">
                            <div class="col-xl-12 mt-2">
                                <label for="district-filter" class="form-label">{{ __('admin::home.District') }}</label>
                                <select class="form-control" id="district-filter" wire:model.defer="district_id">
                                    <option selected value="">-- {{ __('admin::home.Select') }} --</option>
                                    @foreach($districts as $district)
                                        <option value="{{ $district->id }}">{{ $district->title }}</option>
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
                                        if (window.Livewire && Livewire.hook) {
                                            Livewire.hook('message.processed', bindLocationLists);
                                        }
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

                @if($district_name != null)
                    <a
                        class="btn btn-sm btn-outline-success rounded-pill btn-wave waves-effect waves-light"
                        wire:click="$emit('removeDistrictFilter')">
                        {{ __('admin::home.District Name') }} | {{ $district_name }} <span><i class="ri-close-circle-line"></i></span>
                    </a>
                @endif --}}



            </div>
        </div>
    </div>
</div>
