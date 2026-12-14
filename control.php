<?php
// The Control App: a member's "toy file". Members only. Consensual BM/control roleplay: the member enrols themselves,
// chooses what they share and can end control at any time (small print at the bottom). Nothing runs in the background.
declare(strict_types=1);
require __DIR__ . '/private/members.php';
require __DIR__ . '/private/control_lib.php';
require __DIR__ . '/private/control_test.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

$testAs = control_test_impersonated();
$m = $testAs ?? member_current();
if (!$m && !$testAs) {
    // Logged out: free public page with the manual. Nothing personal is shown.
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') { header('Location: login.php?next=control'); exit; }
    control_schema();
    $S = control_settings(); $P = $S['prices'];
    $fmt = static fn(float $v): string => price_label($v);
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<link rel="manifest" href="/control.webmanifest"><meta name="theme-color" content="#ff2f92"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<title>Control App • WORSHIP JORJA</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,800;1,600&family=Inter:wght@400;500;700&family=Pacifico&display=swap">
<link rel="stylesheet" href="css/control.css?v=5">
</head><body class="ctl"><div id="top"></div>
<div class="ctl-bg" aria-hidden="true"></div>
<header class="ctl-top"><a href="index.html" class="ctl-brand">WORSHIP JORJA</a><span class="ctl-tag">CONTROL&nbsp;APP</span><a href="login.php?next=control" class="ctl-acct">Log in</a></header>
<main class="ctl-phone">
<section class="ctl-hero">
  <p class="ctl-kicker">techdomme · control app</p>
  <h1 class="ctl-title">Hand me your phone, toy.</h1>
  <p class="ctl-lede">Tasks, check-ins, lockdowns, a daily kneel and lock-screen pings. All of it in a file with my name on it. Have a nosy first, it's free 🎀</p>
  <div class="ctl-guest-cta"><a class="ctl-btn" href="join.php?next=control">Enrol / join 🎀</a><a class="ctl-btn ghost" href="login.php?next=control">Members · log in</a></div>
</section>
<section class="ctl-card prices">
  <h2>The damage</h2>
  <div class="ctl-price main"><span>Enrolment<small>covers your first week</small></span><b><?= e($fmt((float)$P['enrol'])) ?></b></div>
  <div class="ctl-price"><span>Ongoing control<small>every week after</small></span><b><?= e($fmt((float)$P['weekly'])) ?>/wk</b></div>
  <div class="ctl-price"><span>Buyout<small>your freedom back</small></span><b><?= e($fmt((float)$P['buyout'])) ?></b></div>
</section>
<?= ctl_manual_html('<a class="ctl-btn" href="join.php?next=control">Make an account &amp; enrol 🎀</a>') ?>
<footer class="ctl-small"><p>18+ only · consensual roleplay · you choose what you share · nothing runs in the background · <a href="privacy.html">privacy</a></p></footer>
</main>
<script src="js/manual.js?v=1" defer></script>
</body></html><?php
    exit;
}
if (!$testAs && is_owner($m)) { header('Location: admin/control.php'); exit; }
if (!$testAs && !empty($m['is_test'])) { header('Location: login.php?next=control'); exit; }
$mid = (int)$m['id'];
$UK = $testAs ? 'ctl_unlock_test' : 'ctl_unlock';   // test mode keeps its own PIN unlock, separate from any real login
$TK = $testAs ? 'ctl_tries_test' : 'ctl_tries';
if ($testAs) { member_session_start(); }
control_schema();
if (isset($_GET['guide']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult"><meta name="theme-color" content="#ff2f92">
<title>How it works • Control App • WORSHIP JORJA</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,800;1,600&family=Inter:wght@400;500;700&display=swap">
<link rel="stylesheet" href="css/control.css?v=5">
</head><body class="ctl"><div class="ctl-bg" aria-hidden="true"></div>
<header class="ctl-top"><a href="index.html" class="ctl-brand">WORSHIP JORJA</a><span class="ctl-tag">CONTROL&nbsp;APP</span><a href="control.php" class="ctl-acct">‹ Back</a></header>
<main class="ctl-phone">
<?= ctl_manual_html('<a class="ctl-btn" href="control.php">Back to my app 🎀</a>') ?>
</main>
<script src="js/manual.js?v=1" defer></script>
</body></html><?php
    exit;
}
$toy = control_toy($mid);
$S = control_settings();

function ctl_flash(string $msg, bool $ok = true): never {
    $_SESSION['ctl_flash'] = [$ok, $msg];
    header('Location: control.php' . ($ok ? '?ok=1' : '') . '#top');
    exit;
}
function ctl_money(string $raw): ?float {
    $raw = str_replace([',', '£', ' '], '', $raw);
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $raw)) { return null; }
    $v = (float)$raw;
    return ($v >= 1 && $v <= 100000) ? $v : null;
}
function ctl_coord(string $lat, string $lng): ?array {
    if (!is_numeric($lat) || !is_numeric($lng)) { return null; }
    $a = (float)$lat; $b = (float)$lng;
    if ($a < -90 || $a > 90 || $b < -180 || $b > 180 || ($a == 0.0 && $b == 0.0)) { return null; }
    return [round($a, 6), round($b, 6)];
}

$status = $toy['status'] ?? 'none';
$active = $status === 'active';
$lock = $active ? control_active_lockdown($mid) : null;
$unlocked = $active && !empty($toy['pin_hash']) && (int)($_SESSION[$UK] ?? 0) > time();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    try {
        if (!same_origin_ok() || !csrf_ok()) { ctl_flash('Session timed out. Try again.', false); }
        $pdo = db();

        // ---- end control: always available, PIN or lockdown or not ----
        if ($act === 'withdraw') {
            if (!$toy) { ctl_flash('Nothing to end.', false); }
            if (($_POST['confirm'] ?? '') !== '1') { ctl_flash('Tick the box to confirm you want to end control.', false); }
            $pdo->prepare("UPDATE control_toys SET status = 'withdrawn', withdraw_requested_at = ?, updated_at = ? WHERE member_id = ?")->execute([now_utc(), now_utc(), $mid]);
            control_event($mid, 'withdraw_requested', 'Member ended control');
            push_delete_for_member($mid);
            unset($_SESSION[$UK]);
            ctl_flash('Control ended. Your file and everything in it will be deleted shortly. No hard feelings, no consequences.');
        }

        // ---- enrolment proof ----
        if ($act === 'enrol') {
            if ($status === 'active' || $status === 'pending') { ctl_flash('You already have an enrolment on file.', false); }
            if ($status === 'withdrawn') { ctl_flash('Your old file is still being deleted. Try again in a few days.', false); }
            if (($_POST['consent'] ?? '') !== '1') { ctl_flash('Tick the small print box first (18+ and consent).', false); }
            $handle = clean_text((string)($_POST['handle'] ?? ''), 60);
            if (mb_strlen($handle, 'UTF-8') < 2) { ctl_flash('Tell me your X @handle or sub name.', false); }
            $amt = ctl_money((string)($_POST['amount'] ?? ''));
            if ($amt === null) { ctl_flash('Enter the amount you sent, e.g. 50.', false); }
            $p = control_process_upload($_FILES['photo'] ?? null);
            $now = now_utc();
            $pdo->prepare("INSERT INTO control_toys (member_id, handle, status, consent_text, consent_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?)
                           ON DUPLICATE KEY UPDATE handle = VALUES(handle), status = 'pending', consent_text = VALUES(consent_text), consent_at = VALUES(consent_at), updated_at = VALUES(updated_at), withdraw_requested_at = NULL")
                ->execute([$mid, $handle, 'pending', CTL_CONSENT_TEXT, $now, $now, $now]);
            $media = control_store_media($mid, 'proof', $p);
            control_add_proof($mid, 'enrol', null, $amt, clean_text((string)($_POST['note'] ?? ''), 200), $media);
            ctl_flash('Proof received. Sit tight while I check it. Pending until I say so. 🎀');
        }

        if (!$active) { ctl_flash('You are not enrolled yet.', false); }

        // ---- PIN ----
        if ($act === 'set_pin') {
            if (!empty($toy['pin_hash'])) { ctl_flash('PIN already set.', false); }
            $pin = (string)($_POST['pin'] ?? '');
            if (!preg_match('/^\d{4}$/', $pin)) { ctl_flash('4 digits. Not hard.', false); }
            $pdo->prepare('UPDATE control_toys SET pin_hash = ? WHERE member_id = ?')->execute([password_hash($pin, PASSWORD_DEFAULT), $mid]);
            $_SESSION[$UK] = time() + 1800;
            ctl_flash('PIN set. Welcome to your ruin. 🎀');
        }
        if ($act === 'unlock') {
            $tries = (array)($_SESSION[$TK] ?? []);
            $tries = array_values(array_filter($tries, static fn($t) => $t > time() - 300));
            if (count($tries) >= 5) { ctl_flash('Too many wrong PINs. Wait 5 minutes, clumsy.', false); }
            if (password_verify((string)($_POST['pin'] ?? ''), (string)$toy['pin_hash'])) {
                $_SESSION[$UK] = time() + 1800; $_SESSION[$TK] = [];
                header('Location: control.php#top'); exit;
            }
            $tries[] = time(); $_SESSION[$TK] = $tries;
            ctl_flash('Wrong PIN. ' . (5 - count($tries)) . ' tries left.', false);
        }

        // ---- lockdown: only confess is allowed while locked ----
        if ($act === 'lock_break') {
            $l = control_active_lockdown($mid) ?? control_unconfirmed_lockdown($mid);
            if ($l) { $pdo->prepare('UPDATE control_lockdowns SET broke_at = ? WHERE id = ? AND member_id = ?')->execute([now_utc(), (int)$l['id'], $mid]); control_event($mid, 'lockdown_broken', 'Confessed'); }
            ctl_flash('Confession logged. I will decide your punishment.', false);
        }
        if ($lock) { ctl_flash('You are in lockdown. Nothing for you until the timer ends.', false); }
        if (empty($toy['pin_hash']) || !$unlocked) { ctl_flash('Enter your PIN first.', false); }

        if ($act === 'lock_obey') {
            $l = control_unconfirmed_lockdown($mid);
            if ($l) { $pdo->prepare('UPDATE control_lockdowns SET obeyed_at = ? WHERE id = ? AND member_id = ?')->execute([now_utc(), (int)$l['id'], $mid]); control_event($mid, 'lockdown_obeyed', ''); }
            ctl_flash('Good toy. Logged.');
        }
        // ---- rituals (daily kneel / worship lines / mantra / weekly receipt / proof ping / punishment lines) ----
        if ($act === 'rit_kneel') { ctl_flash(rit_submit_kneel($mid)); }
        if ($act === 'rit_lines') { ctl_flash(rit_submit_lines($mid, (string)($_POST['text'] ?? ''))); }
        if ($act === 'rit_mantra') { ctl_flash(rit_submit_mantra($mid, (string)($_POST['text'] ?? ''))); }
        if ($act === 'rit_receipt') { ctl_flash(rit_submit_receipt($mid, (string)($_POST['amount'] ?? ''), (string)($_POST['note'] ?? ''))); }
        if ($act === 'rit_ping') { ctl_flash(rit_submit_ping($mid, (int)($_POST['id'] ?? 0))); }
        if ($act === 'rit_punish_lines') { ctl_flash(rit_submit_punish_lines($mid, (int)($_POST['id'] ?? 0), (string)($_POST['text'] ?? ''))); }
        if ($act === 'task') {
            $st = $pdo->prepare("SELECT * FROM control_tasks WHERE id = ? AND member_id = ? AND status IN ('open','rejected')");
            $st->execute([(int)($_POST['id'] ?? 0), $mid]);
            $t = $st->fetch();
            if (!$t) { ctl_flash('That task is not open.', false); }
            $resp = clean_text((string)($_POST['response'] ?? ''), 1000);
            $p = control_process_upload($_FILES['photo'] ?? null, (bool)$t['needs_photo']);
            $media = $p ? control_store_media($mid, 'task', $p) : null;
            $pdo->prepare("UPDATE control_tasks SET status = 'submitted', response = ?, media_id = ?, submitted_at = ? WHERE id = ?")->execute([$resp, $media, now_utc(), (int)$t['id']]);
            control_event($mid, 'task_done', (string)$t['title']);
            ctl_flash('Task proof sent. Pray I approve it.');
        }
        if ($act === 'checkin') {
            $st = $pdo->prepare('SELECT * FROM control_checkins WHERE id = ? AND member_id = ? AND answered_at IS NULL');
            $st->execute([(int)($_POST['id'] ?? 0), $mid]);
            $c = $st->fetch();
            if (!$c) { ctl_flash('That check-in is closed.', false); }
            $resp = clean_text((string)($_POST['response'] ?? ''), 1000);
            $co = ctl_coord((string)($_POST['lat'] ?? ''), (string)($_POST['lng'] ?? ''));
            if ($c['needs_location'] && !$co) { ctl_flash('This check-in needs your location. Tap "Check in my location" and allow it.', false); }
            if ($resp === '' && !$co) { ctl_flash('Answer me.', false); }
            $acc = $co ? min(100000, max(0, (int)($_POST['acc'] ?? 0))) : null;
            $p = control_process_upload($_FILES['photo'] ?? null, false);
            $media = $p ? control_store_media($mid, 'checkin', $p) : null;
            $pdo->prepare('UPDATE control_checkins SET response = ?, lat = ?, lng = ?, accuracy_m = ?, media_id = ?, answered_at = ? WHERE id = ?')
                ->execute([$resp, $co[0] ?? null, $co[1] ?? null, $acc, $media, now_utc(), (int)$c['id']]);
            if ($co) { $pdo->prepare('INSERT INTO control_locations (member_id, lat, lng, accuracy_m, note, source, created_at) VALUES (?,?,?,?,?,?,?)')->execute([$mid, $co[0], $co[1], $acc, 'Check-in #' . (int)$c['id'], 'checkin', now_utc()]); }
            control_event($mid, 'checkin_answered', (string)$c['prompt']);
            ctl_flash(($co ? 'Location logged 📍 Good boy. ' : 'Checked in. I see you. ') . ctl_uk(now_utc()) . ' (UK time).');
        }
        if ($act === 'location') {
            $co = ctl_coord((string)($_POST['lat'] ?? ''), (string)($_POST['lng'] ?? ''));
            if (!$co) { ctl_flash('No location came through. Allow location when your browser asks.', false); }
            $acc = min(100000, max(0, (int)($_POST['acc'] ?? 0)));
            $pdo->prepare('INSERT INTO control_locations (member_id, lat, lng, accuracy_m, note, source, created_at) VALUES (?,?,?,?,?,?,?)')->execute([$mid, $co[0], $co[1], $acc, clean_text((string)($_POST['note'] ?? ''), 200), 'manual', now_utc()]);
            control_event($mid, 'location_sent', '');
            ctl_flash('Location logged 📍 Good boy. ' . ctl_uk(now_utc()) . ' (UK time).');
        }
        if ($act === 'selfie') {
            $p = control_process_upload($_FILES['photo'] ?? null);
            $media = control_store_media($mid, 'selfie', $p);
            control_event($mid, 'selfie', 'New selfie #' . $media);
            ctl_flash('Selfie filed. Cute. Pathetic, but cute.');
        }
        if ($act === 'device') {
            $d = [];
            foreach (['model' => 60, 'os' => 40, 'network' => 40, 'screen_time' => 40, 'apps' => 300, 'notes' => 300] as $k => $max) { $d[$k] = clean_text((string)($_POST[$k] ?? ''), $max); }
            $d['user_agent'] = clean_text((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 300);
            $d['updated'] = now_utc();
            $pdo->prepare('UPDATE control_toys SET device_json = ?, updated_at = ? WHERE member_id = ?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), now_utc(), $mid]);
            control_event($mid, 'device', ($d['model'] ?: 'device') . ' / ' . $d['os']);
            ctl_flash('Device details filed.');
        }
        if ($act === 'proof') {
            $kind = (string)($_POST['kind'] ?? '');
            if (!in_array($kind, ['weekly', 'buyout', 'addon', 'owed'], true)) { ctl_flash('Pick what you paid for.', false); }
            $addon = null;
            if ($kind === 'addon') { $addon = (string)($_POST['addon'] ?? ''); if (!isset(ctl_addons()[$addon])) { ctl_flash('Pick the add-on you bought.', false); } }
            $amt = ctl_money((string)($_POST['amount'] ?? ''));
            if ($amt === null) { ctl_flash('Enter the amount you sent.', false); }
            $p = control_process_upload($_FILES['photo'] ?? null);
            $media = control_store_media($mid, 'proof', $p);
            control_add_proof($mid, $kind, $addon, $amt, clean_text((string)($_POST['note'] ?? ''), 200), $media);
            ctl_flash('Payment proof sent. Pending until I check it.');
        }
        ctl_flash('Unknown action.', false);
    } catch (RuntimeException $ex) {
        ctl_flash($ex->getMessage(), false);
    } catch (Throwable $ex) {
        error_log('control.php error: ' . $ex->getMessage());
        ctl_flash('Something broke on my side. Try again in a minute.', false);
    }
}

/** Free "How it works" manual: 7 swipeable cards + PDF. Shown to everyone, logged in or not. */
function ctl_manual_html(string $cta = ''): string {
    $alt = ['How to be my toy: the Control App, explained', 'Step 1: save me to your phone', 'Step 2: pay and enrol', 'Step 3: get your PIN', 'Step 4: obey tasks and check-ins', 'Step 5: every single day rituals', 'Step 6: the rules'];
    $h = '<section class="ctl-card ctl-manual" id="how"><p class="ctl-kicker">free · no login needed</p><h2>How it works 🎀</h2>'
        . '<p class="ctl-dim">Swipe through my little manual, toy. 7 cards, no login, no payment.</p><div class="cm-wrap">'
        . '<div class="cm-track" id="cmTrack" tabindex="0" aria-label="How it works manual, swipe sideways">';
    for ($i = 1; $i <= 7; $i++) {
        $h .= '<figure class="cm-slide"><picture><source srcset="images/control-manual/card' . $i . '.webp" type="image/webp"><img src="images/control-manual/card' . $i . '.jpg" width="1080" height="1350" alt="' . e($alt[$i - 1]) . '" loading="' . ($i === 1 ? 'eager' : 'lazy') . '" decoding="async"></picture></figure>';
    }
    $h .= '</div><button type="button" class="cm-nav prev" aria-label="Previous card">‹</button><button type="button" class="cm-nav next" aria-label="Next card">›</button></div>'
        . '<div class="cm-dots" id="cmDots" aria-hidden="true">' . str_repeat('<i></i>', 7) . '</div><p class="cm-count" id="cmCount">1 / 7 · swipe →</p>'
        . '<div class="cm-actions"><a class="ctl-btn ghost" href="images/control-manual/control-app-manual.pdf" download="WorshipJorja-Control-App-manual.pdf">Download the manual (PDF) 📄</a>' . $cta . '</div><p class="ctl-priv">🔒 Private &amp; secure. No location is taken and everything stays secure unless you pay for the Control App.</p></section>';
    return $h;
}

$flash = $_SESSION['ctl_flash'] ?? null;
unset($_SESSION['ctl_flash']);
$csrf = csrf_field();
$pend = $toy ? control_pending_proof($mid, 'enrol') : null;
$P = $S['prices'];
$fmt = static fn(float $v): string => price_label($v);

// Data for the toy file
$tasks = $checkins = $ledger = $locs = $events = $proofsPend = [];
$owed = 0.0; $selfie = null; $device = []; $unconfirmed = null;
if ($active) {
    $pdo = db();
    $q = $pdo->prepare("SELECT * FROM control_tasks WHERE member_id = ? AND (status IN ('open','submitted','rejected') OR reviewed_at > (UTC_TIMESTAMP() - INTERVAL 3 DAY)) ORDER BY FIELD(status,'open','rejected','submitted','approved'), due_at LIMIT 30"); $q->execute([$mid]); $tasks = $q->fetchAll();
    $q = $pdo->prepare('SELECT * FROM control_checkins WHERE member_id = ? AND answered_at IS NULL ORDER BY due_at LIMIT 20'); $q->execute([$mid]); $checkins = $q->fetchAll();
    $q = $pdo->prepare('SELECT * FROM control_ledger WHERE member_id = ? ORDER BY id DESC LIMIT 15'); $q->execute([$mid]); $ledger = $q->fetchAll();
    $q = $pdo->prepare('SELECT created_at FROM control_locations WHERE member_id = ? ORDER BY id DESC LIMIT 1'); $q->execute([$mid]); $lastLoc = $q->fetchColumn();
    $q = $pdo->prepare("SELECT created_at FROM control_media WHERE member_id = ? AND kind = 'selfie' ORDER BY id DESC LIMIT 1"); $q->execute([$mid]); $selfie = $q->fetchColumn() ?: null;
    $q = $pdo->prepare("SELECT kind, addon_key, amount_gbp, created_at FROM control_proofs WHERE member_id = ? AND status = 'pending' ORDER BY id DESC"); $q->execute([$mid]); $proofsPend = $q->fetchAll();
    $owed = control_owed($mid);
    $device = json_decode((string)($toy['device_json'] ?? ''), true) ?: [];
    $unconfirmed = control_unconfirmed_lockdown($mid);
}
$ritTop = $ritBlock = '';
if ($active && $unlocked && !$lock) { try { [$ritTop, $ritBlock] = rit_member_html($mid, $csrf); } catch (Throwable $ex) { error_log('rituals: ' . $ex->getMessage()); $ritTop = $ritBlock = ''; } }
$paidUntil = ctl_ts($toy['paid_until'] ?? null);
$overdue = $active && $paidUntil < time();
$buyDl = ctl_ts($toy['buyout_deadline'] ?? null);
$handle = (string)($toy['handle'] ?? ($m['display_name'] ?? ''));
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<link rel="manifest" href="/control.webmanifest"><meta name="theme-color" content="#ff2f92"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black"><meta name="apple-mobile-web-app-title" content="WorshipJorja"><link rel="apple-touch-icon" href="/images/app/apple-touch-icon.png">
<title>Control App • WORSHIP JORJA</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,800;1,600&family=Inter:wght@400;500;700&display=swap">
<link rel="stylesheet" href="css/control.css?v=5">
</head><body class="ctl<?= $lock ? ' is-locked' : '' ?>"><div id="top"></div>
<?php if ($testAs) { echo control_test_bar_html(); } ?>
<div class="ctl-bg" aria-hidden="true"></div>
<header class="ctl-top"><a href="index.html" class="ctl-brand">WORSHIP JORJA</a><span class="ctl-tag">CONTROL&nbsp;APP</span><a href="account.php" class="ctl-acct">My account</a></header>
<main class="ctl-phone">
<?= $ritBlock ?>
<?php if ($flash): ?><div class="ctl-flash <?= $flash[0] ? 'ok' : 'bad' ?>" role="status"><?= e((string)$flash[1]) ?></div><?php endif; ?>

<?php if ($lock): /* ===================== FULL-SCREEN LOCKDOWN ===================== */ ?>
<section class="ctl-lock" aria-live="polite">
  <div class="ctl-lock-ic">🔒</div>
  <h1>LOCKED DOWN</h1>
  <p class="ctl-lock-sub">Phone down. Hands where I can see them.</p>
  <div class="ctl-count big" data-end="<?= ctl_ts($lock['ends_at']) * 1000 ?>">--:--:--</div>
  <p class="ctl-dim">Ends <?= e(ctl_uk($lock['ends_at'])) ?> (UK time)</p>
  <?php if ((string)$lock['reason'] !== ''): ?><p class="ctl-reason">“<?= e((string)$lock['reason']) ?>”</p><?php endif; ?>
  <p class="ctl-lock-rule">No scrolling, no porn, no excuses. When it ends, come back and tap “I obeyed” within <?= (int)ctl_cfg_file()['lock_grace_h'] ?> hours or it counts as missed.</p>
  <form method="post" onsubmit="return confirm('Confess you broke lockdown? I will punish you.');"><?= $csrf ?><input type="hidden" name="action" value="lock_break"><button class="ctl-btn ghost" type="submit">I broke it… (confess)</button></form>
</section>

<?php elseif ($active && empty($toy['pin_hash'])): /* ===================== SET PIN ===================== */ ?>
<section class="ctl-pin">
  <div class="ctl-heart">♡</div><h1 class="ctl-title">Worship Jorja</h1><p class="ctl-kicker">we both know what happens next</p>
  <h2>You're mine now. 🎀</h2><p class="ctl-dim">Pick a 4-digit PIN for your toy file.</p>
  <form method="post" class="ctl-pinform"><?= $csrf ?><input type="hidden" name="action" value="set_pin">
    <input class="ctl-pininput" name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="off" required placeholder="••••" aria-label="New PIN">
    <button class="ctl-btn" type="submit">SET PIN ♡</button></form>
</section>

<?php elseif ($active && !$unlocked): /* ===================== PIN SCREEN ===================== */ ?>
<section class="ctl-pin">
  <div class="ctl-heart">♡</div><h1 class="ctl-title">Worship Jorja</h1><p class="ctl-kicker">we both know what happens next</p>
  <h2>Welcome to your ruin 🎀</h2><p class="ctl-dim">Please enter your 4-digit PIN</p>
  <form method="post" class="ctl-pinform" id="pinForm"><?= $csrf ?><input type="hidden" name="action" value="unlock">
    <input type="hidden" name="pin" id="pinVal"><div class="ctl-dots" id="pinDots"><i></i><i></i><i></i><i></i></div>
    <div class="ctl-keypad" id="keypad"><?php foreach ([1,2,3,4,5,6,7,8,9] as $k): ?><button type="button" data-k="<?= $k ?>"><?= $k ?></button><?php endforeach; ?><button type="button" data-k="del" aria-label="Delete">⌫</button><button type="button" data-k="0">0</button><button type="button" data-k="clr">C</button></div>
    <button class="ctl-btn" type="submit">CONTINUE ♡</button></form>
  <p class="ctl-dim small">Forgot it? Message me and beg for a reset.</p>
</section>

<?php elseif ($active): /* ===================== TOY FILE ===================== */ ?>
<section class="ctl-hero">
  <p class="ctl-kicker">toy file · WJ-<?= str_pad((string)$mid, 5, '0', STR_PAD_LEFT) ?></p>
  <h1 class="ctl-title">Well, well, well… <?= e($handle) ?></h1>
  <p class="ctl-dim">You'll love what I do to you.</p>
  <div class="ctl-stats">
    <div class="<?= $overdue ? 'hot' : '' ?>"><b><?= $overdue ? 'OVERDUE' : e(ctl_uk($toy['paid_until'], 'D j M')) ?></b><span><?= $overdue ? 'weekly fee, ' . e(ctl_ago(time() - $paidUntil)) . ' late' : 'paid until' ?></span></div>
    <div class="<?= $owed > 0 ? 'hot' : '' ?>"><b><?= e($fmt(max(0, $owed))) ?></b><span>tribute owed</span></div>
    <div><b><?= count(array_filter($tasks, static fn($t) => $t['status'] === 'open')) ?></b><span>open tasks</span></div>
  </div>
  <?php if (ctl_ts($toy['kidslox_until']) > time()): ?><p class="ctl-pill">📱 Kidslox control active until <?= e(ctl_uk($toy['kidslox_until'], 'D j M')) ?></p><?php endif; ?>
</section>

<div class="wj-notif-wrap"><?= push_optin_html('control', true) ?></div>

<?php if ($unconfirmed && ctl_ts($unconfirmed['ends_at']) + (int)ctl_cfg_file()['lock_grace_h'] * 3600 > time()): ?>
<section class="ctl-card glow"><h2>Lockdown's over 🔓</h2><p>Did you obey? Confirm within the window or it counts as missed.</p>
  <div class="ctl-count" data-end="<?= (ctl_ts($unconfirmed['ends_at']) + (int)ctl_cfg_file()['lock_grace_h'] * 3600) * 1000 ?>">--:--:--</div>
  <div class="ctl-row"><form method="post"><?= $csrf ?><input type="hidden" name="action" value="lock_obey"><button class="ctl-btn" type="submit">I obeyed 🎀</button></form>
  <form method="post"><?= $csrf ?><input type="hidden" name="action" value="lock_break"><button class="ctl-btn ghost" type="submit">I broke it</button></form></div></section>
<?php endif; ?>

<?= $ritTop ?>

<?php if ($checkins): ?><section class="ctl-card glow"><h2>Check in. Now. ⏰</h2>
<?php foreach ($checkins as $c): $late = ctl_ts($c['due_at']) < time(); ?>
  <form method="post" enctype="multipart/form-data" class="ctl-item<?= $late ? ' late' : '' ?>"><?= $csrf ?><input type="hidden" name="action" value="checkin"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
    <p class="ctl-q">“<?= e((string)$c['prompt']) ?>”</p>
    <p class="ctl-dim"><?= $late ? '<b class="ctl-late">LATE by ' . e(ctl_ago(time() - ctl_ts($c['due_at']))) . '</b>' : 'Due in <span class="ctl-count inline" data-end="' . ctl_ts($c['due_at']) * 1000 . '">--</span>' ?><?= $c['needs_location'] ? ' · 📍 location required' : '' ?></p>
    <textarea name="response" maxlength="1000" rows="2" placeholder="Answer me…"></textarea>
    <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="acc">
    <div class="ctl-row"><button type="button" class="ctl-btn ghost js-geo">📍 Check in my location</button><label class="ctl-file">📸 Photo (optional)<input type="file" name="photo" accept="image/*"></label></div>
    <p class="ctl-geo-status ctl-dim"></p>
    <button class="ctl-btn" type="submit">SEND CHECK-IN</button></form>
<?php endforeach; ?></section><?php endif; ?>

<section class="ctl-card"><?= push_optin_html('control') ?></section>

<section class="ctl-card"><h2>Tasks 📋</h2>
<?php if (!$tasks): ?><p class="ctl-dim">No tasks yet. Enjoy it while it lasts.</p><?php endif; ?>
<?php foreach ($tasks as $t): $late = $t['status'] === 'open' && ctl_ts($t['due_at']) < time(); ?>
  <div class="ctl-item<?= $late ? ' late' : '' ?>">
    <p class="ctl-q"><?= e((string)$t['title']) ?> <span class="ctl-st st-<?= e((string)$t['status']) ?>"><?= e(['open' => 'to do', 'submitted' => 'pending review', 'approved' => 'approved ✓', 'rejected' => 'rejected, redo it'][$t['status']] ?? (string)$t['status']) ?></span></p>
    <?php if ((string)$t['details'] !== ''): ?><p class="ctl-dim"><?= nl2br(e((string)$t['details'])) ?></p><?php endif; ?>
    <p class="ctl-dim"><?= $late ? '<b class="ctl-late">OVERDUE by ' . e(ctl_ago(time() - ctl_ts($t['due_at']))) . '</b>' : 'Deadline ' . e(ctl_uk($t['due_at'])) . ($t['status'] === 'open' ? ' · <span class="ctl-count inline" data-end="' . ctl_ts($t['due_at']) * 1000 . '">--</span>' : '') ?><?= $t['needs_photo'] ? ' · 📸 photo proof' : '' ?></p>
    <?php if (in_array($t['status'], ['open', 'rejected'], true)): ?>
    <form method="post" enctype="multipart/form-data"><?= $csrf ?><input type="hidden" name="action" value="task"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
      <textarea name="response" maxlength="1000" rows="2" placeholder="Tell me how it went…"></textarea>
      <label class="ctl-file">📸 Proof photo<?= $t['needs_photo'] ? ' (required)' : '' ?><input type="file" name="photo" accept="image/*"<?= $t['needs_photo'] ? ' required' : '' ?>></label>
      <button class="ctl-btn" type="submit">SUBMIT PROOF</button></form>
    <?php endif; ?>
  </div>
<?php endforeach; ?></section>

<section class="ctl-card"><h2>Where are you? 📍</h2>
  <p class="ctl-dim">You send it, when you're told. One tap, one location. Nothing tracks you in the background.<?= !empty($lastLoc) ? ' Last sent ' . e(ctl_uk((string)$lastLoc)) . '.' : '' ?></p>
  <form method="post"><?= $csrf ?><input type="hidden" name="action" value="location"><input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="acc">
    <input type="text" name="note" maxlength="200" placeholder="Where & what are you doing? (optional)">
    <button type="button" class="ctl-btn js-geo" data-submit="1">📍 CHECK IN</button><p class="ctl-geo-status ctl-dim"></p></form>
</section>

<section class="ctl-card"><h2>Your file 🗂️</h2>
  <form method="post" enctype="multipart/form-data" class="ctl-item"><?= $csrf ?><input type="hidden" name="action" value="selfie">
    <p class="ctl-q">Selfie <?= $selfie ? '<span class="ctl-st st-approved">on file · ' . e(ctl_uk((string)$selfie, 'j M')) . '</span>' : '<span class="ctl-st st-open">missing</span>' ?></p>
    <label class="ctl-file">🤳 Choose a selfie<input type="file" name="photo" accept="image/*" capture="user" required></label>
    <button class="ctl-btn ghost" type="submit">FILE SELFIE</button></form>
  <form method="post" class="ctl-item"><?= $csrf ?><input type="hidden" name="action" value="device">
    <p class="ctl-q">Device details</p>
    <div class="ctl-grid2">
      <input name="model" maxlength="60" placeholder="Phone model" value="<?= e((string)($device['model'] ?? '')) ?>">
      <input name="os" maxlength="40" placeholder="iOS / Android version" value="<?= e((string)($device['os'] ?? '')) ?>">
      <input name="network" maxlength="40" placeholder="Network (EE, O2…)" value="<?= e((string)($device['network'] ?? '')) ?>">
      <input name="screen_time" maxlength="40" placeholder="Daily screen time" value="<?= e((string)($device['screen_time'] ?? '')) ?>">
    </div>
    <input name="apps" maxlength="300" placeholder="Apps you waste my time on" value="<?= e((string)($device['apps'] ?? '')) ?>">
    <input name="notes" maxlength="300" placeholder="Anything else I should know" value="<?= e((string)($device['notes'] ?? '')) ?>">
    <button class="ctl-btn ghost" type="submit">SAVE DEVICE</button></form>
</section>

<section class="ctl-card"><h2>Ledger 💸</h2>
  <div class="ctl-ledger-total<?= $owed > 0 ? ' hot' : '' ?>"><span>Tribute owed</span><b><?= e($fmt(max(0, $owed))) ?></b></div>
  <?php if ($ledger): ?><ul class="ctl-ledger"><?php foreach ($ledger as $l): ?><li><span><?= e((string)$l['note']) ?><small><?= e(ctl_uk($l['created_at'], 'j M')) ?></small></span><b class="<?= (float)$l['amount_gbp'] > 0 ? 'neg' : 'pos' ?>"><?= (float)$l['amount_gbp'] > 0 ? '+' : '−' ?><?= e($fmt(abs((float)$l['amount_gbp']))) ?></b></li><?php endforeach; ?></ul><?php endif; ?>
  <div class="ctl-fee<?= $overdue ? ' hot' : '' ?>"><p class="ctl-q">Weekly control fee · <?= e($fmt((float)$P['weekly'])) ?></p>
    <p class="ctl-dim"><?= $overdue ? '<b class="ctl-late">OVERDUE by ' . e(ctl_ago(time() - $paidUntil)) . '.</b> Pay up.' : 'Next due ' . e(ctl_uk($toy['paid_until'])) . ' · <span class="ctl-count inline" data-end="' . $paidUntil * 1000 . '">--</span>' ?></p>
    <a class="ctl-btn" href="<?= e(ctl_link('weekly')) ?>" target="_blank" rel="noopener">PAY <?= e($fmt((float)$P['weekly'])) ?> ON THRONE</a></div>
  <?php if ($owed > 0): ?><a class="ctl-btn ghost" href="<?= e(ctl_link('addons')) ?>" target="_blank" rel="noopener">PAY OFF WHAT YOU OWE</a><?php endif; ?>
</section>

<section class="ctl-card buyout"><h2>Your freedom 🗝️</h2>
  <p class="ctl-dim">Price of getting out: <b class="ctl-gold"><?= e($fmt((float)($toy['buyout_amount'] ?? $P['buyout']))) ?></b></p>
  <?php if ($buyDl > time()): ?><p class="ctl-dim">Buyout window closes in</p><div class="ctl-count" data-end="<?= $buyDl * 1000 ?>">--:--:--</div><p class="ctl-dim small">After that, I decide whether the price goes up.</p><?php elseif ($buyDl): ?><p class="ctl-late">Your window closed. Beg.</p><?php endif; ?>
  <a class="ctl-btn gold" href="<?= e(ctl_link('buyout')) ?>" target="_blank" rel="noopener">BUY MY FREEDOM · <?= e($fmt((float)($toy['buyout_amount'] ?? $P['buyout']))) ?></a>
</section>

<section class="ctl-card"><h2>Add-ons 🎀</h2>
  <div class="ctl-addons"><?php foreach (ctl_addons() as $k => $a): ?>
    <a class="ctl-addon" href="<?= e(ctl_link('addons')) ?>" target="_blank" rel="noopener"><span class="em"><?= e((string)$a['emoji']) ?></span><b><?= e((string)$a['label']) ?></b><small><?= e((string)($a['blurb'] ?? '')) ?></small><span class="pr"><?= e($fmt((float)$a['price'])) ?><?= $k === 'kidslox' ? '/wk' : '' ?></span></a>
  <?php endforeach; ?></div>
</section>

<section class="ctl-card" id="proof"><h2>Upload payment proof 🧾</h2>
  <?php if ($proofsPend): ?><ul class="ctl-pend"><?php foreach ($proofsPend as $pp): ?><li>⏳ <?= e(CTL_PROOF_KINDS[$pp['kind']] ?? $pp['kind']) ?><?= $pp['addon_key'] ? ' · ' . e((string)(ctl_addons()[$pp['addon_key']]['label'] ?? $pp['addon_key'])) : '' ?> · <?= e($fmt((float)$pp['amount_gbp'])) ?> <small>pending</small></li><?php endforeach; ?></ul><?php endif; ?>
  <form method="post" enctype="multipart/form-data"><?= $csrf ?><input type="hidden" name="action" value="proof">
    <div class="ctl-grid2"><select name="kind" id="pKind" required><option value="weekly">Weekly fee (<?= e($fmt((float)$P['weekly'])) ?>)</option><option value="buyout">Buyout (<?= e($fmt((float)($toy['buyout_amount'] ?? $P['buyout']))) ?>)</option><option value="addon">Add-on</option><option value="owed">Paying off what I owe</option></select>
    <select name="addon" id="pAddon"><?php foreach (ctl_addons() as $k => $a): ?><option value="<?= e($k) ?>"><?= e($a['emoji'] . ' ' . $a['label'] . ' (' . $fmt((float)$a['price']) . ')') ?></option><?php endforeach; ?></select></div>
    <div class="ctl-grid2"><input name="amount" inputmode="decimal" maxlength="9" placeholder="Amount £" required><input name="note" maxlength="200" placeholder="Throne order / date"></div>
    <label class="ctl-file">🧾 Screenshot of your payment<input type="file" name="photo" accept="image/*" required></label>
    <button class="ctl-btn" type="submit">SEND PROOF</button></form>
</section>

<?php elseif ($status === 'pending'): /* ===================== PENDING ===================== */ ?>
<section class="ctl-pin">
  <div class="ctl-heart">♡</div><h1 class="ctl-title">Just a moment…</h1><p class="ctl-kicker">mommy is getting things ready ♡</p>
  <div class="ctl-spin" aria-hidden="true"></div>
  <p class="ctl-dim">Your enrolment proof<?= $pend ? ' (' . e($fmt((float)$pend['amount_gbp'])) . ', sent ' . e(ctl_uk($pend['created_at'])) . ')' : '' ?> is waiting for me. I check every one by hand. Don't chase me.</p>
  <?php if (!$pend): ?><p class="ctl-late">Your last proof was rejected. Message me.</p><?php endif; ?>
  <a class="ctl-btn ghost" href="messages.php">Message Jorja 💌</a>
</section>

<?php elseif ($status === 'withdrawn'): ?>
<section class="ctl-pin"><div class="ctl-heart">♡</div><h1 class="ctl-title">Control ended</h1><p class="ctl-dim">You walked away. Your file is queued for deletion and will be gone within <?= (int)ctl_cfg_file()['withdraw_auto_days'] ?> days at most. You can enrol again once it's gone.</p></section>

<?php else: /* ===================== SALES PITCH (not enrolled / released) ===================== */ ?>
<div class="ctl-splash" id="splash"><div class="ctl-pin">
  <div class="ctl-heart">♡</div><h1 class="ctl-title">Worship Jorja</h1><p class="ctl-kicker">we both know what happens next</p>
  <h2>Welcome to your ruin 🎀</h2><p class="ctl-dim">Please enter your 4-digit PIN</p>
  <div class="ctl-dots" id="splashDots"><i></i><i></i><i></i><i></i></div>
  <div class="ctl-keypad" id="splashPad"><?php foreach ([1,2,3,4,5,6,7,8,9] as $k): ?><button type="button" data-k="<?= $k ?>"><?= $k ?></button><?php endforeach; ?><button type="button" data-k="del">⌫</button><button type="button" data-k="0">0</button><button type="button" data-k="clr">C</button></div>
  <p class="ctl-dim small">made with love, coded by Jorja ♡ (any 4 digits… for now)</p>
</div></div>
<?php if ($status === 'released'): ?><div class="ctl-flash ok">You bought your freedom once. Crawling back? Course you are.</div><?php endif; ?>
<section class="ctl-hero">
  <p class="ctl-kicker">techdomme · control app</p>
  <h1 class="ctl-title">Hand me your phone, toy.</h1>
  <p class="ctl-lede">Your screen time, your whereabouts, your little habits. All of it in a file with my name on it. You'll check in when I say, lock down when I say, and pay to get out. Scouse princess in your pocket, 24/7. Don't pretend you're not already hard thinking about it.</p>
</section>
<section class="ctl-card">
  <h2>What I get 💗</h2>
  <ul class="ctl-list">
    <li>📋 <b>Tasks</b> with deadlines and photo proof. Miss one and I know.</li>
    <li>🔒 <b>Lockdowns</b>. Your app goes black with a countdown. You wait it out.</li>
    <li>⏰ <b>Check-ins</b> whenever I fancy. Answer fast.</li>
    <li>📍 <b>Location check-ins</b> you send me yourself, on command.</li>
    <li>🤳 <b>Your file</b>: selfie, device, habits. Filed and owned.</li>
    <li>💸 <b>Ledger</b>. Every fine, every debt, counting up.</li>
    <li>🗝️ <b>Buyout</b>. The only way out costs money.</li>
  </ul>
</section>
<section class="ctl-card prices">
  <h2>The damage</h2>
  <div class="ctl-price main"><span>Enrolment<small>covers your first week</small></span><b><?= e($fmt((float)$P['enrol'])) ?></b></div>
  <div class="ctl-price"><span>Ongoing control<small>every week after</small></span><b><?= e($fmt((float)$P['weekly'])) ?>/wk</b></div>
  <div class="ctl-price"><span>Buyout<small>your freedom back</small></span><b><?= e($fmt((float)$P['buyout'])) ?></b></div>
  <p class="ctl-q" style="margin-top:14px">Add-ons</p>
  <?php foreach (ctl_addons() as $k => $a): ?><div class="ctl-price sm"><span><?= e($a['emoji'] . ' ' . $a['label']) ?></span><b><?= e($fmt((float)$a['price'])) ?><?= $k === 'kidslox' ? '/wk' : '' ?></b></div><?php endforeach; ?>
</section>
<?= ctl_manual_html() ?>
<section class="ctl-card glow" id="enrol">
  <h2>Enrol 🎀</h2>
  <ol class="ctl-steps"><li>Send <?= e($fmt((float)$P['enrol'])) ?> on Throne.</li><li>Upload the screenshot below.</li><li>I check it by hand. Approved = you're mine.</li></ol>
  <a class="ctl-btn gold" href="<?= e(ctl_link('enrol')) ?>" target="_blank" rel="noopener">SEND <?= e($fmt((float)$P['enrol'])) ?> ON THRONE 🎁</a>
  <form method="post" enctype="multipart/form-data" class="ctl-enrol"><?= $csrf ?><input type="hidden" name="action" value="enrol">
    <input name="handle" maxlength="60" required placeholder="Your X @handle or sub name" value="<?= e((string)($m['display_name'] ?? '')) ?>">
    <div class="ctl-grid2"><input name="amount" inputmode="decimal" maxlength="9" required value="<?= e((string)(int)$P['enrol']) ?>" aria-label="Amount sent (£)"><input name="note" maxlength="200" placeholder="Throne order / date"></div>
    <label class="ctl-file">🧾 Throne screenshot<input type="file" name="photo" accept="image/*" required></label>
    <label class="ctl-fine-check"><input type="checkbox" name="consent" value="1" required><span>I'm 18+. This is consensual BM/control roleplay. I enrol myself, choose what I share, and can withdraw at any time. Nothing is shared outside this arrangement; my data is deleted when I leave.</span></label>
    <button class="ctl-btn" type="submit">SUBMIT PROOF ♡</button>
  </form>
</section>
<?php endif; ?>

<footer class="ctl-small">
  <p>18+ only · consensual roleplay · you choose what you share · nothing runs in the background · nothing leaves this arrangement · <a href="privacy.html">privacy</a></p>
  <p class="ctl-how-link"><a href="control.php?guide=1">How it works 🎀</a></p>
  <?php if ($toy && in_array($status, ['active', 'pending'], true)): ?>
  <details class="ctl-end"><summary>end control</summary>
    <form method="post"><?= $csrf ?><input type="hidden" name="action" value="withdraw">
      <label><input type="checkbox" name="confirm" value="1" required> End control and delete my file (photos, locations, device details, history).</label>
      <button type="submit">end it</button></form></details>
  <?php endif; ?>
</footer>
</main>
<script src="js/control.js?v=1" defer></script>
<script src="js/rituals.js?v=1" defer></script>
<?php if ($lock || ($active && $unlocked)): ?><script src="js/inbox.js?v=1" defer data-csrf="<?= e(csrf_token()) ?>"></script><?php endif; ?>
</body></html>
