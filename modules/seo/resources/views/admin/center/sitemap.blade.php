<div class="seoc-stack">
    <div class="seoc-stats">
        <div class="seoc-stat">
            <span>{{ __('seo::ui.status') }}</span>
            <strong style="font-size:20px;">
                @if (! empty($settings['enabled']))
                    {{ __('seo::ui.sitemap_status_'.($run?->status ?? 'never_generated')) }}
                @else
                    {{ __('seo::ui.sitemap_disabled') }}
                @endif
            </strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.urls') }}</span>
            <strong>{{ number_format((int) ($run?->urls_count ?? 0)) }}</strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.chunks') }}</span>
            <strong>{{ number_format((int) ($run?->chunks_count ?? 0)) }}</strong>
        </div>
        <div class="seoc-stat">
            <span>{{ __('seo::ui.last_generated') }}</span>
            <strong style="font-size:16px;">{{ $run?->completed_at?->diffForHumans() ?? '—' }}</strong>
        </div>
    </div>

    <section class="seoc-card">
        <div class="seoc-card-head">
            <div>
                <h2>{{ __('seo::ui.sitemap') }}</h2>
            </div>
            <div class="seoc-actions">
                <form method="POST" action="{{ route('admin.plugins.seo.sitemap.generate') }}">
                    @csrf
                    <button type="submit" class="seoc-btn seoc-btn--small">{{ __('seo::ui.generate_now') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.plugins.seo.sitemap.validate') }}">
                    @csrf
                    <button type="submit" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.validate') }}</button>
                </form>
                <a href="{{ url('/sitemap.xml') }}" target="_blank" rel="noopener noreferrer" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.view') }}</a>
            </div>
        </div>
        @if (! empty($run?->error))
            <div class="seoc-notice is-error">{{ $run->error }}</div>
        @endif
    </section>

    <form method="POST" action="{{ route('admin.plugins.seo.sitemap.update') }}" class="seoc-form">
        @csrf
        @method('PATCH')

        <section class="seoc-card">
            <div class="seoc-card-head seoc-card-head--border">
                <div>
                    <h2>{{ __('seo::ui.sitemap_settings') }}</h2>
                </div>
            </div>
            <div class="seoc-form-grid">
                <label class="seoc-check seoc-field--wide">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings['enabled'] ?? true))>
                    <span>{{ __('seo::ui.enable_sitemap') }}</span>
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.max_urls') }}</span>
                    <input type="number" min="1" max="50000" name="max_urls" value="{{ old('max_urls', $settings['max_urls'] ?? 50000) }}">
                </label>
            </div>
            <div class="seoc-checks" style="margin-top:12px;">
                <label class="seoc-check">
                    <input type="hidden" name="include_images" value="0">
                    <input type="checkbox" name="include_images" value="1" @checked(old('include_images', $settings['include_images'] ?? false))>
                    <span>{{ __('seo::ui.include_images') }}</span>
                </label>
                <label class="seoc-check">
                    <input type="hidden" name="include_featured_images" value="0">
                    <input type="checkbox" name="include_featured_images" value="1" @checked(old('include_featured_images', $settings['include_featured_images'] ?? true))>
                    <span>{{ __('seo::ui.include_featured_images') }}</span>
                </label>
                <label class="seoc-check">
                    <input type="hidden" name="exclude_attachments" value="0">
                    <input type="checkbox" name="exclude_attachments" value="1" @checked(old('exclude_attachments', $settings['exclude_attachments'] ?? true))>
                    <span>{{ __('seo::ui.exclude_attachments') }}</span>
                </label>
            </div>
        </section>

        <section class="seoc-card">
            <div class="seoc-card-head seoc-card-head--border">
                <div>
                    <h2>{{ __('seo::ui.content_types') }}</h2>
                </div>
            </div>
            <div class="seoc-checks">
                @forelse ($contentTypes as $key => $label)
                    <label class="seoc-check">
                        <input type="hidden" name="types[{{ $key }}]" value="0">
                        <input type="checkbox" name="types[{{ $key }}]" value="1" @checked(old('types.'.$key, $settings['types'][$key] ?? true))>
                        <span>{{ $label }}</span>
                    </label>
                @empty
                    <p class="seoc-empty">{{ __('seo::ui.no_content_types') }}</p>
                @endforelse
            </div>
        </section>

        <div class="seoc-actions">
            <button type="submit" class="seoc-btn">{{ __('seo::ui.save') }}</button>
        </div>
    </form>

    @if ($chunks->isNotEmpty())
        <section class="seoc-card">
            <div class="seoc-card-head">
                <h2>{{ __('seo::ui.sitemap_files') }}</h2>
            </div>
            <div class="seoc-table-wrap">
                <table class="seoc-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('seo::ui.urls') }}</th>
                            <th>{{ __('seo::ui.bytes') }}</th>
                            <th>{{ __('seo::ui.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($chunks as $chunk)
                            <tr>
                                <td>{{ $chunk->chunk_index }}</td>
                                <td>{{ $chunk->urls_count }}</td>
                                <td>{{ number_format((int) $chunk->bytes) }}</td>
                                <td>
                                    <a href="{{ url('/sitemap/'.$chunk->chunk_index.'.xml') }}" target="_blank" rel="noopener noreferrer" class="seoc-linkbtn">{{ __('seo::ui.view') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
