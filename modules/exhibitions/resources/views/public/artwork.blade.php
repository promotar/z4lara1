@php
    $primary = $media->first();
    $artistName = $artist->artistic_name ?: $artist->legal_name;
    $price = $commerce->priceMinor === null ? null : $commerce->priceMinor / 1000;
    $priceLabel = $price === null
        ? __('exhibitions::ui.price-unavailable')
        : rtrim(rtrim(number_format($price, 3, '.', ''), '0'), '.').' '.$commerce->currency;
    $colors = is_string($artwork->primary_colors) ? json_decode($artwork->primary_colors, true) : $artwork->primary_colors;
    $colorsLabel = is_array($colors) ? implode('، ', array_filter(array_map('trim', array_map('strval', $colors)))) : (string) $colors;
    $dimensionParts = collect([$artwork->width, $artwork->height, $artwork->depth])
        ->filter(fn ($value) => $value !== null && $value !== '')
        ->map(fn ($value) => rtrim(rtrim((string) $value, '0'), '.'))
        ->values();
    $dimensions = $dimensionParts->isEmpty() ? null : $dimensionParts->implode(' × ').' '.($artwork->dimension_unit ?: 'cm');
    $materialTechnique = collect([$artwork->material, $artwork->technique])
        ->map(fn ($value) => trim((string) $value))
        ->reject(fn (string $value) => $value === '' || in_array($value, ['Not specified', '-'], true))
        ->unique()
        ->implode(' / ');
    $keywords = is_string($artwork->keywords) ? json_decode($artwork->keywords, true) : $artwork->keywords;
    $keywordsLabel = is_array($keywords) ? implode('، ', array_filter(array_map('trim', array_map('strval', $keywords)))) : trim((string) $keywords);
    $weightLabel = $artwork->weight === null
        ? null
        : rtrim(rtrim((string) $artwork->weight, '0'), '.').' '.($artwork->weight_unit ?: 'kg');
    $authAccepted = $authenticity && in_array($authenticity->state, ['approved', 'documentation_accepted'], true);
    $hasSummary = filled($artwork->short_description) || filled($artwork->detailed_description);
    $present = fn ($value) => (is_string($value) && in_array(trim($value), ['', 'Not specified'], true)) ? null : $value;
    $enum = function ($value, string $group) {
        if (! filled($value)) { return __('exhibitions::ui.not-specified'); }
        $key = 'exhibitions::ui.'.$group.'-'.$value;
        return trans()->has($key) ? __($key) : ucwords(str_replace('_', ' ', (string) $value));
    };
    $availabilityLabel = match ($availability ?? null) {
        'Sold' => __('exhibitions::ui.sold'),
        'Available' => __('exhibitions::ui.available'),
        default => __('exhibitions::ui.currently-unavailable'),
    };
    $tabs = ['overview' => __('exhibitions::ui.tab-overview')];
    if (filled($artwork->artwork_story)) { $tabs['story'] = __('exhibitions::ui.tab-artwork-story'); }
    if (filled($artwork->inspiration_source)) { $tabs['inspiration'] = __('exhibitions::ui.tab-inspiration'); }
    if (filled($artwork->care_instructions)) { $tabs['care'] = __('exhibitions::ui.tab-care-instructions'); }
    if (filled($artwork->shipping_notes)) { $tabs['shipping'] = __('exhibitions::ui.tab-shipping-delivery'); }

@endphp

<x-frontend-layout>
<link rel="stylesheet" href="{{ route('exhibitions.assets.stylesheet') }}?v={{ config('exhibitions.version') }}-public-artwork-5" data-exhibitions-stylesheet>
<main class="z4-public-artwork-detail" data-public-artwork="{{ $artwork->public_id }}">
<div class="z4-public-artwork-container">
    @if(session('status'))<div class="z4-exhibitions-alert is-success">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="z4-exhibitions-alert is-error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <nav class="z4-public-breadcrumb" aria-label="{{ __('exhibitions::ui.breadcrumb') }}"><a href="{{ url('/') }}">{{ __('exhibitions::ui.home') }}</a><span>›</span><a href="{{ route('exhibitions.artworks.index') }}">{{ __('exhibitions::ui.artworks') }}</a><span>›</span><strong>{{ $artwork->title }}</strong></nav>

    <section class="z4-public-artwork-hero">
        <div class="z4-public-gallery" data-artwork-gallery>
            <div class="z4-public-gallery-main">
                @if($primary)
                    <img src="{{ route('exhibitions.artworks.media', [$artwork->public_id, $primary->public_id]) }}" alt="{{ $artwork->image_alt_text ?: $artwork->title }}" @if($primary->width) width="{{ $primary->width }}" @endif @if($primary->height) height="{{ $primary->height }}" @endif fetchpriority="high" decoding="async" data-gallery-main>
                    <a href="{{ route('exhibitions.artworks.media', [$artwork->public_id, $primary->public_id]) }}" target="_blank" rel="noopener" aria-label="{{ __('exhibitions::ui.open-full-image') }}" data-gallery-full>↗</a>
                @else
                    <div class="z4-public-gallery-empty">{{ __('exhibitions::ui.image-is-being-prepared-for-public-display') }}</div>
                @endif
            </div>
            @if($media->count() > 1)
                <div class="z4-public-thumbnails" role="list" aria-label="{{ __('exhibitions::ui.artwork-images') }}">
                    @foreach($media as $image)
                        <button type="button" class="{{ $loop->first ? 'is-active' : '' }}" data-gallery-thumbnail data-src="{{ route('exhibitions.artworks.media', [$artwork->public_id, $image->public_id]) }}" data-alt="{{ $enum($image->role, 'role') }} — {{ $artwork->title }}" aria-label="{{ __('exhibitions::ui.show-image', ['role' => $enum($image->role, 'role')]) }}"><img src="{{ route('exhibitions.artworks.media', [$artwork->public_id, $image->public_id]) }}" alt="" @if($image->width) width="{{ $image->width }}" @endif @if($image->height) height="{{ $image->height }}" @endif loading="lazy" decoding="async"></button>
                    @endforeach
                </div>
            @endif
        </div>

        <article class="z4-public-purchase-card">
            <div class="z4-public-title-actions">
                <div class="z4-public-badges"><span class="is-availability">{{ $availabilityLabel }}</span><span>{{ $artwork->edition_type === 'limited' ? __('exhibitions::ui.limited-edition') : __('exhibitions::ui.original-artwork') }}</span></div>
                <div><button type="button" data-artwork-share aria-label="{{ __('exhibitions::ui.share-artwork') }}">{{ __('exhibitions::ui.share') }}</button><button type="button" data-artwork-favorite aria-pressed="false" aria-label="{{ __('exhibitions::ui.save-artwork-to-favorites') }}">♡</button></div>
            </div>
            <h1>{{ $artwork->title }}</h1>
            <p class="z4-public-byline">{{ __('exhibitions::ui.by') }} <strong>{{ $artistName }}</strong></p>
            <p class="z4-public-price">{{ $priceLabel }}</p>
            <p class="z4-public-price-policy"><strong>{{ __('exhibitions::ui.frame-and-packaging-are-included-in-the-approved-sale-price') }}</strong> {{ __('exhibitions::ui.shipping-and-tax-are-calculated-by-store-at-checkout') }}</p>
            @if($commerce->maximumQuantity > 0)<p><strong>{{ __('exhibitions::ui.maximum-quantity') }}</strong> {{ $commerce->maximumQuantity }}</p>@endif
            @if($hasSummary)<p class="z4-public-summary">{{ $artwork->short_description ?: $artwork->detailed_description }}</p>@endif
            <dl class="z4-public-key-facts">
                <div><dt>{{ __('exhibitions::ui.year') }}</dt><dd>{{ $artwork->completion_year ?: __('exhibitions::ui.not-specified') }}</dd></div>
                <div><dt>{{ __('exhibitions::ui.edition') }}</dt><dd>{{ $enum($artwork->edition_type, 'edition') }}@if($artwork->edition_total) · {{ $artwork->edition_number ?: 1 }} {{ __('exhibitions::ui.edition-of') }} {{ $artwork->edition_total }}@endif</dd></div>
                <div><dt>{{ __('exhibitions::ui.condition') }}</dt><dd>{{ $enum($artwork->condition, 'condition') }}</dd></div>
                <div><dt>{{ __('exhibitions::ui.orientation') }}</dt><dd>{{ $enum($artwork->orientation, 'orientation') }}</dd></div>
            </dl>
            <div class="z4-public-purchase-actions">
                @if($canAddToCart)
                    <form method="post" action="{{ route('store.cart.items.store') }}">@csrf<input type="hidden" name="variant_public_id" value="{{ $publication->store_variant_public_id }}"><input type="hidden" name="quantity" value="1"><button type="submit" class="is-primary">{{ __('exhibitions::ui.add-to-cart-2') }}</button></form>
                @elseif($availability === 'Sold')
                    <button type="button" disabled>{{ __('exhibitions::ui.sold') }}</button>
                @else
                    <button type="button" disabled>{{ __('exhibitions::ui.currently-unavailable') }}</button>
                @endif
                <a href="#artwork-inquiry">{{ __('exhibitions::ui.ask-about-this-artwork') }}</a>
            </div>
            @if(!$canAddToCart && $availability !== 'Sold')<div class="z4-exhibitions-alert">{{ __('exhibitions::ui.store-purchase-is-temporarily-unavailable') }}</div>@endif
            <div class="z4-public-trust-row"><span>{{ __('exhibitions::ui.secure-checkout') }}</span>@if($authAccepted)<span>{{ __('exhibitions::ui.authenticity-reviewed') }}</span>@endif<span>{{ __('exhibitions::ui.platform-managed-shipping') }}</span></div>
            <p class="z4-public-share-status" data-share-status aria-live="polite"></p>
        </article>
    </section>

    <section class="z4-public-artwork-body">
        <aside class="z4-public-specifications">
            <h2>{{ __('exhibitions::ui.specifications') }}</h2>
            <table class="z4-public-specs-table">
                <tbody>
                @foreach([
                    __('exhibitions::ui.category') => $present($artwork->category),
                    __('exhibitions::ui.work-type') => $present($artwork->work_type) ? $enum($artwork->work_type, 'work-type') : null,
                    __('exhibitions::ui.style') => $present($artwork->artistic_style),
                    __('exhibitions::ui.subject') => $present($artwork->subject),
                    __('exhibitions::ui.collection') => $present($artwork->collection_name),
                    __('exhibitions::ui.material-technique') => $present($materialTechnique ?: null),
                    __('exhibitions::ui.surface') => $present($artwork->surface),
                    __('exhibitions::ui.dimensions') => $dimensions,
                    __('exhibitions::ui.weight') => $present($weightLabel),
                    __('exhibitions::ui.is-framed') => $artwork->is_framed ? __('exhibitions::ui.yes') : __('exhibitions::ui.no'),
                    __('exhibitions::ui.frame-material') => $present($artwork->frame_material),
                    __('exhibitions::ui.ready-to-hang') => $artwork->ready_to_hang ? __('exhibitions::ui.yes') : __('exhibitions::ui.no'),
                    __('exhibitions::ui.primary-colors') => $present($colorsLabel),
                    __('exhibitions::ui.keywords') => $present($keywordsLabel),
                ] as $label => $value)
                    @if(filled($value))
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            <td>{{ $value }}</td>
                        </tr>
                    @endif
                @endforeach
                </tbody>
            </table>
        </aside>

        <div class="z4-public-detail-accordion" data-artwork-info>
            @foreach($tabs as $key => $label)
                <details class="z4-public-accordion__item" @if($loop->first) open @endif>
                    <summary>{{ $label }}</summary>
                    <div class="z4-public-accordion__body">
                        @switch($key)
                            @case('overview')
                                <p dir="auto">{{ $artwork->detailed_description ?: $artwork->short_description }}</p>
                                @break
                            @case('story')
                                <p dir="auto">{{ $artwork->artwork_story }}</p>
                                @break
                            @case('inspiration')
                                <p dir="auto">{{ $artwork->inspiration_source }}</p>
                                @break
                            @case('care')
                                <p dir="auto">{{ $artwork->care_instructions }}</p>
                                @break
                            @case('shipping')
                                <p dir="auto">{{ $artwork->shipping_notes ?: __('exhibitions::ui.shipping-notes-fallback') }}</p>
                                <p><strong>{{ __('exhibitions::ui.preparation') }}</strong> {{ ($artwork->preparation_days ?? 0) > 0 ? __('exhibitions::ui.days-count', ['count' => $artwork->preparation_days]) : __('exhibitions::ui.confirmed-after-purchase') }}</p>
                                @break
                        @endswitch
                    </div>
                </details>
            @endforeach
        </div>
    </section>

    <section class="z4-public-inquiry" id="artwork-inquiry">
        <div><h2>{{ __('exhibitions::ui.ask-about-this-artwork') }}</h2><p>{{ __('exhibitions::ui.your-question-goes-to-the-platform-team-the-artist-never-rec') }}</p></div>
        @auth<form method="post" action="{{ route('exhibitions.artworks.inquire', $artwork->public_id) }}">@csrf<label for="artwork-question">{{ __('exhibitions::ui.your-question') }}</label><textarea id="artwork-question" name="message" minlength="10" maxlength="4000" required placeholder="{{ __('exhibitions::ui.ask-about-delivery-display-condition-or-any-artwork-detail') }}">{{ old('message') }}</textarea><button type="submit">{{ __('exhibitions::ui.send-inquiry') }}</button></form>@else<a class="z4-public-outline-button" href="{{ route('login') }}">{{ __('exhibitions::ui.sign-in-to-ask-a-question') }}</a>@endauth
    </section>

    <section class="z4-public-related">
        <div class="z4-public-section-heading"><h2>{{ __('exhibitions::ui.you-may-also-like') }}</h2><a href="{{ route('exhibitions.artworks.index') }}">{{ __('exhibitions::ui.view-all-artworks') }}</a></div>
        @if($related->isEmpty())<div class="z4-public-empty-state">{{ __('exhibitions::ui.no-other-available-artworks-match-this-selection-yet') }}</div>@else<div class="z4-public-related-grid">@foreach($related as $item)@php($relatedPermalink = filled($item->slug ?? null) ? $item->slug : (\Illuminate\Support\Str::slug($item->title) ?: $item->public_id))<article>@if($item->primary_media)<a href="{{ route('exhibitions.artworks.show', $relatedPermalink) }}"><img src="{{ route('exhibitions.artworks.media', [$item->public_id, $item->primary_media->public_id]) }}" alt="{{ $item->title }}" @if($item->primary_media->width ?? null) width="{{ $item->primary_media->width }}" @endif @if($item->primary_media->height ?? null) height="{{ $item->primary_media->height }}" @endif loading="lazy" decoding="async"></a>@endif<div><h3><a href="{{ route('exhibitions.artworks.show', $relatedPermalink) }}">{{ $item->title }}</a></h3><p>{{ __('exhibitions::ui.by') }} {{ $item->artistic_name ?: $item->legal_name }}</p><strong>{{ number_format((float) $item->approved_amount_snapshot, 2) }} {{ $item->currency }}</strong><a class="z4-public-outline-button" href="{{ route('exhibitions.artworks.show', $relatedPermalink) }}">{{ __('exhibitions::ui.view-artwork') }}</a></div></article>@endforeach</div>@endif
    </section>
</div>
</main>

<script>
document.addEventListener('DOMContentLoaded',()=>{
    const root=document.querySelector('[data-public-artwork]');if(!root)return;
    const main=root.querySelector('[data-gallery-main]'),full=root.querySelector('[data-gallery-full]');
    root.querySelectorAll('[data-gallery-thumbnail]').forEach(button=>button.addEventListener('click',()=>{if(main){main.src=button.dataset.src;main.alt=button.dataset.alt||''}if(full)full.href=button.dataset.src;root.querySelectorAll('[data-gallery-thumbnail]').forEach(item=>item.classList.toggle('is-active',item===button))}));
    root.querySelectorAll('[data-tab-target]').forEach(tab=>tab.addEventListener('click',()=>{const key=tab.dataset.tabTarget;root.querySelectorAll('[data-tab-target]').forEach(item=>item.setAttribute('aria-selected',item===tab?'true':'false'));root.querySelectorAll('[data-tab-panel]').forEach(panel=>panel.hidden=panel.dataset.tabPanel!==key)}));
    const favorite=root.querySelector('[data-artwork-favorite]'),favoriteKey='z4.favorite.artwork.'+root.dataset.publicArtwork;if(favorite){const paint=()=>{const saved=localStorage.getItem(favoriteKey)==='1';favorite.setAttribute('aria-pressed',saved?'true':'false');favorite.textContent=saved?'♥':'♡'};paint();favorite.addEventListener('click',()=>{localStorage.setItem(favoriteKey,localStorage.getItem(favoriteKey)==='1'?'0':'1');paint()})}
    const share=root.querySelector('[data-artwork-share]'),status=root.querySelector('[data-share-status]');share?.addEventListener('click',async()=>{try{if(navigator.share)await navigator.share({title:document.title,url:location.href});else{await navigator.clipboard.writeText(location.href);if(status)status.textContent=@js(__('exhibitions::ui.artwork-link-copied'))}}catch(error){if(error?.name!=='AbortError'&&status)status.textContent=@js(__('exhibitions::ui.share-link-failed'))}});
});
</script>
</x-frontend-layout>
