<?php
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/policy.php';

// Entrega o arquivo APK ao aparelho pareado, para instalação silenciosa.
$dev = device_from_token();
$apkId = (int)($_GET['id'] ?? 0);

// O APK precisa pertencer ao mesmo dono do aparelho.
$apk = q('SELECT a.* FROM apks a WHERE a.id = ? AND a.user_id = ?', [$apkId, (int)$dev['user_id']])->fetch();
if (!$apk) { http_response_code(404); exit('não encontrado'); }

$file = storage_dir() . '/' . $apk['filename'];
if (!is_file($file)) { http_response_code(404); exit('arquivo ausente'); }

header('Content-Type: application/vnd.android.package-archive');
header('Content-Length: ' . filesize($file));
header('Content-Disposition: attachment; filename="app.apk"');
header('X-APK-Sha256: ' . $apk['sha256']);
header('Cache-Control: no-store');
readfile($file);
