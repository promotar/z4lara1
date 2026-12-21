<x-frontend-layout>
    <div class="library-shell">
        <div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap;">
            <a class="library-button is-ghost" href="{{ route('library.index') }}">{{ __('library::front.back_to_library') }}</a>
            <a class="library-button is-ghost" href="{{ route('library.book', ['book' => $book['slug']]) }}">{{ __('library::front.back_to_book') }}</a>
            <a class="library-button is-ghost" href="{{ route('library.chapter', ['book' => $book['slug'], 'chapter' => $chapter['slug']]) }}">{{ __('library::front.back_to_chapter') }}</a>
        </div>

        <article class="library-reader">
            <header class="library-head">
                <div>
                    <span class="library-eyebrow">{{ $book['title'] }} · {{ $chapter['title'] }}</span>
                    <h1>{{ $lesson['title'] }}</h1>
                    @if ($lesson['summary'] !== '')
                        <p>{{ $lesson['summary'] }}</p>
                    @endif
                    <div class="library-card__meta">
                        <span>{{ __('library::front.page_of', ['current' => $currentPage, 'total' => $pageCount]) }}</span>
                        <span>{{ __('library::front.minutes_read', ['count' => max(1, (int) ceil(($lesson['words'] ?: 0) / 200))]) }}</span>
                        <button type="button" class="library-button is-ghost" data-library-print>{{ __('library::front.print') }}</button>
                    </div>
                </div>
            </header>

            <div class="library-reader__content">{!! $pageContent !!}</div>

            @if ($pageCount > 1)
                <nav class="library-pager" aria-label="{{ __('library::front.pages') }}">
                    <div>
                        @if ($currentPage > 1)
                            <a class="library-button is-ghost" href="{{ request()->fullUrlWithQuery(['page' => $currentPage - 1]) }}">{{ __('library::front.previous') }}</a>
                        @else
                            <span class="library-button is-ghost" aria-disabled="true">{{ __('library::front.previous') }}</span>
                        @endif
                    </div>
                    <div class="library-pager__pages">
                        @php
                            $start = max(1, $currentPage - 2);
                            $end = min($pageCount, $currentPage + 2);
                        @endphp
                        @if ($start > 1)
                            <a href="{{ request()->fullUrlWithQuery(['page' => 1]) }}">1</a>
                            @if ($start > 2)<span aria-hidden="true">&hellip;</span>@endif
                        @endif
                        @for ($page = $start; $page <= $end; $page++)
                            @if ($page === $currentPage)
                                <span class="is-current">{{ $page }}</span>
                            @else
                                <a href="{{ request()->fullUrlWithQuery(['page' => $page]) }}">{{ $page }}</a>
                            @endif
                        @endfor
                        @if ($end < $pageCount)
                            @if ($end < $pageCount - 1)<span aria-hidden="true">&hellip;</span>@endif
                            <a href="{{ request()->fullUrlWithQuery(['page' => $pageCount]) }}">{{ $pageCount }}</a>
                        @endif
                    </div>
                    <div>
                        @if ($currentPage < $pageCount)
                            <a class="library-button is-ghost" href="{{ request()->fullUrlWithQuery(['page' => $currentPage + 1]) }}">{{ __('library::front.next') }}</a>
                        @else
                            <span class="library-button is-ghost" aria-disabled="true">{{ __('library::front.next') }}</span>
                        @endif
                    </div>
                </nav>
            @endif

            <div class="library-pager">
                <div>
                    @if ($previousLesson)
                        <a class="library-button is-ghost" href="{{ route('library.lesson', ['book' => $book['slug'], 'chapter' => $chapter['slug'], 'lesson' => $previousLesson->slug]) }}">{{ __('library::front.previous') }}</a>
                    @endif
                </div>
                <div>
                    @if ($nextLesson)
                        <a class="library-button is-ghost" href="{{ route('library.lesson', ['book' => $book['slug'], 'chapter' => $chapter['slug'], 'lesson' => $nextLesson->slug]) }}">{{ __('library::front.next') }}</a>
                    @endif
                </div>
            </div>
        </article>
    </div>
</x-frontend-layout>
