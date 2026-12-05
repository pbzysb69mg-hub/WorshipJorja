<?php
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/members.php';
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && same_origin_ok() && csrf_ok()) {
    member_session_clear();
}
header('Location: index.html');
exit;
