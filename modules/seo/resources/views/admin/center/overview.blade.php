<div class="seoc-stack">
    <div class="seoc-stats">
        <div class="seoc-stat">
            <span>{{ __('seo::ui.indexable_content') }}</span>
            <strong>{{ number_format((int) ($counts['indexable'] ?? 0)) }}</strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.active_redirects') }}</span>
            <strong>{{ number_format((int) ($counts['active_redirects'] ?? 0)) }}</strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.seo_issues') }}</span>
            <strong class="{{ ($counts['open_issues'] ?? 0) > 0 ? 'is-warn' : '' }}">{{ number_format((int) ($counts['open_issues'] ?? 0)) }}</strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.sitemap_status') }}</span>
            @if (! empty($sitemap['enabled']))
                <strong style="font-size:20px;">{{ __('seo::ui.sitemap_status_'.($sitemap['status'] ?? 'never_generated')) }}</strong>
                <small>{{ __('seo::ui.sitemap_urls_count', ['count' => (int) ($sitemap['urls'] ?? 0)]) }}</small>
            @else
                <strong style="font-size:20px;color:#6b7280;">{{ __('seo::ui.sitemap_disabled') }}</strong>
            @endif
        </div>
    </div>

    <section class="seoc-card">
        <div class="seoc-card-head">
            <div>
                <h2>{{ __('seo::ui.issues_summary') }}</h2>
            </div>
        </div>
        <div class="seoc-table-wrap">
            <table class="seoc-table seoc-table--compact">
                <tbody>
                    @forelse ($issueSummary as $issue)
                        <tr>
                            <td>{{ __('seo::ui.audit_types.'.$issue->type) }}</td>
                            <td class="seoc-nowrap" style="font-weight:800;text-align:end;">{{ (int) $issue->total }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2"><p class="seoc-empty" style="margin:0;border:0;padding:10px;">{{ __('seo::ui.no_issues') }}</p></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
