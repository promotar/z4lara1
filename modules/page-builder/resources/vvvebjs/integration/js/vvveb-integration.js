(() => {
    const config = window.Z4VvvebConfig;

    if (!config || !window.Vvveb) {
        return;
    }

    const page = config.page;
    let documentVersion = page.documentVersion || '';
    let staleDocument = false;
    const topPanel = document.querySelector('#top-panel');
    const logo = document.querySelector('#logo');

    registerFrontendMenuComponent();
    registerGlobalZIndexProperty();

    if (logo) {
        const brand = document.createElement('a');
        brand.className = 'z4-vvveb-brand float-start';
        brand.href = config.indexUrl;
        brand.innerHTML = `${escapeHtml(config.siteName || '')} <small>VvvebJs</small>`;
        logo.replaceWith(brand);
    }

    const modalMarkup = `
        <div class="modal fade z4-vvveb-settings" id="z4-vvveb-settings" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Page settings</h5><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body"><div class="z4-vvveb-settings-grid">
                    <label>Title<input class="form-control" name="title" value="${escapeHtml(page.title || '')}"></label>
                    <label>Slug<input class="form-control" name="slug" value="${escapeHtml(page.slug || '')}"></label>
                    <label>Type<select class="form-select" name="content_type">${options(['page', 'header', 'footer', 'block'], page.contentType)}</select></label>
                    <label>Status<select class="form-select" name="status">${options(['draft', 'published'], page.status)}</select></label>
                    <label>Block key<input class="form-control" name="block_key" value="${escapeHtml(page.blockKey || '')}"></label>
                    <label>Sort order<input class="form-control" type="number" name="sort_order" value="${Number(page.sortOrder || 0)}"></label>
                    <div class="wide" data-z4-seo-meta></div>
                    <div class="wide"><strong>Revisions</strong><div class="list-group mt-2" data-vvveb-revisions><span class="text-muted">Loading…</span></div></div>
                </div></div>
                <div class="modal-footer"><a class="btn btn-outline-secondary me-auto" href="${config.indexUrl}">All pages</a><a class="btn btn-outline-primary" target="_blank" href="${config.previewUrl}">Preview</a><button class="btn btn-primary" data-bs-dismiss="modal">Done</button></div>
            </div></div>
        </div>`;
    document.body.insertAdjacentHTML('beforeend', modalMarkup);

    if (topPanel) {
        const actions = topPanel.querySelector('.float-end.me-3');
        const settings = document.createElement('button');
        settings.type = 'button';
        settings.className = 'btn btn-light btn-sm me-2';
        settings.innerHTML = '<i class="icon-settings-outline"></i> Settings';
        settings.addEventListener('click', () => bootstrap.Modal.getOrCreateInstance(document.querySelector('#z4-vvveb-settings')).show());
        actions?.prepend(settings);

        const preview = topPanel.querySelector('.btn-preview-url');
        if (preview) preview.href = config.previewUrl;
    }

    Vvveb.Builder.saveAjax = async (data, url, callback, error) => {
        if (!data.html) {
            data.html = Vvveb.Builder.getHtml();
        }

        const payload = Object.assign({}, data, settingsPayload(), {
            _token: config.csrfToken,
            document_version: documentVersion,
        });

        const body = new URLSearchParams();
        Object.entries(payload).forEach(([key, value]) => {
            if (value !== undefined && value !== null) body.append(key, value);
        });

        let response;
        try {
            response = await fetch(url || config.saveUrl, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
                credentials: 'same-origin',
                body,
            });
        } catch (networkError) {
            displayToast('bg-danger', 'Error', 'Network error while saving.');
            error?.(networkError);
            return;
        }

        let parsed = {};
        try { parsed = await response.json(); } catch (_) {}

        if (!response.ok) {
            if (response.status === 409) {
                staleDocument = true;
                displayToast('bg-warning', 'Reload required', parsed.message || 'This editor is out of date, reload the page.');
            } else {
                displayToast('bg-danger', 'Error saving!', parsed.message || 'The page could not be saved.');
            }
            error?.(parsed);
            return;
        }

        if (parsed.document_version) {
            documentVersion = parsed.document_version;
        }

        // Leave inline text editing cleanly so the canvas stays editable.
        if (Vvveb.WysiwygEditor && Vvveb.WysiwygEditor.isActive) {
            try { Vvveb.WysiwygEditor.destroy(Vvveb.Builder.texteditEl); } catch (_) {}
        }
        Vvveb.Builder.texteditEl = null;

        const selectBox = document.getElementById('select-box');
        if (selectBox) {
            selectBox.classList.remove('text-edit');
            selectBox.style.display = 'none';
        }

        Vvveb.Undo.reset();
        document.querySelectorAll('#top-panel .save-btn').forEach(el => el.setAttribute('disabled', 'true'));

        callback?.(parsed);
    };

    /*
     * Keep the save button usable after the first save: the vendor resets the
     * undo stack on save, which can leave the button disabled after new edits.
     */
    const enableSaveButtons = () => {
        document.querySelectorAll("#top-panel .save-btn").forEach(el => el.removeAttribute("disabled"));
    };

    const bindSaveEnablers = () => {
        const body = Vvveb.Builder.frameBody;

        if (!body || body.__artSaveEnable) return;

        body.__artSaveEnable = true;
        ["input", "change", "keyup", "paste", "drop", "mouseup"].forEach(type => {
            body.addEventListener(type, enableSaveButtons, true);
        });

        /* Keep the element navigator in sync with structural changes. */
        const refreshNavigatorTree = () => {
            try { Vvveb.TreeList && Vvveb.TreeList.loadComponents(); } catch (error) {}
        };

        ["vvveb.undo.add", "vvveb.undo.restore"].forEach(type => {
            body.addEventListener(type, () => window.setTimeout(refreshNavigatorTree, 60));
        });

        if (!body.__artTreeObserver && window.MutationObserver) {
            let timer = null;
            body.__artTreeObserver = new MutationObserver(() => {
                window.clearTimeout(timer);
                timer = window.setTimeout(refreshNavigatorTree, 120);
            });
            body.__artTreeObserver.observe(body, {childList: true, subtree: true});
        }
    };

    window.addEventListener("vvveb.iframe.loaded", bindSaveEnablers);
    bindSaveEnablers();
    for (const reusable of config.reusables || []) {
        const key = `site/${reusable.type}-${reusable.id}`;
        const registry = reusable.type === 'section' ? Vvveb.Sections : Vvveb.Blocks;
        const groups = reusable.type === 'section' ? Vvveb.SectionsGroup : Vvveb.BlocksGroup;
        registry.add(key, {name: reusable.name, image: '/page-builder-assets/v5/libs/builder/icons/panel.svg', html: reusable.html});
        groups['Site reusable'] ||= [];
        groups['Site reusable'].push(key);
    }
    Vvveb.Builder.loadSectionGroups();
    Vvveb.Builder.loadBlockGroups();

    const settingsModal = document.querySelector('#z4-vvveb-settings');
    settingsModal.addEventListener('show.bs.modal', loadRevisions);
    settingsModal.addEventListener('show.bs.modal', loadSeoMeta);

    function loadSeoMeta() {
        const cfg = config.seoMeta;
        const host = settingsModal?.querySelector('[data-z4-seo-meta]');
        if (!cfg || !host) return;
        if (!host.dataset.loaded) host.textContent = cfg.labels?.loading || '';
        fetch(cfg.url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(r => r.json())
            .then(data => {
                const m = data.meta || {};
                const labels = cfg.labels || {};
                const esc = (value) => escapeHtml(String(value ?? ''));
                const robotsIndex = m.robots_index === true ? '1' : (m.robots_index === false ? '0' : '');
                const robotsFollow = m.robots_follow === true ? '1' : (m.robots_follow === false ? '0' : '');
                host.innerHTML = `
                    <div class="border rounded p-3 mt-2">
                        <strong>${esc(labels.title)}</strong>
                        <input type="hidden" name="seo_meta[locale]" value="${esc(cfg.locale)}">
                        <div class="row g-2 mt-1">
                            <label class="col-md-6">${esc(labels.seo_title)}<input class="form-control" name="seo_meta[title]" value="${esc(m.title)}"></label>
                            <label class="col-md-6">${esc(labels.focus_keyword)}<input class="form-control" name="seo_meta[focus_keyword]" value="${esc(m.focus_keyword)}"></label>
                            <label class="col-12">${esc(labels.description)}<textarea class="form-control" rows="2" name="seo_meta[description]">${esc(m.description)}</textarea></label>
                            <label class="col-md-6">${esc(labels.canonical)}<input class="form-control" name="seo_meta[canonical]" value="${esc(m.canonical)}"></label>
                            <label class="col-md-6">${esc(labels.og_image)}<input class="form-control" name="seo_meta[og_image]" value="${esc(m.og_image)}"></label>
                            <label class="col-md-3">${esc(labels.robots_index)}<select class="form-select" name="seo_meta[robots_index]"><option value="">${esc(labels.use_default)}</option><option value="1" ${robotsIndex === '1' ? 'selected' : ''}>${esc(labels.index)}</option><option value="0" ${robotsIndex === '0' ? 'selected' : ''}>${esc(labels.noindex)}</option></select></label>
                            <label class="col-md-3">${esc(labels.robots_follow)}<select class="form-select" name="seo_meta[robots_follow]"><option value="">${esc(labels.use_default)}</option><option value="1" ${robotsFollow === '1' ? 'selected' : ''}>${esc(labels.follow)}</option><option value="0" ${robotsFollow === '0' ? 'selected' : ''}>${esc(labels.nofollow)}</option></select></label>
                            <label class="col-md-6">${esc(labels.og_title)}<input class="form-control" name="seo_meta[og_title]" value="${esc(m.og_title)}"></label>
                            <label class="col-12">${esc(labels.og_description)}<textarea class="form-control" rows="2" name="seo_meta[og_description]">${esc(m.og_description)}</textarea></label>
                            <label class="col-12">${esc(labels.schema_json)}<textarea class="form-control" rows="3" name="seo_meta[schema_json]">${m.schema_json ? esc(JSON.stringify(m.schema_json, null, 2)) : ''}</textarea></label>
                        </div>
                    </div>`;
                host.dataset.loaded = '1';
            })
            .catch(() => { if (host) host.textContent = cfg.labels?.loading || ''; });
    }

    if (typeof MediaModal === 'function') {
        const mediaModalPrototype = MediaModal.prototype;
        const originalGallery = mediaModalPrototype.initGallery;

        mediaModalPrototype.initGallery = function () {
            window.mediaScanUrl = config.mediaUrl;
            return originalGallery.call(this);
        };

        mediaModalPrototype.onUpload = async function (event) {
            const files = Array.from(event.target.files || []);
            if (!files.length || !Vvveb.MediaModal) return;

            Vvveb.MediaModal.showUploadLoading();

            try {
                for (const file of files) {
                    const body = new FormData();
                    body.append('media', file);

                    const response = await fetch(config.mediaUploadUrl, {
                        method: 'POST',
                        headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrfToken},
                        body,
                        credentials: 'same-origin'
                    });
                    const data = await response.json().catch(() => ({}));

                    if (!response.ok || !data?.media) {
                        throw new Error(data?.message || 'Upload failed');
                    }

                    const media = data.media;
                    const mediaUrl = new URL(String(media.media_url || media.url || ''), window.location.origin);
                    if (!mediaUrl.pathname.startsWith('/storage/')) {
                        throw new Error('The media library returned an invalid URL.');
                    }

                    const platformMediaPath = mediaUrl.pathname;

                    const item = Vvveb.MediaModal.addFile({
                        name: media.name || file.name,
                        type: 'file',
                        path: platformMediaPath.slice(1),
                        size: file.size || 1
                    }, true);
                    item.scrollIntoView({behavior: 'smooth', block: 'center'});
                }
            } catch (error) {
                displayToast('bg-danger', 'Media', error?.message || 'Upload failed');
            } finally {
                event.target.value = '';
                Vvveb.MediaModal.hideUploadLoading();
            }
        };
    }

    let lastSnapshot = '';
    window.setInterval(() => {
        if (staleDocument || !window.FrameDocument || !Vvveb.Builder?.getHtml) return;
        const html = Vvveb.Builder.getHtml();
        if (html === lastSnapshot) return;
        lastSnapshot = html;
        fetch(config.saveUrl, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
            credentials: 'same-origin',
            body: new URLSearchParams({...settingsPayload(), _token: config.csrfToken, document_version: documentVersion, html, autosave: '1'})
        }).then(async response => {
            const data = await response.json().catch(() => ({}));
            if (response.status === 409) {
                staleDocument = true;
                displayToast('bg-danger', 'Reload required', data.message || 'This editor is out of date.');
                return;
            }
            if (response.ok && data.document_version) documentVersion = data.document_version;
        }).catch(() => {});
    }, 60000);

    function settingsPayload() {
        const modal = document.querySelector('#z4-vvveb-settings');
        return Object.fromEntries([...modal.querySelectorAll('[name]')].map(input => [input.name, input.value]));
    }

    function registerGlobalZIndexProperty() {
        const components = Vvveb.Components?._components;
        if (!components) return;

        Object.values(components).forEach(component => {
            if (!component || !Array.isArray(component.properties)) return;
            if (component.properties.some(property => property?.key === 'z-index')) return;

            component.properties.push(
                {
                    name: false,
                    key: 'layering_header',
                    section: 'advanced',
                    sort: 89,
                    inputtype: SectionInput,
                    data: {header: 'Layering', expanded: true}
                },
                {
                    name: 'Z-index',
                    key: 'z-index',
                    htmlAttr: 'style',
                    section: 'advanced',
                    sort: 90,
                    col: 12,
                    inline: false,
                    inputtype: NumberInput,
                    data: {step: 1}
                }
            );

            component.properties.sort((first, second) => (first.sort || 0) - (second.sort || 0));
        });
    }

    function registerFrontendMenuComponent() {
        const menus = Array.isArray(config.frontendMenus) ? config.frontendMenus : [];
        const firstKey = menus[0]?.value || 'platform.frontend';
        const menuOptions = menus.length
            ? menus.map(menu => ({value: menu.value, text: menu.name || menu.value}))
            : [{value: firstKey, text: 'Frontend Menu'}];
        const select = (name, key, attribute, options, extra = {}) => ({
            name,
            key,
            htmlAttr: attribute,
            inputtype: SelectInput,
            inline: false,
            data: {options},
            ...extra
        });
        const unit = (name, key, attribute, defaultValue, extra = {}) => ({
            name,
            key,
            htmlAttr: attribute,
            inputtype: CssUnitInput,
            inline: false,
            defaultValue,
            ...extra
        });
        const color = (name, key, attribute, extra = {}) => ({
            name,
            key,
            htmlAttr: attribute,
            inputtype: ColorInput,
            inline: true,
            ...extra
        });

        Vvveb.Components.extend('html/navbar', 'site/frontend-menu', {
            name: 'Frontend Menu',
            attributes: ['data-platform-menu-key'],
            image: 'icons/navbar.svg',
            stylesheets: [{
                src: `${config.assetBase}/integration/css/frontend-menu.css`,
                mustHaveElement: '[data-platform-menu-key]'
            }],
            html: frontendMenuMarkup(firstKey),
            properties: [
                {name: false, key: 'frontend_menu_layout_header', inputtype: SectionInput, data: {header: 'Menu & Layout'}},
                select('Frontend menu', 'frontend-menu-key', 'data-platform-menu-key', menuOptions, {col: 12}),
                select('Layout', 'frontend-menu-layout', 'data-platform-menu-layout', [
                    {value: 'horizontal', text: 'Horizontal'},
                    {value: 'vertical', text: 'Vertical'},
                    {value: 'offcanvas', text: 'Off-canvas'}
                ], {col: 6}),
                select('Menu icon', 'frontend-menu-icon', 'data-platform-menu-icon', [
                    {value: 'bars', text: 'Hamburger'},
                    {value: 'compact', text: 'Compact bars'},
                    {value: 'dots', text: 'Three dots'},
                    {value: 'grid', text: 'Grid'}
                ], {col: 6}),
                select('Side', 'frontend-menu-side', 'data-platform-menu-side', [
                    {value: 'end', text: 'End'},
                    {value: 'start', text: 'Start'}
                ], {col: 6}),
                unit('Panel width', 'frontend-menu-offcanvas-width', 'data-platform-menu-offcanvas-width', '320px', {col: 6}),

                {name: false, key: 'frontend_menu_typography_header', inputtype: SectionInput, data: {header: 'Typography', expanded: false}},
                select('Font', 'frontend-menu-font-family', 'data-platform-menu-font-family', [
                    {value: 'inherit', text: 'Theme default'},
                    {value: 'system-ui', text: 'System UI'},
                    {value: 'Arial', text: 'Arial'},
                    {value: 'Helvetica', text: 'Helvetica'},
                    {value: 'Tahoma', text: 'Tahoma'},
                    {value: 'Verdana', text: 'Verdana'},
                    {value: 'Georgia', text: 'Georgia'},
                    {value: 'Times New Roman', text: 'Times New Roman'}
                ], {col: 6}),
                select('Weight', 'frontend-menu-font-weight', 'data-platform-menu-font-weight', [
                    {value: '400', text: 'Regular'},
                    {value: '500', text: 'Medium'},
                    {value: '600', text: 'Semibold'},
                    {value: '700', text: 'Bold'}
                ], {col: 6}),
                unit('Font size', 'frontend-menu-font-size', 'data-platform-menu-font-size', '15px', {col: 6}),

                {name: false, key: 'frontend_menu_colors_header', inputtype: SectionInput, data: {header: 'Colors', expanded: false}},
                color('Text', 'frontend-menu-text-color', 'data-platform-menu-text-color', {col: 6}),
                color('Background', 'frontend-menu-background', 'data-platform-menu-background', {col: 6}),
                color('Hover text', 'frontend-menu-hover-color', 'data-platform-menu-hover-color', {col: 6}),
                color('Hover background', 'frontend-menu-hover-background', 'data-platform-menu-hover-background', {col: 6}),
                color('Submenu', 'frontend-menu-submenu-background', 'data-platform-menu-submenu-background', {col: 6}),

                {name: false, key: 'frontend_menu_spacing_header', inputtype: SectionInput, data: {header: 'Item Spacing', expanded: false}},
                unit('Item margin', 'frontend-menu-item-margin', 'data-platform-menu-item-margin', '0px', {col: 6}),
                unit('Item padding', 'frontend-menu-item-padding', 'data-platform-menu-item-padding', '12px', {col: 6})
            ],
            init(node) {
                applyFrontendMenuDesign(node);
                const toggle = node.querySelector('.platform-menu-toggle');
                if (toggle && !toggle.dataset.previewBound) {
                    toggle.dataset.previewBound = '1';
                    toggle.addEventListener('click', event => {
                        event.preventDefault();
                        node.classList.toggle('is-preview-open');
                    });
                }
                const close = node.querySelector('.platform-menu-close');
                if (close && !close.dataset.previewBound) {
                    close.dataset.previewBound = '1';
                    close.addEventListener('click', event => {
                        event.preventDefault();
                        node.classList.remove('is-preview-open');
                    });
                }
            },
            onChange(node) {
                applyFrontendMenuDesign(node);
                return node;
            }
        });

        Vvveb.ComponentsGroup['Site'] ||= [];
        if (!Vvveb.ComponentsGroup['Site'].includes('site/frontend-menu')) {
            Vvveb.ComponentsGroup['Site'].unshift('site/frontend-menu');
        }
        Vvveb.Builder.loadControlGroups();
    }

    function frontendMenuMarkup(key) {
        return `<nav class="navbar platform-menu-component" data-platform-menu-key="${escapeHtml(key)}" data-platform-menu-layout="horizontal" data-platform-menu-icon="bars" data-platform-menu-side="end" data-platform-menu-font-family="inherit" data-platform-menu-font-size="15px" data-platform-menu-font-weight="500" data-platform-menu-text-color="#1f2937" data-platform-menu-background="#ffffff" data-platform-menu-hover-color="#991b1b" data-platform-menu-hover-background="#fef2f2" data-platform-menu-submenu-background="#ffffff" data-platform-menu-item-margin="0px" data-platform-menu-item-padding="12px" data-platform-menu-offcanvas-width="320px">
            <button type="button" class="platform-menu-toggle" aria-label="Preview menu"><span class="platform-menu-icon platform-menu-icon-bars" aria-hidden="true"><i></i><i></i><i></i><i></i></span></button>
            <div class="platform-menu-surface"><button type="button" class="platform-menu-close" aria-label="Close">&times;</button><div class="platform-menu-items">${frontendMenuItemsMarkup(key)}</div></div>
        </nav>`;
    }

    function frontendMenuItemsMarkup(key) {
        const items = config.frontendMenuItems?.[key] || [];
        if (!items.length) return '<span class="platform-menu-empty">This frontend menu is empty.</span>';

        return items.map(item => {
            const children = Array.isArray(item.children) ? item.children : [];
            const label = escapeHtml(item.label || 'Menu item');
            const icon = item.icon_html || '';
            const link = item.href
                ? `<a href="${escapeHtml(item.href)}" target="${item.target === '_blank' ? '_blank' : '_self'}">${icon}${label}</a>`
                : `<span class="platform-menu-link">${icon}${label}</span>`;
            if (!children.length) return link;
            return `<span class="platform-menu-item platform-menu-item-has-children">${link}<span class="platform-submenu">${children.map(child => frontendMenuPreviewItem(child)).join('')}</span></span>`;
        }).join('');
    }

    function frontendMenuPreviewItem(item) {
        const children = Array.isArray(item.children) ? item.children : [];
        const label = escapeHtml(item.label || 'Menu item');
        const icon = item.icon_html || '';
        const link = item.href ? `<a href="${escapeHtml(item.href)}">${icon}${label}</a>` : `<span class="platform-menu-link">${icon}${label}</span>`;
        return children.length
            ? `<span class="platform-menu-item platform-menu-item-has-children">${link}<span class="platform-submenu">${children.map(child => frontendMenuPreviewItem(child)).join('')}</span></span>`
            : link;
    }

    function applyFrontendMenuDesign(node) {
        if (!node?.matches?.('[data-platform-menu-key]')) return;
        const key = node.getAttribute('data-platform-menu-key') || 'platform.frontend';
        const items = node.querySelector('.platform-menu-items');
        if (items) items.innerHTML = frontendMenuItemsMarkup(key);

        const icon = node.getAttribute('data-platform-menu-icon') || 'bars';
        const iconNode = node.querySelector('.platform-menu-icon');
        if (iconNode) iconNode.className = `platform-menu-icon platform-menu-icon-${icon}`;

        const variables = {
            '--platform-menu-font-family': 'data-platform-menu-font-family',
            '--platform-menu-font-size': 'data-platform-menu-font-size',
            '--platform-menu-font-weight': 'data-platform-menu-font-weight',
            '--platform-menu-color': 'data-platform-menu-text-color',
            '--platform-menu-background': 'data-platform-menu-background',
            '--platform-menu-hover-color': 'data-platform-menu-hover-color',
            '--platform-menu-hover-background': 'data-platform-menu-hover-background',
            '--platform-menu-submenu-background': 'data-platform-menu-submenu-background',
            '--platform-menu-item-margin': 'data-platform-menu-item-margin',
            '--platform-menu-item-padding': 'data-platform-menu-item-padding',
            '--platform-menu-offcanvas-width': 'data-platform-menu-offcanvas-width'
        };
        Object.entries(variables).forEach(([variable, attribute]) => {
            const value = node.getAttribute(attribute);
            if (value) {
                node.style.setProperty(variable, value);
            } else {
                node.style.removeProperty(variable);
            }
        });
    }

    function loadRevisions() {
        const host = document.querySelector('[data-vvveb-revisions]');
        fetch(config.revisionsUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(response => response.json())
            .then(data => {
                host.innerHTML = data.revisions.length ? data.revisions.map(revision => `
                    <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between" data-restore="${revision.restore_url}">
                        <span>${escapeHtml(revision.title)}</span><small>${escapeHtml(revision.created_at || '')}</small>
                    </button>`).join('') : '<span class="text-muted">No revisions yet.</span>';
                host.querySelectorAll('[data-restore]').forEach(button => button.addEventListener('click', () => {
                    if (!window.confirm('Restore this revision?')) return;
                    fetch(button.dataset.restore, {method: 'POST', headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrfToken}, credentials: 'same-origin'})
                        .then(response => { if (!response.ok) throw new Error('Restore failed'); return response.json(); })
                        .then(() => window.location.reload())
                        .catch(() => displayToast('bg-danger', 'Revisions', 'Restore failed'));
                }));
            }).catch(() => { host.innerHTML = '<span class="text-danger">Could not load revisions.</span>'; });
    }

    function options(values, selected) {
        return values.map(value => `<option value="${value}" ${value === selected ? 'selected' : ''}>${value[0].toUpperCase() + value.slice(1)}</option>`).join('');
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = String(value);
        return div.innerHTML;
    }
})();

/* --------------------------------------------------------------------------
 * Editor-only preview styles (art-editor-preview-styles).
 * Applied through adoptedStyleSheets on the canvas document so they are never
 * serialized into the saved page.
 * -------------------------------------------------------------------------- */
(function () {
    var CSS = [
        '.art-hero{--art-hero-h:380px !important}',
        '.art-hero__inner{min-height:380px !important}',
        '.art-hdr__mobile{display:flex !important;margin-top:8px}',
        '[data-platform-menu-key]:empty{',
        '  display:flex;align-items:center;justify-content:center;',
        '  min-height:46px;padding:6px 10px;border-radius:10px;',
        '  border:1px dashed rgba(120,132,150,.65);',
        '  background:repeating-linear-gradient(45deg,rgba(120,132,150,.06) 0 8px,transparent 8px 16px);',
        '}',
        '[data-platform-menu-key]:empty::after{',
        '  content:"";width:26px;height:18px;opacity:.45;background:currentColor;',
        '  -webkit-mask:url("data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'black\' stroke-width=\'2\' stroke-linecap=\'round\'><path d=\'M4 7h16M4 12h16M4 17h10\'/></svg>") center/contain no-repeat;',
        '  mask:url("data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'black\' stroke-width=\'2\' stroke-linecap=\'round\'><path d=\'M4 7h16M4 12h16M4 17h10\'/></svg>") center/contain no-repeat;',
        '}'
    ].join('');

    function apply() {
        var frame = document.getElementById('iframe1') || document.querySelector('iframe');

        if (!frame || !frame.contentDocument) {
            return false;
        }

        var doc = frame.contentDocument;

        if (doc.__artEditorPreviewStyles) {
            return true;
        }

        try {
            var Sheet = frame.contentWindow.CSSStyleSheet;
            var sheet = new Sheet();
            sheet.replaceSync(CSS);
            doc.adoptedStyleSheets = [].concat(doc.adoptedStyleSheets || [], [sheet]);
            doc.__artEditorPreviewStyles = true;

            return true;
        } catch (error) {
            return false;
        }
    }

    var attempts = 0;
    var timer = window.setInterval(function () {
        attempts++;

        if (apply() || attempts > 60) {
            window.clearInterval(timer);
        }
    }, 400);

    var frame = document.getElementById('iframe1');

    if (frame) {
        frame.addEventListener('load', function () {
            attempts = 0;
            window.setTimeout(apply, 250);
        });
    }
})();