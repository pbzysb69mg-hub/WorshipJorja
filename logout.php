<?php
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/members.php';
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && same_origin_ok() && csrf_ok()) {
    require_once __DIR__ . '/private/control_test.php';
    admin_live_remove();   // owner logging out also ends any test-mode viewing started from this session
    control_test_stop();
    member_session_clear();
}
header('Location: index.html');
exit;
