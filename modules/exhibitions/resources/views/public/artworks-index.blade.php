<x-frontend-layout>
<link rel="stylesheet" href="{{ route('exhibitions.assets.stylesheet') }}?v={{ config('exhibitions.version') }}-public-catalog-1" data-exhibitions-stylesheet>

<main class="z4-public-artworks-index" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">
    <section class="z4-artworks-index-hero">
        <div>
            <span class="z4-artworks-index-eyebrow">{{ __('exhibitions::ui.digital-gallery') }}</span>
            <h1>{{ __('exhibitions::ui.artworks-index-title') }}</h1>
            <p>{{ __('exhibitions::ui.artworks-index-description') }}</p>
        </div>
    </section>

    <div class="z4-artworks-index-shell">
        <form class="z4-artworks-index-filters" method="get" action="{{ route('exhibitions.artworks.index') }}" aria-label="{{ __('exhibitions::ui.artworks-index-filter-aria') }}">
            <label>
                <span>{{ __('exhibitions::ui.search') }}</span>
                <input type="search" name="search" value="{{ $search }}" placeholder="{{ __('exhibitions::ui.artworks-index-search-placeholder') }}">
            </label>
            <label>
                <span>{{ __('exhibitions::ui.category') }}</span>
                <select name="category">
                    <option value="">{{ __('exhibitions::ui.all-categories') }}</option>
                    @foreach($categories as $categoryOption)
                        <option value="{{ $categoryOption }}" @selected($category === $categoryOption)>{{ $categoryOption }}</option>
                    @endforeach
                </select>
            </label>
            <div class="z4-artworks-index-filter-actions">
                <button type="submit">{{ __('exhibitions::ui.apply') }}</button>
                @if($search !== '' || $category !== '')
                    <a href="{{ route('exhibitions.artworks.index') }}">{{ __('exhibitions::ui.clear-filters') }}</a>
                @endif
            </div>
        </form>

        @if($artworks->isEmpty())
            <section class="z4-artworks-index-empty">
                <strong>{{ __('exhibitions::ui.artworks-empty-title') }}</strong>
                <p>{{ __('exhibitions::ui.artworks-empty-hint') }}</p>
                <a href="{{ route('exhibitions.artworks.index') }}">{{ __('exhibitions::ui.view-all-artworks-plain') }}</a>
            </section>
        @else
            <section class="z4-artworks-index-grid" aria-label="{{ __('exhibitions::ui.artworks-results-aria') }}">
                @foreach($artworks as $artwork)
                    @php
                        $artistName = $artwork->artistic_name ?: $artwork->legal_name ?: __('exhibitions::ui.artist-fallback');
                        $permalink = $artwork->slug ?: (\Illuminate\Support\Str::slug($artwork->title) ?: $artwork->public_id);
                        $price = rtrim(rtrim(number_format((float) $artwork->approved_amount_snapshot, 3, '.', ''), '0'), '.');
                    @endphp
                    <article class="z4-artworks-index-card" data-artwork-id="{{ $artwork->public_id }}" data-artwork-state="{{ $artwork->is_sold ? 'sold' : 'available' }}">
                        <a class="z4-artworks-index-image" href="{{ route('exhibitions.artworks.show', $permalink) }}" aria-label="{{ __('exhibitions::ui.view') }} {{ $artwork->title }}">
                            @if($artwork->primary_media)
                                <img src="{{ route('exhibitions.artworks.media', [$permalink, $artwork->primary_media->public_id]) }}" alt="{{ $artwork->title }}" loading="lazy">
                            @else
                                <span aria-hidden="true">{{ __('exhibitions::ui.art') }}</span>
                            @endif
                            @if($artwork->is_sold)
                                <em class="is-sold">{{ __('exhibitions::ui.sold-label') }}</em>
                            @else
                                <em class="is-available">{{ __('exhibitions::ui.available-for-purchase') }}</em>
                            @endif
                        </a>
                        <div class="z4-artworks-index-card-body">
                            <div class="z4-artworks-index-meta">
                                <span>{{ $artwork->category ?: __('exhibitions::ui.artwork-fallback') }}</span>
                                @if($artwork->completion_year)<span>{{ $artwork->completion_year }}</span>@endif
                            </div>
                            <h2><a href="{{ route('exhibitions.artworks.show', $permalink) }}">{{ $artwork->title }}</a></h2>
                            <p>{{ __('exhibitions::ui.by') }} {{ $artistName }}</p>
                            @if($artwork->short_description)<p class="z4-artworks-index-description">{{ $artwork->short_description }}</p>@endif
                            <footer>
                                <strong>{{ $price }} {{ $artwork->currency }}</strong>
                                <a href="{{ route('exhibitions.artworks.show', $permalink) }}">{{ __('exhibitions::ui.view-artwork') }} <span aria-hidden="true">←</span></a>
                            </footer>
                        </div>
                    </article>
                @endforeach
            </section>

            @if($artworks->hasPages())
                <x-platform-pagination :paginator="$artworks" />
            @endif
        @endif
    </div>
</main>
</x-frontend-layout>
