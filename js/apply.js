(function () {
  'use strict';
  var form = document.getElementById('apForm2');
  if (!form) return;
  var errEl = document.getElementById('apErr'), sendBtn = document.getElementById('apSend'), okEl = document.getElementById('apSuccess');
  var mon = document.getElementById('apMon'), monBody = document.getElementById('apMonBody');
  var why = document.getElementById('apWhy'), whyCount = document.getElementById('apWhyCount');
  var csrf = '';

  function getCsrf() {
    return fetch('api/apply-submit.php', { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.json(); }).then(function (j) { csrf = j.csrf || ''; return csrf; });
  }
  function showErr(msg) { errEl.textContent = msg; errEl.hidden = false; errEl.scrollIntoView({ block: 'center', behavior: 'smooth' }); }

  if (why && whyCount) why.addEventListener('input', function () { whyCount.textContent = String(why.value.length); });
  mon.addEventListener('change', function () { monBody.hidden = !mon.checked; });
  getCsrf().catch(function () {});

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    errEl.hidden = true;
    var v = function (n) { return (form.elements[n].value || '').trim(); };
    if (!v('name')) return showErr('Please give a name or handle.');
    if (!v('contact')) return showErr('Please give your X or other handle.');
    if (!v('country')) return showErr('Please tell me your country or timezone.');
    if (!v('experience')) return showErr('Please choose your experience level.');
    if (!v('budget')) return showErr('Please choose what you can realistically tribute.');
    if (v('why').length < 20) return showErr('Tell me why you want to serve me (at least a couple of sentences).');
    if (mon.checked) {
      if (!form.querySelector('input[name="mon_opts[]"]:checked')) return showErr('You opted in to device monitoring: pick at least one thing you would accept, or untick the opt-in.');
      if (!document.getElementById('apMonConsent').checked) return showErr('Please tick the box confirming device monitoring is your choice and you can revoke it.');
    }
    if (!document.getElementById('apTributed').checked) return showErr('A £40 initial tribute is mandatory. No tribute, no application: tick the box once you\'ve sent it.');
    if (!document.getElementById('apAdult').checked) return showErr('You must confirm you are 18 or over.');
    if (!document.getElementById('apAgree').checked) return showErr('Please tick the box to confirm you understand this is consensual fantasy play.');

    sendBtn.disabled = true; var label = sendBtn.textContent; sendBtn.textContent = 'SENDING...';
    (csrf ? Promise.resolve() : getCsrf().catch(function () {}))
      .then(function () {
        var fd = new FormData(form); fd.set('csrf', csrf);
        return fetch('api/apply-submit.php', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' });
      })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Something went wrong. Please try again.' }; }); })
      .then(function (j) {
        if (j && j.ok) {
          form.hidden = true; okEl.hidden = false; okEl.focus(); okEl.scrollIntoView({ block: 'center', behavior: 'smooth' });
        } else {
          showErr((j && j.error) || 'Something went wrong. Please try again.');
          getCsrf().catch(function () {});
        }
      })
      .catch(function () { showErr('Could not reach the server. Please try again.'); })
      .then(function () { sendBtn.disabled = false; sendBtn.textContent = label; });
  });
})();
