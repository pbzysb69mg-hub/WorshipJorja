<?php
// The Kneeling Wall. Anyone can look at approved pics; only logged-in members can add one (it waits for the Queen's approval).
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

const KW_PER_PAGE = 48;

$m = member_current();
$mid = $m ? (int)$m['id'] : 0;
kneeling_schema();
$pdo = db();
$notice = '';
$error = '';
if (($_GET['sent'] ?? '') === '1' && $m) { $notice = 'Sent. It’s waiting for the Queen’s approval. 👑'; }
if (($_GET['gone'] ?? '') === '1' && $m) { $notice = 'Deleted.'; }

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $act = (string)($_POST['action'] ?? 'upload');
        if (!$m) {
            http_response_code(401);
            $error = 'Only members can kneel on the wall. Log in or join first.';
        } elseif (!same_origin_ok() || !csrf_ok()) {
            $error = 'Your session timed out. Please try again.';
        } elseif ($act === 'delete') {
            $st = $pdo->prepare('SELECT id FROM kneeling_wall WHERE id = ? AND member_id = ?');
            $st->execute([(int)($_POST['id'] ?? 0), $mid]);
            $own = $st->fetchColumn();
            if ($own) { kneeling_delete((int)$own); header('Location: kneeling-wall.php?gone=1'); exit; }
            $error = 'You can only delete your own pics.';
        } elseif (trim((string)($_POST['website'] ?? '')) !== '') {
            $notice = 'Sent. It’s waiting for the Queen’s approval. 👑';
        } else {
            $eh = email_hash((string)$m['email']);
            $f = $_FILES['photo'] ?? null;
            [$caption, $capErr] = kneeling_caption((string)($_POST['caption'] ?? ''));
            $pendingNow = (int)$pdo->query("SELECT COUNT(*) FROM kneeling_wall WHERE status = 'pending' AND member_id = " . $mid)->fetchColumn();
            if (rate_count('kneel', 86400, $eh) >= KNEEL_PER_DAY) {
                $error = 'You can add up to 3 pics a day. Come back tomorrow, slut.';
            } elseif ($pendingNow > KNEEL_MAX_PENDING) {
                $error = 'You’ve got loads waiting already. Let the Queen catch up first.';
            } elseif (empty($_POST['no_face']) || empty($_POST['is_me'])) {
                $error = 'Tick both boxes first: no face visible, and it’s you and you’re 18+.';
            } elseif ($capErr !== '') {
                $error = $capErr;
            } elseif (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                $error = 'Pick a photo first.';
            } elseif (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                $error = 'That photo is too big. Max 10MB please.';
            } elseif ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) {
                $error = 'The upload didn’t work. Please try again.';
            } else {
                try {
                    $proc = kneeling_process((string)$f['tmp_name']);
                    kneeling_store($mid, $proc, $caption);
                    rate_record_for('kneel', $eh);
                    header('Location: kneeling-wall.php?sent=1');
                    exit;
                } catch (RuntimeException $re) {
                    $error = $re->getMessage();
                }
            }
        }
    } catch (Throwable $ex) {
        error_log('kneeling wall page error: ' . $ex->getMessage());
        $error = 'Something went wrong on our side. Please try again.';
    }
}

$total = (int)$pdo->query("SELECT COUNT(*) FROM kneeling_wall WHERE status = 'approved'")->fetchColumn();
$pages = max(1, (int)ceil($total / KW_PER_PAGE));
$page = min($pages, max(1, (int)($_GET['p'] ?? 1)));
$st = $pdo->prepare("SELECT id, file, thumb, caption, thumb_w, thumb_h FROM kneeling_wall WHERE status = 'approved'
                     ORDER BY COALESCE(reviewed_at, created_at) DESC, id DESC LIMIT " . KW_PER_PAGE . ' OFFSET ' . (($page - 1) * KW_PER_PAGE));
$st->execute();
$wall = $st->fetchAll();
$mine = [];
if ($m) {
    $q = $pdo->prepare("SELECT id, thumb, status, caption FROM kneeling_wall WHERE member_id = ? ORDER BY created_at DESC LIMIT 30");
    $q->execute([$mid]);
    $mine = $q->fetchAll();
}
$img = static fn(string $key): string => 'api/kneeling-img.php?f=' . $key;

page_head('The Kneeling Wall', 'wide', '', [
    'index' => true,
    'path' => '/kneeling-wall.php',
    'title' => 'The Kneeling Wall | Worship Jorja',
    'description' => 'The Kneeling Wall: subs on their knees for Worship Jorja. Anyone can look; members can add their own pic (no faces). 18+.',
]);
?>
    <h1>The Kneeling Wall 🧎</h1>
    <p class="store-sub">Get on your knees and prove it. Every sub who kneels for me goes on the wall, and it only gets bigger 💖 <span class="kw-adult">18+ only. Nude or clothed, no faces.</span></p>
    <p class="kw-count"><strong><?= number_format($total) ?></strong> <?= $total === 1 ? 'sub' : 'subs' ?> kneeling for Jorja</p>

    <div class="store-card conf-rules">
        <p class="conf-rules-title">The rules (don’t be thick)</p>
        <ul>
            <li>Kneeling and submission poses only. Show me you’re on your knees. Nude or clothed, both are fine.</li>
            <li><strong>NO FACES.</strong> If I can see your face it never goes up.</li>
            <li>No other people in the pic. Only post pictures of yourself.</li>
            <li>You must be 18+, and the photo must be of you.</li>
            <li>Nothing illegal, and no names, links or contact details in captions.</li>
            <li>Every pic stays hidden until I approve it. I decide what goes on my wall.</li>
        </ul>
    </div>

    <div class="store-card">
        <?php if ($notice !== ''): ?><div class="st-alert ok" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$m): ?>
        <div class="conf-cta">
            <p class="conf-cta-title">🔒 Members only can kneel here</p>
            <p class="st-fine">Anyone can look at the wall. To get on it, join free or log in, then get on your knees for me.</p>
            <div class="conf-cta-btns">
                <a class="st-btn" href="join.php">JOIN FREE</a>
                <a class="st-btn alt" href="login.php?next=kneeling">LOG IN</a>
            </div>
        </div>
        <?php else: ?>
        <p class="conf-cta-title" style="text-align:center">Your turn. Kneel. 👑</p>
        <form method="post" action="kneeling-wall.php" enctype="multipart/form-data" id="kwForm" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload">
            <div class="hp" aria-hidden="true"><label for="kWeb">Leave this empty</label><input id="kWeb" name="website" type="text" tabindex="-1" autocomplete="off"></div>
            <label class="st-label" for="kPhoto">Your kneeling pic (JPG, PNG, WEBP or HEIC, max 10MB)</label>
            <input class="st-input" id="kPhoto" name="photo" type="file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.jpg,.jpeg,.png,.webp,.heic,.heif" required>
            <label class="st-label" for="kCap">Caption (optional, 100 characters max)</label>
            <input class="st-input" id="kCap" name="caption" type="text" maxlength="100" placeholder="e.g. On my knees for you, Queen">
            <label class="kw-check"><input type="checkbox" name="no_face" value="1" required> <span>No face is visible in this photo</span></label>
            <label class="kw-check"><input type="checkbox" name="is_me" value="1" required> <span>This is me, and I’m 18+</span></label>
            <p class="st-fine">Nude or clothed is fine, as long as there’s no face. One pic at a time, up to 3 a day. Location data is stripped from every photo. It waits for my approval before it goes up.</p>
            <button class="st-btn" type="submit" id="kBtn">SEND FOR APPROVAL</button>
        </form>
        <?php endif; ?>
    </div>

    <?php if ($mine): ?>
    <h2 class="conf-heading">Your pics</h2>
    <div class="store-card"><div class="kw-mine">
        <?php foreach ($mine as $r): ?>
        <div class="kw-mine-item">
            <img src="<?= e($img((string)$r['thumb'])) ?>" alt="Your upload" loading="lazy" width="96" height="96">
            <span class="kw-badge <?= $r['status'] === 'approved' ? 'is-live' : '' ?>"><?= $r['status'] === 'approved' ? 'On the wall' : 'Waiting' ?></span>
            <form method="post" action="kneeling-wall.php" onsubmit="return confirm('Delete this pic?');">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="kw-del" type="submit">Delete</button>
            </form>
        </div>
        <?php endforeach; ?>
    </div></div>
    <?php endif; ?>

    <h2 class="conf-heading">The wall</h2>
    <?php if (!$wall): ?>
        <div class="store-card"><p class="st-fine" style="margin:0;text-align:center;">Nobody’s kneeling yet. Be the first, slut 💖</p></div>
    <?php else: ?>
    <div class="kw-grid" id="kwGrid">
        <?php foreach ($wall as $r): ?>
        <figure class="kw-item">
            <a href="<?= e($img((string)$r['file'])) ?>" data-cap="<?= e((string)$r['caption']) ?>" aria-label="Open photo">
                <img src="<?= e($img((string)$r['thumb'])) ?>" alt="A sub kneeling for Jorja" loading="lazy" decoding="async" width="<?= (int)$r['thumb_w'] ?>" height="<?= (int)$r['thumb_h'] ?>">
            </a>
            <?php if ((string)$r['caption'] !== ''): ?><figcaption><?= e((string)$r['caption']) ?></figcaption><?php endif; ?>
        </figure>
        <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
    <p class="kw-pager">
        <?php if ($page > 1): ?><a href="kneeling-wall.php?p=<?= $page - 1 ?>">← Newer</a><?php endif; ?>
        <span>Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a href="kneeling-wall.php?p=<?= $page + 1 ?>">Older →</a><?php endif; ?>
    </p>
    <?php endif; endif; ?>

    <div class="kw-lightbox" id="kwLb" hidden>
        <button type="button" class="kw-lb-close" id="kwLbClose" aria-label="Close">✕</button>
        <button type="button" class="kw-lb-nav prev" id="kwLbPrev" aria-label="Previous">‹</button>
        <img id="kwLbImg" alt="">
        <button type="button" class="kw-lb-nav next" id="kwLbNext" aria-label="Next">›</button>
        <p id="kwLbCap"></p>
    </div>
    <script>
    (function () {
        var links = [].slice.call(document.querySelectorAll('#kwGrid .kw-item a')), lb = document.getElementById('kwLb'), i = 0;
        if (!links.length) return;
        var img = document.getElementById('kwLbImg'), cap = document.getElementById('kwLbCap');
        function show(n) { i = (n + links.length) % links.length; img.src = links[i].href; cap.textContent = links[i].getAttribute('data-cap') || ''; }
        function open(n) { show(n); lb.hidden = false; document.body.style.overflow = 'hidden'; }
        function close() { lb.hidden = true; img.removeAttribute('src'); document.body.style.overflow = ''; }
        links.forEach(function (a, n) { a.addEventListener('click', function (e) { e.preventDefault(); open(n); }); });
        document.getElementById('kwLbClose').addEventListener('click', close);
        document.getElementById('kwLbPrev').addEventListener('click', function () { show(i - 1); });
        document.getElementById('kwLbNext').addEventListener('click', function () { show(i + 1); });
        lb.addEventListener('click', function (e) { if (e.target === lb) close(); });
        document.addEventListener('keydown', function (e) { if (lb.hidden) return; if (e.key === 'Escape') close(); if (e.key === 'ArrowLeft') show(i - 1); if (e.key === 'ArrowRight') show(i + 1); });
    })();
    (function () {
        var f = document.getElementById('kwForm'); if (!f) return;
        f.addEventListener('submit', function (e) {
            var file = document.getElementById('kPhoto').files[0];
            if (!file) { e.preventDefault(); alert('Pick a photo first.'); return; }
            if (file.size > 10 * 1024 * 1024) { e.preventDefault(); alert('That photo is too big. Max 10MB please.'); return; }
            if (!f.no_face.checked || !f.is_me.checked) { e.preventDefault(); alert('Tick both boxes first.'); return; }
            var b = document.getElementById('kBtn'); b.disabled = true; b.textContent = 'UPLOADING…';
        });
    })();
    </script>
<?php page_foot();
