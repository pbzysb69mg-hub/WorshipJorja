/* ============================================================
   Festive falling snow (site-wide, Christmas).
   To switch it off after Christmas: set WJ_SNOW_ENABLED = false
   below (or remove the <script src="js/snow.js"> tags).
   - Lightweight canvas, pointer-events: none, capped at ~30fps
   - Pauses when the tab is hidden
   - Still animates with prefers-reduced-motion (iPhone Low Power Mode sets it),
     just slower and with fewer flakes
   - Skipped on /advent.php while its own snow (day modal) is showing
   ============================================================ */
(function () {
  var WJ_SNOW_ENABLED = true;

  if (!WJ_SNOW_ENABLED) return;
  var mq = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
  if (!window.requestAnimationFrame) return;

  var cv = document.createElement('canvas');
  cv.id = 'wjSnow';
  cv.setAttribute('aria-hidden', 'true');
  cv.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:900;';
  document.body.appendChild(cv);
  var ctx = cv.getContext('2d');
  if (!ctx) { cv.parentNode.removeChild(cv); return; }

  var W = 0, H = 0, dpr = 1, flakes = [], raf = 0, last = 0, running = false;

  function resize() {
    dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    W = window.innerWidth; H = window.innerHeight;
    cv.width = Math.round(W * dpr); cv.height = Math.round(H * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }
  function make(anywhere) {
    var pink = Math.random() < 0.35;
    return {
      x: Math.random() * W,
      y: anywhere ? Math.random() * H : -8,
      r: 1.2 + Math.random() * 2.6,
      vy: 22 + Math.random() * 38,          // px per second
      sw: Math.random() * 6.2832,
      sv: 0.6 + Math.random() * 1.2,
      amp: 8 + Math.random() * 18,          // px per second sideways
      a: 0.45 + Math.random() * 0.4,
      col: pink ? '255,190,228' : '255,255,255'
    };
  }
  // Advent page: its day modal draws its own snow; pause ours meanwhile.
  var advModal = document.getElementById('advModal');
  function blocked() {
    return document.hidden || (advModal && !advModal.hidden);
  }
  var prev = 0;
  function calm() { return !!(mq && mq.matches); }
  function frame(t) {
    if (!running) return;
    raf = requestAnimationFrame(frame);
    if (t - last < (calm() ? 45 : 30)) return;              // ~30fps
    var dt = prev ? Math.min((t - prev) / 1000, 0.1) : 0.033;
    prev = t; last = t;
    ctx.clearRect(0, 0, W, H);
    for (var i = 0; i < flakes.length; i++) {
      var f = flakes[i];
      var k = calm() ? 0.45 : 1;
      f.y += f.vy * dt * k;
      f.sw += f.sv * dt * k;
      f.x += Math.sin(f.sw) * f.amp * dt * k;
      if (f.y - f.r > H) { flakes[i] = make(false); continue; }
      ctx.beginPath();
      ctx.fillStyle = 'rgba(' + f.col + ',' + f.a.toFixed(2) + ')';
      ctx.arc(f.x, f.y, f.r, 0, 6.2832);
      ctx.fill();
    }
  }
  function start() {
    if (running || blocked()) return;
    running = true; prev = 0; last = 0;
    raf = requestAnimationFrame(frame);
  }
  function stop() {
    running = false;
    cancelAnimationFrame(raf);
    ctx.clearRect(0, 0, W, H);
  }
  function sync() { if (blocked()) stop(); else start(); }

  resize();
  var n = Math.round(Math.min(70, Math.max(22, (W * H) / 26000)));
  for (var i = 0; i < n; i++) flakes.push(make(true));

  var rt;
  window.addEventListener('resize', function () {
    clearTimeout(rt);
    rt = setTimeout(resize, 150);
  });
  document.addEventListener('visibilitychange', sync);
  if (advModal && window.MutationObserver) {
    new MutationObserver(sync).observe(advModal, { attributes: true, attributeFilter: ['hidden'] });
  }
  if (mq && mq.addEventListener) {
    mq.addEventListener('change', function () { sync(); });
  }
  start();
})();
