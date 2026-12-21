@php
    $isEdit = $book !== null;
    $action = $isEdit
        ? route('admin.plugins.library.books.update', $book->public_id)
        : route('admin.plugins.library.books.store');
    $cover = $isEdit && $book->cover_path ? \Modules\Library\Services\MediaService::urlForPath($book->cover_path) : null;
@endphp
<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ __('library::admin.title') }}</span>
                <h1>{{ $isEdit ? __('library::admin.edit_book') : __('library::admin.new_book') }}</h1>
                <p>{{ __('library::admin.base_language') }}: <strong>{{ strtoupper($baseLocale) }}</strong></p>
            </div>
            <a class="library-button is-ghost" href="{{ $isEdit ? route('admin.plugins.library.books.show', $book->public_id) : route('admin.plugins.library.books.index') }}">{{ __('library::admin.back') }}</a>
        </header>

        @if ($errors->any())
            <div class="library-notice is-error">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="library-form" data-library-slug-form>
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <fieldset>
                <div class="library-grid">
                    <label><span>{{ __('library::admin.book_title') }}</span><input type="text" name="title" value="{{ old('title', $book->title ?? '') }}" maxlength="255" required data-slug-source></label>
                    <label><span>{{ __('library::admin.book_slug') }}</span><input type="text" name="slug" value="{{ old('slug', $book->slug ?? '') }}" maxlength="160" dir="ltr" data-slug-target></label>
                    <label><span>{{ __('library::admin.book_status') }}</span>
                        <select name="status" required>
                            @foreach (['draft', 'published', 'archived'] as $status)
                                <option value="{{ $status }}" @selected(old('status', $book->status ?? 'draft') === $status)>{{ __('library::admin.'.$status) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.sort_order') }}</span><input type="number" name="sort_order" value="{{ old('sort_order', $book->sort_order ?? 0) }}"></label>
                </div>
                <label><span>{{ __('library::admin.book_summary') }}</span><textarea name="summary" style="min-height:120px;">{{ old('summary', $book->summary ?? '') }}</textarea></label>
                <div class="library-grid">
                    <label><span>{{ __('library::admin.book_cover') }}</span><input type="file" name="cover" accept="image/*"><small>{{ __('library::admin.book_cover_hint') }}</small></label>
                    <label><span>{{ __('library::admin.book_cover_alt') }}</span><input type="text" name="cover_alt" value="{{ old('cover_alt', $book->cover_alt ?? '') }}" maxlength="255"></label>
                </div>
                @if ($cover)
                    <img src="{{ $cover }}" alt="{{ $book->cover_alt }}" style="max-height:160px;border-radius:10px;margin-top:10px;">
                @endif
            </fieldset>

            <div class="library-actions">
                <button type="submit" class="library-button">{{ $isEdit ? __('library::admin.update') : __('library::admin.create') }}</button>
                <a class="library-button is-ghost" href="{{ $isEdit ? route('admin.plugins.library.books.show', $book->public_id) : route('admin.plugins.library.books.index') }}">{{ __('library::admin.cancel') }}</a>
            </div>
            @if (view()->exists('seo::components.meta-box'))
                @include('seo::components.meta-box', ['contentType' => 'library_book', 'contentId' => $book->id ?? null, 'locale' => app()->getLocale()])
            @endif
        </form>
    </div>
</x-app-layout>
