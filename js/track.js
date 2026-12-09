/* Tiny first-party page-view beacon (no cookies, no third parties). Counts a view, plus clicks on the Apply links.
   Opt out on this device: localStorage 'wj_notrack' = '1' (the owner stats page has a switch for this). */
(function () {
  'use strict';
  try {
    if (localStorage.getItem('wj_notrack') === '1') return;
    if (navigator.doNotTrack === '1' || window.doNotTrack === '1') return;
  } catch (e) { return; }
  var id = '';
  try {
    id = localStorage.getItem('wj_vid') || '';
    if (!/^[A-Za-z0-9]{12,40}$/.test(id)) {
      var a = new Uint8Array(12);
      (window.crypto || window.msCrypto).getRandomValues(a);
      id = Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
      localStorage.setItem('wj_vid', id);
    }
  } catch (e) { return; }
  function send(kind, label, ref) {
    var p = new URLSearchParams();
    p.set('p', location.pathname); p.set('k', kind); p.set('v', id);
    if (label) p.set('l', label);
    if (ref) p.set('r', ref);
    var body = p.toString();
    try {
      if (navigator.sendBeacon && navigator.sendBeacon('api/track.php', new Blob([body], { type: 'application/x-www-form-urlencoded' }))) return;
    } catch (e) {}
    try { fetch('api/track.php', { method: 'POST', body: p, keepalive: true, credentials: 'same-origin' }); } catch (e) {}
  }
  send('view', '', document.referrer || '');
  document.addEventListener('click', function (ev) {
    var el = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
    if (!el) return;
    var href = el.getAttribute('href') || '';
    if (/(^|\/)apply\.php(\?|#|$)/.test(href)) {
      send('click', el.classList.contains('nav-link') ? 'apply_nav' : (el.classList.contains('btn') ? 'apply_button' : 'apply_link'));
    }
  }, true);
})();
