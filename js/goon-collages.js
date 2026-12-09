/* Goon Chamber: member-only collage videos. Logged-out visitors only ever get blurred posters; the real files come from api/goon-video.php (member session required). */
(function () {
  var wrap = document.querySelector('.chamber-video-wrap');
  var vid = document.getElementById('goonTeaseVideo');
  if (!wrap || !vid) return;
  var LIST = [
    { id: 'grid', title: 'Grid Goon', dur: '30s' },
    { id: 'split', title: 'Split Screen', dur: '30s' },
    { id: 'fastcut', title: 'Fast Cut', dur: '32s' },
    { id: 'closeup', title: 'Close-Up', dur: '30s' },
    { id: 'glitch', title: 'Pink Glitch', dur: '32s' },
    { id: 'square', title: 'Square Cut', dur: '32s' }
  ];
  var labelEl = wrap.querySelector('.chamber-video-label span:first-child');
  var durEl = wrap.querySelector('.chamber-video-dur');
  var hintEl = wrap.querySelector('.chamber-video-hint');
  var origLabel = labelEl ? labelEl.textContent : '';
  var origDur = durEl ? durEl.textContent : '';
  var origHint = hintEl ? hintEl.textContent : '';
  var srcEl = vid.querySelector('source');
  var origSrc = srcEl ? srcEl.getAttribute('src') : '';
  var memberIn = false, active = 'tease';

  var strapWrap = document.createElement('div'); strapWrap.className = 'gc-strip-wrap';
  var head = document.createElement('div'); head.className = 'gc-head';
  var headL = document.createElement('span'); var headR = document.createElement('span'); headR.className = 'gc-now';
  head.appendChild(headL); head.appendChild(headR);
  var strip = document.createElement('div'); strip.className = 'gc-strip'; strip.setAttribute('role', 'list');
  strapWrap.appendChild(head); strapWrap.appendChild(strip);
  vid.insertAdjacentElement('afterend', strapWrap);
  wrap.classList.add('gc-has-strip');

  var lock = document.createElement('div'); lock.className = 'gc-lock'; lock.setAttribute('role', 'dialog'); lock.setAttribute('aria-label', 'Members only');
  lock.innerHTML = '<button type="button" class="gc-close" aria-label="Close">✕</button><span class="gc-badge">🔒 MEMBERS ONLY</span><div class="gc-title"></div><div class="gc-sub">Free to join. Make a free account and tap any collage to watch it right here 💖</div><a class="gc-join" href="join.php">JOIN FREE 💅</a><a class="gc-login" href="login.php">Already a member? Log in</a>';
  wrap.appendChild(lock);
  lock.querySelector('.gc-close').addEventListener('click', function (e) { e.stopPropagation(); lock.classList.remove('show'); });

  var thumbs = {};
  function mkThumb(id, title, n, imgSrc, locked, tag) {
    var b = document.createElement('button'); b.type = 'button'; b.className = 'gc-thumb'; b.setAttribute('role', 'listitem');
    b.setAttribute('aria-label', title + (locked ? ' (members only)' : ''));
    b.title = title;
    var im = document.createElement('img'); im.alt = ''; im.loading = 'lazy'; im.decoding = 'async'; im.src = imgSrc; b.appendChild(im);
    if (tag) { var t = document.createElement('span'); t.className = 'gc-tag'; t.textContent = tag; b.appendChild(t); }
    if (locked) { var l = document.createElement('span'); l.className = 'gc-lockico'; l.textContent = '🔒'; b.appendChild(l); }
    var nn = document.createElement('span'); nn.className = 'gc-num'; nn.textContent = n; b.appendChild(nn);
    b.addEventListener('click', function (e) { e.stopPropagation(); pick(id); });
    thumbs[id] = b; strip.appendChild(b); return b;
  }
  function render() {
    strip.innerHTML = ''; thumbs = {};
    mkThumb('tease', 'Viral tease', '★', 'media/goon/tease.jpg?v=1', false, 'FREE');
    LIST.forEach(function (it, i) {
      mkThumb(it.id, it.title, String(i + 1), memberIn ? 'api/goon-video.php?id=' + it.id + '&poster=1' : 'media/goon/' + it.id + '.jpg?v=1', !memberIn, null);
    });
    headL.textContent = memberIn ? '💖 Collage videos' : '🔒 Members only · 6 collage videos';
    mark();
  }
  function mark() {
    Object.keys(thumbs).forEach(function (k) { thumbs[k].classList.toggle('is-active', k === active); });
    var cur = LIST.filter(function (x) { return x.id === active; })[0];
    headR.textContent = cur ? cur.title : 'Viral tease';
  }
  function showTease() {
    active = 'tease'; lock.classList.remove('show');
    vid.classList.remove('gc-collage'); wrap.classList.remove('gc-collage-on');
    delete vid.dataset.fallback;
    if (labelEl) labelEl.textContent = origLabel;
    if (durEl) durEl.textContent = origDur;
    if (hintEl) hintEl.textContent = origHint;
    vid.removeAttribute('poster');
    keepLooping();
    vid.src = origSrc; vid.load();
    var p = vid.play(); if (p && p.catch) p.catch(function () {});
    mark();
  }
  function keepLooping() { vid.loop = true; vid.setAttribute('loop', ''); }
  vid.addEventListener('ended', function () { if (!vid.loop) keepLooping(); var p = vid.play(); if (p && p.catch) p.catch(function () {}); });

  function pick(id) {
    if (id === 'tease') { showTease(); return; }
    var it = LIST.filter(function (x) { return x.id === id; })[0]; if (!it) return;
    if (!memberIn) {
      lock.style.backgroundImage = 'url("media/goon/' + id + '.jpg?v=1")';
      lock.querySelector('.gc-title').textContent = it.title;
      lock.classList.add('show');
      return;
    }
    lock.classList.remove('show');
    active = id;
    vid.dataset.fallback = '1'; /* stop the tease fallback logic from swapping this out */
    vid.classList.add('gc-collage'); wrap.classList.add('gc-collage-on');
    keepLooping();
    vid.poster = 'api/goon-video.php?id=' + id + '&poster=1';
    vid.src = 'api/goon-video.php?id=' + id;
    vid.muted = false; vid.defaultMuted = false; vid.removeAttribute('muted');
    vid.load();
    var p = vid.play();
    if (p && p.catch) p.catch(function () { vid.muted = true; var q = vid.play(); if (q && q.catch) q.catch(function () {}); });
    if (labelEl) labelEl.textContent = '💖 ' + it.title.toUpperCase() + ' · COLLAGE ' + (LIST.indexOf(it) + 1) + '/' + LIST.length;
    if (durEl) durEl.textContent = it.dur;
    if (hintEl) hintEl.textContent = 'Tap the video to mute or unmute • Pick another below';
    mark();
    try { thumbs[id].scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' }); } catch (e) {}
  }

  /* Prev / next arrows + join pop-up (inside the video wrapper, so they stay visible when the chamber is fullscreen) */
  function mkNav(cls, label, txt) {
    var b = document.createElement('button'); b.type = 'button'; b.className = 'gc-nav ' + cls; b.setAttribute('aria-label', label); b.title = label; b.textContent = txt;
    b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); step(cls === 'gc-next' ? 1 : -1); });
    wrap.appendChild(b); return b;
  }
  var ORDER = ['tease'].concat(LIST.map(function (x) { return x.id; }));
  var cursor = 0; /* position in ORDER for visitors, who cannot actually play the locked ones */
  var pop = document.createElement('div'); pop.className = 'gc-pop'; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-modal', 'true'); pop.setAttribute('aria-label', 'Members only');
  pop.innerHTML = '<div class="gc-pop-card"><button type="button" class="gc-close" aria-label="Close">\u2715</button><span class="gc-pop-badge">\ud83d\udd12 MEMBERS ONLY</span><div class="gc-pop-title">Join free for access</div><p class="gc-pop-sub">The collage videos are for members only. Make a free account to watch them all, or log in if you already have one \ud83d\udc96</p><a class="gc-join" href="join.php">JOIN FREE \ud83d\udc85</a><a class="gc-login" href="login.php">Already a member? Log in</a></div>';
  wrap.appendChild(pop);
  pop.querySelector('.gc-close').addEventListener('click', function (e) { e.stopPropagation(); pop.classList.remove('show'); });
  pop.addEventListener('click', function (e) { if (e.target === pop) pop.classList.remove('show'); });
  mkNav('gc-prev', 'Previous video', '\u2039');
  mkNav('gc-next', 'Next video', '\u203a');
  function step(dir) {
    var i = memberIn ? ORDER.indexOf(active) : cursor;
    if (i < 0) i = 0;
    var j = (i + dir + ORDER.length) % ORDER.length;
    cursor = j;
    if (!memberIn && ORDER[j] !== 'tease') { pop.classList.add('show'); return; }
    pop.classList.remove('show');
    pick(ORDER[j]);
  }
  /* iOS Safari: only a <video> can go fullscreen natively, which would hide our buttons.
     Swap the native video fullscreen for the chamber's CSS fullscreen overlay so the arrows stay available. */
  vid.addEventListener('webkitbeginfullscreen', function () {
    try { if (vid.webkitExitFullscreen) vid.webkitExitFullscreen(); } catch (e) {}
    try { if (typeof enterGoonTheatre === 'function') enterGoonTheatre(); } catch (e) {}
  });
  function fixHint() { var h = strapWrap.offsetHeight + 'px'; if (hintEl) hintEl.style.bottom = h; lock.style.bottom = h; }
  window.addEventListener('resize', fixHint); window.addEventListener('load', fixHint);
  render(); fixHint(); setTimeout(fixHint, 600);
  fetch('api/me.php', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
    .then(function (r) { return r.json(); })
    .then(function (me) { if (me && me.in) { memberIn = true; render(); fixHint(); } })
    .catch(function () {});
})();
