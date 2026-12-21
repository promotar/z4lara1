<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ $book->title }}</span>
                <h1>{{ $chapter->title }}</h1>
                <p><code>{{ $chapter->slug }}</code> · <span class="library-chip is-{{ $chapter->status }}">{{ __('library::admin.'.$chapter->status) }}</span></p>
            </div>
            <div class="library-actions">
                <a class="library-button" href="{{ route('admin.plugins.library.lessons.create', $chapter->public_id) }}">{{ __('library::admin.new_lesson') }}</a>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.chapters.edit', $chapter->public_id) }}">{{ __('library::admin.edit_chapter') }}</a>
                @if ($book->status === 'published' && $chapter->status === 'published')
                    <a class="library-button is-ghost" href="{{ route('library.chapter', ['book' => $book->slug, 'chapter' => $chapter->slug]) }}" target="_blank" rel="noopener">{{ __('library::admin.preview') }}</a>
                @endif
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.books.show', $book->public_id) }}">{{ __('library::admin.back') }}</a>
            </div>
        </header>

        @if (session('status'))
            <div class="library-notice is-success">{{ session('status') }}</div>
        @endif

        @if ($chapter->summary)
            <p style="color:#5b6472;line-height:1.7;">{{ $chapter->summary }}</p>
        @endif

        <h2 style="font-size:20px;margin:20px 0 12px;">{{ __('library::admin.lessons') }}</h2>

        @if ($lessons->isEmpty())
            <div class="library-empty">{{ __('library::admin.no_lessons') }}</div>
        @else
            <div class="library-table-wrap">
                <table class="library-table">
                    <thead>
                        <tr>
                            <th>{{ __('library::admin.lesson_title') }}</th>
                            <th>{{ __('library::admin.lesson_slug') }}</th>
                            <th>{{ __('library::admin.lesson_status') }}</th>
                            <th>{{ __('library::admin.pages') }}</th>
                            <th>{{ __('library::admin.words') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lessons as $lesson)
                            <tr>
                                <td><strong>{{ $lesson->title }}</strong></td>
                                <td><code>{{ $lesson->slug }}</code></td>
                                <td><span class="library-chip is-{{ $lesson->status }}">{{ __('library::admin.'.$lesson->status) }}</span></td>
                                <td>{{ (int) $lesson->page_count }}</td>
                                <td>{{ (int) $lesson->word_count }}</td>
                                <td>
                                    <a class="library-button is-ghost" href="{{ route('admin.plugins.library.lessons.edit', $lesson->public_id) }}">{{ __('library::admin.edit_lesson') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-app-layout>
