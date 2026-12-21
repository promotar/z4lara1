@php
    $seoMetaBoxType = (string) ($contentType ?? '');
    $seoMetaBoxId = isset($contentId) && $contentId !== null ? (int) $contentId : null;
    $seoMetaBoxLocale = (string) ($locale ?? app()->getLocale());
    $seoMetaBox = $seoMetaBoxType !== '' && class_exists(\Modules\Seo\Services\ContentSeoService::class)
        ? app(\Modules\Seo\Services\ContentSeoService::class)->override($seoMetaBoxType, $seoMetaBoxId, $seoMetaBoxLocale)
        : [];
    $seoRobotsIndex = $seoMetaBox['robots_index'] ?? null;
    $seoRobotsFollow = $seoMetaBox['robots_follow'] ?? null;
    $seoSchemaJson = isset($seoMetaBox['schema_json']) && is_array($seoMetaBox['schema_json'])
        ? json_encode($seoMetaBox['schema_json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        : '';
    $seoMetaSaveUrl = $seoMetaBoxId ? route('admin.plugins.seo.meta.save', ['type' => $seoMetaBoxType, 'id' => $seoMetaBoxId]) : null;
@endphp
@if ($seoMetaBoxType !== '')
<section class="seo-meta-box" data-seo-meta-box data-seo-meta-type="{{ $seoMetaBoxType }}" @if($seoMetaBoxId) data-seo-meta-id="{{ $seoMetaBoxId }}" @endif data-seo-meta-save-url="{{ $seoMetaSaveUrl }}">
    @once
    <style>
        .seo-meta-box { border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; margin: 18px 0; overflow: hidden; }
        .seo-meta-box__head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; border-bottom: 1px solid #eef0f3; }
        .seo-meta-box__head h3 { margin: 0; font-size: 16px; font-weight: 700; color: #111827; }
        .seo-meta-box__body { display: grid; gap: 14px; padding: 18px; }
        .seo-meta-box__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .seo-meta-box__field { display: grid; gap: 5px; }
        .seo-meta-box__field > span { font-size: 12px; font-weight: 700; color: #374151; }
        .seo-meta-box__field input[type="text"], .seo-meta-box__field input[type="url"], .seo-meta-box__field textarea, .seo-meta-box__field select { width: 100%; border: 1px solid #d1d5db; border-radius: 7px; padding: 8px 10px; font-size: 13px; background: #fff; color: #111827; }
        .seo-meta-box__field textarea { min-height: 76px; resize: vertical; }
        .seo-meta-box__field small { font-size: 11px; color: #6b7280; line-height: 1.4; }
        .seo-meta-box__preview { border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px 14px; background: #fafafa; }
        .seo-meta-box__preview strong { display: block; color: #1a0dab; font-size: 16px; line-height: 1.35; }
        .seo-meta-box__preview em { display: block; color: #006621; font-style: normal; font-size: 12px; margin-top: 2px; overflow-wrap: anywhere; }
        .seo-meta-box__preview p { margin: 4px 0 0; color: #4d5156; font-size: 12px; line-height: 1.45; }
        .seo-meta-box__actions { display: flex; align-items: center; gap: 10px; }
        .seo-meta-box__status { font-size: 12px; color: #047857; }
        .seo-meta-box__status.is-error { color: #b91c1c; }
        @media (max-width: 800px) { .seo-meta-box__grid { grid-template-columns: 1fr; } }
    </style>
@endonce

    <div class="seo-meta-box__head">
        <h3>{{ __('seo::ui.meta_box_title') }}</h3>
        @if ($seoMetaSaveUrl)
            <div class="seo-meta-box__actions">
                <span class="seo-meta-box__status" data-seo-meta-status role="status"></span>
                <button type="button" class="rounded-md bg-gray-900 px-3 py-2 text-xs font-semibold text-white hover:bg-gray-800" data-seo-meta-save>{{ __('seo::ui.meta_box_save') }}</button>
            </div>
        @endif
    </div>
    <div class="seo-meta-box__body">
        <input type="hidden" name="seo_meta[locale]" value="{{ $seoMetaBoxLocale }}">
        <div class="seo-meta-box__grid">
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_title_field') }}</span>
                <input type="text" maxlength="255" name="seo_meta[title]" value="{{ old('seo_meta.title', $seoMetaBox['title'] ?? '') }}" data-seo-meta-title>
                <small>{{ __('seo::ui.meta_box_title_help') }}</small>
            </label>
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_focus_keyword') }}</span>
                <input type="text" maxlength="255" name="seo_meta[focus_keyword]" value="{{ old('seo_meta.focus_keyword', $seoMetaBox['focus_keyword'] ?? '') }}" data-seo-meta-keyword>
                <small>{{ __('seo::ui.meta_box_focus_keyword_help') }}</small>
            </label>
        </div>
        <label class="seo-meta-box__field">
            <span>{{ __('seo::ui.meta_box_description') }}</span>
            <textarea maxlength="500" name="seo_meta[description]" data-seo-meta-description>{{ old('seo_meta.description', $seoMetaBox['description'] ?? '') }}</textarea>
            <small>{{ __('seo::ui.meta_box_description_help') }}</small>
        </label>
        <div class="seo-meta-box__grid">
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_canonical') }}</span>
                <input type="url" maxlength="2048" name="seo_meta[canonical]" value="{{ old('seo_meta.canonical', $seoMetaBox['canonical'] ?? '') }}" placeholder="{{ __('seo::ui.meta_box_canonical_placeholder') }}" data-seo-meta-canonical>
            </label>
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_og_image') }}</span>
                <input type="text" maxlength="2048" name="seo_meta[og_image]" value="{{ old('seo_meta.og_image', $seoMetaBox['og_image'] ?? '') }}" data-seo-meta-image>
            </label>
        </div>
        <div class="seo-meta-box__grid">
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_robots_index') }}</span>
                <select name="seo_meta[robots_index]">
                    <option value="" @selected($seoRobotsIndex === null)>{{ __('seo::ui.meta_box_use_default') }}</option>
                    <option value="1" @selected($seoRobotsIndex === true)>{{ __('seo::ui.meta_box_index') }}</option>
                    <option value="0" @selected($seoRobotsIndex === false)>{{ __('seo::ui.meta_box_noindex') }}</option>
                </select>
            </label>
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_robots_follow') }}</span>
                <select name="seo_meta[robots_follow]">
                    <option value="" @selected($seoRobotsFollow === null)>{{ __('seo::ui.meta_box_use_default') }}</option>
                    <option value="1" @selected($seoRobotsFollow === true)>{{ __('seo::ui.meta_box_follow') }}</option>
                    <option value="0" @selected($seoRobotsFollow === false)>{{ __('seo::ui.meta_box_nofollow') }}</option>
                </select>
            </label>
        </div>
        <div class="seo-meta-box__grid">
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_og_title') }}</span>
                <input type="text" maxlength="255" name="seo_meta[og_title]" value="{{ old('seo_meta.og_title', $seoMetaBox['og_title'] ?? '') }}" data-seo-meta-og-title>
            </label>
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_og_type') }}</span>
                <input type="text" maxlength="32" name="seo_meta[og_type]" value="{{ old('seo_meta.og_type', $seoMetaBox['og_type'] ?? '') }}" placeholder="{{ __('seo::ui.meta_box_og_type_placeholder') }}">
            </label>
        </div>
        <label class="seo-meta-box__field">
            <span>{{ __('seo::ui.meta_box_og_description') }}</span>
            <textarea maxlength="500" name="seo_meta[og_description]" data-seo-meta-og-description>{{ old('seo_meta.og_description', $seoMetaBox['og_description'] ?? '') }}</textarea>
        </label>
        <div class="seo-meta-box__grid">
            <label class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_twitter_card') }}</span>
                <select name="seo_meta[twitter_card]">
                    <option value="">{{ __('seo::ui.meta_box_use_default') }}</option>
                    @foreach (['summary', 'summary_large_image'] as $card)
                        <option value="{{ $card }}" @selected(($seoMetaBox['twitter_card'] ?? '') === $card)>{{ $card }}</option>
                    @endforeach
                </select>
            </label>
            <div class="seo-meta-box__field">
                <span>{{ __('seo::ui.meta_box_preview') }}</span>
                <div class="seo-meta-box__preview">
                    <strong data-seo-meta-preview-title>{{ $seoMetaBox['title'] ?? '' }}</strong>
                    <em data-seo-meta-preview-url>{{ $seoMetaBox['canonical'] ?? '' }}</em>
                    <p data-seo-meta-preview-description>{{ $seoMetaBox['description'] ?? '' }}</p>
                </div>
            </div>
        </div>
        <label class="seo-meta-box__field">
            <span>{{ __('seo::ui.meta_box_schema_json') }}</span>
            <textarea name="seo_meta[schema_json]" rows="5" spellcheck="false" placeholder="{{ __('seo::ui.meta_box_schema_json_placeholder') }}">{{ old('seo_meta.schema_json', $seoSchemaJson) }}</textarea>
            <small>{{ __('seo::ui.meta_box_schema_json_help') }}</small>
        </label>
    </div>
    @once
    <script>
        (function () {
            const initSeoMetaBox = (root) => {
                if (!root || root.dataset.seoMetaInit === '1') return;
                root.dataset.seoMetaInit = '1';
                const q = (selector) => root.querySelector(selector);
                const title = q('[data-seo-meta-title]');
                const description = q('[data-seo-meta-description]');
                const canonical = q('[data-seo-meta-canonical]');
                const previewTitle = q('[data-seo-meta-preview-title]');
                const previewUrl = q('[data-seo-meta-preview-url]');
                const previewDescription = q('[data-seo-meta-preview-description]');
                const sync = () => {
                    if (previewTitle) previewTitle.textContent = title?.value || '';
                    if (previewDescription) previewDescription.textContent = description?.value || '';
                    if (previewUrl) previewUrl.textContent = canonical?.value || '';
                };
                [title, description, canonical].forEach((el) => el?.addEventListener('input', sync));
                const save = q('[data-seo-meta-save]');
                if (!save) return;
                save.addEventListener('click', async () => {
                    const url = root.dataset.seoMetaSaveUrl;
                    if (!url) return;
                    const status = q('[data-seo-meta-status]');
                    const body = new FormData();
                    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || document.querySelector('input[name="_token"]')?.value || '';
                    body.append('_token', token);
                    body.append('locale', root.querySelector('input[name="seo_meta[locale]"]')?.value || '');
                    root.querySelectorAll('[name^="seo_meta["]').forEach((field) => {
                        body.append(field.name, field.value);
                    });
                    try {
                        const response = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json' }, body });
                        const data = await response.json();
                        if (status) {
                            status.textContent = data.message || '';
                            status.classList.toggle('is-error', !response.ok);
                        }
                    } catch (error) {
                        if (status) status.classList.add('is-error');
                    }
                });
            };
            const initAll = () => document.querySelectorAll('[data-seo-meta-box]').forEach(initSeoMetaBox);
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initAll);
            } else {
                initAll();
            }
        })();
    </script>
@endonce

</section>
@endif
