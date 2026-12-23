<x-app-layout>
    <div class="seoc-admin">
        <header class="seoc-head">
            <div>
                <span class="seoc-eyebrow">SEO &amp; Visitor Analytics · v{{ app(\App\Platform\Core\Services\PluginManager::class)->findBySlug('seo')?->version ?? '3.0.0' }}</span>
                <h1>{{ __('seo::ui.center_title') }}</h1>
            </div>
        </header>

        @if (session('status'))
            <div class="seoc-notice is-success">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="seoc-notice is-error">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="seoc-notice is-error">{{ $errors->first() }}</div>
        @endif

        <nav class="seoc-tabs" aria-label="{{ __('seo::ui.center_title') }}">
            @foreach ($tabs as $key => $tabDef)
                <a href="{{ route('admin.plugins.seo.dashboard', ['tab' => $key]) }}" class="seoc-tab {{ $tab === $key ? 'is-active' : '' }}" @if ($tab === $key) aria-current="page" @endif>
                    <span class="seoc-tab-icon" aria-hidden="true">{{ $tabDef['icon'] }}</span>
                    <span>{{ $tabDef['label'] }}</span>
                </a>
            @endforeach
        </nav>

        <div class="seoc-panel">
            @include('seo::admin.center.'.$tab)
        </div>
    </div>
</x-app-layout>
