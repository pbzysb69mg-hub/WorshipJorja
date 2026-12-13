// Apply page: "Already tributed?" proof form (drag-and-drop + instant preview) and Verified badge download.
(function () {
    var MAX = 5 * 1024 * 1024, OK = ['image/jpeg', 'image/png', 'image/webp'];
    var f = document.getElementById('tpForm');
    if (f) {
        var input = document.getElementById('tpFile'), drop = document.getElementById('tpDrop'),
            empty = document.getElementById('tpDropEmpty'), prev = document.getElementById('tpDropPrev'),
            img = document.getElementById('tpPrevImg'), name = document.getElementById('tpPrevName'),
            err = document.getElementById('tpErr'), btn = document.getElementById('tpSend'), url = null;
        function fail(msg) { err.textContent = msg; err.hidden = !msg; }
        function check(file) {
            if (!file) return 'Attach your tribute screenshot first.';
            if (OK.indexOf(file.type) < 0 && !/\.(jpe?g|png|webp)$/i.test(file.name)) return 'Only JPG, PNG or WEBP screenshots please.';
            if (file.size > MAX) return 'That screenshot is too big. Max 5MB please.';
            return '';
        }
        function show() {
            var file = input.files && input.files[0];
            if (url) { URL.revokeObjectURL(url); url = null; }
            if (!file) { prev.hidden = true; empty.hidden = false; return; }
            var m = check(file); fail(m);
            if (m) { input.value = ''; prev.hidden = true; empty.hidden = false; return; }
            url = URL.createObjectURL(file); img.src = url; name.textContent = file.name + ' · ' + Math.max(1, Math.round(file.size / 1024)) + ' KB';
            prev.hidden = false; empty.hidden = true;
        }
        input.addEventListener('change', show);
        ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
        ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
        drop.addEventListener('drop', function (e) {
            var dt = e.dataTransfer; if (!dt || !dt.files || !dt.files.length) return;
            try { var d = new DataTransfer(); d.items.add(dt.files[0]); input.files = d.files; } catch (x) { fail('Tap to choose your screenshot instead.'); return; }
            show();
        });
        f.addEventListener('submit', function (e) {
            var m = '';
            if (!f.handle.value.trim()) m = 'Tell me your X @handle or sub name.';
            else if (!f.platform.value) m = 'Pick where you sent the tribute.';
            else if (!/^\s*£?\s*\d{1,6}([.,]\d{1,2})?\s*$/.test(f.amount.value)) m = 'Enter the tribute amount in pounds, e.g. 40 or 25.50.';
            else m = check(input.files && input.files[0]);
            if (!m && !f.confirm.checked) m = 'Tick the box to confirm this is a real screenshot of your own tribute.';
            if (m) { e.preventDefault(); fail(m); return; }
            fail(''); btn.disabled = true; btn.textContent = 'UPLOADING… 👑';
        });
    }

    // Draw the Verified badge to a PNG (client-side only).
    var dl = document.getElementById('tpDownload'), b = document.getElementById('tpBadge');
    if (dl && b) dl.addEventListener('click', function () {
        var W = 1200, H = 760, c = document.createElement('canvas'); c.width = W; c.height = H;
        var x = c.getContext('2d'), d = b.dataset;
        function rr(px, py, w, h, r) { x.beginPath(); x.moveTo(px + r, py); x.arcTo(px + w, py, px + w, py + h, r); x.arcTo(px + w, py + h, px, py + h, r); x.arcTo(px, py + h, px, py, r); x.arcTo(px, py, px + w, py, r); x.closePath(); }
        var g = x.createLinearGradient(0, 0, W, H);
        g.addColorStop(0, '#ff2fb3'); g.addColorStop(0.35, '#ff8fd0'); g.addColorStop(0.55, '#ffe0f2'); g.addColorStop(0.75, '#ff8fd0'); g.addColorStop(1, '#c4007a');
        rr(20, 20, W - 40, H - 40, 56); x.fillStyle = g; x.fill();
        x.lineWidth = 14; var gg = x.createLinearGradient(0, 0, W, 0); gg.addColorStop(0, '#fff2b8'); gg.addColorStop(0.5, '#ffd86b'); gg.addColorStop(1, '#ffb52e'); x.strokeStyle = gg; x.stroke();
        x.fillStyle = 'rgba(255,255,255,.18)'; for (var i = 0; i < 70; i++) { x.beginPath(); x.arc((i * 337) % W, (i * 211) % H, (i % 3) + 1.5, 0, 7); x.fill(); }
        rr(90, 96, 130, 96, 18); x.fillStyle = gg; x.fill();
        x.fillStyle = '#4a0030'; x.font = 'bold 44px Arial, sans-serif'; x.textAlign = 'left'; x.fillText('WORSHIP JORJA', 250, 160);
        x.textAlign = 'right'; x.font = '64px serif'; x.fillText('👑', W - 90, 170);
        x.textAlign = 'left'; x.font = 'bold 34px Arial, sans-serif'; x.fillStyle = '#7a0048'; x.fillText('VERIFIED TRIBUTED SUB', 90, 300);
        x.font = 'bold 86px Arial, sans-serif'; x.fillStyle = '#fff'; x.shadowColor = '#8a0058'; x.shadowOffsetY = 5; x.shadowBlur = 0;
        var h = d.handle || ''; while (x.measureText(h).width > W - 180 && h.length > 3) h = h.slice(0, -1);
        x.fillText(h, 90, 410); x.shadowOffsetY = 0;
        x.font = 'bold 50px Arial, sans-serif'; x.fillStyle = '#4a0030'; x.fillText((d.emoji || '') + ' ' + (d.tier || ''), 90, 500);
        x.font = 'bold 30px Arial, sans-serif'; x.fillStyle = '#5a0038'; x.fillText('VERIFIED ' + (d.date || '').toUpperCase(), 90, 640);
        x.textAlign = 'right'; x.fillText((d.serial || '') + '  ·  worshipjorja.co.uk', W - 90, 640);
        x.save(); x.translate(W - 230, 420); x.rotate(-0.25); x.strokeStyle = 'rgba(122,0,72,.75)'; x.lineWidth = 7; rr(-150, -62, 300, 124, 16); x.stroke();
        x.fillStyle = 'rgba(122,0,72,.8)'; x.textAlign = 'center'; x.font = 'bold 40px Arial, sans-serif'; x.fillText('APPROVED', 0, -8); x.fillText('BY JORJA', 0, 40); x.restore();
        var a = document.createElement('a'); a.download = 'worship-jorja-verified-badge.png'; a.href = c.toDataURL('image/png'); document.body.appendChild(a); a.click(); a.remove();
    });
})();
