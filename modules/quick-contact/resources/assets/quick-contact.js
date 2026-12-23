(() => {
    'use strict';

    if (window.__z4QuickContactLoaded) {
        return;
    }
    window.__z4QuickContactLoaded = true;

    const ICONS = {
        whatsapp: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>',
        location: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/></svg>'
    };

    const SAFE_URL = /^https?:\/\//i;
    const POPUP_SEEN_KEY = 'z4qc_popup_seen_v1';

    const boot = async () => {
        let payload;
        try {
            const response = await fetch('/quick-contact/config', {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store'
            });
            if (!response.ok) {
                return;
            }
            payload = await response.json();
        } catch (error) {
            return;
        }

        if (!payload || !payload.ok || !payload.data || !payload.data.enabled) {
            return;
        }

        build(payload.data);
    };

    const build = (config) => {
        if (document.querySelector('[data-z4-quick-contact]')) {
            return;
        }

        const whatsappUrl = typeof config.whatsapp_url === 'string' && SAFE_URL.test(config.whatsapp_url) ? config.whatsapp_url : '';
        const locationUrl = typeof config.location_url === 'string' && SAFE_URL.test(config.location_url) ? config.location_url : '';
        if (!whatsappUrl && !locationUrl) {
            return;
        }

        const strings = config.strings || {};
        const dock = document.createElement('div');
        dock.className = 'z4qc-dock';
        dock.dataset.z4QuickContact = '1';
        dock.dataset.chatActive = '0';
        dock.dataset.side = 'right';

        const popup = document.createElement('div');
        popup.className = 'z4qc-popup';
        popup.setAttribute('role', 'status');
        popup.setAttribute('aria-live', 'polite');
        popup.setAttribute('dir', config.dir === 'ltr' ? 'ltr' : 'rtl');

        const popupText = document.createElement('p');
        popupText.textContent = String(strings.popup || '');

        const popupClose = document.createElement('button');
        popupClose.type = 'button';
        popupClose.className = 'z4qc-popup-close';
        popupClose.setAttribute('aria-label', String(strings.popup_close || 'Close'));
        popupClose.textContent = '×';
        popup.append(popupText, popupClose);

        let popupTimer = 0;
        const hidePopup = () => {
            window.clearTimeout(popupTimer);
            popup.classList.remove('is-visible');
        };
        popupClose.addEventListener('click', hidePopup);

        const actions = document.createElement('div');
        actions.className = 'z4qc-actions';

        const makeLink = (url, className, icon, label) => {
            const link = document.createElement('a');
            link.className = 'z4qc-btn ' + className;
            link.href = url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.setAttribute('aria-label', label);
            link.title = label;
            link.innerHTML = icon;
            link.addEventListener('click', hidePopup);
            return link;
        };

        if (whatsappUrl) {
            actions.append(makeLink(
                whatsappUrl,
                'z4qc-btn-whatsapp',
                ICONS.whatsapp,
                String(strings.whatsapp_label || 'WhatsApp')
            ));
        }
        if (locationUrl) {
            actions.append(makeLink(
                locationUrl,
                'z4qc-btn-location',
                ICONS.location,
                String(strings.location_label || 'Location')
            ));
        }

        dock.append(popup, actions);
        document.body.append(dock);

        if (popupText.textContent.trim() !== '') {
            let seen = false;
            try {
                seen = window.sessionStorage.getItem(POPUP_SEEN_KEY) === '1';
            } catch (error) {
                seen = false;
            }
            if (!seen) {
                try {
                    window.sessionStorage.setItem(POPUP_SEEN_KEY, '1');
                } catch (error) {
                    // Storage may be blocked; show once for this page load.
                }
                window.setTimeout(() => {
                    popup.classList.add('is-visible');
                    popupTimer = window.setTimeout(hidePopup, 7500);
                }, 350);
            }
        }

        const getChatRect = () => {
            const launcher = document.getElementById('ui-chat-launcher');
            if (!launcher) {
                return null;
            }
            const style = window.getComputedStyle(launcher);
            if (launcher.hidden || style.display === 'none' || style.visibility === 'hidden') {
                return null;
            }
            const rect = launcher.getBoundingClientRect();
            if (rect.width <= 0 || rect.height <= 0) {
                return null;
            }
            if (rect.bottom <= 0 || rect.top >= window.innerHeight) {
                return null;
            }
            return rect;
        };

        let raf = 0;
        const syncPosition = () => {
            raf = 0;
            const viewportWidth = document.documentElement.clientWidth || window.innerWidth;
            const viewportHeight = document.documentElement.clientHeight || window.innerHeight;
            const chat = getChatRect();
            if (chat) {
                const gap = viewportWidth <= 640 ? 10 : 12;
                const dockHeight = dock.offsetHeight || 48;
                const bottom = Math.max(8, Math.round((viewportHeight - chat.bottom) + ((chat.height - dockHeight) / 2)));
                const chatOnRight = (chat.left + (chat.width / 2)) >= (viewportWidth / 2);
                dock.dataset.chatActive = '1';
                dock.style.bottom = bottom + 'px';
                if (chatOnRight) {
                    dock.dataset.side = 'right';
                    dock.style.left = 'auto';
                    dock.style.right = Math.max(8, Math.round(viewportWidth - chat.left + gap)) + 'px';
                } else {
                    dock.dataset.side = 'left';
                    dock.style.right = 'auto';
                    dock.style.left = Math.max(8, Math.round(chat.right + gap)) + 'px';
                }
            } else {
                dock.dataset.chatActive = '0';
                dock.dataset.side = 'right';
                dock.style.left = '';
                dock.style.right = '';
                dock.style.bottom = '';
            }
        };

        const scheduleSync = () => {
            if (!raf) {
                raf = window.requestAnimationFrame(syncPosition);
            }
        };

        window.addEventListener('resize', scheduleSync, { passive: true });
        window.addEventListener('orientationchange', scheduleSync, { passive: true });

        const observer = new MutationObserver((mutations) => {
            let relevant = false;
            for (const mutation of mutations) {
                if (mutation.type === 'attributes') {
                    if (mutation.target && mutation.target.id === 'ui-chat-launcher') {
                        relevant = true;
                        break;
                    }
                    continue;
                }
                if (mutation.type === 'childList') {
                    const nodes = [...mutation.addedNodes, ...mutation.removedNodes];
                    for (const node of nodes) {
                        if (node.nodeType !== 1) {
                            continue;
                        }
                        if (node.id === 'ui-chat-launcher' || (typeof node.querySelector === 'function' && node.querySelector('#ui-chat-launcher'))) {
                            relevant = true;
                            break;
                        }
                    }
                    if (relevant) {
                        break;
                    }
                }
            }
            if (relevant) {
                syncPosition();
            }
        });
        observer.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['class', 'style', 'hidden']
        });

        syncPosition();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
})();
