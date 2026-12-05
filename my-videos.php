<?php
// "My videos": magic-link library. ?k=<library token> lists everything that email has unlocked.
// With no token it offers to email the link (always the same reply, so it can't be used to probe emails).
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$k = (string)($_GET['k'] ?? '');
$rows = [];
$msg = '';
$ownerLib = false;
try {
    if (is_owner()) {
        $ownerLib = true;
        foreach (videos_all() as $v) {
            $rows[] = ['video_id' => $v['id'], 'token' => '', 'created_at' => ''];
        }
    } elseif (preg_match('/^[a-f0-9]{40}$/', $k)) {
        $st = db()->prepare('SELECT token, video_id, created_at FROM unlocks WHERE lib_token = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP()) ORDER BY created_at DESC');
        $st->execute([$k]);
        $rows = $st->fetchAll();
    } elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $msg = "If that email has unlocked videos, we've just sent it a link to them. Check your spam folder too.";
        if (!valid_email($email)) {
            $msg = 'Please enter a valid email address.';
        } elseif (rate_count('maillink', 3600) < 20) {
            rate_record('maillink');
            $st = db()->prepare('SELECT 1 FROM unlocks WHERE email = ? AND revoked_at IS NULL LIMIT 1');
            $st->execute([$email]);
            if ($st->fetch()) {
                $lib = library_url(lib_token_for($email));
                @mail($email, 'Your Worship Jorja videos',
                    "Here's your link to all your unlocked videos:\r\n$lib\r\n\r\nKeep it private: anyone with the link can watch.\r\n",
                    "From: Worship Jorja <noreply@worshipjorja.co.uk>\r\nReply-To: jorjahill45@gmail.com\r\nContent-Type: text/plain; charset=UTF-8");
            }
        }
    }
} catch (Throwable $ex) {
    error_log('my-videos error: ' . $ex->getMessage());
    $msg = 'Something went wrong. Please try again.';
}
page_head('My videos');
?>
    <h1>My unlocked videos</h1>
<?php if ($rows): ?>
    <?php if ($ownerLib): ?><p class="store-sub">Every video is unlocked for you as the owner.</p><?php else: ?><p class="store-sub">Keep this page's link private.</p><?php endif; ?>
    <div class="store-card"><ul class="lib-list">
    <?php foreach ($rows as $r): $v = video_find((string)$r['video_id']); if (!$v) { continue; } ?>
        <li><span><strong><?= e((string)$v['title']) ?></strong></span><a class="st-btn" href="<?= $ownerLib ? 'watch.php?id=' . e((string)$v['id']) : 'watch.php?t=' . e((string)$r['token']) ?>">WATCH ▶</a></li>
    <?php endforeach; ?>
    </ul></div>
<?php else: ?>
    <p class="store-sub">Get back to videos you've already unlocked.</p>
    <div class="store-card">
        <?php if ($k !== ''): ?><p class="st-status err">That link isn't valid.</p><?php endif; ?>
        <form method="post" action="my-videos.php">
            <label class="st-label" for="mvEmail">The email you used when you paid</label>
            <input class="st-input" id="mvEmail" name="email" type="email" autocomplete="email" placeholder="you@example.com" required>
            <button class="st-btn" type="submit">EMAIL ME MY LINK</button>
        </form>
        <?php if ($msg !== ''): ?><div class="st-status ok" role="status"><?= e($msg) ?></div><?php endif; ?>
        <p class="st-fine">Can't find it? Email <a href="mailto:jorjahill45@gmail.com">jorjahill45@gmail.com</a>.</p>
    </div>
<?php endif;
page_foot();
