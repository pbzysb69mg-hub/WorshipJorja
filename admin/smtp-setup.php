<?php
// TEMPORARY owner-only page: save the SMTP password for noreply@worshipjorja.co.uk and send a test reset email.
// Not linked anywhere. Delete this file once setup is done.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);
if (($admin['via'] ?? '') !== 'owner') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Owner sign-in required.');
}

$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!admin_csrf_ok() || !same_origin_ok()) {
        $error = 'Session expired, please reload the page and try again.';
    } elseif (($_POST['action'] ?? '') === 'save') {
        $pw = rtrim((string)($_POST['smtp_password'] ?? ''), "\r\n");
        if ($pw === '' || strlen($pw) > 200) {
            $error = 'Enter the mailbox password (up to 200 characters).';
        } else {
            $r = wj_smtp_save_password($pw);
            if ($r['ok']) { $notice = 'Password saved (' . $r['where'] . '). It is never shown again.'; }
            else { $error = 'Could not save the password: ' . $r['error']; }
        }
        unset($pw);
    } elseif (($_POST['action'] ?? '') === 'test') {
        try {
            $st = db()->prepare('SELECT id FROM members WHERE email = ?');
            $st->execute([OWNER_EMAIL]);
            $row = $st->fetch();
            if (!$row) {
                $error = 'Owner member account not found.';
            } else {
                $token = bin2hex(random_bytes(32));
                db()->prepare('UPDATE members SET reset_hash = ?, reset_expires_at = (UTC_TIMESTAMP() + INTERVAL 1 HOUR) WHERE id = ?')
                    ->execute([hash('sha256', $token), $row['id']]);
                if (send_reset_mail(OWNER_EMAIL, $token)) { $notice = 'SUCCESS: test reset email accepted by the mail server and sent to ' . OWNER_EMAIL . '. Check the inbox (and spam).'; }
                else { $error = 'SMTP error: ' . wj_mail_last_error(); }
            }
        } catch (Throwable $ex) {
            $error = 'Test failed: ' . $ex->getMessage();
        }
    }
}
$has = wj_smtp_secret_path() !== null;
$csrf = e((string)$_SESSION['csrf']);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow">
<title>Email setup • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css">
<style>
 .adm { max-width: 640px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 0.8rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; word-break: break-word; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .adm form { background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 18px; margin-bottom: 1.2rem; }
 .adm label { display: block; margin-bottom: 8px; color: #ff9ed2; } .adm input[type=password] { width: 100%; padding: 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.3); background: rgba(0,0,0,0.4); color: #fff; margin-bottom: 12px; box-sizing: border-box; }
 .adm button { background: var(--pink, #ff69b4); color: #000; border: 0; border-radius: 9999px; padding: 12px 22px; font-weight: 700; cursor: pointer; }
 .dim { color: #999; }
</style></head><body><main class="adm">
<h1>Email setup (temporary)</h1>
<?php if ($error !== ''): ?><div class="msg err" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice !== ''): ?><div class="msg ok" role="status"><?= e($notice) ?></div><?php endif; ?>
<p class="dim">Sending as noreply@worshipjorja.co.uk via smtp.hostinger.com. Password status: <strong><?= $has ? 'saved' : 'not saved yet' ?></strong></p>
<form method="post" action="smtp-setup.php" autocomplete="off">
  <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="save">
  <label for="smtp_password">Mailbox password</label>
  <input type="password" id="smtp_password" name="smtp_password" autocomplete="off" maxlength="200" required>
  <button type="submit" id="save_btn">Save SMTP password</button>
</form>
<form method="post" action="smtp-setup.php">
  <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="test">
  <button type="submit" id="test_btn">Send test reset email</button>
</form>
<p class="dim">Delete this page when you're done. <a href="index.php" style="color:#ff9ed2">Owner tools</a></p>
</main></body></html>
