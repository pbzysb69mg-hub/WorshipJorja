<?php
// Public catalogue for the Goon Gallery cards. Only safe fields: never the video file or processor id.
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
echo json_encode(['mode' => pay_mode(), 'payment' => payment_mode(), 'videos' => array_values(array_map('video_public', videos_all()))], JSON_UNESCAPED_UNICODE);
