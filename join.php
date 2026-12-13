<?php
// Create a free member account.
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
$name = '';
$GENERIC = "We couldn't create an account with those details. If you already have one, log in instead (or reset your password).";

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $name = clean_text((string)($_POST['name'] ?? ''), 60);
        $pw = (string)($_POST['password'] ?? '');
        $h = ip_hash();
        if (!same_origin_ok() || !csrf_ok()) {
            $error = 'Your session timed out. Please try again.';
        } elseif (trim((string)($_POST['website'] ?? '')) !== '') {
            $error = $GENERIC;   // honeypot
        } elseif (rate_count('msignup', 3600, $h) >= 5 || rate_count('msignup', 3600) >= 60 || rate_count('msignup', 86400) >= 300) {
            $error = 'Too many attempts. Please try again a bit later.';
        } else {
            rate_record('msignup');
            if (!valid_email($email)) {
                $error = 'Please enter a valid email address.';
            } elseif (($_POST['adult'] ?? '') !== '1') {
                $error = 'You need to confirm that you are 18 or over.';
            } elseif (($pwErr = pw_problem($pw, $email)) !== null) {
                $error = $pwErr;
            } else {
                $pdo = db();
                $st = $pdo->prepare('SELECT 1 FROM members WHERE email = ?');
                $st->execute([$email]);
                if ($st->fetch()) {
                    password_hash($pw, PASSWORD_DEFAULT);   // keep timing similar
                    $error = $GENERIC;
                } else {
                    $now = now_utc();
                    $mk = ($_POST['marketing'] ?? '') === '1';
                    $role = role_for_email($email);
                    $pdo->prepare('INSERT INTO members (email, display_name, password_hash, role, adult_confirmed_at, marketing_consent_at, created_at) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$email, $name, password_hash($pw, PASSWORD_DEFAULT), $role, $now, $mk ? $now : null, $now]);
                    $id = (int)$pdo->lastInsertId();
                    if ($mk) { marketing_optin($email, $name); }
                    member_login(['id' => $id, 'session_ver' => 1, 'role' => $role, 'email' => $email]);
                    header('Location: ' . ($next !== '' ? $next : 'freebies.php?welcome=1'));
                    exit;
                }
            }
        }
    } catch (Throwable $ex) {
        error_log('join error: ' . $ex->getMessage());
        $error = 'Something went wrong on our side. Please try again in a moment.';
    }
}
page_head('Join free', '', '', [
    'index' => true,
    'path' => '/join.php',
    'title' => 'Join Free | Worship Jorja – Free Member Account',
    'description' => 'Create a free Worship Jorja member account to unlock the Freebies tab, save your Goon Chamber stats and badges, and post on the confession wall. 18+.',
]);
?>
    <h1>Join free 💖</h1>
    <p class="store-sub">Make a free account to unlock the <strong>Freebies</strong> tab: wallpapers, lock screens &amp; more.</p>
    <div class="store-card">
        <?php if ($nextKey === 'messages' && $error === ''): ?><div class="st-alert lock">💌 Make a free account and you can message Jorja privately right here on the site. No Twitter/X needed.</div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="join.php" novalidate autocomplete="on">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($nextKey) ?>">
            <label class="st-label" for="jName">Name or username (optional)</label>
            <input class="st-input" id="jName" name="name" type="text" maxlength="60" autocomplete="nickname" value="<?= e($name) ?>">
            <label class="st-label" for="jEmail">Email</label>
            <input class="st-input" id="jEmail" name="email" type="email" maxlength="254" autocomplete="email" inputmode="email" required value="<?= e($email) ?>">
            <label class="st-label" for="jPw">Password</label>
            <input class="st-input" id="jPw" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            <p class="st-hint">At least 8 characters.</p>
            <div class="hp" aria-hidden="true"><label for="jWeb">Leave this empty</label><input id="jWeb" name="website" type="text" tabindex="-1" autocomplete="off"></div>
            <label class="st-consent" for="jAdult">
                <input type="checkbox" id="jAdult" name="adult" value="1" required>
                <span>I confirm I'm 18 or over, and I agree to the <a href="terms.html" target="_blank" rel="noopener">Terms</a> and <a href="privacy.html" target="_blank" rel="noopener">Privacy Policy</a>.</span>
            </label>
            <label class="st-consent" for="jMk">
                <input type="checkbox" id="jMk" name="marketing" value="1">
                <span>Optional: <?= e(MARKETING_CONSENT_TEXT) ?></span>
            </label>
            <button class="st-btn" type="submit">CREATE MY FREE ACCOUNT 💅</button>
        </form>
        <div class="st-links"><span>Already a member?</span><a href="login.php<?= $nextKey !== '' ? '?next=' . e($nextKey) : '' ?>">Log in</a></div>
    </div>
<?php page_foot();
