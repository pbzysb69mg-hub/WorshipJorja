(function () {
  'use strict';
  // "Turn on notifications 🔔": every step happens because the member tapped. Nothing is subscribed silently.
  var root = document.querySelector('.wj-push'); if (!root) return;
  var btnOn = root.querySelector('[data-act=on]'), btnOff = root.querySelector('[data-act=off]'), st = root.querySelector('.wj-push-status');
  var api = root.getAttribute('data-api'), csrf = root.getAttribute('data-csrf'), key = root.getAttribute('data-key');
  var ua = navigator.userAgent || '';
  var ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;

  function say(t, bad) { st.textContent = t || ''; st.className = 'wj-push-status' + (bad ? ' bad' : ''); }
  function u8(b64) { var p = '='.repeat((4 - b64.length % 4) % 4), s = atob((b64 + p).replace(/-/g, '+').replace(/_/g, '/')), a = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) a[i] = s.charCodeAt(i); return a; }
  function b64(buf) { var s = '', a = new Uint8Array(buf); for (var i = 0; i < a.length; i++) s += String.fromCharCode(a[i]); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function post(data) { var fd = new FormData(); fd.append('csrf', csrf); for (var k in data) fd.append(k, data[k]); return fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function show(on) { btnOn.hidden = on; btnOff.hidden = !on; }
  function swReg() {
    return navigator.serviceWorker.getRegistration('/').then(function (r) { return r || navigator.serviceWorker.register('/sw.js', { scope: '/' }); }).then(function () { return navigator.serviceWorker.ready; });
  }

  // iPhone only supports web push from the home-screen app (iOS 16.4+).
  if (ios && !standalone) {
    say('', false);
    st.innerHTML = 'Save me to your home screen first, toy. <a href="/app.php">Show me how 📲</a>';
    return;
  }
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    say('This browser can’t do notifications. Try Chrome, or save me to your home screen.', true);
    return;
  }
  if (Notification.permission === 'denied') { say('Notifications are blocked for this site. Unblock them in your phone or browser settings, then come back.', true); return; }

  function refresh() {
    swReg().then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
      if (!sub) { show(false); return; }
      return fetch(api + '?endpoint=' + encodeURIComponent(sub.endpoint), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (j && j.subscribed) { show(true); say('Notifications are ON 🔔 Good toy.'); } else { show(false); }
      });
    }).catch(function () { show(false); });
  }

  btnOn.addEventListener('click', function () {
    btnOn.disabled = true; say('Asking your phone… tap Allow.');
    Notification.requestPermission().then(function (perm) {
      if (perm !== 'granted') { say('You said no. Brave. Change your mind in your phone settings if you dare.', true); btnOn.disabled = false; return; }
      return swReg().then(function (reg) {
        return reg.pushManager.getSubscription().then(function (sub) { return sub || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8(key) }); });
      }).then(function (sub) {
        var j = sub.toJSON();
        return post({ action: 'subscribe', endpoint: sub.endpoint, p256dh: (j.keys && j.keys.p256dh) || b64(sub.getKey('p256dh')), auth: (j.keys && j.keys.auth) || b64(sub.getKey('auth')) });
      }).then(function (j) {
        btnOn.disabled = false;
        if (j && j.ok) { show(true); say('Notifications are ON 🔔 I’ll buzz you when I feel like it.'); } else { say((j && j.error) || 'Could not turn them on. Try again.', true); }
      });
    }).catch(function () { btnOn.disabled = false; say('Could not turn them on. Try again in a minute.', true); });
  });
  btnOff.addEventListener('click', function () {
    btnOff.disabled = true;
    swReg().then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
      if (!sub) return null;
      var ep = sub.endpoint;
      return post({ action: 'unsubscribe', endpoint: ep }).then(function () { return sub.unsubscribe(); });
    }).then(function () { btnOff.disabled = false; show(false); say('Notifications are off. For now.'); })
      .catch(function () { btnOff.disabled = false; say('Could not turn them off. Try again.', true); });
  });
  refresh();
})();
