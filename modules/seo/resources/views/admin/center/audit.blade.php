<div class="seoc-stack">
    <div class="seoc-stats">
        <div class="seoc-stat">
            <span>{{ __('seo::ui.last_audit') }}</span>
            <strong style="font-size:15px;line-height:1.5;">{{ $lastRun ?: __('seo::ui.never') }}</strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.urls_checked') }}</span>
            <strong>{{ number_format((int) $lastUrls) }}</strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.errors') }}</span>
            <strong style="color:#b91c1c;">{{ number_format((int) $lastErrors) }}</strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.warnings') }}</span>
            <strong style="color:#b45309;">{{ number_format((int) $lastWarnings) }}</strong>
        </div>
    </div>

    <section class="seoc-card">
        <div class="seoc-card-head">
            <div>
                <h2>{{ __('seo::ui.audit') }}</h2>
            </div>
            <form method="POST" action="{{ route('admin.plugins.seo.audit.run') }}">
                @csrf
                <button type="submit" class="seoc-btn seoc-btn--small">{{ __('seo::ui.run_audit') }}</button>
            </form>
        </div>
        <div class="seoc-table-wrap">
            <table class="seoc-table">
                <thead>
                    <tr>
                        <th>{{ __('seo::ui.issue_type') }}</th>
                        <th>{{ __('seo::ui.affected_records') }}</th>
                        <th>{{ __('seo::ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($issueSummaries as $summary)
                        <tr>
                            <td>{{ __('seo::ui.audit_types.'.$summary->type) }}</td>
                            <td style="font-weight:800;">{{ (int) $summary->total }}</td>
                            <td>
                                <a href="{{ route('admin.plugins.seo.dashboard', ['tab' => 'audit', 'type' => $summary->type]) }}" class="seoc-linkbtn">{{ __('seo::ui.review') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3"><p class="seoc-empty" style="margin:0;border:0;padding:10px;">{{ __('seo::ui.no_issues') }}</p></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="seoc-card">
        <div class="seoc-card-head">
            <div>
                <h2>{{ __('seo::ui.issues_by_type') }}</h2>
            </div>
        </div>
        <form method="GET" action="{{ route('admin.plugins.seo.dashboard') }}" class="seoc-form-grid" style="align-items:end;">
            <input type="hidden" name="tab" value="audit">
            @if ($type !== '')
                <input type="hidden" name="type" value="{{ $type }}">
            @endif
            <label class="seoc-field">
                <span>{{ __('seo::ui.search') }}</span>
                <input type="search" name="search" value="{{ $search }}">
            </label>
            <label class="seoc-field">
                <span>{{ __('seo::ui.status') }}</span>
                <select name="status">
                    <option value="">{{ __('seo::ui.all') }}</option>
                    <option value="open" @selected($status === 'open')>{{ __('seo::ui.open') }}</option>
                    <option value="resolved" @selected($status === 'resolved')>{{ __('seo::ui.resolved') }}</option>
                </select>
            </label>
            <div class="seoc-actions">
                <button type="submit" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.filter') }}</button>
                <a href="{{ route('admin.plugins.seo.dashboard', ['tab' => 'audit']) }}" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.reset') }}</a>
            </div>
        </form>
    </section>

    <section class="seoc-card">
        @if ($issues === null)
            <p class="seoc-empty">{{ __('seo::ui.no_records') }}</p>
        @else
            <div class="seoc-table-wrap">
                <table class="seoc-table seoc-table--wide">
                    <thead>
                        <tr>
                            <th>{{ __('seo::ui.issue_type') }}</th>
                            <th>{{ __('seo::ui.content_url') }}</th>
                            <th>{{ __('seo::ui.message') }}</th>
                            <th>{{ __('seo::ui.status') }}</th>
                            <th>{{ __('seo::ui.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($issues as $issue)
                            <tr>
                                <td>
                                    <span class="seoc-chip">{{ __('seo::ui.audit_types.'.$issue->type) }}</span>
                                </td>
                                <td>
                                    @if ($issue->url)
                                        <a href="{{ $issue->url }}" target="_blank" rel="noopener noreferrer" class="seoc-linkbtn" dir="ltr">{{ $issue->url }}</a>
                                    @else
                                        <span class="seoc-muted">—</span>
                                    @endif
                                </td>
                                <td>{{ $issue->message }}</td>
                                <td>
                                    <span class="seoc-chip {{ $issue->status === 'open' ? 'seoc-chip--warning' : 'seoc-chip--success' }}">
                                        {{ $issue->status === 'open' ? __('seo::ui.open') : __('seo::ui.resolved') }}
                                    </span>
                                </td>
                                <td>
                                    <div class="seoc-table-actions">
                                        @if ($issue->admin_url)
                                            <a href="{{ $issue->admin_url }}" target="_blank" rel="noopener noreferrer" class="seoc-linkbtn">{{ __('seo::ui.review') }}</a>
                                        @endif
                                        @if ($issue->status === 'open')
                                            <form method="POST" action="{{ route('admin.plugins.seo.audit.resolve', $issue) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="seoc-linkbtn">{{ __('seo::ui.resolve') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5"><p class="seoc-empty" style="margin:0;border:0;padding:12px;">{{ __('seo::ui.no_issues') }}</p></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('seo::admin.center.pagination', ['paginator' => $issues])
        @endif
    </section>

    @if ($runs->isNotEmpty())
        <section class="seoc-card">
            <div class="seoc-card-head">
                <div>
                    <h2>{{ __('seo::ui.recent_runs_title') }}</h2>
                </div>
            </div>
            <div class="seoc-table-wrap">
                <table class="seoc-table seoc-table--wide">
                    <thead>
                        <tr>
                            <th>{{ __('seo::ui.audit_date') }}</th>
                            <th>{{ __('seo::ui.status') }}</th>
                            <th>{{ __('seo::ui.urls') }}</th>
                            <th>{{ __('seo::ui.audit_records') }}</th>
                            <th>{{ __('seo::ui.errors') }}</th>
                            <th>{{ __('seo::ui.warnings') }}</th>
                            <th>{{ __('seo::ui.audit_duration') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($runs as $run)
                            <tr>
                                <td class="seoc-nowrap">{{ optional($run->created_at)->format('Y-m-d H:i:s') }}</td>
                                <td>
                                    <span class="seoc-chip {{ $run->status === 'completed' ? 'seoc-chip--success' : 'seoc-chip--danger' }}">{{ $run->status }}</span>
                                </td>
                                <td>{{ (int) $run->urls }}</td>
                                <td>{{ (int) $run->records }}</td>
                                <td style="color:#b91c1c;font-weight:800;">{{ (int) $run->errors }}</td>
                                <td style="color:#b45309;font-weight:800;">{{ (int) $run->warnings }}</td>
                                <td>{{ number_format(((int) $run->duration_ms) / 1000, 2) }}s</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
