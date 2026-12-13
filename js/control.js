(function () {
  'use strict';
  // Countdowns
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function tick() {
    var els = document.querySelectorAll('.ctl-count[data-end]');
    var now = Date.now();
    for (var i = 0; i < els.length; i++) {
      var el = els[i], left = Math.max(0, Math.floor((+el.getAttribute('data-end') - now) / 1000));
      var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
      el.textContent = (d > 0 ? d + 'd ' : '') + pad(h) + ':' + pad(m) + ':' + pad(s);
      if (left === 0 && el.classList.contains('big') && !el.getAttribute('data-done')) { el.setAttribute('data-done', '1'); setTimeout(function () { location.reload(); }, 1500); }
    }
  }
  tick(); setInterval(tick, 1000);

  // Keypads (real PIN form + cosmetic splash on the sales page)
  function keypad(padId, dotsId, onFull) {
    var pad = document.getElementById(padId), dots = document.getElementById(dotsId);
    if (!pad || !dots) return;
    var val = '';
    function draw() { var d = dots.querySelectorAll('i'); for (var i = 0; i < d.length; i++) d[i].className = i < val.length ? 'on' : ''; }
    pad.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      var k = b.getAttribute('data-k');
      if (k === 'del') val = val.slice(0, -1); else if (k === 'clr') val = ''; else if (val.length < 4) val += k;
      draw();
      if (val.length === 4) onFull(val);
    });
  }
  keypad('keypad', 'pinDots', function (v) { var f = document.getElementById('pinForm'); document.getElementById('pinVal').value = v; f.submit(); });
  var splash = document.getElementById('splash');
  if (splash) {
    try { if (sessionStorage.getItem('wjCtlSplash') === '1') splash.remove(); } catch (e) {}
    keypad('splashPad', 'splashDots', function () { try { sessionStorage.setItem('wjCtlSplash', '1'); } catch (e) {} splash.classList.add('gone'); setTimeout(function () { splash.remove(); }, 600); });
  }

  // One-tap location: only when the member taps, using the browser's own permission prompt. No background tracking.
  function radar(stateText) {
    var o = document.getElementById('ctlRadar');
    if (!o) {
      o = document.createElement('div'); o.id = 'ctlRadar'; o.className = 'ctl-radar-wrap';
      o.innerHTML = '<div class="ctl-radar"><i class="r1"></i><i class="r2"></i><i class="r3"></i><span class="sweep"></span><b class="dot">📍</b></div><p class="ctl-radar-txt"></p><p class="ctl-radar-sub"></p>';
      document.body.appendChild(o);
    }
    o.className = 'ctl-radar-wrap show'; o.querySelector('.ctl-radar-txt').textContent = stateText; o.querySelector('.ctl-radar-sub').textContent = '';
    return o;
  }
  function ukTime() { try { return new Date().toLocaleString('en-GB', { timeZone: 'Europe/London', weekday: 'short', hour: '2-digit', minute: '2-digit', day: 'numeric', month: 'short' }) + ' (UK)'; } catch (e) { return new Date().toLocaleString(); } }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.js-geo'); if (!b) return;
    var form = b.closest('form'), st = form.querySelector('.ctl-geo-status');
    if (!navigator.geolocation) { if (st) st.textContent = 'Your browser can’t share location.'; return; }
    var o = radar('Locating my toy…');
    o.querySelector('.ctl-radar-sub').textContent = 'Allow location when your phone asks.';
    b.disabled = true;
    var t0 = Date.now();
    navigator.geolocation.getCurrentPosition(function (p) {
      form.querySelector('[name=lat]').value = p.coords.latitude.toFixed(6);
      form.querySelector('[name=lng]').value = p.coords.longitude.toFixed(6);
      form.querySelector('[name=acc]').value = Math.round(p.coords.accuracy || 0);
      setTimeout(function () {   // let the scan play for a moment, it's the drama she wants
        o.className = 'ctl-radar-wrap show done';
        o.querySelector('.ctl-radar-txt').textContent = 'Location logged 📍 Good boy.';
        o.querySelector('.ctl-radar-sub').textContent = ukTime() + ' · ±' + Math.round(p.coords.accuracy || 0) + 'm';
        if (st) st.textContent = '📍 Locked on ' + ukTime() + '. Now send it.';
        b.disabled = false;
        setTimeout(function () {
          if (b.getAttribute('data-submit') === '1') { form.submit(); } else { o.className = 'ctl-radar-wrap'; }
        }, 1600);
      }, Math.max(0, 1800 - (Date.now() - t0)));
    }, function () {
      o.className = 'ctl-radar-wrap show fail';
      o.querySelector('.ctl-radar-txt').textContent = 'Signal lost. Hiding from me?';
      o.querySelector('.ctl-radar-sub').textContent = 'Location was blocked. Allow it in your browser settings and try again.';
      if (st) st.textContent = 'Location blocked.';
      b.disabled = false;
      setTimeout(function () { o.className = 'ctl-radar-wrap'; }, 3200);
    }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
  });

  // Proof form: only show the add-on picker for add-ons
  var kind = document.getElementById('pKind'), addon = document.getElementById('pAddon');
  function sync() { if (addon) addon.style.display = kind && kind.value === 'addon' ? '' : 'none'; }
  if (kind) { kind.addEventListener('change', sync); sync(); }

  // Show chosen file names
  document.addEventListener('change', function (e) {
    if (e.target.matches('.ctl-file input[type=file]') && e.target.files[0]) { e.target.parentNode.setAttribute('data-name', e.target.files[0].name); }
  });
})();
