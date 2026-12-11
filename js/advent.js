(function () {
  'use strict';
  var KEY = 'wj_advent_opened_v1';
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var grid = document.getElementById('advGrid');
  var modal = document.getElementById('advModal');
  if (!grid || !modal) return;
  var card = modal.querySelector('.adv-card');
  var live = document.getElementById('advLive');
  var statusEl = document.getElementById('advStatus');
  var lastDoor = null, busy = false;

  function loadOpened() { try { return JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) { return []; } }
  function saveOpened(a) { try { localStorage.setItem(KEY, JSON.stringify(a)); } catch (e) {} }
  var opened = loadOpened();
  function markOpened(day) { if (opened.indexOf(day) < 0) { opened.push(day); saveOpened(opened); } }
  function say(t) { live.textContent = ''; setTimeout(function () { live.textContent = t; }, 30); }

  var doors = Array.prototype.slice.call(grid.querySelectorAll('.door'));
  doors.forEach(function (d) {
    if (opened.indexOf(+d.dataset.day) >= 0 && d.classList.contains('is-unlocked')) d.classList.add('opened');
  });

  // Countdown + live unlock (the server is still the judge: the endpoint refuses early requests)
  function fmt(s) {
    var d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
    return (d ? d + 'd ' : '') + h + 'h ' + m + 'm';
  }
  // UK clock: anchor on the server's UK time (data-now) so a wrong phone clock or timezone can't shift unlocks.
  var serverNow = +statusEl.dataset.now || 0, loadedAt = Date.now();
  function nowSec() { return serverNow ? serverNow + Math.floor((Date.now() - loadedAt) / 1000) : Math.floor(Date.now() / 1000); }
  var ukFmt = null;
  try { ukFmt = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', hour12: false }); } catch (e) {}
  var clockEl = document.getElementById('advClock');
  function tick() {
    var now = nowSec(), next = null;
    if (clockEl && ukFmt) clockEl.textContent = '🇬🇧 UK time now: ' + ukFmt.format(new Date(now * 1000)) + ' · new doors open at 00:00 midnight UK time';
    doors.forEach(function (d) {
      if (d.classList.contains('is-locked')) {
        var u = +d.dataset.unlock;
        if (now >= u) {
          d.classList.remove('is-locked'); d.classList.add('is-unlocked'); d.removeAttribute('aria-disabled');
          d.setAttribute('aria-label', 'Day ' + d.dataset.day + ', open');
          d.querySelector('.door-tag').textContent = +d.dataset.day >= 24 ? '👑 BIG ONE' : 'TAP ME';
        } else if (next === null) next = d;
      }
    });
    if (next) {
      var s = +next.dataset.unlock - now;
      statusEl.textContent = 'Day ' + next.dataset.day + ' opens ' + next.dataset.label + ' at midnight UK time' + (s < 172800 ? ' (in ' + fmt(s) + ')' : '');
    } else {
      statusEl.textContent = 'Every door is open. Merry Christmas! 🎁';
    }
  }
  tick(); setInterval(tick, 1000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });

  // Snow + glitter
  var cv = document.getElementById('advSnow'), ctx = cv.getContext('2d'), raf = 0, parts = [], W = 0, H = 0, dpr = 1;
  function size() { dpr = Math.min(window.devicePixelRatio || 1, 2); W = innerWidth; H = innerHeight; cv.width = W * dpr; cv.height = H * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0); }
  function mk(top) {
    var star = Math.random() < 0.22, pink = Math.random() < 0.45;
    return { x: Math.random() * W, y: top ? -10 : Math.random() * H, r: star ? 3 + Math.random() * 5 : 1.5 + Math.random() * 3.8,
      vy: 0.6 + Math.random() * 1.6, sw: Math.random() * Math.PI * 2, sv: 0.01 + Math.random() * 0.025, amp: 0.3 + Math.random() * 0.9,
      star: star, tw: Math.random() * 6.28, col: star ? (Math.random() < .5 ? '255,216,107' : '255,255,255') : (pink ? '255,170,220' : '255,255,255') };
  }
  function drawStar(x, y, r, a, col) {
    ctx.fillStyle = 'rgba(' + col + ',' + a + ')'; ctx.beginPath();
    ctx.moveTo(x, y - r); ctx.quadraticCurveTo(x, y, x + r, y); ctx.quadraticCurveTo(x, y, x, y + r);
    ctx.quadraticCurveTo(x, y, x - r, y); ctx.quadraticCurveTo(x, y, x, y - r); ctx.fill();
  }
  function frame() {
    ctx.clearRect(0, 0, W, H);
    for (var i = 0; i < parts.length; i++) {
      var p = parts[i]; p.y += p.vy; p.sw += p.sv; p.x += Math.sin(p.sw) * p.amp; p.tw += 0.08;
      if (p.y > H + 10) { parts[i] = mk(true); continue; }
      if (p.star) { drawStar(p.x, p.y, p.r, 0.35 + 0.65 * Math.abs(Math.sin(p.tw)), p.col); }
      else { ctx.fillStyle = 'rgba(' + p.col + ',0.85)'; ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.2832); ctx.fill(); }
    }
    raf = requestAnimationFrame(frame);
  }
  function snowOn() {
    if (reduce) return;
    size(); var n = W < 600 ? 55 : 110; parts = []; for (var i = 0; i < n; i++) parts.push(mk(false));
    cancelAnimationFrame(raf); frame();
  }
  function snowOff() { cancelAnimationFrame(raf); ctx.clearRect(0, 0, W, H); }
  addEventListener('resize', function () { if (!modal.hidden && !reduce) size(); });

  // Modal
  var currentDay = 10;
  var img = document.getElementById('advImg');
  function fill(t, day) {
    currentDay = day; resetTell();
    document.getElementById('advDay').textContent = (day >= 24 ? '👑 ' : '') + 'DAY ' + day;
    document.getElementById('advTitle').textContent = t.title;
    document.getElementById('advTask').textContent = t.task;
    document.getElementById('advAmount').textContent = day >= 24 ? 'Tribute: £10, or more if you\'re feeling generous 💷' : 'Tribute: £10 💷';
    var big = day >= 24;
    card.classList.toggle('big', big);
    img.src = 'images/advent/day' + day + '.webp';
    img.parentNode.classList.toggle('sq', day === 13 || day === 17 || day === 22 || day === 25);
    var save = document.getElementById('advSave'); save.href = 'images/advent/day' + day + '.webp'; save.setAttribute('download', 'goddess-jorja-day' + day + '.webp');
  }
  function openModal() {
    modal.hidden = false; document.body.style.overflow = 'hidden';
    snowOn();
    setTimeout(function () { card.focus({ preventScroll: true }); modal.scrollTop = 0; }, reduce ? 0 : 650);
  }
  function closeModal() {
    modal.hidden = true; document.body.style.overflow = ''; snowOff();
    if (lastDoor) lastDoor.focus();
  }
  document.getElementById('advClose').addEventListener('click', closeModal);
  modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', function (e) {
    if (modal.hidden) return;
    if (e.key === 'Escape') { closeModal(); return; }
    if (e.key === 'Tab') {
      var f = Array.prototype.slice.call(modal.querySelectorAll('button,a[href],input,textarea')).filter(function (x) { return x.offsetParent !== null; });
      if (!f.length) return; var first = f[0], last = f[f.length - 1];
      if (e.shiftKey && (document.activeElement === first || document.activeElement === card)) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });


  // Tell Goddess Jorja (on-site form)
  var tell = document.getElementById('advTell'), tellBtn = document.getElementById('advDid'), form = document.getElementById('advForm'),
      succ = document.getElementById('advSuccess'), errEl = document.getElementById('advErr'), msgEl = document.getElementById('advMsg'),
      countEl = document.getElementById('advCount'), sendBtn = document.getElementById('advSend'), csrf = '';
  function showErr(m) { errEl.textContent = m; errEl.hidden = !m; }
  function getCsrf() {
    return fetch('api/advent-submit.php', { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.json(); }).then(function (j) { csrf = j.csrf || ''; return csrf; });
  }
  function resetTell() {
    tell.hidden = true; form.hidden = false; succ.hidden = true; showErr('');
    form.reset(); shotReset(); countEl.textContent = '0'; tellBtn.hidden = false; tellBtn.setAttribute('aria-expanded', 'false');
  }
  tellBtn.addEventListener('click', function () {
    tell.hidden = false; tellBtn.hidden = true; tellBtn.setAttribute('aria-expanded', 'true');
    document.getElementById('advTellDay').textContent = String(currentDay);
    if (!csrf) getCsrf().catch(function () {});
    setTimeout(function () { document.getElementById('advName').focus({ preventScroll: true }); tell.scrollIntoView({ block: 'nearest', behavior: reduce ? 'auto' : 'smooth' }); }, 60);
  });
  msgEl.addEventListener('input', function () { countEl.textContent = String(msgEl.value.length); });
  form.addEventListener('submit', function (e) {
    e.preventDefault(); showErr('');
    var name = document.getElementById('advName').value.trim(), msg = msgEl.value.trim();
    if (!name) { showErr('Tell Goddess your name or handle first.'); return; }
    if (!msg) { showErr('Write a message or confession for Goddess Jorja.'); return; }
    if (!document.getElementById('advAdult').checked) { showErr('Please tick the box to confirm you are 18 or over.'); return; }
    sendBtn.disabled = true; sendBtn.textContent = 'SENDING...';
    var attempt = function (retry) {
      var fd = new FormData(form); fd.set('day', String(currentDay)); fd.set('csrf', csrf);
      return fetch('api/advent-submit.php', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json().then(function (j) { return { status: r.status, j: j }; }); })
        .then(function (res) {
          if (res.status === 403 && retry && /session timed out/i.test(res.j.error || '')) { return getCsrf().then(function () { return attempt(false); }); }
          return res;
        });
    };
    (csrf ? Promise.resolve() : getCsrf().catch(function () {}))
      .then(function () { return attempt(true); })
      .then(function (res) {
        if (res.j && res.j.ok) {
          form.hidden = true; succ.hidden = false;
          setTimeout(function () { succ.scrollIntoView({ block: 'nearest', behavior: reduce ? 'auto' : 'smooth' }); }, 60);
        } else showErr((res.j && res.j.error) || 'Something went wrong. Please try again.');
      })
      .catch(function () { showErr('Could not send. Check your connection and try again.'); })
      .then(function () { sendBtn.disabled = false; sendBtn.textContent = 'SEND TO GODDESS 💖'; });
  });


  // Screenshot picker
  var shot = document.getElementById('advShot'), shotInfo = document.getElementById('advFileInfo'), shotPrev = document.getElementById('advFilePrev'), shotClear = document.getElementById('advFileClear');
  var SHOT_MAX = 8 * 1024 * 1024, shotUrl = '';
  function shotReset() {
    shot.value = ''; if (shotUrl) { URL.revokeObjectURL(shotUrl); shotUrl = ''; }
    shotPrev.hidden = true; shotPrev.removeAttribute('src'); shotClear.hidden = true; shotInfo.textContent = 'JPG, PNG, WEBP or GIF, up to 8MB';
  }
  function fmtSize(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + 'MB' : Math.max(1, Math.round(n / 1024)) + 'KB'; }
  shot.addEventListener('change', function () {
    var f = shot.files && shot.files[0];
    if (!f) { shotReset(); return; }
    if (!/^image\/(jpeg|png|webp|gif)$/.test(f.type) && !/\.(jpe?g|png|webp|gif)$/i.test(f.name)) { shotReset(); showErr('Please choose a JPG, PNG, WEBP or GIF image.'); return; }
    if (f.size > SHOT_MAX) { shotReset(); showErr('That image is too big (max 8MB). Please choose a smaller one.'); return; }
    showErr('');
    if (shotUrl) URL.revokeObjectURL(shotUrl);
    shotUrl = URL.createObjectURL(f); shotPrev.src = shotUrl; shotPrev.hidden = false; shotClear.hidden = false;
    shotInfo.textContent = f.name + ' (' + fmtSize(f.size) + ')';
  });
  shotClear.addEventListener('click', function () { shotReset(); shot.focus(); });

  function shake(d, msg) {
    d.classList.remove('shake'); void d.offsetWidth; d.classList.add('shake');
    setTimeout(function () { d.classList.remove('shake'); }, 600);
    say(msg);
  }

  grid.addEventListener('click', function (e) {
    var d = e.target.closest('.door'); if (!d || busy) return;
    var day = +d.dataset.day;
    if (d.classList.contains('is-locked')) { shake(d, 'Day ' + day + ' is locked. It opens ' + d.dataset.label + '.'); return; }
    busy = true; lastDoor = d;
    var wasOpen = d.classList.contains('opened');
    d.classList.add('swing');
    fetch('api/advent.php?day=' + day, { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) {
          d.classList.remove('swing');
          if (res.j && res.j.error === 'locked') {
            d.classList.remove('is-unlocked', 'opened'); d.classList.add('is-locked'); d.setAttribute('aria-disabled', 'true');
            d.querySelector('.door-tag').textContent = '🔒 ' + res.j.opens;
            shake(d, 'Not yet, impatient! Day ' + day + ' opens ' + res.j.opens + '.');
          } else shake(d, 'Something went wrong, try again.');
          busy = false; return;
        }
        fill(res.j, day);
        var delay = reduce || wasOpen ? 0 : 650;
        setTimeout(function () {
          d.classList.add('opened'); d.classList.remove('swing'); markOpened(day);
          openModal(); busy = false;
        }, delay);
      })
      .catch(function () { d.classList.remove('swing'); shake(d, 'Could not load the task. Check your connection and try again.'); busy = false; });
  });
})();
