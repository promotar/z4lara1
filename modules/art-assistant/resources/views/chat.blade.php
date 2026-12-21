@php
    $crop = json_decode((string) $session->crop_box, true) ?: ['x' => 3, 'y' => 3, 'w' => 94, 'h' => 94];
    $requiredFields = (array) config('art-assistant.required', []);
    $fieldLabel = static fn (string $key): string => __('art-assistant::fields.'.$key);
@endphp

<x-frontend-layout>
    <div class="aa-shell" data-session="{{ $session->public_id }}" data-csrf="{{ csrf_token() }}"
         data-url-upload="{{ route('assistant.upload', $session->public_id) }}"
         data-url-crop="{{ route('assistant.crop', $session->public_id) }}"
         data-url-suggest="{{ route('assistant.suggest', $session->public_id) }}"
         data-url-price="{{ route('assistant.price', $session->public_id) }}">
        <header class="aa-head">
            <div>
                <a class="aa-back" href="{{ route('assistant.index') }}">← {{ __('art-assistant::chat.my_sessions') }}</a>
                <h1>{{ __('art-assistant::chat.headline') }}</h1>
                <p>{{ __('art-assistant::chat.step_of', ['current' => $progress['current'], 'total' => $progress['total']]) }}</p>
            </div>
            <div class="aa-progress" aria-label="{{ __('art-assistant::chat.progress') }}">
                <span style="width: {{ $progress['percent'] }}%"></span>
            </div>
        </header>

        @if (session('error'))
            <div class="aa-notice is-error">{{ session('error') }}</div>
        @endif
        @if (session('status'))
            <div class="aa-notice">{{ session('status') }}</div>
        @endif

        <div class="aa-layout">
            <section class="aa-chat" id="aa-chat">
                @foreach ($messages as $message)
                    <div class="aa-msg is-{{ $message->role }}">
                        <div class="aa-msg__bubble">{!! nl2br(e($message->content)) !!}</div>
                    </div>
                @endforeach

                @if ($session->original_path === null)
                    <div class="aa-card">
                        <h2>{{ __('art-assistant::chat.upload_title') }}</h2>
                        <p>{{ __('art-assistant::chat.upload_hint') }}</p>
                        <form id="aa-upload-form" method="POST" action="{{ route('assistant.upload', $session->public_id) }}" enctype="multipart/form-data">
                            @csrf
                            <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
                            <button type="submit" class="aa-button">{{ __('art-assistant::chat.upload_action') }}</button>
                        </form>
                        <p class="aa-hint">{{ __('art-assistant::chat.upload_privacy') }}</p>
                    </div>
                @endif

                @if ($session->original_path !== null && $session->media_public_id === null)
                    <div class="aa-card">
                        <h2>{{ __('art-assistant::chat.crop_title') }}</h2>
                        <p>{{ __('art-assistant::chat.crop_hint') }}</p>

                        <div class="aa-crop-preview">
                            <img id="aa-crop-image" src="{{ $imageUrl }}" alt="">
                        </div>

                        <div class="aa-crop-grid">
                            <label><span>{{ __('art-assistant::chat.crop_x') }}</span><input type="number" id="aa-crop-x" min="0" max="95" step="0.1" value="{{ $crop['x'] ?? 3 }}"></label>
                            <label><span>{{ __('art-assistant::chat.crop_y') }}</span><input type="number" id="aa-crop-y" min="0" max="95" step="0.1" value="{{ $crop['y'] ?? 3 }}"></label>
                            <label><span>{{ __('art-assistant::chat.crop_w') }}</span><input type="number" id="aa-crop-w" min="5" max="100" step="0.1" value="{{ $crop['w'] ?? 94 }}"></label>
                            <label><span>{{ __('art-assistant::chat.crop_h') }}</span><input type="number" id="aa-crop-h" min="5" max="100" step="0.1" value="{{ $crop['h'] ?? 94 }}"></label>
                        </div>

                        <div class="aa-actions">
                            <button type="button" class="aa-button is-ghost" id="aa-crop-btn">{{ __('art-assistant::chat.crop_action') }}</button>
                            <form method="POST" action="{{ route('assistant.confirm', $session->public_id) }}">
                                @csrf
                                <button type="submit" class="aa-button">{{ __('art-assistant::chat.crop_confirm') }}</button>
                            </form>
                        </div>

                        <p class="aa-hint">{{ __('art-assistant::chat.crop_confirm_hint') }}</p>
                    </div>
                @endif

                @if ($session->state === 'completed')
                    <div class="aa-card aa-done">
                        <h2>{{ __('art-assistant::chat.done_title') }}</h2>
                        <p>{{ __('art-assistant::chat.done_body') }}</p>
                        <a class="aa-button" href="{{ url('/exhibitions/dashboard/artworks/'.$session->artwork_public_id) }}">{{ __('art-assistant::chat.open_artwork') }}</a>
                    </div>
                @endif
            </section>

            <aside class="aa-panel">
                @if ($imageUrl)
                    <div class="aa-artwork">
                        <img src="{{ $imageUrl }}" alt="">
                        @if ($session->image_width)
                            <p class="aa-hint">{{ $session->image_width }} × {{ $session->image_height }} px</p>
                        @endif
                    </div>
                @endif

                @if (! empty($analysis))
                    <details class="aa-card aa-analysis">
                        <summary>{{ __('art-assistant::chat.analysis') }}</summary>
                        <dl>
                            @foreach ($analysis as $key => $value)
                                @if (is_scalar($value) && $value !== '')
                                    <dt>{{ $key }}</dt><dd>{{ $value }}</dd>
                                @elseif (is_array($value) && $value !== [])
                                    <dt>{{ $key }}</dt><dd>{{ implode('، ', array_map('strval', $value)) }}</dd>
                                @endif
                            @endforeach
                        </dl>
                    </details>
                @endif

                @if ($session->media_public_id !== null && $session->state === 'active')
                    @if ($stepKey === 'review')
                        <div class="aa-card">
                            <h2>{{ __('art-assistant::chat.review_title') }}</h2>
                            <p>{{ __('art-assistant::chat.review_hint') }}</p>

                            <dl class="aa-review">
                                @foreach ($answers as $key => $value)
                                    @if ($value !== '' && $value !== [] && $value !== null)
                                        <dt>{{ $fieldLabel($key) }}</dt>
                                        <dd>{{ is_array($value) ? implode('، ', array_map('strval', $value)) : $value }}</dd>
                                    @endif
                                @endforeach
                            </dl>

                            @if ($missing !== [])
                                <div class="aa-notice is-error">
                                    {{ __('art-assistant::chat.missing_short') }}
                                    {{ implode('، ', array_map($fieldLabel, $missing)) }}
                                </div>
                            @endif

                            <form method="POST" action="{{ route('assistant.submit', $session->public_id) }}">
                                @csrf
                                <div class="aa-actions">
                                    <button type="submit" class="aa-button" @disabled($missing !== [])>{{ __('art-assistant::chat.submit') }}</button>
                                    <button type="submit" formaction="{{ route('assistant.back', $session->public_id) }}" formnovalidate class="aa-button is-ghost">{{ __('art-assistant::chat.previous') }}</button>
                                </div>
                            </form>
                            <p class="aa-hint">{{ __('art-assistant::chat.submit_hint') }}</p>
                        </div>
                    @else
                        <div class="aa-card">
                            <h2>{{ __($step['question'] ?? 'art-assistant::chat.q_review') }}</h2>

                            <form method="POST" action="{{ route('assistant.step', $session->public_id) }}" class="aa-form" enctype="multipart/form-data">
                                @csrf
                                @foreach (($step['fields'] ?? []) as $field)
                                    @include('art-assistant::partials.fields', ['field' => $field])
                                @endforeach

                                @if ($stepKey === 'availability')
                                    <div class="aa-price-hint">
                                        <button type="button" class="aa-mini" id="aa-price-btn">{{ __('art-assistant::chat.price_hint') }}</button>
                                        <div id="aa-price-result" class="aa-hint">
                                            @if (! empty($priceHint['min']))
                                                {{ __('art-assistant::chat.price_range', ['min' => $priceHint['min'], 'max' => $priceHint['max'], 'currency' => $priceHint['currency'] ?? 'JOD']) }}
                                            @endif
                                        </div>
                                    </div>
                                @endif

                                <div class="aa-actions">
                                    <button type="submit" class="aa-button">{{ __('art-assistant::chat.next') }}</button>
                                    <button type="submit" formaction="{{ route('assistant.back', $session->public_id) }}" formnovalidate class="aa-button is-ghost">{{ __('art-assistant::chat.previous') }}</button>
                                </div>
                            </form>
                        </div>
                    @endif
                @endif
            </aside>
        </div>
    </div>
</x-frontend-layout>
