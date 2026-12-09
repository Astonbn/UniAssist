(function () {
  'use strict';
  var canvas = document.getElementById('report-chart');
  var holder = document.getElementById('report-chart-data');
  if (!canvas || !holder || typeof Chart === 'undefined') { return; }
  var d;
  try { d = JSON.parse(holder.textContent); } catch (e) { return; }
  var colors = ['#2563EB', '#14B8A6', '#142B4A', '#F59E0B', '#8B5CF6', '#EF4444', '#64748B', '#10B981', '#EC4899', '#0EA5E9'];
  var pie = d.type === 'pie';
  var datasets = d.datasets.map(function (s, i) {
    var o = { label: s.label, data: s.data };
    if (pie) { o.backgroundColor = d.labels.map(function (_, j) { return colors[j % colors.length]; }); }
    else { o.backgroundColor = colors[i % colors.length]; o.borderColor = colors[i % colors.length]; o.tension = 0.25; }
    return o;
  });
  new Chart(canvas, {
    type: d.type,
    data: { labels: d.labels, datasets: datasets },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: pie || datasets.length > 1 } },
      scales: pie ? {} : { y: { beginAtZero: true } }
    }
  });
})();
