<x-frontend-layout>
    <div class="library-shell">
        <header class="library-head">
            <div>
                <span class="library-eyebrow">{{ __('library::front.title') }}</span>
                <h1>{{ __('library::front.title') }}</h1>
                <p>{{ __('library::front.subtitle') }}</p>
            </div>
        </header>

        <form method="GET" action="{{ route('library.search') }}" class="library-search">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('library::front.search_placeholder') }}">
            <button type="submit" class="library-button">{{ __('library::front.search') }}</button>
        </form>

        @if ($books->isEmpty())
            <div class="library-empty">{{ __('library::front.no_books') }}</div>
        @else
            <div class="library-grid">
                @foreach ($books as $book)
                    @php
                        $cover = $book['cover_path'] ? \Modules\Library\Services\MediaService::urlForPath($book['cover_path']) : null;
                    @endphp
                    <article class="library-card">
                        <a class="library-card__cover" href="{{ route('library.book', ['book' => $book['slug']]) }}">
                            @if ($cover)
                                <img src="{{ $cover }}" alt="{{ $book['cover_alt'] }}" loading="lazy">
                            @endif
                        </a>
                        <div class="library-card__body">
                            <h2 class="library-card__title"><a href="{{ route('library.book', ['book' => $book['slug']]) }}">{{ $book['title'] }}</a></h2>
                            @if ($showSummaries && $book['summary'] !== '')
                                <p class="library-card__summary">{{ $book['summary'] }}</p>
                            @endif
                            <div class="library-card__meta">
                                <span>{{ strtoupper($book['locale']) }}</span>
                                <a class="library-button is-ghost" href="{{ route('library.book', ['book' => $book['slug']]) }}">{{ __('library::front.read') }}</a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            <div style="margin-top:24px;"><x-platform-pagination :paginator="$books" /></div>
        @endif
    </div>
</x-frontend-layout>
