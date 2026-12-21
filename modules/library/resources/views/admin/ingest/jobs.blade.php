<x-app-layout>
    <div class="library-admin">
        <header class="library-admin__head">
            <div>
                <span class="library-eyebrow">{{ __('library::admin.title') }}</span>
                <h1>{{ __('library::admin.ingest_jobs') }}</h1>
            </div>
            <div class="library-actions">
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.ingest.index') }}">{{ __('library::admin.ingest_settings') }}</a>
                <a class="library-button is-ghost" href="{{ route('admin.plugins.library.index') }}">{{ __('library::admin.back') }}</a>
            </div>
        </header>

        <nav class="library-actions" style="margin-bottom:14px;">
            @foreach (['' => 'all', 'queued' => 'queued', 'processing' => 'processing', 'done' => 'done', 'failed' => 'failed'] as $value => $label)
                <a class="library-button {{ $status === $value ? '' : 'is-ghost' }}"
                   href="{{ route('admin.plugins.library.ingest.jobs', $value === '' ? [] : ['status' => $value]) }}">
                    {{ __('library::admin.ingest_filter_'.$label) }}
                </a>
            @endforeach
        </nav>

        @if ($jobs->isEmpty())
            <div class="library-empty">{{ __('library::admin.ingest_no_jobs') }}</div>
        @else
            <table class="library-table">
                <thead>
                    <tr>
                        <th>{{ __('library::admin.ingest_job') }}</th>
                        <th>{{ __('library::admin.ingest_video') }}</th>
                        <th>{{ __('library::admin.ingest_status') }}</th>
                        <th>{{ __('library::admin.ingest_stage') }}</th>
                        <th>{{ __('library::admin.ingest_attempts') }}</th>
                        <th>{{ __('library::admin.ingest_updated') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jobs as $job)
                        <tr>
                            <td><a href="{{ route('admin.plugins.library.ingest.jobs.show', $job->public_id) }}">{{ $job->public_id }}</a></td>
                            <td><code dir="ltr">{{ $job->video_uuid }}</code></td>
                            <td><span class="library-chip is-{{ $job->status }}">{{ __('library::admin.ingest_status_'.$job->status) }}</span></td>
                            <td>{{ $job->stage }}</td>
                            <td>{{ (int) $job->attempts }}</td>
                            <td>{{ $job->updated_at }}</td>
                            <td>
                                @if ($job->status === 'failed')
                                    <form method="POST" action="{{ route('admin.plugins.library.ingest.jobs.retry', $job->public_id) }}">
                                        @csrf
                                        <button type="submit" class="library-button is-ghost">{{ __('library::admin.ingest_retry') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div style="margin-top:18px;">{{ $jobs->links() }}</div>
        @endif
    </div>
</x-app-layout>
