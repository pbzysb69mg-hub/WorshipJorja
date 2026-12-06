<?php
// Checkout step for one video. TEST MODE: simulated payment, only possible with the secret test key.
// PRODUCTION: TODO redirect to the payment processor (CCBill FlexForm / Segpay) with ?x-videoId=<id> and the buyer's email.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$video = video_find((string)($_GET['v'] ?? ''));

// LoyalFans mode: send the buyer to the video on LoyalFans instead of on-site checkout.
if ($video && payment_mode() === 'loyalfans') {
    $lf = loyalfans_url($video);
    if ($lf !== null) {
        header('Location: ' . $lf, true, 302);
        header('Referrer-Policy: no-referrer');
        exit;
    }
    page_head('Unlock ' . $video['title']);
    echo '<h1>Unlock on LoyalFans</h1><p class="store-sub">This video is sold on LoyalFans. The link is not set yet &mdash; please check back shortly, or <a href="index.html#goongallery" style="color:#ff9ed2">return to the Goon Gallery</a>.</p>';
    page_foot();
    exit;
}

page_head($video ? 'Unlock ' . $video['title'] : 'Checkout');
if (!$video): ?>
    <h1>Video not found</h1>
    <p class="store-sub"><a href="index.html#goongallery" style="color:#ff9ed2">Back to the Goon Gallery</a></p>
<?php else:
    $pub = video_public($video);
    $price = price_label($pub['price_gbp']);
    $test = pay_mode() === 'test'; ?>
    <h1>Unlock &ldquo;<?= e($pub['title']) ?>&rdquo;</h1>
    <p class="store-sub">One-off payment, instant access</p>
    <div class="store-card">
        <?php if ($test): ?>
        <div class="test-banner"><strong>TEST MODE.</strong> Payments aren't connected yet, so no money is taken. Checkout only works with a private test key.</div>
        <?php endif; ?>
        <div class="order-row">
            <img src="<?= e($pub['preview']) ?>" alt="Blurred preview of <?= e($pub['title']) ?>" width="96" height="96">
            <div><div class="order-title"><?= e($pub['title']) ?></div><div class="order-price"><?= e($price) ?></div></div>
        </div>
        <?php if ($test): ?>
        <form id="coForm" novalidate>
            <input type="hidden" name="video" value="<?= e($pub['id']) ?>">
            <label class="st-label" for="coEmail">Your email (we send your access link here)</label>
            <input class="st-input" id="coEmail" name="email" type="email" inputmode="email" autocomplete="email" placeholder="you@example.com" required>
            <label class="st-consent" for="coConsent">
                <input type="checkbox" id="coConsent" name="consent" value="1" required>
                <span><?= e(UNLOCK_CONSENT_TEXT) ?> <a href="refund.html" target="_blank" rel="noopener">Refund policy</a></span>
            </label>
            <label class="st-label" for="coKey">Test key (testing only)</label>
            <input class="st-input" id="coKey" name="test_key" type="password" autocomplete="off" placeholder="Secret test key">
            <button class="st-btn" id="coBtn" type="submit">PAY <?= e($price) ?> (TEST)</button>
            <div class="st-status" id="coStatus" role="status" aria-live="polite"></div>
            <div id="coDone" hidden>
                <a class="st-btn" id="coWatch" href="#">WATCH NOW ▶</a>
                <a class="st-btn alt" id="coLib" href="#">MY UNLOCKED VIDEOS</a>
                <p class="st-fine">Keep your links private. Anyone with the link can watch. You can come back to them any time.</p>
            </div>
        </form>
        <script>
        (function () {
            var f = document.getElementById('coForm'), btn = document.getElementById('coBtn'), st = document.getElementById('coStatus');
            function say(t, c) { st.className = 'st-status ' + (c || ''); st.textContent = t; }
            f.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var email = document.getElementById('coEmail').value.trim();
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { say('Please enter a valid email address.', 'err'); return; }
                if (!document.getElementById('coConsent').checked) { say('Please tick the box to confirm immediate access.', 'err'); return; }
                btn.disabled = true; say('Processing test payment…');
                fetch('api/test-pay.php', { method: 'POST', body: new FormData(f), credentials: 'same-origin' })
                    .then(function (r) { return r.json().catch(function () { return { ok: false, message: 'Something went wrong.' }; }); })
                    .then(function (d) {
                        if (d.ok) {
                            say(d.message, 'ok');
                            document.getElementById('coWatch').href = d.access_url;
                            document.getElementById('coLib').href = d.library_url;
                            document.getElementById('coDone').hidden = false;
                            btn.hidden = true;
                        } else { say(d.message || 'Payment failed.', 'err'); btn.disabled = false; }
                    })
                    .catch(function () { say('Network problem. Please try again.', 'err'); btn.disabled = false; });
            });
        })();
        </script>
        <?php else: ?>
        <p class="st-status err">Payments are not available yet. Please check back soon.</p>
        <?php endif; ?>
        <p class="st-fine">Sales are final once content is unlocked, except for double charges, a failure to deliver, or an unauthorised charge. See the <a href="refund.html">refund policy</a>. You must be 18 or over. Payments will be handled by an authorised payment processor.</p>
    </div>
<?php endif;
page_foot();
