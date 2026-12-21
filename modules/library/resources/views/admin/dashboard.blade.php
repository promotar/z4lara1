<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ __('library::admin.title') }}</span>
                <h1>{{ __('library::admin.settings_title') }}</h1>
            </div>
            <div class="library-actions">
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.books.index') }}">{{ __('library::admin.books') }}</a>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.ingest.index') }}">{{ __('library::admin.ingest_settings') }}</a>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.docs') }}">{{ __('library::admin.api_docs') }}</a>
            </div>
        </header>

        @if (session('status'))
            <div class="library-notice is-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="library-notice is-error">{{ $errors->first() }}</div>
        @endif

        <section class="library-stats">
            <div class="library-stat"><span>{{ __('library::admin.books_count') }}</span><strong>{{ $stats['books'] }}</strong></div>
            <div class="library-stat"><span>{{ __('library::admin.chapters_count') }}</span><strong>{{ $stats['chapters'] }}</strong></div>
            <div class="library-stat"><span>{{ __('library::admin.lessons_count') }}</span><strong>{{ $stats['lessons'] }}</strong></div>
            <div class="library-stat"><span>{{ __('library::admin.pages_count') }}</span><strong>{{ $stats['pages'] }}</strong></div>
        </section>

        <form method="POST" action="{{ route('admin.plugins.library.settings.update') }}" class="library-form">
            @csrf
            @method('PUT')

            <fieldset>
                <legend>{{ __('library::admin.api') }}</legend>
                <div class="library-grid">
                    <label class="library-check"><input type="hidden" name="api_enabled" value="0"><input type="checkbox" name="api_enabled" value="1" @checked(old('api_enabled', $settings['api_enabled']))> {{ __('library::admin.api_enabled') }}</label>
                    <label class="library-check"><input type="hidden" name="require_key_for_read" value="0"><input type="checkbox" name="require_key_for_read" value="1" @checked(old('require_key_for_read', $settings['require_key_for_read']))> {{ __('library::admin.require_key_for_read') }}</label>
                </div>
                <small>{{ __('library::admin.require_key_for_read_hint') }}</small>
            </fieldset>

            <fieldset>
                <legend>{{ __('library::admin.settings_title') }}</legend>
                <div class="library-grid">
                    <label><span>{{ __('library::admin.words_per_page') }}</span><input type="number" name="words_per_page" min="50" max="2000" value="{{ old('words_per_page', $settings['words_per_page']) }}" required></label>
                    <label><span>{{ __('library::admin.results_per_page') }}</span><input type="number" name="results_per_page" min="1" max="100" value="{{ old('results_per_page', $settings['results_per_page']) }}" required></label>
                    <label><span>{{ __('library::admin.books_per_page') }}</span><input type="number" name="books_per_page" min="1" max="60" value="{{ old('books_per_page', $settings['books_per_page']) }}" required></label>
                    <label><span>{{ __('library::admin.min_query_length') }}</span><input type="number" name="min_query_length" min="1" max="20" value="{{ old('min_query_length', $settings['min_query_length']) }}" required></label>
                    <label><span>{{ __('library::admin.near_distance') }}</span><input type="number" name="near_distance" min="1" max="20" value="{{ old('near_distance', $settings['near_distance']) }}" required></label>
                    <label><span>{{ __('library::admin.default_status') }}</span>
                        <select name="default_status" required>
                            @foreach (['draft', 'published', 'archived'] as $status)
                                <option value="{{ $status }}" @selected(old('default_status', $settings['default_status']) === $status)>{{ __('library::admin.'.$status) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="library-grid">
                    <label class="library-check"><input type="hidden" name="auto_publish" value="0"><input type="checkbox" name="auto_publish" value="1" @checked(old('auto_publish', $settings['auto_publish']))> {{ __('library::admin.auto_publish') }}</label>
                    <label class="library-check"><input type="hidden" name="enable_prefix" value="0"><input type="checkbox" name="enable_prefix" value="1" @checked(old('enable_prefix', $settings['enable_prefix']))> {{ __('library::admin.enable_prefix') }}</label>
                    <label class="library-check"><input type="hidden" name="enable_near" value="0"><input type="checkbox" name="enable_near" value="1" @checked(old('enable_near', $settings['enable_near']))> {{ __('library::admin.enable_near') }}</label>
                    <label class="library-check"><input type="hidden" name="show_summaries" value="0"><input type="checkbox" name="show_summaries" value="1" @checked(old('show_summaries', $settings['show_summaries']))> {{ __('library::admin.show_summaries') }}</label>
                </div>
                <small>{{ __('library::admin.auto_publish_hint') }}</small>
            </fieldset>

            <button type="submit" class="library-button">{{ __('library::admin.save') }}</button>
        </form>

        <fieldset class="library-form" style="margin-top:18px;">
            <legend>{{ __('library::admin.api_key') }}</legend>
            @if ($freshKey)
                <div class="library-key">{{ $freshKey }}</div>
                <small>{{ __('library::admin.api_key_once') }}</small>
            @elseif ($hasKey)
                <div class="library-key">{{ $keyPrefix }}&hellip;</div>
            @else
                <small>{{ __('library::admin.no_key') }}</small>
            @endif
            <div class="library-actions" style="margin-top:12px;">
                <form method="POST" action="{{ route('admin.plugins.library.api-key.generate') }}">
                    @csrf
                    <button type="submit" class="library-button">{{ $hasKey ? __('library::admin.rotate_key') : __('library::admin.generate_key') }}</button>
                </form>
                @if ($hasKey)
                    <form method="POST" action="{{ route('admin.plugins.library.api-key.disable') }}">
                        @csrf
                        <button type="submit" class="library-button is-danger">{{ __('library::admin.disable_api') }}</button>
                    </form>
                @endif
            </div>
            <small>{{ __('library::admin.api_key_hint') }}</small>
        </fieldset>

        <form method="POST" action="{{ route('admin.plugins.library.reindex') }}" class="library-actions" style="margin-top:16px;">
            @csrf
            <button type="submit" class="library-button is-ghost">{{ __('library::admin.reindex') }}</button>
        </form>
    </div>
</x-app-layout>
