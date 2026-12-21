@php
    $cover = $book->cover_path ? \Modules\Library\Services\MediaService::urlForPath($book->cover_path) : null;
@endphp
<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ __('library::admin.title') }}</span>
                <h1>{{ $book->title }}</h1>
                <p><code>{{ $book->slug }}</code> · <span class="library-chip is-{{ $book->status }}">{{ __('library::admin.'.$book->status) }}</span></p>
            </div>
            <div class="library-actions">
                <a class="library-button" href="{{ route('admin.plugins.library.chapters.create', $book->public_id) }}">{{ __('library::admin.new_chapter') }}</a>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.books.edit', $book->public_id) }}">{{ __('library::admin.edit_book') }}</a>
                @if ($book->status === 'published')
                    <a class="library-button is-ghost" href="{{ route('library.book', ['book' => $book->slug]) }}" target="_blank" rel="noopener">{{ __('library::admin.preview') }}</a>
                @endif
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.books.index') }}">{{ __('library::admin.back') }}</a>
            </div>
        </header>

        @if (session('status'))
            <div class="library-notice is-success">{{ session('status') }}</div>
        @endif

        @if ($book->summary)
            <p style="color:#5b6472;line-height:1.7;">{{ $book->summary }}</p>
        @endif

        @if ($cover)
            <img src="{{ $cover }}" alt="{{ $book->cover_alt }}" style="max-height:180px;border-radius:12px;margin:10px 0 18px;">
        @endif

        <h2 style="font-size:20px;margin:20px 0 12px;">{{ __('library::admin.chapters') }}</h2>

        @if ($chapters->isEmpty())
            <div class="library-empty">{{ __('library::admin.no_chapters') }}</div>
        @else
            <div class="library-table-wrap">
                <table class="library-table">
                    <thead>
                        <tr>
                            <th>{{ __('library::admin.chapter_title') }}</th>
                            <th>{{ __('library::admin.chapter_slug') }}</th>
                            <th>{{ __('library::admin.chapter_status') }}</th>
                            <th>{{ __('library::admin.lessons') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($chapters as $chapter)
                            <tr>
                                <td><strong>{{ $chapter->title }}</strong></td>
                                <td><code>{{ $chapter->slug }}</code></td>
                                <td><span class="library-chip is-{{ $chapter->status }}">{{ __('library::admin.'.$chapter->status) }}</span></td>
                                <td>{{ (int) ($lessonCounts[$chapter->id] ?? 0) }}</td>
                                <td>
                                    <div class="library-actions">
                                        <a class="library-button is-ghost" href="{{ route('admin.plugins.library.chapters.show', $chapter->public_id) }}">{{ __('library::admin.manage') }}</a>
                                        <a class="library-button is-ghost" href="{{ route('admin.plugins.library.chapters.edit', $chapter->public_id) }}">{{ __('library::admin.edit_chapter') }}</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-app-layout>
