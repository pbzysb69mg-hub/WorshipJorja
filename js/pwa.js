/* Worship Jorja installable app: registers the safe service worker and shows the dismissible
   "Get the WorshipJorja app" banner on the home page and member pages. */
(function () {
  'use strict';
  var DISMISS_KEY = 'wj-app-banner-dismissed';
  var deferredPrompt = null;

  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {});
    });
  }

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredPrompt = e;
    window.wjInstallPrompt = e;
    document.dispatchEvent(new CustomEvent('wj-install-available'));
  });
  window.addEventListener('appinstalled', function () {
    deferredPrompt = null;
    try { localStorage.setItem(DISMISS_KEY, '1'); } catch (e) {}
    var b = document.getElementById('wjAppBanner');
    if (b) b.remove();
  });

  function isStandalone() {
    return (window.matchMedia && (window.matchMedia('(display-mode: standalone)').matches ||
      window.matchMedia('(display-mode: fullscreen)').matches)) || window.navigator.standalone === true;
  }
  function isIOS() {
    var ua = navigator.userAgent || '';
    return /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  }
  function dismissed() { try { return localStorage.getItem(DISMISS_KEY) === '1'; } catch (e) { return false; } }
  function isBannerPage() {
    var p = location.pathname.replace(/\/index(-preview)?\.html$/, '/');
    if (p === '/' || p === '') return true;
    return /^\/(account|messages|freebies|my-stats|my-videos)\.php$/.test(p);
  }
  function ageGateOpen() {
    var g = document.getElementById('ageGate');
    if (!g) return false;
    if (document.documentElement.classList.contains('age-gated')) return true;
    var cs = window.getComputedStyle(g);
    return cs.display !== 'none' && cs.visibility !== 'hidden';
  }

  function showBanner() {
    if (document.getElementById('wjAppBanner') || isStandalone() || dismissed() || !isBannerPage()) return;
    if (ageGateOpen()) { setTimeout(showBanner, 800); return; }
    if (!document.getElementById('wjAppCss')) {
      var l = document.createElement('link');
      l.id = 'wjAppCss'; l.rel = 'stylesheet'; l.href = '/css/pwa.css?v=1';
      document.head.appendChild(l);
    }
    var ios = isIOS();
    var sub = deferredPrompt ? 'One tap and I live on your phone.'
      : ios ? 'Tap Share, then Add to Home Screen.'
      : 'Save me to your home screen.';
    var b = document.createElement('div');
    b.id = 'wjAppBanner';
    b.setAttribute('role', 'dialog');
    b.setAttribute('aria-label', 'Get the WorshipJorja app');
    b.innerHTML =
      '<img src="/images/app/icon-192.png" alt="" width="52" height="52">' +
      '<div class="wj-app-txt"><div class="wj-app-title">Get the WorshipJorja app 🎀</div>' +
      '<div class="wj-app-sub">' + sub + '</div>' +
      '<div class="wj-app-actions">' +
      (deferredPrompt ? '<button type="button" class="wj-app-btn" id="wjAppInstall">INSTALL 📲</button>' : '') +
      '<a class="' + (deferredPrompt ? 'wj-app-how' : 'wj-app-btn') + '" href="/app.php">' + (deferredPrompt ? 'How it works' : 'SHOW ME HOW 🎀') + '</a>' +
      '</div></div>' +
      '<button type="button" class="wj-app-x" aria-label="Dismiss">✕</button>';
    document.body.appendChild(b);
    b.querySelector('.wj-app-x').addEventListener('click', function () {
      try { localStorage.setItem(DISMISS_KEY, '1'); } catch (e) {}
      b.remove();
    });
    var ib = document.getElementById('wjAppInstall');
    if (ib) ib.addEventListener('click', function () {
      if (!deferredPrompt) return;
      deferredPrompt.prompt();
      deferredPrompt.userChoice.then(function () { deferredPrompt = null; b.remove(); }).catch(function () {});
    });
  }
  document.addEventListener('wj-install-available', function () {
    var b = document.getElementById('wjAppBanner');
    if (b) b.remove();
    setTimeout(showBanner, 50);
  });
  function start() { setTimeout(showBanner, 1800); }
  if (document.readyState === 'complete') start(); else window.addEventListener('load', start);
})();
