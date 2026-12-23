<div class="seoc-stack">
    <section class="seoc-card">
        <div class="seoc-card-head">
            <div>
                <h2>{{ __('seo::ui.schemas') }}</h2>
            </div>
            <a href="{{ route('admin.plugins.seo.schemas.create') }}" class="seoc-btn seoc-btn--small">{{ __('seo::ui.add_schema') }}</a>
        </div>
        @if ($templates === null)
            <p class="seoc-empty">{{ __('seo::ui.no_records') }}</p>
        @else
            <div class="seoc-table-wrap">
                <table class="seoc-table seoc-table--wide">
                    <thead>
                        <tr>
                            <th>{{ __('seo::ui.name') }}</th>
                            <th>{{ __('seo::ui.type') }}</th>
                            <th>{{ __('seo::ui.route_pattern') }}</th>
                            <th>{{ __('seo::ui.status') }}</th>
                            <th>{{ __('seo::ui.priority') }}</th>
                            <th>{{ __('seo::ui.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($templates as $template)
                            <tr>
                                <td>
                                    <strong>{{ $template->name }}</strong>
                                    <small><span class="seoc-code">{{ $template->key }}</span></small>
                                </td>
                                <td>{{ $template->type ?: '—' }}</td>
                                <td><span class="seoc-code">{{ $template->route_pattern ?: '*' }}</span></td>
                                <td>
                                    <span class="seoc-chip {{ $template->is_active ? 'seoc-chip--active' : 'seoc-chip--inactive' }}">
                                        {{ $template->is_active ? __('seo::ui.active') : __('seo::ui.inactive') }}
                                    </span>
                                </td>
                                <td>{{ (int) $template->priority }}</td>
                                <td>
                                    <div class="seoc-table-actions">
                                        <a href="{{ route('admin.plugins.seo.schemas.edit', $template) }}" class="seoc-linkbtn">{{ __('seo::ui.edit') }}</a>
                                        <form method="POST" action="{{ route('admin.plugins.seo.schemas.destroy', $template) }}" onsubmit="return confirm(@js(__('seo::ui.schema_delete_confirm')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="seoc-linkbtn seoc-linkbtn--danger">{{ __('seo::ui.delete') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6"><p class="seoc-empty" style="margin:0;border:0;padding:12px;">{{ __('seo::ui.no_records') }}</p></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('seo::admin.center.pagination', ['paginator' => $templates])
        @endif
    </section>
</div>
