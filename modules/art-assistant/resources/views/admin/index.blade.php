<x-app-layout>
    @php
        $isEnabled = ! empty($settings['enabled']);
        $hasKey = filled($maskedKey);
        $heroStatus = $isEnabled ? ($hasKey ? 'is-ready' : 'is-warn') : 'is-off';
        $heroLabel = $isEnabled
            ? ($hasKey ? __('art-assistant::admin.hero_status_ready') : __('art-assistant::admin.hero_status_key_missing'))
            : __('art-assistant::admin.hero_status_off');
        $heroHint = $isEnabled
            ? ($hasKey ? __('art-assistant::admin.hero_ready_hint') : __('art-assistant::admin.hero_key_hint'))
            : __('art-assistant::admin.hero_off_hint');
        $conversion = $counts['total'] > 0 ? (int) round($counts['completed'] / $counts['total'] * 100) : 0;
        $maxUploadMb = round(((int) ($settings['max_upload_kb'] ?? 20480)) / 1024, 1);
        $stepLabel = static function ($key): string {
            $key = (string) $key;

            return trans()->has('art-assistant::admin.steps.'.$key)
                ? __('art-assistant::admin.steps.'.$key)
                : $key;
        };
        $stateLabel = static function ($state): string {
            $state = (string) $state;

            return trans()->has('art-assistant::admin.states.'.$state)
                ? __('art-assistant::admin.states.'.$state)
                : $state;
        };
        $artistName = static function ($row): string {
            $display = trim((string) ($row->artist_display_name ?? ''));
            $name = trim((string) ($row->artist_name ?? ''));

            if ($display !== '') {
                return $display;
            }

            return $name !== ''
                ? $name
                : __('art-assistant::admin.unknown_artist').' #'.($row->core_user_id ?? '—');
        };
        $initials = static function (string $name): string {
            $parts = preg_split('/\s+/u', trim($name)) ?: [];
            $first = mb_substr($parts[0] ?? '?', 0, 1);
            $second = mb_substr($parts[1] ?? '', 0, 1);

            return $first.$second;
        };
    @endphp

    <div class="aa-admin">
        <header class="aa-hero">
            <div class="aa-hero__body">
                <span class="aa-hero__eyebrow">{{ __('art-assistant::admin.eyebrow') }}</span>
                <h1>{{ __('art-assistant::admin.settings_title') }}</h1>
                <p>{{ __('art-assistant::admin.subtitle') }}</p>
            </div>
            <div class="aa-hero__aside">
                <span class="aa-status {{ $heroStatus }}"><i aria-hidden="true"></i>{{ $heroLabel }}</span>
                <p class="aa-hero__hint">{{ $heroHint }}</p>
                <div class="aa-hero__actions">
                    <a class="aa-button is-light" href="{{ route('admin.plugins.art-assistant.sessions') }}">
                        {{ __('art-assistant::admin.sessions') }}
                        <span class="aa-count">{{ $counts['total'] }}</span>
                    </a>
                </div>
            </div>
        </header>

        @if (session('status'))
            <div class="aa-notice is-success" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="aa-notice is-error" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="aa-notice is-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <section class="aa-stats" aria-label="{{ __('art-assistant::admin.overview') }}">
            <div class="aa-stat">
                <span class="aa-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 7v10l8 4 8-4V7l-8-4Z"/><path d="M4 7l8 4 8-4M12 11v10"/></svg>
                </span>
                <div class="aa-stat__body">
                    <span>{{ __('art-assistant::admin.total') }}</span>
                    <strong>{{ $counts['total'] }}</strong>
                </div>
            </div>
            <div class="aa-stat">
                <span class="aa-stat__icon is-amber" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <div class="aa-stat__body">
                    <span>{{ __('art-assistant::admin.active') }}</span>
                    <strong>{{ $counts['active'] }}</strong>
                </div>
            </div>
            <div class="aa-stat">
                <span class="aa-stat__icon is-green" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                </span>
                <div class="aa-stat__body">
                    <span>{{ __('art-assistant::admin.completed') }}</span>
                    <strong>{{ $counts['completed'] }}</strong>
                </div>
            </div>
            <div class="aa-stat is-progress">
                <div class="aa-stat__body">
                    <span>{{ __('art-assistant::admin.conversion') }}</span>
                    <strong>{{ $conversion }}<small>%</small></strong>
                    <small class="aa-stat__hint">{{ __('art-assistant::admin.conversion_hint') }}</small>
                    <span class="aa-progress" role="img" aria-label="{{ $conversion }}%"><i style="width: {{ max(2, min(100, $conversion)) }}%"></i></span>
                </div>
            </div>
        </section>

        <div class="aa-layout">
            <form method="POST" action="{{ route('admin.plugins.art-assistant.settings.update') }}" class="aa-panel aa-settings">
                @csrf

                <div class="aa-panel__head">
                    <div>
                        <h2>{{ __('art-assistant::admin.connection') }}</h2>
                        <p>{{ __('art-assistant::admin.connection_hint') }}</p>
                    </div>
                    <span class="aa-panel__badge {{ $isEnabled ? 'is-on' : 'is-off' }}">
                        {{ $isEnabled ? __('art-assistant::admin.status_on') : __('art-assistant::admin.status_off') }}
                    </span>
                </div>

                <div class="aa-toggle-row">
                    <div>
                        <strong>{{ __('art-assistant::admin.enable') }}</strong>
                        <small>{{ __('art-assistant::admin.enable_hint') }}</small>
                    </div>
                    <label class="aa-switch">
                        <input type="checkbox" name="enabled" value="1" @checked($isEnabled)>
                        <span aria-hidden="true"></span>
                        <span class="aa-sr">{{ __('art-assistant::admin.enable') }}</span>
                    </label>
                </div>

                <div class="aa-fields">
                    <label class="aa-field is-full">
                        <span>{{ __('art-assistant::admin.base_url') }}</span>
                        <input class="aa-ltr" type="text" dir="ltr" name="base_url" value="{{ old('base_url', $settings['base_url'] ?? '') }}" placeholder="https://your-ai-gateway.example.com/v1">
                        <small>{{ __('art-assistant::admin.base_url_hint') }}</small>
                    </label>
                    <label class="aa-field">
                        <span>{{ __('art-assistant::admin.model') }}</span>
                        <input class="aa-ltr aa-mono" type="text" dir="ltr" name="model" value="{{ old('model', $settings['model'] ?? '') }}">
                        <small>{{ __('art-assistant::admin.model_hint') }}</small>
                    </label>
                    <label class="aa-field">
                        <span>{{ __('art-assistant::admin.vision_model') }}</span>
                        <input class="aa-ltr aa-mono" type="text" dir="ltr" name="vision_model" value="{{ old('vision_model', $settings['vision_model'] ?? '') }}">
                        <small>{{ __('art-assistant::admin.vision_model_hint') }}</small>
                    </label>
                </div>

                <div class="aa-keybox">
                    <div class="aa-keybox__head">
                        <span>{{ __('art-assistant::admin.api_key') }}</span>
                        <span class="aa-chip {{ $hasKey ? 'is-ok' : 'is-warn' }}">{{ $hasKey ? __('art-assistant::admin.api_key_set') : __('art-assistant::admin.api_key_missing') }}</span>
                    </div>
                    <div class="aa-keybox__row">
                        <input class="aa-ltr" type="password" dir="ltr" name="api_key" value="" autocomplete="new-password" placeholder="{{ $hasKey ? $maskedKey : __('art-assistant::admin.api_key_placeholder') }}">
                        <button type="button" class="aa-reveal" data-aa-reveal
                                data-show="{{ __('art-assistant::admin.show') }}"
                                data-hide="{{ __('art-assistant::admin.hide') }}">{{ __('art-assistant::admin.show') }}</button>
                    </div>
                    <small>{{ __('art-assistant::admin.api_key_hint') }}</small>
                    @if ($hasKey)
                        <label class="aa-check">
                            <input type="checkbox" name="clear_key" value="1">
                            <span>{{ __('art-assistant::admin.clear_key') }}</span>
                        </label>
                    @endif
                </div>

                <div class="aa-panel__head aa-panel__head--inner">
                    <div>
                        <h2>{{ __('art-assistant::admin.generation') }}</h2>
                        <p>{{ __('art-assistant::admin.generation_hint') }}</p>
                    </div>
                </div>

                <div class="aa-fields">
                    <label class="aa-field">
                        <span>{{ __('art-assistant::admin.temperature') }}</span>
                        <span class="aa-range">
                            <input type="range" name="temperature" min="0" max="2" step="0.05" value="{{ old('temperature', $settings['temperature'] ?? 0.3) }}" data-aa-range>
                            <output data-aa-range-output>{{ number_format((float) old('temperature', $settings['temperature'] ?? 0.3), 2) }}</output>
                        </span>
                        <small>{{ __('art-assistant::admin.temperature_hint') }}</small>
                    </label>
                    <label class="aa-field">
                        <span>{{ __('art-assistant::admin.max_tokens') }}</span>
                        <input type="number" min="256" max="65536" name="max_tokens" value="{{ old('max_tokens', $settings['max_tokens'] ?? 8192) }}">
                        <small>{{ __('art-assistant::admin.max_tokens_hint') }}</small>
                    </label>
                </div>

                <div class="aa-panel__head aa-panel__head--inner">
                    <div>
                        <h2>{{ __('art-assistant::admin.image_processing') }}</h2>
                        <p>{{ __('art-assistant::admin.image_processing_hint') }}</p>
                    </div>
                </div>

                <div class="aa-fields">
                    <label class="aa-field">
                        <span>{{ __('art-assistant::admin.max_upload') }}</span>
                        <span class="aa-input-unit">
                            <input type="number" min="1024" max="51200" name="max_upload_kb" value="{{ old('max_upload_kb', $settings['max_upload_kb'] ?? 20480) }}">
                            <span>KB</span>
                        </span>
                        <small>{{ __('art-assistant::admin.max_upload_hint') }} · ≈ {{ $maxUploadMb }} MB</small>
                    </label>
                    <label class="aa-field">
                        <span>{{ __('art-assistant::admin.display_px') }}</span>
                        <span class="aa-input-unit">
                            <input type="number" min="600" max="6000" name="display_max_px" value="{{ old('display_max_px', $settings['display_max_px'] ?? 2000) }}">
                            <span>px</span>
                        </span>
                        <small>{{ __('art-assistant::admin.display_px_hint') }}</small>
                    </label>
                    <label class="aa-field">
                        <span>{{ __('art-assistant::admin.thumb_px') }}</span>
                        <span class="aa-input-unit">
                            <input type="number" min="200" max="2000" name="thumb_max_px" value="{{ old('thumb_max_px', $settings['thumb_max_px'] ?? 600) }}">
                            <span>px</span>
                        </span>
                        <small>{{ __('art-assistant::admin.thumb_px_hint') }}</small>
                    </label>
                </div>

                <footer class="aa-settings__actions">
                    <button type="submit" class="aa-button">{{ __('art-assistant::admin.save') }}</button>
                    <button type="button" class="aa-button is-soft" data-aa-test data-action="{{ route('admin.plugins.art-assistant.test') }}" data-loading="{{ __('art-assistant::admin.testing') }}">{{ __('art-assistant::admin.test') }}</button>
                    <span class="aa-hint">{{ __('art-assistant::admin.test_saved_note') }}</span>
                </footer>
            </form>

            <aside class="aa-side">
                <section class="aa-panel">
                    <div class="aa-panel__head">
                        <div>
                            <h2>{{ __('art-assistant::admin.system_status') }}</h2>
                            <p>{{ __('art-assistant::admin.quick_facts') }}</p>
                        </div>
                    </div>
                    <div class="aa-status-list">
                        <div class="aa-status-row">
                            <span>{{ __('art-assistant::admin.enabled_status') }}</span>
                            <strong class="{{ $isEnabled ? 'is-ok' : 'is-off' }}"><i class="aa-dot"></i>{{ $isEnabled ? __('art-assistant::admin.status_on') : __('art-assistant::admin.status_off') }}</strong>
                        </div>
                        <div class="aa-status-row">
                            <span>{{ __('art-assistant::admin.key_status') }}</span>
                            <strong class="{{ $hasKey ? 'is-ok' : 'is-warn' }}"><i class="aa-dot"></i>{{ $hasKey ? __('art-assistant::admin.api_key_set') : __('art-assistant::admin.api_key_missing') }}</strong>
                        </div>
                        <div class="aa-status-row">
                            <span>{{ __('art-assistant::admin.provider_status') }}</span>
                            <strong class="aa-ltr">{{ parse_url((string) ($settings['base_url'] ?? ''), PHP_URL_HOST) ?: '—' }}</strong>
                        </div>
                        <div class="aa-status-row">
                            <span>{{ __('art-assistant::admin.model_status') }}</span>
                            <strong class="aa-mono">{{ $settings['model'] ?? '—' }}</strong>
                        </div>
                        <div class="aa-status-row">
                            <span>{{ __('art-assistant::admin.vision_status') }}</span>
                            <strong class="aa-mono">{{ $settings['vision_model'] ?? '—' }}</strong>
                        </div>
                    </div>
                </section>

                <section class="aa-panel">
                    <div class="aa-panel__head">
                        <div>
                            <h2>{{ __('art-assistant::admin.quick_links') }}</h2>
                        </div>
                    </div>
                    <div class="aa-link-list">
                        <a class="aa-link-card" href="{{ route('admin.plugins.art-assistant.sessions') }}">
                            <span><strong>{{ __('art-assistant::admin.link_sessions') }}</strong><small>{{ __('art-assistant::admin.link_sessions_hint') }}</small></span>
                            <b aria-hidden="true">←</b>
                        </a>
                        <a class="aa-link-card" href="{{ url('/exhibitions/dashboard') }}">
                            <span><strong>{{ __('art-assistant::admin.link_exhibitions') }}</strong><small>{{ __('art-assistant::admin.link_exhibitions_hint') }}</small></span>
                            <b aria-hidden="true">←</b>
                        </a>
                        @if ($canUseAssistant)
                            <a class="aa-link-card" href="{{ route('assistant.index') }}">
                                <span><strong>{{ __('art-assistant::admin.link_assistant') }}</strong><small>{{ __('art-assistant::admin.link_assistant_hint') }}</small></span>
                                <b aria-hidden="true">←</b>
                            </a>
                        @endif
                    </div>
                </section>

                <section class="aa-panel aa-tip">
                    <strong>{{ __('art-assistant::admin.tips_title') }}</strong>
                    <p>{{ __('art-assistant::admin.tips_body') }}</p>
                </section>
            </aside>
        </div>

        <section class="aa-panel aa-recent">
            <div class="aa-panel__head">
                <div>
                    <h2>{{ __('art-assistant::admin.recent') }}</h2>
                    <p>{{ __('art-assistant::admin.recent_hint') }}</p>
                </div>
                <a class="aa-link" href="{{ route('admin.plugins.art-assistant.sessions') }}">{{ __('art-assistant::admin.view_all') }} <span aria-hidden="true">←</span></a>
            </div>

            @if ($sessions->isEmpty())
                <div class="aa-empty">
                    <strong>{{ __('art-assistant::admin.no_sessions') }}</strong>
                    <span>{{ __('art-assistant::admin.no_sessions_hint') }}</span>
                </div>
            @else
                <div class="aa-table-wrap">
                    <table class="aa-table">
                        <thead>
                            <tr>
                                <th>{{ __('art-assistant::admin.artist') }}</th>
                                <th>{{ __('art-assistant::admin.session') }}</th>
                                <th>{{ __('art-assistant::admin.state') }}</th>
                                <th class="is-hide-sm">{{ __('art-assistant::admin.step') }}</th>
                                <th class="is-hide-sm">{{ __('art-assistant::admin.updated') }}</th>
                                <th><span class="aa-sr">{{ __('art-assistant::admin.open') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sessions as $row)
                                @php($name = $artistName($row))
                                <tr>
                                    <td>
                                        <span class="aa-person">
                                            <span class="aa-avatar" aria-hidden="true">{{ $initials($name) }}</span>
                                            <span class="aa-person__name">{{ $name }}</span>
                                        </span>
                                    </td>
                                    <td><code class="aa-code">{{ mb_substr($row->public_id, 0, 8) }}</code></td>
                                    <td><span class="aa-badge is-{{ $row->state }}">{{ $stateLabel($row->state) }}</span></td>
                                    <td class="is-hide-sm">{{ $stepLabel($row->step_key) }}</td>
                                    <td class="is-hide-sm"><time datetime="{{ $row->updated_at }}">{{ \Illuminate\Support\Carbon::parse($row->updated_at)->diffForHumans() }}</time></td>
                                    <td class="aa-cell-action">
                                        <a class="aa-open" href="{{ route('admin.plugins.art-assistant.sessions.show', $row->public_id) }}" aria-label="{{ __('art-assistant::admin.open') }}">→</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <script>
        (function () {
            var root = document.querySelector('.aa-admin');
            if (!root) return;

            var range = root.querySelector('[data-aa-range]');
            var output = root.querySelector('[data-aa-range-output]');
            if (range && output) {
                var sync = function () { output.textContent = Number(range.value).toFixed(2); };
                range.addEventListener('input', sync);
                sync();
            }

            root.querySelectorAll('[data-aa-reveal]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var input = button.parentElement.querySelector('input');
                    if (!input) return;
                    var showing = input.type === 'text';
                    input.type = showing ? 'password' : 'text';
                    button.textContent = showing ? button.dataset.show : button.dataset.hide;
                });
            });

            var testButton = root.querySelector('[data-aa-test]');
            if (testButton) {
                testButton.addEventListener('click', function () {
                    var form = testButton.form;
                    if (!form) return;
                    testButton.disabled = true;
                    if (testButton.dataset.loading) {
                        testButton.textContent = testButton.dataset.loading;
                    }
                    form.action = testButton.dataset.action;
                    form.submit();
                });
            }
        })();
    </script>
</x-app-layout>
