<x-app-layout>
    <div class="chat-admin">
        <header class="chat-admin__head">
            <div>
                <span class="chat-admin__eyebrow">{{ __('chat::admin.title') }}</span>
                <h1>{{ __('chat::admin.sources_title') }}</h1>
                <p>{{ __('chat::admin.sources_subtitle') }}</p>
            </div>
            <div class="chat-admin__actions">
                <a class="chat-admin__button is-ghost" href="{{ route('admin.plugins.chat.index') }}">{{ __('chat::admin.back') }}</a>
                <a class="chat-admin__button" href="{{ route('admin.plugins.chat.sources.create') }}">{{ __('chat::admin.add_source') }}</a>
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

        <div class="chat-admin__note">
            {{ __('chat::admin.sync_last') }}: {{ $lastSync ?: '—' }}
            @if ($syncError)
                <div style="margin-top:6px;color:#991b1b;">{{ $syncError }}</div>
            @endif
        </div>

        <div class="chat-admin__actions" style="margin-bottom:14px;">
            <form method="POST" action="{{ route('admin.plugins.chat.sources.reindex') }}">
                @csrf
                <button type="submit" class="chat-admin__button is-ghost">{{ __('chat::admin.reindex_all') }}</button>
            </form>
            <form method="POST" action="{{ route('admin.plugins.chat.sync-content') }}">
                @csrf
                <input type="hidden" name="only" value="all">
                <button type="submit" class="chat-admin__button">{{ __('chat::admin.sync_now') }}</button>
            </form>
        </div>

        @if ($sources->isEmpty())
            <div class="chat-admin__note">{{ __('chat::admin.no_sources') }}</div>
        @else
            <table class="chat-admin__table">
                <thead>
                    <tr>
                        <th>{{ __('chat::admin.source_title') }}</th>
                        <th>{{ __('chat::admin.origin') }}</th>
                        <th>{{ __('chat::admin.source_type') }}</th>
                        <th>{{ __('chat::admin.status') }}</th>
                        <th>{{ __('chat::admin.chunks') }}</th>
                        <th>{{ __('chat::admin.enabled') }}</th>
                        <th>{{ __('chat::admin.updated') }}</th>
                        <th>{{ __('chat::admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sources as $source)
                        <tr>
                            <td>
                                <strong>{{ $source->title }}</strong>
                                @if ($source->url)
                                    <div><small dir="ltr">{{ \Illuminate\Support\Str::limit($source->url, 60) }}</small></div>
                                @endif
                                @if ($source->error)
                                    <div><small style="color:#991b1b;">{{ \Illuminate\Support\Str::limit($source->error, 120) }}</small></div>
                                @endif
                            </td>
                            <td>{{ __('chat::admin.origin_'.($source->origin ?: 'manual')) }}</td>
                            <td>{{ __('chat::admin.type_'.$source->type) }}</td>
                            <td>
                                <span class="chat-admin__chip is-{{ $source->status === 'ready' ? 'ready' : 'error' }}">
                                    {{ $source->status === 'ready' ? __('chat::admin.status_ready') : __('chat::admin.status_error') }}
                                </span>
                            </td>
                            <td>{{ (int) ($chunkCounts[$source->id] ?? 0) }}</td>
                            <td>
                                <span class="chat-admin__chip is-{{ $source->enabled ? 'ready' : 'off' }}">
                                    {{ $source->enabled ? __('chat::admin.yes') : __('chat::admin.no') }}
                                </span>
                            </td>
                            <td>{{ $source->updated_at }}</td>
                            <td>
                                <div class="chat-admin__actions">
                                    <a class="chat-admin__button is-ghost" href="{{ route('admin.plugins.chat.sources.edit', $source->id) }}">{{ __('chat::admin.edit') }}</a>
                                    @if ($source->type === 'url')
                                        <form method="POST" action="{{ route('admin.plugins.chat.sources.refetch', $source->id) }}">
                                            @csrf
                                            <button type="submit" class="chat-admin__button is-ghost">{{ __('chat::admin.refetch') }}</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.plugins.chat.sources.destroy', $source->id) }}" onsubmit="return confirm('{{ __('chat::admin.confirm_delete') }}');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="chat-admin__button is-ghost">{{ __('chat::admin.delete') }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <section class="chat-admin__section" style="margin-top:20px;">
            <h2>{{ __('chat::admin.sync_log') }}</h2>
            @if ($logs->isEmpty())
                <div class="chat-admin__note">{{ __('chat::admin.no_sync_logs') }}</div>
            @else
                <table class="chat-admin__table">
                    <thead>
                        <tr>
                            <th>{{ __('chat::admin.sync_log_time') }}</th>
                            <th>{{ __('chat::admin.sync_log_origin') }}</th>
                            <th>{{ __('chat::admin.sync_log_action') }}</th>
                            <th>{{ __('chat::admin.sync_log_chunks') }}</th>
                            <th>{{ __('chat::admin.sync_log_message') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td>{{ $log->created_at }}</td>
                                <td>{{ __('chat::admin.origin_'.($log->origin ?: 'manual')) }}</td>
                                <td>{{ __('chat::admin.action_'.($log->action ?: 'skipped')) }}</td>
                                <td>{{ (int) $log->chunks }}</td>
                                <td>{{ \Illuminate\Support\Str::limit((string) ($log->message ?? ''), 90) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-app-layout>
