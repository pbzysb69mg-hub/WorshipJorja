<?php
// "Forgot password": emails a one-hour reset link. Always gives the same reply so it can't be used to find out who has an account.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

member_session_start();
$msg = '';
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $h = ip_hash();
        $eh = email_hash($email);
        if (!same_origin_ok() || !csrf_ok()) {
            $error = 'Your session timed out. Please try again.';
        } elseif (!valid_email($email)) {
            $error = 'Please enter a valid email address.';
        } elseif (rate_count('mreset', 3600, $h) >= 5 || rate_count('mresetem', 3600, $eh) >= 3 || rate_count('mreset', 3600) >= 30) {
            $error = 'Too many requests. Please try again later.';
        } else {
            rate_record('mreset');
            rate_record_for('mresetem', $eh);
            $msg = "If there's an account for that email, we've sent a link to reset the password. It works for 1 hour. Check your spam folder too.";
            $st = db()->prepare('SELECT id FROM members WHERE email = ? AND is_test = 0');
            $st->execute([$email]);
            if ($row = $st->fetch()) {
                $token = bin2hex(random_bytes(32));
                db()->prepare('UPDATE members SET reset_hash = ?, reset_expires_at = (UTC_TIMESTAMP() + INTERVAL 1 HOUR) WHERE id = ?')
                    ->execute([hash('sha256', $token), $row['id']]);
                if (!send_reset_mail($email, $token)) { error_log('reset mail send failed (see wj-mail log)'); }
            }
        }
    } catch (Throwable $ex) {
        error_log('forgot error: ' . $ex->getMessage());
        $error = 'Something went wrong on our side. Please try again in a moment.';
    }
}
page_head('Reset password');
?>
    <h1>Forgot password</h1>
    <p class="store-sub">We'll email you a link to choose a new one.</p>
    <div class="store-card">
        <?php if ($error !== ''): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if ($msg !== ''): ?><div class="st-alert ok" role="status"><?= e($msg) ?></div><?php endif; ?>
        <form method="post" action="forgot.php" novalidate>
            <?= csrf_field() ?>
            <label class="st-label" for="fEmail">Your email</label>
            <input class="st-input" id="fEmail" name="email" type="email" maxlength="254" autocomplete="email" inputmode="email" required>
            <button class="st-btn" type="submit">EMAIL ME A RESET LINK</button>
        </form>
        <div class="st-links"><a href="login.php">Back to log in</a><a href="contact.html">Need help?</a></div>
    </div>
<?php page_foot();
