/**
 * UniAssist - admin dashboard behaviour (no inline scripts: the pages send a strict CSP).
 *   form[data-confirm]            ask before submitting (delete buttons)
 *   textarea[data-counter="N"]    live character counter
 *   select[data-autosubmit]       submit the surrounding form when changed
 *   input[data-icon-input]        live Font Awesome icon preview
 *   .flash-close                  dismiss a message
 *   #adminMenuBtn                 open / close the sidebar on small screens
 */
(function () {
    'use strict';

    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (form && form.hasAttribute && form.hasAttribute('data-confirm')) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                ev.preventDefault();
            }
        }
    });

    var counters = document.querySelectorAll('textarea[data-counter]');
    Array.prototype.forEach.call(counters, function (area) {
        var max = parseInt(area.getAttribute('data-counter'), 10) || 0;
        var note = document.createElement('div');
        note.className = 'char-counter';
        area.parentNode.insertBefore(note, area.nextSibling);
        function update() {
            note.textContent = area.value.length + (max ? ' / ' + max : '') + ' characters';
        }
        area.addEventListener('input', update);
        update();
    });

    var autos = document.querySelectorAll('select[data-autosubmit]');
    Array.prototype.forEach.call(autos, function (select) {
        select.addEventListener('change', function () {
            if (select.form) { select.form.submit(); }
        });
    });

    var iconInput = document.querySelector('input[data-icon-input]');
    var iconPreview = document.getElementById('iconPreview');
    if (iconInput && iconPreview) {
        iconInput.addEventListener('input', function () {
            var v = iconInput.value.trim();
            iconPreview.className = /^[a-z0-9 \-]+$/i.test(v) && v !== '' ? v : 'fa-solid fa-circle-question';
        });
    }

    document.addEventListener('click', function (ev) {
        var close = ev.target.closest ? ev.target.closest('.flash-close') : null;
        if (close && close.parentNode) {
            close.parentNode.parentNode.removeChild(close.parentNode);
        }
    });

    var menuBtn = document.getElementById('adminMenuBtn');
    if (menuBtn) {
        menuBtn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            document.body.classList.toggle('nav-open');
        });
        document.addEventListener('click', function (ev) {
            var sidebar = document.getElementById('adminSidebar');
            if (document.body.classList.contains('nav-open') && sidebar && !sidebar.contains(ev.target)) {
                document.body.classList.remove('nav-open');
            }
        });
    }
})();
