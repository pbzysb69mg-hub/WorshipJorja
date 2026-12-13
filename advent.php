<?php
// Advent Tasks 🎄 public, free to play. Doors unlock at 00:00 Europe/London; task text is only released by api/advent.php.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';
require __DIR__ . '/private/advent.php';
require __DIR__ . '/private/advent_submissions.php';

$now = time();
$days = range(ADVENT_FIRST, ADVENT_LAST);
$openCount = 0;
$next = null;
foreach ($days as $d) {
    if (advent_is_open($d, $now)) { $openCount++; }
    elseif ($next === null) { $next = $d; }
}
// Owner-approved comments only, anonymised (see advent_sub_public_comments). A DB hiccup must never break the page.
$pubByDay = [];
try {
    foreach (advent_sub_public_comments(null, 200) as $c) { $pubByDay[$c['day']][] = $c; }
    krsort($pubByDay);
} catch (Throwable $ex) {
    error_log('advent public comments error: ' . $ex->getMessage());
    $pubByDay = [];
}
$fonts = '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
       . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bagel+Fat+One&amp;family=Fredoka:wght@500;600;700&amp;display=swap">'
       . '<link rel="stylesheet" href="css/advent.css?v=6">';
page_head('Advent Tasks 🎄', 'wide advent-main', $fonts, [
    'index' => true,
    'path' => '/advent.php',
    'title' => 'Advent Tasks 🎄 | Worship Jorja – Christmas Advent Calendar',
    'description' => "Worship Jorja's free Christmas advent calendar. Open a new door each day until Christmas, do the task and tell your Goddess. Free to play. 18+.",
]);
?>
    <header class="adv-hero">
        <p class="adv-kicker">✦ Free to play ✦ Goddess Jorja's</p>
        <h1 class="adv-title">Advent<br>Tasks <span aria-hidden="true">🎄</span></h1>
        <p class="adv-sub">Open a door, do the task, tell your Goddess. A new door unlocks at midnight (UK time) until Christmas Day. 💖</p>
        <p class="adv-clock" id="advClock" aria-live="off"></p>
        <p class="adv-status" id="advStatus" aria-live="polite" data-next="<?= $next !== null ? advent_unlock_ts($next) : '' ?>" data-next-day="<?= $next ?? '' ?>" data-now="<?= $now ?>">
            <?php if ($next === null): ?>Every door is open. Merry Christmas! 🎁<?php else: ?>Day <?= $next ?> opens <?= e(advent_unlock_label($next)) ?><?php endif; ?>
        </p>
    </header>

    <ol class="adv-grid" id="advGrid">
<?php foreach ($days as $d):
    $open = advent_is_open($d, $now);
    $big = $d >= 24;
    $img = $d === 25 ? "images/advent/day25.webp" : "images/advent/day{$d}-t.webp";
    $label = $open ? "Day $d, open" : 'Day ' . $d . ', locked, opens ' . advent_unlock_label($d); ?>
        <li class="adv-cell<?= $d === 25 ? ' wide' : '' ?>">
            <button type="button" class="door <?= $open ? 'is-unlocked' : 'is-locked' ?><?= $big ? ' big' : '' ?>" data-day="<?= $d ?>" data-unlock="<?= advent_unlock_ts($d) ?>" data-label="<?= e(advent_unlock_label($d)) ?>" aria-label="<?= e($label) ?>"<?= $open ? '' : ' aria-disabled="true"' ?>>
                <span class="door-pic"><img src="<?= e($img) ?>" alt="" width="420" height="525" loading="<?= $d < 16 ? 'eager' : 'lazy' ?>" decoding="async"></span>
                <span class="door-face" aria-hidden="true">
                    <span class="door-num"><?= $d ?></span>
                    <span class="door-tag"><?= $open ? ($big ? '👑 BIG ONE' : 'TAP ME') : '🔒 ' . e(advent_unlock_label($d)) ?></span>
                </span>
                <span class="door-done" aria-hidden="true">✓</span>
            </button>
        </li>
<?php endforeach; ?>
    </ol>

    <p class="adv-how">Every task has a tribute element, and every door has a <strong>Tribute on Throne</strong> button. Playing is free, how much you spend is up to you (and only ever what you can comfortably afford). 🎀</p>
    <section class="adv-pub" id="advComments" aria-labelledby="advPubTitle">
        <h2 id="advPubTitle">Approved Advent Confessions 💌</h2>
        <p class="adv-pub-sub">Goddess Jorja reads every confession and only the ones she approves show up here, always anonymous. 🎀</p>
<?php if (!$pubByDay): ?>
        <p class="adv-pub-empty">No confessions approved yet. Open a door, do the task, and tell Goddess Jorja. 💖</p>
<?php else: foreach ($pubByDay as $d => $list): ?>
        <div class="adv-pub-day">
            <h3>Day <?= (int)$d ?></h3>
            <ul class="adv-pub-list">
<?php foreach ($list as $c): ?>
                <li class="adv-pub-item"><p class="adv-pub-text"><?= e($c['text']) ?></p><p class="adv-pub-by"><?= e(ADVENT_ANON_LABEL) ?><?= $c['when'] !== '' ? ' · ' . e($c['when']) : '' ?></p></li>
<?php endforeach; ?>
            </ul>
        </div>
<?php endforeach; endif; ?>
    </section>

    <p class="adv-fine">18+ only. All tasks are optional fantasy play; stop anytime.</p>

    <div class="adv-modal" id="advModal" hidden>
        <canvas class="adv-snow" id="advSnow" aria-hidden="true"></canvas>
        <div class="adv-card" role="dialog" aria-modal="true" aria-labelledby="advTitle" tabindex="-1">
            <button type="button" class="adv-close" id="advClose" aria-label="Close">✕</button>
            <div class="adv-card-img"><img id="advImg" alt="Jorja, your Advent Goddess" width="960" height="540"></div>
            <div class="adv-card-body">
                <p class="adv-day" id="advDay"></p>
                <h2 id="advTitle"></h2>
                <p class="adv-task" id="advTask"></p>
                <p class="adv-amount" id="advAmount"></p>
                <a class="adv-btn gold" id="advThrone" href="<?= e(ADVENT_THRONE_10) ?>" target="_blank" rel="noopener">🎁 TRIBUTE £10 ON THRONE</a>
                <a class="adv-any" href="<?= e(ADVENT_THRONE) ?>" target="_blank" rel="noopener">or send any amount</a>
                <button type="button" class="adv-btn ghost" id="advDid" aria-expanded="false" aria-controls="advTell">✨ I did it, tell Goddess Jorja 💖</button>

                <div class="adv-tell" id="advTell" hidden>
                    <form class="adv-form" id="advForm" novalidate>
                        <h3 class="adv-tell-title">Tell Goddess Jorja 💌</h3>
                        <p class="adv-tell-sub">Confess how you did it. Day <span id="advTellDay">10</span> is sent automatically. If Goddess approves your confession it may be shown on this page anonymously (your name is never shown).</p>
                        <label class="adv-lab" for="advName">Your name or handle <span class="adv-opt">(private, only Goddess sees it)</span></label>
                        <input class="adv-in" id="advName" name="name" type="text" maxlength="60" required autocomplete="nickname" placeholder="e.g. @walletboy">
                        <label class="adv-lab" for="advMsg">Message or confession</label>
                        <textarea class="adv-in adv-ta" id="advMsg" name="message" maxlength="1000" required rows="4" placeholder="Tell her what you did..."></textarea>
                        <p class="adv-count"><span id="advCount">0</span>/1000</p>
                        <span class="adv-lab" id="advShotLab">Screenshot of your send <span class="adv-opt">(optional)</span></span>
                        <div class="adv-file" id="advFileBox">
                            <input class="adv-file-in" id="advShot" name="screenshot" type="file" accept="image/jpeg,image/png,image/webp,image/gif,.jpg,.jpeg,.png,.webp,.gif" aria-labelledby="advShotLab">
                            <label class="adv-file-btn" for="advShot">📸 CHOOSE SCREENSHOT</label>
                            <div class="adv-file-info" id="advFileInfo" aria-live="polite">JPG, PNG, WEBP or GIF, up to 8MB</div>
                            <img class="adv-file-prev" id="advFilePrev" alt="Preview of your screenshot" hidden>
                            <button type="button" class="adv-file-clear" id="advFileClear" hidden aria-label="Remove screenshot">✕ Remove</button>
                        </div>
                        <div class="adv-hp" aria-hidden="true"><label for="advWebsite">Leave empty</label><input id="advWebsite" name="website" type="text" tabindex="-1" autocomplete="off"></div>
                        <label class="adv-check"><input type="checkbox" id="advAdult" name="adult" value="1" required> <span>I confirm I am 18 or over.</span></label>
                        <p class="adv-err" id="advErr" role="alert" hidden></p>
                        <button type="submit" class="adv-btn gold sm" id="advSend">SEND TO GODDESS 💖</button>
                    </form>
                    <div class="adv-success" id="advSuccess" hidden role="status">
                        <div class="adv-success-emoji" aria-hidden="true">💖✨🎄</div>
                        <h3>Goddess Jorja has received your devotion ✨</h3>
                        <p>Good little elf. Now show her how much you mean it.</p>
                        <a class="adv-btn gold" id="advThrone2" href="<?= e(ADVENT_THRONE_10) ?>" target="_blank" rel="noopener">🎁 TRIBUTE £10 ON THRONE</a>
                        <a class="adv-any" href="<?= e(ADVENT_THRONE) ?>" target="_blank" rel="noopener">or send any amount</a>
                    </div>
                </div>
                <a class="adv-save" id="advSave" href="#" download>📱 Save this pic for your lock screen</a>
            </div>
        </div>
    </div>
    <p class="adv-sr" id="advLive" role="status" aria-live="polite"></p>
    <script src="js/advent.js?v=5" defer></script>
<?php page_foot();
