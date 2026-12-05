{{--
    Shared store header: brand, search, service request, language, account, wishlist and cart.
    Optional: $searchAction (default categories page), $searchPlaceholder, $showLanguageSwitcher (default true).
--}}
@php
    $storeSearchAction = $searchAction ?? route('categories.index');
    $storeSearchPlaceholder = $searchPlaceholder ?? __('ecommerce::ecommerce.search_placeholder');
    $storeShowLanguage = $showLanguageSwitcher ?? true;
@endphp
<header>
    <div class="topbar">
        <div class="container topbar-inner">
            <a class="brand" href="{{ route('ecommerce.static') }}"><img class="brand-logo"
                    src="{{ asset($platformBrand['logo']) }}" alt="{{ __('ecommerce::ecommerce.site_name') }}"></a>
            <form class="search" id="store-search" method="get" action="{{ $storeSearchAction }}"><button type="submit"
                    aria-label="{{ __('ecommerce::ecommerce.search') }}">⌕</button><input name="q" type="search"
                    placeholder="{{ $storeSearchPlaceholder }}" aria-label="{{ __('ecommerce::ecommerce.search') }}"></form>
            <div class="top-actions">
                @auth
                    <form action="{{ route('logout') }}" method="POST" style="margin: 0;">
                        @csrf
                        <button type="submit" class="service account-entry">
                            <i class="fa fa-sign-out" aria-hidden="true"></i>
                            @lang('ecommerce::ecommerce.logout')
                        </button>
                    </form>
                @else
                    <a class="service account-entry" href="{{ route('auth.login') }}" up-follow="false">
                        <i class="fa fa-sign-in" aria-hidden="true"></i>
                        @lang('ecommerce::ecommerce.auth.login')
                    </a>
                    <a class="service account-register" href="{{ route('auth.register') }}" up-follow="false">
                        <i class="fa fa-user-plus" aria-hidden="true"></i>
                        @lang('ecommerce::ecommerce.auth.create_account')
                    </a>
                @endauth
                <a class="service" href="{{ auth()->check() ? route('service-requests.create', ['form' => 1]) : route('auth.login', ['redirect' => route('service-requests.create', ['form' => 1])]) }}"
                    up-follow="false">
                    <i class="fa fa-plus-circle"></i>
                    @lang('ecommerce::ecommerce.request_service')
                </a>
                @if($storeShowLanguage)
                    @include('ecommerce::partials.language-switcher')
                @endif
                <a class="action" href="{{ route('account.index') }}"
                   aria-label="@lang('ecommerce::ecommerce.my_account')">
                    <i class="fa fa-user-o"></i>
                </a>
                @auth
                    @include('shared.notification-dropdown', [
                        'notifications' => $notificationFeed,
                        'notificationVariant' => 'store',
                    ])
                @endauth
                @include('ecommerce::partials.wishlist-widget')
                @include('ecommerce::partials.cart-widget')
                <button type="button" class="action mobile-search-toggle" aria-label="@lang('ecommerce::ecommerce.search')"
                    aria-controls="store-search" aria-expanded="false" data-mobile-search-toggle>⌕</button>
                <button type="button" class="action mobile-menu-toggle" aria-label="@lang('ecommerce::ecommerce.menu')"
                    aria-controls="store-navigation" aria-expanded="false" data-mobile-menu-toggle>
                    <span></span><span></span><span></span>
                </button>
            </div>
        </div>
    </div>
</header>
