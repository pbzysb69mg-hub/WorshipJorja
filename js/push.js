(function () {
  'use strict';
  // "Turn on notifications 🔔". Tap once. After that every time the app opens it quietly re-checks and re-saves this phone's
  // subscription, so sends keep working with no more tapping. requestPermission() runs straight from the tap (iOS needs that).
  // Handles every .wj-push widget on the page. A widget with data-prompt (top of the toy file) pops up as a big card once per
  // visit while notifications are off, and tucks itself away once they're on.
  if (window.__wjPush) return; window.__wjPush = 1;
  var roots = [].slice.call(document.querySelectorAll('.wj-push')); if (!roots.length) return;
  var api = roots[0].getAttribute('data-api'), csrf = roots[0].getAttribute('data-csrf'), key = roots[0].getAttribute('data-key');
  var ua = navigator.userAgent || '';
  var ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
  var asked = false; try { asked = sessionStorage.getItem('wjPushAsked') === '1'; } catch (e) {}

  function q(r, s) { return r.querySelector(s); }
  function each(fn) { roots.forEach(fn); }
  function say(t, bad) { each(function (r) { var st = q(r, '.wj-push-status'); st.textContent = t || ''; st.className = 'wj-push-status' + (bad ? ' bad' : ''); }); }
  function u8(b64) { var p = '='.repeat((4 - b64.length % 4) % 4), s = atob((b64 + p).replace(/-/g, '+').replace(/_/g, '/')), a = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) a[i] = s.charCodeAt(i); return a; }
  function b64(buf) { var s = '', a = new Uint8Array(buf); for (var i = 0; i < a.length; i++) s += String.fromCharCode(a[i]); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function post(data) { var fd = new FormData(); fd.append('csrf', csrf); for (var k in data) fd.append(k, data[k]); return fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function timeout(p, ms) { return Promise.race([p, new Promise(function (_, rej) { setTimeout(function () { rej(new Error('timeout')); }, ms); })]); }
  function wrap(r) { return r.closest('.wj-notif-wrap'); }
  function later() { try { sessionStorage.setItem('wjPushAsked', '1'); } catch (e) {} each(function (r) { var w = wrap(r); if (w) w.classList.remove('wj-modal'); }); }
  function show(on) {
    each(function (r) {
      q(r, '[data-act=on]').hidden = on; q(r, '[data-act=off]').hidden = !on;
      var w = wrap(r); if (w) { w.hidden = on; if (on) w.classList.remove('wj-modal'); }
    });
  }
  // Big pop-up card (prompt widgets only) unless they already waved it away this visit.
  function offer() {
    if (asked) return;
    each(function (r) {
      var w = wrap(r); if (!w || !r.hasAttribute('data-prompt') || w.hidden) return;
      w.classList.add('wj-modal');
      if (!q(w, '.wj-push-later')) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'wj-push-later'; b.textContent = 'Maybe later';
        b.addEventListener('click', later); q(r, '.wj-push-actions').appendChild(b);
      }
    });
  }

  // iPhone only supports web push from the home-screen app (iOS 16.4+): show the steps instead of a dead button.
  if (ios && !standalone) {
    each(function (r) {
      q(r, '.wj-push-ios').hidden = false; q(r, '.wj-push-actions').hidden = !r.hasAttribute('data-prompt') ? true : false; q(r, '[data-act=on]').hidden = true; q(r, '[data-act=off]').hidden = true;
      if (!r.hasAttribute('data-prompt')) q(r, '.wj-push-status').innerHTML = 'Save me to your home screen first, toy. <a href="/app.php">Show me how 📲</a>';
    });
    offer(); return;
  }
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    say(ios ? 'This iPhone needs iOS 16.4 or newer for notifications. Update it, then open me from the home-screen icon.' : 'This browser can’t do notifications. Try Chrome, or save me to your home screen.', true);
    each(function (r) { q(r, '[data-act=on]').hidden = true; }); return;
  }
  if (Notification.permission === 'denied') {
    say('Notifications are blocked for this app. iPhone: Settings → Notifications → this app → Allow. Then reopen it.', true);
    each(function (r) { q(r, '[data-act=on]').hidden = true; }); return;
  }

  // Show the button straight away; the checks below only flip it to ON. Never leave her staring at nothing.
  show(false);
  var regP = navigator.serviceWorker.register('/sw.js', { scope: '/' }).then(function () { return timeout(navigator.serviceWorker.ready, 10000); });
  function getSub(reg) {
    return reg.pushManager.getSubscription().then(function (s) {
      return s || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8(key) });
    }).catch(function () {   // an old subscription made with a different key: drop the local one and make a fresh one
      return reg.pushManager.getSubscription().then(function (s) { return s ? s.unsubscribe() : true; }).then(function () { return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8(key) }); });
    });
  }
  function save(sub) {
    var j = sub.toJSON();
    return post({ action: 'subscribe', endpoint: sub.endpoint, p256dh: (j.keys && j.keys.p256dh) || b64(sub.getKey('p256dh')), auth: (j.keys && j.keys.auth) || b64(sub.getKey('auth')) });
  }
  function askPerm() { return new Promise(function (resolve) { var r = Notification.requestPermission(resolve); if (r && r.then) r.then(resolve); }); }

  function turnOn(btn) {
    btn.disabled = true; say('Asking your phone… tap Allow.');
    askPerm().then(function (perm) {   // requestPermission() above ran straight from the tap
      if (perm !== 'granted') { say('You said no. Brave. Change your mind in your phone settings if you dare.', true); btn.disabled = false; return; }
      return regP.then(getSub).then(save).then(function (j) {
        btn.disabled = false;
        if (j && j.ok) { show(true); say('Notifications are ON 🔔 I’ll buzz you when I feel like it.'); } else { say((j && j.error) || 'Could not turn them on. Try again.', true); }
      });
    }).catch(function () { btn.disabled = false; say('Could not turn them on. Close the app, open it again and tap once more.', true); });
  }
  function turnOff(btn) {
    btn.disabled = true;
    regP.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
      if (!sub) return null;
      var ep = sub.endpoint;
      return post({ action: 'unsubscribe', endpoint: ep }).then(function () { return sub.unsubscribe(); });
    }).then(function () { btn.disabled = false; show(false); say('Notifications are off. For now.'); })
      .catch(function () { btn.disabled = false; say('Could not turn them off. Try again.', true); });
  }
  each(function (r) {
    q(r, '[data-act=on]').addEventListener('click', function () { turnOn(this); });
    q(r, '[data-act=off]').addEventListener('click', function () { turnOff(this); });
  });

  if (Notification.permission === 'granted') {
    // Already allowed on this phone: silently make sure the subscription exists and is saved on the server. No tap, no prompt.
    show(true); say('Notifications are ON 🔔 Good toy.');
    regP.then(getSub).then(function (sub) {
      return fetch(api + '?endpoint=' + encodeURIComponent(sub.endpoint), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        return (j && j.subscribed) ? j : save(sub);
      });
    }).then(function (j) { if (!(j && (j.ok || j.subscribed))) { show(false); offer(); } })
      .catch(function () { show(false); offer(); });
  } else { offer(); }
})();
