<?php
// Shared gate for /admin/* pages: password admin session, or the site owner's member session.
declare(strict_types=1);

require_once __DIR__ . '/members.php';
require_once __DIR__ . '/control_test.php';

function admin_security_headers(): void {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
}

function admin_boot(bool $allowLoginForm = false): array {
    admin_security_headers();
    members_schema();

    if (!empty($_COOKIE[MEMBER_COOKIE])) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        member_session_start();
        $m = member_current();
        if (is_owner($m)) {
            if (!isset($_SESSION['csrf'])) {
                $_SESSION['csrf'] = bin2hex(random_bytes(16));
            }
            admin_live_add('owner');
            return ['ok' => true, 'via' => 'owner', 'csrf' => (string)$_SESSION['csrf'], 'error' => ''];
        }
        session_write_close();
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    // The member session above may have switched the save handler to the database; the password admin session lives in files.
    session_set_save_handler(new SessionHandler(), true);
    session_name('wj_admin');
    // Don't inherit the member session's id from earlier in this request.
    $admSid = (string)($_COOKIE['wj_admin'] ?? '');
    session_id(preg_match('/^[A-Za-z0-9,-]{16,128}$/', $admSid) ? $admSid : bin2hex(random_bytes(16)));
    session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    if (empty($_SESSION['ok'])) {
        if (!$allowLoginForm) {
            header('Location: subscribers.php');
            exit;
        }
        return ['ok' => false, 'via' => '', 'csrf' => '', 'error' => ''];
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    admin_live_add('password');
    return ['ok' => true, 'via' => 'password', 'csrf' => (string)$_SESSION['csrf'], 'error' => ''];
}

function admin_csrf_ok(): bool {
    return hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''));
}

function admin_logout_and_redirect(): void {
    if (session_name() === MEMBER_COOKIE) {
        header('Location: ../account.php');
        exit;
    }
    admin_live_remove();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => (bool)$p['secure'], 'httponly' => (bool)$p['httponly'], 'samesite' => $p['samesite'] ?? 'Strict']);
    }
    session_destroy();
    header('Location: subscribers.php');
    exit;
}
