@php
    $isEnglish = str_starts_with(strtolower((string) app()->getLocale()), 'en');
    $catalog = app(\Modules\Store\Application\Storefront\StorefrontCatalogService::class);
@endphp
@if ($cart['items']->isEmpty())
    <div class="z4sf-cart-drawer__empty">
        <strong>{{ $isEnglish ? 'Your cart is empty' : 'سلة المشتريات فارغة' }}</strong>
        <p>{{ $isEnglish ? 'Browse our products and add items to request a quote.' : 'تصفح منتجاتنا وأضف المنتجات لطلب التسعير.' }}</p>
        <a class="z4sf-btn z4sf-btn-outline" href="{{ route('store.index') }}" data-cart-drawer-close>{{ $isEnglish ? 'Continue shopping' : 'متابعة التسوق' }}</a>
    </div>
@else
    <ul class="z4sf-cart-drawer__items">
        @foreach ($cart['items'] as $item)
            @php
                $variantId = (string) $item['variant_public_id'];
                $priceIsQuote = ((int) ($item['price_minor'] ?? 0)) <= 0;
                $imageUrl = $item['image_url'] ? app(\Modules\Store\Application\Media\StoreMediaUrl::class)->normalize($item['image_url']) : null;
                $productUrl = $catalog->productUrlBySlug((string) ($item['product_slug'] ?? ''));
            @endphp
            <li class="z4sf-cart-drawer__item"
                data-cart-drawer-item
                data-variant-id="{{ $variantId }}"
                data-quantity="{{ (int) $item['quantity'] }}"
                data-maximum="{{ (int) ($item['maximum_quantity'] ?? 10000) }}"
                data-add-url="{{ route('store.cart.items.store') }}"
                data-update-url="{{ route('store.cart.items.update', $variantId) }}"
                data-remove-url="{{ route('store.cart.items.destroy', $variantId) }}">
                <a href="{{ $productUrl }}" style="display:block">
                    @if ($imageUrl)
                        <img src="{{ $imageUrl }}" alt="{{ $item['image_alt'] ?: $item['product_name'] }}" loading="lazy">
                    @else
                        <span style="width:64px;height:64px;display:flex;align-items:center;justify-content:center;background:#fff;border:1px solid #f0e8e6;border-radius:8px;font-weight:900;color:#a90000">{{ mb_substr((string) $item['product_name'], 0, 1) }}</span>
                    @endif
                </a>
                <div class="z4sf-cart-drawer__item-info">
                    <a href="{{ $productUrl }}">{{ $item['product_name'] }}</a>
                    <small>{{ $isEnglish ? 'Price on request' : 'السعر عند الطلب' }}@if ($priceIsQuote === false && ! empty($item['price_formatted'])) — {{ $item['price_formatted'] }}@endif</small>
                </div>
                <div class="z4sf-cart-drawer__qty" aria-label="{{ $isEnglish ? 'Quantity' : 'الكمية' }}">
                    <button type="button" data-cart-drawer-minus aria-label="{{ $isEnglish ? 'Decrease quantity' : 'تقليل الكمية' }}">−</button>
                    <input type="number" data-cart-drawer-count min="1" max="{{ max(1, (int) ($item['maximum_quantity'] ?? 10000)) }}" value="{{ (int) $item['quantity'] }}" inputmode="numeric" autocomplete="off" aria-label="{{ $isEnglish ? 'Quantity' : 'الكمية' }}">
                    <button type="button" data-cart-drawer-plus aria-label="{{ $isEnglish ? 'Increase quantity' : 'زيادة الكمية' }}">+</button>
                </div>
            </li>
        @endforeach
    </ul>
    <div class="z4sf-cart-drawer__summary">
        <div class="z4sf-cart-drawer__total">
            <span>{{ $isEnglish ? 'Total' : 'الإجمالي' }}</span>
            <strong>{{ (int) $cart['total_minor'] <= 0 ? ($isEnglish ? 'Price on request' : 'السعر عند الطلب') : $cart['total_formatted'] }}</strong>
        </div>
        <a class="z4sf-btn z4sf-btn-dark" href="{{ route('store.checkout.index') }}" data-cart-drawer-checkout>{{ $isEnglish ? 'Submit Quote Request' : 'إرسال طلب تسعير' }}</a>
    </div>
@endif
