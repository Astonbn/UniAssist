/**
 * UniAssist - academic calendar view (month grid).
 * Events come from api/calendar.php, i.e. from the academic_calendar table that the
 * administrator edits. Nothing is hard-coded here.
 *
 *   window.UniAssistCalendar.open(triggerElement)
 */
(function () {
    'use strict';

    var API_URL = 'api/calendar.php';
    var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    var DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    var TYPES = {
        lecture:  { label: 'Lectures' },
        exam:     { label: 'Examinations' },
        deadline: { label: 'Registration and fees' },
        brk:      { label: 'Breaks and holidays' },
        result:   { label: 'Results' },
        other:    { label: 'Other' }
    };

    var modal = document.getElementById('calendarModal');
    if (!modal) { return; }

    var el = {
        title: document.getElementById('calTitle'),
        grid: document.getElementById('calGrid'),
        list: document.getElementById('calList'),
        listTitle: document.getElementById('calListTitle'),
        legend: document.getElementById('calLegend'),
        status: document.getElementById('calStatus'),
        prev: document.getElementById('calPrev'),
        next: document.getElementById('calNext'),
        today: document.getElementById('calToday'),
        close: document.getElementById('calClose'),
        body: document.getElementById('calBody')
    };

    var state = { events: null, byDate: {}, year: 0, month: 0, selected: null, lastFocus: null };

    function make(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text !== undefined) { n.textContent = text; }
        return n;
    }

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function key(y, m, d) { return y + '-' + pad(m + 1) + '-' + pad(d); }

    function typeOf(name) {
        var n = String(name).toLowerCase();
        if (/result/.test(n)) { return 'result'; }
        if (/exam/.test(n)) { return 'exam'; }
        if (/break|holiday|recess|vacation/.test(n)) { return 'brk'; }
        if (/lecture|semester start|classes/.test(n)) { return 'lecture'; }
        if (/regist|fee|deadline|clos|apply|application|entry/.test(n)) { return 'deadline'; }
        return 'other';
    }

    function parseDate(s) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s));
        return m ? { y: +m[1], m: +m[2] - 1, d: +m[3] } : null;
    }

    function formatLong(d) {
        var date = new Date(d.y, d.m, d.d);
        var names = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        return names[date.getDay()] + ', ' + d.d + ' ' + MONTHS[d.m] + ' ' + d.y;
    }

    function index(events) {
        state.byDate = {};
        events.forEach(function (ev) {
            var p = parseDate(ev.event_date);
            if (!p) { return; }
            ev._p = p;
            ev._type = typeOf(ev.event_name);
            var k = key(p.y, p.m, p.d);
            (state.byDate[k] = state.byDate[k] || []).push(ev);
        });
    }

    function setStatus(msg, isError) {
        el.status.textContent = msg || '';
        el.status.className = 'cal-status' + (isError ? ' error' : '');
        el.status.hidden = !msg;
    }

    function pickStartMonth() {
        var now = new Date();
        var todayKey = key(now.getFullYear(), now.getMonth(), now.getDate());
        var upcoming = null;
        var last = null;
        (state.events || []).forEach(function (ev) {
            if (!ev._p) { return; }
            var k = key(ev._p.y, ev._p.m, ev._p.d);
            last = ev;
            if (!upcoming && k >= todayKey) { upcoming = ev; }
        });
        var pick = upcoming || last;
        if (pick) { state.year = pick._p.y; state.month = pick._p.m; }
        else { state.year = now.getFullYear(); state.month = now.getMonth(); }
    }

    function buildLegend() {
        el.legend.innerHTML = '';
        Object.keys(TYPES).forEach(function (t) {
            var li = make('li', 'cal-legend-item');
            li.appendChild(make('span', 'cal-swatch t-' + t));
            li.appendChild(document.createTextNode(TYPES[t].label));
            el.legend.appendChild(li);
        });
    }

    function render() {
        var y = state.year, m = state.month;
        el.title.textContent = MONTHS[m] + ' ' + y;

        var today = new Date();
        var todayKey = key(today.getFullYear(), today.getMonth(), today.getDate());
        var first = (new Date(y, m, 1).getDay() + 6) % 7; // Monday = 0
        var count = new Date(y, m + 1, 0).getDate();

        el.grid.innerHTML = '';
        DAYS.forEach(function (d) {
            var h = make('div', 'cal-dow', d);
            h.setAttribute('role', 'columnheader');
            el.grid.appendChild(h);
        });

        for (var i = 0; i < first; i++) { el.grid.appendChild(make('div', 'cal-cell empty')); }

        for (var day = 1; day <= count; day++) {
            var k = key(y, m, day);
            var evs = state.byDate[k] || [];
            var cell = make('button', 'cal-cell' + (evs.length ? ' has-events' : '') + (k === todayKey ? ' today' : '') + (k === state.selected ? ' selected' : ''));
            cell.type = 'button';
            cell.setAttribute('data-date', k);
            cell.setAttribute('role', 'gridcell');
            var label = day + ' ' + MONTHS[m] + ' ' + y + (evs.length ? ': ' + evs.map(function (e) { return e.event_name; }).join('; ') : ': no events');
            cell.setAttribute('aria-label', label);
            cell.appendChild(make('span', 'cal-num', String(day)));

            if (evs.length) {
                var dots = make('span', 'cal-dots');
                evs.slice(0, 4).forEach(function (e) { dots.appendChild(make('i', 't-' + e._type)); });
                cell.appendChild(dots);
                evs.slice(0, 2).forEach(function (e) {
                    var chip = make('span', 'cal-chip t-' + e._type, e.event_name.replace(/\s*\(Sample\)\s*/i, ''));
                    cell.appendChild(chip);
                });
                if (evs.length > 2) { cell.appendChild(make('span', 'cal-more', '+' + (evs.length - 2) + ' more')); }
            }
            el.grid.appendChild(cell);
        }
        renderList();
    }

    function renderList() {
        var y = state.year, m = state.month;
        el.list.innerHTML = '';
        el.listTitle.textContent = 'Events in ' + MONTHS[m] + ' ' + y;

        var items = [];
        (state.events || []).forEach(function (ev) {
            if (ev._p && ev._p.y === y && ev._p.m === m) { items.push(ev); }
        });

        if (!items.length) {
            el.list.appendChild(make('li', 'cal-empty', 'No events are listed for this month. Please consult the official university academic calendar.'));
            return;
        }
        items.forEach(function (ev) {
            var k = key(ev._p.y, ev._p.m, ev._p.d);
            var li = make('li', 'cal-item' + (k === state.selected ? ' selected' : ''));
            li.setAttribute('data-date', k);
            li.appendChild(make('span', 'cal-swatch t-' + ev._type));
            var body = make('div', 'cal-item-body');
            body.appendChild(make('strong', '', ev.event_name));
            body.appendChild(make('span', 'cal-item-date', formatLong(ev._p)));
            if (ev.event_description) { body.appendChild(make('span', 'cal-item-desc', ev.event_description)); }
            li.appendChild(body);
            el.list.appendChild(li);
        });
    }

    function move(delta) {
        state.month += delta;
        if (state.month < 0) { state.month = 11; state.year--; }
        if (state.month > 11) { state.month = 0; state.year++; }
        state.selected = null;
        render();
    }

    function load() {
        setStatus('Loading the academic calendar...', false);
        el.body.setAttribute('aria-busy', 'true');
        return fetch(API_URL, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json().catch(function () { return null; }).then(function (d) {
                if (!r.ok || !d || d.ok !== true || !Array.isArray(d.events)) { throw new Error('bad'); }
                return d.events;
            }); })
            .then(function (events) {
                state.events = events;
                index(events);
                pickStartMonth();
                setStatus(events.length ? '' : 'No academic calendar dates have been published yet. Please consult the official university academic calendar.', false);
                render();
            })
            .catch(function () {
                state.events = null;
                setStatus('The calendar could not be loaded. Please check that Apache and MySQL are running, then try again.', true);
                el.grid.innerHTML = '';
                el.list.innerHTML = '';
                var retry = make('button', 'cal-retry', 'Try again');
                retry.type = 'button';
                retry.addEventListener('click', load);
                el.list.appendChild(retry);
            })
            .then(function () { el.body.setAttribute('aria-busy', 'false'); });
    }

    function open(trigger) {
        state.lastFocus = trigger || document.activeElement;
        modal.hidden = false;
        document.body.classList.add('modal-open');
        buildLegend();
        if (state.events === null) { load(); } else { pickStartMonth(); state.selected = null; render(); }
        window.setTimeout(function () { try { el.close.focus(); } catch (e) { /* ignore */ } }, 30);
    }

    function close() {
        modal.hidden = true;
        document.body.classList.remove('modal-open');
        if (state.lastFocus && state.lastFocus.focus) { try { state.lastFocus.focus(); } catch (e) { /* ignore */ } }
    }

    el.prev.addEventListener('click', function () { move(-1); });
    el.next.addEventListener('click', function () { move(1); });
    el.today.addEventListener('click', function () {
        var now = new Date();
        state.year = now.getFullYear(); state.month = now.getMonth(); state.selected = null; render();
    });
    el.close.addEventListener('click', close);
    modal.addEventListener('click', function (ev) { if (ev.target === modal) { close(); } });
    document.addEventListener('keydown', function (ev) {
        if (modal.hidden) { return; }
        if (ev.key === 'Escape') { close(); ev.stopPropagation(); }
        else if (ev.key === 'ArrowLeft' && ev.target.tagName !== 'INPUT') { move(-1); }
        else if (ev.key === 'ArrowRight' && ev.target.tagName !== 'INPUT') { move(1); }
        else if (ev.key === 'Tab') { // keep focus inside the dialog
            var f = modal.querySelectorAll('button:not([disabled])');
            if (!f.length) { return; }
            var firstEl = f[0], lastEl = f[f.length - 1];
            if (ev.shiftKey && document.activeElement === firstEl) { lastEl.focus(); ev.preventDefault(); }
            else if (!ev.shiftKey && document.activeElement === lastEl) { firstEl.focus(); ev.preventDefault(); }
        }
    });

    // Clicking a day highlights its events in the list below.
    el.grid.addEventListener('click', function (ev) {
        var cell = ev.target.closest ? ev.target.closest('.cal-cell[data-date]') : null;
        if (!cell) { return; }
        var k = cell.getAttribute('data-date');
        state.selected = state.selected === k ? null : k;
        render();
        var hit = el.list.querySelector('.cal-item.selected');
        if (hit && hit.scrollIntoView) { try { hit.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (e) { /* ignore */ } }
    });

    window.UniAssistCalendar = { open: open, close: close };
})();
