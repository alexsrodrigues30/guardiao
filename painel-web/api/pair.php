<?php
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/policy.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST apenas'], 405);
// Anti-força-bruta no código de pareamento
if (!rate_limit('pair:' . client_ip(), 20, 3600)) json_out(['ok' => false, 'error' => 'Muitas tentativas. Aguarde.'], 429);
$in = json_in();
$code = preg_replace('/\D/', '', (string)($in['code'] ?? ''));

$dev = $code !== '' ? q('SELECT * FROM devices WHERE pair_code = ? AND token IS NULL', [$code])->fetch() : null;
if (!$dev) {
    sleep(2); // dificulta tentativa e erro
    json_out(['ok' => false, 'error' => 'Código inválido ou já usado'], 404);
}

$token = bin2hex(random_bytes(32));
q('UPDATE devices SET token = ?, pair_code = NULL, model = ?, android_version = ?, app_version = ?, last_seen = ? WHERE id = ?', [
    $token,
    mb_substr((string)($in['model'] ?? ''), 0, 120),
    mb_substr((string)($in['android'] ?? ''), 0, 20),
    mb_substr((string)($in['app_version'] ?? ''), 0, 20),
    now(),
    $dev['id'],
]);

$dev = q('SELECT * FROM devices WHERE id = ?', [$dev['id']])->fetch();
json_out(['ok' => true, 'token' => $token] + build_policy($dev));
