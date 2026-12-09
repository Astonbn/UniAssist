(function () {
  'use strict';
  var holder = document.getElementById('dash-charts');
  if (!holder || typeof Chart === 'undefined') { return; }
  var defs;
  try { defs = JSON.parse(holder.textContent); } catch (e) { return; }
  var colors = ['#2563EB', '#14B8A6', '#142B4A', '#F59E0B', '#8B5CF6', '#EF4444', '#64748B', '#10B981'];
  Chart.defaults.font.family = '"Inter", system-ui, sans-serif';
  Chart.defaults.color = '#64748B';
  document.querySelectorAll('canvas[data-chart]').forEach(function (cv) {
    var d = defs[cv.getAttribute('data-chart')];
    if (!d) { return; }
    var round = d.type === 'doughnut' || d.type === 'pie';
    var ds = d.datasets.map(function (s, i) {
      var o = { label: s.label, data: s.data };
      if (round) { o.backgroundColor = d.labels.map(function (_, j) { return colors[j % colors.length]; }); o.borderWidth = 2; o.borderColor = '#fff'; }
      else { o.backgroundColor = colors[i % colors.length]; o.borderRadius = 6; o.maxBarThickness = 38; }
      return o;
    });
    new Chart(cv, { type: d.type, data: { labels: d.labels, datasets: ds },
      options: { responsive: true, maintainAspectRatio: false, cutout: round ? '62%' : undefined,
        plugins: { legend: { display: round, position: 'bottom' } },
        scales: round ? {} : { y: { beginAtZero: true, grid: { color: '#E2E8F0' }, ticks: { precision: 0 } }, x: { grid: { display: false } } } } });
  });
})();
