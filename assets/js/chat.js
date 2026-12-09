/**
 * UniAssist - chat user interface.
 * Uses UniAssist.ChatbotEngine (chatbot-engine.js) for everything that is not drawing on screen.
 */
(function () {
    'use strict';

    var U = window.UniAssist;
    if (!U) { return; }

    var STORE_KEY = 'uniassist.chat.v1';
    var MAX_SAVED_MESSAGES = 80;
    var MAX_HISTORY = 12;
    var MIN_TYPING_MS = 650;

    /* ---------- configuration written by chat.php ---------- */
    var config = { apiUrl: 'api/chat.php', welcome: '', suggested: [], services: [] };
    try {
        var cfgEl = document.getElementById('uniassist-config');
        if (cfgEl) { config = Object.assign(config, JSON.parse(cfgEl.textContent)); }
    } catch (e) { /* keep defaults */ }

    var engine = new U.ChatbotEngine({ apiUrl: config.apiUrl });

    /* ---------- elements ---------- */
    function $(id) { return document.getElementById(id); }
    var el = {
        messages: $('messages'),
        inner: $('messagesInner'),
        form: $('chatForm'),
        input: $('messageInput'),
        send: $('sendBtn'),
        error: $('inputError'),
        counter: $('charCounter'),
        history: $('historyList'),
        menuBtn: $('menuBtn'),
        scrim: $('scrim'),
        resetBtns: document.querySelectorAll('[data-action="reset"]'),
        clearBtns: document.querySelectorAll('[data-action="clear"]')
    };

    /* ---------- state ---------- */
    var state = { messages: [], history: [], busy: false, cleared: false };

    /* ---------- storage (always wrapped: it can be blocked) ---------- */
    function loadState() {
        try {
            var raw = window.localStorage.getItem(STORE_KEY);
            if (!raw) { return; }
            var data = JSON.parse(raw);
            if (!data || typeof data !== 'object') { return; }

            if (Array.isArray(data.messages)) {
                data.messages.forEach(function (m) {
                    if (!m || (m.role !== 'user' && m.role !== 'bot') || typeof m.text !== 'string') { return; }
                    var options = [];
                    if (m.role === 'bot' && Array.isArray(m.options)) {
                        m.options.forEach(function (o) {
                            if (o && typeof o.title === 'string' && typeof o.value === 'string') { options.push(o); }
                        });
                    }
                    state.messages.push({ role: m.role, text: m.text, options: options, actions: (Array.isArray(m.actions) ? m.actions.filter(function (a) { return a && typeof a.label === 'string' && typeof a.url === 'string' && /^\/(?!\/)[A-Za-z0-9_\-\/.?=&%]*$/.test(a.url); }) : []), time: Number(m.time) || Date.now() });
                });
            }
            if (Array.isArray(data.history)) {
                state.history = data.history.filter(function (h) { return typeof h === 'string'; }).slice(0, MAX_HISTORY);
            }
            if (data.context) { engine.setContext(data.context); }
            state.cleared = !!data.cleared;
        } catch (e) { /* ignore broken storage */ }
    }

    function saveState() {
        try {
            window.localStorage.setItem(STORE_KEY, JSON.stringify({
                // personal answers (fees, results...) are never written to the browser's storage: they are shown now and forgotten
                messages: state.messages.slice(-MAX_SAVED_MESSAGES).map(function (m) {
                    return m.isPrivate ? { role: m.role, text: 'Personal answer hidden. Ask again to see it.', options: [], time: m.time } : m;
                }),
                history: state.history,
                context: engine.context,
                cleared: state.cleared
            }));
        } catch (e) { /* storage unavailable: chat still works for this page view */ }
    }

    /* ---------- small helpers ---------- */
    function make(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function icon(classes) {
        var i = document.createElement('i');
        i.className = classes;
        i.setAttribute('aria-hidden', 'true');
        return i;
    }

    function safeIcon(value) {
        return /^[a-z0-9 \-]+$/i.test(value || '') ? value : 'fa-solid fa-circle-question';
    }

    function timeLabel(ts) {
        try {
            return new Date(ts).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        } catch (e) { return ''; }
    }

    function scrollToBottom() {
        var m = el.messages;
        window.requestAnimationFrame(function () {
            try { m.scrollTo({ top: m.scrollHeight, behavior: 'smooth' }); } catch (e) { m.scrollTop = m.scrollHeight; }
        });
    }

    function botAvatar() {
        var a = make('div', 'avatar');
        a.appendChild(icon('fa-solid fa-robot'));
        return a;
    }

    /* ---------- rendering ---------- */
    function buildOptions(options, enabled) {
        var wrap = make('div', 'options');
        wrap.setAttribute('role', 'group');
        wrap.setAttribute('aria-label', 'Suggested options');
        options.forEach(function (o) {
            var b = make('button', 'opt-btn', o.title);
            b.type = 'button';
            b.setAttribute('data-send', o.value);
            if (/^back to|main menu/i.test(o.title)) { b.className += ' back'; }
            if (!enabled) { b.disabled = true; }
            wrap.appendChild(b);
        });
        return wrap;
    }

    function buildMessage(msg, optionsEnabled) {
        var row = make('div', 'msg ' + (msg.role === 'user' ? 'msg-user' : 'msg-bot'));
        if (msg.role === 'bot') { row.appendChild(botAvatar()); }

        var col = make('div', 'msg-col');
        var bubble = make('div', 'bubble' + (msg.error ? ' bubble-error' : ''));
        if (msg.role === 'user') {
            bubble.textContent = msg.text;                       // user text is never treated as HTML
        } else {
            bubble.innerHTML = U.TextUtils.formatMessage(msg.text); // escaped by TextUtils
        }
        col.appendChild(bubble);

        if (msg.role === 'bot' && msg.error && msg.retry) {
            var retryWrap = make('div', 'options');
            var retry = make('button', 'opt-btn', 'Try again');
            retry.type = 'button';
            retry.setAttribute('data-retry', msg.retry);
            retry.insertBefore(icon('fa-solid fa-rotate-right'), retry.firstChild);
            retryWrap.appendChild(retry);
            col.appendChild(retryWrap);
        }

        if (msg.role === 'bot' && msg.actions && msg.actions.length) {
            var acts = make('div', 'options');
            acts.setAttribute('role', 'group');
            acts.setAttribute('aria-label', 'Open in the portal');
            msg.actions.forEach(function (a) {
                var link = make('a', 'opt-btn opt-link', a.label);
                link.href = a.url;                               // validated by the engine: same-site path only
                link.insertBefore(icon('fa-solid fa-arrow-up-right-from-square'), link.firstChild);
                acts.appendChild(link);
            });
            col.appendChild(acts);
        }

        if (msg.role === 'bot' && msg.options && msg.options.length) {
            col.appendChild(buildOptions(msg.options, optionsEnabled));
        }

        col.appendChild(make('div', 'meta', timeLabel(msg.time)));
        row.appendChild(col);
        return row;
    }

    function buildWelcome() {
        var wrap = make('div', 'welcome');
        wrap.id = 'welcomeBlock';

        var row = make('div', 'msg msg-bot');
        row.appendChild(botAvatar());
        var col = make('div', 'msg-col');
        var bubble = make('div', 'bubble');
        bubble.appendChild(make('p', '', config.welcome));
        col.appendChild(bubble);
        row.appendChild(col);
        wrap.appendChild(row);

        if (config.suggested && config.suggested.length) {
            var sug = make('div', 'welcome-card');
            sug.appendChild(make('h2', '', 'Try asking'));
            var chips = make('div', 'options');
            config.suggested.forEach(function (q) {
                var b = make('button', 'chip', q);
                b.type = 'button';
                b.setAttribute('data-send', q);
                chips.appendChild(b);
            });
            sug.appendChild(chips);
            wrap.appendChild(sug);
        }

        if (config.services && config.services.length) {
            var svc = make('div', 'welcome-card');
            svc.appendChild(make('h2', '', 'Student services'));
            var grid = make('div', 'service-grid');
            config.services.forEach(function (s) {
                var card = make('button', 'service-card');
                card.type = 'button';
                card.setAttribute('data-send', s.query);
                var ic = make('span', 'icon');
                ic.appendChild(icon(safeIcon(s.icon)));
                card.appendChild(ic);
                card.appendChild(make('h3', '', s.name));
                grid.appendChild(card);
            });
            svc.appendChild(grid);
            wrap.appendChild(svc);
        }
        return wrap;
    }

    function buildEmptyState() {
        var box = make('div', 'empty-state');
        box.id = 'emptyState';
        var big = make('div', 'big');
        big.appendChild(icon('fa-regular fa-comments'));
        box.appendChild(big);
        box.appendChild(make('h2', '', 'Conversation cleared'));
        box.appendChild(make('p', '', 'Your messages and recent questions were removed from this browser.'));
        var btn = make('button', 'btn btn-primary', 'Start a new conversation');
        btn.type = 'button';
        btn.setAttribute('data-action', 'reset');
        btn.insertBefore(icon('fa-solid fa-plus'), btn.firstChild);
        box.appendChild(btn);
        return box;
    }

    function render() {
        el.inner.innerHTML = '';
        if (state.cleared) {
            el.inner.appendChild(buildEmptyState());
        } else {
            el.inner.appendChild(buildWelcome());
            var lastBot = -1;
            state.messages.forEach(function (m, i) { if (m.role === 'bot') { lastBot = i; } });
            state.messages.forEach(function (m, i) {
                el.inner.appendChild(buildMessage(m, i === lastBot && !state.busy));
            });
        }
        renderHistory();
        scrollToBottom();
    }

    function renderHistory() {
        el.history.innerHTML = '';
        if (!state.history.length) {
            var li = make('li', 'sb-empty', 'Your questions will appear here.');
            el.history.appendChild(li);
            return;
        }
        state.history.forEach(function (q) {
            var li = document.createElement('li');
            var b = make('button', 'sb-btn history');
            b.type = 'button';
            b.setAttribute('data-send', q);
            b.title = q;
            b.appendChild(icon('fa-regular fa-clock'));
            b.appendChild(make('span', '', q));
            li.appendChild(b);
            el.history.appendChild(li);
        });
    }

    function disableOptions() {
        var btns = el.inner.querySelectorAll('.opt-btn');
        for (var i = 0; i < btns.length; i++) { btns[i].disabled = true; }
    }

    function removeTransient() {
        var t = $('typingRow');
        if (t) { t.parentNode.removeChild(t); }
        var errs = el.inner.querySelectorAll('[data-transient]');
        for (var i = 0; i < errs.length; i++) { errs[i].parentNode.removeChild(errs[i]); }
    }

    function showTyping() {
        var row = make('div', 'msg msg-bot');
        row.id = 'typingRow';
        row.appendChild(botAvatar());
        var col = make('div', 'msg-col');
        var bubble = make('div', 'bubble');
        bubble.setAttribute('aria-label', 'UniAssist is typing');
        var dots = make('div', 'typing');
        dots.appendChild(make('span'));
        dots.appendChild(make('span'));
        dots.appendChild(make('span'));
        bubble.appendChild(dots);
        col.appendChild(bubble);
        row.appendChild(col);
        el.inner.appendChild(row);
        scrollToBottom();
    }

    function setBusy(busy) {
        state.busy = busy;
        el.send.disabled = busy;
        el.send.classList.toggle('loading', busy);
        el.input.disabled = busy;
        el.messages.setAttribute('aria-busy', busy ? 'true' : 'false');
    }

    function showInputError(text) {
        el.error.textContent = text || '';
    }

    /* ---------- conversation actions ---------- */
    function addToHistory(question) {
        state.history = state.history.filter(function (q) { return q.toLowerCase() !== question.toLowerCase(); });
        state.history.unshift(question);
        state.history = state.history.slice(0, MAX_HISTORY);
    }

    function appendMessage(msg, enableOptions) {
        el.inner.appendChild(buildMessage(msg, enableOptions));
        scrollToBottom();
    }

    function send(rawText) {
        if (state.busy) { return; }

        var command = engine.localCommand(rawText);
        if (command === 'clear') { clearConversation(); el.input.value = ''; return; }
        if (command === 'reset') { resetChat(); el.input.value = ''; return; }

        var isCalendar = command === 'calendar';
        var check = engine.validate(rawText);
        if (!check.ok) { showInputError(check.error); return; }
        showInputError('');

        var text = check.message;
        if (state.cleared) { state.cleared = false; render(); }

        disableOptions();
        removeTransient();

        var userMsg = { role: 'user', text: text, options: [], time: Date.now() };
        state.messages.push(userMsg);
        addToHistory(text);
        renderHistory();
        appendMessage(userMsg, false);

        el.input.value = '';
        updateCounter();
        setBusy(true);
        showTyping();
        closeSidebar();

        var started = Date.now();
        var answer = isCalendar ? Promise.resolve(calendarAnswer()) : engine.ask(text);
        answer.then(function (data) {
            var wait = Math.max(0, MIN_TYPING_MS - (Date.now() - started));
            return new Promise(function (resolve) { setTimeout(function () { resolve(data); }, wait); });
        }).then(function (data) {
            removeTransient();
            var botMsg = { role: 'bot', text: data.reply, options: data.options, actions: data.actions || [], isPrivate: !!data.isPrivate, matched: data.matched, time: Date.now() };
            state.messages.push(botMsg);
            appendMessage(botMsg, true);
            if (isCalendar && window.UniAssistCalendar) { window.UniAssistCalendar.open(el.input); }
        }).catch(function (err) {
            removeTransient();
            var errMsg = { role: 'bot', error: true, retry: text, text: (err && err.userMessage) || 'Something went wrong. Please try again.', options: [], time: Date.now() };
            var node = buildMessage(errMsg, true);
            node.setAttribute('data-transient', '1');
            el.inner.appendChild(node);
            scrollToBottom();
        }).then(function () {
            setBusy(false);
            saveState();
            try { el.input.focus({ preventScroll: true }); } catch (e) { el.input.focus(); }
        });
    }

    // The calendar view is answered in the browser (the dates still come from the database).
    function calendarAnswer() {
        return {
            reply: 'Here is the academic calendar in calendar view. Use the arrows to move between months and tap a day to see its events.\n\nDates are loaded from the university calendar and may be sample data until the administrator updates them.',
            options: [
                { title: 'Open Calendar View', value: 'view calendar' },
                { title: 'Key Dates (list)', value: 'academic calendar' },
                { title: 'Back to Main Menu', value: 'main menu' }
            ],
            matched: true
        };
    }

    function resetChat() {
        if (state.busy) { return; }
        engine.resetContext();
        state.messages = [];
        state.cleared = false;
        saveState();
        render();
        closeSidebar();
        el.input.focus();
    }

    function clearConversation() {
        if (state.busy) { return; }
        engine.resetContext();
        state.messages = [];
        state.history = [];
        state.cleared = true;
        saveState();
        render();
        closeSidebar();
    }

    /* ---------- sidebar (mobile) ---------- */
    function openSidebar() { document.body.classList.add('sidebar-open'); }
    function closeSidebar() { document.body.classList.remove('sidebar-open'); }

    /* ---------- input counter ---------- */
    function updateCounter() {
        var left = U.MAX_LENGTH - el.input.value.length;
        el.counter.textContent = left <= 60 ? left + ' characters left' : '';
    }

    /* ---------- events ---------- */
    el.form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        send(el.input.value);
    });

    el.input.addEventListener('input', function () {
        updateCounter();
        if (el.error.textContent) { showInputError(''); }
    });

    // One delegated handler for every clickable thing that sends a message.
    document.addEventListener('click', function (ev) {
        var target = ev.target.closest ? ev.target.closest('[data-send], [data-retry], [data-action]') : null;
        if (!target || target.disabled) { return; }

        if (target.hasAttribute('data-retry')) {
            removeTransient();
            // remove the failed user message from state so it is not duplicated
            if (state.messages.length && state.messages[state.messages.length - 1].role === 'user') {
                state.messages.pop();
                render();
            }
            send(target.getAttribute('data-retry'));
            return;
        }
        if (target.hasAttribute('data-send')) {
            send(target.getAttribute('data-send'));
            return;
        }
        var action = target.getAttribute('data-action');
        if (action === 'reset') { resetChat(); }
        if (action === 'clear') { clearConversation(); }
        if (action === 'calendar' && window.UniAssistCalendar) { window.UniAssistCalendar.open(target); }
    });

    if (el.menuBtn) { el.menuBtn.addEventListener('click', openSidebar); }
    if (el.scrim) { el.scrim.addEventListener('click', closeSidebar); }
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { closeSidebar(); } });

    /* ---------- start ---------- */
    loadState();
    render();
    updateCounter();

    // chat.php?q=Registration (used by the cards on the home page)
    try {
        var params = new URLSearchParams(window.location.search);
        var q = params.get('q');
        if (q && q.trim() !== '') {
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', window.location.pathname);
            }
            setTimeout(function () { send(q); }, 250);
        }
    } catch (e) { /* ignore */ }
})();
