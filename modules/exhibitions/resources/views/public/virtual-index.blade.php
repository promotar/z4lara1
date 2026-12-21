<x-frontend-layout>
<link rel="stylesheet" href="{{ route('exhibitions.assets.stylesheet') }}?v={{ config('exhibitions.version') }}-virtual-index-1" data-exhibitions-stylesheet>

<main class="z4-public-virtual-index" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">
    <section class="z4-virtual-index-hero">
        <div>
            <span>{{ __('exhibitions::ui.virtual-experience') }}</span>
            <h1>{{ __('exhibitions::ui.virtual-hero-title') }}</h1>
            <p>{{ __('exhibitions::ui.virtual-hero-description') }}</p>
        </div>
        <div class="z4-virtual-index-count" aria-label="{{ __('exhibitions::ui.virtual-rooms-count-aria') }}">
            <strong>{{ $rooms->count() }}</strong>
            <span>{{ $rooms->count() === 1 ? __('exhibitions::ui.room-available') : __('exhibitions::ui.halls-available') }}</span>
        </div>
    </section>

    <section class="z4-virtual-index-shell" aria-labelledby="virtual-rooms-heading">
        <header class="z4-virtual-index-heading">
            <div>
                <span>{{ __('exhibitions::ui.virtual-available-halls') }}</span>
                <h2 id="virtual-rooms-heading">{{ __('exhibitions::ui.virtual-choose-hall') }}</h2>
            </div>
            <a href="{{ route('exhibitions.artworks.index') }}">{{ __('exhibitions::ui.browse-all-artworks') }}</a>
        </header>

        @if($rooms->isEmpty())
            <div class="z4-virtual-index-empty">
                <strong>{{ __('exhibitions::ui.virtual-empty-title') }}</strong>
                <p>{{ __('exhibitions::ui.virtual-empty-hint') }}</p>
            </div>
        @else
            <div class="z4-virtual-index-grid">
                @foreach($rooms as $room)
                    <article class="z4-virtual-index-card">
                        <div class="z4-virtual-index-card-visual" aria-hidden="true">
                            <span>{{ __('exhibitions::ui.3d') }}</span>
                            <b>{{ __('exhibitions::ui.virtual-free-tour') }}</b>
                        </div>
                        <div class="z4-virtual-index-card-body">
                            <span>{{ __('exhibitions::ui.virtual-exhibition') }}</span>
                            <h3>{{ $room->title }}</h3>
                            <p>{{ $room->short_description ?: __('exhibitions::ui.virtual-room-fallback') }}</p>
                            <dl>
                                <div><dt>{{ __('exhibitions::ui.virtual-artworks-count') }}</dt><dd>{{ (int) $room->artworks_count }}</dd></div>
                                <div><dt>{{ __('exhibitions::ui.virtual-displays-count') }}</dt><dd>{{ (int) $room->displays_count }}</dd></div>
                            </dl>
                            <a href="{{ route('exhibitions.virtual.show', $room->slug) }}">{{ __('exhibitions::ui.enter-exhibition') }}</a>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</main>
</x-frontend-layout>
