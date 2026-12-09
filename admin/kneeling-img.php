<?php
// Admin-only: view any Kneeling Wall image (pending or approved). ?id=<n>&t=thumb|full
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);   // redirects to the admin login if not signed in
kneeling_schema();
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT id FROM kneeling_wall WHERE id = ?');
$st->execute([$id]);
if (!$st->fetchColumn()) { http_response_code(404); header('Content-Type: text/plain'); echo 'Not found.'; exit; }
session_write_close();
kneeling_send_image($id, ($_GET['t'] ?? 'thumb') !== 'full', 'private, no-store');
