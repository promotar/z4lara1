<div class="seoc-stack">
    <section class="seoc-card">
        <div class="seoc-card-head">
            <div>
                <h2>{{ __('seo::ui.redirects') }}</h2>
            </div>
            <a href="{{ route('admin.plugins.seo.redirects.create') }}" class="seoc-btn seoc-btn--small">{{ __('seo::ui.add_redirect') }}</a>
        </div>
        <form method="GET" action="{{ route('admin.plugins.seo.dashboard') }}" class="seoc-form-grid" style="align-items:end;">
            <input type="hidden" name="tab" value="redirects">
            <label class="seoc-field">
                <span>{{ __('seo::ui.search') }}</span>
                <input type="search" name="search" value="{{ $search }}" placeholder="{{ __('seo::ui.redirect_search_placeholder') }}">
            </label>
            <div class="seoc-actions">
                <button type="submit" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.search') }}</button>
                @if ($search !== '')
                    <a href="{{ route('admin.plugins.seo.dashboard', ['tab' => 'redirects']) }}" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.reset') }}</a>
                @endif
            </div>
        </form>
    </section>

    <section class="seoc-card">
        @if ($redirects === null)
            <p class="seoc-empty">{{ __('seo::ui.no_records') }}</p>
        @else
            <div class="seoc-table-wrap">
                <table class="seoc-table seoc-table--wide">
                    <thead>
                        <tr>
                            <th>{{ __('seo::ui.source_url') }}</th>
                            <th>{{ __('seo::ui.target_url') }}</th>
                            <th>{{ __('seo::ui.redirect_type') }}</th>
                            <th>{{ __('seo::ui.status') }}</th>
                            <th>{{ __('seo::ui.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($redirects as $redirect)
                            <tr>
                                <td><span class="seoc-code">{{ $redirect->from_path }}</span></td>
                                <td>
                                    @if ((int) $redirect->status_code === 410)
                                        <span class="seoc-muted">{{ __('seo::ui.gone') }}</span>
                                    @else
                                        <span class="seoc-code">{{ $redirect->to_path }}</span>
                                        @if ($redirect->is_external)
                                            <span class="seoc-chip seoc-chip--warning">{{ __('seo::ui.external') }}</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="seoc-nowrap">
                                    @switch((int) $redirect->status_code)
                                        @case(301) 301 — {{ __('seo::ui.permanent') }} @break
                                        @case(302) 302 — {{ __('seo::ui.temporary') }} @break
                                        @case(410) 410 — {{ __('seo::ui.gone') }} @break
                                        @default {{ $redirect->status_code }}
                                    @endswitch
                                </td>
                                <td>
                                    <span class="seoc-chip {{ $redirect->is_active ? 'seoc-chip--active' : 'seoc-chip--inactive' }}">
                                        {{ $redirect->is_active ? __('seo::ui.active') : __('seo::ui.inactive') }}
                                    </span>
                                </td>
                                <td>
                                    <div class="seoc-table-actions">
                                        <form method="POST" action="{{ route('admin.plugins.seo.redirects.toggle', $redirect) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="seoc-linkbtn">{{ $redirect->is_active ? __('seo::ui.disable') : __('seo::ui.enable') }}</button>
                                        </form>
                                        <a href="{{ route('admin.plugins.seo.redirects.edit', $redirect) }}" class="seoc-linkbtn">{{ __('seo::ui.edit') }}</a>
                                        <form method="POST" action="{{ route('admin.plugins.seo.redirects.destroy', $redirect) }}" onsubmit="return confirm(@js(__('seo::ui.redirect_delete_confirm')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="seoc-linkbtn seoc-linkbtn--danger">{{ __('seo::ui.delete') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5"><p class="seoc-empty" style="margin:0;border:0;padding:12px;">{{ __('seo::ui.no_records') }}</p></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('seo::admin.center.pagination', ['paginator' => $redirects])
        @endif
    </section>
</div>
