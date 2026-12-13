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
            case 'owner_push_reset':
                foreach (push_owner_ids() as $oid) { push_delete_for_member($oid); }
                ca_back('Forgot all your saved devices. Open this panel on your phone and tap “Turn on notifications on this phone” again.', true, 0);
            case 'owner_push_subscribe':
                header('Content-Type: application/json');
                $ep = trim((string)($_POST['endpoint'] ?? '')); $p256 = (string)($_POST['p256dh'] ?? ''); $auth = (string)($_POST['auth'] ?? '');
                $pk = push_unb64u($p256); $ak = push_unb64u($auth);
                if (!push_enabled()) { echo json_encode(['ok' => false, 'error' => 'Push keys are not installed.']); exit; }
                if (!push_endpoint_ok($ep) || strlen($pk) !== 65 || $pk[0] !== "\x04" || strlen($ak) < 8 || strlen($ak) > 32) { echo json_encode(['ok' => false, 'error' => 'Bad subscription.']); exit; }
                push_save_subscription(push_owner_id(), $ep, $p256, $auth, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
                if (($_POST['silent'] ?? '') === '1') { echo json_encode(['ok' => true, 'silent' => true]); exit; }   // app-open re-sync: save only, no test push
                $res = push_send_to(push_owner_ids(), 'Mistress is in your phone 🔔', 'Test successful, toy. If you can read this, I can reach you whenever I want. 😈', '/admin/control.php', 'owner-test');
                if ($res['ok'] < 1) { // brand-new subscriptions can 404 for a second or two on the push service: save again and retry once
                    sleep(3);
                    push_save_subscription(push_owner_id(), $ep, $p256, $auth, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
                    $res = push_send_to(push_owner_ids(), 'Mistress is in your phone 🔔', 'Test successful, toy. If you can read this, I can reach you whenever I want. 😈', '/admin/control.php', 'owner-test');
                }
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
                elseif ($kind === 'lines' && $val >= 1 && $val <= 500) { rit_give_lines($mid, (string)rit_cfg()['punish_line'], $val, 'Punishment: you missed something'); $msg = '✍️ ' . $val . ' lines set (“' . rit_cfg()['punish_line'] . '”).'; }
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
                if ($title === '') { $title = 'Worship Jorja 🎀'; }
                if ($body === '') { ca_back('Type a message first.', false, $aud === 'toy' ? $mid : 0); }
                if (!push_enabled()) { ca_back('Push keys are not installed on the server.', false, 0); }
                if ($aud === 'toy') { $need(); $res = push_send_to([$mid], $title, $body, $url, 'toy', 'normal', $mid); $back = $mid; }
                elseif ($aud === 'active') { $ids = $pdo->query("SELECT member_id FROM control_toys WHERE status = 'active' AND member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchAll(PDO::FETCH_COLUMN); $res = push_send_to(array_map('intval', $ids), $title, $body, $url, 'active', 'normal'); $back = 0; }
                elseif ($aud === 'members') { if (($_POST['confirm_all'] ?? '') !== '1') { ca_back('Tick the box to confirm sending to ALL subscribed members.', false, 0); } $res = push_send_to(null, $title, $body, $url, 'members', 'normal'); $back = 0; }
                elseif ($aud === 'me') { $res = push_send_to(push_owner_ids(), $title, $body, $url, 'me', 'normal'); $back = 0; }
                else { ca_back('Pick who to send to.', false, 0); }
                $_SESSION['ca_push'] = $res;
                $n = $res['devices']; $ph = static fn(int $k) => $k . ' phone' . ($k === 1 ? '' : 's');
                if ($n === 0) {
                    $msg = $aud === 'me' ? '0 phones subscribed: tap 🔔 Turn on notifications on this phone (Notify tab) first.' : '0 phones subscribed: they need to tap 🔔 Turn on notifications in the app first.';
                    $good = false;
                } elseif ($res['ok'] > 0) { $msg = '✅ Delivered to ' . $ph($res['ok']) . ($res['fail'] ? ' · ' . $res['fail'] . ' failed' : '') . ($res['removed'] ? ' · ' . $res['removed'] . ' dead removed' : '') . '.'; $good = true; }
                else { $msg = 'Could not deliver to ' . ($n === 1 ? 'their phone' : 'any of the ' . $n . ' phones') . ' (' . $res['fail'] . ' failed)' . ($res['removed'] ? ', ' . $res['removed'] . ' expired subscription removed. They need to turn notifications on again in the app' : '') . '.'; $good = false; }
                if ($res['inapp'] > 0) { $msg .= ' Also saved as a pink in-app pop-up for ' . $res['inapp'] . ($res['inapp'] === 1 ? ' person' : ' people') . ' (shows when they open the app).'; }
                ca_back($msg, $good, $back);
            case 'rit_settings':
                rit_cfg_save(['kneel_deadline' => (string)($_POST['kneel_deadline'] ?? ''), 'lines_min' => (int)($_POST['lines_min'] ?? 100), 'ping_minutes' => (int)($_POST['ping_minutes'] ?? 10), 'punish_line' => (string)($_POST['punish_line'] ?? '')]);
                ca_back('Rituals saved. Kneel deadline is ' . rit_cfg()['kneel_deadline'] . ' UK time.', true, 0);
            case 'rit_mantra_set':
                ca_back(rit_mantra_set((string)($_POST['day'] ?? ''), (string)($_POST['text'] ?? '')) ? 'Mantra set for ' . rit_dlabel((string)$_POST['day']) . '.' : 'Pick a day and type the mantra.', true, 0);
            case 'rit_mantra_del':
                rit_mantra_del((string)($_POST['day'] ?? ''));
                ca_back('Back to an auto mantra for that day.', true, 0);
            case 'rit_review':
                $okv = ($_POST['verdict'] ?? '') === 'approve';
                $res = rit_review(($_POST['kind'] ?? '') === 'ping' ? 'ping' : 'daily', (int)($_POST['id'] ?? 0), $okv);
                if (!$res) { ca_back('Already reviewed.', true, $stay, $ret); }
                ca_back(($okv ? 'Approved ' : 'Rejected ') . $res[1] . '.' . ca_push($res[0], $okv ? 'approved' : 'rejected', 'Your ' . $res[1] . ($okv ? ' is approved. Good toy.' : ' was rejected. Do it again, properly.')), true, $stay, $ret);
            case 'rit_ping':
                $mins = max(1, min(120, (int)($_POST['minutes'] ?? rit_cfg()['ping_minutes'])));
                if (($_POST['audience'] ?? '') === 'all') {
                    $ids = array_map('intval', $pdo->query("SELECT member_id FROM control_toys WHERE status = 'active' AND member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchAll(PDO::FETCH_COLUMN));
                    if (!$ids) { ca_back('No enrolled toys to ping yet.', false, 0); }
                    [$n, $code] = rit_make_ping($ids, $mins);
                    ca_back('📸 Proof ping sent to ' . $n . ' toy' . ($n === 1 ? '' : 's') . ' (each has their own code). ' . $mins . ($mins === 1 ? ' minute' : ' minutes') . ' on the clock.', true, 0);
                }
                $need();
                [$n, $code] = rit_make_ping([$mid], $mins);
                ca_back('📸 Proof ping sent. Code ' . $code . ', ' . $mins . ($mins === 1 ? ' minute' : ' minutes') . ' on the clock.', true, $mid);
            case 'rit_lines':
                $need();
                $ln = trim((string)($_POST['line'] ?? ''));
                if ($ln === '') { ca_back('Type the line they must write.', false, $mid); }
                rit_give_lines($mid, $ln, (int)($_POST['count'] ?? 50), clean_text((string)($_POST['reason'] ?? ''), 200));
                ca_back('✍️ Lines set: ' . max(1, min(500, (int)($_POST['count'] ?? 50))) . '× “' . clean_text($ln, 200) . '”. Their app is locked on the lines box until it’s done.', true, $mid);
            case 'rit_lines_cancel':
                $pdo->prepare('UPDATE rit_lines SET cancelled = 1 WHERE id = ? AND member_id = ? AND completed_at IS NULL')->execute([(int)($_POST['id'] ?? 0), $mid]);
                ca_back('Lines cancelled.', true, $mid);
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


// ===================== presentation helpers (display only; no data changes) =====================
$sel = 'SELECT p.*, t.handle FROM control_proofs p JOIN control_toys t ON t.member_id = p.member_id';
$pending = $pdo->query($sel . " WHERE p.status = 'pending' ORDER BY p.created_at ASC LIMIT 200")->fetchAll();
$subTasks = $pdo->query("SELECT k.*, t.handle FROM control_tasks k JOIN control_toys t ON t.member_id = k.member_id WHERE k.status = 'submitted' ORDER BY k.submitted_at LIMIT 100")->fetchAll();
$withdraws = $pdo->query('SELECT member_id, handle, withdraw_requested_at FROM control_toys WHERE withdraw_requested_at IS NOT NULL ORDER BY withdraw_requested_at')->fetchAll();
$tmem = control_test_member(); $tmId = $tmem ? (int)$tmem['id'] : 0;
$testPill = static fn(int $mid) => ($tmId && $mid === $tmId) ? ' <span class="pill test">🧪 TEST</span>' : '';
$js = static fn(string $s) => htmlspecialchars(json_encode($s, JSON_UNESCAPED_UNICODE), ENT_QUOTES);
/** One-button POST form. $stay keeps her on the toy page afterwards. */
$act = static function (string $action, int $mid, string $label, string $cls = '', array $extra = [], string $confirm = '', bool $stay = true) use ($hid, $js): string {
    $h = '<form method="post"' . ($confirm !== '' ? ' onsubmit="return confirm(' . $js($confirm) . ')"' : '') . '>' . $hid($mid, $stay) . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($extra as $k => $val) { $h .= '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$val) . '">'; }
    return $h . '<button class="b ' . e($cls) . '">' . $label . '</button></form>';
};
$fmtDue = static function (?string $utc): string { return $utc ? ctl_uk($utc, 'D j M, H:i') : '—'; };

/** "Needs you now" strip. $only = limit to one toy (toy page), 0 = everything. Returns '' when nothing is waiting. */
$needs = static function (int $only) use ($alerts, $pending, $subTasks, $withdraws, $H, $hid, $thumb, $testPill, $act, $S, $csrf, $tmId): string {
    $A = array_values(array_filter($alerts, static fn($a) => !$only || (int)$a['member_id'] === $only));
    $P = array_values(array_filter($pending, static fn($a) => !$only || (int)$a['member_id'] === $only));
    $K = array_values(array_filter($subTasks, static fn($a) => !$only || (int)$a['member_id'] === $only));
    $W = array_values(array_filter($withdraws, static fn($a) => !$only || (int)$a['member_id'] === $only));
    [$RN, $RH] = rit_needs_html($only, $csrf, $tmId);
    $n = count($A) + count($P) + count($K) + count($W) + $RN;
    if ($n === 0) { return ''; }
    $stay = $only > 0;
    $h = '<section class="need" id="need"><h2>🚨 Needs you now <span class="cnt">' . $n . '</span></h2>';
    foreach ($A as $a) {
        $mid = (int)$a['member_id'];
        $f = '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="member" value="' . $mid . '"><input type="hidden" name="atype" value="' . e($a['type']) . '"><input type="hidden" name="aid" value="' . (int)$a['id'] . '">' . ($stay ? '<input type="hidden" name="stay" value="1">' : '');
        $h .= '<div class="nitem miss"><div class="nh"><a class="who" href="?toy=' . $mid . '">' . $H($a['handle']) . ' ›</a><span class="late">' . $H(ctl_ago((int)$a['overdue'])) . ' late</span></div>'
            . '<div class="nl">' . $H($a['label']) . '</div>'
            . '<form method="post" class="pun">' . $f . '<input type="hidden" name="action" value="punish"><select name="punish" aria-label="Punishment">'
            . '<option value="lock:12">🔒 Lockdown 12h</option><option value="lock:24">🔒 Lockdown 24h</option><option value="lock:48">🔒 Lockdown 48h</option>'
            . '<option value="fee:10">💸 Fine £10</option><option value="fee:20" selected>💸 Fine £20</option><option value="fee:50">💸 Fine £50</option><option value="lines:50">✍️ Lines ×50</option><option value="lines:100">✍️ Lines ×100</option></select><button class="b pri" type="submit">Punish</button></form>'
            . '<div class="two-b"><form method="post">' . $f . '<input type="hidden" name="action" value="alert_checkin"><button class="b gold" type="submit" title="Sends: Explain yourself. Now. (60 min deadline)">⏰ Check-in</button></form>'
            . '<form method="post">' . $f . '<input type="hidden" name="action" value="dismiss"><button class="b ghost" type="submit">Dismiss</button></form></div></div>';
    }
    foreach ($P as $p) {
        $mid = (int)$p['member_id'];
        $h .= '<div class="nitem"><div class="nh"><a class="who" href="?toy=' . $mid . '">' . $H($p['handle']) . ' ›</a>' . $testPill($mid) . '<span class="dim">' . $H(ctl_uk($p['created_at'], 'j M H:i')) . '</span></div>'
            . '<div class="pf">' . $thumb($p['media_id'] ? (int)$p['media_id'] : null, 'Proof') . '<div><div class="amt">' . $H(price_label((float)$p['amount_gbp'])) . '</div><div class="nl">🧾 ' . $H(CTL_PROOF_KINDS[$p['kind']] ?? $p['kind']) . ($p['addon_key'] ? ' · ' . $H($S['addons'][$p['addon_key']]['label'] ?? $p['addon_key']) : '') . '</div>' . ($p['note'] !== '' ? '<div class="dim">“' . $H($p['note']) . '”</div>' : '') . '</div></div>'
            . '<div class="two-b">' . $act('approve_proof', $mid, 'Approve ✓', 'pri', ['id' => (int)$p['id']], '', $stay) . $act('reject_proof', $mid, 'Reject', 'del', ['id' => (int)$p['id']], 'Reject this proof?', $stay) . '</div></div>';
    }
    foreach ($K as $k) {
        $mid = (int)$k['member_id'];
        $h .= '<div class="nitem"><div class="nh"><a class="who" href="?toy=' . $mid . '">' . $H($k['handle']) . ' ›</a>' . $testPill($mid) . '<span class="dim">' . $H(ctl_uk($k['submitted_at'], 'j M H:i')) . (ctl_ts($k['submitted_at']) > ctl_ts($k['due_at']) ? ' · <b class="hot">late</b>' : '') . '</span></div>'
            . '<div class="pf">' . $thumb($k['media_id'] ? (int)$k['media_id'] : null, 'Task proof') . '<div><div class="nl">📋 <b>' . $H($k['title']) . '</b></div><div class="dim">' . $H($k['response']) . '</div></div></div>'
            . '<div class="two-b">' . $act('task_review', $mid, 'Approve ✓', 'pri', ['id' => (int)$k['id'], 'verdict' => 'approve'], '', $stay) . $act('task_review', $mid, 'Reject', 'del', ['id' => (int)$k['id'], 'verdict' => 'reject'], '', $stay) . '</div></div>';
    }
    $h .= $RH;
    foreach ($W as $w) {
        $mid = (int)$w['member_id'];
        $h .= '<div class="nitem"><div class="nh"><a class="who" href="?toy=' . $mid . '">' . $H($w['handle']) . ' ›</a>' . $testPill($mid) . '</div><div class="nl">🚪 Ended control on ' . $H(ctl_uk($w['withdraw_requested_at'])) . '. No consequences. Auto-deletes in ' . (int)ctl_cfg_file()['withdraw_auto_days'] . ' days.</div>'
            . '<div class="two-b">' . $act('process_withdraw', $mid, 'Process &amp; delete', 'del', [], 'Delete all their Control data now?', false) . '</div></div>';
    }
    return $h . '</section>';
};
$pushBy = [];
foreach ($pdo->query('SELECT member_id, COUNT(*) c FROM push_subscriptions GROUP BY member_id')->fetchAll() as $pr) { $pushBy[(int)$pr['member_id']] = (int)$pr['c']; }
$ownerDevs = 0; foreach (push_owner_ids() as $oid) { $ownerDevs += $pushBy[$oid] ?? 0; }
$notifBadge = static fn(int $mid) => ($pushBy[$mid] ?? 0) > 0 ? '<span class="nb on">🔔 ON</span>' : '<span class="nb off">🔕 OFF</span>';
$tmToy = $tmId ? control_toy($tmId) : null; $tmAlerts = $tmId ? control_missed_test() : [];
$v = push_vapid();
$title = $toyId > 0 ? 'Toy file' : 'Control';
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult"><meta name="theme-color" content="#1c0512"><link rel="manifest" href="/jorja-admin.webmanifest"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black"><meta name="apple-mobile-web-app-title" content="Jorja Admin"><link rel="apple-touch-icon" href="/images/app/apple-touch-icon.png">
<title>Control App • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 :root { --pk: #ff2f92; --plum: #1c0512; --plum2: #2b0a1d; --rg: #e8b4a0; --rg2: #f6d3c4; --line: rgba(232,180,160,0.28); }
 body { background: var(--plum) radial-gradient(ellipse at 50% -10%, #4a0f31 0%, var(--plum) 60%) fixed; }
 .adm { max-width: 760px; margin: 0 auto; padding: 14px 14px calc(60px + env(safe-area-inset-bottom)); font-size: 16px; }
 .adm * { box-sizing: border-box; }
 .adm h1 { font-family: 'Space Grotesk', sans-serif; font-size: 1.5rem; margin: 4px 0 2px; background: linear-gradient(90deg, #fff, var(--rg2) 50%, var(--pk)); -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent; }
 .adm h2 { font-family: 'Space Grotesk', sans-serif; font-size: 1.1rem; margin: 0 0 10px; color: var(--rg2); } .adm h3 { font-family: 'Space Grotesk', sans-serif; font-size: 1rem; margin: 0 0 8px; color: var(--rg); }
 .adm p { margin: 0 0 8px; } .adm a { color: #ff9ed2; }
 .dim { color: #b9a3ae; font-size: 0.82rem; word-break: break-word; } .hot { color: #ff8aa0; font-weight: 700; } .gold { color: var(--rg2); }
 .topnav { display: flex; gap: 8px 14px; flex-wrap: wrap; margin: 4px 0 12px; font-size: 0.9rem; } .topnav a { text-decoration: none; color: var(--rg); }
 .msg { padding: 12px 14px; border-radius: 14px; margin: 0 0 12px; font-size: 0.92rem; } .msg.err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .msg.ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 /* buttons + fields */
 .b { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 46px; padding: 0 16px; border-radius: 9999px; border: 1px solid var(--line); background: rgba(255,255,255,0.05); color: #fff; font: 600 0.95rem 'Inter', sans-serif; cursor: pointer; text-decoration: none; -webkit-tap-highlight-color: transparent; }
 .b:active { transform: scale(0.98); }
 .b.pri { background: linear-gradient(135deg, #ff2f92, #ff5fae); border-color: transparent; box-shadow: 0 4px 16px rgba(255,47,146,0.35); }
 .b.gold { background: linear-gradient(135deg, #f6d3c4, #e8b4a0); border-color: transparent; color: #3a0a22; }
 .b.del { border-color: #ff3c5a; color: #ff9aae; } .b.ghost { color: var(--rg); } .b.sm { min-height: 36px; padding: 0 12px; font-size: 0.82rem; }
 .adm form { margin: 0; } .two-b { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 8px; } .two-b form, .two-b .b { width: 100%; } .two-b form .b { width: 100%; }
 .adm input, .adm select, .adm textarea { width: 100%; background: #14000d; color: #fff; border: 1px solid rgba(255,158,210,0.45); border-radius: 12px; padding: 11px 12px; font: inherit; font-size: 16px; min-height: 46px; }
 .adm input[type=checkbox] { width: 20px; height: 20px; min-height: 0; accent-color: var(--pk); flex: none; } .adm textarea { min-height: 80px; resize: vertical; }
 .f label { display: block; font-size: 0.82rem; color: #d8c4cd; margin: 10px 0 4px; } .f label.chk { display: flex; align-items: center; gap: 10px; font-size: 0.9rem; margin: 10px 0; }
 .f .b { width: 100%; margin-top: 10px; } .f .inl { display: flex; gap: 8px; align-items: center; } .f .inl input { width: 90px; } .f .inl span { font-size: 0.85rem; color: #d8c4cd; }
 .card { background: rgba(255,255,255,0.045); border: 1px solid var(--line); border-radius: 18px; padding: 14px; margin: 0 0 12px; overflow: hidden; }
 .pill { display: inline-block; border-radius: 9999px; padding: 2px 10px; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.03em; background: rgba(255,255,255,0.1); vertical-align: middle; }
 .s-active { background: rgba(80,220,140,0.18); color: #8ff0b8; } .s-pending { background: rgba(255,216,107,0.18); color: #ffd86b; } .s-withdrawn, .s-overdue { background: rgba(255,60,90,0.2); color: #ff8aa0; } .s-released { background: rgba(160,160,255,0.18); color: #c8c8ff; } .pill.test { background: var(--pk); color: #fff; }
 img { max-width: 100%; } .adm img { width: 100%; max-height: 260px; object-fit: contain; background: #000; border-radius: 12px; display: block; }
 /* needs-you strip */
 .need { border-radius: 20px; padding: 14px; margin: 0 0 14px; background: linear-gradient(135deg, rgba(255,40,100,0.25), rgba(255,47,146,0.12)); border: 1px solid #ff3c78; box-shadow: 0 0 24px rgba(255,40,110,0.25); }
 .need .cnt { background: #ff2f6d; color: #fff; border-radius: 9999px; padding: 1px 10px; font-size: 0.85rem; margin-left: 4px; }
 .nitem { background: rgba(28,5,18,0.7); border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; padding: 12px; margin-top: 10px; } .nitem.miss { border-color: rgba(255,60,90,0.6); }
 .nh { display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: center; justify-content: space-between; } .who { font-weight: 700; font-size: 1.02rem; text-decoration: none; } .late { color: #ff8aa0; font-weight: 700; font-size: 0.85rem; }
 .nl { font-size: 0.92rem; margin: 6px 0; word-break: break-word; } .pun { display: grid; grid-template-columns: 1fr auto; gap: 8px; margin-top: 8px; } .pf { display: grid; grid-template-columns: 96px 1fr; gap: 12px; margin-top: 8px; align-items: start; } .pf img { max-height: 120px; } .amt { font: 700 1.4rem 'Space Grotesk', sans-serif; color: var(--rg2); }
 /* tabs */
 .tabs { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin: 4px 0 14px; position: sticky; top: 0; z-index: 20; padding: 8px 0; background: linear-gradient(var(--plum) 75%, transparent); }
 .tabs button { min-height: 46px; border-radius: 14px; border: 1px solid var(--line); background: rgba(255,255,255,0.04); color: var(--rg); font: 600 0.82rem 'Inter', sans-serif; padding: 0 4px; cursor: pointer; }
 .tabs button[aria-selected=true] { background: linear-gradient(135deg, #ff2f92, #ff5fae); color: #fff; border-color: transparent; } .tabs .n { opacity: 0.8; font-weight: 500; }
 .panel[hidden] { display: none; }
 /* toy cards */
 .toy { display: block; text-decoration: none; color: #fff !important; position: relative; padding-right: 34px; } .toy:active { background: rgba(255,47,146,0.12); }
 .toy .tn { font-weight: 700; font-size: 1.05rem; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; } .toy .tm { color: #cdb6c2; font-size: 0.85rem; margin-top: 6px; display: flex; flex-wrap: wrap; gap: 2px 14px; }
 .toy .chev { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); font-size: 1.6rem; color: var(--rg); } .toy.dimmed { opacity: 0.65; } .toy .miss-b { background: #ff2f6d; color: #fff; border-radius: 9999px; padding: 0 9px; font-size: 0.75rem; font-weight: 700; }
 /* toy page */
 .back { display: inline-block; margin: 2px 0 8px; text-decoration: none; font-weight: 600; }
 .tile-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin: 10px 0 12px; } .tile { background: rgba(255,255,255,0.05); border: 1px solid var(--line); border-radius: 14px; padding: 10px 12px; } .tile span { display: block; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.06em; color: #b9a3ae; } .tile b { display: block; font-size: 1.02rem; margin-top: 2px; word-break: break-word; } .tile.bad { border-color: #ff3c5a; background: rgba(255,60,90,0.12); } .tile.bad b { color: #ff8aa0; }
 .qa { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 10px; } .qa .b { flex-direction: column; min-height: 62px; font-size: 0.85rem; padding: 6px; gap: 2px; border-radius: 16px; } .qa .b .em { font-size: 1.3rem; } .qa .b.on { background: linear-gradient(135deg, #ff2f92, #ff5fae); border-color: transparent; } .qa form { display: contents; }
 .qpanel { border: 1px solid var(--pk); background: rgba(255,47,146,0.07); } .chips { display: flex; gap: 8px; margin-top: 8px; } .chips button { flex: 1; min-height: 40px; border-radius: 12px; border: 1px solid var(--line); background: rgba(255,255,255,0.05); color: #fff; font: 600 0.9rem 'Inter'; }
 details.sec { background: rgba(255,255,255,0.045); border: 1px solid var(--line); border-radius: 16px; margin: 0 0 10px; } details.sec > summary { list-style: none; cursor: pointer; padding: 14px; min-height: 50px; display: flex; align-items: center; gap: 8px; font-weight: 700; color: var(--rg2); -webkit-tap-highlight-color: transparent; } details.sec > summary::-webkit-details-marker { display: none; }
 details.sec > summary::after { content: '＋'; margin-left: auto; color: var(--pk); font-size: 1.2rem; } details.sec[open] > summary::after { content: '－'; } details.sec .cnt2 { background: rgba(255,255,255,0.12); border-radius: 9999px; padding: 0 9px; font-size: 0.78rem; font-weight: 600; color: #fff; } details.sec .cnt2.hotc { background: #ff2f6d; }
 details.sec > .inner { padding: 0 14px 14px; }
 .it { border-top: 1px solid rgba(255,255,255,0.08); padding: 10px 0; } .it:first-child { border-top: 0; } .it-h { display: flex; justify-content: space-between; gap: 8px; align-items: baseline; } .it-h b { word-break: break-word; } .st { font-size: 0.74rem; font-weight: 700; text-transform: uppercase; color: var(--rg); white-space: nowrap; }
 .kv { display: grid; grid-template-columns: 108px 1fr; gap: 6px 10px; font-size: 0.88rem; } .kv span:nth-child(odd) { color: #b9a3ae; } .kv span { word-break: break-word; }
 .locs { display: grid; gap: 10px; } .loc { background: rgba(0,0,0,0.25); border: 1px solid var(--line); border-radius: 14px; padding: 10px; } .loc .t { color: var(--rg2); font-weight: 700; font-size: 0.9rem; }
 .map { width: 100%; height: 190px; border: 0; border-radius: 10px; margin: 6px 0; background: #222; } .maplink { font-size: 0.85rem; margin-right: 12px; display: inline-block; padding: 6px 0; }
 .photos { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; } .photos .ph { background: rgba(0,0,0,0.25); border-radius: 12px; padding: 6px; } .photos img { max-height: 160px; }
 .feed { max-height: 360px; overflow: auto; font-size: 0.82rem; } .feed div { padding: 5px 0; border-bottom: 1px solid rgba(255,255,255,0.06); } .feed b { color: #ff9ed2; font-weight: 600; }
 .mgmt { display: grid; gap: 8px; margin-top: 6px; } .tmbox { border-style: dashed; border-color: #ff7cc0; } .row2 { display: flex; flex-wrap: wrap; gap: 8px; } .row2 form { flex: 1 1 140px; } .row2 .b { width: 100%; }
 .adr { display: grid; grid-template-columns: 24px 1fr 90px; gap: 8px; align-items: center; margin-top: 8px; }
 .adm [hidden] { display: none !important; }
 .big { width: 100%; min-height: 58px; font-size: 1.1rem; margin: 0 0 6px; } .sendbar { margin: 0 0 12px; } .sendbar p { margin: 4px 4px 0; text-align: center; }
 .js-own-ios { background: rgba(255,47,146,0.14); border: 1px dashed rgba(255,158,210,0.6); border-radius: 14px; padding: 10px 12px; margin: 8px 0; font-size: 0.86rem; line-height: 1.45; text-align: left; } .js-own-ios ol { margin: 6px 0 0 18px; padding: 0; } .js-own-ios li { margin: 4px 0; }
 .nb { font-size: 0.78rem; font-weight: 700; } .nb.on { color: #8ff0b8; } .nb.off { color: #ff9aae; }
 .sheet { position: fixed; inset: 0; z-index: 200; background: rgba(12,0,8,0.8); backdrop-filter: blur(5px); display: flex; align-items: flex-end; justify-content: center; }
 .sheet-in { width: 100%; max-width: 560px; max-height: 94vh; overflow-y: auto; background: linear-gradient(180deg, #2b0a1d, #1c0512); border: 1px solid var(--pk); border-bottom: 0; border-radius: 24px 24px 0 0; padding: 16px 16px calc(20px + env(safe-area-inset-bottom)); box-shadow: 0 -10px 40px rgba(255,47,146,0.35); }
 .sh-h { display: flex; justify-content: space-between; align-items: center; } .sh-h h2 { margin: 0; } .sh-h .x { background: rgba(255,255,255,0.1); border: 0; color: #fff; width: 40px; height: 40px; border-radius: 50%; font-size: 1.4rem; cursor: pointer; }
 .sheet details { margin-top: 10px; } .sheet summary { cursor: pointer; color: var(--rg); font-size: 0.9rem; padding: 6px 0; }
 .statrow { display: flex; justify-content: space-between; gap: 10px; align-items: center; padding: 9px 0; border-top: 1px solid rgba(255,255,255,0.08); } .statrow:first-of-type { border-top: 0; }
 @media (min-width: 700px) { .tabs button { font-size: 0.95rem; } .tile-grid { grid-template-columns: repeat(3, 1fr); } .qa { grid-template-columns: repeat(6, 1fr); } .photos { grid-template-columns: repeat(3, 1fr); } .pun { max-width: 420px; } }
<?= rit_admin_css() ?>
</style></head><body><main class="adm">
<h1>Control App 🎀</h1>
<nav class="topnav"><a href="index.php">Owner home</a><a href="tribute-proofs.php">Tribute proofs<?= tribute_nav_badge() ?></a><a href="messages.php">Messages<?= messages_nav_badge() ?></a><a href="applications.php">Applications</a><a href="../control.php" target="_blank" rel="noopener">Member view ↗</a></nav>
<?php if ($flash): ?><div class="msg <?= $flash[0] ? 'ok' : 'err' ?>" role="status"><?= $H($flash[1]) ?>
<?php if ($pushRes && $pushRes['rows']): ?><ul style="margin:8px 0 0 18px;font-size:0.85rem"><?php foreach ($pushRes['rows'] as $row): ?><li><?= $row[2] ? '✅' : '❌' ?> <?= $H($row[0]) ?> — <?= $H($row[1]) ?></li><?php endforeach; ?></ul><?php elseif ($pushRes): ?><div class="dim">No subscribed devices to send to.</div><?php endif; ?></div><?php endif; ?>
<?= $needs($toyId > 0 ? $toyId : 0) ?>
<?php
if ($toyId > 0):
    /* ============================== ONE TOY'S FILE ============================== */
    $t = control_toy($toyId);
    $st = $pdo->prepare('SELECT id, email, display_name, created_at, last_login_at FROM members WHERE id = ?'); $st->execute([$toyId]); $mem = $st->fetch();
    if (!$t): ?><p class="dim">No Control file for that member.</p><a class="back" href="control.php">‹ All toys</a><?php else:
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
    $pc = push_count_for_member($toyId);
    $nextDue = 0; $nextLbl = '';
    foreach ($tasks as $k) { if (in_array($k['status'], ['open', 'rejected'], true)) { $d = ctl_ts($k['due_at']); if (!$nextDue || $d < $nextDue) { $nextDue = $d; $nextLbl = 'Task: ' . $k['title']; } } }
    foreach ($checks as $c) { if (!$c['answered_at']) { $d = ctl_ts($c['due_at']); if (!$nextDue || $d < $nextDue) { $nextDue = $d; $nextLbl = 'Check-in'; } } }
    $feeBad = $t['status'] === 'active' && $paid && $paid < time();
?>
<a class="back" href="control.php">‹ All toys</a>
<h2 style="font-size:1.3rem;margin-bottom:4px"><?= $H($t['handle']) ?> <?= $statusPill((string)$t['status']) ?><?= $testPill($toyId) ?></h2>
<p class="dim">WJ-<?= str_pad((string)$toyId, 5, '0', STR_PAD_LEFT) ?><?= $mem && !empty($mem['email']) ? ' · ' . $H($mem['email']) : '' ?></p>
<?php if ($t['withdraw_requested_at']): ?><div class="msg err">⚠️ They ended control on <?= $H(ctl_uk($t['withdraw_requested_at'])) ?> (UK). Process it to delete their data (auto-deleted after <?= (int)ctl_cfg_file()['withdraw_auto_days'] ?> days anyway).</div><?php endif; ?>

<div class="tile-grid">
  <div class="tile<?= $feeBad ? ' bad' : '' ?>"><span>Weekly fee</span><b><?= $paid ? ($paid < time() ? 'OVERDUE ' . $H(ctl_ago(time() - $paid)) : 'Paid to ' . $H(ctl_uk($t['paid_until'], 'D j M'))) : '—' ?></b></div>
  <div class="tile<?= $owed > 0 ? ' bad' : '' ?>"><span>Owes</span><b><?= $H(price_label(max(0, $owed))) ?></b></div>
  <div class="tile<?= $active ? ' bad' : '' ?>"><span>Lockdown</span><b><?= $active ? 'Until ' . $H(ctl_uk($active['ends_at'], 'D j, H:i')) : 'No' ?></b></div>
  <div class="tile<?= $myAlerts ? ' bad' : '' ?>"><span>Missed</span><b><?= count($myAlerts) ?></b></div>
  <div class="tile"><span>Next due</span><b><?= $nextDue ? $H(ctl_uk(gmdate('Y-m-d H:i:s', $nextDue), 'D j, H:i')) . '<small class="dim" style="display:block;font-weight:400">' . $H($nextLbl) . '</small>' : '—' ?></b></div>
  <div class="tile"><span>PIN</span><b><?= $t['pin_hash'] ? 'Set' : 'Not set' ?></b></div>
  <div class="tile" style="grid-column:1/-1"><span>Notifications</span><b><?= $pc ? '<span class="nb on">🔔 ON</span> · ' . $pc . ' phone' . ($pc === 1 ? '' : 's') : '<span class="nb off">🔕 OFF</span> <small class="dim" style="font-weight:400">they still get a pop-up when they open the app</small>' ?></b></div>
</div>
<button type="button" class="b pri big" data-send>📣 Send a notification to <?= $H($t['handle']) ?></button>

<div class="qa" id="qa">
  <button type="button" class="b" data-qa="task"><span class="em">📋</span>Task</button>
  <button type="button" class="b" data-qa="checkin"><span class="em">⏰</span>Check-in</button>
  <button type="button" class="b" data-qa="lockdown"><span class="em">🔒</span>Lockdown</button>
  <button type="button" class="b" data-qa="ping"><span class="em">📸</span>Proof ping</button>
  <button type="button" class="b" data-qa="lines"><span class="em">✍️</span>Lines</button>
  <button type="button" class="b" data-qa="fine"><span class="em">💸</span>Fine</button>
  <button type="button" class="b" data-send><span class="em">🔔</span>Notify</button>
  <?= $act('fee_paid', $toyId, '<span class="em">✅</span>Week paid') ?>
</div>

<form method="post" class="card f qpanel" data-qp="task" hidden><?= $hid($toyId) ?><input type="hidden" name="action" value="task"><h3>📋 New task</h3>
  <input name="title" maxlength="120" placeholder="What must they do?" required><textarea name="details" rows="2" maxlength="1000" placeholder="Details (optional)" style="margin-top:8px"></textarea>
  <label>Deadline</label><div class="inl"><input type="number" name="hours" value="24" min="1" max="720" inputmode="numeric"><span>hours</span></div>
  <label class="chk"><input type="checkbox" name="needs_photo" value="1" checked> Photo proof required</label><button class="b pri">Assign task</button></form>
<form method="post" class="card f qpanel" data-qp="checkin" hidden><?= $hid($toyId) ?><input type="hidden" name="action" value="checkin"><h3>⏰ New check-in</h3>
  <input name="prompt" maxlength="300" placeholder="e.g. Where are you and what are you wearing?" required>
  <label>Deadline</label><div class="inl"><input type="number" name="minutes" value="60" min="5" max="10080" inputmode="numeric"><span>minutes</span></div>
  <label class="chk"><input type="checkbox" name="needs_location" value="1"> Location required</label><button class="b pri">Send check-in</button></form>
<form method="post" class="card f qpanel" data-qp="lockdown" hidden><?= $hid($toyId) ?><input type="hidden" name="action" value="lockdown"><h3>🔒 Lockdown</h3>
  <input name="reason" maxlength="300" placeholder="Reason (they see it)">
  <label>Length</label><div class="inl"><input type="number" name="hours" value="12" min="1" max="336" inputmode="numeric"><span>hours</span></div>
  <label>Starts in</label><div class="inl"><input type="number" name="start_in" value="0" min="0" max="168" inputmode="numeric"><span>hours (0 = now)</span></div><button class="b pri">Lock them</button></form>
<form method="post" class="card f qpanel" data-qp="fine" hidden><?= $hid($toyId) ?><input type="hidden" name="action" value="ledger"><h3>💸 Fine</h3>
  <input name="amount" id="fineAmt" value="20" inputmode="decimal" placeholder="20" required>
  <div class="chips"><button type="button" data-amt="10">£10</button><button type="button" data-amt="20">£20</button><button type="button" data-amt="50">£50</button></div>
  <input name="note" maxlength="200" placeholder="Why? (optional)" style="margin-top:8px"><p class="dim" style="margin-top:6px">Adds to what they owe. Use a minus (e.g. -20) if they paid some off.</p><button class="b pri">Add fine</button></form>
<?= rit_admin_quick_forms($toyId, $csrf) ?>
<?= rit_admin_toy_html($toyId, $csrf) ?>
<details class="sec"><summary>📍 Locations <span class="cnt2"><?= count($locs) ?></span></summary><div class="inner">
<p class="dim">Only locations they sent themselves. UK time.</p>
<?php if (!$locs): ?><p class="dim">None yet.</p><?php else: ?><div class="locs"><?php foreach ($locs as $i => $l): ?>
  <div class="loc"><div class="t"><?= $H(ctl_uk($l['created_at'], 'D j M Y, H:i')) ?></div><div class="dim"><?= $H($l['source'] === 'checkin' ? 'Check-in reply' : 'Self check-in') ?><?= $l['accuracy_m'] ? ' · ±' . (int)$l['accuracy_m'] . 'm' : '' ?><?= $l['note'] !== '' ? ' · “' . $H($l['note']) . '”' : '' ?></div>
  <?= $map($l['lat'], $l['lng'], $i < 8) ?><div class="dim"><?= $H($l['lat']) ?>, <?= $H($l['lng']) ?></div></div>
<?php endforeach; ?></div><?php endif; ?></div></details>

<details class="sec"><summary>📋 Tasks <span class="cnt2"><?= count($tasks) ?></span></summary><div class="inner">
<?php if (!$tasks): ?><p class="dim">None yet.</p><?php endif; ?>
<?php foreach ($tasks as $k): $late = $k['status'] === 'open' && ctl_ts($k['due_at']) < time(); ?>
  <div class="it"><div class="it-h"><b><?= $H($k['title']) ?></b><span class="st"><?= $H($k['status']) ?></span></div>
  <?php if ((string)$k['details'] !== ''): ?><div class="dim"><?= $H($k['details']) ?></div><?php endif; ?>
  <div class="dim <?= $late ? 'hot' : '' ?>">Due <?= $H(ctl_uk($k['due_at'])) ?><?= $late ? ' · MISSED ' . $H(ctl_ago(time() - ctl_ts($k['due_at']))) : '' ?><?= $k['submitted_at'] ? ' · sent ' . $H(ctl_uk($k['submitted_at'])) : '' ?></div>
  <?= $thumb($k['media_id'] ? (int)$k['media_id'] : null, 'Task proof') ?><?php if ((string)$k['response'] !== ''): ?><div class="dim">“<?= $H($k['response']) ?>”</div><?php endif; ?>
  <?php if ($k['status'] === 'submitted'): ?><div class="two-b"><?= $act('task_review', $toyId, 'Approve ✓', 'pri', ['id' => (int)$k['id'], 'verdict' => 'approve']) ?><?= $act('task_review', $toyId, 'Reject', 'del', ['id' => (int)$k['id'], 'verdict' => 'reject']) ?></div><?php endif; ?></div>
<?php endforeach; ?></div></details>

<details class="sec"><summary>⏰ Check-ins <span class="cnt2"><?= count($checks) ?></span></summary><div class="inner">
<?php if (!$checks): ?><p class="dim">None yet.</p><?php endif; ?>
<?php foreach ($checks as $c): $miss = !$c['answered_at'] && ctl_ts($c['due_at']) < time(); ?>
  <div class="it"><div class="it-h"><b><?= $H($c['prompt']) ?></b><span class="st"><?= $c['answered_at'] ? 'answered' : ($miss ? 'missed' : 'open') ?></span></div>
  <div class="dim <?= $miss ? 'hot' : '' ?>">Due <?= $H(ctl_uk($c['due_at'])) ?><?= $c['needs_location'] ? ' · 📍 required' : '' ?><?= $miss ? ' · MISSED ' . $H(ctl_ago(time() - ctl_ts($c['due_at']))) : '' ?></div>
  <?php if ($c['answered_at']): ?><div>“<?= $H($c['response'] ?? '') ?>” <span class="dim"><?= $H(ctl_uk($c['answered_at'])) ?><?= ctl_ts($c['answered_at']) > ctl_ts($c['due_at']) ? ' · <b class="hot">late</b>' : '' ?></span></div><?php endif; ?>
  <?= $thumb($c['media_id'] ? (int)$c['media_id'] : null, 'Check-in photo') ?><?= $c['lat'] !== null ? '<div>' . $map($c['lat'], $c['lng'], false) . '</div>' : '' ?></div>
<?php endforeach; ?></div></details>

<details class="sec"><summary>🔒 Lockdowns <span class="cnt2"><?= count($locks) ?></span></summary><div class="inner">
<?php if (!$locks): ?><p class="dim">None yet.</p><?php endif; ?>
<?php foreach ($locks as $l): $now = time(); $live = !$l['ended_early_at'] && ctl_ts($l['starts_at']) <= $now && ctl_ts($l['ends_at']) > $now; ?>
  <div class="it"><div class="it-h"><b><?= $H(ctl_uk($l['starts_at'])) ?> → <?= $H(ctl_uk($l['ends_at'])) ?></b></div>
  <?php if ((string)$l['reason'] !== ''): ?><div class="dim"><?= $H($l['reason']) ?></div><?php endif; ?>
  <div><?= $live ? '<span class="hot">LOCKED NOW</span>' : ($l['ended_early_at'] ? 'Ended early' : ($l['broke_at'] ? '<span class="hot">Broke it (' . $H(ctl_uk($l['broke_at'])) . ')</span>' : ($l['obeyed_at'] ? 'Obeyed ✓' : (ctl_ts($l['starts_at']) > $now ? 'Scheduled' : '<span class="hot">Not confirmed</span>')))) ?></div>
  <?php if ($live || ctl_ts($l['starts_at']) > $now && !$l['ended_early_at']): ?><div style="margin-top:8px"><?= $act('end_lockdown', $toyId, 'End now', 'sm', ['id' => (int)$l['id']]) ?></div><?php endif; ?></div>
<?php endforeach; ?></div></details>

<details class="sec"><summary>💸 Money <span class="cnt2<?= $owed > 0 ? ' hotc' : '' ?>"><?= $H(price_label(max(0, $owed))) ?> owed</span></summary><div class="inner">
<h3>Ledger</h3>
<?php if (!$ledger): ?><p class="dim">Clean slate.</p><?php endif; ?>
<?php foreach ($ledger as $l): ?><div class="it"><div class="it-h"><span><?= $H($l['note']) ?><span class="dim"> · <?= $H(ctl_uk($l['created_at'], 'j M H:i')) ?></span></span><b class="<?= (float)$l['amount_gbp'] > 0 ? 'hot' : 'gold' ?>"><?= (float)$l['amount_gbp'] > 0 ? '+' : '−' ?><?= $H(price_label(abs((float)$l['amount_gbp']))) ?></b></div></div><?php endforeach; ?>
<?= rit_admin_receipts_html($toyId, $csrf) ?>
<h3 style="margin-top:14px">Payments &amp; proofs</h3>
<?php if (!$proofs): ?><p class="dim">None yet.</p><?php endif; ?>
<?php foreach ($proofs as $p): ?><div class="it"><div class="it-h"><b><?= $H(CTL_PROOF_KINDS[$p['kind']] ?? $p['kind']) ?><?= $p['addon_key'] ? ' · ' . $H($p['addon_key']) : '' ?> <span class="gold"><?= $H(price_label((float)$p['amount_gbp'])) ?></span></b><span class="st"><?= $H($p['status']) ?></span></div>
  <div class="dim"><?= $H(ctl_uk($p['created_at'])) ?><?= $p['note'] !== '' ? ' · ' . $H($p['note']) : '' ?></div><?= $thumb($p['media_id'] ? (int)$p['media_id'] : null, 'Proof') ?>
  <?php if ($p['status'] === 'pending'): ?><div class="two-b"><?= $act('approve_proof', $toyId, 'Approve ✓', 'pri', ['id' => (int)$p['id']]) ?><?= $act('reject_proof', $toyId, 'Reject', 'del', ['id' => (int)$p['id']]) ?></div><?php endif; ?></div><?php endforeach; ?>
<form method="post" class="f" style="margin-top:14px"><?= $hid($toyId) ?><input type="hidden" name="action" value="buyout"><h3>🗝️ Buyout</h3>
  <p class="dim">Now <?= $H(price_label((float)($t['buyout_amount'] ?? ctl_price('buyout')))) ?><?= $t['buyout_deadline'] ? ' · window ends ' . $H(ctl_uk($t['buyout_deadline'])) : '' ?></p>
  <label>Price £</label><input name="amount" value="<?= $H(number_format((float)($t['buyout_amount'] ?? ctl_price('buyout')), 2, '.', '')) ?>" inputmode="decimal">
  <label>Window (days from now, 0 = no countdown)</label><input type="number" name="days" value="30" min="0" max="365" inputmode="numeric"><button class="b">Update buyout</button></form>
</div></details>

<details class="sec"><summary>📸 Photos <span class="cnt2"><?= count($photos) ?></span></summary><div class="inner">
<?php if (!$photos): ?><p class="dim">None yet.</p><?php else: ?><div class="photos"><?php foreach ($photos as $ph): ?><div class="ph"><?= $thumb((int)$ph['id'], $ph['kind']) ?><div class="dim"><?= $H($ph['kind']) ?> · <?= $H(ctl_uk($ph['created_at'], 'j M H:i')) ?></div>
  <?= $act('delete_media', $toyId, 'Delete', 'del sm', ['id' => (int)$ph['id']], 'Delete this photo?') ?></div><?php endforeach; ?></div><?php endif; ?></div></details>

<details class="sec"><summary>🗂️ Profile &amp; device</summary><div class="inner">
  <div class="kv">
    <span>Member</span><span><?= $H($mem['email'] ?? '(deleted)') ?><?= !empty($mem['display_name']) ? ' · ' . $H($mem['display_name']) : '' ?></span>
    <span>Enrolled</span><span><?= $H(ctl_uk($t['enrolled_at'])) ?></span>
    <span>Consented</span><span><?= $H(ctl_uk($t['consent_at'])) ?></span>
    <span>Buyout</span><span class="gold"><?= $H(price_label((float)($t['buyout_amount'] ?? ctl_price('buyout')))) ?><?= $t['buyout_deadline'] ? ' · ends ' . $H(ctl_uk($t['buyout_deadline'])) : '' ?></span>
    <span>Kidslox tier</span><span><?= ctl_ts($t['kidslox_until']) > time() ? 'Until ' . $H(ctl_uk($t['kidslox_until'])) : 'No' ?></span>
    <span>Last login</span><span><?= $H(ctl_uk($mem['last_login_at'] ?? null)) ?></span>
  </div>
  <h3 style="margin-top:14px">Selfie</h3><?= $selfies ? $thumb((int)$selfies[0]['id'], 'Selfie') . '<p class="dim">' . $H(ctl_uk($selfies[0]['created_at'])) . ' · ' . count($selfies) . ' on file</p>' : '<p class="dim">No selfie yet.</p>' ?>
  <h3 style="margin-top:14px">Device</h3><?php if ($dev): ?><div class="kv"><?php foreach (['model' => 'Model', 'os' => 'OS', 'network' => 'Network', 'screen_time' => 'Screen time', 'apps' => 'Apps', 'notes' => 'Notes', 'user_agent' => 'Browser'] as $k => $l): if (($dev[$k] ?? '') === '') { continue; } ?><span><?= $l ?></span><span><?= $H($dev[$k]) ?></span><?php endforeach; ?><span>Updated</span><span><?= $H(ctl_uk($dev['updated'] ?? null)) ?></span></div><?php else: ?><p class="dim">No device details yet.</p><?php endif; ?>
</div></details>

<details class="sec"><summary>🔐 Private notes</summary><div class="inner"><form method="post" class="f"><?= $hid($toyId) ?><input type="hidden" name="action" value="notes"><textarea name="notes" rows="4" maxlength="5000" placeholder="Only you see this."><?= $H($t['notes'] ?? '') ?></textarea><button class="b pri">Save notes</button></form></div></details>

<details class="sec"><summary>📜 History <span class="cnt2"><?= count($events) ?></span></summary><div class="inner"><div class="feed"><?php foreach ($events as $ev): ?><div><span class="dim"><?= $H(ctl_uk($ev['created_at'], 'j M H:i')) ?></span> <b><?= $H(str_replace('_', ' ', $ev['event'])) ?></b> <?= $H($ev['detail']) ?></div><?php endforeach; ?></div></div></details>

<details class="sec"><summary>⚙️ Manage</summary><div class="inner"><div class="mgmt">
  <?php if ($t['status'] === 'pending'): ?><?= $act('activate', $toyId, 'Activate manually', 'gold') ?><?php endif; ?>
  <?= $act('reset_pin', $toyId, 'Reset PIN') ?>
  <?= $act('release', $toyId, 'Release (they bought freedom) 🗝️', '', [], 'Release them? This wipes their file (photos, locations, history). They bought their freedom.', false) ?>
  <?php if ($t['withdraw_requested_at']): ?><?= $act('process_withdraw', $toyId, 'Process withdrawal &amp; delete', 'del', [], 'Delete all their Control data now?', false) ?><?php endif; ?>
  <?= $act('delete_toy', $toyId, 'Delete file for good', 'del', [], 'Delete this whole toy file for good?', false) ?>
</div></div></details>
<?php endif;

else:
    /* ============================== OVERVIEW ============================== */
    $toys = $pdo->query("SELECT t.*, (SELECT COALESCE(SUM(amount_gbp),0) FROM control_ledger l WHERE l.member_id = t.member_id) AS owed,
        (SELECT MAX(created_at) FROM control_locations c WHERE c.member_id = t.member_id) AS last_loc
        FROM control_toys t ORDER BY FIELD(t.status,'active','pending','withdrawn','released'), t.updated_at DESC LIMIT 500")->fetchAll();
    $missedBy = [];
    foreach ($alerts as $al) { $missedBy[$al['member_id']] = ($missedBy[$al['member_id']] ?? 0) + 1; }
    $nextOf = [];
    foreach ($pdo->query("SELECT member_id, MIN(due_at) d FROM control_tasks WHERE status IN ('open','rejected') GROUP BY member_id")->fetchAll() as $r) { $nextOf[(int)$r['member_id']] = ['t' => ctl_ts($r['d']), 'l' => 'task']; }
    foreach ($pdo->query('SELECT member_id, MIN(due_at) d FROM control_checkins WHERE answered_at IS NULL GROUP BY member_id')->fetchAll() as $r) { $mm = (int)$r['member_id']; $d = ctl_ts($r['d']); if (!isset($nextOf[$mm]) || $d < $nextOf[$mm]['t']) { $nextOf[$mm] = ['t' => $d, 'l' => 'check-in']; } }
    $pa = (int)$pdo->query("SELECT COUNT(DISTINCT s.member_id) FROM push_subscriptions s JOIN control_toys t ON t.member_id = s.member_id AND t.status = 'active' WHERE s.member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchColumn();
    $pm = (int)$pdo->query('SELECT COUNT(DISTINCT member_id) FROM push_subscriptions WHERE member_id NOT IN (SELECT id FROM members WHERE is_test = 1)')->fetchColumn();
?>
<div class="sendbar"><button type="button" class="b pri big" data-send>📣 Send a notification</button>
  <form method="post" onsubmit="return confirm('Proof ping ALL enrolled toys now? They get a code and the clock starts.')"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="rit_ping"><input type="hidden" name="audience" value="all"><button class="b gold big">📸 Proof ping all toys</button></form>
  <p class="dim">This phone: <span class="js-own-pill nb off">checking…</span> · saved devices: <?= (int)$ownerDevs ?></p>
  <button type="button" class="b pri big js-own-btn" hidden style="margin-top:8px">Turn on notifications 🔔</button>
  <div class="js-own-ios" hidden><b>iPhone: 3 quick steps</b><ol><li>In <b>Safari</b> on this page tap Share ⬆️ → <b>Add to Home Screen</b> → Add.</li><li>Open <b>Jorja Admin</b> from the new icon (not Safari) and log in again.</li><li>Tap the pink <b>Turn on notifications</b> button, then <b>Allow</b>. Once. After that it just works.</li></ol></div>
  <p class="dim js-own-msg" aria-live="polite"></p></div>
<div class="tabs" role="tablist">
  <button type="button" role="tab" data-tab="toys" aria-selected="true">🗂️ Toys <span class="n">(<?= count($toys) ?>)</span></button>
  <button type="button" role="tab" data-tab="push" aria-selected="false">🔔 Notify</button>
  <button type="button" role="tab" data-tab="settings" aria-selected="false">⚙️ Settings</button>
  <button type="button" role="tab" data-tab="testmode" aria-selected="false">🧪 Test</button>
</div>

<section class="panel" id="p-toys" data-panel="toys">
<?php if (!$toys): ?><p class="dim">No toys yet. Enrolment is at worshipjorja.co.uk/control.php.</p><?php endif; ?>
<?php foreach ($toys as $t): $paid = ctl_ts($t['paid_until']); $od = $t['status'] === 'active' && $paid < time(); $mid = (int)$t['member_id']; $mc = (int)($missedBy[$mid] ?? 0); $nx = $nextOf[$mid] ?? null; ?>
  <a class="card toy<?= in_array($t['status'], ['withdrawn', 'released'], true) ? ' dimmed' : '' ?>" href="?toy=<?= $mid ?>">
    <div class="tn"><?= $H($t['handle']) ?> <?= $statusPill((string)$t['status']) ?><?= $testPill($mid) ?><?= $mc ? ' <span class="miss-b">' . $mc . ' missed</span>' : '' ?></div>
    <div class="tm">
      <?php if ($t['status'] === 'active'): ?><span class="<?= $od ? 'hot' : '' ?>"><?= $od ? 'Fee OVERDUE ' . $H(ctl_ago(time() - $paid)) : 'Paid to ' . $H(ctl_uk($t['paid_until'], 'j M')) ?></span><?php endif; ?>
      <?php if ((float)$t['owed'] > 0): ?><span class="hot">Owes <?= $H(price_label((float)$t['owed'])) ?></span><?php endif; ?>
      <?php if ($nx): ?><span>Next: <?= $H($nx['l']) ?> <?= $H(ctl_uk(gmdate('Y-m-d H:i:s', $nx['t']), 'D j, H:i')) ?></span><?php endif; ?>
      <span><?= $notifBadge($mid) ?></span>
      <?php if ($t['last_loc']): ?><span>📍 <?= $H(ctl_uk($t['last_loc'], 'j M H:i')) ?></span><?php endif; ?>
    </div><span class="chev">›</span></a>
<?php endforeach; ?>
<?= rit_admin_feed_html() ?>
</section>

<section class="panel" id="p-push" data-panel="push" hidden>
<div class="card"><h2>🔔 Notifications</h2>
  <div class="statrow"><span>Your phone</span><b><?= $ownerDevs ? '<span class="nb on">🔔 ON</span> · ' . $ownerDevs . ' device' . ($ownerDevs === 1 ? '' : 's') : '<span class="nb off">🔕 OFF</span>' ?></b></div>
  <div id="ownerPush" data-key="<?= $H($v['public'] ?? '') ?>" data-csrf="<?= $H($csrf) ?>" style="margin-top:8px">
    <p class="dim">This phone: <span class="js-own-pill nb off">checking…</span></p>
    <button type="button" class="b gold js-own-btn" id="ownerPushBtn" style="width:100%" hidden>Turn on notifications on this phone 🔔</button>
    <div class="js-own-ios" hidden><b>iPhone: 3 quick steps</b><ol><li>In <b>Safari</b> tap Share ⬆️ → <b>Add to Home Screen</b> → Add.</li><li>Open <b>Jorja Admin</b> from the new icon and log in again.</li><li>Tap <b>Turn on notifications</b>, then <b>Allow</b>. Once.</li></ol></div>
    <p class="dim js-own-msg" aria-live="polite" style="margin-top:8px"></p>
  </div>
  <button type="button" class="b pri big" data-send data-aud="me" style="margin-top:6px">Send myself a test</button>
  <p class="dim">iPhone: it only works from the home-screen icon (Safari → Share → Add to Home Screen), not from a Safari tab. Tap once, then you can send any time.</p>
  <?php if ($ownerDevs): ?><form method="post" onsubmit="return confirm('Forget all your saved devices? You will need to tap Turn on notifications again.')"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="owner_push_reset"><button class="b" style="width:100%;margin-top:6px">Forget all my devices (fixes “wrong device count”)</button></form><?php endif; ?>
</div>
<div class="card"><h3>Who has notifications on</h3>
  <?php if (!$toys): ?><p class="dim">No toys yet.</p><?php endif; ?>
  <?php foreach ($toys as $tt): $tc = $pushBy[(int)$tt['member_id']] ?? 0; ?><a class="statrow" href="?toy=<?= (int)$tt['member_id'] ?>" style="text-decoration:none"><span><?= $H($tt['handle']) ?><?= $testPill((int)$tt['member_id']) ?></span><b><?= $tc ? '<span class="nb on">🔔 ON</span> · ' . $tc . ' phone' . ($tc === 1 ? '' : 's') : '<span class="nb off">🔕 OFF</span>' ?></b></a><?php endforeach; ?>
  <p class="dim" style="margin-top:8px">OFF = they haven't tapped 🔔 Turn on notifications in the app yet. They still get your message as a pink pop-up whenever they open the app.</p>
</div>
<?php $plog = $pdo->query('SELECT * FROM push_log ORDER BY id DESC LIMIT 8')->fetchAll(); if ($plog): ?>
<details class="sec"><summary>Recent sends <span class="cnt2"><?= count($plog) ?></span></summary><div class="inner"><?php foreach ($plog as $pl): ?><div class="it"><div class="it-h"><b><?= $H($pl['title']) ?></b><span><?= (int)$pl['ok_count'] ?> ✅ <?= (int)$pl['fail_count'] ? (int)$pl['fail_count'] . ' ❌' : '' ?></span></div><div class="dim"><?= $H(ctl_uk($pl['created_at'], 'j M H:i')) ?> · <?= $H($pl['audience']) ?><?= $pl['member_id'] ? ' #' . (int)$pl['member_id'] : '' ?><?= (int)$pl['removed_count'] ? ' · ' . (int)$pl['removed_count'] . ' removed' : '' ?></div></div><?php endforeach; ?></div></details>
<?php endif; ?>
</section>

<section class="panel" id="p-settings" data-panel="settings" hidden>
<form method="post" class="card f"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="settings"><h2>⚙️ Prices &amp; links</h2>
  <?php foreach (['enrol' => 'Enrolment (covers week 1)', 'weekly' => 'Weekly control', 'buyout' => 'Buyout'] as $k => $l): ?><label><?= $l ?> £</label><input name="price_<?= $k ?>" value="<?= $H($S['prices'][$k]) ?>" inputmode="decimal"><?php endforeach; ?>
  <h3 style="margin-top:16px">Throne links</h3>
  <?php foreach (['enrol' => 'Enrolment', 'weekly' => 'Weekly fee', 'buyout' => 'Buyout', 'addons' => 'Add-ons / owed'] as $k => $l): ?><label><?= $l ?></label><input name="link_<?= $k ?>" value="<?= $H($S['links'][$k]) ?>" placeholder="https://throne.com/worshipjorja/item/..." inputmode="url" autocapitalize="off"><?php endforeach; ?>
  <p class="dim" style="margin-top:8px">Blank = default from config. Invalid links fall back to https://throne.com/worshipjorja</p>
  <h3 style="margin-top:16px">Add-ons</h3>
  <?php foreach ($S['addons'] as $k => $ad): ?><div class="adr"><input type="checkbox" name="addon_on_<?= $k ?>" value="1"<?= ($ad['enabled'] ?? true) ? ' checked' : '' ?> aria-label="On"><div><span class="dim"><?= $H($ad['emoji']) ?></span><input name="addon_label_<?= $k ?>" value="<?= $H($ad['label']) ?>"></div><div><span class="dim">£</span><input name="addon_price_<?= $k ?>" value="<?= $H($ad['price']) ?>" inputmode="decimal"></div></div><?php endforeach; ?>
  <button class="b pri">Save</button></form>
<?= rit_admin_settings_html($csrf) ?>
</section>

<section class="panel" id="p-testmode" data-panel="testmode" hidden>
<div class="card tmbox"><h2>🧪 Test mode</h2>
<p class="dim">Try the whole Control App as a fake toy. It's hidden from member lists, stats and alerts, and never gets emails or broadcasts.</p>
<?php if (!$tmId): ?>
  <?= $act('test_create', 0, 'Create test toy 🧪', 'pri', [], '', false) ?>
<?php else: $tst = $tmToy['status'] ?? 'not enrolled'; ?>
  <p>Test Toy 🧪 · <b><?= $H(strtoupper((string)$tst)) ?></b> · <?= push_count_for_member($tmId) ?> device(s) subscribed<?= $tmToy ? ' · <a href="?toy=' . $tmId . '">open its toy file ›</a>' : '' ?></p>
  <div class="row2">
    <form method="post" target="_blank"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_view"><button class="b pri">View as test toy ↗</button></form>
    <form method="post"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_skip"><button class="b gold">Skip to approved</button></form>
  </div><div class="row2" style="margin-top:8px">
    <form method="post" onsubmit="return confirm('Reset the test toy? Its Control data and notification subscriptions are wiped.');"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_reset"><button class="b">Reset test toy</button></form>
    <form method="post" onsubmit="return confirm('Delete the test toy completely?');"><input type="hidden" name="csrf" value="<?= $H($csrf) ?>"><input type="hidden" name="action" value="test_delete"><button class="b del">Delete test toy</button></form>
  </div>
  <p class="dim" style="margin-top:10px">"View as" opens a new tab and you stay logged in here. Its proofs show up in "Needs you now", tagged TEST.</p>
<?php endif; ?>
  <p class="dim" style="margin-top:12px">To test notifications on your own phone, use the <b>Notify</b> tab.</p>
<?php if ($tmAlerts): ?>
  <div style="margin-top:12px"><b class="hot">🧪 TEST alerts (<?= count($tmAlerts) ?>)</b>
  <?php foreach ($tmAlerts as $a): ?><div class="dim">· <?= $H($a['label']) ?> · <?= $H(ctl_ago((int)$a['overdue'])) ?> late</div><?php endforeach; ?></div>
<?php endif; ?>
</div>
</section>
<?php endif; ?>
<?php
$sheetToy = $toyId > 0 && !empty($t) && is_array($t);
$allMembers = (int)$pdo->query("SELECT COUNT(*) FROM members WHERE is_test = 0 AND role <> 'owner'")->fetchColumn();
$paN = (int)($pa ?? 0); $pmN = (int)($pm ?? 0);
?>
<div class="sheet" id="sendSheet" hidden><div class="sheet-in">
<form method="post" class="f" id="sendForm">
  <div class="sh-h"><h2>📣 Send a notification</h2><button type="button" class="x" data-close aria-label="Close">×</button></div>
  <?php if ($sheetToy): ?><?= $hid($toyId) ?><input type="hidden" name="audience" value="toy">
  <p style="margin-top:8px">To: <b><?= $H($t['handle']) ?></b> · <?= $pc ? '<span class="nb on">🔔 ON</span> (' . $pc . ' phone' . ($pc === 1 ? '' : 's') . ')' : '<span class="nb off">🔕 OFF</span> <span class="dim">· they’ll see it as a pop-up when they open the app</span>' ?></p>
  <?php else: ?><input type="hidden" name="csrf" value="<?= $H($csrf) ?>">
  <label>Send to</label><select name="audience" id="aud"><option value="active">All enrolled toys (<?= $paN ?> with notifications on)</option><option value="members">Everyone with an account (<?= $allMembers ?> members, <?= $pmN ?> with notifications on)</option><option value="me">Just me (test on my phone)</option></select>
  <?php endif; ?>
  <input type="hidden" name="action" value="push_send">
  <label>Message</label><textarea name="message" rows="3" maxlength="200" required placeholder="Type what you want them to see…"></textarea>
  <label>Title <span class="dim">(optional)</span></label><input name="title" maxlength="80" placeholder="Worship Jorja 🎀">
  <label class="chk" id="confirmAll" hidden><input type="checkbox" name="confirm_all" value="1"> Yes, send to everyone</label>
  <details><summary>Presets &amp; link</summary><select class="js-tpl"><option value="">Pick a preset…</option></select><label>Opens (default /control.php)</label><input name="url" maxlength="300" value="/control.php"></details>
  <button class="b pri big" style="margin-top:12px">Send now 🔔</button>
  <p class="dim" style="text-align:center">Pops up on phones with notifications on. Everyone else sees it as a pink pop-up the next time they open the app.</p>
</form></div></div>
<script>(function(){var T=[
['Check in NOW 📍','Phone out. Check in. Now. Don’t make me ask twice.','/control.php'],
['Your tribute’s late, pathetic','Your weekly fee is overdue. Pay up before I get creative.','/control.php'],
['Lockdown starts in 10 mins','Lockdown in 10 minutes. Say goodbye to your phone, toy.','/control.php'],
['New task 📋','There’s a new task in your toy file. The deadline’s ticking.','/control.php'],
['Good toy 🎀','Proud of you. Don’t let it go to your head.','/control.php'],
['Kneel NOW 🧎','Today’s kneel photo isn’t in yet. Knees on the floor, phone up, send it.','/control.php'],
['Worship lines due ✍️','Your worship lines are due today. Make them good, toy.','/control.php'],
['Mantra time 🕯️','Today’s mantra is waiting. Type it exactly.','/control.php'],
['Receipt due 🧾','This week’s spend receipt is due. Amount and proof. Now.','/control.php'],
['I’m watching 👀','I can feel you not obeying. Open your file.','/control.php'],
['New post 🎀','I’ve just dropped something. Go and worship it.','/']
];document.querySelectorAll('.js-tpl').forEach(function(sel){T.forEach(function(t,i){var o=document.createElement('option');o.value=i;o.textContent=t[0];sel.appendChild(o)});sel.addEventListener('change',function(){var f=sel.form,t=T[sel.value];if(!t)return;f.title.value=t[0];f.message.value=t[1];f.url.value=t[2]})});})();</script>
<script>(function(){
// Tabs (overview): remembers the last tab; #testmode from "Exit test" opens Test.
var tabs=[].slice.call(document.querySelectorAll('[data-tab]')), panels=[].slice.call(document.querySelectorAll('[data-panel]'));
if(tabs.length){
  function show(n){ if(!panels.some(function(p){return p.getAttribute('data-panel')===n;})) n='toys';
    tabs.forEach(function(b){b.setAttribute('aria-selected',b.getAttribute('data-tab')===n?'true':'false');});
    panels.forEach(function(p){p.hidden=p.getAttribute('data-panel')!==n;});
    try{sessionStorage.setItem('wjCtlTab',n);}catch(e){} }
  tabs.forEach(function(b){b.addEventListener('click',function(){show(b.getAttribute('data-tab'));});});
  var h=(location.hash||'').replace('#',''), s=''; try{s=sessionStorage.getItem('wjCtlTab')||'';}catch(e){}
  show(h||s||'toys');
}
// Toy page: quick-action buttons open one form at a time
var qb=[].slice.call(document.querySelectorAll('[data-qa]')), qp=[].slice.call(document.querySelectorAll('[data-qp]'));
qb.forEach(function(b){b.addEventListener('click',function(){var n=b.getAttribute('data-qa'), was=!qp.filter(function(p){return p.getAttribute('data-qp')===n;})[0].hidden;
  qp.forEach(function(p){p.hidden=true;}); qb.forEach(function(x){x.classList.remove('on');});
  if(!was){var p=qp.filter(function(p){return p.getAttribute('data-qp')===n;})[0]; p.hidden=false; b.classList.add('on'); var i=p.querySelector('input:not([type=hidden]),textarea'); p.scrollIntoView({behavior:'smooth',block:'nearest'});}
});});
var sheet=document.getElementById('sendSheet');
if(sheet){
  function openSheet(aud){ var a=document.getElementById('aud'); if(a&&aud){a.value=aud; a.dispatchEvent(new Event('change'));} sheet.hidden=false; document.body.style.overflow='hidden'; setTimeout(function(){sheet.querySelector('textarea').focus();},60); }
  function closeSheet(){ sheet.hidden=true; document.body.style.overflow=''; }
  document.querySelectorAll('[data-send]').forEach(function(b){b.addEventListener('click',function(){openSheet(b.getAttribute('data-aud'));});});
  sheet.addEventListener('click',function(e){ if(e.target===sheet||e.target.hasAttribute('data-close')) closeSheet(); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape'&&!sheet.hidden) closeSheet(); });
  var aud=document.getElementById('aud'), ca=document.getElementById('confirmAll');
  if(aud&&ca){ aud.addEventListener('change',function(){ ca.hidden=aud.value!=='members'; }); }
}
document.querySelectorAll('.chips button').forEach(function(c){c.addEventListener('click',function(){document.getElementById('fineAmt').value=c.getAttribute('data-amt');});});
})();</script>
</main>
<script src="../js/owner-push.js?v=1" defer></script>
</body></html>
