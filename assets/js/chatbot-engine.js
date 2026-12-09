/**
 * UniAssist - client-side chatbot engine.
 *
 * This module has NO user-interface code. It is responsible for:
 *   1. TextUtils      - normalising text (same rules as the PHP engine) and turning
 *                       predefined response text into safe HTML.
 *   2. ChatbotEngine  - validating the student's message, recognising the local
 *                       commands ("clear", "reset"), tracking the conversation
 *                       context and sending the message to the rule-based
 *                       PHP engine (api/chat.php).
 *
 * The matching itself (keywords, phrases, priorities, context) runs on the server
 * against the rules stored in MySQL. There is no AI or external language model.
 */
(function (global) {
    'use strict';

    var MAX_LENGTH = 300;

    /* ------------------------------------------------------------------ */
    /* TextUtils                                                           */
    /* ------------------------------------------------------------------ */
    var TextUtils = {
        /** Lowercase, drop apostrophes, replace other punctuation with spaces, collapse spaces. */
        normalize: function (text) {
            var t = String(text === null || text === undefined ? '' : text).toLowerCase();
            t = t.replace(/['’‘`]/g, '');
            try {
                t = t.replace(/[^\p{L}\p{N}\s]+/gu, ' ');
            } catch (e) {
                t = t.replace(/[^a-z0-9\s]+/g, ' ');
            }
            return t.replace(/\s+/g, ' ').trim();
        },

        escapeHtml: function (text) {
            return String(text)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        },

        /** Inline formatting. Input is escaped FIRST, so no HTML from the data can ever run. */
        inline: function (text) {
            var html = TextUtils.escapeHtml(text);
            html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
            html = html.replace(/([A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,})/g,
                '<a href="mailto:$1">$1</a>');
            return html;
        },

        /**
         * Convert predefined response text to safe HTML.
         *   "- item"   -> bullet list     "1. item" -> numbered list
         *   "**bold**" -> bold            blank line -> new paragraph
         */
        formatMessage: function (text) {
            var lines = String(text === null || text === undefined ? '' : text).replace(/\r\n?/g, '\n').split('\n');
            var html = '';
            var list = null;

            function closeList() {
                if (list) {
                    html += '</' + list + '>';
                    list = null;
                }
            }

            for (var i = 0; i < lines.length; i++) {
                var line = lines[i].trim();
                var m;
                if (line === '') {
                    closeList();
                    continue;
                }
                if ((m = /^[-•]\s+(.*)$/.exec(line))) {
                    if (list !== 'ul') {
                        closeList();
                        html += '<ul>';
                        list = 'ul';
                    }
                    html += '<li>' + TextUtils.inline(m[1]) + '</li>';
                } else if ((m = /^(\d{1,2})[.)]\s+(.*)$/.exec(line))) {
                    if (list !== 'ol') {
                        closeList();
                        html += '<ol start="' + parseInt(m[1], 10) + '">';
                        list = 'ol';
                    }
                    html += '<li>' + TextUtils.inline(m[2]) + '</li>';
                } else {
                    closeList();
                    html += '<p>' + TextUtils.inline(line) + '</p>';
                }
            }
            closeList();
            return html;
        }
    };

    /* ------------------------------------------------------------------ */
    /* ChatbotEngine                                                       */
    /* ------------------------------------------------------------------ */
    var CLEAR_COMMANDS = ['clear', 'clear chat', 'clear conversation', 'clear history', 'clear the chat'];
    var CALENDAR_COMMANDS = ['view calendar', 'show calendar', 'calendar view', 'open calendar', 'show the calendar', 'view the calendar', 'show academic calendar', 'view academic calendar', 'show calendar view', 'academic calendar view', 'calendar form', 'show me the calendar', 'see calendar', 'month view', 'calendar in calendar form', 'show the academic calendar in calendar form'];
    var RESET_COMMANDS = ['reset', 'reset chat', 'reset conversation', 'restart chat', 'restart conversation'];

    function ChatbotEngine(options) {
        options = options || {};
        this.apiUrl = options.apiUrl || 'api/chat.php';
        this.timeoutMs = options.timeoutMs || 12000;
        this.context = { category_id: null, rule_id: null };
    }

    /** Returns 'clear', 'reset', 'calendar' or null. These commands never reach the server. */
    ChatbotEngine.prototype.localCommand = function (message) {
        var n = TextUtils.normalize(message);
        if (CLEAR_COMMANDS.indexOf(n) !== -1) { return 'clear'; }
        if (RESET_COMMANDS.indexOf(n) !== -1) { return 'reset'; }
        if (CALENDAR_COMMANDS.indexOf(n) !== -1) { return 'calendar'; }
        return null;
    };

    /** Validate before sending. Returns {ok:true, message} or {ok:false, error}. */
    ChatbotEngine.prototype.validate = function (message) {
        var text = String(message === null || message === undefined ? '' : message).replace(/\s+/g, ' ').trim();
        if (text === '') {
            return { ok: false, error: 'Please type a question first.' };
        }
        if (text.length > MAX_LENGTH) {
            return { ok: false, error: 'Please keep your message under ' + MAX_LENGTH + ' characters.' };
        }
        return { ok: true, message: text };
    };

    ChatbotEngine.prototype.resetContext = function () {
        this.context = { category_id: null, rule_id: null };
    };

    ChatbotEngine.prototype.setContext = function (ctx) {
        var c = { category_id: null, rule_id: null };
        if (ctx && Number.isInteger(ctx.category_id) && ctx.category_id > 0) { c.category_id = ctx.category_id; }
        if (ctx && Number.isInteger(ctx.rule_id) && ctx.rule_id > 0) { c.rule_id = ctx.rule_id; }
        this.context = c;
    };

    /**
     * Send a (validated) message to the rule engine.
     * Resolves with {reply, options[], matched}. Rejects with an Error whose
     * .userMessage can be shown to the student.
     */
    ChatbotEngine.prototype.ask = function (message) {
        var self = this;
        var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var timer = controller ? setTimeout(function () { controller.abort(); }, self.timeoutMs) : null;

        function fail(userMessage) {
            var err = new Error(userMessage);
            err.userMessage = userMessage;
            return err;
        }

        return fetch(self.apiUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ message: message, context: self.context }),
            credentials: 'same-origin',
            signal: controller ? controller.signal : undefined
        }).then(function (response) {
            return response.json().catch(function () { return null; }).then(function (data) {
                if (!response.ok || !data || data.ok !== true) {
                    throw fail((data && data.error) ? data.error : 'The assistant is temporarily unavailable. Please try again.');
                }
                return data;
            });
        }).then(function (data) {
            self.setContext(data.context);
            var options = [];
            if (Array.isArray(data.options)) {
                data.options.forEach(function (o) {
                    if (o && typeof o.title === 'string' && typeof o.value === 'string') {
                        options.push({ title: o.title, value: o.value });
                    }
                });
            }
            var actions = [];
            if (Array.isArray(data.actions)) {
                data.actions.forEach(function (a) {
                    // only same-site paths are accepted as links (never a full URL or a script)
                    if (a && typeof a.label === 'string' && typeof a.url === 'string' && /^\/(?!\/)[A-Za-z0-9_\-\/.?=&%]*$/.test(a.url)) {
                        actions.push({ label: a.label, url: a.url });
                    }
                });
            }
            return { reply: String(data.reply || ''), options: options, actions: actions, isPrivate: data.private === true, matched: !!data.matched };
        }).catch(function (err) {
            if (err && err.userMessage) { throw err; }
            if (err && err.name === 'AbortError') {
                throw fail('The request took too long. Please check your connection and try again.');
            }
            throw fail('I could not reach the server. Please check that XAMPP (Apache and MySQL) is running and try again.');
        }).then(function (result) {
            if (timer) { clearTimeout(timer); }
            return result;
        }, function (err) {
            if (timer) { clearTimeout(timer); }
            throw err;
        });
    };

    global.UniAssist = { TextUtils: TextUtils, ChatbotEngine: ChatbotEngine, MAX_LENGTH: MAX_LENGTH };
})(window);
