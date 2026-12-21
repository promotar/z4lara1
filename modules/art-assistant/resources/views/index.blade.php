<x-frontend-layout>
    <div class="aa-shell">
        <header class="aa-head">
            <div>
                <span class="aa-eyebrow">{{ __('art-assistant::chat.title') }}</span>
                <h1>{{ __('art-assistant::chat.headline') }}</h1>
                <p>{{ __('art-assistant::chat.subtitle') }}</p>
            </div>
            <form method="POST" action="{{ route('assistant.start') }}">
                @csrf
                <button type="submit" class="aa-button">{{ __('art-assistant::chat.start') }}</button>
            </form>
        </header>

        @if (session('error'))
            <div class="aa-notice is-error">{{ session('error') }}</div>
        @endif
        @if (session('status'))
            <div class="aa-notice">{{ session('status') }}</div>
        @endif

        <section class="aa-sessions">
            <h2>{{ __('art-assistant::chat.my_sessions') }}</h2>

            @if ($sessions === [])
                <div class="aa-empty">{{ __('art-assistant::chat.no_sessions') }}</div>
            @else
                <div class="aa-session-list">
                    @foreach ($sessions as $row)
                        <a class="aa-session" href="{{ route('assistant.show', $row->public_id) }}">
                            @if ($row->thumb_path)
                                <img src="{{ route('assistant.media', ['session' => $row->public_id, 'kind' => 'thumb']) }}" alt="">
                            @else
                                <span class="aa-session__placeholder">🎨</span>
                            @endif
                            <span class="aa-session__body">
                                <strong>{{ $row->state === 'completed' ? __('art-assistant::chat.completed') : __('art-assistant::chat.in_progress') }}</strong>
                                <small>{{ $row->updated_at }}</small>
                            </span>
                            <span class="aa-chip is-{{ $row->state }}">{{ __('art-assistant::chat.state_'.$row->state) }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-frontend-layout>
