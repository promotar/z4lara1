(() => {
    'use strict';

    if (window.__inpaChatLoaded) {
        return;
    }
    window.__inpaChatLoaded = true;

    const ICONS = {
        chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8z"/></svg>',
        close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
        send: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>',
        spark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 4.2L18 9l-4.2 1.8L12 15l-1.8-4.2L6 9l4.2-1.8z"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9z"/></svg>',
        history: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>',
        plus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>'
    };

    const state = {
        config: null,
        name: '',
        busy: false,
        limit: false,
        greeted: false,
        open: false,
        authenticated: false,
        conversations: [],
        conversationId: 0
    };

    const nodes = {};

    const boot = async () => {
        let response;
        try {
            response = await fetch('/chat/bootstrap', {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin'
            });
        } catch (error) {
            return;
        }

        if (!response.ok) {
            return;
        }

        let payload;
        try {
            payload = await response.json();
        } catch (error) {
            return;
        }

        if (!payload || !payload.ok || !payload.data || !payload.data.enabled) {
            return;
        }

        state.config = payload.data;
        state.authenticated = !!payload.data.authenticated;
        state.conversations = Array.isArray(payload.data.conversations) ? payload.data.conversations : [];
        state.conversationId = parseInt(payload.data.active_conversation_id, 10) || 0;
        state.name = payload.data.guest_name || (state.authenticated ? (payload.data.user_name || '') : '');
        build();
    };

    const build = () => {
        const config = state.config;

        const launcher = document.createElement('button');
        launcher.type = 'button';
        launcher.id = 'ui-chat-launcher';
        launcher.className = config.position === 'left' ? 'is-left' : 'is-right';
        launcher.setAttribute('aria-label', config.name);
        launcher.setAttribute('aria-expanded', 'false');
        launcher.innerHTML = ICONS.chat + '<span class="ui-chat-dot" aria-hidden="true"></span>';

        const panel = document.createElement('div');
        panel.id = 'ui-chat-panel';
        panel.className = config.position === 'left' ? 'is-left' : 'is-right';
        panel.hidden = true;
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', config.name);
        panel.setAttribute('dir', config.dir || 'ltr');

        const head = document.createElement('div');
        head.className = 'ui-chat-head';

        const avatar = document.createElement('div');
        avatar.className = 'ui-chat-avatar';
        avatar.innerHTML = ICONS.spark;

        const headText = document.createElement('div');
        headText.className = 'ui-chat-head-text';

        const title = document.createElement('div');
        title.className = 'ui-chat-title';
        title.textContent = config.name;

        const subtitle = document.createElement('div');
        subtitle.className = 'ui-chat-subtitle';
        subtitle.textContent = state.authenticated && state.name !== '' ? state.name : config.strings.online;

        headText.append(title, subtitle);

        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'ui-chat-close';
        close.setAttribute('aria-label', config.strings.close);
        close.innerHTML = ICONS.close;

        let historyButton = null;
        if (state.authenticated) {
            historyButton = document.createElement('button');
            historyButton.type = 'button';
            historyButton.className = 'ui-chat-close ui-chat-history-toggle';
            historyButton.setAttribute('aria-label', config.strings.history);
            historyButton.innerHTML = ICONS.history;
            head.append(avatar, headText, historyButton, close);
        } else {
            head.append(avatar, headText, close);
        }

        const body = document.createElement('div');
        body.className = 'ui-chat-body';

        const nameForm = document.createElement('form');
        nameForm.className = 'ui-chat-name';
        nameForm.hidden = true;

        const namePrompt = document.createElement('p');
        namePrompt.textContent = config.strings.name_prompt;

        const nameInput = document.createElement('input');
        nameInput.type = 'text';
        nameInput.maxLength = 60;
        nameInput.autocomplete = 'name';
        nameInput.placeholder = config.strings.name_placeholder;
        nameInput.setAttribute('aria-label', config.strings.name_placeholder);

        const nameButton = document.createElement('button');
        nameButton.type = 'submit';
        nameButton.textContent = config.strings.start;

        nameForm.append(namePrompt, nameInput, nameButton);
        body.append(nameForm);

        const composer = document.createElement('form');
        composer.className = 'ui-chat-composer';
        composer.hidden = true;

        const input = document.createElement('textarea');
        input.rows = 1;
        input.maxLength = config.max_input_chars || 2000;
        input.placeholder = config.placeholder;
        input.setAttribute('aria-label', config.placeholder);

        const send = document.createElement('button');
        send.type = 'submit';
        send.className = 'ui-chat-send';
        send.setAttribute('aria-label', config.strings.send);
        send.innerHTML = ICONS.send;

        composer.append(input, send);

        const foot = document.createElement('div');
        foot.className = 'ui-chat-foot';
        foot.textContent = config.strings.footnote;

        panel.append(head, body, composer, foot);

        const historyPanel = document.createElement('div');
        historyPanel.className = 'ui-chat-history';
        historyPanel.hidden = true;

        const historyHead = document.createElement('div');
        historyHead.className = 'ui-chat-history-head';

        const historyTitle = document.createElement('strong');
        historyTitle.textContent = config.strings.history;

        const newChat = document.createElement('button');
        newChat.type = 'button';
        newChat.className = 'ui-chat-history-new';
        newChat.innerHTML = ICONS.plus + '<span></span>';
        newChat.querySelector('span').textContent = config.strings.new_chat;

        historyHead.append(historyTitle, newChat);

        const historyList = document.createElement('div');
        historyList.className = 'ui-chat-history-list';

        historyPanel.append(historyHead, historyList);
        panel.append(historyPanel);

        launcher.style.setProperty('--ui-chat-accent', config.accent);
        panel.style.setProperty('--ui-chat-accent', config.accent);

        document.body.append(launcher, panel);

        nodes.launcher = launcher;
        nodes.panel = panel;
        nodes.body = body;
        nodes.composer = composer;
        nodes.input = input;
        nodes.send = send;
        nodes.nameForm = nameForm;
        nodes.nameInput = nameInput;
        nodes.historyPanel = historyPanel;
        nodes.historyList = historyList;

        renderMessages(Array.isArray(config.history) ? config.history : []);
        renderConversations();

        if (config.limit_reached) {
            setLimit();
        }

        showComposer(state.authenticated || state.name !== '');

        if (historyButton) {
            historyButton.addEventListener('click', () => toggleHistory());
        }
        newChat.addEventListener('click', () => switchConversation(null));

        launcher.addEventListener('click', () => (state.open ? hide() : show()));
        close.addEventListener('click', hide);

        nameForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const value = nameInput.value.trim();

            if (value === '') {
                nameInput.focus();
                return;
            }

            state.name = value;
            nameForm.hidden = true;
            showComposer(true);
            hide();
            show();
            input.focus();
        });

        composer.addEventListener('submit', (event) => {
            event.preventDefault();
            sendMessage();
        });

        input.addEventListener('input', () => {
            input.style.height = 'auto';
            input.style.height = Math.min(120, input.scrollHeight) + 'px';
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                sendMessage();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && state.open) {
                hide();
            }
        });
    };

    const renderMessages = (messages) => {
        if (!nodes.body) {
            return;
        }

        nodes.body.querySelectorAll('.ui-chat-row').forEach((row) => row.remove());

        const list = Array.isArray(messages) ? messages : [];

        if (list.length === 0) {
            append('assistant', state.config.welcome, false);
        } else {
            list.forEach((message) => {
                if (message && (message.role === 'user' || message.role === 'assistant') && message.content) {
                    append(message.role, String(message.content), false);
                }
            });
        }

        scroll();
    };

    const renderConversations = () => {
        if (!nodes.historyList) {
            return;
        }

        nodes.historyList.innerHTML = '';

        if (!state.authenticated) {
            return;
        }

        if (!Array.isArray(state.conversations) || state.conversations.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'ui-chat-history-empty';
            empty.textContent = state.config.strings.no_history;
            nodes.historyList.append(empty);
            return;
        }

        state.conversations.forEach((conversation) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'ui-chat-history-item' + (Number(conversation.id) === Number(state.conversationId) ? ' is-active' : '');

            const title = document.createElement('span');
            title.className = 'ui-chat-history-title';
            title.textContent = conversation.title || state.config.strings.new_chat;

            const date = document.createElement('small');
            date.textContent = conversation.updated_at || '';

            item.append(title, date);
            item.addEventListener('click', () => switchConversation(Number(conversation.id)));
            nodes.historyList.append(item);
        });
    };

    const toggleHistory = (force) => {
        if (!nodes.historyPanel) {
            return;
        }

        const next = force === undefined ? nodes.historyPanel.hidden : Boolean(force);
        nodes.historyPanel.hidden = !next;

        if (next) {
            renderConversations();
        }
    };

    const switchConversation = async (id) => {
        if (!state.authenticated) {
            return;
        }

        try {
            const response = await fetch('/chat/conversation', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': state.config.csrf
                },
                body: JSON.stringify({ id: id })
            });

            const data = await response.json().catch(() => null);

            if (!data || !data.ok) {
                append('system', state.config.strings.error);
                return;
            }

            state.conversationId = parseInt(data.conversation_id, 10) || 0;
            state.conversations = Array.isArray(data.conversations) ? data.conversations : state.conversations;
            renderConversations();
            renderMessages(Array.isArray(data.messages) ? data.messages : []);
            toggleHistory(false);

            if (nodes.input) {
                nodes.input.focus();
            }
        } catch (error) {
            append('system', state.config.strings.error);
        }
    };

    const show = () => {
        if (!nodes.panel) {
            return;
        }

        nodes.panel.hidden = false;
        state.open = true;
        nodes.launcher.setAttribute('aria-expanded', 'true');
        nodes.launcher.hidden = true;

        if (!state.authenticated && state.name === '') {
            nodes.nameForm.hidden = false;
            nodes.composer.hidden = true;
            nodes.nameInput.focus();
        } else {
            nodes.nameForm.hidden = true;
            nodes.composer.hidden = false;
            nodes.input.focus();
        }

        scroll();
    };

    const hide = () => {
        if (!nodes.panel) {
            return;
        }

        nodes.panel.hidden = true;
        state.open = false;
        nodes.launcher.hidden = false;
        nodes.launcher.setAttribute('aria-expanded', 'false');

        if (nodes.historyPanel) {
            nodes.historyPanel.hidden = true;
        }
    };

    const showComposer = (visible) => {
        if (!nodes.composer) {
            return;
        }

        nodes.composer.hidden = !visible;
        nodes.nameForm.hidden = visible;

        if (visible) {
            nodes.input.focus();
        } else {
            nodes.nameInput.focus();
        }
    };

    const escapeHtml = (value) => String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const renderMarkdown = (value) => {
        const lines = escapeHtml(value).split('\n');
        let html = '';
        let list = null;

        const closeList = () => {
            if (list) {
                html += '</' + list + '>';
                list = null;
            }
        };

        const inline = (text) => text
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            .replace(/`([^`]+)`/g, '<code>$1</code>')
            .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');

        lines.forEach((raw) => {
            const line = raw.trim();

            if (line === '') {
                closeList();
                return;
            }

            const heading = line.match(/^#{1,4}\s+(.+)$/);
            if (heading) {
                closeList();
                html += '<div class="ui-chat-h">' + inline(heading[1]) + '</div>';
                return;
            }

            const bullet = line.match(/^[-*•]\s+(.+)$/);
            if (bullet) {
                if (list !== 'ul') {
                    closeList();
                    html += '<ul>';
                    list = 'ul';
                }
                html += '<li>' + inline(bullet[1]) + '</li>';
                return;
            }

            const ordered = line.match(/^\d+[.)]\s+(.+)$/);
            if (ordered) {
                if (list !== 'ol') {
                    closeList();
                    html += '<ol>';
                    list = 'ol';
                }
                html += '<li>' + inline(ordered[1]) + '</li>';
                return;
            }

            closeList();
            html += '<p>' + inline(line) + '</p>';
        });

        closeList();

        return html || escapeHtml(value);
    };

    const append = (role, text, scrollAfter = true) => {
        if (!nodes.body) {
            return null;
        }

        const row = document.createElement('div');
        row.className = 'ui-chat-row is-' + role;

        const bubble = document.createElement('div');
        bubble.className = 'ui-chat-bubble';

        if (role === 'assistant') {
            bubble.classList.add('is-rich');
            bubble.innerHTML = renderMarkdown(text);
        } else {
            bubble.textContent = text;
        }

        row.append(bubble);
        nodes.body.append(row);

        if (scrollAfter) {
            scroll();
        }

        return row;
    };

    const scroll = () => {
        if (nodes.body) {
            nodes.body.scrollTop = nodes.body.scrollHeight;
        }
    };

    const typing = (visible) => {
        if (!nodes.body) {
            return;
        }

        let el = document.getElementById('ui-chat-typing');

        if (!visible) {
            if (el) {
                el.remove();
            }
            return;
        }

        if (el) {
            return;
        }

        el = document.createElement('div');
        el.id = 'ui-chat-typing';
        el.className = 'ui-chat-row is-assistant';
        el.innerHTML = '<div class="ui-chat-bubble ui-chat-typing"><span></span><span></span><span></span></div>';
        nodes.body.append(el);
        scroll();
    };

    const addSources = (row, sources) => {
        const bubble = row.querySelector('.ui-chat-bubble');
        if (!bubble) {
            return;
        }

        const box = document.createElement('div');
        box.className = 'ui-chat-sources';

        sources.forEach((source, index) => {
            if (!source || !source.title) {
                return;
            }

            if (index > 0) {
                box.append(document.createTextNode(' · '));
            }

            if (source.url && /^https?:\/\//i.test(source.url)) {
                const link = document.createElement('a');
                link.href = source.url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.textContent = source.title;
                box.append(link);
            } else {
                const span = document.createElement('span');
                span.textContent = source.title;
                box.append(span);
            }
        });

        bubble.append(box);
        scroll();
    };

    const setLimit = () => {
        state.limit = true;
        if (nodes.input) {
            nodes.input.disabled = true;
        }
        if (nodes.send) {
            nodes.send.disabled = true;
        }
        append('system', state.config.strings.limit);
    };

    const sendMessage = async () => {
        if (!nodes.input || state.busy || state.limit) {
            return;
        }

        const message = nodes.input.value.trim();
        if (message === '') {
            return;
        }

        if (state.name === '') {
            nodes.nameForm.hidden = false;
            nodes.composer.hidden = true;
            nodes.nameInput.focus();
            return;
        }

        const bubble = append('user', message);
        nodes.input.value = '';
        nodes.input.style.height = 'auto';
        state.busy = true;
        nodes.send.disabled = true;
        typing(true);

        try {
            const response = await fetch('/chat/message', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': state.config.csrf
                },
                body: JSON.stringify({ message, name: state.name, conversation_id: state.conversationId || null })
            });

            const data = await response.json().catch(() => null);
            typing(false);

            if (!data) {
                append('system', state.config.strings.error);
                return;
            }

            if (data.conversation_id) {
                state.conversationId = parseInt(data.conversation_id, 10) || state.conversationId;

                if (state.authenticated) {
                    if (!Array.isArray(state.conversations)) {
                        state.conversations = [];
                    }

                    const existing = state.conversations.find((item) => Number(item.id) === Number(state.conversationId));

                    if (existing) {
                        if (!existing.title || existing.title === state.config.strings.new_chat) {
                            existing.title = message.slice(0, 80);
                        }
                    } else {
                        state.conversations.unshift({ id: state.conversationId, title: message.slice(0, 80), updated_at: '' });
                    }

                    renderConversations();
                }
            }

            if (data.ok && data.reply) {
                const row = append('assistant', String(data.reply));
                if (row && Array.isArray(data.sources) && data.sources.length > 0) {
                    addSources(row, data.sources);
                }
                if (data.limit_reached) {
                    setLimit();
                }
                return;
            }

            if (data.needs_name) {
                if (bubble) {
                    bubble.remove();
                }
                nodes.input.value = message;
                state.name = '';
                showComposer(false);
                return;
            }

            if (data.limit_reached) {
                setLimit();
                return;
            }

            append('system', data.message || state.config.strings.error);
        } catch (error) {
            typing(false);
            append('system', state.config.strings.error);
        } finally {
            state.busy = false;
            if (!state.limit) {
                nodes.send.disabled = false;
                nodes.input.focus();
            }
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
