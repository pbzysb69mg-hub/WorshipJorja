<?php
// Member log in.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

member_session_start();
$nextKey = (string)($_POST['next'] ?? $_GET['next'] ?? '');
$next = safe_next($nextKey);
if ($next === '') { $nextKey = ''; }
if (member_current()) { header('Location: ' . ($next !== '' ? $next : 'freebies.php')); exit; }

$error = '';
$email = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $pw = (string)($_POST['password'] ?? '');
        $h = ip_hash();
        $eh = email_hash($email);
        if (!same_origin_ok() || !csrf_ok()) {
            $error = 'Your session timed out. Please try again.';
        } elseif (rate_count('mlogin', 900, $h) >= 10 || rate_count('mloginem', 900, $eh) >= 8 || rate_count('mlogin', 900) >= 150) {
            $error = 'Too many attempts. Please wait 15 minutes and try again.';
        } else {
            $st = db()->prepare('SELECT id, password_hash, session_ver FROM members WHERE email = ? AND is_test = 0');
            $st->execute([$email]);
            $row = $st->fetch();
            // Always do one bcrypt operation so a wrong email takes as long as a wrong password.
            if ($row) { $ok = password_verify($pw, (string)$row['password_hash']); }
            else { password_hash($pw, PASSWORD_DEFAULT); $ok = false; }
            if ($ok) {
                if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
                    db()->prepare('UPDATE members SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $row['id']]);
                }
                member_login($row);
                header('Location: ' . ($next !== '' ? $next : 'freebies.php'));
                exit;
            }
            rate_record('mlogin');
            rate_record_for('mloginem', $eh);
            $error = 'Incorrect email or password.';
        }
    } catch (Throwable $ex) {
        error_log('login error: ' . $ex->getMessage());
        $error = 'Something went wrong on our side. Please try again in a moment.';
    }
}
page_head('Log in');
?>
    <h1>Log in</h1>
    <p class="store-sub">Welcome back 💖</p>
    <div class="store-card">
        <?php if ($nextKey === 'freebies' && $error === ''): ?><div class="st-alert lock">🔒 The Freebies tab is for members only. Log in, or <a href="join.php">create a free account</a>.</div><?php endif; ?>
        <?php if ($nextKey === 'confessions' && $error === ''): ?><div class="st-alert lock">Anyone can read the confession wall, but only members can confess. Log in, or <a href="join.php">create a free account</a>, to post. <a href="confessions.php">Read the wall</a>.</div><?php endif; ?>
        <?php if ($nextKey === 'kneeling' && $error === ''): ?><div class="st-alert lock">Anyone can look at the Kneeling Wall, but only members can kneel on it. Log in, or <a href="join.php">create a free account</a>, to add your pic. <a href="kneeling-wall.php">See the wall</a>.</div><?php endif; ?>
        <?php if ($nextKey === 'apply' && $error === ''): ?><div class="st-alert lock">👑 Log in to claim your official Verified Member Badge, so it attaches straight to your account. No account yet? <a href="join.php?next=apply">Create a free account</a>.</div><?php endif; ?>
        <?php if ($nextKey === 'messages' && $error === ''): ?><div class="st-alert lock">💌 Log in to message Jorja privately, no Twitter/X needed. No account yet? <a href="join.php?next=messages">Create a free account</a>.</div><?php endif; ?>
        <?php if ($nextKey === 'stats' && $error === ''): ?><div class="st-alert lock">🔒 Goon stats and badges are saved to a free member account. Log in, or <a href="join.php">create a free account</a>.</div><?php endif; ?>
        <?php if (($_GET['reset'] ?? '') === '1' && $error === ''): ?><div class="st-alert ok">Password changed. You can log in now.</div><?php endif; ?>
        <?php if (($_GET['deleted'] ?? '') === '1' && $error === ''): ?><div class="st-alert ok">Your account has been deleted.</div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="login.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($nextKey) ?>">
            <label class="st-label" for="lEmail">Email</label>
            <input class="st-input" id="lEmail" name="email" type="email" maxlength="254" autocomplete="email username" inputmode="email" required value="<?= e($email) ?>">
            <label class="st-label" for="lPw">Password</label>
            <input class="st-input" id="lPw" name="password" type="password" maxlength="200" autocomplete="current-password" required>
            <button class="st-btn" type="submit">LOG IN</button>
        </form>
        <div class="st-links"><a href="forgot.php">Forgot password?</a><a href="join.php<?= $nextKey !== '' ? '?next=' . e($nextKey) : '' ?>">Create a free account</a></div>
    </div>
<?php page_foot();
