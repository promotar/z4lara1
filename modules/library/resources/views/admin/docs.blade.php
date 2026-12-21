<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ __('library::admin.title') }}</span>
                <h1>{{ __('library::admin.api_docs') }}</h1>
            </div>
            <a class="library-button is-ghost" href="{{ route('admin.plugins.library.index') }}">{{ __('library::admin.back') }}</a>
        </header>

        <pre class="library-docs">{{ $content }}</pre>
    </div>
</x-app-layout>
