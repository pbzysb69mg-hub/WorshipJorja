<?php
// Owner only: serve one Control App image (selfie, task/check-in photo, payment proof). Never public.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';
require_once __DIR__ . '/../private/control_lib.php';
admin_boot(false);
control_schema();
$id = (int)($_GET['id'] ?? 0);
if ($id < 1) { http_response_code(404); exit; }
control_send_image($id, ($_GET['t'] ?? 'thumb') !== 'full');
