<?php
// My account: details, change password, delete account.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$m = member_current();
if (!$m) { header('Location: login.php?next=account'); exit; }

$notice = '';
$error = '';
$errBox = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $act = (string)($_POST['action'] ?? '');
        $pdo = db();
        $st = $pdo->prepare('SELECT password_hash FROM members WHERE id = ?');
        $st->execute([$m['id']]);
        $hash = (string)$st->fetchColumn();
        $eh = email_hash((string)$m['email']);
        if (!same_origin_ok() || !csrf_ok()) {
            $error = 'Your session timed out. Please try again.';
        } elseif (rate_count('macct', 900, $eh) >= 8) {
            $error = 'Too many attempts. Please wait 15 minutes and try again.';
        } elseif (!password_verify((string)($_POST['current'] ?? ''), $hash)) {
            rate_record_for('macct', $eh);
            $error = 'Your current password was not right.'; $errBox = $act;
        } elseif ($act === 'password') {
            $new = (string)($_POST['password'] ?? '');
            if (($pwErr = pw_problem($new, (string)$m['email'])) !== null) { $error = $pwErr; $errBox = $act; }
            else {
                // Sign out every other device, keep this one.
                $pdo->prepare('UPDATE members SET password_hash = ?, session_ver = session_ver + 1 WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $m['id']]);
                $_SESSION['sv'] = (int)$m['session_ver'] + 1;
                $notice = 'Password changed.';
            }
        } elseif ($act === 'delete') {
            if (is_owner($m)) { $error = 'The owner account cannot be deleted from here.'; $errBox = $act; }
            elseif (($_POST['confirm'] ?? '') !== '1') { $error = 'Please tick the box to confirm.'; $errBox = $act; }
            else {
                goon_delete_for_member((int)$m['id']);
                confessions_delete_for_member((int)$m['id']);
                kneeling_delete_for_member((int)$m['id']);
                tribute_delete_for_member((int)$m['id']);
                messages_delete_for_member((int)$m['id']);
                require_once __DIR__ . '/private/control_lib.php';
                control_delete_for_member((int)$m['id']);
                $pdo->prepare('DELETE FROM members WHERE id = ?')->execute([$m['id']]);
                // Also stop marketing emails to this address (the address stays on file only as "unsubscribed").
                $pdo->prepare('UPDATE subscribers SET unsubscribed_at = ? WHERE email = ? AND unsubscribed_at IS NULL')->execute([now_utc(), $m['email']]);
                member_session_clear();
                header('Location: login.php?deleted=1');
                exit;
            }
        }
    } catch (Throwable $ex) {
        error_log('account error: ' . $ex->getMessage());
        $error = 'Something went wrong on our side. Please try again in a moment.';
    }
}
page_head('My account');
$joined = date('j M Y', strtotime((string)$m['created_at'] . ' UTC'));
?>
    <h1>My account</h1>
    <p class="store-sub">Hi<?= $m['display_name'] !== '' ? ' ' . e((string)$m['display_name']) : '' ?> 💖</p>
    <div class="store-card">
        <?php if ($notice !== ''): ?><div class="st-alert ok" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error !== '' && $errBox === ''): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <div class="acct-row"><span>Email</span><span><?= e((string)$m['email']) ?></span></div>
        <div class="acct-row"><span>Member since</span><span><?= e($joined) ?></span></div>
        <?php
        $vb = tribute_badge((int)$m['id']);
        $vp = $vb ? null : tribute_pending((int)$m['id']);
        $ld = static fn(string $u): string => (new DateTimeImmutable($u, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/London'))->format('j M Y');
        ?>
        <div class="acct-row"><span>Status</span><span>
            <?php if ($vb): ?><span class="wj-vbadge">👑 VERIFIED · <?= e($vb['emoji']) ?> <?= e(strtoupper($vb['label'])) ?></span>
            <?php elseif ($vp): ?><span class="wj-vpending">⏳ Pending verification</span>
            <?php else: ?>Not verified · <a href="apply.php#already-tributed">Claim your badge 👑</a><?php endif; ?>
        </span></div>
        <?php if ($vb): ?><div class="acct-row"><span>Verified</span><span><?= e($ld((string)$vb['granted_at'])) ?> · <a href="apply.php#already-tributed">View badge</a></span></div><?php endif; ?>
        <?= push_optin_html('account') ?>
        <a class="st-btn" href="freebies.php">GO TO FREEBIES 🎁</a>
        <a class="st-btn alt" href="my-stats.php">My goon stats &amp; badges</a>
        <a class="st-btn alt" href="confessions.php">Confession wall</a>
        <?php $mu = is_owner($m) ? 0 : messages_unread_for_member((int)$m['id']); ?>
        <?php if (is_owner($m)): ?><a class="st-btn alt" href="admin/messages.php">Member messages 💌</a><?php else: ?><a class="st-btn alt" href="messages.php">Messages 💌<?= $mu > 0 ? ' (' . $mu . ' new ' . ($mu === 1 ? 'reply' : 'replies') . ')' : '' ?></a><?php endif; ?>
        <a class="st-btn alt" href="<?= is_owner($m) ? 'admin/control.php' : 'control.php' ?>">Control App 🎀📱</a>
        <a class="st-btn alt" href="kneeling-wall.php">The Kneeling Wall 🧎</a>
        <a class="st-btn alt" href="my-videos.php">My unlocked videos</a>
        <?php if (is_owner($m)): ?><a class="st-btn alt" href="admin/">Owner tools</a><?php endif; ?>
        <form method="post" action="logout.php"><?= csrf_field() ?><button class="st-btn alt" type="submit">Log out</button></form>

        <details class="acct-more"<?= $errBox === 'password' ? ' open' : '' ?>>
            <summary>Change password</summary>
            <?php if ($errBox === 'password'): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="account.php" novalidate>
                <?= csrf_field() ?><input type="hidden" name="action" value="password">
                <label class="st-label" for="aCur">Current password</label>
                <input class="st-input" id="aCur" name="current" type="password" maxlength="200" autocomplete="current-password" required>
                <label class="st-label" for="aNew">New password</label>
                <input class="st-input" id="aNew" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                <button class="st-btn" type="submit">SAVE NEW PASSWORD</button>
            </form>
        </details>
        <details class="acct-more"<?= $errBox === 'delete' ? ' open' : '' ?>>
            <summary>Delete my account</summary>
            <?php if ($errBox === 'delete'): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
            <p class="st-fine">This permanently deletes your account and logs you out everywhere. It also stops any marketing emails to this address.</p>
            <form method="post" action="account.php" novalidate>
                <?= csrf_field() ?><input type="hidden" name="action" value="delete">
                <label class="st-label" for="aDel">Your password</label>
                <input class="st-input" id="aDel" name="current" type="password" maxlength="200" autocomplete="current-password" required>
                <label class="st-consent" for="aDelOk"><input type="checkbox" id="aDelOk" name="confirm" value="1"><span>Yes, delete my account for good.</span></label>
                <button class="st-btn danger" type="submit">DELETE MY ACCOUNT</button>
            </form>
        </details>
    </div>
<?php page_foot();
