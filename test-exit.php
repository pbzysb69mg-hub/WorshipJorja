<?php
// Leave "view as test toy" and go back to the owner Control panel.
declare(strict_types=1);
require __DIR__ . '/private/members.php';
require __DIR__ . '/private/control_test.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
control_test_stop();
header('Location: /admin/control.php#testmode');
exit;
