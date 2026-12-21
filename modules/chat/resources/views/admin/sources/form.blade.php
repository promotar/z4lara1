@php
    $isEdit = $source !== null;
    $action = $isEdit
        ? route('admin.plugins.chat.sources.update', $source->id)
        : route('admin.plugins.chat.sources.store');
@endphp

<x-app-layout>
    <div class="chat-admin">
        <header class="chat-admin__head">
            <div>
                <span class="chat-admin__eyebrow">{{ __('chat::admin.sources_title') }}</span>
                <h1>{{ $isEdit ? __('chat::admin.edit') : __('chat::admin.add_source') }}</h1>
            </div>
            <a class="chat-admin__button is-ghost" href="{{ route('admin.plugins.chat.sources.index') }}">{{ __('chat::admin.back') }}</a>
        </header>

        @if (session('error'))
            <div class="chat-admin__notice is-error">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="chat-admin__notice is-error">{{ $errors->first() }}</div>
        @endif
        @if ($isEdit && $source->status === 'error' && $source->error)
            <div class="chat-admin__notice is-error">{{ $source->error }}</div>
        @endif

        <form method="POST" action="{{ $action }}" class="chat-admin__form">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <section class="chat-admin__section">
                <div class="chat-admin__grid">
                    <label>
                        <span>{{ __('chat::admin.source_type') }}</span>
                        <select name="type" id="source-type">
                            <option value="text" @selected(($source->type ?? 'text') === 'text')>{{ __('chat::admin.type_text') }}</option>
                            <option value="url" @selected(($source->type ?? '') === 'url')>{{ __('chat::admin.type_url') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.enabled') }}</span>
                        <select name="enabled">
                            <option value="1" @selected(! empty($source->enabled) || ! $isEdit)>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected($isEdit && empty($source->enabled))>{{ __('chat::admin.no') }}</option>
                        </select>
                    </label>
                </div>

                <label>
                    <span>{{ __('chat::admin.source_title') }}</span>
                    <input type="text" name="title" maxlength="255" required value="{{ old('title', $source->title ?? '') }}">
                </label>

                <div id="source-text-field">
                    <label>
                        <span>{{ __('chat::admin.content') }}</span>
                        <textarea name="content" maxlength="500000" style="min-height:220px;">{{ old('content', $source->content ?? '') }}</textarea>
                    </label>
                </div>

                <div id="source-url-field">
                    <label>
                        <span>{{ __('chat::admin.url') }}</span>
                        <input type="text" dir="ltr" name="url" maxlength="2000" value="{{ old('url', $source->url ?? '') }}" placeholder="https://...">
                    </label>
                </div>
            </section>

            <div class="chat-admin__actions">
                <button type="submit" class="chat-admin__button">{{ __('chat::admin.save') }}</button>
                <a class="chat-admin__button is-ghost" href="{{ route('admin.plugins.chat.sources.index') }}">{{ __('chat::admin.cancel') }}</a>
            </div>
        </form>

        <script>
            (() => {
                const type = document.getElementById('source-type');
                const textField = document.getElementById('source-text-field');
                const urlField = document.getElementById('source-url-field');

                const sync = () => {
                    const isUrl = type && type.value === 'url';
                    if (textField) textField.style.display = isUrl ? 'none' : '';
                    if (urlField) urlField.style.display = isUrl ? '' : 'none';
                };

                if (type) {
                    type.addEventListener('change', sync);
                    sync();
                }
            })();
        </script>
    </div>
</x-app-layout>
