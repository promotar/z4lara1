(function () {
    'use strict';

    function init() {
        var form = document.querySelector('[data-seo-hs-form]');
        if (!form) {
            return;
        }

        var raw = form.querySelector('#seo-hs-targets-raw');
        var showOn = form.querySelector('[data-seo-hs-show-on]');
        var panel = form.querySelector('[data-seo-hs-panel]');
        if (!raw || !showOn || !panel) {
            return;
        }

        var selectedEl = panel.querySelector('[data-seo-hs-selected]');
        var resultsEl = panel.querySelector('[data-seo-hs-results]');
        var searchEl = panel.querySelector('[data-seo-hs-search]');
        var kindEl = panel.querySelector('[data-seo-hs-kind]');
        var pathEl = panel.querySelector('[data-seo-hs-path]');
        var addPathBtn = panel.querySelector('[data-seo-hs-add-path]');
        var errorEl = panel.querySelector('[data-seo-hs-error]');
        var searchUrl = panel.getAttribute('data-seo-hs-search-url') || '';
        var emptyLabel = panel.getAttribute('data-seo-hs-empty') || 'No results';
        var pathInvalidLabel = panel.getAttribute('data-seo-hs-path-invalid') || 'Invalid path';
        var removeLabel = panel.getAttribute('data-seo-hs-remove') || 'Remove';

        var targets = [];
        var results = [];
        var searchTimer = null;
        var searchRequest = 0;

        function normalizeTarget(item) {
            if (!item || typeof item !== 'object') {
                return null;
            }
            if (item.kind === 'route' && item.value) {
                return {
                    kind: 'route',
                    value: String(item.value),
                    label: String(item.label || item.value),
                    path: item.path ? String(item.path) : null
                };
            }
            if (item.kind === 'content' && item.type && Number(item.id) > 0) {
                return {
                    kind: 'content',
                    type: String(item.type),
                    id: Number(item.id),
                    label: String(item.label || ('#' + item.id)),
                    path: item.path ? String(item.path) : null,
                    url: item.url ? String(item.url) : null
                };
            }
            if (item.kind === 'path' && (item.value || item.path)) {
                var path = String(item.value || item.path);
                return { kind: 'path', value: path, label: String(item.label || path) };
            }
            return null;
        }

        function keyFor(item) {
            if (item.kind === 'route') {
                return 'route:' + item.value;
            }
            if (item.kind === 'content') {
                return 'content:' + item.type + ':' + item.id;
            }
            return 'path:' + (item.value || '');
        }

        try {
            var parsed = JSON.parse(raw.value || '[]');
            if (Array.isArray(parsed)) {
                parsed.forEach(function (entry) {
                    if (typeof entry === 'string') {
                        if (entry.indexOf('route:') === 0) {
                            entry = { kind: 'route', value: entry.slice(6), label: entry.slice(6) };
                        } else if (entry.indexOf('path:') === 0) {
                            entry = { kind: 'path', value: entry.slice(5), label: entry.slice(5) };
                        }
                    }
                    var normalized = normalizeTarget(entry);
                    if (normalized) {
                        targets.push(normalized);
                    }
                });
            }
        } catch (e) {
            targets = [];
        }

        form.classList.add('seo-hs-js-ready');

        function clearNode(node) {
            while (node.firstChild) {
                node.removeChild(node.firstChild);
            }
        }

        function syncRaw() {
            raw.value = JSON.stringify(targets);
        }

        function hasTarget(item) {
            var key = keyFor(item);
            return targets.some(function (target) {
                return keyFor(target) === key;
            });
        }

        function renderSelected() {
            clearNode(selectedEl);
            targets.forEach(function (target, index) {
                var chip = document.createElement('span');
                chip.className = 'seo-hs-chip';
                var label = document.createElement('span');
                label.textContent = target.label || target.value || ('#' + (target.id || ''));
                chip.appendChild(label);
                if (target.path && target.path !== target.label) {
                    var meta = document.createElement('small');
                    meta.textContent = target.path;
                    chip.appendChild(meta);
                }
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.setAttribute('aria-label', removeLabel);
                remove.textContent = '×';
                remove.addEventListener('click', function () {
                    targets.splice(index, 1);
                    syncRaw();
                    renderSelected();
                    renderResults();
                });
                chip.appendChild(remove);
                selectedEl.appendChild(chip);
            });
            syncRaw();
        }

        function renderResults() {
            clearNode(resultsEl);
            if (!results.length) {
                var empty = document.createElement('div');
                empty.className = 'seo-hs-empty';
                empty.textContent = emptyLabel;
                resultsEl.appendChild(empty);
                return;
            }
            results.forEach(function (item) {
                var target = normalizeTarget(item);
                if (!target) {
                    return;
                }
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'seo-hs-result';
                button.disabled = hasTarget(target);

                var title = document.createElement('strong');
                title.textContent = target.label || target.value || ('#' + target.id);
                button.appendChild(title);

                var metaParts = [];
                if (item.type_label) {
                    metaParts.push(String(item.type_label));
                }
                if (item.path && item.path !== target.label) {
                    metaParts.push(String(item.path));
                }
                if (metaParts.length) {
                    var meta = document.createElement('small');
                    meta.textContent = metaParts.join(' — ');
                    button.appendChild(meta);
                }

                button.addEventListener('click', function () {
                    if (hasTarget(target)) {
                        return;
                    }
                    targets.push(target);
                    renderSelected();
                    renderResults();
                });
                resultsEl.appendChild(button);
            });
        }

        function runSearch() {
            if (!searchUrl) {
                return;
            }
            var requestId = ++searchRequest;
            var q = searchEl ? searchEl.value.trim() : '';
            var kind = kindEl ? kindEl.value : 'all';
            var url = searchUrl + '?q=' + encodeURIComponent(q) + '&kind=' + encodeURIComponent(kind);
            fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (response) {
                    return response.ok ? response.json() : { results: [] };
                })
                .then(function (payload) {
                    if (requestId !== searchRequest) {
                        return;
                    }
                    results = Array.isArray(payload.results) ? payload.results : [];
                    renderResults();
                })
                .catch(function () {
                    if (requestId === searchRequest) {
                        results = [];
                        renderResults();
                    }
                });
        }

        function syncPanel() {
            panel.hidden = showOn.value !== 'selected';
            if (!panel.hidden && !results.length) {
                runSearch();
            }
        }

        showOn.addEventListener('change', syncPanel);

        if (searchEl) {
            searchEl.addEventListener('input', function () {
                if (searchTimer) {
                    window.clearTimeout(searchTimer);
                }
                searchTimer = window.setTimeout(runSearch, 220);
            });
            searchEl.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    if (searchTimer) {
                        window.clearTimeout(searchTimer);
                    }
                    runSearch();
                }
            });
        }
        if (kindEl) {
            kindEl.addEventListener('change', runSearch);
        }

        if (addPathBtn && pathEl) {
            addPathBtn.addEventListener('click', function () {
                var value = pathEl.value.trim();
                if (!value || value.charAt(0) !== '/' || value.indexOf('..') !== -1) {
                    if (errorEl) {
                        errorEl.textContent = pathInvalidLabel;
                        errorEl.hidden = false;
                    }
                    return;
                }
                if (errorEl) {
                    errorEl.hidden = true;
                }
                var target = { kind: 'path', value: value, label: value };
                if (!hasTarget(target)) {
                    targets.push(target);
                    renderSelected();
                    renderResults();
                }
                pathEl.value = '';
            });
            pathEl.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    addPathBtn.click();
                }
            });
        }

        renderSelected();
        syncPanel();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
