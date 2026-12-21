<x-app-layout>
    <div class="chat-admin">
        <header class="chat-admin__head">
            <div>
                <span class="chat-admin__eyebrow">{{ __('chat::admin.title') }}</span>
                <h1>{{ __('chat::admin.title') }}</h1>
                <p>{{ __('chat::admin.subtitle') }}</p>
            </div>
        </header>

        @if (session('status'))
            <div class="chat-admin__notice is-success">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="chat-admin__notice is-error">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="chat-admin__notice is-error">{{ $errors->first() }}</div>
        @endif

        <div class="chat-admin__note">{{ __('chat::admin.guest_note') }}</div>

        <form method="POST" action="{{ route('admin.plugins.chat.update') }}" class="chat-admin__form">
            @csrf

            <section class="chat-admin__section">
                <h2>{{ __('chat::admin.title') }}</h2>
                <div class="chat-admin__grid">
                    <label>
                        <span>{{ __('chat::admin.enabled') }}</span>
                        <select name="enabled">
                            <option value="1" @selected(! empty($settings['enabled']))>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected(empty($settings['enabled']))>{{ __('chat::admin.no') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.chat_name') }}</span>
                        <input type="text" name="chat_name" maxlength="120" value="{{ $settings['chat_name'] ?? '' }}" placeholder="{{ __('chat::front.title') }}">
                        <small>{{ __('chat::admin.chat_name_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.accent') }}</span>
                        <input type="color" name="accent_color" value="{{ $settings['accent_color'] ?? '#7c1d1d' }}">
                    </label>
                    <label>
                        <span>{{ __('chat::admin.position') }}</span>
                        <select name="position">
                            <option value="right" @selected(($settings['position'] ?? 'right') === 'right')>{{ __('chat::admin.right') }}</option>
                            <option value="left" @selected(($settings['position'] ?? '') === 'left')>{{ __('chat::admin.left') }}</option>
                        </select>
                    </label>
                </div>
                <label>
                    <span>{{ __('chat::admin.welcome') }}</span>
                    <textarea name="welcome_message" maxlength="2000" style="min-height:90px;">{{ $settings['welcome_message'] ?? '' }}</textarea>
                    <small>{{ __('chat::admin.welcome_hint') }}</small>
                </label>
                <label>
                    <span>{{ __('chat::admin.placeholder') }}</span>
                    <input type="text" name="placeholder" maxlength="160" value="{{ $settings['placeholder'] ?? '' }}" placeholder="{{ __('chat::front.placeholder') }}">
                    <small>{{ __('chat::admin.placeholder_hint') }}</small>
                </label>
            </section>

            <section class="chat-admin__section">
                <h2>{{ __('chat::admin.api') }}</h2>
                <div class="chat-admin__grid">
                    <label>
                        <span>{{ __('chat::admin.base_url') }}</span>
                        <input type="text" dir="ltr" name="base_url" maxlength="255" value="{{ $settings['base_url'] ?? '' }}" placeholder="https://your-api-host/v1">
                        <small>{{ __('chat::admin.base_url_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.api_key') }}</span>
                        <input type="password" dir="ltr" name="api_key" maxlength="500" value="" placeholder="{{ $maskedKey ?? 'sk-...' }}" autocomplete="new-password">
                        <small>{{ __('chat::admin.api_key_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.model') }}</span>
                        <input type="text" dir="ltr" name="model" maxlength="160" value="{{ $settings['model'] ?? '' }}" placeholder="z4flash">
                        <small>{{ __('chat::admin.model_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.reasoning') }}</span>
                        <select name="reasoning_effort">
                            <option value="" @selected(($settings['reasoning_effort'] ?? '') === '')>{{ __('chat::admin.reasoning_default') }}</option>
                            @foreach (['none', 'low', 'medium', 'high'] as $effort)
                                <option value="{{ $effort }}" @selected(($settings['reasoning_effort'] ?? '') === $effort)>{{ $effort }}</option>
                            @endforeach
                        </select>
                        <small>{{ __('chat::admin.reasoning_hint') }}</small>
                    </label>
                </div>
                @if ($maskedKey)
                    <label class="chat-admin__check">
                        <input type="checkbox" name="clear_key" value="1">
                        <span>{{ __('chat::admin.clear_key') }}</span>
                    </label>
                @endif
            </section>

            <section class="chat-admin__section">
                <h2>{{ __('chat::admin.tokens') }}</h2>
                <div class="chat-admin__grid">
                    <label>
                        <span>{{ __('chat::admin.max_tokens') }}</span>
                        <input type="number" name="max_tokens_per_reply" min="32" max="8192" value="{{ (int) ($settings['max_tokens_per_reply'] ?? 512) }}">
                        <small>{{ __('chat::admin.max_tokens_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.session_limit') }}</span>
                        <input type="number" name="session_token_limit" min="0" max="1000000" value="{{ (int) ($settings['session_token_limit'] ?? 20000) }}">
                        <small>{{ __('chat::admin.session_limit_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.temperature') }}</span>
                        <input type="number" step="0.05" min="0" max="2" name="temperature" value="{{ $settings['temperature'] ?? 0.7 }}">
                    </label>
                    <label>
                        <span>{{ __('chat::admin.history') }}</span>
                        <input type="number" name="max_history" min="0" max="50" value="{{ (int) ($settings['max_history'] ?? 12) }}">
                        <small>{{ __('chat::admin.history_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.input_chars') }}</span>
                        <input type="number" name="max_input_chars" min="200" max="20000" value="{{ (int) ($settings['max_input_chars'] ?? 2000) }}">
                    </label>
                    <label>
                        <span>{{ __('chat::admin.rate_limit') }}</span>
                        <input type="number" name="rate_limit" min="1" max="300" value="{{ (int) ($settings['rate_limit'] ?? 20) }}">
                    </label>
                </div>
                <label>
                    <span>{{ __('chat::admin.system_prompt') }}</span>
                    <textarea name="system_prompt" maxlength="5000" style="min-height:130px;">{{ $settings['system_prompt'] ?? '' }}</textarea>
                    <small>{{ __('chat::admin.system_prompt_hint') }}</small>
                </label>
            </section>

            <section class="chat-admin__section">
                <h2>{{ __('chat::admin.sources_settings') }}</h2>
                <div class="chat-admin__grid">
                    <label>
                        <span>{{ __('chat::admin.sources_enabled') }}</span>
                        <select name="sources_enabled">
                            <option value="1" @selected(! empty($settings['sources_enabled']))>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected(empty($settings['sources_enabled']))>{{ __('chat::admin.no') }}</option>
                        </select>
                        <small>{{ __('chat::admin.sources_enabled_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.embedding_model') }}</span>
                        <input type="text" dir="ltr" name="embedding_model" maxlength="160" value="{{ $settings['embedding_model'] ?? '' }}" placeholder="ollama/bge-m3">
                        <small>{{ __('chat::admin.embedding_model_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.embedding_base') }}</span>
                        <input type="text" dir="ltr" name="embedding_base_url" maxlength="255" value="{{ $settings['embedding_base_url'] ?? '' }}" placeholder="https://your-embedding-host/v1">
                        <small>{{ __('chat::admin.embedding_base_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.embedding_key') }}</span>
                        <input type="password" dir="ltr" name="embedding_api_key" maxlength="500" value="" placeholder="{{ $maskedEmbeddingKey ?? 'sk-...' }}" autocomplete="new-password">
                        <small>{{ __('chat::admin.embedding_key_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.vector_url') }}</span>
                        <input type="text" dir="ltr" name="vector_bridge_url" maxlength="255" value="{{ $settings['vector_bridge_url'] ?? '' }}" placeholder="https://your-vector-bridge">
                        <small>{{ __('chat::admin.vector_url_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.vector_token') }}</span>
                        <input type="password" dir="ltr" name="vector_bridge_token" maxlength="500" value="" placeholder="{{ $maskedVectorToken ?? '...' }}" autocomplete="new-password">
                        <small>{{ __('chat::admin.vector_token_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.sync_blog') }}</span>
                        <select name="sync_blog">
                            <option value="1" @selected(! empty($settings['sync_blog']))>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected(empty($settings['sync_blog']))>{{ __('chat::admin.no') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.sync_courses') }}</span>
                        <select name="sync_courses">
                            <option value="1" @selected(! empty($settings['sync_courses']))>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected(empty($settings['sync_courses']))>{{ __('chat::admin.no') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.sync_pages') }}</span>
                        <select name="sync_pages">
                            <option value="1" @selected(! empty($settings['sync_pages']))>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected(empty($settings['sync_pages']))>{{ __('chat::admin.no') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.sync_products') }}</span>
                        <select name="sync_products">
                            <option value="1" @selected(! empty($settings['sync_products']))>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected(empty($settings['sync_products']))>{{ __('chat::admin.no') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.sync_artworks') }}</span>
                        <select name="sync_artworks">
                            <option value="1" @selected(! empty($settings['sync_artworks']))>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected(empty($settings['sync_artworks']))>{{ __('chat::admin.no') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.top_k') }}</span>
                        <input type="number" name="retrieval_top_k" min="1" max="20" value="{{ (int) ($settings['retrieval_top_k'] ?? 6) }}">
                        <small>{{ __('chat::admin.top_k_hint') }}</small>
                    </label>
                    <label>
                        <span>{{ __('chat::admin.min_similarity') }}</span>
                        <input type="number" step="0.01" min="0" max="1" name="min_similarity" value="{{ $settings['min_similarity'] ?? 0.2 }}">
                        <small>{{ __('chat::admin.min_similarity_hint') }}</small>
                    </label>
                </div>
                <div class="chat-admin__grid">
                    <label>
                        <span>{{ __('chat::admin.tool_mode') }}</span>
                        <select name="tool_mode">
                            <option value="1" @selected(! empty($settings['tool_mode']))>{{ __('chat::admin.yes') }}</option>
                            <option value="0" @selected(empty($settings['tool_mode']))>{{ __('chat::admin.no') }}</option>
                        </select>
                        <small>{{ __('chat::admin.tool_mode_hint') }}</small>
                    </label>
                </div>
                <label>
                    <span>{{ __('chat::admin.planner_prompt') }}</span>
                    <textarea name="planner_prompt" maxlength="5000" style="min-height:140px;">{{ $settings['planner_prompt'] ?? '' }}</textarea>
                    <small>{{ __('chat::admin.planner_prompt_hint') }}</small>
                </label>
                <details class="chat-admin__defaults">
                    <summary>{{ __('chat::admin.default_prompt') }}</summary>
                    <pre>{{ config('chat.planner_prompt') }}</pre>
                </details>
                <label>
                    <span>{{ __('chat::admin.agent_prompt') }}</span>
                    <textarea name="agent_prompt" maxlength="5000" style="min-height:110px;">{{ $settings['agent_prompt'] ?? '' }}</textarea>
                    <small>{{ __('chat::admin.agent_prompt_hint') }}</small>
                </label>
                @if ($maskedEmbeddingKey)
                    <label class="chat-admin__check">
                        <input type="checkbox" name="clear_embedding_key" value="1">
                        <span>{{ __('chat::admin.clear_embedding_key') }}</span>
                    </label>
                @endif
                @if ($maskedVectorToken)
                    <label class="chat-admin__check">
                        <input type="checkbox" name="clear_vector_token" value="1">
                        <span>{{ __('chat::admin.clear_vector_token') }}</span>
                    </label>
                @endif
                <div class="chat-admin__note">
                    {{ __('chat::admin.sync_last') }}: {{ $lastSync ?: '—' }}
                    @if ($syncError)
                        <div style="margin-top:6px;color:#991b1b;">{{ $syncError }}</div>
                    @endif
                </div>
                <div class="chat-admin__actions">
                    <a class="chat-admin__button is-ghost" href="{{ route('admin.plugins.chat.sources.index') }}">{{ __('chat::admin.manage_sources') }}</a>
                    <span class="chat-admin__muted">{{ __('chat::admin.sources_count', ['count' => $sourcesCount]) }}</span>
                </div>
            </section>

            <div class="chat-admin__actions">
                <button type="submit" class="chat-admin__button">{{ __('chat::admin.save') }}</button>
            </div>
        </form>

        <form method="POST" action="{{ route('admin.plugins.chat.test') }}" class="chat-admin__actions">
            @csrf
            <button type="submit" class="chat-admin__button is-ghost">{{ __('chat::admin.test') }}</button>
        </form>

        <form method="POST" action="{{ route('admin.plugins.chat.sync-content') }}" class="chat-admin__actions">
            @csrf
            <select name="only">
                <option value="all">{{ __('chat::admin.sync_all') }}</option>
                <option value="blog">{{ __('chat::admin.sync_only_blog') }}</option>
                <option value="lms">{{ __('chat::admin.sync_only_lms') }}</option>
                <option value="pages">{{ __('chat::admin.sync_only_pages') }}</option>
                <option value="products">{{ __('chat::admin.sync_only_products') }}</option>
                <option value="artworks">{{ __('chat::admin.sync_only_artworks') }}</option>
            </select>
            <button type="submit" class="chat-admin__button">{{ __('chat::admin.sync_now') }}</button>
        </form>
    </div>
</x-app-layout>
