<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ __('library::admin.title') }}</span>
                <h1>{{ __('library::admin.books') }}</h1>
            </div>
            <div class="library-actions">
                <a class="library-button" href="{{ route('admin.plugins.library.books.create') }}">{{ __('library::admin.new_book') }}</a>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.index') }}">{{ __('library::admin.back') }}</a>
            </div>
        </header>

        @if (session('status'))
            <div class="library-notice is-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="library-notice is-error">{{ $errors->first() }}</div>
        @endif

        @if ($books->isEmpty())
            <div class="library-empty">{{ __('library::admin.no_books') }}</div>
        @else
            <div class="library-table-wrap">
                <table class="library-table">
                    <thead>
                        <tr>
                            <th>{{ __('library::admin.book_title') }}</th>
                            <th>{{ __('library::admin.book_slug') }}</th>
                            <th>{{ __('library::admin.book_status') }}</th>
                            <th>{{ __('library::admin.chapters') }}</th>
                            <th>{{ __('library::admin.lessons') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($books as $book)
                            @php
                                $cover = $book->cover_path ? \Modules\Library\Services\MediaService::urlForPath($book->cover_path) : null;
                            @endphp
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px;">
                                        @if ($cover)
                                            <img src="{{ $cover }}" alt="{{ $book->cover_alt }}" style="width:38px;height:50px;object-fit:cover;border-radius:6px;">
                                        @endif
                                        <strong>{{ $book->title }}</strong>
                                    </div>
                                </td>
                                <td><code>{{ $book->slug }}</code></td>
                                <td><span class="library-chip is-{{ $book->status }}">{{ __('library::admin.'.$book->status) }}</span></td>
                                <td>{{ (int) ($chapterCounts[$book->id] ?? 0) }}</td>
                                <td>{{ (int) ($lessonCounts[$book->id] ?? 0) }}</td>
                                <td>
                                    <div class="library-actions">
                                        <a class="library-button is-ghost" href="{{ route('admin.plugins.library.books.show', $book->public_id) }}">{{ __('library::admin.manage') }}</a>
                                        <a class="library-button is-ghost" href="{{ route('admin.plugins.library.books.edit', $book->public_id) }}">{{ __('library::admin.edit_book') }}</a>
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
