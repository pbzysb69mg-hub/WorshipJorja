<?php
// Owner: Control App. Missed alerts, pending proofs, a folder per toy (?toy=ID), quick actions and price/link settings.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';
require __DIR__ . '/../private/control_admin.php';
require_once __DIR__ . '/../private/control_test.php';
control_test_schema();

$admin = admin_boot(false);
control_schema();
push_schema();
$pdo = db();
$csrf = (string)$admin['csrf'];

function ca_back(string $msg, bool $ok, int $toy = 0, string $ret = ''): never {
    $_SESSION['ca_flash'] = [$ok, $msg];
    $url = $ret === 'home' ? 'index.php' : ('control.php' . ($toy > 0 ? '?toy=' . $toy : ''));
    header('Location: ' . $url);
    exit;
}

/** Push to one toy for an action Ellie just took herself. Silent if they're not subscribed. */
function ca_push(int $mid, string $kind, string $a = '', string $b = ''): string {
    $m = [
        'lockdown' => ['Lockdown 🔒', $a !== '' ? $a : 'You’re locked down. Phone down, hands where I can see them.', 'high'],
        'checkin' => ['Check in NOW 📍', $a !== '' ? $a : 'Phone out. Check in. Don’t make me ask twice.', 'high'],
        'task' => ['New task 📋', $a !== '' ? $a : 'It’s in your toy file. The deadline’s ticking.', 'normal'],
        'approved' => ['Approved 🎀', $a !== '' ? $a : 'Good toy. I checked it and I’m satisfied. For now.', 'normal'],
        'rejected' => ['Rejected ❌', $a !== '' ? $a : 'I looked at it and no. Try again, and don’t waste my time.', 'normal'],
        'punish' => ['Punished 😈', $a !== '' ? $a : 'You earned this. Go and look at your file.', 'high'],
    ][$kind] ?? null;
    return $m ? push_notify_member($mid, $m[0], $m[1], '/control.php', $m[2]) : '';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $mid = (int)($_POST['member'] ?? 0);
    $ret = (string)($_POST['return'] ?? '');
    $stay = (string)($_POST['stay'] ?? '') === '1' ? $mid : 0;
    if (!admin_csrf_ok()) { ca_back('Session expired, please try again.', false, $stay, $ret); }
    try {
        $toy = $mid > 0 ? control_toy($mid) : null;
        $need = static function () use ($toy, $stay, $ret) { if (!$toy) { ca_back('That toy no longer exists.', false, 0, $ret); } };
        switch ($act) {
            case 'test_create':
                $id = control_test_create();
                ca_back('Test toy ready (not enrolled). Tap "View as test toy" to go through the enrolment as them.', true, 0);
            case 'test_skip':
                if (!control_test_member()) { ca_back('Create the test toy first.', false, 0); }
                control_test_skip_approve();
                ca_back('Test toy skipped to approved. View as test toy to set a PIN.', true, 0);
            case 'test_view':
                if (!control_test_start((string)($admin['via'] ?? 'password'))) { ca_back('Create the test toy first.', false, 0); }
                header('Location: ../control.php');
                exit;
            case 'test_reset':
                control_test_stop();
                ca_back(control_test_reset() ? 'Test toy reset: all its Control data and notification subscriptions are wiped. It is not enrolled.' : 'There is no test toy.', true, 0);
            case 'test_delete':
                ca_back(control_test_delete() ? 'Test toy deleted.' : 'There is no test toy.', true, 0);
            case 'owner_push_subscribe':
                header('Content-Type: application/json');
                $ep = trim((string)($_POST['endpoint'] ?? '')); $p256 = (string)($_POST['p256dh'] ?? ''); $auth = (string)($_POST['auth'] ?? '');
                $pk = push_unb64u($p256); $ak = push_unb64u($auth);
                if (!push_enabled()) { echo json_encode(['ok' => false, 'error' => 'Push keys are not installed.']); exit; }
                if (!push_endpoint_ok($ep) || strlen($pk) !== 65 || $pk[0] !== "\x04" || strlen($ak) < 8 || strlen($ak) > 32) { echo json_encode(['ok' => false, 'error' => 'Bad subscription.']); exit; }
                push_save_subscription(push_owner_id(), $ep, $p256, $auth, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
                $res = push_send_to(push_owner_ids(), 'Mistress is in your phone 🔔', 'Test successful, toy. If you can read this, I can reach you whenever I want. 😈', '/admin/control.php', 'owner-test');
                echo json_encode(['ok' => true, 'sent' => $res['ok'], 'failed' => $res['fail'], 'removed' => $res['removed']]);
                exit;
            case 'approve_proof':
                $pid = (int)($_POST['id'] ?? 0);
                $pq = $pdo->prepare('SELECT member_id, kind FROM control_proofs WHERE id = ?'); $pq->execute([$pid]); $prow = $pq->fetch();
                $msg = control_approve_proof($pid);
                if ($prow && str_contains($msg, 'approved') || $prow && str_contains($msg, 'Approved')) { $msg .= ca_push((int)$prow['member_id'], 'approved', 'Your ' . strtolower(CTL_PROOF_KINDS[$prow['kind']] ?? 'payment') . ' proof is approved. Good toy.'); }
                ca_back($msg, true, $stay, $ret);
            case 'reject_proof':
                $pid = (int)($_POST['id'] ?? 0);
                $pq = $pdo->prepare('SELECT member_id, kind FROM control_proofs WHERE id = ?'); $pq->execute([$pid]); $prow = $pq->fetch();
                $did = control_reject_proof($pid);
                ca_back($did ? 'Proof rejected.' . ($prow ? ca_push((int)$prow['member_id'], 'rejected', 'Your ' . strtolower(CTL_PROOF_KINDS[$prow['kind']] ?? 'payment') . ' proof was rejected. Send a proper one.') : '') : 'Already reviewed.', true, $stay, $ret);
            case 'task_review':
                $ok = ($_POST['verdict'] ?? '') === 'approve';
                $st = $pdo->prepare("UPDATE control_tasks SET status = ?, reviewed_at = ? WHERE id = ? AND status = 'submitted'");
                $st->execute([$ok ? 'approved' : 'rejected', now_utc(), (int)($_POST['id'] ?? 0)]);
                $tq = $pdo->prepare('SELECT member_id, title FROM control_tasks WHERE id = ?'); $tq->execute([(int)($_POST['id'] ?? 0)]); $trow = $tq->fetch();
                if ($trow) { $mid = (int)$trow['member_id']; control_event($mid, $ok ? 'task_approved' : 'task_rejected', '#' . (int)($_POST['id'] ?? 0)); }
                ca_back(($ok ? 'Task approved.' : 'Task rejected. They have to redo it.') . ($trow ? ca_push($mid, $ok ? 'approved' : 'rejected', $ok ? 'Task “' . $trow['title'] . '” approved. Good toy.' : 'Task “' . $trow['title'] . '” rejected. Do it again, properly.') : ''), true, $stay, $ret);
            case 'dismiss':
                control_dismiss_alert((string)($_POST['atype'] ?? ''), (int)($_POST['aid'] ?? 0));
                ca_back('Alert dismissed.', true, $stay, $ret);
            case 'punish':
                $need();
                [$kind, $val] = explode(':', (string)($_POST['punish'] ?? '') . ':');
                $val = (int)$val;
                if ($kind === 'lock' && $val >= 1 && $val <= 336) { control_add_lockdown($mid, $val, 'Punishment: ' . clean_text((string)($_POST['why'] ?? 'you missed something'), 200)); $msg = $val . 'h lockdown started.' . ca_push($mid, 'punish', 'You missed something. Punishment: ' . $val . 'h lockdown. Phone down.'); }
                elseif ($kind === 'fee' && $val >= 1 && $val <= 5000) { control_ledger_add($mid, $val, 'Fine: missed ' . ($_POST['atype'] ?? 'rule')); control_event($mid, 'fined', price_label($val)); $msg = price_label($val) . ' added to what they owe.' . ca_push($mid, 'punish', 'You missed something. Fine: ' . price_label($val) . ' added to what you owe.'); }
                else { ca_back('Pick a punishment.', false, $stay, $ret); }
                if (!empty($_POST['atype'])) { control_dismiss_alert((string)$_POST['atype'], (int)($_POST['aid'] ?? 0)); }
                ca_back($msg . ' Alert cleared.', true, $stay, $ret);
            case 'alert_checkin':
                $need();
                control_add_checkin($mid, 'Explain yourself. Now.', 60, false);
                if (!empty($_POST['atype'])) { control_dismiss_alert((string)$_POST['atype'], (int)($_POST['aid'] ?? 0)); }
                ca_back('Check-in sent (60 min deadline). Alert cleared.' . ca_push($mid, 'checkin', 'Explain yourself. Now. You have 60 minutes.'), true, $stay, $ret);
            case 'checkin':
                $need();
                $prompt = clean_text((string)($_POST['prompt'] ?? ''), 300);
                if ($prompt === '') { ca_back('Write the check-in prompt.', false, $mid); }
                control_add_checkin($mid, $prompt, max(5, min(10080, (int)($_POST['minutes'] ?? 60))), !empty($_POST['needs_location']));
                ca_back('Check-in sent.' . ca_push($mid, 'checkin', $prompt), true, $mid);
            case 'task':
                $need();
                $title = clean_text((string)($_POST['title'] ?? ''), 120);
                if ($title === '') { ca_back('Give the task a title.', false, $mid); }
                $details = trim(mb_substr(strip_tags((string)($_POST['details'] ?? '')), 0, 1000));
                control_add_task($mid, $title, $details, max(1, min(720, (int)($_POST['hours'] ?? 24))), !empty($_POST['needs_photo']));
                ca_back('Task assigned.' . ca_push($mid, 'task', $title . ' · due in ' . max(1, min(720, (int)($_POST['hours'] ?? 24))) . 'h'), true, $mid);
            case 'lockdown':
                $need();
                control_add_lockdown($mid, max(1, min(336, (int)($_POST['hours'] ?? 12))), clean_text((string)($_POST['reason'] ?? ''), 300), max(0, min(168, (int)($_POST['start_in'] ?? 0))));
                ca_back('Lockdown set.' . ca_push($mid, 'lockdown', ((int)($_POST['start_in'] ?? 0) > 0 ? 'Lockdown starts in ' . (int)$_POST['start_in'] . 'h' : 'Lockdown starts NOW') . ' for ' . max(1, min(336, (int)($_POST['hours'] ?? 12))) . 'h. Phone down, toy.'), true, $mid);
            case 'end_lockdown':
                $pdo->prepare('UPDATE control_lockdowns SET ended_early_at = ? WHERE id = ? AND member_id = ?')->execute([now_utc(), (int)($_POST['id'] ?? 0), $mid]);
                control_event($mid, 'lockdown_ended', 'Ended early by Jorja');
                ca_back('Lockdown ended.', true, $mid);
            case 'fee_paid': $need(); control_extend_week($mid); ca_back('Marked paid: +1 week.', true, $mid);
            case 'ledger':
                $need();
                $amt = (float)str_replace([',', '£'], '', (string)($_POST['amount'] ?? '0'));
                if ($amt == 0.0 || abs($amt) > 100000) { ca_back('Enter an amount (negative = paid off).', false, $mid); }
                control_ledger_add($mid, $amt, clean_text((string)($_POST['note'] ?? ''), 200) ?: ($amt > 0 ? 'Added by Jorja' : 'Paid off'));
                ca_back('Ledger updated.', true, $mid);
            case 'buyout':
                $need();
                $amt = (float)str_replace([',', '£'], '', (string)($_POST['amount'] ?? '0'));
                $days = (int)($_POST['days'] ?? 0);
                $pdo->prepare('UPDATE control_toys SET buyout_amount = ?, buyout_deadline = ? WHERE member_id = ?')->execute([number_format(max(1, $amt), 2, '.', ''), $days > 0 ? ctl_plus($days * 86400) : null, $mid]);
                control_event($mid, 'buyout_set', price_label(max(1, $amt)) . ($days > 0 ? ', ' . $days . ' days' : ''));
                ca_back('Buyout updated.', true, $mid);
            case 'release': $need(); control_release($mid); ca_back('Released. Their file is wiped; they bought their freedom.', true, 0);
            case 'notes':
                $need();
                $pdo->prepare('UPDATE control_toys SET notes = ? WHERE member_id = ?')->execute([mb_substr((string)($_POST['notes'] ?? ''), 0, 5000), $mid]);
                ca_back('Notes saved.', true, $mid);
            case 'reset_pin': $need(); $pdo->prepare('UPDATE control_toys SET pin_hash = NULL WHERE member_id = ?')->execute([$mid]); control_event($mid, 'pin_reset', ''); ca_back('PIN reset. They pick a new one next visit.', true, $mid);
            case 'activate':   // manual override, e.g. paid outside Throne
                $need();
                $pdo->prepare("UPDATE control_toys SET status = 'active', enrolled_at = COALESCE(enrolled_at, ?), paid_until = COALESCE(paid_until, ?), buyout_amount = COALESCE(buyout_amount, ?), buyout_deadline = COALESCE(buyout_deadline, ?) WHERE member_id = ?")
                    ->execute([now_utc(), ctl_plus(7 * 86400), number_format(ctl_price('buyout'), 2, '.', ''), ctl_plus((int)ctl_cfg_file()['buyout_days'] * 86400), $mid]);
                control_event($mid, 'enrolled', 'Activated manually');
                ca_back('Toy activated.', true, $mid);
            case 'delete_media':
                $pdo->prepare('DELETE FROM control_media WHERE id = ? AND member_id = ?')->execute([(int)($_POST['id'] ?? 0), $mid]);
                ca_back('Photo deleted.', true, $mid);
            case 'process_withdraw':
            case 'delete_toy':
                control_delete_for_member($mid);
                ca_back($act === 'process_withdraw' ? 'Withdrawal processed. Their Control data is deleted.' : 'Toy file deleted.', true, 0);
            case 'push_send':
                $title = clean_text((string)($_POST['title'] ?? ''), 80); $body = clean_text((string)($_POST['message'] ?? ''), 200); $url = (string)($_POST['url'] ?? '');
                $aud = (string)($_POST['audience'] ?? 'toy');
                if ($title === '' || $body === '') { ca_back('Write a title and a message first.', false, $aud === 'toy' ? $mid : 0); }
                if (!push_enabled()) { ca_back('Push keys are not installed on the server.', false, 0); }
                if ($aud === 'toy') { $need(); $res = push_send_to([$mid], $title, $body, $url, 'toy', 'normal', $mid); $back = $mid; }
                elseif ($aud === 'active') { $ids = $pdo->query("SELECT member_id FROM control_toys WHERE status = 'active' AND member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchAll(PDO::FETCH_COLUMN); $res = push_send_to(array_map('intval', $ids), $title, $body, $url, 'active', 'normal'); $back = 0; }
                elseif ($aud === 'members') { if (($_POST['confirm_all'] ?? '') !== '1') { ca_back('Tick the box to confirm sending to ALL subscribed members.', false, 0); } $res = push_send_to(null, $title, $body, $url, 'members', 'normal'); $back = 0; }
                elseif ($aud === 'me') { $res = push_send_to(push_owner_ids(), $title, $body, $url, 'me', 'normal'); $back = 0; }
                else { ca_back('Pick who to send to.', false, 0); }
                $_SESSION['ca_push'] = $res;
                ca_back('Notification sent: ' . $res['ok'] . ' delivered, ' . $res['fail'] . ' failed' . ($res['removed'] ? ', ' . $res['removed'] . ' dead subscription(s) removed' : '') . ' (' . $res['devices'] . ' device' . ($res['devices'] === 1 ? '' : 's') . ').', $res['devices'] === 0 || $res['ok'] > 0 || $res['fail'] === 0, $back);
            case 'settings':
                $prices = [];
                foreach (['enrol', 'weekly', 'buyout'] as $k) { $v = (float)str_replace([',', '£'], '', (string)($_POST['price_' . $k] ?? '')); if ($v >= 1 && $v <= 100000) { $prices[$k] = $v; } }
                $links = []; $bad = [];
                foreach (['enrol', 'weekly', 'buyout', 'addons'] as $k) { $u = trim((string)($_POST['link_' . $k] ?? '')); if ($u === '' || ctl_valid_link($u)) { $links[$k] = $u; } else { $bad[] = $k; } }
                $addons = [];
                foreach (array_keys(ctl_cfg_file()['addons']) as $k) {
                    $addons[$k] = ['label' => clean_text((string)($_POST['addon_label_' . $k] ?? ''), 80), 'price' => max(0, (float)($_POST['addon_price_' . $k] ?? 0)), 'enabled' => !empty($_POST['addon_on_' . $k])];
                    if ($addons[$k]['price'] < 1) { unset($addons[$k]['price']); }
                }
                control_save_setting('prices', $prices);
                control_save_setting('links', $links);
                control_save_setting('addons', $addons);
                ca_back($bad ? 'Saved, but these links were not https Throne/LoyalFans links and were ignored: ' . implode(', ', $bad) : 'Prices and links saved.', !$bad, 0);
        }
        ca_back('Unknown action.', false, $stay, $ret);
    } catch (Throwable $ex) {
        error_log('admin control error: ' . $ex->getMessage());
        ca_back('Something went wrong. Please try again.', false, $stay, $ret);
    }
}

$flash = $_SESSION['ca_flash'] ?? null;
unset($_SESSION['ca_flash']);
$pushRes = $_SESSION['ca_push'] ?? null;
unset($_SESSION['ca_push']);
$toyId = (int)($_GET['toy'] ?? 0);
$alerts = control_missed();
$S = control_settings();
$H = static fn($s) => e((string)$s);
$hid = static fn(int $mid, bool $stay = true) => '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="member" value="' . $mid . '">' . ($stay ? '<input type="hidden" name="stay" value="1">' : '');
$thumb = static fn(?int $id, string $alt = '') => $id ? '<a href="control-img.php?id=' . $id . '&amp;t=full" target="_blank" rel="noopener"><img src="control-img.php?id=' . $id . '&amp;t=thumb" alt="' . e($alt) . '" loading="lazy"></a>' : '';
$map = static function ($lat, $lng, bool $embed): string {
    $la = (float)$lat; $ln = (float)$lng; $d = 0.006;
    $link = 'https://www.openstreetmap.org/?mlat=' . $la . '&amp;mlon=' . $ln . '#map=16/' . $la . '/' . $ln;
    $out = '';
    if ($embed) {
        $src = 'https://www.openstreetmap.org/export/embed.html?bbox=' . ($ln - $d) . '%2C' . ($la - $d * 0.6) . '%2C' . ($ln + $d) . '%2C' . ($la + $d * 0.6) . '&amp;layer=mapnik&amp;marker=' . $la . '%2C' . $ln;
        $out .= '<iframe class="map" src="' . $src . '" loading="lazy" referrerpolicy="no-referrer" title="Map"></iframe>';
    }
    return $out . '<a class="maplink" href="' . $link . '" target="_blank" rel="noopener noreferrer">View on map ↗</a> <a class="maplink" href="https://www.google.com/maps?q=' . $la . ',' . $ln . '" target="_blank" rel="noopener noreferrer">Google Maps ↗</a>';
};
$statusPill = static fn(string $s) => '<span class="pill s-' . e($s) . '">' . e(strtoupper($s)) . '</span>';

?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Control App • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1150px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 0.6rem; }
 .adm h2 { font-family: 'Space Grotesk', sans-serif; font-size: 1.2rem; color: #ff9ed2; margin: 1.6rem 0 0.7rem; } .adm h3 { font-family: 'Space Grotesk', sans-serif; color: #ffd86b; font-size: 1rem; margin: 0 0 8px; }
 .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .msg.err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .msg.ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .dim { color: #aaa; font-size: 0.82rem; word-break: break-word; } .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
 .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 14px; }
 .box { background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px; overflow: hidden; }
 .box img { width: 100%; max-height: 300px; object-fit: contain; background: #000; border-radius: 10px; display: block; }
 .amt { font-family: 'Space Grotesk', sans-serif; font-size: 1.3rem; color: #ffd86b; font-weight: 700; }
 .row { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; margin-top: 8px; } .row form { margin: 0; }
 .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; }
 .mini.ok { border-color: #ffd86b; color: #4a0030; background: linear-gradient(135deg,#fff2b8,#ffd86b); font-weight: 700; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; } .mini.pink { border-color: #ff9ed2; color: #ff9ed2; }
 .pill { border-radius: 9999px; padding: 2px 9px; font-size: 0.72rem; font-weight: 700; background: rgba(255,255,255,0.1); } .s-active { background: rgba(80,220,140,0.18); color: #8ff0b8; } .s-pending { background: rgba(255,216,107,0.18); color: #ffd86b; } .s-withdrawn, .s-overdue { background: rgba(255,60,90,0.2); color: #ff8aa0; } .s-released { background: rgba(160,160,255,0.18); color: #c8c8ff; }
 table { width: 100%; border-collapse: collapse; font-size: 0.86rem; } th, td { text-align: left; padding: 7px 6px; border-bottom: 1px solid rgba(255,255,255,0.1); vertical-align: top; word-break: break-word; } th { color: #ff9ed2; }
 td a { color: #ff9ed2; }
 input, select, textarea { background: #1a0012; color: #fff; border: 1px solid rgba(255,158,210,0.5); border-radius: 10px; padding: 7px 10px; font: inherit; font-size: 0.86rem; }
 textarea { width: 100%; } .f input[type=text], .f input:not([type]) { width: 100%; } .f label { display: block; font-size: 0.8rem; color: #ccc; margin-top: 6px; }
 .two { display: grid; grid-template-columns: repeat(auto-fit, minmax(330px, 1fr)); gap: 14px; }
 .kv { display: grid; grid-template-columns: 130px 1fr; gap: 4px 10px; font-size: 0.88rem; } .kv span:nth-child(odd) { color: #aaa; }
 .photos { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 8px; } .photos img { max-height: 160px; }
 .locs { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; }
 .loc { background: rgba(0,0,0,0.25); border: 1px solid rgba(255,158,210,0.25); border-radius: 14px; padding: 10px; } .loc .t { color: #ffd86b; font-weight: 700; font-size: 0.9rem; }
 .map { width: 100%; height: 180px; border: 0; border-radius: 10px; margin: 6px 0; filter: saturate(1.1) hue-rotate(-12deg); background: #222; } .maplink { color: #ff9ed2; font-size: 0.82rem; margin-right: 8px; }
 .hot { color: #ff8aa0; font-weight: 700; } .gold { color: #ffd86b; }
 .feed { max-height: 360px; overflow: auto; font-size: 0.82rem; } .feed div { padding: 4px 0; border-bottom: 1px solid rgba(255,255,255,0.06); } .feed b { color: #ff9ed2; font-weight: 600; }
 details summary { cursor: pointer; color: #ff9ed2; }
 <?= CTL_ADMIN_CSS ?>
</style></head><body><main class="adm">
<h1>Control App 🎀📱</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="control.php"><strong>Control</strong></a> <a href="tribute-proofs.php">Tribute Proofs<?= tribute_nav_badge() ?></a> <a href="messages.php">Messages<?= messages_nav_badge() ?></a> <a href="applications.php">Applications</a> <a href="../control.php" target="_blank" rel="noopener">Member view ↗</a></div>
<?php if ($flash): ?><div class="msg <?= $flash[0] ? 'ok' : 'err' ?>"><?= $H($flash[1]) ?>
<?php if ($pushRes && $pushRes['rows']): ?><ul style="margin:8px 0 0 18px;font-size:0.85rem"><?php foreach ($pushRes['rows'] as $row): ?><li><?= $row[2] ? '✅' : '❌' ?> <?= $H($row[0]) ?> — <?= $H($row[1]) ?></li><?php endforeach; ?></ul><?php elseif ($pushRes): ?><div class="dim">No subscribed devices to send to.</div><?php endif; ?></div><?php endif; ?>
<?= control_alert_card($alerts, $csrf) ?>
<?php
$tm = control_test_member(); $tmToy = $tm ? control_toy((int)$tm['id']) : null; $tmAlerts = $tm ? control_missed_test() : [];
$v = push_vapid();
?>
<section class="box" id="testmode" style="border:1px dashed #ff7cc0;margin:0 0 1.4rem">
<h2 style="margin-top:0">🧪 Test mode</h2>
<p class="dim">Try the whole Control App yourself as a fake toy, without signing up. The test toy is hidden from member lists, stats and alerts, and never gets emails or broadcasts.</p>
<?php if (!$tm): ?>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_create"><button class="mini ok">Create test toy 🧪</button></form>
<?php else: $tst = $tmToy['status'] ?? 'not enrolled'; ?>
  <p>Test Toy 🧪 · <b><?= $H(strtoupper((string)$tst)) ?></b><?= $tmToy ? ' · <a href="?toy=' . (int)$tm['id'] . '" style="color:#ff9ed2">open its toy file →</a>' : '' ?><?= $tm ? ' · ' . push_count_for_member((int)$tm['id']) . ' device(s) subscribed' : '' ?></p>
  <div class="row">
    <form method="post" target="_blank"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_view"><button class="mini ok">View as test toy ↗</button></form>
    <form method="post"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_skip"><button class="mini pink">Skip to approved</button></form>
    <form method="post" onsubmit="return confirm('Reset the test toy? Its Control data and notification subscriptions are wiped.');"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_reset"><button class="mini">Reset test toy</button></form>
    <form method="post" onsubmit="return confirm('Delete the test toy completely?');"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_delete"><button class="mini del">Delete test toy</button></form>
  </div>
  <p class="dim">"View as test toy" opens in a new tab. You stay logged in here. To approve its enrolment, come back to this page: its proofs show below tagged TEST.</p>
<?php endif; ?>
  <div class="row" id="ownerPush" data-key="<?= $H($v['public'] ?? '') ?>" data-csrf="<?= $H($csrf) ?>" style="margin-top:12px">
    <button type="button" class="mini pink" id="ownerPushBtn"<?= $v ? '' : ' disabled' ?>>Test notifications on this phone 🔔</button>
    <span class="dim" id="ownerPushMsg" aria-live="polite"></span>
  </div>
<?php if ($tmAlerts): ?>
  <div style="margin-top:12px"><b class="hot">🧪 TEST alerts (<?= count($tmAlerts) ?>)</b>
  <?php foreach ($tmAlerts as $a): ?><div class="dim">· <?= $H($a['label']) ?> · <?= $H(ctl_ago((int)$a['overdue'])) ?> late</div><?php endforeach; ?></div>
<?php endif; ?>
</section>
<?php
if ($toyId > 0):
    /* ============================== ONE TOY'S FILE ============================== */
    $t = control_toy($toyId);
    $st = $pdo->prepare('SELECT id, email, display_name, created_at, last_login_at FROM members WHERE id = ?'); $st->execute([$toyId]); $mem = $st->fetch();
    if (!$t): ?><p class="dim">No Control file for that member. <a href="control.php">Back</a></p><?php else:
    $q = static function (string $sql) use ($pdo, $toyId) { $s = $pdo->prepare($sql); $s->execute([$toyId]); return $s->fetchAll(); };
    $media = $q('SELECT id, kind, created_at FROM control_media WHERE member_id = ? ORDER BY id DESC');
    $selfies = array_values(array_filter($media, static fn($r) => $r['kind'] === 'selfie'));
    $photos = array_values(array_filter($media, static fn($r) => in_array($r['kind'], ['task', 'checkin'], true)));
    $locs = $q('SELECT * FROM control_locations WHERE member_id = ? ORDER BY id DESC LIMIT 60');
    $tasks = $q('SELECT * FROM control_tasks WHERE member_id = ? ORDER BY id DESC LIMIT 100');
    $checks = $q('SELECT * FROM control_checkins WHERE member_id = ? ORDER BY id DESC LIMIT 100');
    $locks = $q('SELECT * FROM control_lockdowns WHERE member_id = ? ORDER BY id DESC LIMIT 100');
    $proofs = $q('SELECT * FROM control_proofs WHERE member_id = ? ORDER BY id DESC LIMIT 100');
    $ledger = $q('SELECT * FROM control_ledger WHERE member_id = ? ORDER BY id DESC LIMIT 100');
    $events = $q('SELECT * FROM control_events WHERE member_id = ? ORDER BY id DESC LIMIT 200');
    $dev = json_decode((string)($t['device_json'] ?? ''), true) ?: [];
    $owed = control_owed($toyId);
    $paid = ctl_ts($t['paid_until']);
    $active = control_active_lockdown($toyId);
    $myAlerts = control_missed($toyId);
?>
<p><a href="control.php" style="color:#ff9ed2">← All toys</a></p>
<h2 style="margin-top:0">🗂️ <?= $H($t['handle']) ?> <?= $statusPill((string)$t['status']) ?> <?= control_is_test($toyId) ? '<span class="pill" style="background:#ff2f92;color:#fff">🧪 TEST</span>' : '' ?> <span class="dim">WJ-<?= str_pad((string)$toyId, 5, '0', STR_PAD_LEFT) ?><?= $myAlerts ? ' · <span class="hot">' . count($myAlerts) . ' missed</span>' : '' ?></span></h2>
<?php if ($t['withdraw_requested_at']): ?><div class="msg err">⚠️ They ended control on <?= $H(ctl_uk($t['withdraw_requested_at'])) ?> (UK). Process it to delete their data (auto-deleted after <?= (int)ctl_cfg_file()['withdraw_auto_days'] ?> days anyway).
  <form method="post" style="display:inline" onsubmit="return confirm('Delete all their Control data now?');"><?= $hid($toyId, false) ?><input type="hidden" name="action" value="process_withdraw"><button class="mini del">Process &amp; delete</button></form></div><?php endif; ?>

<div class="two">
  <div class="box"><h3>Profile</h3><div class="kv">
    <span>Member</span><span><?= $H($mem['email'] ?? '(deleted)') ?><?= !empty($mem['display_name']) ? ' · ' . $H($mem['display_name']) : '' ?></span>
    <span>Enrolled</span><span><?= $H(ctl_uk($t['enrolled_at'])) ?></span>
    <span>Consented</span><span><?= $H(ctl_uk($t['consent_at'])) ?></span>
    <span>Weekly fee</span><span class="<?= $paid && $paid < time() ? 'hot' : '' ?>"><?= $paid ? ($paid < time() ? 'OVERDUE ' . $H(ctl_ago(time() - $paid)) : 'Paid until ' . $H(ctl_uk($t['paid_until']))) : '—' ?></span>
    <span>Tribute owed</span><span class="<?= $owed > 0 ? 'hot' : '' ?>"><?= $H(price_label(max(0, $owed))) ?></span>
    <span>Buyout</span><span class="gold"><?= $H(price_label((float)($t['buyout_amount'] ?? ctl_price('buyout')))) ?><?= $t['buyout_deadline'] ? ' · window ends ' . $H(ctl_uk($t['buyout_deadline'])) : '' ?></span>
    <span>Kidslox tier</span><span><?= ctl_ts($t['kidslox_until']) > time() ? 'Until ' . $H(ctl_uk($t['kidslox_until'])) : 'No' ?></span>
    <span>Lockdown</span><span><?= $active ? '<span class="hot">LOCKED until ' . $H(ctl_uk($active['ends_at'])) . '</span>' : 'No' ?></span>
    <span>PIN</span><span><?= $t['pin_hash'] ? 'Set' : 'Not set' ?></span>
    <span>Last login</span><span><?= $H(ctl_uk($mem['last_login_at'] ?? null)) ?></span>
  </div>
  <div class="row">
    <?php if ($t['status'] === 'pending'): ?><form method="post"><?= $hid($toyId) ?><input type="hidden" name="action" value="activate"><button class="mini ok">Activate manually</button></form><?php endif; ?>
    <form method="post"><?= $hid($toyId) ?><input type="hidden" name="action" value="fee_paid"><button class="mini ok">Mark week paid (+7d)</button></form>
    <form method="post"><?= $hid($toyId) ?><input type="hidden" name="action" value="reset_pin"><button class="mini">Reset PIN</button></form>
    <form method="post" onsubmit="return confirm('Release them? This wipes their file (photos, locations, history). They bought their freedom.');"><?= $hid($toyId, false) ?><input type="hidden" name="action" value="release"><button class="mini pink">Release buyout 🗝️</button></form>
    <form method="post" onsubmit="return confirm('Delete this whole toy file for good?');"><?= $hid($toyId, false) ?><input type="hidden" name="action" value="delete_toy"><button class="mini del">Delete file</button></form>
  </div></div>
  <div class="box"><h3>Selfie</h3><?= $selfies ? $thumb((int)$selfies[0]['id'], 'Selfie') . '<p class="dim">' . $H(ctl_uk($selfies[0]['created_at'])) . ' · ' . count($selfies) . ' on file</p>' : '<p class="dim">No selfie yet.</p>' ?>
    <h3 style="margin-top:12px">Device</h3><?php if ($dev): ?><div class="kv"><?php foreach (['model' => 'Model', 'os' => 'OS', 'network' => 'Network', 'screen_time' => 'Screen time', 'apps' => 'Apps', 'notes' => 'Notes', 'user_agent' => 'Browser'] as $k => $l): if (($dev[$k] ?? '') === '') { continue; } ?><span><?= $l ?></span><span><?= $H($dev[$k]) ?></span><?php endforeach; ?><span>Updated</span><span><?= $H(ctl_uk($dev['updated'] ?? null)) ?></span></div><?php else: ?><p class="dim">No device details yet.</p><?php endif; ?></div>
</div>

<h2>Private notes 🔐</h2>
<form method="post" class="box"><?= $hid($toyId) ?><input type="hidden" name="action" value="notes"><textarea name="notes" rows="4" maxlength="5000" placeholder="Only you see this."><?= $H($t['notes'] ?? '') ?></textarea><div class="row"><button class="mini ok">Save notes</button></div></form>

<h2>Do something to them 😈</h2>
<div class="grid">
  <form method="post" class="box f"><?= $hid($toyId) ?><input type="hidden" name="action" value="task"><h3>📋 Assign task</h3>
    <input name="title" maxlength="120" placeholder="Title" required><textarea name="details" rows="2" maxlength="1000" placeholder="Details"></textarea>
    <label>Deadline in <input type="number" name="hours" value="24" min="1" max="720" style="width:80px"> hours</label><label><input type="checkbox" name="needs_photo" value="1" checked> Photo proof required</label><div class="row"><button class="mini ok">Assign</button></div></form>
  <form method="post" class="box f"><?= $hid($toyId) ?><input type="hidden" name="action" value="checkin"><h3>⏰ Send check-in</h3>
    <input name="prompt" maxlength="300" placeholder="e.g. Where are you and what are you wearing?" required>
    <label>Deadline in <input type="number" name="minutes" value="60" min="5" max="10080" style="width:90px"> minutes</label><label><input type="checkbox" name="needs_location" value="1"> Location required</label><div class="row"><button class="mini ok">Send</button></div></form>
  <form method="post" class="box f"><?= $hid($toyId) ?><input type="hidden" name="action" value="lockdown"><h3>🔒 Lockdown</h3>
    <input name="reason" maxlength="300" placeholder="Reason (they see it)">
    <label>For <input type="number" name="hours" value="12" min="1" max="336" style="width:80px"> hours, starting in <input type="number" name="start_in" value="0" min="0" max="168" style="width:70px"> h</label><div class="row"><button class="mini ok">Lock them</button></div></form>
  <form method="post" class="box f"><?= $hid($toyId) ?><input type="hidden" name="action" value="push_send"><input type="hidden" name="audience" value="toy"><h3>🔔 Send notification</h3>
    <?php $pc = push_count_for_member($toyId); ?><p class="dim"><?= $pc ? $pc . ' device' . ($pc === 1 ? '' : 's') . ' subscribed' : 'Not subscribed to notifications yet' ?></p>
    <select class="js-tpl"><option value="">Pick a template…</option></select>
    <input name="title" maxlength="80" placeholder="Title" required><textarea name="message" rows="2" maxlength="200" placeholder="Message" required></textarea><input name="url" maxlength="300" value="/control.php" placeholder="Opens (path, default /control.php)">
    <div class="row"><button class="mini ok"<?= $pc ? '' : ' title="No devices yet"' ?>>Send 🔔</button></div></form>
  <form method="post" class="box f"><?= $hid($toyId) ?><input type="hidden" name="action" value="ledger"><h3>💸 Tribute owed</h3>
    <input name="amount" placeholder="+20 fine, or -20 paid off" required><input name="note" maxlength="200" placeholder="Note"><div class="row"><button class="mini ok">Add to ledger</button></div></form>
  <form method="post" class="box f"><?= $hid($toyId) ?><input type="hidden" name="action" value="buyout"><h3>🗝️ Buyout</h3>
    <label>Price £ <input name="amount" value="<?= $H(number_format((float)($t['buyout_amount'] ?? ctl_price('buyout')), 2, '.', '')) ?>" style="width:100px"></label>
    <label>Window: <input type="number" name="days" value="30" min="0" max="365" style="width:70px"> days from now (0 = no countdown)</label><div class="row"><button class="mini ok">Update buyout</button></div></form>
</div>

<h2>📍 Location check-ins (<?= count($locs) ?>)</h2>
<p class="dim">Only locations they sent themselves by tapping Check in. Times are UK time.</p>
<?php if (!$locs): ?><p class="dim">None yet.</p><?php else: ?><div class="locs"><?php foreach ($locs as $i => $l): ?>
  <div class="loc"><div class="t"><?= $H(ctl_uk($l['created_at'], 'D j M Y, H:i')) ?></div><div class="dim"><?= $H($l['source'] === 'checkin' ? 'Check-in reply' : 'Self check-in') ?><?= $l['accuracy_m'] ? ' · ±' . (int)$l['accuracy_m'] . 'm' : '' ?><?= $l['note'] !== '' ? ' · “' . $H($l['note']) . '”' : '' ?></div>
  <?= $map($l['lat'], $l['lng'], $i < 8) ?><div class="dim"><?= $H($l['lat']) ?>, <?= $H($l['lng']) ?></div></div>
<?php endforeach; ?></div><?php endif; ?>

<h2>📸 Photos (<?= count($photos) ?>)</h2>
<?php if (!$photos): ?><p class="dim">None yet.</p><?php else: ?><div class="photos"><?php foreach ($photos as $ph): ?><div class="box" style="padding:6px"><?= $thumb((int)$ph['id'], $ph['kind']) ?><div class="dim"><?= $H($ph['kind']) ?> · <?= $H(ctl_uk($ph['created_at'], 'j M H:i')) ?></div>
  <form method="post" onsubmit="return confirm('Delete this photo?');"><?= $hid($toyId) ?><input type="hidden" name="action" value="delete_media"><input type="hidden" name="id" value="<?= (int)$ph['id'] ?>"><button class="mini del" style="padding:2px 8px">delete</button></form></div><?php endforeach; ?></div><?php endif; ?>

<h2>📋 Tasks</h2>
<?php if (!$tasks): ?><p class="dim">None yet.</p><?php else: ?><table><tr><th>Task</th><th>Deadline</th><th>Status</th><th>Proof</th><th></th></tr>
<?php foreach ($tasks as $k): $late = $k['status'] === 'open' && ctl_ts($k['due_at']) < time(); ?><tr>
  <td><b><?= $H($k['title']) ?></b><div class="dim"><?= $H($k['details']) ?></div></td><td class="<?= $late ? 'hot' : '' ?>"><?= $H(ctl_uk($k['due_at'])) ?><?= $late ? '<br>MISSED ' . $H(ctl_ago(time() - ctl_ts($k['due_at']))) : '' ?></td>
  <td><?= $H($k['status']) ?><?= $k['submitted_at'] ? '<div class="dim">sent ' . $H(ctl_uk($k['submitted_at'])) . '</div>' : '' ?></td>
  <td style="max-width:180px"><?= $thumb($k['media_id'] ? (int)$k['media_id'] : null, 'Task proof') ?><div class="dim"><?= $H($k['response']) ?></div></td>
  <td><?php if ($k['status'] === 'submitted'): ?><div class="row"><form method="post"><?= $hid($toyId) ?><input type="hidden" name="action" value="task_review"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="verdict" value="approve"><button class="mini ok">Approve</button></form><form method="post"><?= $hid($toyId) ?><input type="hidden" name="action" value="task_review"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="verdict" value="reject"><button class="mini del">Reject</button></form></div><?php endif; ?></td></tr>
<?php endforeach; ?></table><?php endif; ?>

<h2>⏰ Check-in history</h2>
<?php if (!$checks): ?><p class="dim">None yet.</p><?php else: ?><table><tr><th>Prompt</th><th>Deadline</th><th>Answer</th><th>Location</th></tr>
<?php foreach ($checks as $c): $miss = !$c['answered_at'] && ctl_ts($c['due_at']) < time(); ?><tr>
  <td><?= $H($c['prompt']) ?><?= $c['needs_location'] ? ' <span class="dim">📍 required</span>' : '' ?></td>
  <td class="<?= $miss ? 'hot' : '' ?>"><?= $H(ctl_uk($c['due_at'])) ?><?= $miss ? '<br>MISSED ' . $H(ctl_ago(time() - ctl_ts($c['due_at']))) : '' ?></td>
  <td><?= $c['answered_at'] ? $H($c['response'] ?? '') . '<div class="dim">' . $H(ctl_uk($c['answered_at'])) . (ctl_ts($c['answered_at']) > ctl_ts($c['due_at']) ? ' · <span class="hot">late</span>' : '') . '</div>' : '<span class="dim">no answer</span>' ?><?= $thumb($c['media_id'] ? (int)$c['media_id'] : null, 'Check-in photo') ?></td>
  <td><?= $c['lat'] !== null ? $map($c['lat'], $c['lng'], false) : '—' ?></td></tr>
<?php endforeach; ?></table><?php endif; ?>

<h2>🔒 Lockdown history</h2>
<?php if (!$locks): ?><p class="dim">None yet.</p><?php else: ?><table><tr><th>When</th><th>Reason</th><th>Outcome</th><th></th></tr>
<?php foreach ($locks as $l): $now = time(); $live = !$l['ended_early_at'] && ctl_ts($l['starts_at']) <= $now && ctl_ts($l['ends_at']) > $now; ?><tr>
  <td><?= $H(ctl_uk($l['starts_at'])) ?> → <?= $H(ctl_uk($l['ends_at'])) ?></td><td><?= $H($l['reason']) ?></td>
  <td><?= $live ? '<span class="hot">LOCKED NOW</span>' : ($l['ended_early_at'] ? 'Ended early' : ($l['broke_at'] ? '<span class="hot">Broke it (' . $H(ctl_uk($l['broke_at'])) . ')</span>' : ($l['obeyed_at'] ? 'Obeyed ✓' : (ctl_ts($l['starts_at']) > $now ? 'Scheduled' : '<span class="hot">Not confirmed</span>')))) ?></td>
  <td><?php if ($live || ctl_ts($l['starts_at']) > $now && !$l['ended_early_at']): ?><form method="post"><?= $hid($toyId) ?><input type="hidden" name="action" value="end_lockdown"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><button class="mini">End now</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table><?php endif; ?>

<h2>🧾 Payments &amp; proofs</h2>
<?php if (!$proofs): ?><p class="dim">None yet.</p><?php else: ?><table><tr><th>Type</th><th>Amount</th><th>Sent</th><th>Status</th><th>Screenshot</th><th></th></tr>
<?php foreach ($proofs as $p): ?><tr><td><?= $H(CTL_PROOF_KINDS[$p['kind']] ?? $p['kind']) ?><?= $p['addon_key'] ? ' · ' . $H($p['addon_key']) : '' ?><div class="dim"><?= $H($p['note']) ?></div></td><td class="gold"><?= $H(price_label((float)$p['amount_gbp'])) ?></td><td><?= $H(ctl_uk($p['created_at'])) ?></td><td><?= $H($p['status']) ?></td><td style="max-width:140px"><?= $thumb($p['media_id'] ? (int)$p['media_id'] : null, 'Proof') ?></td>
  <td><?php if ($p['status'] === 'pending'): ?><div class="row"><form method="post"><?= $hid($toyId) ?><input type="hidden" name="action" value="approve_proof"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="mini ok">Approve</button></form><form method="post"><?= $hid($toyId) ?><input type="hidden" name="action" value="reject_proof"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="mini del">Reject</button></form></div><?php endif; ?></td></tr><?php endforeach; ?></table><?php endif; ?>

<div class="two">
  <div><h2>💸 Ledger · owed <?= $H(price_label(max(0, $owed))) ?></h2><?php if (!$ledger): ?><p class="dim">Clean slate.</p><?php else: ?><table><?php foreach ($ledger as $l): ?><tr><td><?= $H(ctl_uk($l['created_at'], 'j M H:i')) ?></td><td><?= $H($l['note']) ?></td><td class="<?= (float)$l['amount_gbp'] > 0 ? 'hot' : 'gold' ?>"><?= (float)$l['amount_gbp'] > 0 ? '+' : '−' ?><?= $H(price_label(abs((float)$l['amount_gbp']))) ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>
  <div><h2>📜 History</h2><div class="feed box"><?php foreach ($events as $ev): ?><div><span class="dim"><?= $H(ctl_uk($ev['created_at'], 'j M H:i')) ?></span> <b><?= $H(str_replace('_', ' ', $ev['event'])) ?></b> <?= $H($ev['detail']) ?></div><?php endforeach; ?></div></div>
</div>
<?php endif;

else:
    /* ============================== OVERVIEW ============================== */
    $sel = 'SELECT p.*, t.handle FROM control_proofs p JOIN control_toys t ON t.member_id = p.member_id';
    $pending = $pdo->query($sel . " WHERE p.status = 'pending' ORDER BY p.created_at ASC LIMIT 200")->fetchAll();
    $subTasks = $pdo->query("SELECT k.*, t.handle FROM control_tasks k JOIN control_toys t ON t.member_id = k.member_id WHERE k.status = 'submitted' ORDER BY k.submitted_at LIMIT 100")->fetchAll();
    $withdraws = $pdo->query('SELECT member_id, handle, withdraw_requested_at FROM control_toys WHERE withdraw_requested_at IS NOT NULL ORDER BY withdraw_requested_at')->fetchAll();
    $toys = $pdo->query("SELECT t.*, (SELECT COALESCE(SUM(amount_gbp),0) FROM control_ledger l WHERE l.member_id = t.member_id) AS owed,
        (SELECT MAX(created_at) FROM control_locations c WHERE c.member_id = t.member_id) AS last_loc
        FROM control_toys t ORDER BY FIELD(t.status,'active','pending','withdrawn','released'), t.updated_at DESC LIMIT 500")->fetchAll();
    $missedBy = [];
    foreach ($alerts as $al) { $missedBy[$al['member_id']] = ($missedBy[$al['member_id']] ?? 0) + 1; }
?>
<h2>🧾 Pending payment proofs (<?= count($pending) ?>)</h2>
<p class="dim">Check each one against your real Throne records before approving. Approving enrolment activates the toy with the first week covered; weekly adds 7 days; add-ons apply automatically (lockdown add-on starts a 24h lockdown, location ping sends a 30-min check-in, Kidslox adds a week).</p>
<?php if (!$pending): ?><p class="dim">Nothing waiting.</p><?php else: ?><div class="grid"><?php foreach ($pending as $p): $isT = control_is_test((int)$p['member_id']); ?>
  <div class="box"><?= $thumb($p['media_id'] ? (int)$p['media_id'] : null, 'Proof') ?><div class="amt"><?= $H(price_label((float)$p['amount_gbp'])) ?> <span class="dim"><?= $H(CTL_PROOF_KINDS[$p['kind']] ?? $p['kind']) ?><?= $p['addon_key'] ? ' · ' . $H($S['addons'][$p['addon_key']]['label'] ?? $p['addon_key']) : '' ?></span></div>
  <div><a href="?toy=<?= (int)$p['member_id'] ?>" style="color:#ff9ed2;font-weight:700"><?= $H($p['handle']) ?></a><?= $isT ? ' <span class="pill" style="background:#ff2f92;color:#fff">🧪 TEST</span>' : '' ?></div><div class="dim">Sent <?= $H(ctl_uk($p['created_at'])) ?> (UK)<?= $p['note'] !== '' ? ' · “' . $H($p['note']) . '”' : '' ?></div>
  <div class="row"><form method="post"><?= $hid((int)$p['member_id'], false) ?><input type="hidden" name="action" value="approve_proof"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="mini ok">Approve</button></form>
  <form method="post" onsubmit="return confirm('Reject this proof?');"><?= $hid((int)$p['member_id'], false) ?><input type="hidden" name="action" value="reject_proof"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="mini del">Reject</button></form></div></div>
<?php endforeach; ?></div><?php endif; ?>

<?php if ($subTasks): ?><h2>📋 Task proofs to review (<?= count($subTasks) ?>)</h2><div class="grid"><?php foreach ($subTasks as $k): ?>
  <div class="box"><?= $thumb($k['media_id'] ? (int)$k['media_id'] : null, 'Task proof') ?><b><?= $H($k['title']) ?></b><div><a href="?toy=<?= (int)$k['member_id'] ?>" style="color:#ff9ed2"><?= $H($k['handle']) ?></a><?= control_is_test((int)$k['member_id']) ? ' <span class="pill" style="background:#ff2f92;color:#fff">🧪 TEST</span>' : '' ?> <span class="dim">· <?= $H(ctl_uk($k['submitted_at'])) ?><?= ctl_ts($k['submitted_at']) > ctl_ts($k['due_at']) ? ' · <span class="hot">late</span>' : '' ?></span></div><div class="dim"><?= $H($k['response']) ?></div>
  <div class="row"><form method="post"><?= $hid((int)$k['member_id'], false) ?><input type="hidden" name="action" value="task_review"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="verdict" value="approve"><button class="mini ok">Approve</button></form><form method="post"><?= $hid((int)$k['member_id'], false) ?><input type="hidden" name="action" value="task_review"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="verdict" value="reject"><button class="mini del">Reject</button></form></div></div>
<?php endforeach; ?></div><?php endif; ?>

<?php if ($withdraws): ?><h2>🚪 Withdrawal requests (<?= count($withdraws) ?>)</h2><table><?php foreach ($withdraws as $w): ?><tr><td><?= $H($w['handle']) ?><?= control_is_test((int)$w['member_id']) ? ' 🧪 TEST' : '' ?></td><td><?= $H(ctl_uk($w['withdraw_requested_at'])) ?> (UK)</td><td><form method="post" onsubmit="return confirm('Delete all their Control data now?');"><?= $hid((int)$w['member_id'], false) ?><input type="hidden" name="action" value="process_withdraw"><button class="mini del">Process &amp; delete</button></form></td></tr><?php endforeach; ?></table>
<p class="dim">They chose to leave, so no consequences. Unprocessed requests are deleted automatically after <?= (int)ctl_cfg_file()['withdraw_auto_days'] ?> days.</p><?php endif; ?>

<h2>🗂️ Toy files (<?= count($toys) ?>)</h2>
<?php if (!$toys): ?><p class="dim">No toys yet. Enrolment is at worshipjorja.co.uk/control.php.</p><?php else: ?><table><tr><th>Toy</th><th>Status</th><th>Weekly fee</th><th>Owed</th><th>Last location</th><th>Missed</th></tr>
<?php foreach ($toys as $t): $paid = ctl_ts($t['paid_until']); $od = $t['status'] === 'active' && $paid < time(); ?><tr>
  <td><a href="?toy=<?= (int)$t['member_id'] ?>"><b>📁 <?= $H($t['handle']) ?></b></a><?= control_is_test((int)$t['member_id']) ? ' <span class="pill" style="background:#ff2f92;color:#fff">🧪 TEST</span>' : '' ?></td><td><?= $statusPill((string)$t['status']) ?></td>
  <td class="<?= $od ? 'hot' : '' ?>"><?= $t['status'] === 'active' ? ($od ? 'OVERDUE ' . $H(ctl_ago(time() - $paid)) : 'until ' . $H(ctl_uk($t['paid_until'], 'j M'))) : '—' ?></td>
  <td class="<?= (float)$t['owed'] > 0 ? 'hot' : '' ?>"><?= $H(price_label(max(0, (float)$t['owed']))) ?></td><td><?= $H(ctl_uk($t['last_loc'])) ?></td><td class="<?= !empty($missedBy[$t['member_id']]) ? 'hot' : '' ?>"><?= (int)($missedBy[$t['member_id']] ?? 0) ?></td></tr>
<?php endforeach; ?></table><?php endif; ?>

<h2>🔔 Send notifications</h2>
<?php $pa = (int)$pdo->query("SELECT COUNT(DISTINCT s.member_id) FROM push_subscriptions s JOIN control_toys t ON t.member_id = s.member_id AND t.status = 'active' WHERE s.member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchColumn(); $pm = (int)$pdo->query('SELECT COUNT(DISTINCT member_id) FROM push_subscriptions WHERE member_id NOT IN (SELECT id FROM members WHERE is_test = 1)')->fetchColumn(); ?>
<form method="post" class="box f"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="push_send">
  <p class="dim"><?= $pa ?> enrolled toy<?= $pa === 1 ? '' : 's' ?> and <?= $pm ?> member<?= $pm === 1 ? '' : 's' ?> in total have notifications on (iPhone: only from the home-screen app, iOS 16.4+). One toy? Use the box in their file.</p>
  <select class="js-tpl"><option value="">Pick a template…</option></select>
  <input name="title" maxlength="80" placeholder="Title" required><textarea name="message" rows="2" maxlength="200" placeholder="Message" required></textarea><input name="url" maxlength="300" value="/control.php" placeholder="Opens (path, default /control.php)">
  <label>Send to <select name="audience"><option value="active">All enrolled toys (<?= $pa ?>)</option><option value="members">ALL subscribed members (<?= $pm ?>)</option><option value="me">Just me (test on my own phone)</option></select></label>
  <label><input type="checkbox" name="confirm_all" value="1"> I mean it: send to everyone if "ALL subscribed members" is picked</label>
  <div class="row"><button class="mini ok">Send 🔔</button></div>
  <?php $plog = $pdo->query('SELECT * FROM push_log ORDER BY id DESC LIMIT 8')->fetchAll(); if ($plog): ?><table style="margin-top:10px"><tr><th>When (UK)</th><th>To</th><th>Title</th><th>Result</th></tr><?php foreach ($plog as $pl): ?><tr><td><?= $H(ctl_uk($pl['created_at'], 'j M H:i')) ?></td><td><?= $H($pl['audience']) ?><?= $pl['member_id'] ? ' #' . (int)$pl['member_id'] : '' ?></td><td><?= $H($pl['title']) ?></td><td><?= (int)$pl['ok_count'] ?> ✅ <?= (int)$pl['fail_count'] ? (int)$pl['fail_count'] . ' ❌' : '' ?><?= (int)$pl['removed_count'] ? ' · ' . (int)$pl['removed_count'] . ' removed' : '' ?></td></tr><?php endforeach; ?></table><?php endif; ?>
</form>

<h2>⚙️ Prices &amp; Throne links</h2>
<form method="post" class="box f"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="settings">
  <div class="grid">
    <?php foreach (['enrol' => 'Enrolment (covers week 1)', 'weekly' => 'Weekly control', 'buyout' => 'Buyout'] as $k => $l): ?><div><label><?= $l ?> £</label><input name="price_<?= $k ?>" value="<?= $H($S['prices'][$k]) ?>"></div><?php endforeach; ?>
  </div>
  <?php foreach (['enrol' => 'Enrolment Throne link', 'weekly' => 'Weekly fee Throne link', 'buyout' => 'Buyout Throne link', 'addons' => 'Add-ons / owed Throne link'] as $k => $l): ?><label><?= $l ?></label><input name="link_<?= $k ?>" value="<?= $H($S['links'][$k]) ?>" placeholder="https://throne.com/worshipjorja/item/..."><?php endforeach; ?>
  <p class="dim">Blank = default from private/control_config.php. Fallback if a link is invalid: https://throne.com/worshipjorja</p>
  <h3 style="margin-top:12px">Add-ons</h3>
  <table><tr><th>On</th><th>Label</th><th>Price £</th></tr><?php foreach ($S['addons'] as $k => $ad): ?><tr><td><input type="checkbox" name="addon_on_<?= $k ?>" value="1"<?= ($ad['enabled'] ?? true) ? ' checked' : '' ?>></td><td><?= $H($ad['emoji']) ?> <input name="addon_label_<?= $k ?>" value="<?= $H($ad['label']) ?>" style="width:80%"></td><td><input name="addon_price_<?= $k ?>" value="<?= $H($ad['price']) ?>" style="width:80px"></td></tr><?php endforeach; ?></table>
  <div class="row"><button class="mini ok">Save prices &amp; links</button></div>
</form>
<?php endif; ?>
<script>(function(){var T=[
['Check in NOW 📍','Phone out. Check in. Now. Don’t make me ask twice.','/control.php'],
['Your tribute’s late, pathetic','Your weekly fee is overdue. Pay up before I get creative.','/control.php'],
['Lockdown starts in 10 mins','Lockdown in 10 minutes. Say goodbye to your phone, toy.','/control.php'],
['New task 📋','There’s a new task in your toy file. The deadline’s ticking.','/control.php'],
['Good toy 🎀','Proud of you. Don’t let it go to your head.','/control.php'],
['I’m watching 👀','I can feel you not obeying. Open your file.','/control.php'],
['New post 🎀','I’ve just dropped something. Go and worship it.','/']
];document.querySelectorAll('.js-tpl').forEach(function(sel){T.forEach(function(t,i){var o=document.createElement('option');o.value=i;o.textContent=t[0];sel.appendChild(o)});sel.addEventListener('change',function(){var f=sel.form,t=T[sel.value];if(!t)return;f.title.value=t[0];f.message.value=t[1];f.url.value=t[2]})});})();</script>
</main>
<script>(function(){
var box=document.getElementById('ownerPush'); if(!box) return;
var btn=document.getElementById('ownerPushBtn'), msg=document.getElementById('ownerPushMsg'), key=box.getAttribute('data-key'), csrf=box.getAttribute('data-csrf');
var ua=navigator.userAgent||'', ios=/iPad|iPhone|iPod/.test(ua)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);
var standalone=(window.matchMedia&&window.matchMedia('(display-mode: standalone)').matches)||window.navigator.standalone===true;
function say(t,html){ if(html){msg.innerHTML=t;} else {msg.textContent=t;} }
if(!key){ say('Push keys are not installed on the server.'); return; }
if(ios&&!standalone){ say('Save me to your home screen first, then open the panel from that icon. <a href="/app.php" style="color:#ff9ed2">Show me how 📲</a>', true); btn.hidden=true; return; }
if(!('serviceWorker' in navigator)||!('PushManager' in window)||!('Notification' in window)){ say('This browser can\u2019t do notifications.'); btn.hidden=true; return; }
function u8(b){var p='='.repeat((4-b.length%4)%4),s=atob((b+p).replace(/-/g,'+').replace(/_/g,'/')),a=new Uint8Array(s.length);for(var i=0;i<s.length;i++)a[i]=s.charCodeAt(i);return a;}
function b64(buf){var s='',a=new Uint8Array(buf);for(var i=0;i<a.length;i++)s+=String.fromCharCode(a[i]);return btoa(s).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');}
btn.addEventListener('click',function(){
  btn.disabled=true; say('Asking your phone\u2026 tap Allow.');
  Notification.requestPermission().then(function(perm){
    if(perm!=='granted'){ say('Notifications were not allowed. Allow them in settings and try again.'); btn.disabled=false; return; }
    return navigator.serviceWorker.getRegistration('/').then(function(r){return r||navigator.serviceWorker.register('/sw.js',{scope:'/'});}).then(function(){return navigator.serviceWorker.ready;})
    .then(function(reg){return reg.pushManager.getSubscription().then(function(s){return s||reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:u8(key)});});})
    .then(function(sub){ var j=sub.toJSON(), fd=new FormData();
      fd.append('csrf',csrf); fd.append('action','owner_push_subscribe'); fd.append('endpoint',sub.endpoint);
      fd.append('p256dh',(j.keys&&j.keys.p256dh)||b64(sub.getKey('p256dh'))); fd.append('auth',(j.keys&&j.keys.auth)||b64(sub.getKey('auth')));
      return fetch('control.php',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();});
    }).then(function(j){ btn.disabled=false;
      if(j&&j.ok){ say(j.sent>0?'Subscribed this phone as you and sent a test push 🔔 Check your notifications.':'Subscribed, but the test push did not go through ('+(j.failed||0)+' failed).'); }
      else { say((j&&j.error)||'Could not subscribe. Reload and try again.'); }
    });
  }).catch(function(){ btn.disabled=false; say('Could not turn them on. Try again.'); });
});
})();</script>
</body></html>
