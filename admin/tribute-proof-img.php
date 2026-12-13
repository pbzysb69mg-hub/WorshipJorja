<?php
// Admin-only: view a tribute proof screenshot. ?id=<n>&t=thumb|full. Unauthenticated requests are redirected to the admin login.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);   // exits (redirect to login) unless owner session or admin password session
tribute_schema();
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT id FROM tribute_proofs WHERE id = ?');
$st->execute([$id]);
if (!$st->fetchColumn()) { http_response_code(404); header('Content-Type: text/plain'); echo 'Not found.'; exit; }
session_write_close();
tribute_send_image($id, ($_GET['t'] ?? 'thumb') !== 'full');
