(function () {
  'use strict';
  var wheel = document.getElementById('worWheel');
  if (!wheel || !wheel.getContext) return;
  var wctx = wheel.getContext('2d');
  var card = document.getElementById('worCard');
  var cctx = card.getContext('2d');
  var MODES = JSON.parse(document.getElementById('worData').textContent);
  var SITE = 'https://worshipjorja.co.uk/wheel.php', THRONE = 'https://throne.com/worshipjorja';
  var BOLD = '"Bagel Fat One", "Space Grotesk", Impact, sans-serif';
  var SANS = '"Inter", "Helvetica Neue", Arial, sans-serif';
  var WS = 900, CX = 450, CY = 450, R = 408, TAU = Math.PI * 2;
  var COLS = [
    ['#ff5cb8', '#e0007f'],   // hot pink
    ['#2b0a22', '#07000a'],   // glossy black
    ['#c2158a', '#6e0050'],   // deep magenta
    ['#e9a1a0', '#b45566']    // rose gold / crimson
  ];
  var state = { mode: 0, rot: 0, spinning: false, result: null, hl: -1, name: '' };

  var el = function (id) { return document.getElementById(id); };
  var spinBtn = el('worSpin'), statusEl = el('worStatus'), tabs = Array.prototype.slice.call(document.querySelectorAll('.wor-tab'));
  var nameIn = el('worName'), payEl = el('worPay'), shareEl = el('worShare'), dlEl = el('worDownload');

  function clean(v) { return v.replace(/[\u0000-\u001f<>]/g, '').trim().slice(0, 24); }
  function displayName() {
    var n = clean(state.name);
    if (!n) return '';
    if (/\s/.test(n)) return n.toUpperCase();
    return '@' + n.replace(/^@+/, '').toUpperCase();
  }
  function slices() { return MODES[state.mode].slices; }
  function rr(c, x, y, w, h, r) {
    c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r);
    c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath();
  }
  function fitFont(c, text, maxW, size, min, weight, family) {
    var s = size;
    do { c.font = weight + ' ' + s + 'px ' + family; s -= 1; } while (c.measureText(text).width > maxW && s > min);
    return s + 1;
  }
  function lines2(c, text, maxW) {
    // single line if it fits at a decent size, otherwise split at the space nearest the middle
    c.font = '400 34px ' + BOLD;
    if (c.measureText(text).width <= maxW || text.indexOf(' ') < 0) return [text];
    var best = null, mid = text.length / 2;
    for (var i = 0; i < text.length; i++) if (text.charAt(i) === ' ' && (best === null || Math.abs(i - mid) < Math.abs(best - mid))) best = i;
    return [text.slice(0, best), text.slice(best + 1)];
  }

  function drawWheel() {
    var s = slices(), n = s.length, step = TAU / n, c = wctx;
    c.clearRect(0, 0, WS, WS);
    // rim
    var rim = c.createLinearGradient(0, 0, WS, WS);
    rim.addColorStop(0, '#ffe9a8'); rim.addColorStop(0.35, '#e8a0a8'); rim.addColorStop(0.65, '#fff1d0'); rim.addColorStop(1, '#b8718a');
    c.beginPath(); c.arc(CX, CY, 440, 0, TAU); c.fillStyle = rim; c.fill();
    c.beginPath(); c.arc(CX, CY, 418, 0, TAU); c.fillStyle = '#3a0030'; c.fill();
    for (var b = 0; b < 24; b++) {
      var a = b * TAU / 24;
      c.save(); c.beginPath(); c.arc(CX + Math.cos(a) * 429, CY + Math.sin(a) * 429, 7, 0, TAU);
      c.fillStyle = b % 2 ? '#fff' : '#ff9ad8'; c.shadowColor = '#ff4fc3'; c.shadowBlur = 14; c.fill(); c.restore();
    }
    // slices
    c.save(); c.translate(CX, CY); c.rotate(state.rot);
    for (var i = 0; i < n; i++) {
      var a0 = i * step - step / 2 - Math.PI / 2, a1 = a0 + step, col = COLS[i % 4];
      var g = c.createRadialGradient(0, 0, 40, 0, 0, R);
      g.addColorStop(0, col[1]); g.addColorStop(1, col[0]);
      c.beginPath(); c.moveTo(0, 0); c.arc(0, 0, R, a0, a1); c.closePath(); c.fillStyle = g; c.fill();
      // gloss
      var gl = c.createLinearGradient(Math.cos(a0 + step / 2) * 60, Math.sin(a0 + step / 2) * 60, Math.cos(a0 + step / 2) * R, Math.sin(a0 + step / 2) * R);
      gl.addColorStop(0, 'rgba(255,255,255,.22)'); gl.addColorStop(0.5, 'rgba(255,255,255,.05)'); gl.addColorStop(1, 'rgba(255,255,255,.16)');
      c.fillStyle = gl; c.fill();
      c.lineWidth = 3; c.strokeStyle = 'rgba(255,255,255,.55)'; c.stroke();
      // label
      c.save(); c.rotate(i * step - Math.PI / 2);
      var rose = i % 4 === 3, ls = lines2(c, s[i][0], R - 170), fs = 34;
      ls.forEach(function (t) { fs = Math.min(fs, fitFont(c, t, R - 170, 34, 16, '400', BOLD)); });
      c.font = '400 ' + fs + 'px ' + BOLD; c.textAlign = 'right'; c.textBaseline = 'middle';
      c.lineJoin = 'round'; c.lineWidth = 7; c.strokeStyle = rose ? 'rgba(90,0,40,.85)' : 'rgba(30,0,20,.7)';
      ls.forEach(function (t, k) {
        var y = (k - (ls.length - 1) / 2) * (fs + 4);
        c.strokeText(t, R - 42, y); c.fillStyle = '#fff'; c.fillText(t, R - 42, y);
      });
      c.restore();
    }
    // landed-slice highlight
    if (state.hl >= 0 && !state.spinning) {
      var h0 = state.hl * step - step / 2 - Math.PI / 2;
      c.beginPath(); c.moveTo(0, 0); c.arc(0, 0, R - 3, h0, h0 + step); c.closePath();
      c.lineWidth = 7; c.strokeStyle = '#ffe9a8'; c.shadowColor = '#ffd86b'; c.shadowBlur = 24; c.stroke();
    }
    c.restore();
    // hub
    var hub = c.createRadialGradient(CX - 22, CY - 26, 6, CX, CY, 86);
    hub.addColorStop(0, '#fff8e0'); hub.addColorStop(0.45, '#e8b94a'); hub.addColorStop(1, '#8a5a12');
    c.save(); c.beginPath(); c.arc(CX, CY, 84, 0, TAU); c.fillStyle = hub; c.shadowColor = 'rgba(0,0,0,.6)'; c.shadowBlur = 20; c.fill(); c.restore();
    c.beginPath(); c.arc(CX, CY, 84, 0, TAU); c.lineWidth = 5; c.strokeStyle = '#fff1b8'; c.stroke();
    c.beginPath(); c.arc(CX, CY, 66, 0, TAU); c.lineWidth = 3; c.strokeStyle = 'rgba(110,70,0,.55)'; c.stroke();
    c.font = '400 40px ' + BOLD; c.textAlign = 'center'; c.textBaseline = 'middle';
    c.fillStyle = 'rgba(255,255,255,.7)'; c.fillText('SPIN', CX + 1.5, CY + 3.5);
    c.fillStyle = '#7a0048'; c.fillText('SPIN', CX, CY + 2);
    // pointer (glowing, top)
    c.save(); c.beginPath(); c.moveTo(CX - 34, 4); c.lineTo(CX + 34, 4); c.lineTo(CX, 78); c.closePath();
    var pg = c.createLinearGradient(0, 0, 0, 78); pg.addColorStop(0, '#fff'); pg.addColorStop(1, '#ff4fc3');
    c.fillStyle = pg; c.shadowColor = '#ff00aa'; c.shadowBlur = 30; c.fill();
    c.lineWidth = 5; c.strokeStyle = '#fff'; c.lineJoin = 'round'; c.stroke(); c.restore();
  }

  // ---- fate card ----
  function sparkle(c, x, y, r, a) {
    c.save(); c.translate(x, y); c.globalAlpha = a; c.fillStyle = '#fff'; c.beginPath();
    for (var i = 0; i < 8; i++) { var rad = i % 2 ? r * 0.22 : r, ang = i * Math.PI / 4; c.lineTo(Math.cos(ang) * rad, Math.sin(ang) * rad); }
    c.closePath(); c.shadowColor = '#fff'; c.shadowBlur = r; c.fill(); c.restore();
  }
  function wrap(c, text, maxW) {
    var words = text.split(/\s+/), out = [], line = '';
    words.forEach(function (w) {
      var t = line ? line + ' ' + w : w;
      if (c.measureText(t).width > maxW && line) { out.push(line); line = w; } else line = t;
    });
    if (line) out.push(line);
    return out;
  }
  function drawCard() {
    var r = state.result, c = cctx, W = 1200, H = 750;
    c.clearRect(0, 0, W, H);
    if (!r) return;
    c.save(); rr(c, 0, 0, W, H, 52); c.clip();
    var g = c.createLinearGradient(0, 0, W, H);
    g.addColorStop(0, '#ff2fa3'); g.addColorStop(0.35, '#ff5cb8'); g.addColorStop(0.62, '#f58fb0'); g.addColorStop(0.82, '#e8908e'); g.addColorStop(1, '#d6457f');
    c.fillStyle = g; c.fillRect(0, 0, W, H);
    var v = c.createRadialGradient(W * 0.3, H * 0.2, 40, W * 0.5, H * 0.5, W * 0.8);
    v.addColorStop(0, 'rgba(255,255,255,.22)'); v.addColorStop(1, 'rgba(120,0,60,.22)');
    c.fillStyle = v; c.fillRect(0, 0, W, H);
    c.save(); c.strokeStyle = 'rgba(255,255,255,.07)'; c.lineWidth = 1;
    for (var x = 0; x < W; x += 24) { c.beginPath(); c.moveTo(x, 0); c.lineTo(x, H); c.stroke(); }
    for (var y = 0; y < H; y += 24) { c.beginPath(); c.moveTo(0, y); c.lineTo(W, y); c.stroke(); }
    c.restore();
    c.save(); c.rotate(-0.42);
    var s1 = c.createLinearGradient(0, 0, 220, 0);
    s1.addColorStop(0, 'rgba(255,255,255,0)'); s1.addColorStop(0.5, 'rgba(255,255,255,.28)'); s1.addColorStop(1, 'rgba(255,255,255,0)');
    c.fillStyle = s1; c.fillRect(330, -300, 220, 1600); c.restore();
    var seed = 91; function rnd() { seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0; return seed / 4294967296; }
    for (var i = 0; i < 20; i++) sparkle(c, rnd() * W, rnd() * H, 6 + rnd() * 12, 0.35 + rnd() * 0.5);
    // header
    c.textBaseline = 'alphabetic'; c.textAlign = 'left';
    c.font = '400 54px ' + BOLD; if ('letterSpacing' in c) c.letterSpacing = '3px';
    c.fillStyle = 'rgba(110,0,60,.5)'; c.fillText('WORSHIP JORJA', 73, 103); c.fillStyle = '#fff'; c.fillText('WORSHIP JORJA', 70, 100);
    c.font = '800 21px ' + SANS; if ('letterSpacing' in c) c.letterSpacing = '5px'; c.fillStyle = 'rgba(255,255,255,.95)';
    c.fillText('WHEEL OF RUIN  •  OFFICIAL FATE NOTICE', 72, 138);
    if ('letterSpacing' in c) c.letterSpacing = '1px';
    // mode badge
    var badge = MODES[r.mode].label.toUpperCase();
    c.font = '800 24px ' + SANS; var bw = c.measureText(badge).width + 48;
    rr(c, 70, 168, bw, 48, 24); c.fillStyle = 'rgba(255,255,255,.88)'; c.fill(); c.lineWidth = 3; c.strokeStyle = '#c4007a'; c.stroke();
    c.fillStyle = '#7a0048'; c.textBaseline = 'middle'; c.fillText(badge, 94, 193); c.textBaseline = 'alphabetic';
    var who = displayName();
    c.font = '800 24px ' + SANS; c.textAlign = 'right'; c.fillStyle = '#fff'; c.shadowColor = 'rgba(110,0,60,.55)'; c.shadowBlur = 5;
    c.fillText(who ? 'ISSUED TO: ' + who : 'ISSUED TO: SOME LOSER', 1130, 100); c.shadowBlur = 0; c.textAlign = 'left';
    // title
    var t = r.title.toUpperCase();
    fitFont(c, t, 1060, 88, 36, '400', BOLD);
    if ('letterSpacing' in c) c.letterSpacing = '1px';
    c.fillStyle = 'rgba(110,0,60,.55)'; c.fillText(t, 73, 323);
    var tg = c.createLinearGradient(0, 250, 0, 330); tg.addColorStop(0, '#fffdf2'); tg.addColorStop(1, '#ffe39a');
    c.fillStyle = tg; c.fillText(t, 70, 320);
    // instruction
    if ('letterSpacing' in c) c.letterSpacing = '0px';
    var fs = 48, ls;
    do { c.font = '800 ' + fs + 'px ' + SANS; ls = wrap(c, r.text, 1060); fs -= 2; } while (ls.length > (fs > 40 ? 2 : 4) && fs > 20);
    c.fillStyle = '#fff'; c.shadowColor = 'rgba(110,0,60,.55)'; c.shadowBlur = 6;
    ls.slice(0, 4).forEach(function (l, k) { c.fillText(l, 70, 385 + k * (fs + 16)); });
    c.shadowBlur = 0;
    // bailout
    var bt = 'BAILOUT TRIBUTE: £' + r.bail;
    rr(c, 70, 590, 640, 96, 22);
    var bg = c.createLinearGradient(70, 590, 710, 686); bg.addColorStop(0, '#14000f'); bg.addColorStop(1, '#6a0038');
    c.fillStyle = bg; c.fill(); c.lineWidth = 5; c.strokeStyle = '#ffd86b'; c.stroke();
    c.font = '400 44px ' + BOLD; if ('letterSpacing' in c) c.letterSpacing = '1px';
    c.fillStyle = '#ffe9a8'; c.textBaseline = 'middle'; c.fillText(bt, 100, 640); c.textBaseline = 'alphabetic';
    c.font = '800 22px ' + SANS; if ('letterSpacing' in c) c.letterSpacing = '1px'; c.textAlign = 'right'; c.fillStyle = '#fff'; c.shadowColor = 'rgba(110,0,60,.55)'; c.shadowBlur = 5;
    c.fillText('@WorshipJorja  •  worshipjorja.co.uk/wheel.php', 1130, 722);
    c.textAlign = 'left'; c.shadowBlur = 0;
    c.restore();
    c.save(); rr(c, 2, 2, W - 4, H - 4, 50); c.lineWidth = 4; c.strokeStyle = 'rgba(255,255,255,.65)'; c.stroke(); c.restore();
  }

  // ---- state / UI ----
  function shareText() {
    var r = state.result, who = displayName();
    if (!r) return 'Spin the Wheel of Ruin by @WorshipJorja 🎡 and take your punishment like a good lil toy.\n\nSpin yours, loser:';
    var head = (who ? "I'm " + who.toLowerCase() + ' and I' : 'I') + ' just spun @WorshipJorja\u2019s Wheel of Ruin 🎡 and landed "' + r.title + '". ';
    var tail = ' Bailout: £' + r.bail + '. Spin yours, loser:';
    var room = 262 - head.length - tail.length - 12;
    var body = 'My punishment: ' + r.text;
    if (body.length > room) body = body.slice(0, Math.max(20, room - 1)).replace(/\s+\S*$/, '') + '…';
    return head + body + tail;
  }
  function refresh() {
    var r = state.result;
    shareEl.href = 'https://twitter.com/intent/tweet?text=' + encodeURIComponent(shareText()) + '&url=' + encodeURIComponent(SITE);
    payEl.textContent = r ? 'Pay Bailout Tribute (£' + r.bail + ') on Throne 💸' : 'Pay Bailout Tribute on Throne 💸';
    payEl.href = THRONE;
    dlEl.disabled = !r;
  }
  function showResult(idx) {
    var s = slices()[idx];
    state.result = { mode: state.mode, title: s[0], text: s[1], bail: s[2] };
    el('worEmpty').hidden = true; el('worFate').hidden = false;
    el('worBadge').textContent = MODES[state.mode].label;
    el('worFateTitle').textContent = s[0];
    el('worFateText').textContent = s[1] + ' Or pay the bailout and scurry away.';
    el('worBailAmt').textContent = '£' + s[2];
    drawCard(); refresh();
  }
  function setBusy(b) {
    state.spinning = b; spinBtn.disabled = b;
    tabs.forEach(function (t) { t.disabled = b; });
  }
  function randInt(n) { var a = new Uint32Array(1); crypto.getRandomValues(a); return a[0] % n; }
  function randFloat() { var a = new Uint32Array(1); crypto.getRandomValues(a); return a[0] / 4294967296; }
  function spin() {
    if (state.spinning) return;
    var n = slices().length, step = TAU / n, idx = randInt(n);
    var jitter = (randFloat() - 0.5) * step * 0.7;
    var cur = ((state.rot % TAU) + TAU) % TAU;
    var target = ((-(idx * step + jitter)) % TAU + TAU) % TAU;
    var delta = ((target - cur) % TAU + TAU) % TAU + TAU * (5 + randInt(3));
    var start = state.rot, t0 = null;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var dur = reduce ? 700 : 4000;
    state.hl = -1; setBusy(true); statusEl.textContent = 'Spinning… no backing out now. 😈';
    function frame(ts) {
      if (t0 === null) t0 = ts;
      var p = Math.min(1, (ts - t0) / dur), e = 1 - Math.pow(1 - p, 3);
      state.rot = start + delta * e; drawWheel();
      if (p < 1) { requestAnimationFrame(frame); return; }
      state.rot = start + delta; state.hl = idx; setBusy(false); drawWheel();
      showResult(idx);
      statusEl.textContent = 'Landed on "' + slices()[idx][0] + '". Obey, or pay the bailout. Spin again if you dare.';
    }
    requestAnimationFrame(frame);
  }
  function setMode(i) {
    if (state.spinning) return;
    state.mode = i; state.hl = -1;
    tabs.forEach(function (t, k) { t.classList.toggle('is-on', k === i); t.setAttribute('aria-selected', k === i ? 'true' : 'false'); });
    state.result = null; el('worFate').hidden = true; el('worEmpty').hidden = false;
    statusEl.textContent = MODES[i].label + ' mode loaded. Spin when you\u2019re ready.';
    drawWheel(); refresh();
  }

  tabs.forEach(function (t, i) { t.addEventListener('click', function () { setMode(i); }); });
  spinBtn.addEventListener('click', spin);
  wheel.addEventListener('click', function (ev) {
    var b = wheel.getBoundingClientRect(), x = (ev.clientX - b.left) / b.width * WS - CX, y = (ev.clientY - b.top) / b.height * WS - CY;
    if (Math.sqrt(x * x + y * y) <= 90) spin();
  });
  nameIn.addEventListener('input', function (e) { state.name = e.target.value; drawCard(); refresh(); });
  dlEl.addEventListener('click', function () {
    if (!state.result) return;
    drawCard();
    card.toBlob(function (blob) {
      if (!blob) return;
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'worship-jorja-wheel-fate.png';
      document.body.appendChild(a); a.click(); document.body.removeChild(a); setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
    }, 'image/png');
  });

  drawWheel(); refresh();
  if (document.fonts && document.fonts.load) {
    Promise.all(['40px "Bagel Fat One"', '800 20px "Inter"'].map(function (f) { return document.fonts.load(f, 'Worship Jorja SPIN'); })).then(function () { drawWheel(); drawCard(); }, function () {});
  }
})();
