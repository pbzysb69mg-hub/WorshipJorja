(function () {
  'use strict';
  var canvas = document.getElementById('sidCanvas');
  if (!canvas || !canvas.getContext) return;
  var ctx = canvas.getContext('2d');
  var W = 1200, H = 750, SITE = 'https://worshipjorja.co.uk/sub-id.php';
  var BOLD = '"Bagel Fat One", "Space Grotesk", Impact, sans-serif';
  var SANS = '"Inter", "Helvetica Neue", Arial, sans-serif';
  var SCRIPT = '"Great Vibes", "Snell Roundhand", "Brush Script MT", cursive';

  var STAMPS = {
    'Cuck': 'CERTIFIED CUCK', 'Foot Boy': 'OWNED FOOT BOY', 'Sissy': 'CERTIFIED SISSY', 'Paypig': 'BANKRUPT PAYPIG',
    'Gooner': 'BRAIN-DEAD GOONER', 'BBC Cuck': 'CERTIFIED BBC CUCK', 'Chastity / Locked': 'LOCKED & USELESS',
    'Beta Loser': 'CERTIFIED BETA LOSER', 'Fin-Slave': 'FIN-SLAVE: OWNED', 'Worshipper': 'DEVOTED WORSHIPPER'
  };
  var VERDICTS = {
    'Cuck': ['Watching someone else win is the only thing you do well.', 'Your wallet pays me, your girl pays someone else. Cute.'],
    'Foot Boy': ['On your knees and still not low enough for my heels.', 'You adore my feet and I adore your bank balance.'],
    'Sissy': ['Pretty little thing. Shame the only thing you can afford is the lip gloss.', 'Heels on, brain off, card out. Good girl.'],
    'Paypig': ['Oink oink. The card is pink and your account is empty.', 'You do not pay for attention, you pay for the privilege of being ignored.'],
    'Gooner': ['Three hours deep and not one brain cell left. Perfect.', 'Edging all day and still can not afford me. Tragic.'],
    'BBC Cuck': ['Your girl is busy and you are paying for the tickets. Sit down.', 'You booked the hotel and then watched. Embarrassing and expensive.'],
    'Chastity / Locked': ['Locked up, loaded up, and still worthless. Hand over the key and the cash.', 'Cage on, wallet open. That is the only erection you are getting.'],
    'Beta Loser': ['Born second place and proud of it. Pay up, champ.', 'Nobody asked, nobody cared, and now everybody is laughing.'],
    'Fin-Slave': ['Your paycheck was mine before it even landed.', 'You were never in control. The direct debit proves it.'],
    'Worshipper': ['Good boy. Kneel properly, tribute properly, thank me properly.', 'You worship, I spend. Perfect arrangement.']
  };
  var MULTI = ['That many kinks and still not a penny of tribute? Embarrassing.', 'Collecting fetishes like a little hoarder. Now collect your wallet.'];
  var NONE = 'Pick your fetishes, loser. I can not humiliate what I can not see.';
  var TAX = {
    '50': ['£50/WK', 'STARTER MUG'], '150': ['£150/WK', 'PROPER PAYPIG'],
    '300': ['£300+/WK', 'OWNED & DRAINED'], '500': ['£500+/WK', 'BANKRUPT CUCK']
  };

  var state = { name: '', fetishes: [], tax: '150', photo: null };

  function hash(s) { var h = 2166136261; for (var i = 0; i < s.length; i++) { h ^= s.charCodeAt(i); h = Math.imul(h, 16777619) >>> 0; } return h >>> 0; }
  function rng(seed) { var a = seed >>> 0; return function () { a = (Math.imul(a, 1664525) + 1013904223) >>> 0; return a / 4294967296; }; }
  function clean(v) { return v.replace(/[\u0000-\u001f<>]/g, '').trim().slice(0, 24); }
  function displayName() {
    var n = clean(state.name);
    if (!n) return '';
    if (/\s/.test(n)) return n.toUpperCase();
    return '@' + n.replace(/^@+/, '').toUpperCase();
  }
  function seedKey() { return clean(state.name).replace(/^@+/, '').toLowerCase(); }
  function cardNumber() {
    var r = rng(hash(seedKey() || 'loser')), d = '';
    for (var i = 0; i < 8; i++) d += Math.floor(r() * 10);
    return '4069 0000 ' + d.slice(0, 4) + ' ' + d.slice(4);
  }
  function stampText() { return state.fetishes.length ? STAMPS[state.fetishes[0]] : 'UNCLASSIFIED LOSER'; }
  function verdict() {
    if (!state.fetishes.length) return NONE;
    var h = hash(seedKey() + state.fetishes.join('|'));
    var list = state.fetishes.length >= 4 && h % 2 === 0 ? MULTI : VERDICTS[state.fetishes[0]];
    return list[h % list.length];
  }

  function rr(x, y, w, h, r) {
    ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath();
  }
  function fit(text, maxW, size, weight, family, min) {
    var s = size;
    do { ctx.font = weight + ' ' + s + 'px ' + family; s -= 1; } while (ctx.measureText(text).width > maxW && s > (min || 12));
  }
  function sparkle(x, y, r, a) {
    ctx.save(); ctx.translate(x, y); ctx.globalAlpha = a; ctx.fillStyle = '#fff';
    ctx.beginPath();
    for (var i = 0; i < 8; i++) { var rad = i % 2 ? r * 0.22 : r, ang = i * Math.PI / 4; ctx.lineTo(Math.cos(ang) * rad, Math.sin(ang) * rad); }
    ctx.closePath(); ctx.shadowColor = '#fff'; ctx.shadowBlur = r; ctx.fill(); ctx.restore();
  }

  function background() {
    var g = ctx.createLinearGradient(0, 0, W, H);
    g.addColorStop(0, '#ff2fa3'); g.addColorStop(0.35, '#ff5cb8'); g.addColorStop(0.62, '#f58fb0'); g.addColorStop(0.82, '#e8908e'); g.addColorStop(1, '#d6457f');
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    var v = ctx.createRadialGradient(W * 0.3, H * 0.2, 40, W * 0.5, H * 0.5, W * 0.8);
    v.addColorStop(0, 'rgba(255,255,255,.22)'); v.addColorStop(1, 'rgba(120,0,60,.22)');
    ctx.fillStyle = v; ctx.fillRect(0, 0, W, H);
    // fine security grid
    ctx.save(); ctx.strokeStyle = 'rgba(255,255,255,.07)'; ctx.lineWidth = 1;
    for (var x = 0; x < W; x += 24) { ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, H); ctx.stroke(); }
    for (var y = 0; y < H; y += 24) { ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke(); }
    // guilloche waves
    ctx.strokeStyle = 'rgba(255,255,255,.13)'; ctx.lineWidth = 1.2;
    for (var k = 0; k < 26; k++) {
      ctx.beginPath();
      for (var t = 0; t <= W; t += 8) {
        var yy = 380 + k * 9 - 120 + Math.sin(t / 60 + k * 0.35) * 34 + Math.sin(t / 23 + k * 0.2) * 9;
        if (t === 0) ctx.moveTo(t, yy); else ctx.lineTo(t, yy);
      }
      ctx.stroke();
    }
    ctx.restore();
    // diagonal sheen bands
    ctx.save(); ctx.rotate(-0.42);
    var s1 = ctx.createLinearGradient(0, 0, 220, 0);
    s1.addColorStop(0, 'rgba(255,255,255,0)'); s1.addColorStop(0.5, 'rgba(255,255,255,.30)'); s1.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.fillStyle = s1; ctx.fillRect(330, -300, 220, 1600);
    var s2 = ctx.createLinearGradient(0, 0, 70, 0);
    s2.addColorStop(0, 'rgba(255,255,255,0)'); s2.addColorStop(0.5, 'rgba(255,255,255,.22)'); s2.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.fillStyle = s2; ctx.fillRect(600, -300, 70, 1600);
    ctx.restore();
    // sparkles (fixed positions so the card is stable)
    var r = rng(77);
    for (var i = 0; i < 22; i++) sparkle(r() * W, r() * H, 6 + r() * 12, 0.35 + r() * 0.5);
  }

  function chip(x, y) {
    var g = ctx.createLinearGradient(x, y, x + 110, y + 84);
    g.addColorStop(0, '#fff1b8'); g.addColorStop(0.4, '#e8b94a'); g.addColorStop(0.7, '#fbe08a'); g.addColorStop(1, '#b8851f');
    ctx.save(); rr(x, y, 110, 84, 14); ctx.fillStyle = g; ctx.fill(); ctx.lineWidth = 2; ctx.strokeStyle = 'rgba(110,70,0,.6)'; ctx.stroke();
    ctx.clip(); ctx.strokeStyle = 'rgba(110,70,0,.55)'; ctx.lineWidth = 2;
    ctx.beginPath(); ctx.moveTo(x, y + 28); ctx.lineTo(x + 110, y + 28); ctx.moveTo(x, y + 56); ctx.lineTo(x + 110, y + 56);
    ctx.moveTo(x + 37, y); ctx.lineTo(x + 37, y + 84); ctx.moveTo(x + 73, y); ctx.lineTo(x + 73, y + 84); ctx.stroke();
    rr(x + 37, y + 28, 36, 28, 6); ctx.fillStyle = 'rgba(255,241,184,.9)'; ctx.fill(); ctx.stroke();
    ctx.restore();
  }
  function contactless(cx, cy) {
    ctx.save(); ctx.strokeStyle = 'rgba(255,255,255,.92)'; ctx.lineWidth = 5; ctx.lineCap = 'round';
    for (var i = 1; i <= 4; i++) { ctx.beginPath(); ctx.arc(cx - 26, cy, i * 11, -0.9, 0.9); ctx.stroke(); }
    ctx.restore();
  }
  function crown(cx, cy, s, col) {
    ctx.save(); ctx.translate(cx, cy); ctx.scale(s, s); ctx.fillStyle = col;
    ctx.beginPath(); ctx.moveTo(-60, 36); ctx.lineTo(-70, -30); ctx.lineTo(-32, 0); ctx.lineTo(0, -48); ctx.lineTo(32, 0); ctx.lineTo(70, -30); ctx.lineTo(60, 36); ctx.closePath(); ctx.fill();
    ctx.fillRect(-60, 44, 120, 14);
    [[-70, -30], [0, -48], [70, -30]].forEach(function (p) { ctx.beginPath(); ctx.arc(p[0], p[1], 9, 0, 7); ctx.fill(); });
    ctx.restore();
  }
  function embossed(text, x, y, font, spacing) {
    ctx.save(); ctx.font = font; ctx.textBaseline = 'alphabetic';
    if ('letterSpacing' in ctx) ctx.letterSpacing = (spacing || 0) + 'px';
    ctx.fillStyle = 'rgba(110,0,60,.55)'; ctx.fillText(text, x + 3, y + 3);
    ctx.fillStyle = 'rgba(255,255,255,.85)'; ctx.fillText(text, x - 1.5, y - 1.5);
    var g = ctx.createLinearGradient(0, y - 50, 0, y + 6); g.addColorStop(0, '#fff8fc'); g.addColorStop(1, '#ffd0e8');
    ctx.fillStyle = g; ctx.fillText(text, x, y); ctx.restore();
  }
  function label(text, x, y) {
    ctx.save(); ctx.font = '700 17px ' + SANS; if ('letterSpacing' in ctx) ctx.letterSpacing = '2px';
    ctx.fillStyle = 'rgba(90,0,50,.8)'; ctx.fillText(text, x, y); ctx.restore();
  }
  function ls(v) { if ('letterSpacing' in ctx) ctx.letterSpacing = v; }

  function portrait(x, y, w, h) {
    ctx.save(); rr(x, y, w, h, 22); ctx.fillStyle = 'rgba(255,255,255,.35)'; ctx.fill();
    ctx.shadowColor = 'rgba(90,0,50,.5)'; ctx.shadowBlur = 18; ctx.lineWidth = 8; ctx.strokeStyle = '#fff'; ctx.stroke(); ctx.shadowBlur = 0;
    rr(x, y, w, h, 22); ctx.clip();
    if (state.photo) {
      var im = state.photo, s = Math.max(w / im.width, h / im.height), dw = im.width * s, dh = im.height * s;
      ctx.drawImage(im, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh);
    } else {
      var g = ctx.createLinearGradient(x, y, x + w, y + h); g.addColorStop(0, '#ff8ccf'); g.addColorStop(1, '#c4007a');
      ctx.fillStyle = g; ctx.fillRect(x, y, w, h);
      ctx.fillStyle = 'rgba(255,255,255,.12)'; ctx.beginPath(); ctx.arc(x + w / 2, y + h * 0.95, w * 0.62, 0, 7); ctx.fill();
      crown(x + w / 2, y + h * 0.3, 1.1, '#ffe9a8');
      var m = (seedKey().charAt(0) || 'J').toUpperCase();
      ctx.font = '400 64px ' + BOLD; ctx.textAlign = 'center'; ctx.fillStyle = 'rgba(255,255,255,.95)'; ctx.fillText(m, x + w / 2, y + h * 0.7); ctx.textAlign = 'left';
    }
    ctx.restore();
  }

  function stamp(text, cx, cy) {
    ctx.save(); ctx.translate(cx, cy); ctx.rotate(-0.24);
    fit(text, 320, 40, '400', BOLD, 20); var f = ctx.font; ls('1px');
    var tw = ctx.measureText(text).width, bw = tw + 44, bh = 76;
    ctx.globalAlpha = 0.93; ctx.fillStyle = 'rgba(255,240,246,.35)'; rr(-bw / 2, -bh / 2, bw, bh, 12); ctx.fill();
    ctx.strokeStyle = '#c40033'; ctx.lineWidth = 6; rr(-bw / 2, -bh / 2, bw, bh, 12); ctx.stroke();
    ctx.lineWidth = 2; rr(-bw / 2 + 9, -bh / 2 + 9, bw - 18, bh - 18, 7); ctx.stroke();
    ctx.fillStyle = '#c40033'; ctx.font = f; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText(text, 0, 3);
    ctx.restore();
  }

  function tags(list, x, y, maxW) {
    ctx.save(); ctx.font = '800 19px ' + SANS; ls('1px'); ctx.textBaseline = 'middle';
    var cx = x, cy = y, h = 34, gap = 10;
    if (!list.length) { ctx.fillStyle = 'rgba(90,0,50,.8)'; ctx.fillText('NO FETISHES PICKED YET', x, y + h / 2); ctx.restore(); return; }
    list.forEach(function (t) {
      var txt = t.toUpperCase(), w = ctx.measureText(txt).width + 30;
      if (cx + w > x + maxW) { cx = x; cy += h + 8; }
      rr(cx, cy, w, h, 17); ctx.fillStyle = 'rgba(255,255,255,.82)'; ctx.fill(); ctx.strokeStyle = 'rgba(196,0,122,.8)'; ctx.lineWidth = 2; ctx.stroke();
      ctx.fillStyle = '#7a0048'; ctx.fillText(txt, cx + 15, cy + h / 2 + 1); cx += w + gap;
    });
    ctx.restore();
  }

  function barcode(x, y, w, h) {
    ctx.save(); rr(x, y, w, h, 6); ctx.fillStyle = 'rgba(255,255,255,.88)'; ctx.fill(); ctx.clip();
    var r = rng(hash(seedKey() + 'bar')), px = x + 10; ctx.fillStyle = '#4a0030';
    while (px < x + w - 10) { var bw = 1 + Math.floor(r() * 4); if (r() > 0.35) ctx.fillRect(px, y + 5, bw, h - 10); px += bw + 1 + Math.floor(r() * 3); }
    ctx.restore();
  }

  function draw() {
    ctx.clearRect(0, 0, W, H);
    ctx.save(); rr(0, 0, W, H, 52); ctx.clip();
    background();
    // header
    ctx.save(); ctx.font = '400 54px ' + BOLD; ls('3px'); ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = 'rgba(110,0,60,.5)'; ctx.fillText('WORSHIP JORJA', 73, 103); ctx.fillStyle = '#fff'; ctx.fillText('WORSHIP JORJA', 70, 100); ctx.restore();
    ctx.save(); ctx.font = '800 21px ' + SANS; ls('5px'); ctx.fillStyle = 'rgba(255,255,255,.95)'; ctx.fillText('OFFICIAL SUB IDENTIFICATION', 72, 136); ctx.restore();
    chip(70, 168); contactless(250, 210);
    embossed(cardNumber(), 70, 338, '700 62px "Courier New", Courier, monospace', 3);
    // cardholder
    label('CARDHOLDER', 70, 392);
    var nm = displayName(), has = !!nm; if (!has) nm = '@YOUR_HANDLE';
    ctx.save(); fit(nm, 740, 50, '800', SANS, 24); ls('2px'); ctx.fillStyle = has ? '#fff' : 'rgba(255,255,255,.6)'; ctx.shadowColor = 'rgba(110,0,60,.55)'; ctx.shadowBlur = 6; ctx.shadowOffsetY = 2; ctx.fillText(nm, 70, 444); ctx.restore();
    // dates + tax
    label('ISSUED', 70, 488); label('EXPIRES', 250, 488); label('CREDIT LIMIT / TAX BRACKET', 430, 488);
    var issued = new Date().toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }).toUpperCase();
    ctx.save(); ctx.font = '800 25px ' + SANS; ls('1px'); ctx.fillStyle = '#fff'; ctx.fillText(issued, 70, 524); ctx.fillText('NEVER', 250, 524);
    var tx = TAX[state.tax]; var tt = tx[0] + ' · ' + tx[1]; fit(tt, 410, 25, '800', SANS, 15); ls('1px'); ctx.fillText(tt, 430, 524); ctx.restore();
    // tags + verdict
    tags(state.fetishes, 70, 552, 1060);
    ctx.save(); fit('"' + verdict() + '"', 1060, 26, 'italic 700', SANS, 15); ctx.fillStyle = '#fff'; ctx.shadowColor = 'rgba(110,0,60,.5)'; ctx.shadowBlur = 5; ctx.fillText('"' + verdict() + '"', 70, 660); ctx.restore();
    // portrait + stamp + signature
    portrait(860, 100, 270, 300);
    stamp(stampText(), 995, 372);
    ctx.save(); rr(860, 432, 270, 78, 12); ctx.fillStyle = 'rgba(255,255,255,.9)'; ctx.fill();
    ctx.font = '700 11px ' + SANS; ls('2px'); ctx.fillStyle = '#9a1a64'; ctx.fillText('AUTHORISED SIGNATURE', 872, 450);
    ctx.font = '400 50px ' + SCRIPT; ls('0px'); ctx.fillStyle = '#c4007a'; ctx.fillText('Worship Jorja', 880, 498); ctx.restore();
    // barcode + footer
    barcode(70, 684, 400, 42);
    ctx.save(); ctx.font = '800 24px ' + SANS; ls('1px'); ctx.textAlign = 'right'; ctx.fillStyle = '#fff'; ctx.shadowColor = 'rgba(110,0,60,.55)'; ctx.shadowBlur = 5;
    ctx.fillText('@WorshipJorja  •  worshipjorja.co.uk', 1130, 714); ctx.restore();
    ctx.restore();
    // card edge
    ctx.save(); rr(2, 2, W - 4, H - 4, 50); ctx.lineWidth = 4; ctx.strokeStyle = 'rgba(255,255,255,.65)'; ctx.stroke(); ctx.restore();
    update();
  }

  var verdictEl = document.getElementById('sidVerdict'), shareEl = document.getElementById('sidShare');
  function shareText() {
    var f = state.fetishes, who = displayName();
    var list = f.length ? f.join(', ') : 'nothing (yet)';
    var tx = TAX[state.tax];
    var t = (who ? "I'm " + who.toLowerCase() + ' and I' : 'I') + " just got my Official @WorshipJorja Sub ID 💳 " + stampText() + ". My kinks: " + list + ". Tax bracket: " + tx[0].toLowerCase() + " (" + tx[1].toLowerCase() + "). I'm her property and the card proves it 🎀\n\nGet yours, loser:";
    if (t.length > 245) t = t.slice(0, 244) + '…';
    return t;
  }
  function update() {
    verdictEl.textContent = '“' + verdict() + '”';
    shareEl.href = 'https://twitter.com/intent/tweet?text=' + encodeURIComponent(shareText()) + '&url=' + encodeURIComponent(SITE);
  }

  // controls
  document.getElementById('sidName').addEventListener('input', function (e) { state.name = e.target.value; draw(); });
  Array.prototype.forEach.call(document.querySelectorAll('.sid-pill'), function (b) {
    b.addEventListener('click', function () {
      var f = b.dataset.fetish, i = state.fetishes.indexOf(f);
      if (i >= 0) state.fetishes.splice(i, 1); else state.fetishes.push(f);
      b.setAttribute('aria-pressed', i >= 0 ? 'false' : 'true'); draw();
    });
  });
  var taxBtns = Array.prototype.slice.call(document.querySelectorAll('.sid-taxbtn'));
  taxBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      state.tax = b.dataset.tax;
      taxBtns.forEach(function (o) { var on = o === b; o.classList.toggle('is-on', on); o.setAttribute('aria-checked', on ? 'true' : 'false'); });
      draw();
    });
  });
  var photoIn = document.getElementById('sidPhoto'), rm = document.getElementById('sidPhotoRm');
  photoIn.addEventListener('change', function () {
    var file = photoIn.files && photoIn.files[0];
    if (!file || file.type.indexOf('image/') !== 0 || file.size > 25 * 1024 * 1024) return;
    var fr = new FileReader();
    fr.onload = function () { var im = new Image(); im.onload = function () { state.photo = im; rm.hidden = false; draw(); }; im.src = fr.result; };
    fr.readAsDataURL(file);
  });
  rm.addEventListener('click', function () { state.photo = null; photoIn.value = ''; rm.hidden = true; draw(); });
  document.getElementById('sidDownload').addEventListener('click', function () {
    draw();
    canvas.toBlob(function (blob) {
      if (!blob) return;
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'worship-jorja-sub-id.png';
      document.body.appendChild(a); a.click(); document.body.removeChild(a); setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
    }, 'image/png');
  });

  draw();
  if (document.fonts && document.fonts.load) {
    Promise.all(['54px "Bagel Fat One"', '50px "Great Vibes"', '800 20px "Inter"'].map(function (f) { return document.fonts.load(f, 'Worship Jorja'); })).then(draw, function () {});
  }
})();
