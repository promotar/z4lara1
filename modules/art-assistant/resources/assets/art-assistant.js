(() => {
    'use strict';

    const shell = document.querySelector('.aa-shell[data-session]');
    if (!shell) {
        return;
    }

    const csrf = shell.dataset.csrf || '';
    const urls = {
        upload: shell.dataset.urlUpload,
        crop: shell.dataset.urlCrop,
        suggest: shell.dataset.urlSuggest,
        price: shell.dataset.urlPrice,
    };

    const chat = document.getElementById('aa-chat');
    if (chat) {
        chat.scrollTop = chat.scrollHeight;
    }

    const request = async (url, body, isJson = true) => {
        const options = {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
        };

        if (isJson) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        } else {
            options.body = body;
        }

        const response = await fetch(url, options);
        let payload = {};

        try {
            payload = await response.json();
        } catch (error) {
            payload = {};
        }

        if (!response.ok || payload.ok === false) {
            throw new Error(payload.message || 'تعذّر إكمال الطلب.');
        }

        return payload;
    };

    const uploadForm = document.getElementById('aa-upload-form');
    if (uploadForm) {
        uploadForm.addEventListener('submit', async (event) => {
            event.preventDefault();

            const button = uploadForm.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
            }

            try {
                await request(urls.upload, new FormData(uploadForm), false);
                window.location.reload();
            } catch (error) {
                window.alert(error.message);
                if (button) {
                    button.disabled = false;
                }
            }
        });
    }

    const cropButton = document.getElementById('aa-crop-btn');
    if (cropButton) {
        cropButton.addEventListener('click', async () => {
            const read = (id) => Number(document.getElementById(id)?.value || 0);

            try {
                cropButton.disabled = true;
                const result = await request(urls.crop, {
                    x: read('aa-crop-x'),
                    y: read('aa-crop-y'),
                    w: read('aa-crop-w'),
                    h: read('aa-crop-h'),
                });

                const image = document.getElementById('aa-crop-image');
                if (image && result.preview) {
                    image.src = result.preview;
                }

                if (result.crop?.box) {
                    document.getElementById('aa-crop-x').value = result.crop.box.x;
                    document.getElementById('aa-crop-y').value = result.crop.box.y;
                    document.getElementById('aa-crop-w').value = result.crop.box.w;
                    document.getElementById('aa-crop-h').value = result.crop.box.h;
                }
            } catch (error) {
                window.alert(error.message);
            } finally {
                cropButton.disabled = false;
            }
        });
    }

    document.querySelectorAll('[data-suggest]').forEach((button) => {
        button.addEventListener('click', async () => {
            const name = button.dataset.suggest;
            const form = button.closest('form');
            const field = form ? form.querySelector('[name="' + name + '"]') : null;
            const current = field ? field.value : '';

            try {
                button.disabled = true;
                const result = await request(urls.suggest, { field: name, current });

                if (field && result.value) {
                    field.value = result.value;
                    field.dispatchEvent(new Event('input', { bubbles: true }));
                }
            } catch (error) {
                window.alert(error.message);
            } finally {
                button.disabled = false;
            }
        });
    });

    const priceButton = document.getElementById('aa-price-btn');
    if (priceButton) {
        priceButton.addEventListener('click', async () => {
            const target = document.getElementById('aa-price-result');

            try {
                priceButton.disabled = true;
                const result = await request(urls.price, {});
                const hint = result.hint || {};

                if (target) {
                    target.textContent = hint.min
                        ? 'النطاق الاسترشادي: ' + hint.min + ' – ' + hint.max + ' ' + (hint.currency || 'JOD') + (hint.reason ? ' — ' + hint.reason : '')
                        : 'تعذّر اقتراح سعر الآن.';
                }
            } catch (error) {
                window.alert(error.message);
            } finally {
                priceButton.disabled = false;
            }
        });
    }

    const voiceSupported = 'webkitSpeechRecognition' in window || 'SpeechRecognition' in window;
    document.querySelectorAll('[data-voice]').forEach((button) => {
        if (!voiceSupported) {
            button.style.display = 'none';
            return;
        }

        button.addEventListener('click', () => {
            const name = button.dataset.voice;
            const form = button.closest('form');
            const field = form ? form.querySelector('[name="' + name + '"]') : null;
            if (!field) {
                return;
            }

            const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
            const recognition = new Recognition();
            recognition.lang = 'ar-JO';
            recognition.interimResults = false;
            recognition.maxAlternatives = 1;

            button.disabled = true;
            recognition.onresult = (event) => {
                const text = event.results[0][0].transcript;
                field.value = (field.value ? field.value + ' ' : '') + text;
                field.dispatchEvent(new Event('input', { bubbles: true }));
            };
            recognition.onerror = () => {
                button.disabled = false;
            };
            recognition.onend = () => {
                button.disabled = false;
            };
            recognition.start();
        });
    });
})();
