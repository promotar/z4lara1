<x-frontend-layout>
    <div class="library-shell">
        <header class="library-head">
            <div>
                <span class="library-eyebrow">{{ __('library::front.title') }}</span>
                <h1>{{ __('library::front.search') }}</h1>
                @if ($query !== '')
                    <p>{{ __('library::front.results_for', ['query' => $query]) }}</p>
                @endif
            </div>
            <a class="library-button is-ghost" href="{{ route('library.index') }}">{{ __('library::front.back_to_library') }}</a>
        </header>

        <form method="GET" action="{{ route('library.search') }}">
            <div class="library-search">
                <input type="search" name="q" value="{{ $query }}" placeholder="{{ __('library::front.search_placeholder') }}">
                <select name="mode" aria-label="{{ __('library::front.mode') }}">
                    @foreach (['any', 'all', 'phrase', 'near', 'prefix', 'exact'] as $modeOption)
                        <option value="{{ $modeOption }}" @selected($mode === $modeOption)>{{ __('library::front.mode_'.$modeOption) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="library-button">{{ __('library::front.search') }}</button>
            </div>

            <div class="library-filters">
                <div>
                    <span class="library-eyebrow">{{ __('library::front.search_fields') }}</span>
                    <div class="library-actions">
                        <label><input type="checkbox" name="fields[]" value="title" @checked(in_array('title', $fields, true))> {{ __('library::front.field_title') }}</label>
                        <label><input type="checkbox" name="fields[]" value="content" @checked(in_array('content', $fields, true))> {{ __('library::front.field_content') }}</label>
                        <label><input type="checkbox" name="fields[]" value="image" @checked(in_array('image', $fields, true))> {{ __('library::front.field_image') }}</label>
                    </div>
                </div>
                <label>
                    <span>{{ __('library::front.filter_language') }}</span>
                    <select name="locale">
                        <option value="all" @selected($localeParam === 'all')>{{ __('library::front.all_languages') }}</option>
                        @foreach ($locales as $code)
                            <option value="{{ $code }}" @selected($localeParam === $code)>{{ strtoupper($code) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </form>

        @if ($tooShort)
            <div class="library-empty">{{ __('library::front.search_query_too_short') }}</div>
        @elseif ($results !== null)
            @if ($results['lesson_total'] === 0 && $results['image_total'] === 0)
                <div class="library-empty">{{ __('library::front.no_results') }}</div>
            @else
                <p class="library-card__meta">{{ __('library::front.result_count', ['count' => $results['lesson_total']]) }}</p>

                @if (! empty($results['lessons']))
                    <section class="library-section">
                        <h2>{{ __('library::front.lesson_results') }}</h2>
                        <div class="library-results">
                            @foreach ($results['lessons'] as $result)
                                <article class="library-result">
                                    <div class="library-result__meta">{{ $result['book']['title'] }} · {{ $result['chapter']['title'] }} · {{ strtoupper($result['locale']) }}</div>
                                    <h3><a href="{{ $result['url'] }}">{{ $result['title'] }}</a></h3>
                                    <p>{!! $result['snippet'] !!}</p>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if (! empty($results['images']))
                    <section class="library-section">
                        <h2>{{ __('library::front.image_results') }}</h2>
                        <div class="library-images">
                            @foreach ($results['images'] as $image)
                                <figure class="library-image">
                                    <img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" loading="lazy">
                                    <figcaption>{!! $image['snippet'] !!}</figcaption>
                                </figure>
                            @endforeach
                        </div>
                    </section>
                @endif

                @php
                    $lastPage = (int) ceil(($results['lesson_total'] ?? 0) / max(1, $results['per_page']));
                    $currentPage = $results['page'];
                @endphp
                @if ($lastPage > 1)
                    <nav class="library-pager">
                        <div>
                            @if ($currentPage > 1)
                                <a class="library-button is-ghost" href="{{ request()->fullUrlWithQuery(['page' => $currentPage - 1]) }}">{{ __('library::front.previous') }}</a>
                            @endif
                        </div>
                        <div>
                            @if ($currentPage < $lastPage)
                                <a class="library-button is-ghost" href="{{ request()->fullUrlWithQuery(['page' => $currentPage + 1]) }}">{{ __('library::front.next') }}</a>
                            @endif
                        </div>
                    </nav>
                @endif
            @endif
        @endif
    </div>
</x-frontend-layout>
