@php
    $cover = $book['cover_path'] ? \Modules\Library\Services\MediaService::urlForPath($book['cover_path']) : null;
@endphp
<x-frontend-layout>
    <div class="library-shell">
        <div style="margin-bottom:14px;">
            <a class="library-button is-ghost" href="{{ route('library.index') }}">{{ __('library::front.back_to_library') }}</a>
        </div>

        <header class="library-book-head">
            <div class="library-book-head__cover">
                @if ($cover)
                    <img src="{{ $cover }}" alt="{{ $book['cover_alt'] }}">
                @endif
            </div>
            <div class="library-book-head__body">
                <span class="library-eyebrow">{{ __('library::front.book') }}</span>
                <h1>{{ $book['title'] }}</h1>
                @if ($book['summary'] !== '')
                    <p>{{ $book['summary'] }}</p>
                @endif
                <div class="library-card__meta">
                    <span class="library-chip">{{ strtoupper($book['locale']) }}</span>
                    <span>{{ __('library::front.chapters_count', ['count' => count($chapters)]) }}</span>
                </div>
            </div>
        </header>

        <section class="library-section">
            <h2>{{ __('library::front.table_of_contents') }}</h2>
            @if ($chapters === [])
                <div class="library-empty">{{ __('library::front.no_chapters') }}</div>
            @else
                <ul class="library-list">
                    @foreach ($chapters as $chapter)
                        <li>
                            <div>
                                <a href="{{ route('library.chapter', ['book' => $book['slug'], 'chapter' => $chapter['slug']]) }}">{{ $chapter['title'] }}</a>
                                @if ($chapter['summary'] !== '')
                                    <div><small>{{ $chapter['summary'] }}</small></div>
                                @endif
                            </div>
                            <span class="library-chip">{{ __('library::front.lessons_count', ['count' => $chapter['lessons']]) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-frontend-layout>
