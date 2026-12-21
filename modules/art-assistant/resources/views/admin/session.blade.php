<x-app-layout>
    @php
        $stateLabel = static function ($state): string {
            $state = (string) $state;

            return trans()->has('art-assistant::admin.states.'.$state)
                ? __('art-assistant::admin.states.'.$state)
                : $state;
        };
        $stepLabel = static function ($key): string {
            $key = (string) $key;

            return trans()->has('art-assistant::admin.steps.'.$key)
                ? __('art-assistant::admin.steps.'.$key)
                : $key;
        };
        $fieldLabel = static function ($key): string {
            $key = (string) $key;

            return trans()->has('art-assistant::fields.'.$key)
                ? __('art-assistant::fields.'.$key)
                : ucfirst(str_replace('_', ' ', $key));
        };
        $formatValue = static function ($value): string {
            if (is_bool($value)) {
                return $value ? __('art-assistant::admin.yes') : __('art-assistant::admin.no');
            }
            if (is_array($value)) {
                $items = array_map(static fn ($item) => is_scalar($item) ? (string) $item : json_encode($item, JSON_UNESCAPED_UNICODE), $value);

                return implode('، ', array_filter(array_map('trim', $items)));
            }
            if (is_null($value)) {
                return '—';
            }

            return (string) $value;
        };
        $roleLabel = static function ($role): string {
            $key = 'art-assistant::admin.message_role_'.$role;

            return trans()->has($key) ? __($key) : ucfirst((string) $role);
        };
        $totalSteps = count((array) config('art-assistant.steps', []));
        $currentStep = min($totalSteps, (int) $session->step_index + 1);
        $artistLabel = $artistName !== '' ? $artistName : __('art-assistant::admin.unknown_artist').' #'.$session->core_user_id;
        $initials = static function (string $name): string {
            $parts = preg_split('/\s+/u', trim($name)) ?: [];
            $first = mb_substr($parts[0] ?? '?', 0, 1);
            $second = mb_substr($parts[1] ?? '', 0, 1);

            return $first.$second;
        };
    @endphp

    <div class="aa-admin">
        <header class="aa-hero is-compact">
            <div class="aa-hero__body">
                <span class="aa-hero__eyebrow">{{ __('art-assistant::admin.session') }} · {{ $session->public_id }}</span>
                <h1>{{ $stepLabel($session->step_key) }}</h1>
                <p class="aa-hero__person">
                    <span class="aa-avatar is-light" aria-hidden="true">{{ $initials($artistLabel) }}</span>
                    <span>{{ $artistLabel }}</span>
                    <span class="aa-sep" aria-hidden="true">·</span>
                    <span>{{ __('art-assistant::admin.step') }} {{ $currentStep }} / {{ max(1, $totalSteps) }}</span>
                </p>
            </div>
            <div class="aa-hero__aside">
                <span class="aa-badge is-light-state is-{{ $session->state }}">{{ $stateLabel($session->state) }}</span>
                <div class="aa-hero__actions">
                    @if ($session->artwork_public_id)
                        <a class="aa-button is-light" href="{{ url('/exhibitions/dashboard/artworks/'.$session->artwork_public_id) }}">{{ __('art-assistant::admin.open_artwork') }}</a>
                    @endif
                    <a class="aa-button is-light" href="{{ route('admin.plugins.art-assistant.sessions') }}">{{ __('art-assistant::admin.back') }}</a>
                </div>
            </div>
        </header>

        <section class="aa-stats is-three" aria-label="{{ __('art-assistant::admin.session_meta') }}">
            <div class="aa-stat">
                <span class="aa-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <div class="aa-stat__body">
                    <span>{{ __('art-assistant::admin.created') }}</span>
                    <strong class="is-date">{{ $session->created_at }}</strong>
                </div>
            </div>
            <div class="aa-stat">
                <span class="aa-stat__icon is-amber" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v3M12 18v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M3 12h3M18 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/></svg>
                </span>
                <div class="aa-stat__body">
                    <span>{{ __('art-assistant::admin.updated') }}</span>
                    <strong class="is-date">{{ $session->updated_at }}</strong>
                </div>
            </div>
            <div class="aa-stat">
                <span class="aa-stat__icon is-green" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                </span>
                <div class="aa-stat__body">
                    <span>{{ __('art-assistant::admin.submitted') }}</span>
                    <strong class="is-date">{{ $session->submitted_at ?? '—' }}</strong>
                </div>
            </div>
        </section>

        <div class="aa-detail-grid">
            <section class="aa-panel">
                <div class="aa-panel__head">
                    <div>
                        <h2>{{ __('art-assistant::admin.answers') }}</h2>
                        <p>{{ __('art-assistant::admin.answers_hint') }}</p>
                    </div>
                </div>
                @if ($answers === [])
                    <div class="aa-empty is-inline">{{ __('art-assistant::admin.no_answers') }}</div>
                @else
                    <dl class="aa-def">
                        @foreach ($answers as $key => $value)
                            @php($formatted = $formatValue($value))
                            <div class="{{ mb_strlen($formatted) > 90 || str_contains($formatted, "\n") ? 'is-wide' : '' }}">
                                <dt>{{ $fieldLabel($key) }}</dt>
                                <dd dir="auto">{{ $formatted !== '' ? $formatted : '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>

            <aside class="aa-side">
                <section class="aa-panel">
                    <div class="aa-panel__head">
                        <div>
                            <h2>{{ __('art-assistant::admin.session_meta') }}</h2>
                        </div>
                    </div>
                    <div class="aa-status-list">
                        <div class="aa-status-row">
                            <span>{{ __('art-assistant::admin.artist') }}</span>
                            <strong>{{ $artistLabel }}</strong>
                        </div>
                        <div class="aa-status-row">
                            <span>{{ __('art-assistant::admin.workflow') }}</span>
                            <strong>{{ $stepLabel($session->step_key) }}</strong>
                        </div>
                        @if ($artwork)
                            <div class="aa-status-row">
                                <span>{{ __('art-assistant::admin.open_artwork') }}</span>
                                <strong><a class="aa-link" href="{{ url('/exhibitions/dashboard/artworks/'.$artwork->public_id) }}">{{ $artwork->title ?: $artwork->public_id }}</a></strong>
                            </div>
                        @endif
                        <div class="aa-status-row">
                            <span>{{ __('art-assistant::admin.session') }}</span>
                            <strong><code class="aa-code">{{ mb_substr($session->public_id, 0, 8) }}</code></strong>
                        </div>
                    </div>
                </section>

                <section class="aa-panel">
                    <div class="aa-panel__head">
                        <div>
                            <h2>{{ __('art-assistant::admin.analysis') }}</h2>
                            <p>{{ __('art-assistant::admin.analysis_hint') }}</p>
                        </div>
                    </div>
                    @if ($analysis === [])
                        <div class="aa-empty is-inline">{{ __('art-assistant::admin.no_analysis') }}</div>
                    @else
                        <pre class="aa-pre">{{ json_encode($analysis, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                    @endif
                </section>
            </aside>
        </div>

        <section class="aa-panel">
            <div class="aa-panel__head">
                <div>
                    <h2>{{ __('art-assistant::admin.messages') }}</h2>
                    <p>{{ __('art-assistant::admin.messages_hint') }}</p>
                </div>
            </div>
            @if ($messages->isEmpty())
                <div class="aa-empty is-inline">{{ __('art-assistant::admin.no_messages') }}</div>
            @else
                <div class="aa-chat__list">
                    @foreach ($messages as $message)
                        <div class="aa-bubble is-{{ $message->role }}">
                            <strong>{{ $roleLabel($message->role) }}</strong>
                            <div>{!! nl2br(e($message->content)) !!}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
