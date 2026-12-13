(function () {
  'use strict';
  // Owner push on the admin panel. Tap once -> this phone is subscribed. After that every open silently re-syncs the
  // subscription, so sends keep working without tapping again. requestPermission() runs straight from the tap (iOS needs that).
  var box = document.getElementById('ownerPush'); if (!box) return;
  var key = box.getAttribute('data-key'), csrf = box.getAttribute('data-csrf');
  function all(s) { return [].slice.call(document.querySelectorAll(s)); }
  var btns = all('.js-own-btn'), pills = all('.js-own-pill'), msgs = all('.js-own-msg'), steps = all('.js-own-ios');
  var ua = navigator.userAgent || '', ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
  function say(t) { msgs.forEach(function (m) { m.textContent = t || ''; }); }
  function pill(on, label) { pills.forEach(function (p) { p.className = 'js-own-pill nb ' + (on ? 'on' : 'off'); p.textContent = label; }); }
  function btn(show, label, dis) { btns.forEach(function (b) { b.hidden = !show; if (label) b.textContent = label; b.disabled = !!dis; }); }
  function u8(b) { var p = '='.repeat((4 - b.length % 4) % 4), s = atob((b + p).replace(/-/g, '+').replace(/_/g, '/')), a = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) a[i] = s.charCodeAt(i); return a; }
  function b64(buf) { var s = '', a = new Uint8Array(buf); for (var i = 0; i < a.length; i++) s += String.fromCharCode(a[i]); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function timeout(p, ms) { return Promise.race([p, new Promise(function (_, rej) { setTimeout(function () { rej(new Error('timeout')); }, ms); })]); }

  if (!key) { pill(false, '🔕 Notifications OFF'); say('Push keys are not installed on the server.'); btn(false); return; }
  if (ios && !standalone) { pill(false, '🔕 Notifications OFF'); steps.forEach(function (s) { s.hidden = false; }); btn(false); return; }
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    pill(false, '🔕 Not available here'); btn(false);
    say(ios ? 'This iPhone needs iOS 16.4 or newer for notifications. Update it, then open this from the home-screen icon.' : 'This browser can’t do notifications. Use Chrome, or on iPhone open this from the home-screen icon.'); return;
  }
  // Register at page load so the worker is ready by the time she taps.
  var regP = navigator.serviceWorker.register('/sw.js', { scope: '/' }).then(function () { return timeout(navigator.serviceWorker.ready, 10000); });
  function getSub(reg) {
    return reg.pushManager.getSubscription().then(function (s) {
      if (s) return s;
      return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8(key) });
    }).catch(function (e) {   // an old subscription made with a different key: drop the local one and make a fresh one
      return reg.pushManager.getSubscription().then(function (s) { return s ? s.unsubscribe() : true; }).then(function () { return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8(key) }); });
    });
  }
  function send(sub, silent) {
    var j = sub.toJSON(), fd = new FormData();
    fd.append('csrf', csrf); fd.append('action', 'owner_push_subscribe'); fd.append('endpoint', sub.endpoint);
    fd.append('p256dh', (j.keys && j.keys.p256dh) || b64(sub.getKey('p256dh'))); fd.append('auth', (j.keys && j.keys.auth) || b64(sub.getKey('auth')));
    if (silent) fd.append('silent', '1');
    return fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function on() { pill(true, '🔔 Notifications ON'); btn(true, 'Send a test to this phone 🔔'); }
  function askPerm() {
    return new Promise(function (resolve) { var r = Notification.requestPermission(resolve); if (r && r.then) r.then(resolve); });
  }
  btns.forEach(function (b) {
    b.addEventListener('click', function () {
      btn(true, null, true); say('Asking your phone… tap Allow.');
      askPerm().then(function (perm) {   // requestPermission() above ran straight from the tap
        if (perm !== 'granted') { say('Notifications are blocked. iPhone: Settings → Notifications → this app → Allow. Then come back and tap again.'); pill(false, '🔕 Blocked'); btn(true, 'Try again 🔔'); return; }
        return regP.then(getSub).then(function (sub) { return send(sub, false); }).then(function (j) {
          if (j && j.ok) { on(); say(j.sent > 0 ? 'Subscribed ✅ A test just went to this phone. Check your notifications.' : 'Subscribed ✅ (the test push didn’t land yet. Tap “Send a test” in a few seconds.)'); }
          else { btn(true, 'Try again 🔔'); say((j && j.error) || 'Could not subscribe. Try again.'); }
        });
      }).catch(function () { btn(true, 'Try again 🔔'); say('Could not turn them on. Close the app, open it again and tap once more.'); });
    });
  });
  if (Notification.permission === 'denied') {
    pill(false, '🔕 Blocked'); btn(false); say('Notifications are blocked for this app. iPhone: Settings → Notifications → this app → Allow. Then reopen it.'); return;
  }
  if (Notification.permission === 'granted') {
    // Already allowed: quietly make sure this phone's subscription is saved on the server. No tap needed, no test push.
    pill(true, '🔔 Notifications ON'); btn(false);
    regP.then(getSub).then(function (sub) { return send(sub, true); }).then(function (j) {
      if (j && j.ok) { on(); } else { pill(false, '🔕 Not saved yet'); btn(true, 'Turn on notifications 🔔'); }
    }).catch(function () { pill(false, '🔕 Not saved yet'); btn(true, 'Turn on notifications 🔔'); });
  } else { pill(false, '🔕 Notifications OFF'); btn(true, 'Turn on notifications 🔔'); }
})();
