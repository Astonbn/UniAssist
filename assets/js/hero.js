(function () {
  'use strict';
  var box = document.querySelector('[data-hero-slides]');
  if (!box) { return; }
  var slides = box.querySelectorAll('.hero-slide');
  var dots = document.querySelectorAll('.hero-dot');
  if (slides.length < 2) { return; }
  var cur = 0, timer = null;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function show(i) {
    slides[cur].classList.remove('is-active'); if (dots[cur]) { dots[cur].classList.remove('is-active'); }
    cur = (i + slides.length) % slides.length;
    slides[cur].classList.add('is-active'); if (dots[cur]) { dots[cur].classList.add('is-active'); }
    var img = slides[cur].querySelector('img'); if (img) { img.loading = 'eager'; }
  }
  function start() { if (!reduce && !timer) { timer = setInterval(function () { show(cur + 1); }, 6000); } }
  function stop() { if (timer) { clearInterval(timer); timer = null; } }
  dots.forEach(function (d, i) { d.addEventListener('click', function () { stop(); show(i); start(); }); });
  document.addEventListener('visibilitychange', function () { if (document.hidden) { stop(); } else { start(); } });
  start();
})();
