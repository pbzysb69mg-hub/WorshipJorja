<?php
// Members-only anonymous confession wall. Names and emails are never shown.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$m = member_current();
if (!$m) { header('Location: login.php?next=confessions'); exit; }
$mid = (int)$m['id'];
confessions_schema();
$notice = '';
$error = '';

// Form posts also go through api/confession.php via fetch; this page also accepts a classic POST as a fallback.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (!same_origin_ok() || !csrf_ok()) {
            $error = 'Your session timed out. Please try again.';
        } elseif (trim((string)($_POST['website'] ?? '')) !== '') {
            $notice = 'Sent. It’s waiting for the Queen’s approval.';
        } else {
            $act = (string)($_POST['action'] ?? 'create');
            $eh = email_hash((string)$m['email']);
            $pdo = db();
            if ($act === 'create') {
                if (rate_count('confess', 86400, $eh) >= CONFESSION_PER_DAY) {
                    $error = 'You can post up to 3 confessions a day. Come back tomorrow.';
                } else {
                    $body = trim(strip_tags((string)($_POST['body'] ?? '')));
                    $body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $body) ?? '';
                    $body = trim($body);
                    if ($body === '') { $error = 'Write a confession first.'; }
                    elseif (mb_strlen($body, 'UTF-8') > CONFESSION_MAX) { $error = 'Please keep it to 500 characters.'; }
                    elseif (($block = confession_blocked($body)) !== null) { $error = $block; }
                    else {
                        $pdo->prepare('INSERT INTO confessions (member_id, alias_num, body, status, created_at) VALUES (?,?,?,?,?)')
                            ->execute([$mid, random_int(1000, 9999), $body, 'pending', now_utc()]);
                        rate_record_for('confess', $eh);
                        $notice = 'Sent. It’s waiting for the Queen’s approval.';
                    }
                }
            } elseif ($act === 'delete') {
                $st = $pdo->prepare('DELETE FROM confessions WHERE id = ? AND member_id = ?');
                $st->execute([(int)($_POST['id'] ?? 0), $mid]);
                $notice = $st->rowCount() ? 'Deleted.' : 'You can only delete your own confessions.';
            } elseif ($act === 'report') {
                $id = (int)($_POST['id'] ?? 0);
                $st = $pdo->prepare('SELECT id, member_id, status FROM confessions WHERE id = ?');
                $st->execute([$id]);
                $row = $st->fetch();
                if (!$row || $row['status'] !== 'approved' || (int)$row['member_id'] === $mid) {
                    $error = 'That confession can’t be reported.';
                } elseif (rate_count('confrep', 86400, $eh) >= 10) {
                    $error = 'Too many reports just now.';
                } else {
                    $pdo->prepare('UPDATE confessions SET report_count = report_count + 1, reported_at = COALESCE(reported_at, ?) WHERE id = ?')->execute([now_utc(), $id]);
                    rate_record_for('confrep', $eh);
                    $notice = 'Flagged for the Queen to review. Thank you.';
                }
            }
        }
    } catch (Throwable $ex) {
        error_log('confessions page error: ' . $ex->getMessage());
        $error = 'Something went wrong on our side. Please try again.';
    }
}

$minePending = db()->prepare("SELECT * FROM confessions WHERE member_id = ? AND status IN ('pending','rejected') ORDER BY created_at DESC LIMIT 20");
$minePending->execute([$mid]);
$pending = $minePending->fetchAll();

$wall = db()->query("SELECT * FROM confessions WHERE status = 'approved' ORDER BY created_at DESC LIMIT 80")->fetchAll();

page_head('Confessions', 'wide');
?>
    <h1>Confession wall</h1>
    <p class="store-sub">Anonymous, members only. The Queen reads them first 👑</p>

    <div class="store-card conf-rules">
        <p class="conf-rules-title">Posting rules</p>
        <ul>
            <li>18+ only. This wall is for adult fantasies and devotion, nothing else.</li>
            <li>No names, @handles, phone numbers, links or contact details.</li>
            <li>Nothing about real people, and nothing illegal.</li>
            <li>New posts stay hidden until the Queen approves them.</li>
        </ul>
    </div>

    <div class="store-card">
        <?php if ($notice !== ''): ?><div class="st-alert ok" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="confessions.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="hp" aria-hidden="true"><label for="cWeb">Leave this empty</label><input id="cWeb" name="website" type="text" tabindex="-1" autocomplete="off"></div>
            <label class="st-label" for="cBody">Your confession</label>
            <textarea class="st-input conf-input" id="cBody" name="body" maxlength="500" rows="4" required placeholder="Tell the Queen…"></textarea>
            <p class="st-fine">Up to 500 characters. You can post 3 a day. Your name and email are never shown.</p>
            <button class="st-btn" type="submit">SEND FOR APPROVAL</button>
        </form>
    </div>

    <?php if ($pending): ?>
    <h2 class="conf-heading">Yours, waiting</h2>
    <?php foreach ($pending as $r):
        $alias = 'Anonymous sub #' . str_pad((string)$r['alias_num'], 4, '0', STR_PAD_LEFT); ?>
        <div class="store-card conf-card <?= $r['status'] === 'pending' ? 'is-pending' : 'is-rejected' ?>">
            <div class="conf-meta"><span><?= e($alias) ?></span><span><?= e(rel_time((string)$r['created_at'])) ?></span></div>
            <p class="conf-body"><?= e((string)$r['body']) ?></p>
            <p class="conf-note"><?= $r['status'] === 'pending' ? "Waiting for the Queen's approval." : "The Queen didn't approve this one." ?></p>
            <form method="post" action="confessions.php" onsubmit="return confirm('Delete this confession?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="st-btn alt conf-mini" type="submit">Delete</button>
            </form>
        </div>
    <?php endforeach; endif; ?>

    <h2 class="conf-heading">The wall</h2>
    <?php if (!$wall): ?>
        <div class="store-card"><p class="st-fine" style="margin:0;text-align:center;">No approved confessions yet. Be brave 💖</p></div>
    <?php endif; ?>
    <?php foreach ($wall as $r):
        $alias = 'Anonymous sub #' . str_pad((string)$r['alias_num'], 4, '0', STR_PAD_LEFT);
        $mine = ((int)$r['member_id'] === $mid); ?>
        <div class="store-card conf-card">
            <div class="conf-meta"><span><?= e($alias) ?></span><span><?= e(rel_time((string)$r['created_at'])) ?></span></div>
            <p class="conf-body"><?= e((string)$r['body']) ?></p>
            <div class="conf-actions">
                <?php if ($mine): ?>
                <form method="post" action="confessions.php" onsubmit="return confirm('Delete this confession?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button class="st-btn alt conf-mini" type="submit">Delete</button>
                </form>
                <?php else: ?>
                <form method="post" action="confessions.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="report">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button class="st-btn alt conf-mini" type="submit">Report</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <p class="st-fine" style="text-align:center;"><a href="freebies.php">Freebies</a> · <a href="account.php">My account</a></p>
<?php page_foot();
