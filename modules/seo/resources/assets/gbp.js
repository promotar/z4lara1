(function () {
    'use strict';

    function init() {
        var accountInput = document.getElementById('gbp-lookup-account');
        var accountsSelect = document.querySelector('[data-gbp-accounts]');
        var optionsEl = document.querySelector('[data-gbp-location-options]');
        var linkSelectedBtn = document.querySelector('[data-gbp-link-selected]');
        var locationsForm = document.querySelector('[data-gbp-locations-form]');
        var statusEl = document.querySelector('[data-gbp-status]');

        function setStatus(message, isError) {
            if (!statusEl) {
                return;
            }
            statusEl.textContent = message || '';
            statusEl.hidden = !message;
            statusEl.classList.toggle('is-error', !!isError);
            statusEl.classList.toggle('is-success', !isError && !!message);
        }

        function loadJson(button, url) {
            var loadingText = button.getAttribute('data-loading') || '...';
            var original = button.textContent;
            button.disabled = true;
            button.textContent = loadingText;

            return fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (response) {
                return response.json().catch(function () {
                    return { ok: false, error: button.getAttribute('data-error') || '' };
                });
            }).then(function (data) {
                if (!data || !data.ok) {
                    throw new Error((data && data.error) || button.getAttribute('data-error') || '');
                }
                return data;
            }).finally(function () {
                button.disabled = false;
                button.textContent = original;
            });
        }

        function fillSelect(select, items, valueKey, labelBuilder, placeholder) {
            if (!select) {
                return;
            }
            while (select.firstChild) {
                select.removeChild(select.firstChild);
            }
            var placeholderOption = document.createElement('option');
            placeholderOption.value = '';
            placeholderOption.textContent = placeholder;
            select.appendChild(placeholderOption);

            items.forEach(function (item) {
                var option = document.createElement('option');
                option.value = item[valueKey] || '';
                option.textContent = labelBuilder(item);
                select.appendChild(option);
            });
        }

        function clearLocationOptions() {
            if (!optionsEl) {
                return;
            }
            optionsEl.innerHTML = '';
            optionsEl.hidden = true;
            if (linkSelectedBtn) {
                linkSelectedBtn.disabled = true;
            }
        }

        function updateLinkButton() {
            if (!linkSelectedBtn || !optionsEl) {
                return;
            }
            var checked = optionsEl.querySelectorAll('input[type=checkbox]:checked');
            linkSelectedBtn.disabled = checked.length === 0;
        }

        function renderLocationOptions(locations) {
            if (!optionsEl) {
                return;
            }
            while (optionsEl.firstChild) {
                optionsEl.removeChild(optionsEl.firstChild);
            }
            if (!locations.length) {
                optionsEl.hidden = true;
                updateLinkButton();
                return;
            }

            locations.forEach(function (item) {
                var label = document.createElement('label');
                label.className = 'gbp-location-option';

                var checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.value = item.name || '';
                checkbox.setAttribute('data-title', item.title || '');
                checkbox.setAttribute('data-address', item.address || '');
                checkbox.addEventListener('change', updateLinkButton);
                label.appendChild(checkbox);

                var content = document.createElement('span');
                content.className = 'gbp-location-option__content';

                var title = document.createElement('strong');
                title.textContent = item.title || item.name || '';
                content.appendChild(title);

                if (item.address) {
                    var address = document.createElement('small');
                    address.className = 'ana-sub';
                    address.textContent = item.address;
                    content.appendChild(address);
                }

                var name = document.createElement('small');
                name.className = 'ana-sub';
                name.dir = 'ltr';
                name.textContent = item.name || '';
                content.appendChild(name);

                label.appendChild(content);
                optionsEl.appendChild(label);
            });

            optionsEl.hidden = false;
            updateLinkButton();
        }

        var loadAccounts = document.querySelector('[data-gbp-load-accounts]');
        if (loadAccounts) {
            loadAccounts.addEventListener('click', function () {
                setStatus('', false);
                loadJson(loadAccounts, loadAccounts.getAttribute('data-url')).then(function (data) {
                    var accounts = Array.isArray(data.accounts) ? data.accounts : [];
                    var placeholder = accountsSelect && accountsSelect.options[0] ? accountsSelect.options[0].textContent : '';
                    fillSelect(accountsSelect, accounts, 'name', function (item) {
                        return (item.account_name || item.name) + (item.type ? ' (' + item.type + ')' : '');
                    }, placeholder);
                }).catch(function (error) {
                    setStatus(error.message || '', true);
                });
            });
        }

        if (accountsSelect) {
            accountsSelect.addEventListener('change', function () {
                if (accountInput && accountsSelect.value) {
                    accountInput.value = accountsSelect.value;
                }
                clearLocationOptions();
            });
        }

        var loadLocations = document.querySelector('[data-gbp-load-locations]');
        if (loadLocations) {
            loadLocations.addEventListener('click', function () {
                var account = accountInput ? accountInput.value.trim() : '';
                if (!account) {
                    setStatus(loadLocations.getAttribute('data-error') || '', true);
                    return;
                }
                setStatus('', false);
                var url = loadLocations.getAttribute('data-url') + '?account=' + encodeURIComponent(account);
                loadJson(loadLocations, url).then(function (data) {
                    var locations = Array.isArray(data.locations) ? data.locations : [];
                    renderLocationOptions(locations);
                }).catch(function (error) {
                    clearLocationOptions();
                    setStatus(error.message || '', true);
                });
            });
        }

        if (linkSelectedBtn && optionsEl && locationsForm) {
            linkSelectedBtn.addEventListener('click', function () {
                var checked = Array.prototype.slice.call(optionsEl.querySelectorAll('input[type=checkbox]:checked'));
                if (!checked.length) {
                    setStatus(linkSelectedBtn.getAttribute('data-error-empty') || '', true);
                    return;
                }

                Array.prototype.slice.call(locationsForm.querySelectorAll('[data-gbp-dynamic]')).forEach(function (node) {
                    node.remove();
                });

                checked.forEach(function (checkbox, index) {
                    [
                        ['name', checkbox.value],
                        ['title', checkbox.getAttribute('data-title') || ''],
                        ['address', checkbox.getAttribute('data-address') || '']
                    ].forEach(function (pair) {
                        var input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'locations[' + index + '][' + pair[0] + ']';
                        input.value = pair[1];
                        input.setAttribute('data-gbp-dynamic', '1');
                        locationsForm.appendChild(input);
                    });
                });

                var account = accountInput ? accountInput.value.trim() : '';
                if (account) {
                    var accountField = document.createElement('input');
                    accountField.type = 'hidden';
                    accountField.name = 'account_name';
                    accountField.value = account;
                    accountField.setAttribute('data-gbp-dynamic', '1');
                    locationsForm.appendChild(accountField);
                }

                linkSelectedBtn.disabled = true;
                var original = linkSelectedBtn.textContent;
                var loading = linkSelectedBtn.getAttribute('data-loading') || original;
                linkSelectedBtn.textContent = loading;
                locationsForm.submit();
            });
        }

        document.querySelectorAll('[data-gbp-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                var target = document.querySelector(button.getAttribute('data-target') || '');
                if (!target) {
                    return;
                }
                var value = target.value || '';
                var original = button.textContent;
                var copied = button.getAttribute('data-copied') || 'Copied';
                var done = function () {
                    button.textContent = copied;
                    window.setTimeout(function () {
                        button.textContent = original;
                    }, 1800);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(value).then(done).catch(function () {
                        target.focus();
                        target.select();
                        try { document.execCommand('copy'); } catch (e) {}
                        done();
                    });
                } else {
                    target.focus();
                    target.select();
                    try { document.execCommand('copy'); } catch (e) {}
                    done();
                }
            });
        });

        document.querySelectorAll('[data-gbp-publish-form]').forEach(function (form) {
            form.addEventListener('submit', function () {
                var button = form.querySelector('[data-gbp-publish-btn]');
                if (!button || button.disabled) {
                    return;
                }
                button.setAttribute('data-original-label', button.textContent);
                var loading = button.getAttribute('data-loading') || '';
                if (loading) {
                    button.textContent = loading;
                }
                button.disabled = true;
                button.classList.add('is-busy');
                form.classList.add('is-busy');
                form.setAttribute('data-submitting', '1');
            });
        });

        window.addEventListener('pageshow', function () {
            document.querySelectorAll('[data-gbp-publish-form]').forEach(function (form) {
                if (form.getAttribute('data-submitting') === '1') {
                    form.removeAttribute('data-submitting');
                    var button = form.querySelector('[data-gbp-publish-btn]');
                    if (button) {
                        button.disabled = false;
                        button.classList.remove('is-busy');
                        if (button.getAttribute('data-original-label')) {
                            button.textContent = button.getAttribute('data-original-label');
                        }
                    }
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
