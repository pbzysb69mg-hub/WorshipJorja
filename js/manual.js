(function () {
  'use strict';
  var t = document.getElementById('cmTrack'); if (!t) return;
  var slides = t.querySelectorAll('.cm-slide'), dots = document.querySelectorAll('#cmDots i'), cnt = document.getElementById('cmCount');
  function idx() { var w = slides[0].getBoundingClientRect().width + 12; return Math.max(0, Math.min(slides.length - 1, Math.round(t.scrollLeft / w))); }
  function upd() { var i = idx(); dots.forEach(function (d, k) { d.classList.toggle('on', k === i); }); if (cnt) cnt.textContent = (i + 1) + ' / ' + slides.length + (i < slides.length - 1 ? ' · swipe →' : ' · that’s all, toy 🎀'); }
  function go(d) { var i = Math.max(0, Math.min(slides.length - 1, idx() + d)); t.scrollTo({ left: slides[i].offsetLeft - slides[0].offsetLeft, behavior: 'smooth' }); }
  var w = t.parentNode;
  w.querySelector('.cm-nav.prev').addEventListener('click', function () { go(-1); });
  w.querySelector('.cm-nav.next').addEventListener('click', function () { go(1); });
  t.addEventListener('keydown', function (e) { if (e.key === 'ArrowRight') { go(1); } if (e.key === 'ArrowLeft') { go(-1); } });
  var raf; t.addEventListener('scroll', function () { cancelAnimationFrame(raf); raf = requestAnimationFrame(upd); }, { passive: true });
  upd();
})();
