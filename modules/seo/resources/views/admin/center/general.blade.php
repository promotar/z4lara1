<div class="seoc-stack">
    <form method="POST" action="{{ route('admin.plugins.seo.settings.update') }}" enctype="multipart/form-data" class="seoc-form">
        @csrf
        @method('PATCH')

        <section class="seoc-card">
            <div class="seoc-card-head seoc-card-head--border">
                <div>
                    <h2>{{ __('seo::ui.website_information') }}</h2>
                </div>
            </div>
            <div class="seoc-form-grid">
                <label class="seoc-field">
                    <span>{{ __('seo::ui.website_name') }}</span>
                    <input type="text" name="site_name" value="{{ old('site_name', $settings['site_name'] ?? '') }}">
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.site_url') }}</span>
                    <input type="url" dir="ltr" name="site_url" value="{{ old('site_url', $settings['site_url'] ?? '') }}" placeholder="{{ __('seo::ui.site_url_placeholder') }}">
                </label>
                <label class="seoc-field seoc-field--wide">
                    <span>{{ __('seo::ui.default_description') }}</span>
                    <textarea name="default_description" rows="3">{{ old('default_description', $settings['default_description'] ?? '') }}</textarea>
                </label>
                <div class="seoc-field">
                    <span>{{ __('seo::ui.default_social_image') }}</span>
                    <input id="seo_default_og_image" type="text" dir="ltr" name="default_og_image" value="{{ old('default_og_image', $settings['default_og_image'] ?? '') }}" placeholder="/storage/...">
                    <div class="seoc-actions">
                        <button type="button" data-seo-media-open data-target="seo_default_og_image" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.choose_media') }}</button>
                    </div>
                    <img data-seo-media-preview="seo_default_og_image" data-seo-media-open data-target="seo_default_og_image" src="{{ $settings['default_og_image'] ?? '' }}" alt="" title="Open Media Studio" role="button" tabindex="0" class="seoc-media-preview" @if (empty($settings['default_og_image'])) hidden @endif>
                </div>
            </div>
        </section>

        <section class="seoc-card">
            <div class="seoc-card-head seoc-card-head--border">
                <div>
                    <h2>{{ __('seo::ui.titles_indexing') }}</h2>
                </div>
            </div>
            <div class="seoc-form-grid">
                <label class="seoc-field">
                    <span>{{ __('seo::ui.default_title_template') }}</span>
                    <input type="text" dir="ltr" name="title_template" value="{{ old('title_template', $settings['title_template'] ?? '') }}">
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.default_description_template') }}</span>
                    <input type="text" dir="ltr" name="description_template" value="{{ old('description_template', $settings['description_template'] ?? '{excerpt}') }}">
                </label>
                <label class="seoc-field seoc-field--wide">
                    <span>{{ __('seo::ui.robots_disallow') }}</span>
                    <textarea name="robots_disallow" rows="4" dir="ltr">{{ old('robots_disallow', $robotsDisallow ?? '') }}</textarea>
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.default_robots') }}</span>
                    <select name="robots_behavior">
                        @foreach (['index_follow', 'noindex_follow', 'index_nofollow', 'noindex_nofollow'] as $behavior)
                            <option value="{{ $behavior }}" @selected(old('robots_behavior', $settings['robots_behavior'] ?? 'index_follow') === $behavior)>{{ __('seo::ui.robots_'.$behavior) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.default_canonical') }}</span>
                    <select name="canonical_behavior">
                        @foreach (['auto', 'request', 'disabled'] as $behavior)
                            <option value="{{ $behavior }}" @selected(old('canonical_behavior', $settings['canonical_behavior'] ?? 'auto') === $behavior)>{{ __('seo::ui.canonical_'.$behavior) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </section>

        <section class="seoc-card">
            <div class="seoc-card-head seoc-card-head--border">
                <div>
                    <h2>{{ __('seo::ui.social_sharing') }}</h2>
                </div>
            </div>
            <div class="seoc-form-grid">
                <label class="seoc-check seoc-field--wide">
                    <input type="hidden" name="og_enabled" value="0">
                    <input type="checkbox" name="og_enabled" value="1" @checked(old('og_enabled', $settings['og_enabled'] ?? true))>
                    <span>{{ __('seo::ui.og_enabled') }}</span>
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.social_title') }}</span>
                    <input type="text" name="social_title" value="{{ old('social_title', $settings['social_title'] ?? '') }}">
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.social_description') }}</span>
                    <textarea name="social_description" rows="3">{{ old('social_description', $settings['social_description'] ?? '') }}</textarea>
                </label>
                <div class="seoc-field">
                    <span>{{ __('seo::ui.social_image') }}</span>
                    <input id="seo_social_image" type="text" dir="ltr" name="social_image" value="{{ old('social_image', $settings['social_image'] ?? '') }}" placeholder="/storage/...">
                    <div class="seoc-actions">
                        <button type="button" data-seo-media-open data-target="seo_social_image" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.choose_media') }}</button>
                    </div>
                    <img data-seo-media-preview="seo_social_image" data-seo-media-open data-target="seo_social_image" src="{{ $settings['social_image'] ?? '' }}" alt="" title="Open Media Studio" role="button" tabindex="0" class="seoc-media-preview" @if (empty($settings['social_image'])) hidden @endif>
                </div>
            </div>
        </section>

        <section class="seoc-card">
            <div class="seoc-card-head seoc-card-head--border">
                <div>
                    <h2>{{ __('seo::ui.organization_information') }}</h2>
                </div>
            </div>
            <div class="seoc-form-grid">
                <label class="seoc-field seoc-field--wide">
                    <span>{{ __('seo::ui.organization_name') }}</span>
                    <input type="text" name="organization_name" value="{{ old('organization_name', $settings['organization_name'] ?? '') }}">
                </label>
                <div class="seoc-field seoc-field--wide">
                    <span>{{ __('seo::ui.organization_logo') }}</span>
                    <input id="seo_organization_logo" type="text" dir="ltr" name="organization_logo" value="{{ old('organization_logo', $settings['organization_logo'] ?? '') }}" placeholder="/storage/...">
                    <div class="seoc-actions">
                        <button type="button" data-seo-media-open data-target="seo_organization_logo" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.choose_media') }}</button>
                    </div>
                    <img data-seo-media-preview="seo_organization_logo" data-seo-media-open data-target="seo_organization_logo" src="{{ $settings['organization_logo'] ?? '' }}" alt="" title="Open Media Studio" role="button" tabindex="0" class="seoc-media-preview" style="max-height:64px;" @if (empty($settings['organization_logo'])) hidden @endif>
                </div>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.organization_url') }}</span>
                    <input type="url" dir="ltr" name="organization_url" value="{{ old('organization_url', $settings['organization_url'] ?? '') }}">
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.organization_email') }}</span>
                    <input type="email" dir="ltr" name="organization_email" value="{{ old('organization_email', $settings['organization_email'] ?? '') }}">
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.organization_phone') }}</span>
                    <input type="text" dir="ltr" name="organization_phone" value="{{ old('organization_phone', $settings['organization_phone'] ?? '') }}">
                </label>
            </div>
        </section>

        <section class="seoc-card">
            <div class="seoc-card-head seoc-card-head--border">
                <div>
                    <h2>{{ __('seo::ui.search_verification') }}</h2>
                </div>
            </div>
            <div class="seoc-form-grid">
                <label class="seoc-field">
                    <span>{{ __('seo::ui.google_verification') }}</span>
                    <input type="text" dir="ltr" name="google_verification" value="{{ old('google_verification', $settings['google_verification'] ?? '') }}" autocomplete="off">
                </label>
                <label class="seoc-field">
                    <span>{{ __('seo::ui.bing_verification') }}</span>
                    <input type="text" dir="ltr" name="bing_verification" value="{{ old('bing_verification', $settings['bing_verification'] ?? '') }}" autocomplete="off">
                </label>
            </div>
        </section>

        <div class="seoc-actions">
            <button type="submit" class="seoc-btn">{{ __('seo::ui.save') }}</button>
        </div>
    </form>

    <section class="seoc-card">
        <div class="seoc-card-head seoc-card-head--border">
            <div>
                <h2>{{ __('seo::ui.general_tools_title') }}</h2>
            </div>
        </div>
        <div class="seoc-grid">
            <div>
                <h3>{{ __('seo::ui.export_settings') }}</h3>
                <div class="seoc-actions" style="margin-top:10px;">
                    <a href="{{ route('admin.plugins.seo.settings.export') }}" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.export') }}</a>
                </div>
            </div>
            <div>
                <h3>{{ __('seo::ui.import_settings') }}</h3>
                <form method="POST" action="{{ route('admin.plugins.seo.settings.import') }}" enctype="multipart/form-data" class="seoc-import-form" style="margin-top:10px;">
                    @csrf
                    <label class="seoc-field">
                        <span>{{ __('seo::ui.import_settings') }}</span>
                        <input type="file" name="file" accept="application/json,.json" required>
                    </label>
                    <button type="submit" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.import') }}</button>
                </form>
            </div>
        </div>
    </section>

    <div data-seo-media-modal class="seo-media-modal">
        <div class="seo-media-backdrop" data-seo-media-close></div>
        <div class="seo-media-panel">
            <div class="seo-media-head">
                <div>
                    <h3>Media Studio</h3>
                    <p>Select an image from the platform media library or upload a new one.</p>
                </div>
                <button type="button" class="seo-media-close" data-seo-media-close aria-label="Close">&times;</button>
            </div>
            <div class="seo-media-toolbar">
                <button type="button" class="seo-media-upload-btn" data-seo-media-upload-trigger>Upload image</button>
                <span class="seo-media-status" data-seo-media-status></span>
            </div>
            <div class="seo-media-body">
                <div class="seo-media-grid" data-seo-media-grid></div>
                <p class="seo-media-empty" data-seo-media-empty hidden>No images are available.</p>
            </div>
        </div>
    </div>
    <form data-seo-media-upload style="display:none">@csrf<input type="file" name="image" accept="image/*" data-seo-media-file></form>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.querySelector('[data-seo-media-modal]');
        const grid = document.querySelector('[data-seo-media-grid]');
        const empty = document.querySelector('[data-seo-media-empty]');
        const status = document.querySelector('[data-seo-media-status]');
        const file = document.querySelector('[data-seo-media-file]');
        const uploadForm = document.querySelector('[data-seo-media-upload]');
        if (!modal || !grid) return;
        const mediaIndexUrl = @json(route('admin.plugins.seo.media.index'));
        const mediaStoreUrl = @json(route('admin.plugins.seo.media.store'));
        let target = null;

        const previewFor = (input) => document.querySelector('[data-seo-media-preview="' + input.id + '"]');
        const updatePreview = (input) => {
            const preview = previewFor(input);
            if (!preview) return;
            const value = String(input.value || '').trim();
            preview.hidden = value === '';
            if (value !== '') preview.src = value;
        };
        const close = () => { modal.classList.remove('is-open'); target = null; };
        const choose = (url) => {
            if (!target) return;
            target.value = url;
            target.dispatchEvent(new Event('input', { bubbles: true }));
            updatePreview(target);
            close();
        };
        const render = (items) => {
            grid.innerHTML = '';
            const images = (items || []).filter((item) => item.image_url || item.thumbnail_url || /^image\//.test(String(item.mime_type || '')));
            empty.hidden = images.length > 0;
            images.forEach((item) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'seo-media-item';
                const img = document.createElement('img');
                img.src = item.thumbnail_url || item.image_url || item.url;
                img.alt = item.name || '';
                img.className = 'seo-media-thumb';
                button.appendChild(img);
                const label = document.createElement('span');
                label.className = 'seo-media-name';
                label.textContent = item.name || 'Image';
                button.appendChild(label);
                button.addEventListener('click', () => choose(item.url));
                grid.appendChild(button);
            });
        };
        const load = async () => {
            status.textContent = 'Loading media...';
            try {
                const response = await fetch(mediaIndexUrl + '?type=image', { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Media library could not be loaded.');
                const data = await response.json();
                render(data.items || []);
                status.textContent = '';
            } catch (error) {
                status.textContent = error.message || 'Media library could not be loaded.';
            }
        };
        document.querySelectorAll('[data-seo-media-open]').forEach((button) => {
            button.addEventListener('click', () => {
                target = document.getElementById(button.dataset.target || '');
                if (!target) return;
                modal.classList.add('is-open');
                load();
            });
            button.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    button.click();
                }
            });
        });
        document.querySelectorAll('[data-seo-media-close]').forEach((button) => button.addEventListener('click', close));
        document.querySelector('[data-seo-media-upload-trigger]')?.addEventListener('click', () => file.click());
        file?.addEventListener('change', async () => {
            if (!file.files.length) return;
            status.textContent = 'Uploading...';
            const body = new FormData();
            body.append('image', file.files[0]);
            try {
                const response = await fetch(mediaStoreUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': uploadForm.querySelector('input[name="_token"]').value,
                    },
                    body,
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(data.message || 'Upload failed.');
                choose(data.media.url);
            } catch (error) {
                status.textContent = error.message || 'Upload failed.';
            } finally {
                file.value = '';
            }
        });
        document.querySelectorAll('input[name="default_og_image"], input[name="social_image"], input[name="organization_logo"]').forEach((input) => {
            input.addEventListener('input', () => updatePreview(input));
        });
    });
    </script>
</div>
