@if ($showStoreHeader ?? true)
<div class="z4sf-nav-wrap">
    <div class="z4sf-container z4sf-nav">
        <a class="z4sf-brand" href="{{ route('store.index') }}" aria-label="{{ __('store::ui.store_auto_fdb0c388de') }}">
            <strong>{{ __('store::ui.store_auto_fdb0c388de') }}</strong>
        </a>

        <form class="z4sf-search" action="{{ route('store.search') }}" method="get" role="search">
            <label class="z4sf-visually-hidden" for="z4-store-search">{{ __('store::ui.store_auto_437ac95a91') }}</label>
            <input id="z4-store-search" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('store::ui.store_auto_9335132bda') }}">
            <button type="submit">{{ __('store::ui.store_auto_13348442cc') }}</button>
        </form>

        <nav class="z4sf-nav-links" aria-label="{{ __('store::ui.store_auto_a956035448') }}">
            <a href="{{ route('store.index') }}" @class(['is-active' => request()->routeIs('store.index')])>{{ str_starts_with(strtolower(app()->getLocale()), 'en') ? 'Decor Materials' : 'مواد الديكور' }}</a>
            <a href="{{ url('/brands/') }}" @class(['is-active' => request()->routeIs('client.brands', 'store.brands.index', 'client.brand', 'store.brands.show')])>{{ str_starts_with(strtolower(app()->getLocale()), 'en') ? 'Brands' : 'البراندات' }}</a>
            @if (\Illuminate\Support\Facades\Route::has('exhibitions.artworks.index'))
                <a href="{{ route('exhibitions.artworks.index') }}" @class(['is-active' => request()->routeIs('exhibitions.artworks.*')])>{{ __('store::ui.store_auto_44eac6ddda') }}</a>
            @endif
            @auth
                <a href="{{ route('store.account.orders.index') }}" @class(['is-active' => request()->routeIs('store.account.*')])>{{ __('store::ui.store_auto_2cb9de35d6') }}</a>
            @endauth
            <a class="z4sf-cart-link" href="{{ route('store.checkout.index') }}" data-cart-drawer-open>
                {{ __('store::ui.store_auto_a85eba4c6c') }}
                <span data-store-cart-count aria-label="{{ __('store::ui.store_auto_58ba302397', ['count' => $cartCount]) }}">{{ $cartCount }}</span>
            </a>
        </nav>
    </div>
</div>
@endif

@if (session('store_success') || $errors->any())
    <div class="z4sf-container z4sf-alerts" aria-live="polite">
        @if (session('store_success'))
            <div class="z4sf-alert is-success">{{ session('store_success') }}</div>
        @endif
        @if ($errors->any())
            <div class="z4sf-alert is-error">
                <strong>{{ __('store::ui.store_auto_f817eca49d') }}</strong>
                <ul>
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif
    </div>
@endif

@php($isStoreEn = str_starts_with(strtolower((string) app()->getLocale()), 'en'))
<style>
body.z4sf-drawer-open{overflow:hidden}
.z4sf-cart-drawer[hidden]{display:none!important}
.z4sf-cart-drawer{position:fixed;inset:0;z-index:10020;display:flex;justify-content:flex-end}
[dir="rtl"] .z4sf-cart-drawer{justify-content:flex-start}
.z4sf-cart-drawer__backdrop{position:absolute;inset:0;background:rgba(18,10,12,.55);backdrop-filter:blur(2px)}
.z4sf-cart-drawer__panel{position:relative;z-index:1;width:min(430px,100vw);height:100%;background:#fff;color:#171112;display:flex;flex-direction:column;box-shadow:0 20px 60px rgba(0,0,0,.28);transform:translateX(100%);transition:transform .25s ease}
[dir="rtl"] .z4sf-cart-drawer__panel{transform:translateX(-100%)}
.z4sf-cart-drawer.is-open .z4sf-cart-drawer__panel{transform:translateX(0)}
.z4sf-cart-drawer__head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 18px;border-bottom:1px solid #eee5e3;background:#fff}
.z4sf-cart-drawer__head h2{margin:0;font-size:18px;line-height:1.3;font-weight:900}
.z4sf-cart-drawer__close{border:1px solid #e7dddd;background:#fff;border-radius:50%;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;font-size:22px;line-height:1;cursor:pointer;color:#171112}
.z4sf-cart-drawer__body{flex:1;overflow-y:auto;padding:14px 16px;overscroll-behavior:contain}
.z4sf-cart-drawer__loading,.z4sf-cart-drawer__empty{padding:28px 10px;text-align:center;color:#6d6464;font-size:14px}
.z4sf-cart-drawer__empty strong{display:block;color:#171112;margin-bottom:8px}
.z4sf-cart-drawer__items{list-style:none;margin:0;padding:0;display:grid;gap:12px}
.z4sf-cart-drawer__item{display:grid;grid-template-columns:64px minmax(0,1fr) auto;gap:10px;align-items:center;padding:10px;border:1px solid #eee5e3;border-radius:12px;background:#fcfafa}
.z4sf-cart-drawer__item img{width:64px;height:64px;object-fit:contain;border-radius:8px;background:#fff;border:1px solid #f0e8e6}
.z4sf-cart-drawer__item-info{min-width:0;display:grid;gap:4px}
.z4sf-cart-drawer__item-info a{color:#171112;text-decoration:none;font-size:13px;font-weight:800;line-height:1.45;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.z4sf-cart-drawer__item-info small{color:#7b7272;font-size:11px;font-weight:700}
.z4sf-cart-drawer__qty{display:inline-flex;align-items:center;border:1px solid #e3d6d4;border-radius:9px;overflow:hidden;background:#fff;min-height:34px}
.z4sf-cart-drawer__qty button{width:30px;height:34px;border:0;background:transparent;color:#a90000;font-size:18px;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;justify-content:center}
.z4sf-cart-drawer__qty button:disabled{opacity:.35;cursor:not-allowed}
.z4sf-cart-drawer__qty input{width:40px;min-width:32px;height:34px;border:0;background:transparent;text-align:center;font-size:13px;font-weight:900;color:#171112;padding:0;appearance:textfield;-moz-appearance:textfield}
.z4sf-cart-drawer__qty input::-webkit-inner-spin-button,.z4sf-cart-drawer__qty input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}
.z4sf-card-stepper input[data-store-cart-quantity]{width:100%;min-width:0;height:100%;border:0;background:transparent;text-align:center;font-size:13px;font-weight:900;color:var(--z4sf-ink);padding:0;appearance:textfield;-moz-appearance:textfield}
.z4sf-card-stepper input[data-store-cart-quantity]::-webkit-inner-spin-button,.z4sf-card-stepper input[data-store-cart-quantity]::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}
.z4sf-cart-drawer__summary{padding:14px 16px 18px;border-top:1px solid #eee5e3;display:grid;gap:10px;background:#fff}
.z4sf-cart-drawer__total{display:flex;justify-content:space-between;align-items:center;font-size:13px;font-weight:800}
.z4sf-cart-drawer__summary .z4sf-btn{width:100%;justify-content:center;text-decoration:none;display:flex}
.z4sf-pdp-cart-control .z4sf-card-cart{margin-top:16px}
.z4sf-pdp-cart-control .z4sf-card-add{min-height:48px;font-size:14px}
.z4sf-pdp-cart-control .z4sf-card-stepper{min-height:48px;grid-template-columns:46px 1fr 46px}
@media (max-width:640px){.z4sf-cart-drawer__panel{width:min(100vw,400px)}.z4sf-cart-drawer__item{grid-template-columns:56px minmax(0,1fr) auto;gap:8px;padding:8px}.z4sf-cart-drawer__item img{width:56px;height:56px}}
</style>
<div class="z4sf-cart-drawer" data-store-cart-drawer data-cart-drawer-url="{{ route('store.cart.drawer') }}" hidden>
    <div class="z4sf-cart-drawer__backdrop" data-cart-drawer-close></div>
    <aside class="z4sf-cart-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="store-cart-drawer-title">
        <header class="z4sf-cart-drawer__head">
            <h2 id="store-cart-drawer-title">{{ $isStoreEn ? 'Your Cart' : 'سلة المشتريات' }}</h2>
            <button type="button" class="z4sf-cart-drawer__close" data-cart-drawer-close aria-label="{{ $isStoreEn ? 'Close' : 'إغلاق' }}">×</button>
        </header>
        <div class="z4sf-cart-drawer__body" data-store-cart-drawer-content>
            <div class="z4sf-cart-drawer__loading">{{ $isStoreEn ? 'Loading cart…' : 'جاري تحميل السلة…' }}</div>
        </div>
    </aside>
</div>
