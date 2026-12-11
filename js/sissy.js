(function () {
  'use strict';
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var grid = document.querySelector('#syAll .sy-grid');
  if (!grid) return;
  var cards = Array.prototype.slice.call(grid.querySelectorAll('.sy-uniform'));
  var colour = 'pink', last = null;

  // Colour picker
  var picks = Array.prototype.slice.call(document.querySelectorAll('.sy-colour'));
  picks.forEach(function (b) {
    b.addEventListener('click', function () {
      colour = b.dataset.colour;
      picks.forEach(function (o) { var on = o === b; o.classList.toggle('is-on', on); o.setAttribute('aria-checked', on ? 'true' : 'false'); });
    });
  });

  var boobs = document.getElementById('syBoobs');
  var out = document.getElementById('syOut'), spin = document.getElementById('sySpin'), after = document.getElementById('syAfter');
  var gen = document.getElementById('syGen'), again = document.getElementById('syAgain');

  function pool() {
    if (colour === 'surprise') return cards;
    // Pink -> cheerleader, university, maid. Black -> femboy, maid.
    var ids = colour === 'pink' ? ['cheer', 'uni', 'maid'] : ['femboy', 'maid'];
    return cards.filter(function (c) { return ids.indexOf(c.dataset.id) >= 0; });
  }
  function pick() {
    var p = pool();
    if (p.length > 1 && last) { var f = p.filter(function (c) { return c !== last; }); if (f.length) p = f; }
    return p[Math.floor(Math.random() * p.length)];
  }
  var live = document.getElementById('syLive');
  function show(card) {
    last = card;
    var clone = card.cloneNode(true);
    clone.classList.add('sy-result', 'sy-pop');
    var wantBoobs = boobs.checked;
    Array.prototype.forEach.call(clone.querySelectorAll('.sy-boobs'), function (li) { li.hidden = !wantBoobs; });
    // Result pics are shown straight away, so don't lazy-load them.
    Array.prototype.forEach.call(clone.querySelectorAll('img'), function (im) { im.loading = 'eager'; });
    var intro = document.createElement('p');
    intro.className = 'sy-verdict';
    var name = card.querySelector('.sy-uname').textContent.trim();
    intro.textContent = (colour === 'surprise' ? "I've picked for you, because you can't be trusted: " : 'Your uniform, chosen by me: ') + name + (wantBoobs ? ' (with boobs, obviously 🍒)' : ' (flat as your personality, then)');
    out.innerHTML = '';
    out.appendChild(intro);
    out.appendChild(clone);
    after.hidden = false;
    stage.hidden = true;
    if (live) live.textContent = intro.textContent;
    gen.disabled = again.disabled = false;
    try { clone.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'nearest' }); } catch (e) {}
  }
  var stage = document.getElementById('syStage');
  var reels = Array.prototype.slice.call(stage.querySelectorAll('.sy-reel img'));
  var PICS = [];
  Array.prototype.forEach.call(grid.querySelectorAll('.sy-pic img'), function (im) { if (PICS.indexOf(im.getAttribute('src')) < 0) PICS.push(im.getAttribute('src')); });
  PICS.forEach(function (src) { var p = new Image(); p.src = src; }); // preload so the reels never flash blank
  var LINES = ['Jorja is dressing you... 💅', 'Measuring you up... 📏', 'Picking something humiliating... 🎀', 'Adding glitter... ✨', 'Judging you... 💅', 'Almost ready, princess... 👑'];
  function generate() {
    if (gen.disabled) return;
    gen.disabled = again.disabled = true;
    var choice = pick();
    if (reduce) { show(choice); return; }
    out.innerHTML = ''; after.hidden = true; stage.hidden = false;
    var n = 0;
    var t = setInterval(function () {
      reels.forEach(function (im, i) {
        im.src = PICS[(n * 3 + i * 5 + Math.floor(Math.random() * 3)) % PICS.length];
        im.classList.remove('tick'); void im.offsetWidth; im.classList.add('tick');
      });
      spin.textContent = LINES[Math.floor(n / 3) % LINES.length];
      n++;
      if (n >= 15) { clearInterval(t); show(choice); }
    }, 90);
  }
  gen.addEventListener('click', generate);
  again.addEventListener('click', generate);

  // Sissy Name Generator
  var FIRST = ['Pathetic', 'Worthless', 'Desperate', 'Useless', 'Brainless', 'Spineless', 'Ugly', 'Broke', 'Snivelling', 'Clueless', 'Drooling', 'Gutless'];
  var SECOND = ['Loser', 'Paypig', 'Wallet', 'Toy', 'Bimbo', 'Worm', 'Doormat', 'Piggy Bank', 'Simp', 'Failure', 'Peasant', 'Footstool', 'Cash Cow', 'Laughing Stock'];
  var TITLES = ["Jorja's Personal Punchline", "Property of Worship Jorja, No Refunds", "Bottom of the Food Chain", "Sissy University Dropout", "Certified Disappointment", "Jorja's Laughing Stock", "Too Pathetic to Pick Its Own Name", "Tributes Only, Opinions Not Accepted", "Kneel Lower, You're Still Not Worthy", "Jorja's Disposable Toy"];
  var nameOut = document.getElementById('syNameOut');
  document.getElementById('syNameBtn').addEventListener('click', function () {
    var n = FIRST[Math.floor(Math.random() * FIRST.length)] + ' ' + SECOND[Math.floor(Math.random() * SECOND.length)];
    nameOut.textContent = n + ' · ' + TITLES[Math.floor(Math.random() * TITLES.length)];
    nameOut.classList.remove('sy-pop'); void nameOut.offsetWidth; nameOut.classList.add('sy-pop');
  });

  // Dress-Code Dare spinner
  var DARES = [
    'Wear the full uniform while kneeling for 15 minutes. No fidgeting.',
    'Practise your curtsy in the mirror 20 times and say "Thank you, Goddess Jorja" each time.',
    'Take a faceless kneeling pic in your uniform and upload it to the Kneeling Wall.',
    'Send a tribute to thank Jorja for dressing you. 🎁',
    'Write "I am Jorja\'s pretty little sissy" 25 times, then photograph the page.',
    'Walk (or crawl) 50 laps of your room in the uniform, hips swinging.',
    'Do your makeup, put the uniform on, and sit pretty for 10 minutes without touching your phone.',
    'Give your uniform a name. Then apologise to it for not being pretty enough.',
    'Record yourself saying "Yes, Goddess Jorja" in your best girly voice 10 times.',
    'Clean one room top to bottom in full uniform. Maids work, remember?'
  ];
  var wheel = document.getElementById('syWheel'), dareOut = document.getElementById('syDareOut'), dareBtn = document.getElementById('syDareBtn');
  var EMO = ['🎀', '💄', '👠', '🍒', '💋', '🧹', '💅', '🧦'];
  dareBtn.addEventListener('click', function () {
    if (dareBtn.disabled) return;
    var d = DARES[Math.floor(Math.random() * DARES.length)];
    if (reduce) { dareOut.textContent = d; return; }
    dareBtn.disabled = true; wheel.classList.add('spinning');
    var n = 0;
    var t = setInterval(function () {
      wheel.textContent = EMO[n % EMO.length]; n++;
      if (n > 14) { clearInterval(t); wheel.classList.remove('spinning'); wheel.textContent = '🎀'; dareOut.textContent = d; dareBtn.disabled = false; }
    }, 110);
  });
})();
