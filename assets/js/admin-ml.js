/**
 * UniAssist - training progress on the ML overview page (no inline scripts: strict CSP).
 * Polls admin/ml_status.php every 2 seconds while a training job is running, then reloads once it ends.
 */
(function () {
    'use strict';
    var panel = document.getElementById('mlTrainPanel');
    if (!panel) { return; }
    var stateEl = document.getElementById('mlTrainState');
    var logEl = document.getElementById('mlTrainLog');
    var wasRunning = panel.getAttribute('data-state') === 'running';

    function render(t) {
        if (!t) { return; }
        stateEl.textContent = t.message || t.state;
        logEl.textContent = (t.log || []).join('\n');
        logEl.scrollTop = logEl.scrollHeight;
    }

    function poll() {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'ml_status.php', true);
        xhr.onload = function () {
            var data = null;
            try { data = JSON.parse(xhr.responseText); } catch (e) { data = null; }
            if (data && data.train) {
                render(data.train);
                if (data.train.state === 'running') {
                    wasRunning = true;
                    window.setTimeout(poll, 2000);
                    return;
                }
                if (wasRunning) { window.location.reload(); }
            }
        };
        xhr.onerror = function () { window.setTimeout(poll, 4000); };
        xhr.send();
    }

    if (wasRunning) { poll(); }
})();
