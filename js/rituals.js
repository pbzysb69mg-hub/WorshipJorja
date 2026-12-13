(function () {
  'use strict';
  // Rituals helpers: live counters, no-paste on mantra/lines (type it, toy), live "matches / doesn't" feedback.
  function norm(s) {
    s = (s || '').toLowerCase().replace(/[\u2018\u2019]/g, "'").replace(/[\u201C\u201D]/g, '"');
    try { s = s.replace(/[^\p{L}\p{N}\s]+/gu, ''); } catch (e) { s = s.replace(/[^a-z0-9\s]+/g, ''); }
    return s.replace(/\s+/g, ' ').trim();
  }
  var ta = document.querySelector('#rit-lines textarea[data-min]');
  if (ta) {
    var min = +ta.getAttribute('data-min'), out = document.querySelector('.rit-count');
    function upd() { var n = ta.value.trim().length; out.textContent = n + ' / ' + min + (n >= min ? ' ✓' : ''); out.className = 'ctl-dim rit-count' + (n >= min ? '' : ' bad'); }
    ta.addEventListener('input', upd); upd();
  }
  [].slice.call(document.querySelectorAll('[data-nopaste]')).forEach(function (el) {
    el.addEventListener('paste', function (e) { e.preventDefault(); var m = el.parentNode.querySelector('.rit-match'); if (m) { m.hidden = false; m.className = 'ctl-dim rit-match bad'; m.textContent = 'No pasting. Type it, toy.'; } });
    var want = el.getAttribute('data-match'), m = el.parentNode.querySelector('.rit-match');
    el.addEventListener('input', function () {
      if (!m) return;
      var lines = el.value.split('\n').filter(function (l) { return l.trim() !== ''; });
      if (!lines.length) { m.hidden = true; return; }
      var good = lines.filter(function (l) { return norm(l) === want; }).length;
      m.hidden = false;
      if (el.tagName === 'TEXTAREA') { m.className = 'ctl-dim rit-match' + (good === lines.length ? ' ok' : ' bad'); m.textContent = good + ' correct' + (good < lines.length ? ', ' + (lines.length - good) + ' wrong (they won’t count)' : ''); }
      else { var ok = norm(el.value) === want; m.className = 'ctl-dim rit-match' + (ok ? ' ok' : ''); m.textContent = ok ? 'Perfect. Now send it.' : ''; if (!ok) m.hidden = true; }
    });
  });
  // Proof ping countdown hits zero: tell her it's late (page reload shows LATE state)
  [].slice.call(document.querySelectorAll('.rit-cd')).forEach(function (c) {
    var end = +c.getAttribute('data-end'); var t = setInterval(function () { if (Date.now() > end + 1500) { clearInterval(t); location.reload(); } }, 1000);
  });
})();
