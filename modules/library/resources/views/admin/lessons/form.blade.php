@php
    $isEdit = $lesson !== null;
    $action = $isEdit
        ? route('admin.plugins.library.lessons.update', $lesson->public_id)
        : route('admin.plugins.library.lessons.store', $chapter->public_id);
@endphp
<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ $book->title }} · {{ $chapter->title }}</span>
                <h1>{{ $isEdit ? __('library::admin.edit_lesson') : __('library::admin.new_lesson') }}</h1>
            </div>
            <div class="library-actions">
                @if ($isEdit && $book->status === 'published' && $chapter->status === 'published' && $lesson->status === 'published')
                    <a class="library-button is-ghost" href="{{ route('library.lesson', ['book' => $book->slug, 'chapter' => $chapter->slug, 'lesson' => $lesson->slug]) }}" target="_blank" rel="noopener">{{ __('library::admin.preview') }}</a>
                @endif
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.chapters.show', $chapter->public_id) }}">{{ __('library::admin.back') }}</a>
            </div>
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
                    <label><span>{{ __('library::admin.lesson_title') }}</span><input type="text" name="title" value="{{ old('title', $lesson->title ?? '') }}" maxlength="255" required data-slug-source></label>
                    <label><span>{{ __('library::admin.lesson_slug') }}</span><input type="text" name="slug" value="{{ old('slug', $lesson->slug ?? '') }}" maxlength="160" dir="ltr" data-slug-target></label>
                    <label><span>{{ __('library::admin.lesson_status') }}</span>
                        <select name="status" required>
                            @foreach (['draft', 'published', 'archived'] as $status)
                                <option value="{{ $status }}" @selected(old('status', $lesson->status ?? 'draft') === $status)>{{ __('library::admin.'.$status) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.sort_order') }}</span><input type="number" name="sort_order" value="{{ old('sort_order', $lesson->sort_order ?? 0) }}"></label>
                </div>
                <label><span>{{ __('library::admin.lesson_summary') }}</span><textarea name="summary" style="min-height:110px;">{{ old('summary', $lesson->summary ?? '') }}</textarea></label>
                <label><span>{{ __('library::admin.lesson_content') }}</span><textarea name="content_html">{{ old('content_html', $lesson->content ?? '') }}</textarea><small>{{ __('library::admin.content_hint') }}</small></label>
            </fieldset>

            <div class="library-actions">
                <button type="submit" class="library-button">{{ $isEdit ? __('library::admin.update') : __('library::admin.create') }}</button>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.chapters.show', $chapter->public_id) }}">{{ __('library::admin.cancel') }}</a>
            </div>
        </form>
    </div>
</x-app-layout>
