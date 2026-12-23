<div class="seoc-stack">
    <section class="seoc-card">
        <div class="seoc-card-head">
            <div>
                <h2>{{ __('seo::ui.header_snippets') }}</h2>
            </div>
            <a href="{{ route('admin.plugins.seo.header-snippets.create') }}" class="seoc-btn seoc-btn--small">{{ __('seo::ui.add_header_snippet') }}</a>
        </div>

        @if ($snippets->isEmpty())
            <p class="seoc-empty">{{ __('seo::ui.header_snippet_no_records') }}</p>
        @else
            <div class="seoc-table-wrap">
                <table class="seoc-table seoc-table--wide">
                    <thead>
                        <tr>
                            <th>{{ __('seo::ui.header_snippet_name') }}</th>
                            <th>{{ __('seo::ui.header_snippet_code') }}</th>
                            <th>{{ __('seo::ui.header_snippet_pages') }}</th>
                            <th>{{ __('seo::ui.status') }}</th>
                            <th>{{ __('seo::ui.header_snippet_sort_order') }}</th>
                            <th>{{ __('seo::ui.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($snippets as $snippet)
                            <tr>
                                <td><strong>{{ $snippet->name }}</strong></td>
                                <td><span class="seoc-code">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', trim((string) $snippet->code)) ?? '', 90) }}</span></td>
                                <td>
                                    @if ($snippet->show_on === 'all')
                                        <span class="seoc-chip seoc-chip--active">{{ __('seo::ui.header_snippet_all_pages_label') }}</span>
                                    @else
                                        @php $targets = is_array($snippet->targets) ? $snippet->targets : []; @endphp
                                        <div class="seoc-module-tags" style="margin-top:0;">
                                            @foreach (array_slice($targets, 0, 3) as $target)
                                                @php
                                                    $label = is_array($target)
                                                        ? ($target['label'] ?? ($target['value'] ?? (($target['type'] ?? '') . ' #' . ($target['id'] ?? ''))))
                                                        : (string) $target;
                                                @endphp
                                                <span class="seoc-chip">{{ $label }}</span>
                                            @endforeach
                                            @if (count($targets) > 3)
                                                <span class="seoc-chip">+{{ count($targets) - 3 }}</span>
                                            @endif
                                        </div>
                                        <small>{{ __('seo::ui.header_snippet_selected_count', ['count' => count($targets)]) }}</small>
                                    @endif
                                </td>
                                <td>
                                    <span class="seoc-chip {{ $snippet->is_active ? 'seoc-chip--active' : 'seoc-chip--inactive' }}">
                                        {{ $snippet->is_active ? __('seo::ui.active') : __('seo::ui.inactive') }}
                                    </span>
                                </td>
                                <td>{{ (int) $snippet->sort_order }}</td>
                                <td>
                                    <div class="seoc-table-actions">
                                        <form method="POST" action="{{ route('admin.plugins.seo.header-snippets.toggle', $snippet) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="seoc-linkbtn">{{ $snippet->is_active ? __('seo::ui.disable') : __('seo::ui.enable') }}</button>
                                        </form>
                                        <a href="{{ route('admin.plugins.seo.header-snippets.edit', $snippet) }}" class="seoc-linkbtn">{{ __('seo::ui.edit') }}</a>
                                        <form method="POST" action="{{ route('admin.plugins.seo.header-snippets.destroy', $snippet) }}" onsubmit="return confirm(@js(__('seo::ui.header_snippet_delete_confirm')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="seoc-linkbtn seoc-linkbtn--danger">{{ __('seo::ui.delete') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
