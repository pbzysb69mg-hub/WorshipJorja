<?php
// Sub ID Credit Card Generator 💳 public. Everything (incl. optional photo) stays client-side on a canvas.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$fetishes = ['Cuck', 'Foot Boy', 'Sissy', 'Paypig', 'Gooner', 'BBC Cuck', 'Chastity / Locked', 'Beta Loser', 'Fin-Slave', 'Worshipper'];
$brackets = [
    ['50', '£50/wk', 'Starter Mug'],
    ['150', '£150/wk', 'Proper Paypig'],
    ['300', '£300+/wk', 'Owned &amp; Drained'],
    ['500', '£500+/wk', 'Bankrupt Cuck'],
];

page_head('Sub ID Card Generator 💳', 'wide sid-main', '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Great+Vibes&amp;display=swap"><link rel="stylesheet" href="css/subid.css?v=1">', [
    'index' => true,
    'path' => '/sub-id.php',
    'title' => 'Official Sub ID Card Generator 💳 | Worship Jorja',
    'description' => "Worship Jorja's Pink Credit Card Generator. Pick your fetishes, get your Official Sub ID Card, download it and post it. Brutal verdict included. 18+.",
]);
?>
    <header class="sid-hero">
        <p class="sid-kicker">✦ Worship Jorja Pink Credit Card Generator ✦</p>
        <h1>Official<br>Sub ID Card <span aria-hidden="true">💳</span></h1>
        <p class="sid-sub">Type your name, pick your poison, and let me issue your card. Then post it and tag me, loser. Your tribute bracket is non-negotiable. 💅</p>
    </header>

    <div class="sid-layout">
        <section class="sid-panel sid-controls" aria-labelledby="sidFormTitle">
            <h2 id="sidFormTitle">Apply For Your Card 👑</h2>

            <label class="sid-label" for="sidName">1. Your X @handle or name</label>
            <input type="text" id="sidName" class="sid-input" maxlength="24" placeholder="@loser_sub" autocomplete="off" autocapitalize="off" spellcheck="false">

            <p class="sid-label" id="sidFetLabel">2. Pick your fetishes <em>(as many as you like)</em></p>
            <div class="sid-pills" role="group" aria-labelledby="sidFetLabel">
            <?php foreach ($fetishes as $f): ?>
                <button type="button" class="sid-pill" aria-pressed="false" data-fetish="<?= e($f) ?>"><?= e($f) ?></button>
            <?php endforeach; ?>
            </div>

            <p class="sid-label" id="sidTaxLabel">3. Weekly tribute / tax bracket</p>
            <div class="sid-tax" role="radiogroup" aria-labelledby="sidTaxLabel">
            <?php foreach ($brackets as $i => $b): ?>
                <button type="button" class="sid-taxbtn<?= $i === 1 ? ' is-on' : '' ?>" role="radio" aria-checked="<?= $i === 1 ? 'true' : 'false' ?>" data-tax="<?= $b[0] ?>"><b><?= $b[1] ?></b><span><?= $b[2] ?></span></button>
            <?php endforeach; ?>
            </div>

            <p class="sid-label">4. ID photo <em>(optional)</em></p>
            <div class="sid-photo">
                <label class="sid-up" for="sidPhoto">📷 Upload a photo</label>
                <input type="file" id="sidPhoto" accept="image/*" class="sid-file">
                <button type="button" class="sid-rm" id="sidPhotoRm" hidden>✕ Remove photo</button>
            </div>
            <p class="sid-note">🔒 Your photo never leaves your device. It's drawn onto the card in your browser and never uploaded anywhere.</p>
        </section>

        <section class="sid-panel sid-preview" aria-labelledby="sidCardTitle">
            <h2 id="sidCardTitle">Your Card 💳</h2>
            <div class="sid-canvaswrap"><canvas id="sidCanvas" width="1200" height="750" role="img" aria-label="Your Worship Jorja Official Sub ID credit card preview"></canvas></div>
            <p class="sid-verdict" id="sidVerdict" aria-live="polite"></p>
            <div class="sid-actions">
                <button type="button" class="sid-go" id="sidDownload">⬇ Download My Pink ID Card (PNG)</button>
                <a class="sid-go alt" id="sidShare" href="https://twitter.com/intent/tweet" target="_blank" rel="noopener noreferrer">🐦 Post My Card &amp; Tag @WorshipJorja</a>
            </div>
            <p class="sid-note"><b>Download your card first, then attach it to your post!</b></p>
        </section>
    </div>

    <p class="sid-fine">18+ only. Fantasy findom play, always within your limits. Only ever spend what you can comfortably afford. This is not a real bank card and it's worth exactly nothing. Just like you. 💋 <a href="sissy.php">Sissy Uniform Generator →</a></p>
    <script src="js/subid.js?v=1" defer><\/script>
<?php page_foot();
