<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ __('library::admin.title') }}</span>
                <h1>{{ __('library::admin.ingest_title') }}</h1>
                <p>{{ __('library::admin.ingest_subtitle') }}</p>
            </div>
            <div class="library-actions">
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.ingest.jobs') }}">{{ __('library::admin.ingest_jobs') }}</a>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.index') }}">{{ __('library::admin.back') }}</a>
            </div>
        </header>

        @if (session('status'))
            <div class="library-notice">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="library-notice is-error">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="library-notice is-error">{{ $errors->first() }}</div>
        @endif

        <div class="library-grid" style="margin-bottom:18px;">
            <div class="library-card"><span class="library-eyebrow">{{ __('library::admin.ingest_queued') }}</span><strong>{{ $queued }}</strong></div>
            <div class="library-card"><span class="library-eyebrow">{{ __('library::admin.ingest_failed') }}</span><strong>{{ $failed }}</strong></div>
            <div class="library-card"><span class="library-eyebrow">{{ __('library::admin.ingest_chunks') }}</span><strong>{{ $chunks }} / {{ $embedded }}</strong></div>
            <div class="library-card">
                <span class="library-eyebrow">{{ __('library::admin.ingest_vector') }}</span>
                <strong>{{ $vectorHealth['ok'] ? __('library::admin.ingest_ok') : __('library::admin.ingest_offline') }}</strong>
                <small>{{ $vectorHealth['message'] }}</small>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.plugins.library.ingest.update') }}" class="library-form">
            @csrf

            <fieldset>
                <legend>{{ __('library::admin.ingest_general') }}</legend>
                <div class="library-grid">
                    <label><span>{{ __('library::admin.ingest_enabled') }}</span>
                        <select name="enabled">
                            <option value="1" @selected(! empty($ingest['enabled']))>{{ __('library::admin.yes') }}</option>
                            <option value="0" @selected(empty($ingest['enabled']))>{{ __('library::admin.no') }}</option>
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.ingest_publish_status') }}</span>
                        <select name="publish_status">
                            <option value="draft" @selected(($ingest['publish_status'] ?? 'draft') === 'draft')>{{ __('library::admin.draft') }}</option>
                            <option value="published" @selected(($ingest['publish_status'] ?? '') === 'published')>{{ __('library::admin.published') }}</option>
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.ingest_auto_book') }}</span>
                        <select name="auto_create_book">
                            <option value="1" @selected(! empty($ingest['auto_create_book']))>{{ __('library::admin.yes') }}</option>
                            <option value="0" @selected(empty($ingest['auto_create_book']))>{{ __('library::admin.no') }}</option>
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.ingest_auto_chapter') }}</span>
                        <select name="auto_create_chapter">
                            <option value="1" @selected(! empty($ingest['auto_create_chapter']))>{{ __('library::admin.yes') }}</option>
                            <option value="0" @selected(empty($ingest['auto_create_chapter']))>{{ __('library::admin.no') }}</option>
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.ingest_default_book') }}</span>
                        <select name="default_book_slug">
                            <option value="">{{ __('library::admin.ingest_none') }}</option>
                            @foreach ($books as $book)
                                <option value="{{ $book->slug }}" @selected(($ingest['default_book_slug'] ?? '') === $book->slug)>{{ $book->title }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.ingest_max_chars') }}</span>
                        <input type="number" name="max_text_chars" min="1000" max="1000000" value="{{ (int) ($ingest['max_text_chars'] ?? 200000) }}">
                    </label>
                </div>
                <label><span>{{ __('library::admin.ingest_allowed_hosts') }}</span>
                    <textarea name="allowed_hosts" style="min-height:80px;">{{ $ingest['allowed_hosts'] ?? '' }}</textarea>
                    <small>{{ __('library::admin.ingest_allowed_hosts_hint') }}</small>
                </label>
            </fieldset>

            <fieldset>
                <legend>{{ __('library::admin.ingest_vector') }}</legend>
                <div class="library-grid">
                    <label><span>{{ __('library::admin.ingest_vector_driver') }}</span>
                        <select name="vector_driver">
                            <option value="bridge" @selected(($ingest['vector_driver'] ?? '') === 'bridge')>bridge (HTTP)</option>
                            <option value="none" @selected(($ingest['vector_driver'] ?? '') === 'none')>none</option>
                        </select>
                    </label>
                    <label><span>{{ __('library::admin.ingest_vector_url') }}</span>
                        <input type="text" name="vector_bridge_url" dir="ltr" value="{{ $ingest['vector_bridge_url'] ?? '' }}" placeholder="https://your-vector-bridge.example.com">
                    </label>
                    <label><span>{{ __('library::admin.ingest_vector_token') }}</span>
                        <input type="password" name="vector_bridge_token" dir="ltr" value="" placeholder="{{ $maskedToken ?? __('library::admin.ingest_token_empty') }}">
                    </label>
                    <label><span>{{ __('library::admin.ingest_collection') }}</span>
                        <input type="text" name="vector_collection" dir="ltr" value="{{ $ingest['vector_collection'] ?? 'library' }}">
                    </label>
                    <label><span>{{ __('library::admin.ingest_embedding_model') }}</span>
                        <input type="text" name="embedding_model" dir="ltr" value="{{ $ingest['embedding_model'] ?? 'ollama/bge-m3' }}">
                    </label>
                    <label><span>{{ __('library::admin.ingest_embedding_dims') }}</span>
                        <input type="number" name="embedding_dims" min="64" max="4096" value="{{ (int) ($ingest['embedding_dims'] ?? 1024) }}">
                    </label>
                </div>
            </fieldset>

            @foreach ($stages as $stage => $config)
                <fieldset>
                    <legend>{{ __('library::admin.stage_'.$stage) }}</legend>
                    <div class="library-grid">
                        <label><span>{{ __('library::admin.stage_base_url') }}</span>
                            <input type="text" dir="ltr" name="stages[{{ $stage }}][base_url]" value="{{ $config['base_url'] ?? '' }}">
                        </label>
                        <label><span>{{ __('library::admin.stage_model') }}</span>
                            <input type="text" dir="ltr" name="stages[{{ $stage }}][model]" value="{{ $config['model'] ?? '' }}">
                        </label>
                        <label><span>{{ __('library::admin.stage_key') }}</span>
                            <input type="password" dir="ltr" name="stages[{{ $stage }}][api_key]" value="" placeholder="{{ $maskedKeys[$stage] ?? __('library::admin.ingest_token_empty') }}">
                        </label>
                        <label><span>{{ __('library::admin.stage_temperature') }}</span>
                            <input type="number" step="0.1" min="0" max="2" name="stages[{{ $stage }}][temperature]" value="{{ $config['options']['temperature'] ?? '' }}">
                        </label>
                        <label><span>{{ __('library::admin.stage_max_tokens') }}</span>
                            <input type="number" min="64" max="32768" name="stages[{{ $stage }}][max_tokens]" value="{{ $config['options']['max_tokens'] ?? '' }}">
                        </label>
                        <label><span>{{ __('library::admin.stage_timeout') }}</span>
                            <input type="number" min="10" max="3600" name="stages[{{ $stage }}][timeout]" value="{{ $config['options']['timeout'] ?? '' }}">
                        </label>
                        <label><span>{{ __('library::admin.stage_reasoning') }}</span>
                            <select name="stages[{{ $stage }}][reasoning_effort]">
                                <option value="">{{ __('library::admin.stage_reasoning_default') }}</option>
                                @foreach (['none', 'low', 'medium', 'high'] as $effort)
                                    <option value="{{ $effort }}" @selected(($config['options']['reasoning_effort'] ?? '') === $effort)>{{ $effort }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label style="display:flex;gap:8px;align-items:center;">
                        <input type="checkbox" name="stages[{{ $stage }}][is_active]" value="1" @checked(! empty($config['is_active']))>
                        <span>{{ __('library::admin.stage_active') }}</span>
                    </label>
                </fieldset>
            @endforeach

            <div class="library-actions">
                <button type="submit" class="library-button">{{ __('library::admin.save') }}</button>
            </div>
        </form>

        <div class="library-actions" style="margin-top:18px;">
            @foreach (array_keys($stages) as $stage)
                <form method="POST" action="{{ route('admin.plugins.library.ingest.test') }}">
                    @csrf
                    <input type="hidden" name="stage" value="{{ $stage }}">
                    <button type="submit" class="library-button is-ghost">{{ __('library::admin.stage_test', ['stage' => __('library::admin.stage_'.$stage)]) }}</button>
                </form>
            @endforeach
            <form method="POST" action="{{ route('admin.plugins.library.ingest.vector') }}">
                @csrf
                <button type="submit" class="library-button is-ghost">{{ __('library::admin.ingest_test_vector') }}</button>
            </form>
            <form method="POST" action="{{ route('admin.plugins.library.ingest.run') }}">
                @csrf
                <button type="submit" class="library-button is-ghost">{{ __('library::admin.ingest_run') }}</button>
            </form>
            <form method="POST" action="{{ route('admin.plugins.library.ingest.index-all') }}">
                @csrf
                <button type="submit" class="library-button is-ghost">{{ __('library::admin.ingest_index_all') }}</button>
            </form>
            <form method="POST" action="{{ route('admin.plugins.library.ingest.rearchive') }}">
                @csrf
                <button type="submit" class="library-button is-ghost">{{ __('library::admin.ingest_rearchive') }}</button>
            </form>
            <form method="POST" action="{{ route('admin.plugins.library.ingest.normalize-order') }}">
                @csrf
                <button type="submit" class="library-button is-ghost">{{ __('library::admin.ingest_normalize_order') }}</button>
            </form>
        </div>

        <section class="library-section" style="margin-top:24px;">
            <h2>{{ __('library::admin.ingest_recent') }}</h2>
            @if ($recentJobs->isEmpty())
                <div class="library-empty">{{ __('library::admin.ingest_no_jobs') }}</div>
            @else
                <table class="library-table">
                    <thead>
                        <tr>
                            <th>{{ __('library::admin.ingest_job') }}</th>
                            <th>{{ __('library::admin.ingest_video') }}</th>
                            <th>{{ __('library::admin.ingest_status') }}</th>
                            <th>{{ __('library::admin.ingest_updated') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentJobs as $job)
                            <tr>
                                <td><a href="{{ route('admin.plugins.library.ingest.jobs.show', $job->public_id) }}">{{ $job->public_id }}</a></td>
                                <td><code dir="ltr">{{ $job->video_uuid }}</code></td>
                                <td><span class="library-chip is-{{ $job->status }}">{{ __('library::admin.ingest_status_'.$job->status) }}</span></td>
                                <td>{{ $job->updated_at }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-app-layout>
