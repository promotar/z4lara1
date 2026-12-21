<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ $job->public_id }}</span>
                <h1>{{ __('library::admin.ingest_job') }} · <span class="library-chip is-{{ $job->status }}">{{ __('library::admin.ingest_status_'.$job->status) }}</span></h1>
                <p><code dir="ltr">{{ $job->video_uuid }}</code></p>
            </div>
            <div class="library-actions">
                @if ($lesson)
                    <a class="library-button is-ghost" href="{{ route('admin.plugins.library.lessons.edit', $lesson->public_id) }}">{{ __('library::admin.edit_lesson') }}</a>
                    <a class="library-button is-ghost" href="{{ route('library.lesson', ['book' => $book->slug, 'chapter' => $chapter->slug, 'lesson' => $lesson->slug]) }}" target="_blank" rel="noopener">{{ __('library::admin.preview') }}</a>
                @endif
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.ingest.jobs') }}">{{ __('library::admin.back') }}</a>
            </div>
        </header>

        @if (session('status'))
            <div class="library-notice">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="library-notice is-error">{{ session('error') }}</div>
        @endif
        @if ($job->error)
            <div class="library-notice is-error">{{ $job->error }}</div>
        @endif

        <div class="library-grid" style="margin-bottom:18px;">
            <div class="library-card"><span class="library-eyebrow">{{ __('library::admin.ingest_stage') }}</span><strong>{{ $job->stage }}</strong></div>
            <div class="library-card"><span class="library-eyebrow">{{ __('library::admin.ingest_attempts') }}</span><strong>{{ (int) $job->attempts }}</strong></div>
            <div class="library-card"><span class="library-eyebrow">{{ __('library::admin.ingest_started') }}</span><strong>{{ $job->started_at ?? '—' }}</strong></div>
            <div class="library-card"><span class="library-eyebrow">{{ __('library::admin.ingest_finished') }}</span><strong>{{ $job->finished_at ?? '—' }}</strong></div>
        </div>

        @if ($book || $chapter || $lesson)
            <section class="library-section">
                <h2>{{ __('library::admin.ingest_destination') }}</h2>
                <ul class="library-list">
                    @if ($book)<li>{{ __('library::admin.book') }}: <strong>{{ $book->title }}</strong> (<code dir="ltr">{{ $book->slug }}</code>)</li>@endif
                    @if ($chapter)<li>{{ __('library::admin.chapter') }}: <strong>{{ $chapter->title }}</strong></li>@endif
                    @if ($lesson)<li>{{ __('library::admin.lesson') }}: <strong>{{ $lesson->title }}</strong> (<code dir="ltr">{{ $lesson->slug }}</code>)</li>@endif
                </ul>
            </section>
        @endif

        @if ($metadata)
            <section class="library-section">
                <h2>{{ __('library::admin.ingest_metadata') }}</h2>
                <pre class="library-docs">{{ json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
            </section>
        @endif

        @if ($payload)
            <section class="library-section">
                <h2>{{ __('library::admin.ingest_payload') }}</h2>
                <pre class="library-docs">{{ json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
            </section>
        @endif

        <section class="library-section">
            <h2>{{ __('library::admin.ingest_texts') }}</h2>
            <details><summary>{{ __('library::admin.ingest_source_text') }}</summary><pre class="library-docs">{{ $job->source_text }}</pre></details>
            <details><summary>{{ __('library::admin.ingest_corrected_text') }}</summary><pre class="library-docs">{{ $job->corrected_text }}</pre></details>
            <details><summary>{{ __('library::admin.ingest_rewritten_html') }}</summary><pre class="library-docs">{{ $job->rewritten_html }}</pre></details>
        </section>

        @if ($job->status !== 'processing')
            <div class="library-actions" style="margin-top:18px;">
                <form method="POST" action="{{ route('admin.plugins.library.ingest.jobs.retry', $job->public_id) }}">
                    @csrf
                    <button type="submit" class="library-button">{{ __('library::admin.ingest_retry') }}</button>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
