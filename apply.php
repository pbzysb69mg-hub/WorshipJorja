<?php
// Sub / slave application. Public page; the form posts to api/apply-submit.php.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';
require __DIR__ . '/private/applications.php';

const APPLY_THRONE = 'https://throne.com/worshipjorja';
const APPLY_THRONE_INITIAL = 'https://throne.com/worshipjorja/item/D5508F3B-33DC-4A5E-BB1D-E4FFEA7FB5AD'; // £40 initial tribute

// ---- "Already tributed?" proof upload (members only). Never verifies anyone: it only queues a PENDING proof for the owner.
$tpMember = member_current();
$tpError = '';
$tpNotice = (($_GET['tp'] ?? '') === 'sent' && $tpMember) ? 'Proof received. It’s pending Jorja’s approval. ⏳' : '';
$tpOld = ['handle' => '', 'platform' => '', 'amount' => '', 'note' => ''];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $tpError = 'That screenshot is too big. Max 5MB please.';   // whole request was over post_max_size, PHP dropped it
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string)($_POST['action'] ?? '') === 'tribute_proof') {
    try {
        foreach ($tpOld as $k => $_) { $tpOld[$k] = clean_text((string)($_POST[$k] ?? ''), $k === 'note' ? 200 : 60); }
        if (!$tpMember) {
            http_response_code(401);
            $tpError = 'Log in to your member account first so your badge attaches to you.';
        } elseif (!same_origin_ok() || !csrf_ok()) {
            $tpError = 'Your session timed out. Please try again.';
        } elseif (trim((string)($_POST['website'] ?? '')) !== '') {
            header('Location: apply.php?tp=sent#already-tributed'); exit;   // honeypot
        } elseif (tribute_pending((int)$tpMember['id'])) {
            $tpError = 'You already have a proof waiting. Be patient, Jorja will get to it.';
        } elseif (rate_count('tproof', 86400, email_hash((string)$tpMember['email'])) >= TP_PER_DAY) {
            $tpError = 'Too many submissions today. Come back tomorrow.';
        } elseif (empty($_POST['confirm'])) {
            $tpError = 'Tick the box to confirm this is a real screenshot of your own tribute.';
        } else {
            [$fields, $fErr] = tribute_fields($_POST);
            if ($fErr !== '') {
                $tpError = $fErr;
            } else {
                try {
                    $proc = tribute_process_upload($_FILES['proof'] ?? null);
                    tribute_store((int)$tpMember['id'], $fields, $proc);
                    rate_record_for('tproof', email_hash((string)$tpMember['email']));
                    header('Location: apply.php?tp=sent#already-tributed');
                    exit;
                } catch (RuntimeException $re) {
                    $tpError = $re->getMessage();
                }
            }
        }
    } catch (Throwable $ex) {
        error_log('tribute proof error: ' . $ex->getMessage());
        $tpError = 'Something went wrong on our side. Please try again in a moment.';
    }
}
$tpBadge = $tpMember ? tribute_badge((int)$tpMember['id']) : null;
$tpPending = null; $tpRejected = null;
try {
    if ($tpMember) { $tpPending = tribute_pending((int)$tpMember['id']); if (!$tpPending && !$tpBadge) { $tpRejected = tribute_last_rejected((int)$tpMember['id']); } }
} catch (Throwable $ex) { error_log('tribute status error: ' . $ex->getMessage()); }
$tpDate = static fn(string $utc): string => (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/London'))->format('j M Y');

$fonts = '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
       . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bagel+Fat+One&amp;family=Fredoka:wght@500;600;700&amp;display=swap">'
       . '<link rel="stylesheet" href="css/apply.css?v=4">';
page_head('Apply to serve 👑', 'wide apply-main', $fonts, [
    'index' => true,
    'path' => '/apply.php',
    'title' => 'Apply to Serve | Worship Jorja – Sub Application',
    'description' => 'Apply to serve Worship Jorja, a spoilt Scouse findom and femdom princess. Read what it takes to be her sub. A £40 initial tribute is mandatory with every application. 18+.',
]);

$rules = [
    ['👑', 'Devotion', "You don't get to be half in. I want you thinking about me, checking in with me and being grateful that I let you. Worship is the minimum, not the bonus."],
    ['🎀', 'Obedience', "When I say jump, you ask how high and whether I'd like it filmed. You follow my rules, my protocol and my tasks without whining, and I'm allowed to change them whenever I like."],
    ['💸', 'Regular tributes', "Findom means my wallet is the point. You tribute regularly, you tribute within what you can actually afford, and you're honest when you can't. Spoilt girls get spoilt. That's the deal."],
    ['🗣️', 'Honesty', "Tell me the truth about your budget, your limits and your situation. Lying to me is the fastest way to get dropped. I can handle the truth. I can't handle a time-waster."],
    ['⏰', 'Respect my time', "I'm a busy, spoilt scouse princess. You don't pester, you don't spam, you don't demand replies. I'll talk to you when I want to, and being patient is part of serving."],
    ['📋', 'Do the tasks', "Daily tasks, advent tasks, lines, silly outfits, humiliating little jobs. You do them, you prove it, and you thank me for the privilege. Skipping them has consequences."],
    ['🚫', 'No time-wasters', "No \"hi babe\", no sob stories, no asking for freebies, no haggling, no tribute-and-ghost. Bored boys with empty wallets get blocked and laughed at."],
    ['⚖️', 'My rules, my way', "I own the rules. I decide who I accept, when I reject, and when I release. Applying is a request, not a right, and being accepted starts with a trial."],
];
$steps = [
    ['1', 'Read all of it', "Yes, all of it. If you skim this page I'll know, and so will your application."],
    ['2', 'Send your £40 initial tribute', "A £40 initial tribute is mandatory with every application. No tribute, no application. Send it on Throne before you submit."],
    ['3', 'Fill in the application', "Be honest, be detailed, and tick your kinks. The more I know, the more fun I can have with you."],
    ['4', 'Wait for me', "I read applications when I choose to. If you're accepted you start on trial and have to earn your place."],
];
$tips = [
    ['🎀', 'My Control App (on this site, any phone)', "My own techdomme Control App, right here on my site: tasks with deadlines, lockdowns, check-ins, location check-ins you send me yourself, a tribute ledger and a buyout. £80 enrolment (first week covered), then £20 a week. Enrol at worshipjorja.co.uk/control.php."],
    ['🔒', 'Kidslox (main pick, Android + iPhone)', "You install Kidslox on your phone and link it to my Kidslox parent account. From then on I control it remotely from my own phone: app blocking, daily limits, schedules, instant lock and optional location. You set it up yourself and can unlink or switch it off. It also has a content-monitoring add-on that can flag images, which I'd leave switched off."],
    ['🛡️', 'Qustodio (alternative, Android + iPhone)', "Same idea: you install it on your phone and link it to my parent account, and I manage screen time, app blocking, location and web filtering remotely from my phone. On Android it can also be protected so the app is harder to remove."],
    ['📲', 'Chastify (Android only)', "A chastity and keyholding app. You set up its Device Control on your Android phone and grant control to me as your keyholder. I then manage app blocks and screen-time rules remotely from my side."],
    ['✅', 'Vow or Kneel (both phones)', "Task, habit and reward trackers made for D/s. They don't control the phone, but they handle the daily tasks and check-ins, with consent and pausing built in."],
];
?>
    <header class="ap-hero">
        <p class="ap-kicker">✦ Applications are open ✦</p>
        <h1 class="ap-title">Become<br>my sub <span aria-hidden="true">👑</span></h1>
        <p class="ap-lead">So you want to be my subby bitch? Cute. Everybody wants a spoilt Scouse princess to worship. Very few are willing to do the work, spend the money and shut up while they do it.</p>
        <p class="ap-lead big">This is where you find out whether you're one of them.</p>
        <a class="ap-btn gold" href="#apply-form">APPLY NOW ⬇</a>
        <a class="ap-btn ap-btn-ghost" href="#already-tributed">ALREADY TRIBUTED? 👑</a>
        <a class="ap-handbook" href="api/handbook.php" download>
            <span class="ap-hb-ic" aria-hidden="true">📖</span>
            <span class="ap-hb-tx"><b>Read my FREE Paypig Handbook first</b><i>£40 before you talk, no exceptions 😈 · free PDF, no login</i></span>
            <span class="ap-hb-dl" aria-hidden="true">⬇</span>
        </a>
    </header>

    <section class="ap-sec" aria-labelledby="apWhat">
        <h2 id="apWhat">What it takes to be my subby bitch</h2>
        <p class="ap-sub">Read this properly. It's not a menu, it's the standard.</p>
        <ul class="ap-cards">
<?php foreach ($rules as [$icon, $title, $text]): ?>
            <li class="ap-card"><span class="ap-ic" aria-hidden="true"><?= $icon ?></span><h3><?= e($title) ?></h3><p><?= e($text) ?></p></li>
<?php endforeach; ?>
        </ul>
    </section>

    <section class="ap-sec" aria-labelledby="apHow">
        <h2 id="apHow">How applying works</h2>
        <ol class="ap-steps">
<?php foreach ($steps as [$n, $title, $text]): ?>
            <li><span class="ap-n"><?= e($n) ?></span><div><h3><?= e($title) ?></h3><p><?= e($text) ?></p></div></li>
<?php endforeach; ?>
        </ol>
        <div class="ap-tribute">
            <p><strong>A £40 initial tribute is mandatory with every application.</strong> No tribute, no application. It's final and non-refundable, and it doesn't guarantee you a place, it just earns you the privilege of being considered. Only send what you can comfortably afford.</p>
            <a class="ap-btn gold" href="<?= e(APPLY_THRONE_INITIAL) ?>" target="_blank" rel="noopener">🎁 SEND £40 INITIAL TRIBUTE</a>
        </div>
    </section>

    <section class="ap-sec tp-sec" id="already-tributed" aria-labelledby="tpTitle">
        <div class="tp-card">
            <span class="tp-shine" aria-hidden="true"></span>
            <p class="tp-kicker">✦ Official ✦ Verified ✦ Owned ✦</p>
            <h2 id="tpTitle">Already tributed?<br><span>Claim your official Member Badge 👑</span></h2>
            <p class="tp-lead">Sent me money already? Cute. Now make it official. Upload your proof, I check it myself, and if it’s real you get my <b>Verified Member Badge</b> and status stamped on your account. Fake screenshots get laughed at and blocked.</p>
            <?php if ($tpNotice !== ''): ?><div class="tp-alert ok" role="status"><?= e($tpNotice) ?></div><?php endif; ?>
            <?php if ($tpError !== ''): ?><div class="tp-alert" role="alert"><?= e($tpError) ?></div><?php endif; ?>

<?php if (!$tpMember): ?>
            <div class="tp-lock">
                <p class="tp-lock-title">🔒 Log in first, so your badge attaches to <i>you</i></p>
                <p>Badges and status live on your free worshipjorja.co.uk member account. Log in or make one in 30 seconds, and you’ll land right back here to upload your proof.</p>
                <div class="tp-btns">
                    <a class="ap-btn gold" href="login.php?next=apply">LOG IN 👑</a>
                    <a class="ap-btn ap-btn-ghost" href="join.php?next=apply">CREATE FREE ACCOUNT</a>
                </div>
            </div>
<?php else: ?>
<?php if ($tpBadge): ?>
            <div class="tp-badge" id="tpBadge" data-handle="<?= e((string)$tpBadge['handle']) ?>" data-tier="<?= e(strtoupper((string)$tpBadge['label'])) ?>" data-emoji="<?= e((string)$tpBadge['emoji']) ?>" data-date="<?= e($tpDate((string)$tpBadge['granted_at'])) ?>" data-serial="<?= e((string)$tpBadge['serial']) ?>">
                <div class="tp-badge-top"><span class="tp-crest" aria-hidden="true">👑</span><span class="tp-badge-brand">WORSHIP JORJA</span><span class="tp-chip" aria-hidden="true"></span></div>
                <p class="tp-badge-kind">VERIFIED TRIBUTED SUB</p>
                <p class="tp-badge-handle"><?= e((string)$tpBadge['handle']) ?></p>
                <p class="tp-badge-tier"><?= e((string)$tpBadge['emoji']) ?> <?= e(strtoupper((string)$tpBadge['label'])) ?></p>
                <div class="tp-badge-foot"><span>VERIFIED <?= e(strtoupper($tpDate((string)$tpBadge['granted_at']))) ?></span><span><?= e((string)$tpBadge['serial']) ?></span></div>
                <span class="tp-stamp" aria-hidden="true">APPROVED<br>BY JORJA</span>
            </div>
            <div class="tp-btns"><button type="button" class="ap-btn gold" id="tpDownload">DOWNLOAD MY BADGE ⬇</button></div>
            <p class="tp-fine">Your badge shows on your account and in the menu. Owned, officially. Now act like it.</p>
<?php endif; ?>
<?php if ($tpPending): ?>
            <div class="tp-pending" role="status">
                <p class="tp-pending-title">⏳ PROOF RECEIVED — PENDING JORJA’S APPROVAL</p>
                <div class="tp-pending-row"><span>Submitted</span><b><?= e($tpDate((string)$tpPending['created_at'])) ?></b></div>
                <div class="tp-pending-row"><span>Amount</span><b><?= e(price_label((float)$tpPending['amount_gbp'])) ?> via <?= e(TP_PLATFORMS[(string)$tpPending['platform']] ?? 'Other') ?></b></div>
                <div class="tp-pending-row"><span>Handle</span><b><?= e((string)$tpPending['handle']) ?></b></div>
                <p class="tp-fine">I check every proof myself. Sit tight, don’t spam me, and maybe send a little extra while you wait.</p>
            </div>
<?php else: ?>
<?php if ($tpBadge): ?>
            <details class="tp-more"><summary>Tributed again? Submit new proof for a status upgrade 💸</summary>
<?php endif; ?>
<?php if ($tpRejected): ?><div class="tp-alert" role="status">Your last proof wasn’t approved. Send a clear, real screenshot of your own tribute.</div><?php endif; ?>
            <form class="tp-form" id="tpForm" method="post" action="apply.php#already-tributed" enctype="multipart/form-data" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="tribute_proof">
                <div class="ap-hp" aria-hidden="true"><label for="tpWeb">Leave empty</label><input id="tpWeb" name="website" type="text" tabindex="-1" autocomplete="off"></div>
                <p class="tp-form-title">Official Proof of Tribute 🧾</p>
                <div class="tp-grid">
                    <div><label class="ap-lab" for="tpHandle">X @handle / sub name *</label>
                    <input class="ap-in" id="tpHandle" name="handle" type="text" maxlength="60" required placeholder="@yourhandle" value="<?= e($tpOld['handle'] !== '' ? $tpOld['handle'] : (string)($tpBadge['handle'] ?? $tpMember['display_name'] ?? '')) ?>"></div>
                    <div><label class="ap-lab" for="tpPlatform">Tribute platform *</label>
                    <select class="ap-in" id="tpPlatform" name="platform" required>
                        <option value="">Choose one...</option>
<?php foreach (TP_PLATFORMS as $k => $v): ?>
                        <option value="<?= e($k) ?>"<?= $tpOld['platform'] === $k ? ' selected' : '' ?>><?= e($v) ?></option>
<?php endforeach; ?>
                    </select></div>
                    <div><label class="ap-lab" for="tpAmount">Tribute amount (£) *</label>
                    <input class="ap-in" id="tpAmount" name="amount" type="text" inputmode="decimal" maxlength="10" required placeholder="40" value="<?= e($tpOld['amount']) ?>"></div>
                    <div><label class="ap-lab" for="tpNote">Note / reference <span class="ap-opt">(optional)</span></label>
                    <input class="ap-in" id="tpNote" name="note" type="text" maxlength="200" placeholder="e.g. Throne order, date sent" value="<?= e($tpOld['note']) ?>"></div>
                </div>
                <label class="ap-lab" for="tpFile">Upload proof of tribute screenshot *</label>
                <label class="tp-drop" id="tpDrop" for="tpFile">
                    <input id="tpFile" name="proof" type="file" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" required>
                    <span class="tp-drop-empty" id="tpDropEmpty"><span class="tp-drop-ic" aria-hidden="true">🧾</span><b>Drop your screenshot here</b><i>or tap to choose · JPG, PNG or WEBP · max 5MB</i></span>
                    <span class="tp-drop-prev" id="tpDropPrev" hidden><img id="tpPrevImg" alt="Preview of your screenshot"><span id="tpPrevName"></span></span>
                </label>
                <label class="ap-check"><input type="checkbox" name="confirm" value="1" required><span>This is a real, unedited screenshot of a tribute I sent myself. *</span></label>
                <p class="tp-fine">Only Jorja ever sees your screenshot. It’s stored privately, location data is stripped, and nothing is public. Uploading doesn’t get you a badge: Jorja approves every one by hand.</p>
                <p class="ap-err" id="tpErr" role="alert" hidden></p>
                <button type="submit" class="ap-btn gold tp-send" id="tpSend">SUBMIT PROOF &amp; CLAIM MY BADGE 👑</button>
            </form>
<?php if ($tpBadge): ?>
            </details>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>
        </div>
    </section>

    <section class="ap-sec ap-safe" aria-labelledby="apSafe">
        <h2 id="apSafe">Limits &amp; safety 💗</h2>
        <ul class="ap-list">
            <li><strong>18+ only.</strong> No exceptions, no "nearly".</li>
            <li><strong>Everything is consensual.</strong> It's fantasy play between adults. You choose to be here and nobody can make you do anything.</li>
            <li><strong>Your limits are respected.</strong> Tell me your hard limits and a safeword in the form and I'll work with them. Not knowing yet is fine, just say so.</li>
            <li><strong>Stop anytime.</strong> You can pause or withdraw whenever you like, including from device monitoring. Say so and it ends.</li>
            <li><strong>Be financially sensible.</strong> Never tribute money you need for rent, bills, food or debts. A good sub looks after himself so he can keep serving.</li>
        </ul>
    </section>

    <section class="ap-sec" id="apply-form" aria-labelledby="apForm">
        <h2 id="apForm">The application</h2>
        <p class="ap-sub">Fields marked * are required. Be honest. I'll know if you're not.</p>
        <form class="ap-form" id="apForm2" novalidate>
            <fieldset class="ap-fs">
                <legend>About you</legend>
                <label class="ap-lab" for="apName">Name or handle *</label>
                <input class="ap-in" id="apName" name="name" type="text" maxlength="60" required autocomplete="nickname" placeholder="What should I call you?">
                <label class="ap-lab" for="apContact">X or other handle *</label>
                <input class="ap-in" id="apContact" name="contact" type="text" maxlength="100" required placeholder="@yourhandle">
                <label class="ap-lab" for="apCountry">Country / timezone *</label>
                <input class="ap-in" id="apCountry" name="country" type="text" maxlength="80" required placeholder="e.g. UK, GMT">
                <label class="ap-lab" for="apExp">Experience *</label>
                <select class="ap-in" id="apExp" name="experience" required>
                    <option value="">Choose one...</option>
<?php foreach (app_experience() as $k => $v): ?>
                    <option value="<?= e($k) ?>"><?= e($v) ?></option>
<?php endforeach; ?>
                </select>
                <label class="ap-lab" for="apBudget">What can you realistically tribute? *</label>
                <select class="ap-in" id="apBudget" name="budget" required>
                    <option value="">Choose one...</option>
<?php foreach (app_budgets() as $k => $v): ?>
                    <option value="<?= e($k) ?>"><?= e($v) ?></option>
<?php endforeach; ?>
                </select>
                <p class="ap-hint">Only what you can comfortably afford. Honest beats impressive.</p>
                <label class="ap-lab" for="apWhy">Why do you want to serve me? *</label>
                <textarea class="ap-in ap-ta" id="apWhy" name="why" maxlength="2000" rows="5" required placeholder="Be specific. What caught your eye, and what would you give me?"></textarea>
                <p class="ap-count"><span id="apWhyCount">0</span>/2000</p>
            </fieldset>

            <fieldset class="ap-fs">
                <legend>What are you into?</legend>
                <p class="ap-hint">Tick everything you're curious about or already love. Ticking is not a promise, it just helps me plan.</p>
                <div class="ap-chips" id="apChips">
<?php foreach (app_fetishes() as $k => $label): ?>
                    <label class="ap-chip"><input type="checkbox" name="fetishes[]" value="<?= e($k) ?>"><span><?= e($label) ?></span></label>
<?php endforeach; ?>
                </div>
                <label class="ap-lab" for="apOther">Anything else you're into?</label>
                <textarea class="ap-in ap-ta" id="apOther" name="other" maxlength="1500" rows="3" placeholder="Anything not on the list..."></textarea>
                <label class="ap-lab" for="apLimits">Hard limits</label>
                <textarea class="ap-in ap-ta" id="apLimits" name="limits" maxlength="1500" rows="3" placeholder="Things that are a firm no. If you don't know yet, say so."></textarea>
                <label class="ap-lab" for="apSafeword">Safeword</label>
                <input class="ap-in" id="apSafeword" name="safeword" type="text" maxlength="40" placeholder="Optional. e.g. a word that means stop">
            </fieldset>

            <fieldset class="ap-fs ap-mon">
                <legend>Device monitoring 📱 <span class="ap-opt">(opt-in)</span></legend>
                <p>I can keep an eye on your phone remotely, from my own phone: limits, blocked apps, who's allowed to spend what. It's completely optional, it only happens with your clear consent, and you can revoke it at any time. I'll never use hidden spyware or read your private messages.</p>
                <label class="ap-check"><input type="checkbox" id="apMon" name="monitoring" value="1"><span>Yes, I'd like to opt in to device monitoring.</span></label>
                <div class="ap-mon-body" id="apMonBody" hidden>
                    <label class="ap-lab" for="apDevice">Your phone</label>
                    <select class="ap-in" id="apDevice" name="device">
                        <option value="">Choose one...</option>
                        <option value="iphone">iPhone</option>
                        <option value="android">Android</option>
                        <option value="other">Something else</option>
                    </select>
                    <p class="ap-lab">What would you accept?</p>
                    <div class="ap-chips ap-chips-mon">
<?php foreach (app_monitor_options() as $k => $label): ?>
                        <label class="ap-chip"><input type="checkbox" name="mon_opts[]" value="<?= e($k) ?>"><span><?= e($label) ?></span></label>
<?php endforeach; ?>
                    </div>
                    <label class="ap-check"><input type="checkbox" id="apMonConsent" name="mon_consent" value="1"><span>I understand this is my choice and I can revoke it at any time.</span></label>
                </div>
                <details class="ap-det">
                    <summary>Which app should we use?</summary>
                    <p class="ap-hint">Whichever you pick, it should be visible on your phone, something you set up yourself and can switch off. Nothing hidden.</p>
                    <ul class="ap-apps">
<?php foreach ($tips as [$ic, $t, $d]): ?>
                        <li><span aria-hidden="true"><?= $ic ?></span><div><strong><?= e($t) ?></strong><p><?= e($d) ?></p></div></li>
<?php endforeach; ?>
                    </ul>
                    <p class="ap-hint">Want the full techdomme experience? <a href="control.php">Enrol in my Control App 🎀📱</a></p>
                    <p class="ap-hint">Heads up: Google Family Link is built for children and teens, and anyone 18 or over can switch it off without a parent's approval, so it won't work for this.</p>
                </details>
            </fieldset>

            <fieldset class="ap-fs">
                <legend>Final bits</legend>
                <p class="ap-hint ap-mandatory"><strong>A £40 initial tribute is mandatory. No tribute, no application.</strong> <a href="<?= e(APPLY_THRONE_INITIAL) ?>" target="_blank" rel="noopener">Send it on Throne 🎁</a></p>
                <label class="ap-check"><input type="checkbox" id="apTributed" name="tributed" value="1" required><span>I've sent my £40 initial tribute. *</span></label>
                <label class="ap-check"><input type="checkbox" id="apAdult" name="adult" value="1" required><span>I confirm I am 18 or over. *</span></label>
                <label class="ap-check"><input type="checkbox" id="apAgree" name="agree" value="1" required><span>I understand this is consensual fantasy play, I can stop anytime, and applying doesn't guarantee a place. *</span></label>
                <div class="ap-hp" aria-hidden="true"><label for="apWebsite">Leave empty</label><input id="apWebsite" name="website" type="text" tabindex="-1" autocomplete="off"></div>
                <p class="ap-err" id="apErr" role="alert" hidden></p>
                <button type="submit" class="ap-btn gold ap-send" id="apSend">SEND MY APPLICATION 💖</button>
            </fieldset>
        </form>

        <div class="ap-success" id="apSuccess" hidden role="status" tabindex="-1">
            <div class="ap-success-emoji" aria-hidden="true">👑💖✨</div>
            <h3>Application received</h3>
            <p>Good boy. Goddess Jorja will read your application when she's ready.</p>
            <a class="ap-btn gold" href="<?= e(APPLY_THRONE_INITIAL) ?>" target="_blank" rel="noopener">🎁 SEND £40 INITIAL TRIBUTE</a>
        </div>
    </section>

    <p class="ap-fine">18+ only. The £40 initial tribute is mandatory with every application, tributes are final, and everything here is consensual fantasy play; stop anytime. See the <a href="refund.html">refund policy</a>.</p>
    <script src="js/apply.js?v=2" defer></script>
    <script src="js/tribute.js?v=1" defer></script>
<?php page_foot();
