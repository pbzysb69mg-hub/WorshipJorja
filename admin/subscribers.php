<?php
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(true);
$error = '';
$notice = '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($admin['ok'] && ($_GET['logout'] ?? '') === '1') {
    admin_logout_and_redirect();
}

if (!$admin['ok'] && $method === 'POST' && ($_POST['action'] ?? '') === 'login') {
    // The host's proxy hides the visitor's real IP, so limit wrong passwords site-wide.
    if (rate_count('adminfail', 900) >= 20) {
        $error = 'Too many wrong passwords recently. Wait 15 minutes and try again.';
    } elseif (password_verify((string)($_POST['password'] ?? ''), cfg()['admin_hash'])) {
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        header('Location: subscribers.php');
        exit;
    } else {
        rate_record('adminfail');
        $error = 'Wrong password.';
    }
}

$authed = $admin['ok'] || !empty($_SESSION['ok']);

function csv_cell(string $v): string {
    // Stop spreadsheet formula injection (=, +, -, @ at the start of a cell).
    if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) { $v = "'" . $v; }
    return '"' . str_replace('"', '""', $v) . '"';
}

if ($authed) {
    $pdo = db();

    if ($method === 'POST' && in_array($_POST['action'] ?? '', ['delete', 'unsub'], true)) {
        if (!hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
            $error = 'Session expired, please try again.';
        } else {
            $id = (int)($_POST['id'] ?? 0);
            if ($_POST['action'] === 'delete') {
                $pdo->prepare('DELETE FROM subscribers WHERE id = ?')->execute([$id]);
                $notice = 'Deleted.';
            } else {
                $pdo->prepare('UPDATE subscribers SET unsubscribed_at = ? WHERE id = ? AND unsubscribed_at IS NULL')->execute([now_utc(), $id]);
                $notice = 'Marked as unsubscribed.';
            }
        }
    }

    if (isset($_GET['csv'])) {
        $all = $_GET['csv'] === 'all';
        $sql = 'SELECT email, name, consent_at, unsubscribed_at, token FROM subscribers' . ($all ? '' : ' WHERE unsubscribed_at IS NULL') . ' ORDER BY id';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="worship-jorja-subscribers-' . gmdate('Y-m-d') . ($all ? '-all' : '') . '.csv"');
        echo "\xEF\xBB\xBF" . "email,name,subscribed_at_utc,status,unsubscribe_link\r\n";
        foreach ($pdo->query($sql) as $r) {
            echo implode(',', [
                csv_cell($r['email']), csv_cell($r['name']), csv_cell($r['consent_at']),
                csv_cell($r['unsubscribed_at'] === null ? 'subscribed' : 'unsubscribed'),
                csv_cell(unsubscribe_url($r['token'])),
            ]) . "\r\n";
        }
        exit;
    }

    $tot = (int)$pdo->query('SELECT COUNT(*) FROM subscribers')->fetchColumn();
    $active = (int)$pdo->query('SELECT COUNT(*) FROM subscribers WHERE unsubscribed_at IS NULL')->fetchColumn();
    $rows = $pdo->query('SELECT id, email, name, consent_at, unsubscribed_at FROM subscribers ORDER BY id DESC LIMIT 500')->fetchAll();
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
    <title>Subscribers • WORSHIP JORJA</title>
    <link rel="stylesheet" href="../css/shared.css?v=6">
    <style>
        .adm { max-width: 980px; margin: 0 auto; padding: 2rem 1.2rem 4rem; }
        .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 1rem; }
        .adm input[type=password] { width: 100%; padding: 16px; margin: 10px 0; background: rgba(0,0,0,0.4); border: 1px solid #ff00aa; border-radius: 12px; color: #fff; font-size: 16px; }
        .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; }
        .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; }
        .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
        .stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 1.2rem; }
        .stat { flex: 1 1 140px; background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px; text-align: center; }
        .stat b { display: block; font-size: 1.8rem; font-family: 'Space Grotesk', sans-serif; color: var(--pink); }
        .acts { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .acts .btn { padding: 12px 22px; font-size: 0.95rem; }
        .tbl { overflow-x: auto; }
        .tbl table { width: 100%; border-collapse: collapse; font-size: 0.92rem; }
        .tbl th, .tbl td { text-align: left; padding: 10px 8px; border-bottom: 1px solid rgba(255,105,180,0.18); vertical-align: middle; word-break: break-word; }
        .tbl th { color: #ff9ed2; }
        .tbl form { display: inline; }
        .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; }
        .mini.del { border-color: #ff3c5a; color: #ff8aa0; }
        .dim { color: #999; }
    </style>
</head>
<body>
    <main class="adm">
        <h1>Subscribers 💌</h1>
        <?php if ($authed): ?><p><a href="index.php" style="color:#ff9ed2">Owner home</a> &nbsp; <a href="members.php" style="color:#ff9ed2">Members →</a> &nbsp; <a href="unlocks.php" style="color:#ff9ed2">Video sales →</a> &nbsp; <a href="confessions.php" style="color:#ff9ed2">Confessions →</a> &nbsp; <a href="kneeling-wall.php" style="color:#ff9ed2">Kneeling Wall →<?= kneeling_nav_badge() ?></a> &nbsp; <a href="downloads.php" style="color:#ff9ed2">Downloads →</a> &nbsp; <a href="advent.php" style="color:#ff9ed2">Advent →</a>&nbsp; <a href="applications.php" style="color:#ff9ed2">Applications →</a>&nbsp; <a href="stats.php" style="color:#ff9ed2">Stats →</a></p><?php endif; ?>
        <?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
        <?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>

        <?php if (!$authed): ?>
            <form method="post" class="contact-box" autocomplete="off">
                <input type="hidden" name="action" value="login">
                <label for="pw">Password</label>
                <input type="password" id="pw" name="password" autofocus required>
                <button type="submit" class="btn btn-pink">Log in</button>
            </form>
        <?php else: ?>
            <div class="stats">
                <div class="stat"><b><?= $active ?></b>subscribed</div>
                <div class="stat"><b><?= $tot - $active ?></b>unsubscribed</div>
                <div class="stat"><b><?= $tot ?></b>total</div>
            </div>
            <div class="acts">
                <a class="btn btn-pink" href="?csv=1">Download CSV (subscribed)</a>
                <a class="btn btn-secondary" href="?csv=all">Download all</a>
                <?php if (($admin['via'] ?? '') === 'owner'): ?><a class="btn btn-secondary" href="../account.php">Back to site</a><?php else: ?><a class="btn btn-secondary" href="?logout=1">Log out</a><?php endif; ?>
            </div>
            <p class="dim" style="margin-bottom:1rem;">The CSV has a personal unsubscribe link for each person. Put it at the bottom of every email you send. Only email people marked “subscribed”.</p>
            <div class="tbl">
                <table>
                    <tr><th>Email</th><th>Name</th><th>Joined (UTC)</th><th>Status</th><th></th></tr>
                    <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= e($r['email']) ?></td>
                        <td><?= e($r['name']) ?></td>
                        <td><?= e($r['consent_at']) ?></td>
                        <td><?= $r['unsubscribed_at'] === null ? 'subscribed' : '<span class="dim">unsubscribed</span>' ?></td>
                        <td>
                            <?php if ($r['unsubscribed_at'] === null): ?>
                            <form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="unsub"><button class="mini" type="submit">Unsubscribe</button></form>
                            <?php endif; ?>
                            <form method="post" onsubmit="return confirm('Delete this person for good?');"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="mini del" type="submit">Delete</button></form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="5" class="dim">No sign-ups yet.</td></tr><?php endif; ?>
                </table>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
