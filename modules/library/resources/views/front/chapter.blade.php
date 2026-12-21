<x-frontend-layout>
    <div class="library-shell">
        <div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap;">
            <a class="library-button is-ghost" href="{{ route('library.index') }}">{{ __('library::front.back_to_library') }}</a>
            <a class="library-button is-ghost" href="{{ route('library.book', ['book' => $book['slug']]) }}">{{ __('library::front.back_to_book') }}</a>
        </div>

        <header class="library-head">
            <div>
                <span class="library-eyebrow">{{ $book['title'] }}</span>
                <h1>{{ $chapter['title'] }}</h1>
                @if ($chapter['summary'] !== '')
                    <p>{{ $chapter['summary'] }}</p>
                @endif
            </div>
        </header>

        <section class="library-section">
            <h2>{{ __('library::front.lessons') }}</h2>
            @if ($lessons === [])
                <div class="library-empty">{{ __('library::front.no_lessons') }}</div>
            @else
                <ul class="library-list">
                    @foreach ($lessons as $lesson)
                        <li>
                            <div>
                                <a href="{{ route('library.lesson', ['book' => $book['slug'], 'chapter' => $chapter['slug'], 'lesson' => $lesson['slug']]) }}">{{ $lesson['title'] }}</a>
                                @if ($lesson['summary'] !== '')
                                    <div><small>{{ $lesson['summary'] }}</small></div>
                                @endif
                            </div>
                            <span class="library-chip">{{ __('library::front.minutes_read', ['count' => max(1, (int) ceil(($lesson['words'] ?: 0) / 200))]) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-frontend-layout>
