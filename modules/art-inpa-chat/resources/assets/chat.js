(() => {
    'use strict';
    if (document.getElementById('art-inpa-chat-widget')) return;
    const scriptURL = new URL(document.currentScript.src);
    const base = scriptURL.pathname.split('/platform/plugins/art-inpa-chat/')[0];
    const apiBase = `${base}/art-inpa-chat`;
    const host = document.createElement('div');
    host.id = 'art-inpa-chat-widget';
    document.body.append(host);
    const shadow = host.attachShadow({mode: 'open'});
    const stylesheet = document.createElement('link');
    stylesheet.rel = 'stylesheet';
    stylesheet.href = new URL('chat.css', scriptURL).href;
    shadow.append(stylesheet);
    const shell = document.createElement('div');
    shell.className = 'chat-shell';
    shell.dir = 'rtl';
    // Static markup only. All remote text is rendered through textContent.
    shell.innerHTML = `
        <button class="launcher" aria-label="فتح مساعد Art INPA" aria-expanded="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l-3 3V11.5A8.5 8.5 0 0 1 9.5 3H13"/><path d="m18 1 1.5 4.5L24 7l-4.5 1.5L18 13l-1.5-4.5L12 7l4.5-1.5Z"/></svg>
        </button>
        <section class="panel" role="dialog" aria-label="مساعد Art INPA" hidden>
          <header><div class="brand"><span class="brand-mark">✦</span><div><strong>Art INPA</strong><small>مساحتك للمحادثة</small></div></div>
            <nav><button data-action="home" class="icon" aria-label="المحادثات والوكلاء">☰</button><button data-action="prefs" class="icon" aria-label="التخصيص والبكج">⚙</button><button data-action="close" class="icon" aria-label="إغلاق">×</button></nav>
          </header>
          <div class="notice" role="status" aria-live="polite" hidden></div>
          <div class="home view">
            <h2>كيف أقدر أساعدك؟</h2><p class="muted">اختر المساعد وابدأ محادثة.</p>
            <div class="agents"></div>
            <div class="section-title"><h3>محادثاتك</h3><button data-action="refresh" class="text-button">تحديث</button></div>
            <div class="chats"></div><button data-action="more-chats" class="secondary" hidden>محادثات أقدم</button>
          </div>
          <div class="conversation view" hidden>
            <div class="chat-heading"><strong class="chat-title"></strong><button data-action="rename" class="text-button">تسمية</button><button data-action="reload-history" class="text-button">تحديث</button></div>
            <div class="rename-box" hidden><input maxlength="160" aria-label="اسم المحادثة"><button data-action="save-title" class="secondary">حفظ</button></div>
            <div class="messages" role="log" aria-label="الرسائل" tabindex="0"><button data-action="older" class="secondary" hidden>تحميل رسائل أقدم</button><div class="message-list"></div><div class="queued-list" aria-label="أسئلة في الانتظار"></div></div>
            <div class="pending" role="status" hidden><span>جارٍ تجهيز الرد…</span><button data-action="retry" class="secondary" hidden>إعادة المحاولة لنفس السؤال</button><button data-action="check-answer" class="secondary" hidden>التحقق من وصول الجواب</button><button data-action="discard-rejected" class="secondary" hidden>إزالة السؤال المرفوض ومتابعة الانتظار</button></div>
            <form class="composer"><label class="sr-only" for="art-chat-message">سؤالك</label><textarea id="art-chat-message" rows="2" maxlength="30000" placeholder="اكتب سؤالك…"></textarea>
              <div class="composer-footer"><button class="send" type="submit" aria-label="إرسال السؤال"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m21 3-7 18-4-7-7-4Z"/><path d="m10 14 11-11"/></svg></button></div>
            </form>
            <div class="login-wall" hidden><p>استنفدت أسئلتك الثلاثة. سجّل الدخول لتتمكن من المتابعة.</p><a class="primary login-link">تسجيل الدخول</a></div>
          </div>
          <div class="preferences view" hidden>
            <h2>التخصيص والبكج</h2><div class="quota-summary"></div>
            <form class="preferences-form"><label for="art-chat-custom">كيف تحب أن يجيبك المساعد؟</label><textarea id="art-chat-custom" rows="4" maxlength="500" placeholder="مثلًا: أجب بالعربية وباختصار"></textarea><small class="custom-count">0 / 250 محرف</small><button type="submit" class="primary">حفظ التخصيص</button></form>
          </div>
        </section>`;
    shadow.append(shell);
    const $ = selector => shell.querySelector(selector);
    const all = selector => [...shell.querySelectorAll(selector)];
    let state = null, chat = null, csrf = '', inFlight = null;
    let chatPage = null, viewSequence = 0, viewportFrame, retryTimer;
    const contexts = new Map();
    const current = () => chat ? contexts.get(chat.chat_id) : null;
    function context(item) {
        if (!contexts.has(item.chat_id)) contexts.set(item.chat_id, {
            chat: item, queue: [], pending: null, draft: '', messages: [], error: '',
            rejected: false, paused: false, needsSync: true, snapshot: null, nextPage: null,
            retryUntil: 0, retryExhausted: false, recoveryTimer: null,
        });
        return contexts.get(item.chat_id);
    }
    const storage = {
        get(key) { try { return localStorage.getItem(`art-chat:${key}`); } catch { return null; } },
        set(key, value) { try { localStorage.setItem(`art-chat:${key}`, value); } catch {} },
    };
    function saveOutbox() {
        if (!state) return;
        try {
            const items = [...contexts.values()].filter(c => c.pending || c.queue.length || c.draft).map(c => ({
                chat: c.chat, pending: c.pending, queue: c.queue, draft: c.draft,
                rejected: c.rejected, paused: c.paused, error: c.error,
                retryUntil: c.retryUntil, retryExhausted: c.retryExhausted,
            }));
            sessionStorage.setItem(`art-chat-outbox:${state.identity}`, JSON.stringify({savedAt: Date.now(), items}));
        } catch { /* The in-memory queue remains usable when browser storage is unavailable. */ }
    }
    function restoreOutbox() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(`art-chat-outbox:${state.identity}`));
            if (saved && Date.now() - saved.savedAt < 86400000 && Array.isArray(saved.items)) {
                for (const item of saved.items) {
                    if (!item.chat?.chat_id || !Array.isArray(item.queue)) continue;
                    Object.assign(context(item.chat), item, {messages: [], needsSync: true});
                }
            }
            // Preserve an unresolved question from versions preceding the outbox.
            const legacy = JSON.parse(sessionStorage.getItem(`art-chat-pending:${state.identity}`));
            const item = state.chats.data.find(c => c.chat_id === legacy?.chat_id);
            if (item && Date.now() - legacy.savedAt < 86400000) context(item).pending ||= legacy;
            sessionStorage.removeItem(`art-chat-pending:${state.identity}`);
        } catch { /* Invalid/expired browser state never changes server ownership or quotas. */ }
    }
    function focusComposer() {
        if (!$('.panel').hidden && !$('.conversation').hidden && !$('.composer').hidden) {
            $('#art-chat-message').focus({preventScroll: true});
        }
    }
    function nearBottom() {
        const el = $('.messages');
        return el.scrollHeight - el.scrollTop - el.clientHeight < 65;
    }
    function scrollLatest() {
        requestAnimationFrame(() => { $('.messages').scrollTop = $('.messages').scrollHeight; });
    }
    function fitViewport() {
        cancelAnimationFrame(viewportFrame);
        viewportFrame = requestAnimationFrame(() => {
            const vv = window.visualViewport;
            const width = vv?.width || window.innerWidth, height = vv?.height || window.innerHeight;
            const mobile = width <= 600;
            const bottom = mobile ? 8 : 88, gap = mobile ? 8 : 16;
            const panelHeight = Math.max(0, Math.min(mobile ? height : 680, height - bottom - gap));
            const panelWidth = Math.max(0, Math.min(402, width - 20));
            const stick = nearBottom() || shadow.activeElement === $('#art-chat-message');
            $('.panel').style.cssText = `top:${(vv?.offsetTop || 0) + height - bottom - panelHeight}px;left:${(vv?.offsetLeft || 0) + Math.max(0, width - panelWidth - (mobile ? 10 : 22))}px;width:${panelWidth}px;height:${panelHeight}px;bottom:auto;right:auto`;
            shell.classList.toggle('mobile', mobile);
            shell.classList.toggle('compact', height < 500);
            if (stick) scrollLatest();
        });
    }
    window.addEventListener('resize', fitViewport);
    window.visualViewport?.addEventListener('resize', fitViewport);
    window.visualViewport?.addEventListener('scroll', fitViewport);
    function notice(message = '', error = false) {
        $('.notice').hidden = !message;
        $('.notice').textContent = message;
        $('.notice').classList.toggle('error', error);
    }
    async function api(path, method = 'GET', data) {
        let response;
        try { response = await fetch(`${apiBase}${path}`, {
            method, credentials: 'same-origin', cache: 'no-store',
            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(method !== 'GET' ? {'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf} : {})},
            ...(data === undefined ? {} : {body: JSON.stringify(data)}),
        }); } catch {
            const error = new Error('تعذّر الاتصال بالموقع. تحقق من الشبكة؛ سنبحث عن الجواب قبل إعادة السؤال.');
            error.code = 'network_error'; error.retryable = true; error.retryAfter = 5; throw error;
        }
        let body;
        try { body = await response.json(); } catch { body = {}; }
        if (!response.ok) {
            const validation = Object.values(body.errors || {}).flat()[0];
            const error = new Error(response.status === 429 && (!body.error || body.error === 'rate_limited')
                ? 'طلبات كثيرة خلال وقت قصير. انتظر انتهاء العدّاد.'
                : body.message || validation || (response.status === 419 ? 'انتهت جلسة الصفحة. حدّثها ثم أعد المحاولة.' : 'تعذّر إكمال الطلب. حاول مرة أخرى.'));
            error.code = body.error || `http_${response.status}`;
            error.retryable = body.retryable ?? (response.status === 429 || response.status >= 500);
            const header = response.headers.get('Retry-After');
            const headerWait = /^\d+$/.test(header || '') ? Number(header) : Math.max(0, (Date.parse(header || '') - Date.now()) / 1000) || 0;
            error.retryAfter = Math.ceil(Math.max(Number(body.retry_after) || 0, headerWait, response.status === 429 && !header && !body.retry_after ? 60 : 0));
            throw error;
        }
        return body;
    }
    function view(name) {
        all('.view').forEach(el => el.hidden = !el.classList.contains(name));
        notice();
    }
    function itemButton(text, onClick, className = '') {
        const button = document.createElement('button'); button.type = 'button'; button.className = className; button.textContent = text;
        button.addEventListener('click', onClick); return button;
    }
    function renderHome(append = false, listing = state.chats) {
        if (!append) {
            $('.agents').replaceChildren();
            state.agents.forEach(agent => {
                const button = itemButton(agent.name, async () => {
                    if (!agent.enabled) { notice('سيأتي قريبًا.'); return; }
                    if (!state.ready) { notice('المساعد غير جاهز حاليًا.', true); return; }
                    try {
                        const created = await api('/conversations', 'POST', {agent_id: agent.id});
                        await openChat(created);
                    } catch (e) { notice(e.message, true); }
                }, 'agent');
                const small = document.createElement('small'); small.textContent = agent.enabled ? 'ابدأ المحادثة' : 'سيأتي قريبًا'; button.append(small);
                if (!agent.enabled) button.classList.add('coming');
                $('.agents').append(button);
            });
            $('.chats').replaceChildren();
        }
        listing.data.forEach(item => $('.chats').append(itemButton(item.title, () => openChat(item), 'chat-item')));
        chatPage = listing.next_page;
        $('[data-action="more-chats"]').hidden = !chatPage;
    }
    async function refreshState(restore = false) {
        const previousIdentity = state?.identity;
        state = await api('/state'); csrf = state.csrf_token;
        if (previousIdentity && previousIdentity !== state.identity) {
            try { sessionStorage.removeItem(`art-chat-outbox:${previousIdentity}`); } catch {}
            contexts.clear(); chat = null; viewSequence++;
            $('.message-list').replaceChildren(); view('home');
        }
        if (!previousIdentity || previousIdentity !== state.identity) restoreOutbox();
        renderHome();
        $('.login-link').href = state.login_url;
        $('.preferences-form').hidden = !state.authenticated;
        $('#art-chat-custom').value = state.custom_instructions;
        renderQuota(); applyLimits();
        if (restore) {
            const saved = storage.get(`active:${state.identity}`);
            const found = state.chats.data.find(item => item.chat_id === saved) || contexts.get(saved)?.chat;
            if (found) await openChat(found);
            else view('home');
        }
    }
    function renderQuota() {
        const box = $('.quota-summary'); box.replaceChildren();
        if (!state.authenticated) { box.textContent = `المتبقي للزائر: ${state.quota.guest_remaining} من 3 أسئلة. بعد الدخول تبدأ محادثة جديدة.`; return; }
        const title = document.createElement('strong'); title.textContent = state.quota.name || 'لا يوجد بكج'; box.append(title);
        const labels = {daily: 'اليومي', weekly: 'الأسبوعي', monthly: 'الشهري'};
        for (const [period, usage] of Object.entries(state.quota.periods)) {
            const line = document.createElement('p');
            line.textContent = `${labels[period]}: ${usage.messages} / ${usage.message_limit ?? '∞'} سؤال · ${usage.tokens} / ${usage.token_limit ?? '∞'} توكن. يتجدد ${new Date(usage.resets_at).toLocaleString('ar')}`;
            box.append(line);
        }
    }
    function applyLimits() {
        const exhausted = state && !state.authenticated && state.quota.guest_remaining <= 0;
        $('.login-wall').hidden = !exhausted;
        $('.composer').hidden = exhausted;
        $('.send').disabled = !chat || !state?.ready || exhausted || !$('#art-chat-message').value.trim();
        $('#art-chat-message').disabled = false;
        $('.send').setAttribute('aria-label', current()?.pending || current()?.queue.length ? 'إضافة السؤال إلى الانتظار' : 'إرسال السؤال');
    }
    async function openChat(item) {
        const sequence = ++viewSequence;
        if (current()) current().draft = $('#art-chat-message').value;
        saveOutbox();
        chat = item;
        const ctx = context(item);
        view('conversation'); $('.chat-title').textContent = item.title;
        $('#art-chat-message').value = ctx.draft;
        $('.rename-box').hidden = true;
        renderConversation(ctx, true);
        storage.set(`active:${state.identity}`, chat.chat_id);
        if (inFlight?.ctx === ctx) { applyLimits(); fitViewport(); return; }
        ctx.needsSync = true;
        try {
            const serverPending = await api(`/conversations/${item.chat_id}/pending`);
            if (sequence !== viewSequence) return;
            if (serverPending.pending) { syncPending(ctx, serverPending.pending); ctx.rejected = false; }
            if (item.has_messages || ctx.pending) await loadHistory(false, sequence);
            if (sequence !== viewSequence) return;
            ctx.needsSync = false;
            saveOutbox(); renderConversation(ctx, true); applyLimits();
            pump(ctx);
        } catch (e) { if (sequence === viewSequence) { ctx.error = e.message; renderConversation(ctx); } }
        fitViewport();
    }
    function addMessage(sender, content, requestId, id = null, target = $('.message-list')) {
        const row = document.createElement('div'); row.className = `message ${sender === 'user' ? 'user' : 'assistant'}`;
        row.dataset.requestId = requestId || ''; row.dataset.sender = sender;
        // Keep URLs clickable without rendering HTML or Markdown supplied by a model.
        const regex = /https?:\/\/[^\s<>"']+/g;
        let last = 0;
        for (const match of content.matchAll(regex)) {
            row.append(document.createTextNode(content.slice(last, match.index)));
            const link = document.createElement('a'); link.href = match[0]; link.textContent = match[0]; link.target = '_blank'; link.rel = 'noopener noreferrer'; row.append(link);
            last = match.index + match[0].length;
        }
        row.append(document.createTextNode(content.slice(last))); target.append(row);
    }
    function renderConversation(ctx, forceBottom = false) {
        if (ctx !== current()) return;
        const follow = forceBottom || nearBottom(), top = $('.messages').scrollTop;
        $('.message-list').replaceChildren(); $('.queued-list').replaceChildren();
        for (const m of ctx.messages) addMessage(m.sender, m.content, m.request_id, m.id);
        if (ctx.pending && !ctx.messages.some(m => m.sender === 'user' && m.request_id === ctx.pending.request_id)) {
            addMessage('user', ctx.pending.message, ctx.pending.request_id);
        }
        ctx.queue.forEach((item, index) => {
            const row = document.createElement('div'); row.className = 'queued-question';
            const label = document.createElement('small'); label.textContent = `في الانتظار · ${index + 1}`;
            const text = document.createElement('div'); text.textContent = item.message;
            const remove = itemButton('إزالة', () => {
                ctx.queue = ctx.queue.filter(q => q.request_id !== item.request_id);
                saveOutbox(); renderConversation(ctx); applyLimits();
            }, 'text-button');
            remove.setAttribute('aria-label', `إزالة السؤال ${index + 1} من الانتظار`);
            row.append(label, text, remove); $('.queued-list').append(row);
        });
        const sending = inFlight?.ctx === ctx;
        updateRetryControls(ctx);
        $('[data-action="discard-rejected"]').hidden = !ctx.pending || !ctx.rejected || sending;
        $('[data-action="older"]').hidden = !ctx.nextPage;
        notice(ctx.error, !!ctx.error);
        if (follow) scrollLatest(); else $('.messages').scrollTop = top;
        applyLimits();
    }
    function syncPending(ctx, pending) {
        ctx.pending = pending;
        const wait = pending.retry_after ?? Math.max(0, (pending.retry_at || 0) - (pending.server_time || Date.now() / 1000));
        ctx.retryUntil = Math.max(ctx.retryUntil || 0, Date.now() + wait * 1000);
        ctx.retryExhausted = pending.can_retry === false || pending.attempts >= 5;
    }
    function updateRetryControls(ctx) {
        if (ctx !== current()) return;
        clearTimeout(retryTimer);
        const sending = inFlight?.ctx === ctx;
        const wait = Math.max(0, Math.ceil(((ctx.retryUntil || 0) - Date.now()) / 1000));
        $('.pending').hidden = !ctx.pending && !ctx.queue.length;
        $('.pending span').textContent = sending ? 'جارٍ تجهيز الرد…' : ctx.pending
            ? (ctx.rejected ? 'رُفض السؤال. الأسئلة التالية متوقفة حتى تزيله.' : wait ? `يمكن المتابعة بعد ${wait} ثانية.`
                : ctx.retryExhausted ? 'انتهت محاولات الإرسال. يمكنك التحقق من وصول الجواب.' : 'السؤال معلّق؛ لن يُرسل السؤال التالي قبل وصول جوابه.')
            : 'الأسئلة في الانتظار؛ تُرسل بالترتيب.';
        $('[data-action="retry"]').hidden = !ctx.pending || sending || ctx.rejected || wait > 0 || ctx.retryExhausted;
        $('[data-action="check-answer"]').hidden = !ctx.pending || sending || ctx.rejected || wait > 0;
        if (ctx.pending && wait > 0 && !sending) retryTimer = setTimeout(() => updateRetryControls(ctx), 250);
    }
    async function loadHistory(older = false, sequence = viewSequence) {
        if (!chat) return;
        const ctx = current(), currentChat = chat.chat_id;
        let query = `?page=${older ? ctx.nextPage : 1}`;
        if (older && ctx.snapshot) query += `&snapshot_max_message_id=${encodeURIComponent(ctx.snapshot)}`;
        const data = await api(`/conversations/${currentChat}/history${query}`);
        if (sequence !== viewSequence || currentChat !== chat.chat_id) return;
        const scroller = $('.messages'), height = scroller.scrollHeight, top = scroller.scrollTop;
        const merged = older ? [...data.messages, ...ctx.messages] : data.messages;
        const seen = new Set();
        ctx.messages = merged.filter(m => { const key = m.request_id ? `${m.sender}:${m.request_id}` : m.id; if (seen.has(key)) return false; seen.add(key); return true; });
        ctx.snapshot = data.snapshot_max_message_id; ctx.nextPage = data.has_more ? data.page + 1 : null;
        if (ctx.pending && data.messages.some(m => m.sender === 'assistant' && m.request_id === ctx.pending.request_id)) {
            ctx.pending = null; ctx.rejected = false; ctx.paused = false; ctx.error = ''; ctx.retryUntil = 0; ctx.retryExhausted = false; clearTimeout(ctx.recoveryTimer); saveOutbox();
        }
        renderConversation(ctx);
        scroller.scrollTop = older ? scroller.scrollHeight - height + top : scroller.scrollHeight;
    }
    function uuid() {
        if (crypto.randomUUID) return crypto.randomUUID();
        const bytes = crypto.getRandomValues(new Uint8Array(16)); bytes[6] = bytes[6] & 15 | 64; bytes[8] = bytes[8] & 63 | 128;
        const hex = [...bytes].map(x => x.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
    }
    function enqueue() {
        const ctx = current(), input = $('#art-chat-message');
        if (!ctx || !state?.ready || (!state.authenticated && state.quota.guest_remaining <= 0)) return;
        const message = input.value.trim(); if (!message) return;
        ctx.queue.push({chat_id: ctx.chat.chat_id, request_id: uuid(), message});
        input.value = ''; ctx.draft = '';
        saveOutbox(); renderConversation(ctx, true); focusComposer();
        pump(ctx);
    }
    async function pump(ctx, retry = false) {
        if (!ctx || inFlight || (!retry && ctx.needsSync) || !state?.ready) return;
        if (retry) {
            if (!ctx.pending || ctx.rejected) return;
            if (ctx.retryUntil > Date.now()) { updateRetryControls(ctx); return; }
            if (ctx.retryExhausted && retry !== 'check') return;
        } else {
            if (ctx.pending || ctx.paused || !ctx.queue.length) return;
            ctx.pending = ctx.queue.shift();
        }
        const sent = {...ctx.pending}, identity = state.identity;
        clearTimeout(ctx.recoveryTimer);
        const flight = {ctx, identity}; inFlight = flight;
        const stillOwned = () => state?.identity === identity && contexts.get(ctx.chat.chat_id) === ctx;
        let completed = false;
        ctx.error = ''; ctx.paused = true; saveOutbox(); renderConversation(ctx);
        try {
            let result;
            if (retry) {
                // Check upstream history before re-dispatching an uncertain request.
                const history = await api(`/conversations/${sent.chat_id}/history?page=1`);
                if (!stillOwned()) return;
                const answer = history.messages.find(m => m.sender === 'assistant' && m.request_id === sent.request_id);
                if (answer) result = {chat_id: sent.chat_id, request_id: sent.request_id, answer: answer.content};
                if (!result && retry === 'check') {
                    ctx.error = 'لم يصل الجواب بعد. يبقى السؤال محفوظًا دون إرسال سؤال جديد.';
                    ctx.needsSync = false;
                    ctx.retryUntil = Math.max(ctx.retryUntil || 0, Date.now() + 5000);
                    const pending = await api(`/conversations/${sent.chat_id}/pending`);
                    if (stillOwned() && pending.pending) syncPending(ctx, pending.pending);
                    saveOutbox(); return;
                }
            }
            result ||= await api('/messages', 'POST', {chat_id: sent.chat_id, request_id: sent.request_id, message: sent.message});
            if (!stillOwned()) return;
            if (result.request_id !== sent.request_id || result.chat_id !== sent.chat_id || typeof result.answer !== 'string') throw new Error('تعذّر التحقق من الرد. أعد المحاولة لنفس السؤال.');
            for (const [sender, content] of [['user', sent.message], ['assistant', result.answer]]) {
                if (!ctx.messages.some(m => m.request_id === sent.request_id && m.sender === sender)) {
                    ctx.messages.push({sender, content, request_id: sent.request_id});
                }
            }
            if (ctx.pending?.request_id === sent.request_id) ctx.pending = null;
            ctx.rejected = false; ctx.paused = false; ctx.needsSync = false; completed = true; ctx.chat.has_messages = true; ctx.retryUntil = 0; ctx.retryExhausted = false;
            saveOutbox(); renderConversation(ctx);
            // Refreshing counters must never turn a completed answer into a failed question.
            await refreshState().catch(() => {});
        } catch (e) {
            if (!stillOwned()) return;
            if (ctx.messages.some(m => m.sender === 'assistant' && m.request_id === sent.request_id)) {
                // History can confirm completion while the original HTTP request is still waiting.
                if (ctx.pending?.request_id === sent.request_id) ctx.pending = null;
                ctx.rejected = false; ctx.paused = false; ctx.error = ''; ctx.retryUntil = 0; ctx.retryExhausted = false; completed = true;
                saveOutbox(); return;
            }
            ctx.error = e.message; ctx.paused = true;
            ctx.rejected = ['message_too_large','guest_limit','quota_exhausted','plan_disabled','agent_forbidden','unknown_agent','agent_not_ready','request_rejected','not_configured','http_422','http_419'].includes(e.code) || (e.code === 'upstream_error' && !e.retryable);
            ctx.retryUntil = Math.max(ctx.retryUntil || 0, Date.now() + Math.max(e.retryAfter || 0, ctx.rejected ? 0 : 5) * 1000);
            if (e.code === 'retry_limit') ctx.retryExhausted = true;
            if (!ctx.rejected) {
                const check = await api(`/conversations/${sent.chat_id}/pending`).catch(() => null);
                if (!stillOwned()) return;
                if (check?.pending) syncPending(ctx, check.pending); else ctx.pending = sent;
                if (retry !== 'check') {
                    // One read-only recovery attempt; never blindly repeat a POST.
                    ctx.recoveryTimer = setTimeout(() => {
                        if (stillOwned() && ctx.pending && !ctx.rejected) pump(ctx, 'check');
                    }, Math.max(5000, ctx.retryUntil - Date.now() + 250));
                }
            }
            saveOutbox();
        } finally {
            if (inFlight === flight) inFlight = null;
            if (stillOwned()) { renderConversation(ctx); applyLimits(); }
            // An error never advances a queue. Only a confirmed answer does.
            if (completed && stillOwned()) {
                pump(ctx);
                if (!inFlight && current() !== ctx) pump(current());
            }
        }
    }
    async function toggle(open) {
        $('.panel').hidden = !open; $('.launcher').setAttribute('aria-expanded', String(open));
        shell.classList.toggle('panel-open', open); fitViewport();
        storage.set('open', open ? '1' : '0');
        if (open) {
            try { await refreshState(true); } catch (e) { notice(e.message, true); }
        } else $('.launcher').focus();
    }
    $('.launcher').addEventListener('click', () => toggle($('.panel').hidden));
    $('.composer').addEventListener('submit', event => { event.preventDefault(); enqueue(); });
    $('.send').addEventListener('pointerdown', event => { if (event.isPrimary) event.preventDefault(); });
    $('#art-chat-message').addEventListener('focus', fitViewport);
    $('#art-chat-message').addEventListener('input', () => {
        if (current()) current().draft = $('#art-chat-message').value;
        saveOutbox(); applyLimits();
    });
    $('#art-chat-message').addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) { event.preventDefault(); enqueue(); }
    });
    shell.addEventListener('keydown', event => { if (event.key === 'Escape') toggle(false); });
    $('#art-chat-custom').addEventListener('input', event => {
        const chars = [...event.target.value];
        if (chars.length > 250) event.target.value = chars.slice(0, 250).join('');
        $('.custom-count').textContent = `${[...event.target.value].length} / 250 محرف`;
    });
    $('.preferences-form').addEventListener('submit', async event => {
        event.preventDefault();
        try { await api('/preferences', 'PUT', {custom_instructions: $('#art-chat-custom').value}); notice('تم حفظ التخصيص للأسئلة القادمة.'); }
        catch (e) { notice(e.message, true); }
    });
    shell.addEventListener('click', async event => {
        const action = event.target.closest('[data-action]')?.dataset.action;
        if (!action) return;
        try {
            if (action === 'close') return toggle(false);
            if (action === 'home') { view('home'); return await refreshState(); }
            if (action === 'refresh') return await refreshState();
            if (action === 'prefs') { view('preferences'); return await refreshState(); }
            if (action === 'retry') return await pump(current(), true);
            if (action === 'check-answer') return await pump(current(), 'check');
            if (action === 'discard-rejected') {
                const ctx = current(); if (!ctx?.rejected || inFlight?.ctx === ctx) return;
                ctx.pending = null; ctx.rejected = false; ctx.paused = false; ctx.error = ''; ctx.retryUntil = 0; ctx.retryExhausted = false; clearTimeout(ctx.recoveryTimer);
                saveOutbox(); renderConversation(ctx); pump(ctx); return;
            }
            if (action === 'older' && current()?.nextPage) return await loadHistory(true);
            if (action === 'reload-history') {
                const ctx = current(); await loadHistory();
                if (ctx !== current()) return;
                ctx.needsSync = false; applyLimits(); pump(ctx); return;
            }
            if (action === 'more-chats' && chatPage) return renderHome(true, await api(`/conversations?page=${chatPage}`));
            if (action === 'rename') { $('.rename-box').hidden = false; $('.rename-box input').value = chat.title; $('.rename-box input').focus(); }
            if (action === 'save-title') {
                const title = $('.rename-box input').value.trim(); if (!title) return;
                await api(`/conversations/${chat.chat_id}`, 'PATCH', {title}); chat.title = title; $('.chat-title').textContent = title; $('.rename-box').hidden = true;
            }
        } catch (e) { notice(e.message, true); }
    });
    if (storage.get('open') === '1') toggle(true);
})();
