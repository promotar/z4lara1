<x-frontend-layout>
    <div class="aa-shell">
        <div class="aa-card aa-empty">
            <h1>{{ __('art-assistant::chat.artist_only_title') }}</h1>
            <p>{{ __('art-assistant::chat.artist_only') }}</p>
            <a class="aa-button" href="{{ url('/exhibitions/artist/register') }}">{{ __('art-assistant::chat.apply_artist') }}</a>
        </div>
    </div>
</x-frontend-layout>
