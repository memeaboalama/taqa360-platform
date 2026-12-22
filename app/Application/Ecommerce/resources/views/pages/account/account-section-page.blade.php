@extends('ecommerce::layout.store-layout')

@section('title', __('ecommerce::ecommerce.my_account'))

@section('active-nav', 'account')

@section('page-styles')

    <style>
        .address-location-map {
            height: 280px;
            width: 100%;
            border: 1px solid #e7ecf2;
            border-radius: 8px;
            z-index: 0;
        }
        .address-location-coordinates,
        .address-location-map-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 10px;
        }
        .address-location-coordinates {
            padding: 10px 12px;
            border: 1px solid #dce5ef;
            border-radius: 8px;
            background: #f4f8fc;
        }
        .address-location-coordinates span {
            font-weight: 700;
            color: #245c8e;
        }
        .address-location-coordinates output {
            direction: ltr;
            unicode-bidi: isolate;
            font-family: monospace;
        }
        .address-location-map-actions {
            justify-content: flex-start;
            margin-top: 10px;
        }
        .address-location-map-actions p {
            font-size: 12px;
        }
        #accountAddressModal .modal-header,
        #deleteAddressConfirmModal .modal-header {
            display: flex;
            justify-content: space-between;
            gap: 16px;
        }
        #accountAddressModal .modal-header .btn-close,
        #deleteAddressConfirmModal .modal-header .btn-close {
            margin: 0;
            flex-shrink: 0;
        }
        .account-hero {
            padding: 32px 0 42px;
            color: #fff;
            background: @if (config('app.brand') === 'taqa360') linear-gradient(110deg, #102d49 0%, #173f65 52%, #245c8e 100%) @else linear-gradient(110deg, #E0B01E 0%, #F8C421 52%, #FFDA59 100%) @endif
        }

        .account-hero h1 {
            margin: 0 0 7px;
            color: #fff;
            font-size: 28px
        }

        .account-hero p {
            margin: 0
        }
        @if (config('app.brand') !== 'taqa360')
        .account-hero,
        .account-hero h1,
        .account-hero p {
            color: #fff !important;
        }
        @endif

        .account-main {
            padding: 28px 0 70px
        }

        .account-summary,
        .account-tabs,
        .account-content {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 14px;
            box-shadow: 0 10px 28px rgba(29, 37, 48, .06)
        }

        .account-summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 22px 26px
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 14px
        }

        .avatar {
            width: 56px;
            height: 56px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: rgba(var(--brand-primary-rgb), .12);
            color: var(--platform-primary-color);
            font-size: 21px
        }

        .user-info h2 {
            margin: 0 0 4px;
            font-size: 17px
        }

        .user-info p {
            margin: 0;
            color: var(--muted)
        }

        .balance {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--platform-primary-color);
            font-size: 22px
        }

        .balance strong {
            display: block;
            font-size: 17px
        }

        .balance small {
            font-size: 10px
        }

        .account-layout {
            display: grid;
            grid-template-columns: 248px minmax(0, 1fr);
            align-items: start;
            gap: 22px;
            margin-top: 22px
        }

        .account-tabs {
            position: sticky;
            top: 18px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            width: 100%;
            max-width: 100%;
            padding: 12px;
            height: max-content
        }

        .account-tab {
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 48px;
            padding: 11px 14px;
            border-radius: 9px;
            color: var(--muted);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none !important;
            transition: background-color .18s ease, color .18s ease, border-color .18s ease
        }

        .account-tab i {
            width: 20px;
            color: var(--platform-primary-color);
            font-size: 16px;
            text-align: center
        }

        .account-tab:link,
        .account-tab:visited,
        .account-tab:focus,
        .account-tab:active {
            text-decoration: none !important
        }

        .account-tab.active,
        .account-tab:hover {
            background: rgba(var(--brand-primary-rgb), .10);
            color: var(--platform-primary-color) !important;
            font-weight: 700
        }

        .account-tabs a.account-tab.active,
        .account-tabs a.account-tab.active span,
        .account-tabs a.account-tab.active i,
        .account-tabs a.account-tab:hover,
        .account-tabs a.account-tab:hover span,
        .account-tabs a.account-tab:hover i {
            color: var(--platform-primary-color) !important
        }

        .account-tab:focus-visible {
            outline: 2px solid var(--platform-primary-color);
            outline-offset: 2px
        }

        .account-content {
            padding: 22px;
            min-height: 300px
        }

        .profile-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px 24px
        }

        .profile-field {
            min-width: 0;
            padding: 0 0 13px;
            border-bottom: 1px dashed var(--line)
        }

        .profile-field span {
            display: block;
            margin-bottom: 6px;
            color: var(--muted);
            font-size: 12px
        }

        .profile-field strong {
            display: block;
            color: var(--ink);
            font-size: 14px;
            font-weight: 600;
            overflow-wrap: anywhere
        }
        .content-heading {
            border-bottom: 1px solid var(--line);
            margin-bottom: 18px
        }

        .content-heading h2 {
            margin: 0 0 14px;
            font-size: 19px
        }

        .content-heading.profile-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 14px
        }

        .content-heading.profile-heading h2 {
            margin: 0
        }

        .content-heading.orders-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px
        }

        .content-heading.address-heading {
            border-bottom: 0;
            margin-bottom: 18px
        }

        .content-heading.address-heading h2 {
            margin-bottom: 0
        }

        .account-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 40px;
            padding: 9px 15px;
            border: 1px solid var(--platform-primary-color);
            border-radius: 8px;
            background: #fff;
            color: var(--platform-primary-color);
            font-size: 12px;
            font-weight: 700;
            text-decoration: none !important;
            cursor: pointer;
            transition: background-color .18s ease, color .18s ease, border-color .18s ease
        }

        .account-button:hover {
            background: rgba(var(--brand-primary-rgb), .10);
            color: var(--platform-primary-hover-color)
        }

        .account-button.primary {
            border-color: var(--platform-primary-color);
            background: var(--platform-primary-color);
            color: #fff
        }

        .account-button.primary:hover {
            border-color: var(--platform-primary-hover-color);
            background: var(--platform-primary-hover-color);
            color: #fff
        }

        .address-card-actions {
            margin-top: 12px
        }

        .account-form-group {
            margin-bottom: 18px
        }

        .account-form-group label {
            display: block;
            margin-bottom: 7px;
            color: var(--muted);
            font-size: 13px;
            font-weight: 600
        }

        .account-form-group input {
            width: 100%;
            min-height: 44px;
            padding: 10px 12px;
            border: 1px solid var(--line);
            border-radius: 5px;
            color: var(--foreground);
            background: #fff
        }

        .account-form-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 24px
        }

        .account-form-actions button,
        .account-form-actions a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 9px 18px;
            border: 1px solid var(--line);
            border-radius: 5px;
            font-weight: 700
        }

        .account-form-actions button {
            border-color: var(--yellow);
            color: #fff;
            background: var(--yellow)
        }

        .data-table {
            width: 100%;
            border-collapse: collapse
        }

        .account-table-wrap {
            width: 100%;
            overflow-x: auto
        }

        .orders-table-wrap {
            border: 1px solid var(--line);
            border-radius: 10px;
            background: #fff
        }

        .data-table.orders-table {
            min-width: 620px;
            border-collapse: separate;
            border-spacing: 0
        }

        .orders-table .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 26px;
            padding: 4px 10px;
            border: 1px solid transparent;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.3;
            white-space: nowrap
        }

        .orders-table .status-badge.bg-purple-transparent {
            border-color: #e7d5f8;
            background: #f5edfb !important;
            color: #70439a !important
        }

        .orders-table .status-badge.bg-warning {
            border-color: #f3e1b4;
            background: #fff8e6 !important;
            color: #80621d !important
        }

        .orders-table .status-badge.bg-secondary {
            border-color: #e1e5e9;
            background: #f1f3f5 !important;
            color: #56616c !important
        }

        .orders-table .status-badge.bg-success {
            border-color: #d3e8d9;
            background: #edf7ef !important;
            color: #2e6940 !important
        }

        .orders-table .status-badge.bg-primary {
            border-color: #d8e4f2;
            background: #eef4fb !important;
            color: #315d8a !important
        }

        .orders-table .status-badge.bg-danger {
            border-color: #f0d7d7;
            background: #fcf0f0 !important;
            color: #994747 !important
        }

        .data-table.addresses-table {
            min-width: 860px
        }

        .data-table th,
        .data-table td {
            padding: 12px 10px;
            text-align: start;
            border-bottom: 1px solid var(--line)
        }

        .data-table th {
            color: var(--muted);
            font-size: 11px
        }

        .status {
            color: #245C8E
        }

        .order-count {
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: 2px 9px;
            border-radius: 12px;
            background: #eef4fa;
            color: #245C8E;
            font-size: 12px;
            font-weight: 700
        }

        .order-details-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 16px;
            border: 1px solid var(--platform-primary-color);
            border-radius: 6px;
            background: #fff;
            color: var(--platform-primary-color);
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
            text-decoration: none !important;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .order-details-link:hover {
            background: var(--platform-primary-color);
            color: #fff;
            border-color: var(--platform-primary-color);
        }

        .order-detail-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px
        }

        .order-detail-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.4fr) minmax(260px, .8fr);
            gap: 18px
        }

        .order-detail-main,
        .order-detail-sidebar {
            display: grid;
            align-content: start;
            gap: 16px;
            min-width: 0
        }

        .order-detail-panel {
            overflow: hidden;
            border: 1px solid var(--line);
            border-radius: 6px;
            background: #fff
        }

        .order-detail-panel h3 {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin: 0;
            padding: 14px 16px;
            border-bottom: 1px solid var(--line);
            font-size: 15px;
            font-weight: 800
        }

        .order-detail-count {
            color: var(--muted);
            font-size: 12px;
            font-weight: 600
        }

        .order-detail-items {
            padding: 0 16px
        }

        .order-detail-item {
            display: grid;
            grid-template-columns: 52px minmax(0, 1fr) auto;
            align-items: center;
            gap: 12px;
            padding: 13px 0;
            border-bottom: 1px solid #f0f1f3
        }

        .order-detail-item:last-child {
            border-bottom: 0
        }

        .order-detail-item img {
            width: 52px;
            height: 52px;
            border: 1px solid var(--line);
            border-radius: 5px;
            background: var(--soft);
            object-fit: contain;
            padding: 3px
        }

        .order-detail-item-name {
            overflow-wrap: anywhere;
            margin: 0 0 4px;
            font-weight: 700
        }

        .order-detail-item-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px 12px;
            color: var(--muted);
            font-size: 12px
        }

        .order-detail-item .order-review-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            border-radius: 7px;
            background: #edf5fb;
            color: #195b8d;
            font-weight: 700;
            text-decoration: none
        }

        .order-detail-item .order-review-link:hover,
        .order-detail-item .order-review-link:focus-visible {
            background: #dcecf9;
            text-decoration: underline
        }

        .order-detail-item-price {
            font-weight: 700;
            white-space: nowrap
        }

        .order-detail-body {
            padding: 15px 16px;
            color: var(--muted);
            line-height: 1.8
        }

        .order-detail-body strong {
            display: block;
            color: var(--ink);
            font-weight: 700
        }

        .order-detail-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 16px;
            border-bottom: 1px solid #f0f1f3
        }

        .order-detail-row:last-child {
            border-bottom: 0
        }

        .order-detail-label {
            color: var(--muted)
        }

        .order-detail-value {
            text-align: end;
            font-weight: 700
        }

        .order-detail-badge {
            display: inline-flex;
            align-items: center;
            border-radius: 12px;
            padding: 4px 10px;
            font-size: 12px;
            font-weight: 700
        }

        .order-detail-topline {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px
        }

        .order-detail-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border: 1px solid var(--platform-primary-color);
            border-radius: 6px;
            background: #fff;
            color: var(--platform-primary-color);
            font-size: 13px;
            font-weight: 700;
            text-decoration: none !important;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .order-detail-back:hover {
            background: var(--platform-primary-color);
            color: #fff;
            border-color: var(--platform-primary-color);
        }

        .order-detail-date {
            color: var(--muted);
            font-size: 12px
        }

        .order-cancel {
            padding: 12px 16px;
            border-top: 1px solid var(--line)
        }

        .order-cancel summary {
            color: #b42318;
            font-weight: 700;
            cursor: pointer
        }

        .order-cancel textarea {
            width: 100%;
            min-height: 82px;
            margin-top: 12px;
            padding: 10px;
            border: 1px solid var(--line);
            border-radius: 5px;
            resize: vertical
        }

        .order-cancel button {
            margin-top: 8px;
            padding: 9px 14px;
            border-radius: 5px;
            background: #b42318;
            color: #fff;
            font-weight: 700
        }

        .order-cancel-note {
            padding: 12px 16px;
            color: var(--muted);
            font-size: 12px
        }

        .empty {
            text-align: center;
            color: var(--muted);
            padding: 40px 10px
        }

        .pagination_sec {
            margin-top: 18px;
            display: flex;
            justify-content: center
        }

        .pagination_sec .cdp {
            font-size: 0
        }

        .pagination_sec .cdp nav {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
            justify-content: center
        }

        .pagination_sec .cdp .cdp_i {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            min-width: 34px;
            height: 34px;
            padding: 0 12px;
            margin: 0;
            border: 1px solid var(--line);
            border-radius: 5px;
            background: #fff;
            color: var(--ink);
            font-size: 13px;
            font-weight: 600;
            line-height: 1;
            text-decoration: none;
            box-sizing: border-box
        }

        .pagination_sec .cdp .cdp_i:first-child,
        .pagination_sec .cdp .cdp_i:last-child {
            padding: 0 14px
        }

        .pagination_sec .cdp a.cdp_i:hover {
            border-color: var(--yellow);
            background: #fffdf3;
            color: var(--yellow-deep)
        }

        .pagination_sec .cdp .cdp_i.active {
            background-color: var(--yellow) !important;
            border-color: var(--yellow) !important;
            color: var(--ink) !important
        }

        .pagination_sec .cdp .cdp_i.disabled {
            opacity: .45;
            cursor: not-allowed
        }

        .pagination_sec .cdp .cdp_i i {
            font-size: 14px
        }

        .address-card {
            border: 1px solid var(--line);
            border-radius: 6px;
            padding: 14px;
            margin-bottom: 10px
        }

        .address-card p {
            margin: 6px 0 0;
            color: var(--muted)
        }

        @media(max-width:800px) {
            .account-layout {
                grid-template-columns: minmax(0, 1fr);
                gap: 14px
            }

            .account-tabs {
                position: static;
                flex-direction: row;
                align-items: stretch;
                overflow-x: auto;
                padding: 8px
            }

            .account-tab {
                flex: 0 0 auto;
                min-height: 44px;
                white-space: nowrap
            }

            .account-summary {
                gap: 15px;
                padding: 18px
            }

            .order-detail-layout {
                grid-template-columns: minmax(0, 1fr)
            }
        }

        @media(max-width:520px) {
            .profile-grid {
                grid-template-columns: minmax(0, 1fr);
                gap: 14px
            }

            .order-detail-topline {
                align-items: flex-start;
                flex-direction: column
            }

            .order-detail-item {
                grid-template-columns: 44px minmax(0, 1fr);
                gap: 10px
            }

            .order-detail-item img {
                width: 44px;
                height: 44px
            }

            .order-detail-item-price {
                grid-column: 2;
                font-size: 12px
            }
        }
    </style>
@endsection

@section('scripts')
    @include('shared.maps')
    <script>
        window.initializeAddressLocationForm = window.initializeAddressLocationForm || function (form) {
            if (!form || form.dataset.locationInitialized === 'true') return;
            var configElement = form.querySelector('.address-location-data');
            if (!configElement) return;

            var config = JSON.parse(configElement.textContent);
            var countrySelect = form.querySelector('#address-country');
            var regionSelect = form.querySelector('#address-region');
            var citySelect = form.querySelector('#address-city');
            var districtSelect = form.querySelector('#address-district');
            if (!countrySelect || !regionSelect || !citySelect || !districtSelect) return;

            function populate(select, items, placeholder, selectedId) {
                select.replaceChildren(new Option(placeholder, ''));
                (items || []).forEach(function (item) {
                    select.add(new Option(item.title, item.id));
                });
                select.value = selectedId || '';
                select.disabled = !items || items.length === 0;
                var search = form.querySelector('[data-search-select="' + select.id + '"]');
                if (search) {
                    search.value = '';
                    filterLocationOptions(search, select);
                    search.disabled = select.disabled;
                }
            }

            function filterLocationOptions(search, select) {
                var query = search.value.trim().toLocaleLowerCase();
                Array.prototype.forEach.call(select.options, function (option, index) {
                    option.hidden = index > 0 && query !== '' && !option.text.toLocaleLowerCase().includes(query);
                });
            }

            form.querySelectorAll('[data-search-select]').forEach(function (search) {
                var select = form.querySelector('#' + search.dataset.searchSelect);
                if (!select) return;
                search.disabled = select.disabled;
                search.addEventListener('input', function () { filterLocationOptions(search, select); });
                select.addEventListener('change', function () {
                    search.value = '';
                    filterLocationOptions(search, select);
                });
            });

            function populateRegions(selectedId) {
                populate(regionSelect, config.regionsByCountry[countrySelect.value], config.selectRegion, selectedId);
            }

            function populateCities(selectedId) {
                populate(citySelect, config.citiesByRegion[regionSelect.value], config.selectCity, selectedId);
            }

            function populateDistricts(selectedId) {
                populate(districtSelect, config.districtsByCity[citySelect.value], config.selectDistrict, selectedId);
            }

            countrySelect.addEventListener('change', function () {
                populateRegions('');
                populateCities('');
                populateDistricts('');
            });
            regionSelect.addEventListener('change', function () {
                populateCities('');
                populateDistricts('');
            });

            citySelect.addEventListener('change', function () {
                populateDistricts('');
            });

            populateRegions(config.initialRegionId);
            populateCities(config.initialCityId);
            populateDistricts(config.initialDistrictId);
            form.dataset.locationInitialized = 'true';
        };

        window.initializeAddressMapPicker = window.initializeAddressMapPicker || function (form) {
            if (!form || form.dataset.mapInitialized === 'true') return;

            var mapElement = form.querySelector('[data-address-map]');
            var latitudeInput = form.querySelector('input[name="latitude"]');
            var longitudeInput = form.querySelector('input[name="longitude"]');
            var coordinatesOutput = form.querySelector('[data-address-coordinates]');
            var mapStatus = form.querySelector('[data-address-map-status]');
            var locateButton = form.querySelector('[data-address-use-location]');
            if (!mapElement || !latitudeInput || !longitudeInput || !coordinatesOutput || !mapStatus) return;
            if (!window.L) {
                mapStatus.textContent = @json(__('ecommerce::ecommerce.map_load_error'));
                return;
            }

            var addressMap = L.map(mapElement).setView([24.7136, 46.6753], 5);
            TaqaMaps.addBaseLayers(addressMap);

            var marker = null;
            function setLocation(latitude, longitude) {
                var position = L.latLng(latitude, longitude);
                if (marker) {
                    marker.setLatLng(position);
                } else {
                    marker = L.marker(position, { draggable: true }).addTo(addressMap);
                    marker.on('dragend', function (event) {
                        var draggedPosition = event.target.getLatLng();
                        setLocation(draggedPosition.lat, draggedPosition.lng);
                    });
                }

                latitudeInput.value = position.lat.toFixed(7);
                longitudeInput.value = position.lng.toFixed(7);
                coordinatesOutput.textContent = latitudeInput.value + ', ' + longitudeInput.value;
                mapStatus.textContent = @json(__('ecommerce::ecommerce.location_selected')) + ': ' +
                    position.lat.toFixed(5) + ', ' + position.lng.toFixed(5);
            }

            addressMap.on('click', function (event) {
                setLocation(event.latlng.lat, event.latlng.lng);
            });

            var latitude = parseFloat(latitudeInput.value);
            var longitude = parseFloat(longitudeInput.value);
            if (Number.isFinite(latitude) && Number.isFinite(longitude) && (latitude !== 0 || longitude !== 0)) {
                setLocation(latitude, longitude);
                addressMap.setView([latitude, longitude], 15);
            } else {
                mapStatus.textContent = @json(__('ecommerce::ecommerce.location_selection_required'));
            }

            if (locateButton) {
                locateButton.addEventListener('click', function () {
                    if (!navigator.geolocation) {
                        mapStatus.textContent = @json(__('ecommerce::ecommerce.location_unavailable'));
                        return;
                    }

                    locateButton.disabled = true;
                    navigator.geolocation.getCurrentPosition(function (position) {
                        setLocation(position.coords.latitude, position.coords.longitude);
                        addressMap.setView([position.coords.latitude, position.coords.longitude], 16);
                        locateButton.disabled = false;
                    }, function () {
                        mapStatus.textContent = @json(__('ecommerce::ecommerce.location_unavailable'));
                        locateButton.disabled = false;
                    }, { enableHighAccuracy: true, timeout: 10000 });
                });
            }

            form.dataset.mapInitialized = 'true';
            var modal = mapElement.closest('.modal');
            if (modal) {
                modal.addEventListener('shown.bs.modal', function () {
                    addressMap.invalidateSize();
                }, { once: true });
            }
        };

        function showAccountModal(modalElement) {
            if (!window.bootstrap || !window.bootstrap.Modal) {
                throw new Error(@json(__('ecommerce::ecommerce.try_again_error')));
            }
            var modal = window.bootstrap.Modal.getInstance(modalElement) || new window.bootstrap.Modal(modalElement);
            modal.show();
        }

        function hideAccountModal(modalElement) {
            if (!modalElement || !window.bootstrap || !window.bootstrap.Modal) return;
            var modal = window.bootstrap.Modal.getInstance(modalElement);
            if (modal) modal.hide();
        }

        function notifyAccountAddress(message, type) {
            var feedback = document.querySelector('[data-address-feedback]');
            if (feedback) {
                feedback.textContent = message;
                feedback.className = 'alert ' + (type === 'danger' ? 'alert-danger' : 'alert-success');
                feedback.hidden = false;
                return;
            }
            if (typeof window.showNotification === 'function') {
                window.showNotification(message, type);
            } else {
                window.alert(message);
            }
        }

        async function refreshAccountAddressList(url) {
            var response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'text/html' }
            });
            if (!response.ok) throw new Error(@json(__('ecommerce::ecommerce.try_again_error')));

            var html = await response.text();
            var parsedPage = new DOMParser().parseFromString(html, 'text/html');
            var updatedList = parsedPage.querySelector('[data-address-list]');
            var currentList = document.querySelector('[data-address-list]');
            if (!updatedList || !currentList) {
                window.location.assign(response.url || url);
                return;
            }

            currentList.replaceWith(updatedList);
            window.history.replaceState(window.history.state, '', response.url || url);
        }

        document.querySelectorAll('.address-form').forEach(function (form) {
            window.initializeAddressLocationForm(form);
            window.initializeAddressMapPicker(form);
        });

        document.addEventListener('click', function (event) {
            if (!event.target || !event.target.closest) return;

            var addressModalButton = event.target.closest('[data-address-modal-url]');
            if (addressModalButton) {
                event.preventDefault();
                var modalElement = document.getElementById('accountAddressModal');
                var modalBody = document.getElementById('accountAddressModalBody');
                var modalTitle = document.getElementById('accountAddressModalTitle');
                modalTitle.textContent = addressModalButton.dataset.addressModalTitle || '';
                modalBody.innerHTML = '<div class="text-center py-4"><span class="spinner-border" role="status"></span></div>';
                showAccountModal(modalElement);

                fetch(addressModalButton.dataset.addressModalUrl, {
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'text/html',
                        'X-Address-Modal': 'true',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }).then(function (response) {
                    if (!response.ok) throw new Error(@json(__('ecommerce::ecommerce.try_again_error')));
                    return response.text();
                }).then(function (formHtml) {
                    modalBody.innerHTML = formHtml;
                    var form = modalBody.querySelector('.address-form');
                    window.initializeAddressLocationForm(form);
                    window.initializeAddressMapPicker(form);
                }).catch(function (error) {
                    modalBody.innerHTML = '';
                    hideAccountModal(modalElement);
                    notifyAccountAddress(error.message || @json(__('ecommerce::ecommerce.try_again_error')), 'danger');
                });
                return;
            }

            var deleteButton = event.target.closest('[data-address-delete-url]');
            if (deleteButton) {
                event.preventDefault();
                var deleteForm = document.querySelector('.address-delete-form');
                deleteForm.action = deleteButton.dataset.addressDeleteUrl;
                document.getElementById('deleteAddressConfirmTitle').textContent = deleteButton.dataset.addressTitle || '';
                showAccountModal(document.getElementById('deleteAddressConfirmModal'));
            }
        });

        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form.matches) return;
            var isAddressForm = form.matches('.address-form[data-async-save="true"]');
            var isModalAddressForm = form.matches('.address-form[data-address-modal-form="true"]');
            var isDeleteForm = form.matches('.address-delete-form[data-async-delete="true"]');
            if (!isAddressForm && !isDeleteForm) return;

            event.preventDefault();
            if (form.dataset.submitting === 'true') return;

            var submitButton = form.querySelector('[type="submit"]');
            form.dataset.submitting = 'true';
            form.classList.add('is-submitting');
            if (submitButton) submitButton.disabled = true;

            (async function () {
                var response = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: new FormData(form)
                });

                if (response.redirected) {
                    window.location.assign(response.url);
                    return;
                }

                var result = await response.json().catch(function () { return null; });
                if (!response.ok || !result || result.success !== true || !result.redirect_url) {
                    var message = result && result.message;
                    if (result && result.errors) {
                        var firstError = Object.keys(result.errors)[0];
                        message = firstError && result.errors[firstError][0] || message;
                    }
                    throw new Error(message || @json(__('ecommerce::ecommerce.try_again_error')));
                }

                if (isModalAddressForm || isDeleteForm) {
                    hideAccountModal(form.closest('.modal'));
                    await refreshAccountAddressList(result.redirect_url);
                    notifyAccountAddress(result.message, 'success');
                    return;
                }

                var pageResponse = await fetch(result.redirect_url, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'text/html' }
                });
                if (!pageResponse.ok) {
                    throw new Error(@json(__('ecommerce::ecommerce.try_again_error')));
                }

                var pageHtml = await pageResponse.text();
                var parsedPage = new DOMParser().parseFromString(pageHtml, 'text/html');
                var updatedContent = parsedPage.querySelector('.account-content');
                var currentContent = document.querySelector('.account-content');
                if (!updatedContent || !currentContent) {
                    window.location.assign(pageResponse.url || result.redirect_url);
                    return;
                }

                currentContent.replaceWith(updatedContent);
                window.history.replaceState(window.history.state, '', pageResponse.url || result.redirect_url);
                notifyAccountAddress(result.message, 'success');
            })().catch(function (error) {
                notifyAccountAddress(error.message || @json(__('ecommerce::ecommerce.try_again_error')), 'danger');
            }).finally(function () {
                if (submitButton && submitButton.isConnected) submitButton.disabled = false;
                if (form.isConnected) {
                    form.classList.remove('is-submitting');
                    delete form.dataset.submitting;
                }
            });
        }, true);
    </script>
@endsection

@section('content')
    <section class="account-hero">
        <div class="container">
            <h1>@lang('ecommerce::ecommerce.my_account')</h1>
            <p>@lang('ecommerce::ecommerce.account_hero_desc')</p>
        </div>
    </section>
    <main class="account-main">
        <div class="container">
            <section class="account-summary">
                <div class="user-info">
                    <div class="avatar"><i class="fa fa-user-o"></i></div>
                    <div>
                        <h2>{{ $user->name }}</h2>
                        <p class="ltr">{{ $user->email }}</p>
                    </div>
                </div>
                {{--
                <div class="balance">
                    <i class="ti-wallet"></i>
                    <div>
                        <strong class="num">{{ number_format($user->balance, 2) }}</strong>
                        <small>@lang('ecommerce::ecommerce.currency_symbol')</small>
                    </div>
                </div>
                --}}
            </section>
            <div class="account-layout">
                <nav class="account-tabs" aria-label="@lang('ecommerce::ecommerce.my_account')">
                    <a class="account-tab {{ in_array($section, ['profile', 'edit_profile'], true) ? 'active' : '' }}" href="{{ route('account.index') }}"><i class="ti-user"></i><span>@lang('ecommerce::ecommerce.personal_info')</span></a>
                    <a class="account-tab {{ in_array($section, ['orders', 'order_details'], true) ? 'active' : '' }}" href="{{ route('account.index', ['section' => 'orders']) }}"><i class="ti-package"></i><span>@lang('ecommerce::ecommerce.orders')</span></a>
                    <a class="account-tab {{ in_array($section, ['service_requests', 'service_request_details'], true) ? 'active' : '' }}" href="{{ route('account.index', ['section' => 'service_requests']) }}"><i class="ti-settings"></i><span>{{ config('app.brand') === 'taqa360' ? __('ecommerce::ecommerce.sr_workspace_my_requests') : __('ecommerce::ecommerce.service_requests') }}</span></a>
                    <a class="account-tab {{ in_array($section, ['addresses', 'create_address', 'edit_address'], true) ? 'active' : '' }}" href="{{ route('account.index', ['section' => 'addresses']) }}"><i class="ti-location-pin"></i><span>@lang('ecommerce::ecommerce.addresses')</span></a>
                    {{-- <a class="account-tab {{ in_array($section, ['wallet', 'wallet_deposit', 'wallet_withdraw'], true) ? 'active' : '' }}" href="{{ route('account.wallet.index') }}"><i class="ti-wallet"></i><span>@lang('ecommerce::ecommerce.my_wallet')</span></a> --}}
                </nav>
                <section class="account-content">
                    @if(!in_array($section, ['service_requests', 'service_request_details'], true))
                        <div class="content-heading {{ in_array($section, ['profile', 'edit_profile'], true) ? 'profile-heading' : '' }} {{ in_array($section, ['orders', 'addresses'], true) ? 'orders-heading' : '' }} {{ $section === 'addresses' ? 'address-heading' : '' }}">
                            <h2>
                                @if(in_array($section, ['profile', 'edit_profile'], true))
                                    @lang('ecommerce::ecommerce.personal_info')
                                @elseif($section === 'create_address')
                                    @lang('ecommerce::ecommerce.add_new_address')
                                @elseif($section === 'edit_address')
                                    @lang('ecommerce::ecommerce.edit_address')
                                @elseif($section === 'orders')
                                    @lang('ecommerce::ecommerce.orders')
                                @elseif($section === 'order_details')
                                    @lang('ecommerce::ecommerce.order_details')
                                @elseif($section === 'service_request_details')
                                    @lang('ecommerce::ecommerce.service_request_details')
                                @elseif($section === 'wallet')
                                    @lang('ecommerce::ecommerce.my_wallet')
                                @elseif($section === 'wallet_deposit')
                                    @lang('ecommerce::ecommerce.deposit_funds')
                                @elseif($section === 'wallet_withdraw')
                                    @lang('ecommerce::ecommerce.withdraw_funds')
                                @else
                                    @lang('ecommerce::ecommerce.addresses')
                                @endif
                            </h2>
                            @if($section === 'profile')
                                <a class="account-button" href="{{ route('account.edit-profile') }}"><i class="ti-pencil"></i> @lang('ecommerce::ecommerce.edit_profile')</a>
                            @elseif($section === 'edit_profile')
                                <button type="button" class="password-change-trigger" data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                                    <i class="ti-key"></i> @lang('ecommerce::ecommerce.change_password')
                                </button>
                            @elseif($section === 'orders')
                                <span class="order-count">{{ $orders->total() }} @lang('ecommerce::ecommerce.orders')</span>
                            @elseif($section === 'addresses')
                                <button class="account-button primary" type="button"
                                        data-address-modal-url="{{ route('account.create_address') }}"
                                        data-address-modal-title="@lang('ecommerce::ecommerce.add_new_address')">
                                    <i class="ti-plus"></i> @lang('ecommerce::ecommerce.add_new_address')
                                </button>
                            @endif
                        </div>
                    @endif

                    @if($section === 'profile')
                        <div class="profile-grid">
                            <div class="profile-field"><span>@lang('ecommerce::ecommerce.name')</span><strong>{{ $user->name }}</strong></div>
                            <div class="profile-field"><span>@lang('ecommerce::ecommerce.email')</span><strong class="ltr">{{ $user->email }}</strong></div>
                            <div class="profile-field"><span>@lang('ecommerce::ecommerce.phone')</span><strong class="num">{{ $user->phone ?? '-' }}</strong></div>
                            <div class="profile-field"><span>@lang('ecommerce::ecommerce.date_of_birth')</span><strong>{{ $user->date_of_birth ? $user->date_of_birth->format('d M Y') : '-' }}</strong></div>
                        </div>
                    @elseif($section === 'edit_profile')
                        <form action="{{ route('account.update-profile') }}" method="POST">
                            @csrf
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="account-form-group">
                                        <label for="account-name">@lang('ecommerce::ecommerce.name') *</label>
                                        <input id="account-name" type="text" name="name" value="{{ old('name', $user->name) }}" required>
                                        @error('name')<small class="text-danger">{{ $message }}</small>@enderror
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="account-form-group">
                                        <label for="account-email">@lang('ecommerce::ecommerce.email') *</label>
                                        <input id="account-email" type="email" dir="ltr" name="email" value="{{ old('email', $user->email) }}" readonly required style="background-color:#f4f6f9;cursor:not-allowed;">
                                        @error('email')<small class="text-danger">{{ $message }}</small>@enderror
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="account-form-group">
                                        <label for="account-phone">@lang('ecommerce::ecommerce.phone')</label>
                                        <input id="account-phone" type="text" dir="ltr" name="phone" value="{{ old('phone', $user->phone) }}">
                                        @error('phone')<small class="text-danger">{{ $message }}</small>@enderror
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="account-form-group">
                                        <label for="account-date-of-birth">@lang('ecommerce::ecommerce.date_of_birth')</label>
                                        <input id="account-date-of-birth" type="date" name="date_of_birth" value="{{ old('date_of_birth', $user->date_of_birth?->format('Y-m-d')) }}">
                                        @error('date_of_birth')<small class="text-danger">{{ $message }}</small>@enderror
                                    </div>
                                </div>
                            </div>
                            <div class="account-form-actions">
                                <button type="submit"><i class="ti-check"></i> @lang('ecommerce::ecommerce.save_changes')</button>
                                <a href="{{ route('account.index') }}">@lang('ecommerce::ecommerce.cancel')</a>
                            </div>
                        </form>
                        <div class="modal fade" id="changePasswordModal" tabindex="-1" aria-labelledby="changePasswordModalLabel" aria-hidden="true" @if($errors->has('current_password') || $errors->has('password') || $errors->has('password_confirmation')) data-open-on-error="true" @endif>
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <form id="changePasswordForm" action="{{ route('account.update-password') }}" method="POST" novalidate>
                                        @csrf
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="changePasswordModalLabel">@lang('ecommerce::ecommerce.change_password')</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="@lang('ecommerce::ecommerce.close')"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="alert alert-danger d-none password-modal-form-error" data-password-form-error role="alert"></div>
                                            <div class="mb-3">
                                                <label for="modal-current-password" class="form-label">@lang('ecommerce::ecommerce.current_password')</label>
                                                <input id="modal-current-password" type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password" required>
                                                <small class="text-danger password-modal-error" data-password-error="current_password">@error('current_password'){{ $message }}@enderror</small>
                                            </div>
                                            <div class="mb-3">
                                                <label for="modal-new-password" class="form-label">@lang('ecommerce::ecommerce.new_password')</label>
                                                <input id="modal-new-password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required>
                                                <small class="text-danger password-modal-error" data-password-error="password">@error('password'){{ $message }}@enderror</small>
                                            </div>
                                            <div class="mb-3">
                                                <label for="modal-confirm-password" class="form-label">@lang('ecommerce::ecommerce.confirm_password')</label>
                                                <input id="modal-confirm-password" type="password" name="password_confirmation" class="form-control @error('password_confirmation') is-invalid @enderror" autocomplete="new-password" required>
                                                <small class="text-danger password-modal-error" data-password-error="password_confirmation">@error('password_confirmation'){{ $message }}@enderror</small>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">@lang('ecommerce::ecommerce.cancel')</button>
                                            <button type="submit" class="password-modal-submit">
                                                <i class="ti-check password-modal-idle-icon" aria-hidden="true"></i>
                                                <span>@lang('ecommerce::ecommerce.save_changes')</span>
                                                <i class="fa fa-spinner fa-spin password-modal-spinner d-none" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @elseif($section === 'orders')
                        @if($orders->count())
                            <div class="account-table-wrap orders-table-wrap">
                                <table class="data-table orders-table">
                                    <thead>
                                        <tr>
                                            <th>@lang('ecommerce::ecommerce.order_number')</th>
                                            <th>@lang('ecommerce::ecommerce.date')</th>
                                            <th>@lang('ecommerce::ecommerce.status')</th>
                                            <th>@lang('ecommerce::ecommerce.amount')</th>
                                            <th>@lang('ecommerce::ecommerce.details')</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($orders as $order)
                                            <tr>
                                                <td class="num">#{{ $order->code ?? $order->order_number ?? $order->id }}</td>
                                                <td class="num" dir="ltr">{{ $order->displayOrderDate('d/m/Y - H:i') }}</td>
                                                <td><span class="status-badge {{ $order->status_color }}">{{ $order->status_label }}</span></td>
                                                <td>{{ \App\Domain\AppBase\Models\Setting\Currency::format($order->total_after_vat ?? $order->total_after_discount ?? $order->merchantGross) }}</td>
                                                <td><a class="order-details-link" href="{{ route('account.order', $order->id) }}">@lang('ecommerce::ecommerce.view_details')</a></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="empty">@lang('ecommerce::ecommerce.no_orders_yet')</div>
                        @endif
                        @if($orders->hasPages())
                            <div class="pagination_sec">
                                <div class="content_detail__pagination cdp">
                                    {!! $orders->links(view()->exists('vendor.pagination.custom') ? 'vendor.pagination.custom' : 'pagination::bootstrap-4') !!}
                                </div>
                            </div>
                        @endif
                    @elseif($section === 'order_details')
                        @php
                            $savedAddress = $order->address;
                            $addressRaw = $order->addressInOrder;
                            $address = is_string($addressRaw) ? json_decode($addressRaw, true) : (is_array($addressRaw) ? $addressRaw : []);

                            $resolveTitle = function($obj) {
                                if (is_string($obj)) return $obj;
                                if (is_array($obj)) {
                                    return $obj[app()->getLocale()] ?? reset($obj);
                                }
                                return null;
                            };

                            $countryName = $savedAddress?->country?->title
                                ?? (isset($address['country']['title']) ? $resolveTitle($address['country']['title']) : null)
                                ?? ($address['country_name'] ?? null)
                                ?? (isset($address['country_id']) ? \App\Domain\AppBase\Models\Location\Country::find($address['country_id'])?->title : null);

                            $cityName = $savedAddress?->city?->title
                                ?? (isset($address['city']['title']) ? $resolveTitle($address['city']['title']) : null)
                                ?? ($address['city_name'] ?? null)
                                ?? (isset($address['city_id']) ? \App\Domain\AppBase\Models\Location\City::find($address['city_id'])?->title : null);

                            $districtName = $savedAddress?->district_name
                                ?: ($savedAddress?->distract?->title
                                ?? ($address['district_name'] ?? null)
                                ?? (isset($address['distract_id']) ? \App\Domain\AppBase\Models\Location\Distract::find($address['distract_id'])?->title : null));

                            $streetAddress = $savedAddress?->address ?? ($address['address'] ?? null);

                            $addressTitle = is_array($savedAddress?->title)
                                ? ($savedAddress->title[app()->getLocale()] ?? reset($savedAddress->title))
                                : ($savedAddress?->title ?? (is_array($address['title'] ?? null) ? ($address['title'][app()->getLocale()] ?? reset($address['title'])) : ($address['title'] ?? null)));

                            $hasAddressInfo = $savedAddress || !empty($address) || $countryName || $cityName || $streetAddress;

                            $statusValue = $order->displayStatus()?->value;
                            $forbiddenStatuses = [
                                \App\Application\Marketplace\Enums\MerchantOrderStatuses::READY->value,
                                \App\Application\Marketplace\Enums\MerchantOrderStatuses::CANCELLED->value,
                                \App\Application\Marketplace\Enums\MerchantOrderStatuses::ON_WAY->value,
                                \App\Application\Marketplace\Enums\MerchantOrderStatuses::EXPIRED->value,
                                \App\Application\Marketplace\Enums\MerchantOrderStatuses::PREVIOUS->value,
                                \App\Application\Marketplace\Enums\MerchantOrderStatuses::CURRENT->value,
                            ];
                            $isCancellable = $order->displayStatus() !== null && !in_array($statusValue, $forbiddenStatuses, true);
                        @endphp

                        <div class="order-detail-topline">
                            <a class="order-detail-back" href="{{ route('account.orders') }}"><i class="ti-arrow-{{ app()->getLocale() === 'ar' ? 'right' : 'left' }}"></i> @lang('ecommerce::ecommerce.back_to_orders')</a>
                            <span class="order-detail-date" dir="ltr">{{ $order->displayOrderDate('d/m/Y - H:i') }}</span>
                        </div>

                        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
                        @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

                        <div class="order-detail-layout">
                            <div class="order-detail-main">
                                <section class="order-detail-panel">
                                    <h3>@lang('ecommerce::ecommerce.items') <span class="order-detail-count">{{ $order->orderItems->count() }}</span></h3>
                                    <div class="order-detail-items">
                                        @foreach($order->orderItems as $item)
                                            <article class="order-detail-item">
                                                <img src="{{ $item->item?->image_path ?: asset($platformBrand['logo']) }}" alt="{{ $item->item_name ?? $item->item?->title ?? __('ecommerce::ecommerce.product_label') }}">
                                                <div>
                                                    <p class="order-detail-item-name">{{ $item->item_name ?? $item->item?->title ?? __('ecommerce::ecommerce.product_label') }}</p>
                                                    <div class="order-detail-item-meta">
                                                        <span>@lang('ecommerce::ecommerce.quantity'): {{ $item->qty }}</span>
                                                        @if($order->displayStatus() === \App\Application\Marketplace\Enums\MerchantOrderStatuses::PREVIOUS && $item->item_id && $item->item)
                                                            <a class="order-review-link" href="{{ route('product.show', $item->item_id) }}#review-form">
                                                                <span aria-hidden="true">☆</span>
                                                                @lang('ecommerce::reviews.rate')
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                                <span class="order-detail-item-price">{{ \App\Domain\AppBase\Models\Setting\Currency::format($item->subtotal) }}</span>
                                            </article>
                                        @endforeach
                                    </div>
                                </section>

                                <section class="order-detail-panel">
                                    <h3>@lang('ecommerce::ecommerce.shipping_details')</h3>
                                    @if($hasAddressInfo)
                                        <div class="order-detail-body">
                                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                                <strong>{{ $order->client_name ?? $order->user?->name ?? '-' }}</strong>
                                                @if($addressTitle)
                                                    <span class="order-detail-badge secondary" style="font-size:11px;">{{ $addressTitle }}</span>
                                                @endif
                                            </div>
                                            @if($order->client_phone ?? $order->user?->phone)
                                                <span>{{ $order->client_phone ?? $order->user?->phone }}</span><br>
                                            @endif
                                            <span style="display:inline-block; margin-top:4px;">
                                                <i class="ti-location-pin text-muted"></i>
                                                {{ implode(' - ', array_filter([$countryName, $cityName, $districtName, $streetAddress])) }}
                                            </span>
                                        </div>
                                    @else
                                        <div class="order-detail-body">@lang('ecommerce::ecommerce.no_address_found')</div>
                                    @endif
                                </section>
                            </div>

                            <aside class="order-detail-sidebar">
                                <section class="order-detail-panel">
                                    <h3>@lang('ecommerce::ecommerce.order_status')</h3>
                                    <div class="order-detail-row">
                                        <span class="order-detail-label">@lang('ecommerce::ecommerce.order_status')</span>
                                        <span class="order-detail-badge {{ $order->status_color }}">{{ $order->status_label }}</span>
                                    </div>
                                    <div class="order-detail-row">
                                        <span class="order-detail-label">@lang('ecommerce::ecommerce.payment_status')</span>
                                        <span class="order-detail-badge {{ $order->payment_color }}">{{ $order->payment_label }}</span>
                                    </div>
                                    @if($isCancellable)
                                        <details class="order-cancel">
                                            <summary>@lang('ecommerce::ecommerce.cancel_order')</summary>
                                            <form action="{{ route('account.order.cancel', $order->id) }}" method="POST">
                                                @csrf
                                                <label class="sr-only" for="cancel-reason">@lang('ecommerce::ecommerce.confirm_cancel_order')</label>
                                                <textarea id="cancel-reason" name="cancellation_reason" placeholder="@lang('ecommerce::ecommerce.cancel_reason_placeholder')" required></textarea>
                                                <button type="submit">@lang('ecommerce::ecommerce.submit_cancel')</button>
                                            </form>
                                        </details>
                                    @elseif($statusValue === \App\Application\Marketplace\Enums\MerchantOrderStatuses::CANCELLED->value)
                                        <div class="order-cancel-note">@lang('ecommerce::ecommerce.order_cancelled')</div>
                                        @php $cancelHistory = $order->orders_history->sortByDesc('created_at')->first(); @endphp
                                        @if($cancelHistory?->reason)
                                            <div class="order-detail-body"><strong>@lang('ecommerce::ecommerce.cancellation_reason')</strong>{{ $cancelHistory->reason }}</div>
                        @endif
                                    @elseif(in_array($statusValue, [
                                        \App\Application\Marketplace\Enums\MerchantOrderStatuses::CURRENT->value,
                                        \App\Application\Marketplace\Enums\MerchantOrderStatuses::READY->value,
                                        \App\Application\Marketplace\Enums\MerchantOrderStatuses::ON_WAY->value,
                                    ], true))
                                        <div class="order-cancel-note">@lang('ecommerce::ecommerce.cannot_cancel_order_in_progress')</div>
                                    @endif
                                </section>

                                <section class="order-detail-panel">
                                    <h3>@lang('ecommerce::ecommerce.order_summary')</h3>
                                    <div class="order-detail-row"><span class="order-detail-label">@lang('ecommerce::ecommerce.subtotal')</span><span class="order-detail-value">{{ \App\Domain\AppBase\Models\Setting\Currency::format($order->subtotal) }}</span></div>
                                    @if($order->delivery_fee > 0)
                                        <div class="order-detail-row"><span class="order-detail-label">@lang('ecommerce::ecommerce.delivery_fee')</span><span class="order-detail-value">{{ \App\Domain\AppBase\Models\Setting\Currency::format($order->delivery_fee) }}</span></div>
                                    @endif
                                    @if($order->vat > 0)
                                        <div class="order-detail-row"><span class="order-detail-label">@lang('ecommerce::ecommerce.vat')</span><span class="order-detail-value">{{ \App\Domain\AppBase\Models\Setting\Currency::format($order->vat) }}</span></div>
                                    @endif
                                    @if($order->discount > 0)
                                        <div class="order-detail-row"><span class="order-detail-label">{{ $order->discountSourceLabel() }}</span><span class="order-detail-value">-{{ \App\Domain\AppBase\Models\Setting\Currency::format($order->discount) }}</span></div>
                                    @endif
                                    <div class="order-detail-row"><strong>@lang('ecommerce::ecommerce.grand_total')</strong><strong class="order-detail-value">{{ \App\Domain\AppBase\Models\Setting\Currency::format($order->total_after_vat ?? $order->total_after_discount ?? $order->merchantGross) }}</strong></div>
                                    <div class="order-detail-row"><span class="order-detail-label">@lang('ecommerce::ecommerce.payment_method')</span><span class="order-detail-value">{{ $order->payment_method }}</span></div>
                                </section>
                            </aside>
                        </div>
                    @elseif($section === 'service_requests')
                        @include('ecommerce::pages.account._service_requests')
                    @elseif($section === 'service_request_details')
                        @include('ecommerce::pages.account._service_request_details')
                    @elseif($section === 'wallet')
                        @include('ecommerce::pages.account.wallet._index', ['hide_header' => true])
                    @elseif($section === 'wallet_deposit')
                        @include('ecommerce::pages.account.wallet._deposit', ['hide_header' => true])
                    @elseif($section === 'wallet_withdraw')
                        @include('ecommerce::pages.account.wallet._withdraw', ['hide_header' => true])
                    @elseif($section === 'addresses')
                        <div data-address-feedback role="status" aria-live="polite" hidden></div>
                        <div class="account-address-list" data-address-list>
                            @if($addresses->isNotEmpty())
                                <div class="account-table-wrap">
                                    <table class="data-table addresses-table">
                                        <thead>
                                            <tr>
                                                <th>@lang('ecommerce::ecommerce.address_label')</th>
                                                <th>@lang('ecommerce::ecommerce.country')</th>
                                                <th>@lang('ecommerce::ecommerce.region')</th>
                                                <th>@lang('ecommerce::ecommerce.city')</th>
                                                <th>@lang('ecommerce::ecommerce.district')</th>
                                                <th>@lang('ecommerce::ecommerce.default')</th>
                                                <th>@lang('ecommerce::ecommerce.actions')</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($addresses as $address)
                                                <tr>
                                                    <td>{{ $address->title ?? __('ecommerce::ecommerce.address') }}</td>
                                                    <td>{{ $address->country?->title ?? '-' }}</td>
                                                    <td>{{ $address->city?->region?->title ?? '-' }}</td>
                                                    <td>{{ $address->city?->title ?? '-' }}</td>
                                                    <td>{{ $address->district_name ?: ($address->distract?->title ?? '-') }}</td>
                                                    <td>
                                                        @if($address->is_default)
                                                            <span class="order-count">@lang('ecommerce::ecommerce.default')</span>
                                                        @else
                                                            -
                                                        @endif
                                                    </td>
                                                    <td>
                                                        <div class="d-flex gap-2">
                                                            <button class="account-button" type="button"
                                                                    title="@lang('ecommerce::ecommerce.edit')" aria-label="@lang('ecommerce::ecommerce.edit')"
                                                                    data-address-modal-url="{{ route('account.edit_address', $address->id) }}"
                                                                    data-address-modal-title="@lang('ecommerce::ecommerce.edit_address')">
                                                                <i class="ti-pencil" aria-hidden="true"></i>
                                                            </button>
                                                            <button class="account-button address-delete-button" type="button"
                                                                    title="@lang('ecommerce::ecommerce.delete')" aria-label="@lang('ecommerce::ecommerce.delete')"
                                                                    data-address-delete-url="{{ route('account.delete_address', $address->id) }}"
                                                                    data-address-title="{{ $address->title ?? __('ecommerce::ecommerce.address') }}">
                                                                <i class="ti-trash" aria-hidden="true"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @else
                                <div class="empty">@lang('ecommerce::ecommerce.no_addresses_message')</div>
                            @endif
                        </div>

                        <div class="modal fade" id="accountAddressModal" tabindex="-1" aria-labelledby="accountAddressModalTitle" aria-hidden="true">
                            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="accountAddressModalTitle"></h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="@lang('ecommerce::ecommerce.cancel')"></button>
                                    </div>
                                    <div class="modal-body" id="accountAddressModalBody"></div>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="deleteAddressConfirmModal" tabindex="-1" aria-labelledby="deleteAddressConfirmModalTitle" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="deleteAddressConfirmModalTitle">@lang('ecommerce::ecommerce.delete')</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="@lang('ecommerce::ecommerce.cancel')"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p>@lang('ecommerce::ecommerce.confirm_delete_address')</p>
                                        <strong id="deleteAddressConfirmTitle"></strong>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="account-button" data-bs-dismiss="modal">@lang('ecommerce::ecommerce.cancel')</button>
                                        <form class="address-delete-form" method="POST" data-async-delete="true">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="account-button primary">@lang('ecommerce::ecommerce.delete')</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @elseif($section === 'create_address')
                        @include('ecommerce::pages.account._create_address', ['useNewAccountLayout' => $useNewAccountLayout ?? false])
                    @elseif($section === 'edit_address')
                        @include('ecommerce::pages.account._edit_address', ['useNewAccountLayout' => $useNewAccountLayout ?? false])
                    @endif
                </section>
            </div>
        </div>
    </main>
@endsection
