(function () {
  'use strict';
  // In-app pop-ups for owner messages. Polls a tiny endpoint every ~25s while the page is visible, so messages show up on
  // screen even when push notifications are off. Only logged-in members get any messages; nothing runs in the background.
  if (window.__wjInbox) return; window.__wjInbox = 1;
  var me = document.currentScript, csrf = me && me.getAttribute('data-csrf') || '';
  var shown = {}, box = null, timer = null, INTERVAL = 25000;

  var css = document.createElement('style');
  css.textContent = '#wjInbox{position:fixed;z-index:100000;left:10px;right:10px;top:max(10px,env(safe-area-inset-top));display:flex;flex-direction:column;gap:8px;pointer-events:none;max-width:520px;margin:0 auto}' +
    '.wj-in{pointer-events:auto;display:flex;gap:12px;align-items:flex-start;padding:14px 14px 14px 16px;border-radius:20px;color:#fff;font:500 0.95rem/1.35 Inter,system-ui,sans-serif;background:linear-gradient(135deg,#ff2f92,#ff5fae 60%,#e8b4a0);box-shadow:0 12px 34px rgba(255,47,146,0.55),0 0 0 1px rgba(255,255,255,0.35) inset;animation:wjin .35s cubic-bezier(.2,.9,.3,1.2)}' +
    '.wj-in .t{font-weight:800;font-size:0.78rem;letter-spacing:0.07em;text-transform:uppercase;opacity:.95}.wj-in .b{margin-top:3px;word-break:break-word;font-size:1rem}' +
    '.wj-in .c{flex:0 0 auto;margin-left:auto;border:0;background:rgba(0,0,0,0.22);color:#fff;width:34px;height:34px;border-radius:50%;font-size:1.2rem;line-height:1;cursor:pointer}' +
    '.wj-in .m{flex:1 1 auto;min-width:0;cursor:pointer}.wj-in .i{font-size:1.5rem;line-height:1}@keyframes wjin{from{transform:translateY(-120%);opacity:0}to{transform:none;opacity:1}}';
  document.head.appendChild(css);

  function post(ids) {
    if (!ids.length || !csrf) return;
    var fd = new FormData(); fd.append('csrf', csrf); ids.forEach(function (i) { fd.append('ids[]', i); });
    fetch('/api/inbox.php', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
  }
  function dismiss(el, id) { post([id]); el.style.opacity = '0'; el.style.transition = 'opacity .2s'; setTimeout(function () { el.remove(); }, 200); }
  function show(m) {
    if (shown[m.id]) return; shown[m.id] = 1;
    if (!box) { box = document.createElement('div'); box.id = 'wjInbox'; box.setAttribute('role', 'alert'); document.body.appendChild(box); }
    var el = document.createElement('div'); el.className = 'wj-in';
    var ic = document.createElement('div'); ic.className = 'i'; ic.textContent = '🔔';
    var mm = document.createElement('div'); mm.className = 'm';
    var t = document.createElement('div'); t.className = 't'; t.textContent = m.title;
    var b = document.createElement('div'); b.className = 'b'; b.textContent = m.body;
    mm.appendChild(t); mm.appendChild(b);
    var c = document.createElement('button'); c.className = 'c'; c.type = 'button'; c.setAttribute('aria-label', 'Dismiss'); c.textContent = '×';
    c.addEventListener('click', function (e) { e.stopPropagation(); dismiss(el, m.id); });
    mm.addEventListener('click', function () {
      post([m.id]);
      try { var u = new URL(m.url, location.origin); if (u.origin === location.origin && (u.pathname + u.search) !== (location.pathname + location.search)) { location.href = u.pathname + u.search + u.hash; return; } } catch (e) {}
      dismiss(el, m.id);
    });
    el.appendChild(ic); el.appendChild(mm); el.appendChild(c); box.appendChild(el);
    try { if (navigator.vibrate) navigator.vibrate(180); } catch (e) {}
  }
  function poll() {
    if (document.hidden) return;
    fetch('/api/inbox.php', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j && j.ok && j.messages) j.messages.forEach(show); }).catch(function () {});
  }
  function start() { poll(); timer = setInterval(poll, INTERVAL); }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
