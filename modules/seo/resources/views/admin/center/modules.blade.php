<div x-data="{ locale: '{{ $locale }}' }" class="seoc-stack">
    <section class="seoc-card">
        <div class="seoc-card-head seoc-card-head--border">
            <div>
                <h2>{{ __('seo::ui.module_fields') }}</h2>
            </div>
        </div>
        @if (count($locales) > 1)
            <div class="seoc-locale-tabs" role="tablist" aria-label="{{ __('seo::ui.module_language') }}">
                @foreach ($locales as $code => $label)
                    <button type="button" class="seoc-locale-tab" :class="locale === '{{ $code }}' ? 'is-active' : ''" @click="locale = '{{ $code }}'" :aria-pressed="locale === '{{ $code }}' ? 'true' : 'false'">
                        <span>{{ $label }}</span>
                        <span style="opacity:.75;font-size:11px;">{{ strtoupper($code) }}</span>
                    </button>
                @endforeach
            </div>
        @endif
    </section>

    <form method="POST" action="{{ route('admin.plugins.seo.modules.update') }}" class="seoc-form">
        @csrf
        @method('PUT')
        <input type="hidden" name="locale" :value="locale">

        @foreach ($locales as $code => $languageLabel)
            <div x-show="locale === '{{ $code }}'" x-cloak class="seoc-stack">
                @forelse ($modules as $module)
                    <section class="seoc-card">
                        <div class="seoc-card-head seoc-card-head--border">
                            <div>
                                <h3>{{ $module['label'] }} <span class="seoc-chip">{{ $languageLabel }}</span></h3>
                                <p class="seoc-card-sub"><span class="seoc-code">{{ $module['slug'] }}</span></p>
                            </div>
                            <div class="seoc-muted">
                                <strong>{{ __('seo::ui.active_content_types') }}:</strong>
                                {{ implode(', ', $module['types']) }}
                            </div>
                        </div>

                        <div class="seoc-module-grid">
                            @foreach ($fields as $field => $label)
                                <label class="seoc-module-field">
                                    <span>{{ __('seo::ui.module_field_'.$field) }}</span>
                                    <input
                                        type="text"
                                        dir="auto"
                                        class="seoc-input"
                                        name="modules[{{ $module['slug'] }}][{{ $code }}][{{ $field }}]"
                                        value="{{ old('modules.'.$module['slug'].'.'.$code.'.'.$field, $module['fields_by_locale'][$code][$field] ?? '') }}"
                                        placeholder="{{ $module['fields_by_locale'][$code][$field] ?? '' }}"
                                    >
                                </label>
                            @endforeach
                        </div>

                        @if (! empty($module['sample_keywords']))
                            <div class="seoc-module-tags">
                                <span class="seoc-muted" style="font-weight:800;">{{ __('seo::ui.top_keywords') }}:</span>
                                @foreach ($module['sample_keywords'] as $keyword)
                                    <span class="seoc-chip">{{ $keyword }}</span>
                                @endforeach
                            </div>
                        @endif
                    </section>
                @empty
                    <div class="seoc-card">
                        <p class="seoc-empty">{{ __('seo::ui.no_active_modules') }}</p>
                    </div>
                @endforelse
            </div>
        @endforeach

        @if ($modules !== [])
            <div class="seoc-actions">
                <button type="submit" class="seoc-btn">{{ __('seo::ui.save') }}</button>
            </div>
        @endif
    </form>
</div>
