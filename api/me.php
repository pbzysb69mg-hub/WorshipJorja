<?php
// Tiny "who am I" for the static pages' navigation. Reveals nothing about anyone else.
declare(strict_types=1);
require __DIR__ . '/../private/members.php';
try {
    $m = member_current();
    if ($m) { json_out(200, ['in' => true, 'name' => (string)$m['display_name'], 'owner' => is_owner($m), 'csrf' => csrf_token()]); }
    json_out(200, ['in' => false]);
} catch (Throwable $ex) {
    error_log('me error: ' . $ex->getMessage());
    json_out(200, ['in' => false]);
}
