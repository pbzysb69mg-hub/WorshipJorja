<?php
// PUBLIC free download of one freebie only: The Spoilt Scouse Princess Paypig Handbook.
// No login needed. Linked from the homepage and apply.php. Every other freebie stays members-only (api/freebie.php).
// Downloads are recorded in freebie_downloads with member_id NULL, so they show in the owner's Downloads stats.
declare(strict_types=1);
require __DIR__ . '/../private/members.php';

const PUBLIC_HANDBOOK_ID = 'spoilt-scouse-princess-paypig-handbook';

function hb_deny(int $code, string $msg): never {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $msg;
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') { hb_deny(405, 'Method not allowed.'); }

// Ignore any ?id= a visitor might add: this endpoint only ever serves the handbook.
$item = freebie_find(PUBLIC_HANDBOOK_ID);
$file = $item ? (string)($item['file'] ?? '') : '';
$path = $file !== '' ? freebie_path($file) : '';
if (!$item || $file === '' || !is_file($path)) { hb_deny(404, 'Not found.'); }

$size = (int)filesize($path);
http_response_code(200);
header('Content-Type: application/pdf');
header('Content-Length: ' . $size);
header('Content-Disposition: attachment; filename="worship-jorja-The-Spoilt-Scouse-Princess-Paypig-Handbook.pdf"');
header('Cache-Control: public, max-age=300');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if ($method === 'HEAD') { exit; }

// Always recorded as a public (anonymous) download: member_id NULL.
require_once __DIR__ . '/../private/freebie_downloads.php';
freebie_download_record(PUBLIC_HANDBOOK_ID, null);

@set_time_limit(0);
$fh = fopen($path, 'rb');
if ($fh) { fpassthru($fh); fclose($fh); }
