<?php
/**
 * Tarefas agendadas. Configure no cPanel (Cron Jobs) uma vez por semana, ex. segunda 8h:
 *   wget -q -O /dev/null "https://seusite.com.br/guardiao/cron/tasks.php?key=SUA_CRON_KEY"
 * Pode rodar diariamente também: o resumo semanal só é enviado uma vez por semana.
 */
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/mailer.php';

$cli = php_sapi_name() === 'cli';
$key = $cli ? ($argv[1] ?? '') : ($_GET['key'] ?? '');
if (!cfg('cron_key') || !hash_equals((string)cfg('cron_key'), (string)$key)) {
    http_response_code(403);
    exit('chave inválida');
}
header('Content-Type: text/plain; charset=utf-8');

/* ===== 1) Aparelho silenciou (offline): roda em toda chamada ===== */
$offMin = (int)cfg('offline_minutes', 180);
$mudos = q("SELECT id, name, last_seen FROM devices
    WHERE token IS NOT NULL AND last_seen IS NOT NULL
      AND last_seen < (NOW() - INTERVAL ? MINUTE)
      AND last_seen > (NOW() - INTERVAL 2 DAY)", [$offMin])->fetchAll();
$offCount = 0;
foreach ($mudos as $d) {
    $lid = 'offline-' . date('Y-m-d');
    $st = q('INSERT IGNORE INTO alerts (device_id, local_id, type, label, created_at) VALUES (?,?,?,?,?)',
        [$d['id'], $lid, 'offline', 'sem sincronizar desde ' . date('d/m H:i', strtotime($d['last_seen'])), now()]);
    if ($st->rowCount() > 0) {
        $offCount++;
        if (mail_enabled()) { require_once __DIR__ . '/../inc/mailer.php'; notify_alert((int)$d['id'], 'offline', null, null, null); }
    }
}
echo "Aparelhos silenciosos novos: $offCount\n";

/* ===== 2) Resumo semanal (uma vez por semana) ===== */
$weekTag = date('o-W');
$marker = storage_dir() . '/../weekly_' . $weekTag . '.done';
if (file_exists($marker)) { echo "Resumo da semana $weekTag já enviado.\n"; exit; }

if (!mail_enabled()) { echo "E-mail desativado em config.php (mail_enabled).\n"; exit; }
require_once __DIR__ . '/../inc/mailer.php';

$since = date('Y-m-d', strtotime('-7 days'));
$users = q("SELECT * FROM users WHERE active = 1 AND weekly_report = 1")->fetchAll();
$sent = 0;

foreach ($users as $u) {
    $devs = q('SELECT * FROM devices WHERE user_id = ?', [$u['id']])->fetchAll();
    if (!$devs) continue;
    $blocks = '';
    foreach ($devs as $d) {
        $did = (int)$d['id'];
        $total = (int)q('SELECT COALESCE(SUM(seconds),0) s FROM usage_daily WHERE device_id = ? AND day >= ?', [$did, $since])->fetch()['s'];
        $topApps = q('SELECT a.label, SUM(u.seconds) s FROM usage_daily u
            JOIN device_apps a ON a.device_id=u.device_id AND a.package=u.package
            WHERE u.device_id = ? AND u.day >= ? GROUP BY u.package ORDER BY s DESC LIMIT 3', [$did, $since])->fetchAll();
        $vids = (int)q('SELECT COUNT(*) c FROM media_log WHERE device_id = ? AND seen_at >= ?', [$did, $since . ' 00:00:00'])->fetch()['c'];
        $reqs = (int)q('SELECT COUNT(*) c FROM app_requests WHERE device_id = ? AND created_at >= ?', [$did, $since . ' 00:00:00'])->fetch()['c'];
        $alerts = (int)q('SELECT COUNT(*) c FROM alerts WHERE device_id = ? AND created_at >= ?', [$did, $since . ' 00:00:00'])->fetch()['c'];
        $h = intdiv($total, 3600); $m = intdiv($total % 3600, 60);
        $appList = $topApps ? implode(', ', array_map(fn($a) => h($a['label']) . ' (' . intdiv((int)$a['s'], 60) . ' min)', $topApps)) : '—';
        $blocks .= '<div style="border:1px solid #e4e6f0;border-radius:10px;padding:12px;margin:10px 0">'
            . '<b>' . h($d['name']) . '</b>'
            . '<p style="margin:6px 0">⏱️ Tempo de tela na semana: <b>' . ($h ? $h . 'h' : '') . $m . 'min</b></p>'
            . '<p style="margin:6px 0;color:#6b7090">Apps mais usados: ' . $appList . '</p>'
            . '<p style="margin:6px 0;color:#6b7090">' . $vids . ' vídeos · ' . $reqs . ' pedidos · ' . $alerts . ' alertas</p>'
            . '</div>';
    }
    $body = '<h2 style="margin:0 0 4px">Resumo da semana</h2>'
        . '<p style="color:#6b7090">' . date('d/m', strtotime($since)) . ' a ' . date('d/m') . '</p>' . $blocks
        . '<p style="color:#6b7090;font-size:13px">Para parar de receber, desligue o resumo em Minha conta no painel.</p>';
    if (send_mail($u['email'], 'Resumo da semana — ' . cfg('app_name'), $body)) $sent++;
}

@file_put_contents($marker, date('c'));
// limpa marcadores antigos
foreach (glob(storage_dir() . '/../weekly_*.done') as $f) if (filemtime($f) < time() - 40 * 86400) @unlink($f);

echo "Resumo semanal enviado para $sent responsável(is).\n";
