@php
    $isEdit = $chapter !== null;
    $action = $isEdit
        ? route('admin.plugins.library.chapters.update', $chapter->public_id)
        : route('admin.plugins.library.chapters.store', $book->public_id);
@endphp
<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ $book->title }}</span>
                <h1>{{ $isEdit ? __('library::admin.edit_chapter') : __('library::admin.new_chapter') }}</h1>
            </div>
            <a class="library-button is-ghost" href="{{ route('admin.plugins.library.books.show', $book->public_id) }}">{{ __('library::admin.back') }}</a>
        </header>

        @if ($errors->any())
            <div class="library-notice is-error">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $action }}" class="library-form" data-library-slug-form>
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <fieldset>
                <div class="library-grid">
                    <label><span>{{ __('library::admin.chapter_title') }}</span><input type="text" name="title" value="{{ old('title', $chapter->title ?? '') }}" maxlength="255" required data-slug-source></label>
                    <label><span>{{ __('library::admin.chapter_slug') }}</span><input type="text" name="slug" value="{{ old('slug', $chapter->slug ?? '') }}" maxlength="160" dir="ltr" data-slug-target></label>
                    <label><span>{{ __('library::admin.chapter_status') }}</span>
                        <select name="status" required>
                            @foreach (['draft', 'published', 'archived'] as $status)
                                <option value="{{ $status }}" @selected(old('status', $chapter->status ?? 'draft') === $status)>{{ __('library::admin.'.$status) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.sort_order') }}</span><input type="number" name="sort_order" value="{{ old('sort_order', $chapter->sort_order ?? 0) }}"></label>
                </div>
                <label><span>{{ __('library::admin.chapter_summary') }}</span><textarea name="summary" style="min-height:120px;">{{ old('summary', $chapter->summary ?? '') }}</textarea></label>
            </fieldset>

            <div class="library-actions">
                <button type="submit" class="library-button">{{ $isEdit ? __('library::admin.update') : __('library::admin.create') }}</button>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.books.show', $book->public_id) }}">{{ __('library::admin.cancel') }}</a>
            </div>
        </form>
    </div>
</x-app-layout>
