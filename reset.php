<?php
// Choose a new password from an emailed one-hour link.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

member_session_start();
$token = (string)($_POST['t'] ?? $_GET['t'] ?? '');
$valid = false;
$row = null;
$error = '';
try {
    if (preg_match('/^[a-f0-9]{64}$/', $token)) {
        $st = db()->prepare('SELECT id, email FROM members WHERE reset_hash = ? AND reset_expires_at > UTC_TIMESTAMP()');
        $st->execute([hash('sha256', $token)]);
        $row = $st->fetch() ?: null;
        $valid = $row !== null;
    }
    if ($valid && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $pw = (string)($_POST['password'] ?? '');
        if (!same_origin_ok() || !csrf_ok()) {
            $error = 'Your session timed out. Please try again.';
        } elseif (rate_count('mresetuse', 3600, ip_hash()) >= 10) {
            $error = 'Too many attempts. Please try again later.';
        } elseif ($pw !== (string)($_POST['password2'] ?? '')) {
            rate_record('mresetuse');
            $error = "Those passwords don't match.";
        } elseif (($pwErr = pw_problem($pw, (string)$row['email'])) !== null) {
            $error = $pwErr;
        } else {
            // New password; the link dies; every existing login for this account is signed out.
            db()->prepare('UPDATE members SET password_hash = ?, reset_hash = NULL, reset_expires_at = NULL, session_ver = session_ver + 1 WHERE id = ?')
                ->execute([password_hash($pw, PASSWORD_DEFAULT), $row['id']]);
            header('Location: login.php?reset=1');
            exit;
        }
    }
} catch (Throwable $ex) {
    error_log('reset error: ' . $ex->getMessage());
    $error = 'Something went wrong on our side. Please try again in a moment.';
}
page_head('Choose a new password');
?>
    <h1>New password</h1>
<?php if (!$valid): ?>
    <div class="store-card">
        <div class="st-alert" role="alert">This reset link isn't valid or has expired.</div>
        <a class="st-btn" href="forgot.php">GET A NEW LINK</a>
    </div>
<?php else: ?>
    <p class="store-sub">Pick something you'll remember 💖</p>
    <div class="store-card">
        <?php if ($error !== ''): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="reset.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="t" value="<?= e($token) ?>">
            <label class="st-label" for="rPw">New password</label>
            <input class="st-input" id="rPw" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            <label class="st-label" for="rPw2">Repeat it</label>
            <input class="st-input" id="rPw2" name="password2" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            <p class="st-hint">At least 8 characters.</p>
            <button class="st-btn" type="submit">SAVE NEW PASSWORD</button>
        </form>
    </div>
<?php endif;
page_foot();
