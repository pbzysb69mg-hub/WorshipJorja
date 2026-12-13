/* Worship Jorja service worker (installable app). SAFE BY DESIGN:
   - It NEVER caches PHP pages or responses (.php, directory URLs, /admin/, /api/, /private/, login/session pages),
     POST/other methods, cross-origin requests, range requests, or any response with Set-Cookie / no-store.
   - Navigations are network-only; if the network is down it shows the static /offline.html fallback.
   - Only same-origin static assets (css, js, icons, images, fonts) are cached, in a versioned cache.
   Bump VERSION to drop old caches. */
var VERSION = 'wj-static-v2';
var OFFLINE_URL = '/offline.html';
var PRECACHE = [
  OFFLINE_URL,
  '/images/app/icon-192.png',
  '/images/app/icon-512.png',
  '/images/app/apple-touch-icon.png'
];
// Only these extensions may ever be stored.
var STATIC_RE = /\.(?:css|js|png|jpe?g|webp|gif|svg|ico|woff2?)$/i;
// Never touch these paths, whatever their extension.
var PRIVATE_RE = /^\/(?:admin|api|private|media)(?:\/|$)|\.php$|^\/(?:login|logout|account|messages|join|forgot|reset|checkout|watch|my-videos|my-stats|freebies|unsubscribe)\b/i;

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(VERSION).then(function (c) {
    return Promise.all(PRECACHE.map(function (u) {
      return fetch(u, { cache: 'reload', credentials: 'omit' }).then(function (r) {
        if (r.ok) return c.put(u, r);
      }).catch(function () {});
    }));
  }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k.indexOf('wj-static-') === 0 && k !== VERSION; })
      .map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

function safeToStore(res) {
  if (!res || !res.ok || res.status !== 200 || res.type !== 'basic' || res.redirected) return false;
  if (res.headers.get('set-cookie')) return false;
  var cc = (res.headers.get('cache-control') || '').toLowerCase();
  if (/no-store|private/.test(cc)) return false;
  return true;
}

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;                 // never handle POST etc.
  var url;
  try { url = new URL(req.url); } catch (err) { return; }
  if (url.origin !== self.location.origin) return;  // cross-origin: browser default
  if (req.headers.has('range')) return;            // media streaming: browser default

  // Page loads: always go to the network (fresh, personalised pages). Offline -> branded fallback.
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(function () {
      return caches.match(OFFLINE_URL).then(function (r) {
        return r || new Response('You\'re offline. Come back when you\'ve got signal, toy.', {
          status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
      });
    }));
    return;
  }

  // Everything else: only cache plain static assets outside private paths.
  if (PRIVATE_RE.test(url.pathname) || !STATIC_RE.test(url.pathname)) return;

  e.respondWith(caches.open(VERSION).then(function (cache) {
    return cache.match(req).then(function (hit) {
      var refresh = fetch(req).then(function (res) {
        if (safeToStore(res)) { try { cache.put(req, res.clone()); } catch (err) {} }
        return res;
      });
      if (hit) { refresh.catch(function () {}); return hit; }
      return refresh;
    });
  }));
});

/* ---- Web Push (opt-in; messages are only ever sent by Jorja) ---------------------------------
   Push events never touch the cache. The payload is JSON: {title, body, url, tag}. */
self.addEventListener('push', function (e) {
  var d = {};
  try { d = e.data ? e.data.json() : {}; } catch (err) { d = { body: e.data ? e.data.text() : '' }; }
  var title = (d.title || 'Worship Jorja 🎀').toString().slice(0, 100);
  var opts = {
    body: (d.body || '').toString().slice(0, 240),
    icon: '/images/app/icon-192.png',
    badge: '/images/app/badge-96.png',
    tag: d.tag || 'wj-push',
    renotify: true,
    data: { url: d.url || '/control.php' }
  };
  e.waitUntil(self.registration.showNotification(title, opts));
});

self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var target = '/control.php';
  try {
    var u = new URL((e.notification.data && e.notification.data.url) || '/control.php', self.location.origin);
    if (u.origin === self.location.origin) target = u.pathname + u.search + u.hash;   // same-origin only
  } catch (err) {}
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (var i = 0; i < list.length; i++) {
      var c = list[i];
      if (c.url && new URL(c.url).origin === self.location.origin && 'focus' in c) {
        return c.focus().then(function (w) { return (w && 'navigate' in w) ? w.navigate(target) : w; }).catch(function () { return self.clients.openWindow(target); });
      }
    }
    return self.clients.openWindow(target);
  }));
});
