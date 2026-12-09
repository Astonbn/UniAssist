/* UniAssist UMS - small behaviours (no inline scripts, CSP friendly). */
(function () {
    'use strict';

    /* public navigation (mobile) */
    var navToggle = document.getElementById('navToggle');
    var pubNav = document.getElementById('pubNav');
    if (navToggle && pubNav) {
        navToggle.addEventListener('click', function () {
            var open = pubNav.classList.toggle('open');
            navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    /* portal sidebar (mobile) */
    var menuBtn = document.getElementById('pMenuBtn');
    var scrim = document.getElementById('pScrim');
    function setNav(open) {
        document.body.classList.toggle('nav-open', open);
        if (menuBtn) { menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    }
    if (menuBtn) { menuBtn.addEventListener('click', function () { setNav(!document.body.classList.contains('nav-open')); }); }
    if (scrim) { scrim.addEventListener('click', function () { setNav(false); }); }

    /* confirmation before dangerous forms */
    document.addEventListener('submit', function (ev) {
        var f = ev.target;
        if (f && f.getAttribute && f.getAttribute('data-confirm') && !window.confirm(f.getAttribute('data-confirm'))) {
            ev.preventDefault();
        }
    });

    /* print button (no inline JavaScript is allowed by the Content-Security-Policy) */
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest ? ev.target.closest('[data-print]') : null;
        if (b) { window.print(); }
    });

    /* floating UniAssist chatbot: the existing chat page inside a window; loaded the first time it is opened */
    var wrap = document.getElementById('chatWidget');
    if (wrap) {
        var win = document.getElementById('chatWindow');
        var fab = document.getElementById('chatFab');
        var frame = document.getElementById('chatFrame');
        var close = document.getElementById('chatClose');
        var KEY = 'uniassist_chat_open';
        function setOpen(open) {
            if (open && !frame.getAttribute('src')) { frame.setAttribute('src', wrap.getAttribute('data-src')); }
            win.hidden = !open;
            fab.setAttribute('aria-expanded', open ? 'true' : 'false');
            try { sessionStorage.setItem(KEY, open ? '1' : '0'); } catch (e) { /* storage may be blocked */ }
            if (open) { try { frame.focus(); } catch (e2) { /* ignore */ } }
        }
        fab.addEventListener('click', function () { setOpen(win.hidden); });
        close.addEventListener('click', function () { setOpen(false); fab.focus(); });
        document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !win.hidden) { setOpen(false); fab.focus(); } });
        document.addEventListener('click', function (ev) {
            var t = ev.target.closest ? ev.target.closest('[data-open-chat]') : null;
            if (t) { ev.preventDefault(); setOpen(true); }
        });
        try { if (sessionStorage.getItem(KEY) === '1') { setOpen(true); } } catch (e3) { /* ignore */ }
    }
}());
