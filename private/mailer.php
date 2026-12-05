<?php
// SMTP mail helper (PHPMailer, vendored in private/vendor/phpmailer). All site email goes through wj_send_mail().
// The SMTP password is NOT in git or in config.php: it lives in a private file outside the web root (see wj_smtp_secret_candidates()),
// written by the owner-only page /admin/smtp-setup.php. deploy.sh never touches that location.
declare(strict_types=1);

require_once __DIR__ . '/vendor/phpmailer/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/PHPMailer.php';
require_once __DIR__ . '/vendor/phpmailer/SMTP.php';

const WJ_SMTP_HOST = 'smtp.hostinger.com';
const WJ_SMTP_USER = 'noreply@worshipjorja.co.uk';
const WJ_MAIL_FROM_NAME = 'Worship Jorja';
const WJ_MAIL_REPLY_TO = 'jorjahill45@gmail.com';

/** Candidate directories for the private SMTP secret, best first. The first is outside the web root. */
function wj_smtp_secret_dirs(): array {
    $dirs = [];
    $docroot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($docroot === '') { $docroot = rtrim(dirname(__DIR__), '/'); }
    $dirs[] = dirname($docroot) . '/wj-private';            // e.g. /home/u…/domains/<site>/wj-private  (outside public_html)
    $dirs[] = dirname($docroot, 2) . '/wj-private';         // e.g. /home/u…/wj-private
    $dirs[] = __DIR__ . '/secret';                          // last resort: inside private/ (web-denied by .htaccess, excluded from git)
    return array_values(array_unique($dirs));
}

/** Path of an existing secret file, or null. */
function wj_smtp_secret_path(): ?string {
    foreach (wj_smtp_secret_dirs() as $d) {
        $f = $d . '/smtp.php';
        if (is_file($f)) { return $f; }
    }
    return null;
}

function wj_smtp_password(): string {
    $f = wj_smtp_secret_path();
    if ($f === null) { return ''; }
    $c = @include $f;
    return is_array($c) ? (string)($c['smtp_password'] ?? '') : '';
}

/** Writes the secret (0600, atomic). Returns [ok, where, error]; never includes the password in any output. */
function wj_smtp_save_password(string $pw): array {
    $export = "<?php\n// Private SMTP secret. Written by /admin/smtp-setup.php. Never commit or serve.\nreturn " . var_export(['smtp_password' => $pw], true) . ";\n";
    $last = 'no writable location';
    foreach (wj_smtp_secret_dirs() as $i => $d) {
        if (!is_dir($d) && !@mkdir($d, 0700, true)) { $last = 'could not create ' . ($i === 0 ? 'primary' : 'fallback') . ' directory'; continue; }
        @chmod($d, 0700);
        @file_put_contents($d . '/.htaccess', "Require all denied\n");
        $tmp = $d . '/smtp.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $export, LOCK_EX) === false) { @unlink($tmp); $last = 'could not write file'; continue; }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $d . '/smtp.php')) { @unlink($tmp); $last = 'could not move file into place'; continue; }
        @chmod($d . '/smtp.php', 0600);
        // Remove stale copies in lower-priority locations so there's a single source of truth.
        foreach (wj_smtp_secret_dirs() as $j => $other) { if ($j !== $i && is_file($other . '/smtp.php')) { @unlink($other . '/smtp.php'); } }
        return ['ok' => true, 'where' => $i === 0 ? 'outside web root' : ($i === 1 ? 'home directory' : 'inside private/ (fallback)'), 'error' => ''];
    }
    return ['ok' => false, 'where' => '', 'error' => $last];
}

function wj_mail_log(string $msg): void {
    $msg = str_replace(["\r", "\n"], ' ', $msg);
    $pw = wj_smtp_password();
    if ($pw !== '') { $msg = str_replace($pw, '***', $msg); }
    error_log('wj-mail: ' . $msg);
    foreach (wj_smtp_secret_dirs() as $d) {
        if (is_dir($d) && is_writable($d)) { @file_put_contents($d . '/mail.log', gmdate('c') . ' ' . $msg . "\n", FILE_APPEND | LOCK_EX); break; }
    }
}

function wj_mail_last_error(?string $set = null): string {
    static $e = '';
    if ($set !== null) { $e = $set; }
    return $e;
}

/** Sends a plain-text email as Worship Jorja <noreply@worshipjorja.co.uk> over SMTP: 465/SSL first, then 587/STARTTLS. */
function wj_send_mail(string $to, string $subject, string $body): bool {
    wj_mail_last_error('');
    $pw = wj_smtp_password();
    if ($pw === '') {
        wj_mail_last_error('SMTP password has not been saved yet.');
        wj_mail_log('SMTP password not configured; mail not sent');
        return false;
    }
    $attempts = [[465, \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS], [587, \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS]];
    $errs = [];
    foreach ($attempts as [$port, $enc]) {
        try {
            $m = new \PHPMailer\PHPMailer\PHPMailer(true);
            $m->isSMTP();
            $m->Host = WJ_SMTP_HOST;
            $m->Port = $port;
            $m->SMTPSecure = $enc;
            $m->SMTPAuth = true;
            $m->Username = WJ_SMTP_USER;
            $m->Password = $pw;
            $m->Timeout = 12;
            $m->CharSet = 'UTF-8';
            $m->Encoding = '8bit';
            $m->setFrom(WJ_SMTP_USER, WJ_MAIL_FROM_NAME);
            $m->Sender = WJ_SMTP_USER;
            $m->addReplyTo(WJ_MAIL_REPLY_TO);
            $m->addAddress($to);
            $m->isHTML(false);
            $m->Subject = $subject;
            $m->Body = $body;
            $m->send();
            wj_mail_log('sent ok via port ' . $port . ' to domain ' . substr((string)strrchr($to, '@'), 1));
            return true;
        } catch (\Throwable $ex) {
            $errs[] = 'port ' . $port . ': ' . $ex->getMessage();
        }
    }
    $err = implode(' | ', $errs);
    if ($pw !== '') { $err = str_replace($pw, '***', $err); }
    wj_mail_last_error($err);
    wj_mail_log('send failed: ' . $err);
    return false;
}
