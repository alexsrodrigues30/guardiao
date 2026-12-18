<?php
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/policy.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST apenas'], 405);
$dev = device_from_token();
$id = (int)$dev['id'];
// Recursos de nuvem (localização, comandos, vídeos, alertas) exigem assinatura ativa do dono.
$owner = q('SELECT role, sub_status, sub_until FROM users WHERE id = ?', [(int)$dev['user_id']])->fetch() ?: [];
$cloud = is_premium($owner);
$in = json_in();
$pdo = db();
$pdo->beginTransaction();

$s = fn($v, $n) => mb_substr(trim((string)$v), 0, $n);
$isPkg = fn($p) => is_string($p) && preg_match('/^[A-Za-z0-9_.]{2,190}$/', $p);

/* ---- Informações do aparelho ---- */
$info = $in['info'] ?? [];
q('UPDATE devices SET last_seen = ?, model = COALESCE(?, model), android_version = COALESCE(?, android_version),
   app_version = COALESCE(?, app_version), is_device_owner = ?, battery = ?, current_app = ? WHERE id = ?', [
    now(),
    isset($info['model']) ? $s($info['model'], 120) : null,
    isset($info['android']) ? $s($info['android'], 20) : null,
    isset($info['app_version']) ? $s($info['app_version'], 20) : null,
    !empty($info['device_owner']) ? 1 : 0,
    isset($info['battery']) ? max(0, min(100, (int)$info['battery'])) : null,
    isset($info['current_app']) && $isPkg($info['current_app']) ? $info['current_app'] : null,
    $id,
]);

/* ---- Lista de apps instalados ---- */
$changed = false;
if (isset($in['apps']) && is_array($in['apps'])) {
    $seen = [];
    $ins = $pdo->prepare('INSERT INTO device_apps (device_id, package, label, allowed, category, installed, first_seen) VALUES (?,?,?,?,?,1,?)
        ON DUPLICATE KEY UPDATE label = VALUES(label), category = VALUES(category), installed = 1');
    foreach ($in['apps'] as $a) {
        if (!$isPkg($a['p'] ?? null)) continue;
        $seen[] = $a['p'];
        $ins->execute([$id, $a['p'], $s($a['l'] ?? $a['p'], 190), !empty($a['a']) ? 1 : 0, (int)($a['c'] ?? -1), now()]);
    }
    if ($seen) {
        $ph = implode(',', array_fill(0, count($seen), '?'));
        q("UPDATE device_apps SET installed = 0 WHERE device_id = ? AND package NOT IN ($ph)", array_merge([$id], $seen));
    }
}

/* ---- Alterações feitas no aparelho pelo responsável (modo PIN) ---- */
foreach (($in['changes'] ?? []) as $c) {
    if (!$isPkg($c['p'] ?? null)) continue;
    if (array_key_exists('a', $c)) {
        q('UPDATE device_apps SET allowed = ? WHERE device_id = ? AND package = ?', [!empty($c['a']) ? 1 : 0, $id, $c['p']]);
        $changed = true;
    }
    if (array_key_exists('l', $c)) {
        q('UPDATE device_apps SET daily_limit_min = ? WHERE device_id = ? AND package = ?', [max(0, min(1440, (int)$c['l'])), $id, $c['p']]);
        $changed = true;
    }
}
if (array_key_exists('set_locked', $in)) {
    q('UPDATE devices SET locked = ? WHERE id = ?', [!empty($in['set_locked']) ? 1 : 0, $id]);
    $changed = true;
}
if (array_key_exists('set_install_until', $in)) {
    q('UPDATE devices SET install_until = ? WHERE id = ?', [max(0, (int)$in['set_install_until']), $id]);
    $changed = true;
}

/* ---- Rede Wi-Fi conectada (para criar locais por Wi-Fi) ---- */
$wifi = isset($info['wifi']) ? trim((string)$info['wifi']) : '';
if ($wifi !== '' && mb_strlen($wifi) <= 64 && $wifi !== '<unknown ssid>') {
    q('INSERT INTO device_wifi (device_id, ssid, last_seen) VALUES (?,?,?)
       ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)', [$id, $wifi, now()]);
}

/* ---- Localização ---- */
$loc = $in['location'] ?? null;
if ($cloud && is_array($loc) && isset($loc['lat'], $loc['lng'])) {
    $lat = (float)$loc['lat']; $lng = (float)$loc['lng'];
    if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && !($lat == 0.0 && $lng == 0.0)) {
        $acc = isset($loc['acc']) ? max(0, min(100000, (int)$loc['acc'])) : null;
        $ts = (int)($loc['ts'] ?? 0);
        if ($ts > 20000000000) $ts = intdiv($ts, 1000);
        if ($ts <= 0) $ts = time();
        $at = date('Y-m-d H:i:s', $ts);
        q('UPDATE devices SET lat = ?, lng = ?, loc_acc = ?, loc_at = ? WHERE id = ?', [$lat, $lng, $acc, $at, $id]);
        q('INSERT IGNORE INTO locations (device_id, lat, lng, acc, recorded_at) VALUES (?,?,?,?,?)', [$id, $lat, $lng, $acc, $at]);
    }
}

/* ---- Eventos: chegada/saída de zonas e SOS ---- */
$alertEmails = [];
foreach (($cloud ? ($in['events'] ?? []) : []) as $ev) {
    $type = $ev['type'] ?? '';
    if (!in_array($type, ['enter', 'exit', 'sos', 'battery_low', 'tamper'], true)) continue;
    $lid = $s($ev['id'] ?? '', 40);
    if ($lid === '') continue;
    $gid = isset($ev['gid']) ? (int)$ev['gid'] : null;
    if ($gid !== null) {
        $own = q('SELECT id FROM geofences WHERE id = ? AND device_id = ?', [$gid, $id])->fetch();
        if (!$own) $gid = null;
    }
    $elat = isset($ev['lat']) ? (float)$ev['lat'] : null;
    $elng = isset($ev['lng']) ? (float)$ev['lng'] : null;
    $label = $s($ev['label'] ?? '', 100) ?: null;
    $st = $pdo->prepare('INSERT IGNORE INTO alerts (device_id, local_id, type, geofence_id, label, lat, lng, created_at) VALUES (?,?,?,?,?,?,?,?)');
    $st->execute([$id, $lid, $type, $gid, $label, $elat, $elng, now()]);
    if ($st->rowCount() > 0) $alertEmails[] = [$type, $label, $elat, $elng];
}

/* ---- Resultados de comandos executados no aparelho ---- */
foreach (($in['command_results'] ?? []) as $cr) {
    $cid = (int)($cr['id'] ?? 0);
    $ok = !empty($cr['ok']);
    $res = $s($cr['result'] ?? '', 500) ?: null;
    if ($cid > 0) {
        q("UPDATE commands SET status = ?, result = ?, done_at = ? WHERE id = ? AND device_id = ?",
            [$ok ? 'done' : 'failed', $res, now(), $cid, $id]);
    }
}

/* ---- Tempo de uso ---- */
$up = $pdo->prepare('INSERT INTO usage_daily (device_id, day, package, seconds) VALUES (?,?,?,?)
    ON DUPLICATE KEY UPDATE seconds = VALUES(seconds)');
foreach (($in['usage'] ?? []) as $u) {
    $day = (string)($u['day'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) continue;
    foreach (($u['items'] ?? []) as $pkg => $sec) {
        if (!$isPkg($pkg)) continue;
        $up->execute([$id, $day, $pkg, max(0, min(86400, (int)$sec))]);
    }
}

/* ---- Vídeos / mídia ---- */
$mi = $pdo->prepare('INSERT INTO media_log (device_id, package, title, channel, seen_at, seconds) VALUES (?,?,?,?,?,?)
    ON DUPLICATE KEY UPDATE seconds = GREATEST(seconds, VALUES(seconds))');
foreach (($cloud ? ($in['media'] ?? []) : []) as $m) {
    if (!$isPkg($m['p'] ?? null) || trim((string)($m['t'] ?? '')) === '') continue;
    $ts = (int)($m['ts'] ?? 0);
    if ($ts > 20000000000) $ts = intdiv($ts, 1000); // milissegundos
    if ($ts <= 0) $ts = time();
    $mi->execute([$id, $m['p'], $s($m['t'], 400), $s($m['c'] ?? '', 200), date('Y-m-d H:i:s', $ts), max(0, (int)($m['s'] ?? 0))]);
}

/* ---- Pedidos da criança ---- */
$ri = $pdo->prepare('INSERT IGNORE INTO app_requests (device_id, local_id, type, package, label, note, created_at) VALUES (?,?,?,?,?,?,?)');
foreach (($in['requests'] ?? []) as $r) {
    $type = $r['type'] ?? '';
    if (!in_array($type, ['unlock', 'install', 'time'], true)) continue;
    $lid = $s($r['id'] ?? '', 40);
    if ($lid === '') continue;
    $ri->execute([$id, $lid, $type, $isPkg($r['p'] ?? null) ? $r['p'] : null, $s($r['l'] ?? 'App', 190), $s($r['note'] ?? '', 300) ?: null, now()]);
}

if ($changed) bump_policy($id);
$pdo->commit();

/* ---- E-mails de alerta (fora da transação) ---- */
if ($alertEmails) {
    require_once __DIR__ . '/../inc/mailer.php';
    foreach ($alertEmails as [$t, $lb, $la, $ln]) notify_alert($id, $t, $lb, $la, $ln);
}

/* ---- Resposta: política + status dos pedidos ---- */
$dev = q('SELECT * FROM devices WHERE id = ?', [$id])->fetch();
$reqStatus = [];
foreach (q("SELECT local_id, status FROM app_requests WHERE device_id = ? AND created_at >= ?", [$id, date('Y-m-d H:i:s', time() - 3 * 86400)]) as $r) {
    $reqStatus[$r['local_id']] = $r['status'];
}
$commands = $cloud ? pending_commands($id) : [];
json_out(['ok' => true, 'requests' => (object)$reqStatus, 'commands' => $commands] + build_policy($dev));
