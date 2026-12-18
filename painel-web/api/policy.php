<?php
// Monta a política que o aparelho deve aplicar.
function build_policy(array $dev): array {
    $id = (int)$dev['id'];
    $apps = [];
    foreach (q('SELECT package, allowed, daily_limit_min FROM device_apps WHERE device_id = ?', [$id]) as $r) {
        $apps[$r['package']] = ['a' => (int)$r['allowed'], 'l' => (int)$r['daily_limit_min']];
    }
    $extra = [];
    foreach (q('SELECT package, minutes FROM extra_time WHERE device_id = ? AND day = ?', [$id, date('Y-m-d')]) as $r) {
        $extra[$r['package']] = (int)$r['minutes'];
    }
    $domains = [];
    foreach (q('SELECT domain FROM blocked_domains WHERE device_id = ?', [$id]) as $r) $domains[] = $r['domain'];
    $schedules = [];
    foreach (q('SELECT label, days, start_min, end_min FROM schedules WHERE device_id = ? AND active = 1', [$id]) as $r) {
        $schedules[] = ['label' => $r['label'], 'days' => $r['days'], 's' => (int)$r['start_min'], 'e' => (int)$r['end_min']];
    }
    $geofences = [];
    foreach (q('SELECT id, label, lat, lng, radius_m, ssid, notify_enter, notify_exit FROM geofences WHERE device_id = ? AND active = 1', [$id]) as $r) {
        $geofences[] = ['id' => (int)$r['id'], 'label' => $r['label'],
            'lat' => $r['lat'] !== null ? (float)$r['lat'] : null, 'lng' => $r['lng'] !== null ? (float)$r['lng'] : null,
            'r' => (int)$r['radius_m'], 'ssid' => $r['ssid'], 'ne' => (int)$r['notify_enter'], 'nx' => (int)$r['notify_exit']];
    }
    $contacts = [];
    foreach (q('SELECT name, phone, whatsapp FROM contacts WHERE device_id = ? ORDER BY sort_order, name', [$id]) as $r) {
        $contacts[] = ['name' => $r['name'], 'phone' => $r['phone'], 'wa' => (int)$r['whatsapp']];
    }
    return [
        'name' => $dev['name'],
        'policy_version' => (int)$dev['policy_version'],
        'pin_salt' => $dev['pin_salt'],
        'pin_hash' => $dev['pin_hash'],
        'locked' => (bool)$dev['locked'],
        'install_until' => (int)$dev['install_until'],
        'daily_limit_min' => (int)$dev['daily_limit_min'],
        'location_interval' => (int)$dev['location_interval'],
        'filter_on' => (bool)$dev['filter_on'],
        'safe_search' => (bool)$dev['safe_search'],
        'net_blocked' => (bool)$dev['net_blocked'],
        'safe_dns' => $dev['safe_dns'] ?: '',
        'blocked_domains' => $domains,
        'schedules' => $schedules,
        'geofences' => $geofences,
        'contacts' => $contacts,
        'server_time' => time(),
        'today' => date('Y-m-d'),
        'apps' => (object)$apps,
        'extra' => (object)$extra,
    ];
}

/** Comandos pendentes para o aparelho; marca como enviados. */
function pending_commands(int $deviceId): array {
    $cmds = q("SELECT * FROM commands WHERE device_id = ? AND status = 'pending' ORDER BY id", [$deviceId])->fetchAll();
    $out = [];
    foreach ($cmds as $c) {
        $out[] = ['id' => (int)$c['id'], 'type' => $c['type'], 'payload' => json_decode($c['payload'] ?: '{}', true) ?: new stdClass()];
        q("UPDATE commands SET status = 'sent' WHERE id = ?", [(int)$c['id']]);
    }
    return $out;
}

function device_from_token(): array {
    $tok = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '';
    if ($tok === '' && !empty($_SERVER['HTTP_AUTHORIZATION']) && stripos($_SERVER['HTTP_AUTHORIZATION'], 'Bearer ') === 0) {
        $tok = substr($_SERVER['HTTP_AUTHORIZATION'], 7);
    }
    if ($tok === '') $tok = (string)($_GET['token'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) json_out(['ok' => false, 'error' => 'sem token'], 401);
    $dev = q('SELECT * FROM devices WHERE token = ?', [$tok])->fetch();
    if (!$dev) json_out(['ok' => false, 'error' => 'unpaired'], 401);
    return $dev;
}
