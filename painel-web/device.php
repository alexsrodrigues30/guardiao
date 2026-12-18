<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$me = require_login();

$id = (int)($_GET['id'] ?? 0);
$tab = $_GET['tab'] ?? 'resumo';
$dev = own_device($me, $id);
if (!$dev) { header('Location: index.php'); exit; }

/* Consulta rápida (JS) da última localização e dos comandos */
if (($_GET['ajax'] ?? '') === 'status') {
    $c = q("SELECT COUNT(*) c FROM commands WHERE device_id = ? AND status IN ('pending','sent')", [$id])->fetch()['c'];
    json_out(['loc_at' => $dev['loc_at'], 'open_cmds' => (int)$c]);
}
$today = date('Y-m-d');
$self = 'device.php?id=' . $id . '&tab=';

/* ================= Ações ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    $pkg = (string)($_POST['package'] ?? '');
    $back = $tab;

    switch ($a) {
        case 'toggle_app':
            q('UPDATE device_apps SET allowed = ? WHERE device_id = ? AND package = ?', [(int)!empty($_POST['allowed']), $id, $pkg]);
            bump_policy($id);
            break;
        case 'set_limit':
            $m = max(0, min(1440, (int)($_POST['minutes'] ?? 0)));
            q('UPDATE device_apps SET daily_limit_min = ? WHERE device_id = ? AND package = ?', [$m, $id, $pkg]);
            bump_policy($id);
            flash('Limite salvo.');
            break;
        case 'add_time':
            $m = max(1, min(600, (int)($_POST['minutes'] ?? 30)));
            q('INSERT INTO extra_time (device_id, day, package, minutes) VALUES (?,?,?,?)
               ON DUPLICATE KEY UPDATE minutes = minutes + VALUES(minutes)', [$id, $today, $pkg, $m]);
            bump_policy($id);
            flash("+$m min liberados hoje.");
            break;
        case 'request':
            $r = q('SELECT * FROM app_requests WHERE id = ? AND device_id = ?', [(int)$_POST['rid'], $id])->fetch();
            if ($r && $r['status'] === 'pending') {
                $ok = ($_POST['decision'] ?? '') === 'approve';
                q('UPDATE app_requests SET status = ?, resolved_at = ? WHERE id = ?', [$ok ? 'approved' : 'denied', now(), $r['id']]);
                if ($ok) {
                    if ($r['type'] === 'unlock' && $r['package']) {
                        q('UPDATE device_apps SET allowed = 1 WHERE device_id = ? AND package = ?', [$id, $r['package']]);
                    } elseif ($r['type'] === 'install') {
                        q('UPDATE devices SET install_until = ? WHERE id = ?', [time() + 20 * 60, $id]);
                    } elseif ($r['type'] === 'time' && $r['package']) {
                        $m = max(5, min(240, (int)($_POST['minutes'] ?? 30)));
                        q('INSERT INTO extra_time (device_id, day, package, minutes) VALUES (?,?,?,?)
                           ON DUPLICATE KEY UPDATE minutes = minutes + VALUES(minutes)', [$id, $today, $r['package'], $m]);
                    }
                }
                bump_policy($id);
                flash($ok ? 'Pedido aprovado.' : 'Pedido recusado.');
            }
            break;
        case 'lock':
            q('UPDATE devices SET locked = ? WHERE id = ?', [(int)!empty($_POST['locked']), $id]);
            bump_policy($id);
            flash(!empty($_POST['locked']) ? 'Aparelho será bloqueado em instantes.' : 'Aparelho desbloqueado.');
            break;
        case 'netblock':
            q('UPDATE devices SET net_blocked = ? WHERE id = ?', [!empty($_POST['net']) ? 1 : 0, $id]);
            bump_policy($id);
            flash(!empty($_POST['net']) ? 'Internet bloqueada no aparelho.' : 'Internet liberada.');
            break;
        case 'install_window':
            $m = max(0, min(120, (int)($_POST['minutes'] ?? 0)));
            q('UPDATE devices SET install_until = ? WHERE id = ?', [$m ? time() + $m * 60 : 0, $id]);
            bump_policy($id);
            flash($m ? "Instalação liberada por $m min." : 'Instalação bloqueada.');
            break;
        case 'command':
            $type = $_POST['type'] ?? '';
            $names = ['locate' => 'Localização pedida', 'ring' => 'Alarme enviado', 'lock_screen' => 'Tela será travada',
                      'reboot' => 'Aparelho será reiniciado', 'message' => 'Mensagem enviada', 'wipe' => 'Apagamento enviado'];
            if (!$dev['token']) { flash('O aparelho ainda não foi pareado.'); break; }
            if (!isset($names[$type])) break;
            $payload = [];
            if ($type === 'message') {
                $txt = trim($_POST['text'] ?? '');
                if ($txt === '') { flash('Escreva a mensagem.'); break; }
                $payload['text'] = mb_substr($txt, 0, 300);
            }
            if ($type === 'ring') $payload['seconds'] = 30;
            if ($type === 'wipe' && trim($_POST['confirm'] ?? '') !== 'APAGAR') { flash('Digite APAGAR para confirmar.'); break; }
            queue_command($id, $type, $payload);
            flash($names[$type] . '. O aparelho recebe em até 1 minuto.');
            break;
        case 'install_apk':
            $apk = q('SELECT * FROM apks WHERE id = ? AND user_id = ?', [(int)$_POST['apk_id'], $me['id']])->fetch();
            if ($apk && $dev['token']) {
                queue_command($id, 'install', ['apk_id' => (int)$apk['id'], 'sha256' => $apk['sha256'], 'label' => $apk['label'],
                    'package' => $apk['package'], 'size' => (int)$apk['size'], 'auto_allow' => (bool)$apk['auto_allow']]);
                flash('Instalação de ' . $apk['label'] . ' enviada. Acompanhe na aba Ações.');
            }
            break;
        case 'uninstall':
            if ($pkg !== '' && $dev['token']) {
                queue_command($id, 'uninstall', ['package' => $pkg, 'label' => $_POST['label'] ?? $pkg]);
                flash('Desinstalação enviada.');
            }
            break;
        case 'loc_interval':
            $m = (int)($_POST['minutes'] ?? 15);
            if (!in_array($m, [0, 5, 10, 15, 30, 60], true)) $m = 15;
            q('UPDATE devices SET location_interval = ? WHERE id = ?', [$m, $id]);
            bump_policy($id);
            flash($m ? "Localização a cada $m min." : 'Localização automática desligada.');
            break;
        case 'set_daily':
            $m = max(0, min(1440, (int)($_POST['minutes'] ?? 0)));
            q('UPDATE devices SET daily_limit_min = ? WHERE id = ?', [$m, $id]);
            bump_policy($id);
            flash($m ? "Limite total de $m min/dia." : 'Limite total de tela desligado.');
            break;
        case 'set_safe_search':
            q('UPDATE devices SET safe_search = ? WHERE id = ?', [!empty($_POST['safe_search']) ? 1 : 0, $id]);
            bump_policy($id);
            flash('Modo seguro de busca atualizado.');
            break;
        case 'add_geofence':
            $lat = (float)($_POST['lat'] ?? 0); $lng = (float)($_POST['lng'] ?? 0);
            $label = trim($_POST['label'] ?? '');
            $rad = max(50, min(5000, (int)($_POST['radius'] ?? 150)));
            if ($label !== '' && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && !($lat == 0.0 && $lng == 0.0)) {
                q('INSERT INTO geofences (device_id, label, lat, lng, radius_m, notify_enter, notify_exit, created_at) VALUES (?,?,?,?,?,?,?,?)',
                    [$id, mb_substr($label, 0, 100), $lat, $lng, $rad, empty($_POST['notify_enter']) ? 0 : 1, empty($_POST['notify_exit']) ? 0 : 1, now()]);
                bump_policy($id);
                flash('Zona criada.');
            } else flash('Marque o centro no mapa e dê um nome.');
            break;
        case 'del_geofence':
            q('DELETE FROM geofences WHERE device_id = ? AND id = ?', [$id, (int)$_POST['gid']]);
            bump_policy($id);
            break;
        case 'add_wifi_place':
            $ssid = trim($_POST['ssid'] ?? '');
            $label = trim($_POST['label'] ?? '');
            if ($ssid !== '' && $label !== '' && mb_strlen($ssid) <= 64) {
                q('INSERT INTO geofences (device_id, label, ssid, radius_m, notify_enter, notify_exit, created_at) VALUES (?,?,?,0,?,?,?)',
                    [$id, mb_substr($label, 0, 100), $ssid, empty($_POST['notify_enter']) ? 0 : 1, empty($_POST['notify_exit']) ? 0 : 1, now()]);
                bump_policy($id);
                flash('Local por Wi-Fi criado.');
            } else flash('Escolha a rede e dê um nome ao local.');
            break;
        case 'add_contact':
            $cname = trim($_POST['cname'] ?? '');
            $phone = preg_replace('/[^0-9+]/', '', $_POST['phone'] ?? '');
            if ($cname !== '' && strlen($phone) >= 8) {
                q('INSERT INTO contacts (device_id, name, phone, whatsapp, created_at) VALUES (?,?,?,?,?)',
                    [$id, mb_substr($cname, 0, 100), mb_substr($phone, 0, 30), empty($_POST['whatsapp']) ? 0 : 1, now()]);
                bump_policy($id);
                flash('Contato adicionado.');
            } else flash('Informe nome e um número válido (com DDD).');
            break;
        case 'del_contact':
            q('DELETE FROM contacts WHERE device_id = ? AND id = ?', [$id, (int)$_POST['cid']]);
            bump_policy($id);
            break;
        case 'quick_block':
            $cat = (int)($_POST['cat'] ?? -99);
            $on = empty($_POST['block']) ? 1 : 0; // block=1 -> allowed=0
            $n = q('UPDATE device_apps SET allowed = ? WHERE device_id = ? AND installed = 1 AND is_system = 0 AND category = ?',
                [$on, $id, $cat])->rowCount();
            bump_policy($id);
            flash($n . ' app(s) ' . ($on ? 'liberado(s)' : 'bloqueado(s)') . '.');
            break;
        case 'set_filter':
            $dns = trim($_POST['safe_dns'] ?? '');
            if ($dns === '__custom__') $dns = trim($_POST['safe_dns_custom'] ?? '');
            // aceita só um hostname de DNS (ex.: abc123.dns.nextdns.io)
            if ($dns !== '' && !preg_match('/^[a-z0-9.-]{3,190}$/i', $dns)) $dns = '';
            q('UPDATE devices SET filter_on = ?, safe_dns = ? WHERE id = ?',
                [!empty($_POST['filter_on']) ? 1 : 0, $dns ?: null, $id]);
            bump_policy($id);
            flash('Filtro de sites atualizado.');
            break;
        case 'add_domain':
            $dom = strtolower(trim($_POST['domain'] ?? ''));
            $dom = preg_replace('#^https?://#', '', $dom);
            $dom = explode('/', $dom)[0];
            if (preg_match('/^[a-z0-9.-]{3,190}$/', $dom)) {
                q('INSERT IGNORE INTO blocked_domains (device_id, domain, created_at) VALUES (?,?,?)', [$id, $dom, now()]);
                bump_policy($id);
            } else flash('Domínio inválido.');
            break;
        case 'del_domain':
            q('DELETE FROM blocked_domains WHERE device_id = ? AND id = ?', [$id, (int)$_POST['dom_id']]);
            bump_policy($id);
            break;
        case 'add_schedule':
            $label = trim($_POST['label'] ?? '') ?: 'Horário';
            $days = preg_replace('/[^1-7]/', '', $_POST['days'] ?? '') ?: '1234567';
            [$sh, $smin] = array_pad(explode(':', $_POST['start'] ?? '21:00'), 2, '0');
            [$eh, $emin] = array_pad(explode(':', $_POST['end'] ?? '07:00'), 2, '0');
            $start = ((int)$sh % 24) * 60 + ((int)$smin % 60);
            $end = ((int)$eh % 24) * 60 + ((int)$emin % 60);
            q('INSERT INTO schedules (device_id, label, days, start_min, end_min, created_at) VALUES (?,?,?,?,?,?)',
                [$id, mb_substr($label, 0, 100), $days, $start, $end, now()]);
            bump_policy($id);
            flash('Horário adicionado.');
            break;
        case 'del_schedule':
            q('DELETE FROM schedules WHERE device_id = ? AND id = ?', [$id, (int)$_POST['sched_id']]);
            bump_policy($id);
            break;
        case 'rename':
            $n = trim($_POST['name'] ?? '');
            if ($n !== '') q('UPDATE devices SET name = ? WHERE id = ?', [$n, $id]);
            break;
        case 'set_pin':
            $pin = trim($_POST['pin'] ?? '');
            if (preg_match('/^\d{4,8}$/', $pin)) {
                $salt = bin2hex(random_bytes(8));
                q('UPDATE devices SET pin_salt = ?, pin_hash = ? WHERE id = ?', [$salt, pin_hash_for($salt, $pin), $id]);
                bump_policy($id);
                flash('PIN alterado. O aparelho recebe na próxima sincronização.');
            } else {
                flash('O PIN precisa ter de 4 a 8 números.');
            }
            break;
        case 'repair':
            q('UPDATE devices SET token = NULL, pair_code = ? WHERE id = ?', [(string)random_int(100000, 999999), $id]);
            flash('Novo código gerado. O aparelho antigo foi desconectado.');
            break;
        case 'delete':
            q('DELETE FROM devices WHERE id = ?', [$id]);
            flash('Aparelho removido do painel.');
            header('Location: index.php');
            exit;
    }
    header('Location: ' . $self . urlencode($back));
    exit;
}

/* ================= Dados ================= */
$pending = (int)q("SELECT COUNT(*) c FROM app_requests WHERE device_id=? AND status='pending'", [$id])->fetch()['c'];
$labels = [];
foreach (q('SELECT package, label FROM device_apps WHERE device_id = ?', [$id]) as $r) $labels[$r['package']] = $r['label'];
$lbl = fn($p) => $labels[$p] ?? $p;

$head = $tab === 'mapa'
    ? '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css"><script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>'
    : '';
layout_top($dev['name'], $me, 'index.php', $head);
$on = is_online($dev['last_seen']);
?>
<div class="devhead">
  <span class="dot <?= $on ? 'on' : 'off' ?>"></span>
  <span><?= $on ? 'Online' : 'Visto ' . h(time_ago($dev['last_seen'])) ?></span>
  <?php if ($dev['battery'] !== null): ?><span class="muted">· 🔋 <?= (int)$dev['battery'] ?>%</span><?php endif; ?>
  <?php if ($on && $dev['current_app']): ?><span class="muted">· usando <b><?= h($lbl($dev['current_app'])) ?></b></span><?php endif; ?>
</div>

<nav class="tabs">
  <?php foreach (['resumo' => 'Resumo', 'mapa' => 'Mapa', 'apps' => 'Apps', 'contatos' => 'Contatos', 'videos' => 'Vídeos', 'pedidos' => 'Pedidos' . ($pending ? " ($pending)" : ''), 'acoes' => 'Ações', 'config' => 'Ajustes'] as $k => $v): ?>
    <a href="<?= h($self . $k) ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= h($v) ?></a>
  <?php endforeach; ?>
</nav>

<?php
$premiumTabs = ['mapa', 'acoes', 'videos'];
if (in_array($tab, $premiumTabs, true) && !is_premium($me)):
?>
  <div class="card" style="text-align:center">
    <div style="font-size:40px">🔒</div>
    <p><b>Recurso da assinatura</b></p>
    <p class="muted">Localização, mapa, ações remotas e os vídeos assistidos fazem parte do plano pago. No gratuito você controla apps, tempo e horários.</p>
    <a class="btn block" href="assinatura.php">Ver planos (a partir de R$ 9,90)</a>
  </div>
<?php elseif ($tab === 'resumo'):
    $day = $_GET['day'] ?? $today;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = $today;
    $rows = q('SELECT package, seconds FROM usage_daily WHERE device_id = ? AND day = ? AND seconds >= 30 ORDER BY seconds DESC', [$id, $day])->fetchAll();
    $total = array_sum(array_column($rows, 'seconds'));
    $max = $rows ? max(array_column($rows, 'seconds')) : 1;
    $week = q('SELECT day, SUM(seconds) s FROM usage_daily WHERE device_id = ? AND day >= ? GROUP BY day ORDER BY day', [$id, date('Y-m-d', strtotime('-6 days'))])->fetchAll();
    $wk = [];
    foreach ($week as $w) $wk[$w['day']] = (int)$w['s'];
    $wmax = max(1, ...array_values($wk ?: [1]));
    $dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
?>
  <div class="card">
    <div class="row"><b class="grow">Últimos 7 dias</b></div>
    <div class="week">
      <?php for ($i = 6; $i >= 0; $i--): $dd = date('Y-m-d', strtotime("-$i days")); $s = $wk[$dd] ?? 0; ?>
        <a href="<?= h($self . 'resumo&day=' . $dd) ?>" class="wcol <?= $dd === $day ? 'sel' : '' ?>">
          <span class="wval"><?= $s ? fmt_dur($s) : '' ?></span>
          <span class="wbar" style="height:<?= max(2, round($s / $wmax * 100)) ?>%"></span>
          <small><?= $dias[(int)date('w', strtotime($dd))] ?></small>
        </a>
      <?php endfor; ?>
    </div>
  </div>
  <div class="card">
    <div class="row"><b class="grow"><?= $day === $today ? 'Hoje' : date('d/m', strtotime($day)) ?></b><b><?= fmt_dur($total) ?></b></div>
    <?php if (!$rows): ?><p class="muted">Sem uso registrado.</p><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <div class="bar-row">
        <div class="row"><span class="grow"><?= h($lbl($r['package'])) ?></span><span><?= fmt_dur((int)$r['seconds']) ?></span></div>
        <div class="bar"><span style="width:<?= round($r['seconds'] / $max * 100) ?>%"></span></div>
      </div>
    <?php endforeach; ?>
  </div>

<?php elseif ($tab === 'apps'):
    $apps = q('SELECT a.*, COALESCE(u.seconds,0) today_sec, COALESCE(e.minutes,0) extra
      FROM device_apps a
      LEFT JOIN usage_daily u ON u.device_id=a.device_id AND u.package=a.package AND u.day=?
      LEFT JOIN extra_time e ON e.device_id=a.device_id AND e.package=a.package AND e.day=?
      WHERE a.device_id=? AND a.installed=1 ORDER BY a.allowed DESC, a.label', [$today, $today, $id])->fetchAll();
?>
<?php $myApks = q('SELECT id, label, version_name FROM apks WHERE user_id = ? ORDER BY label', [$me['id']])->fetchAll(); ?>
  <div class="card">
    <b>Instalar APK neste aparelho</b>
    <?php if ($myApks): ?>
      <form method="post" class="row" style="margin-top:8px">
        <?= csrf_field() ?><input type="hidden" name="action" value="install_apk">
        <select name="apk_id" class="grow"><?php foreach ($myApks as $k): ?><option value="<?= (int)$k['id'] ?>"><?= h($k['label']) ?><?= $k['version_name'] ? ' (' . h($k['version_name']) . ')' : '' ?></option><?php endforeach; ?></select>
        <button class="btn">Instalar</button>
      </form>
      <small class="muted">Instala sozinho, sem a criança tocar em nada (precisa do Device Owner ativo).</small>
    <?php else: ?>
      <p class="muted">Envie arquivos APK na aba <a class="link" href="apks.php">📦 APKs</a> para instalar remotamente.</p>
    <?php endif; ?>
  </div>
  <?php
  $cats = [0 => '🎮 Jogos', 2 => '🎬 Vídeo', 4 => '💬 Redes sociais'];
  $catCount = [];
  foreach (q('SELECT category, COUNT(*) c, SUM(allowed) a FROM device_apps WHERE device_id = ? AND installed = 1 AND is_system = 0 GROUP BY category', [$id]) as $r)
    $catCount[(int)$r['category']] = ['n' => (int)$r['c'], 'a' => (int)$r['a']];
  ?>
  <div class="card">
    <b>Bloqueio rápido por categoria</b>
    <p class="muted">Bloqueia ou libera de uma vez todos os apps da categoria.</p>
    <?php foreach ($cats as $cid => $clabel): if (empty($catCount[$cid])) continue; $cc = $catCount[$cid]; ?>
      <div class="row small">
        <span class="grow"><?= $clabel ?> <small class="muted">(<?= $cc['n'] ?> app<?= $cc['n'] > 1 ? 's' : '' ?>, <?= $cc['a'] ?> liberado<?= $cc['a'] != 1 ? 's' : '' ?>)</small></span>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="quick_block"><input type="hidden" name="cat" value="<?= $cid ?>"><input type="hidden" name="block" value="1">
          <button class="btn sm ghost">Bloquear</button></form>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="quick_block"><input type="hidden" name="cat" value="<?= $cid ?>">
          <button class="btn sm ghost">Liberar</button></form>
      </div>
    <?php endforeach; ?>
    <?php if (!array_intersect_key($cats, $catCount)): ?><p class="muted">As categorias aparecem depois que o aparelho sincronizar.</p><?php endif; ?>
  </div>
  <p class="muted">Ligue os apps que a criança pode usar. Limite 0 = sem limite diário.</p>
  <?php if (!$apps): ?><div class="card muted">A lista aparece depois que o aparelho sincronizar pela primeira vez.</div><?php endif; ?>
  <?php foreach ($apps as $ap): $lim = (int)$ap['daily_limit_min']; ?>
    <div class="card app">
      <form method="post" class="row">
        <?= csrf_field() ?><input type="hidden" name="action" value="toggle_app"><input type="hidden" name="package" value="<?= h($ap['package']) ?>">
        <span class="grow"><b><?= h($ap['label']) ?></b><br><small class="muted"><?= h($ap['package']) ?></small></span>
        <label class="switch"><input type="checkbox" name="allowed" value="1" data-autosubmit <?= $ap['allowed'] ? 'checked' : '' ?>><span></span></label>
      </form>
      <?php if ($ap['allowed']): ?>
        <div class="row small">
          <span class="grow muted">Hoje: <?= fmt_dur((int)$ap['today_sec']) ?><?= $lim ? ' de ' . ($lim + (int)$ap['extra']) . ' min' : '' ?></span>
          <form method="post" class="inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="set_limit"><input type="hidden" name="package" value="<?= h($ap['package']) ?>">
            <input name="minutes" type="number" min="0" max="1440" value="<?= $lim ?>" class="num"> min/dia
            <button class="btn sm">OK</button>
          </form>
        </div>
        <?php if ($lim): ?>
          <form method="post" class="row small">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_time"><input type="hidden" name="package" value="<?= h($ap['package']) ?>">
            <span class="grow muted">Dar tempo extra hoje</span>
            <button class="btn sm ghost" name="minutes" value="15">+15</button>
            <button class="btn sm ghost" name="minutes" value="30">+30</button>
            <button class="btn sm ghost" name="minutes" value="60">+60</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (!$ap['is_system']): ?>
        <form method="post" class="row small" data-confirm="Desinstalar <?= h($ap['label']) ?> do aparelho?">
          <?= csrf_field() ?><input type="hidden" name="action" value="uninstall"><input type="hidden" name="package" value="<?= h($ap['package']) ?>"><input type="hidden" name="label" value="<?= h($ap['label']) ?>">
          <span class="grow"></span><button class="btn sm ghost">Desinstalar</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

<?php elseif ($tab === 'contatos'):
    $contacts = q('SELECT * FROM contacts WHERE device_id = ? ORDER BY sort_order, name', [$id])->fetchAll();
?>
  <p class="muted">A criança liga para estes contatos com um toque, pela tela do Guardião — mesmo que o app de telefone esteja bloqueado. O WhatsApp só abre se o app estiver liberado para ela.</p>
  <?php foreach ($contacts as $c): ?>
    <div class="card">
      <div class="row">
        <span class="grow"><b><?= h($c['name']) ?></b><br><small class="muted"><?= h($c['phone']) ?><?= $c['whatsapp'] ? ' · 💬 WhatsApp' : '' ?></small></span>
        <form method="post" data-confirm="Remover <?= h($c['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="del_contact"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>">
          <button class="btn sm ghost">Remover</button></form>
      </div>
    </div>
  <?php endforeach; ?>
  <details class="card" <?= $contacts ? '' : 'open' ?>>
    <summary><b>+ Adicionar contato</b></summary>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_contact">
      <label>Nome<input name="cname" placeholder="Ex.: Vovó" maxlength="100" required></label>
      <label>Número com DDD<input name="phone" inputmode="tel" placeholder="Ex.: +55 17 99999-0000" required></label>
      <label class="checks"><input type="checkbox" name="whatsapp" checked> Permitir chamar no WhatsApp</label>
      <button class="btn">Adicionar</button>
    </form>
    <small class="muted">Dica: inclua o DDD (e o 55 do Brasil) para o WhatsApp funcionar.</small>
  </details>

<?php elseif ($tab === 'videos'):
    $vids = q('SELECT * FROM media_log WHERE device_id = ? ORDER BY seen_at DESC LIMIT 300', [$id])->fetchAll();
    $lastDay = null;
?>
  <p class="muted">Vídeos e músicas tocados no aparelho (YouTube, YouTube Kids e outros players).</p>
  <?php if (!$vids): ?><div class="card muted">Nenhum vídeo registrado ainda.</div><?php endif; ?>
  <?php foreach ($vids as $v): $dday = date('d/m/Y', strtotime($v['seen_at']));
    if ($dday !== $lastDay): $lastDay = $dday; ?><h3 class="dayhead"><?= $dday === date('d/m/Y') ? 'Hoje' : $dday ?></h3><?php endif; ?>
    <a class="card video" target="_blank" rel="noopener" href="https://www.youtube.com/results?search_query=<?= urlencode($v['title'] . ' ' . $v['channel']) ?>">
      <span class="vtime"><?= date('H:i', strtotime($v['seen_at'])) ?></span>
      <span class="grow"><b><?= h($v['title']) ?></b><br><small class="muted"><?= h($v['channel'] ?: '') ?> · <?= h($lbl($v['package'])) ?><?= $v['seconds'] ? ' · ' . fmt_dur((int)$v['seconds']) : '' ?></small></span>
    </a>
  <?php endforeach; ?>

<?php elseif ($tab === 'pedidos'):
    $reqs = q('SELECT * FROM app_requests WHERE device_id = ? ORDER BY status = \'pending\' DESC, created_at DESC LIMIT 100', [$id])->fetchAll();
    $tipos = ['unlock' => 'Liberar app', 'install' => 'Instalar app', 'time' => 'Mais tempo'];
?>
  <?php if (!$reqs): ?><div class="card muted">Nenhum pedido. Quando a criança pedir um app ou mais tempo pelo Guardião, aparece aqui.</div><?php endif; ?>
  <?php foreach ($reqs as $r): ?>
    <div class="card req <?= h($r['status']) ?>">
      <div class="row"><span class="badge <?= $r['type'] === 'install' ? 'blue' : '' ?>"><?= $tipos[$r['type']] ?></span><span class="grow"></span><small class="muted"><?= h(time_ago($r['created_at'])) ?></small></div>
      <p><b><?= h($r['label']) ?></b><?php if ($r['note']): ?><br><span class="muted">“<?= h($r['note']) ?>”</span><?php endif; ?></p>
      <?php if ($r['status'] === 'pending'): ?>
        <form method="post" class="row">
          <?= csrf_field() ?><input type="hidden" name="action" value="request"><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>">
          <?php if ($r['type'] === 'time'): ?>
            <select name="minutes"><option>15</option><option selected>30</option><option>60</option></select><span class="muted">min</span>
          <?php endif; ?>
          <span class="grow"></span>
          <button class="btn ghost" name="decision" value="deny">Recusar</button>
          <button class="btn" name="decision" value="approve">Aprovar</button>
        </form>
        <?php if ($r['type'] === 'install'): ?><small class="muted">Aprovar libera a Play Store por 20 min; o app instalado nesse período já fica liberado.</small><?php endif; ?>
      <?php else: ?>
        <small class="<?= $r['status'] === 'approved' ? 'ok' : 'error' ?>"><?= $r['status'] === 'approved' ? 'Aprovado' : 'Recusado' ?> <?= h(time_ago($r['resolved_at'])) ?></small>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

<?php elseif ($tab === 'mapa'):
    $day = $_GET['day'] ?? $today;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = $today;
    $pts = q('SELECT lat, lng, acc, recorded_at FROM locations WHERE device_id = ? AND recorded_at >= ? AND recorded_at < ? + INTERVAL 1 DAY ORDER BY recorded_at',
        [$id, $day . ' 00:00:00', $day . ' 00:00:00'])->fetchAll();
    $openCmd = q("SELECT COUNT(*) c FROM commands WHERE device_id = ? AND type = 'locate' AND status IN ('pending','sent')", [$id])->fetch()['c'];
?>
  <div class="card">
    <?php if ($dev['loc_at']): ?>
      <div class="row"><span class="grow"><b>Última localização</b><br><small class="muted"><?= date('d/m H:i', strtotime($dev['loc_at'])) ?> (<?= h(time_ago($dev['loc_at'])) ?>)<?= $dev['loc_acc'] ? ' · precisão ~' . (int)$dev['loc_acc'] . ' m' : '' ?></small></span>
        <a class="btn sm ghost" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= $dev['lat'] ?>,<?= $dev['lng'] ?>">Abrir no Maps</a></div>
    <?php else: ?>
      <p class="muted">Ainda sem localização. Confira se o Device Owner está ativo e a localização do aparelho ligada.</p>
    <?php endif; ?>
    <div id="map"></div>
    <form method="post" class="row">
      <?= csrf_field() ?><input type="hidden" name="action" value="command"><input type="hidden" name="type" value="locate">
      <button class="btn grow" <?= $openCmd ? 'disabled' : '' ?>><?= $openCmd ? '⏳ Localizando… (até 1 min)' : '📍 Localizar agora' ?></button>
    </form>
  </div>
  <?php $geos = q('SELECT * FROM geofences WHERE device_id = ? ORDER BY label', [$id])->fetchAll(); ?>
  <div class="card">
    <b>Zonas (avisos de chegada e saída)</b>
    <p class="muted">Toque no mapa acima para marcar o centro, dê um nome e salve. Você recebe aviso quando o aparelho entra ou sai.</p>
    <?php foreach ($geos as $g): if ($g['ssid']) continue; ?>
      <div class="cmd">
        <span class="grow"><b><?= h($g['label']) ?></b> <small class="muted"><?= (int)$g['radius_m'] ?> m<?= $g['notify_enter'] ? ' · chegada' : '' ?><?= $g['notify_exit'] ? ' · saída' : '' ?></small></span>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="del_geofence"><input type="hidden" name="gid" value="<?= (int)$g['id'] ?>">
          <button class="btn sm ghost">Remover</button></form>
      </div>
    <?php endforeach; ?>
    <form method="post" class="stack" id="geoform" style="margin-top:10px">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_geofence">
      <input type="hidden" name="lat" id="glat"><input type="hidden" name="lng" id="glng">
      <div id="geohint" class="muted" style="font-size:13px">Toque no mapa para escolher o centro da zona.</div>
      <label>Nome da zona<input name="label" placeholder="Ex.: Escola, Casa da vó" maxlength="100" required></label>
      <label>Raio: <span id="rval">150</span> m
        <input type="range" name="radius" id="grad" min="50" max="1000" step="25" value="150" oninput="rval.textContent=this.value;window.__geoRadius&&window.__geoRadius(+this.value)"></label>
      <div class="checks"><label><input type="checkbox" name="notify_enter" checked> Avisar quando chegar</label>
        <label><input type="checkbox" name="notify_exit" checked> Avisar quando sair</label></div>
      <button class="btn" id="geosave" disabled>Salvar zona</button>
    </form>
  </div>

  <?php $wifis = q('SELECT ssid, last_seen FROM device_wifi WHERE device_id = ? ORDER BY last_seen DESC LIMIT 20', [$id])->fetchAll(); ?>
  <div class="card">
    <b>Locais por Wi-Fi (casa da avó, tio…)</b>
    <p class="muted">Avisa quando o aparelho se conecta ou sai de uma rede conhecida. Funciona bem dentro de casa e gasta menos bateria que o GPS.</p>
    <?php foreach ($geos as $g): if (!$g['ssid']) continue; ?>
      <div class="cmd">
        <span class="grow"><b>📶 <?= h($g['label']) ?></b> <small class="muted">rede “<?= h($g['ssid']) ?>”</small></span>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="del_geofence"><input type="hidden" name="gid" value="<?= (int)$g['id'] ?>">
          <button class="btn sm ghost">Remover</button></form>
      </div>
    <?php endforeach; ?>
    <form method="post" class="stack" style="margin-top:10px">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_wifi_place">
      <label>Rede Wi-Fi
        <?php if ($wifis): ?>
          <select name="ssid" required><option value="">— escolha uma rede já usada —</option>
            <?php foreach ($wifis as $w): ?><option value="<?= h($w['ssid']) ?>"><?= h($w['ssid']) ?></option><?php endforeach; ?></select>
        <?php else: ?>
          <input name="ssid" placeholder="Nome da rede (o aparelho precisa ter conectado nela)" maxlength="64" required>
        <?php endif; ?>
      </label>
      <label>Nome do local<input name="label" placeholder="Ex.: Casa da Vó" maxlength="100" required></label>
      <div class="checks"><label><input type="checkbox" name="notify_enter" checked> Avisar quando chegar</label>
        <label><input type="checkbox" name="notify_exit" checked> Avisar quando sair</label></div>
      <button class="btn">Salvar local por Wi-Fi</button>
    </form>
    <?php if (!$wifis): ?><small class="muted">As redes aparecem aqui depois que o aparelho se conectar a elas e sincronizar.</small><?php endif; ?>
  </div>

  <?php
  $alerts = q('SELECT a.*, g.label glabel FROM alerts a LEFT JOIN geofences g ON g.id = a.geofence_id
    WHERE a.device_id = ? ORDER BY a.id DESC LIMIT 30', [$id])->fetchAll();
  if ($alerts) q('UPDATE alerts SET seen = 1 WHERE device_id = ? AND seen = 0', [$id]);
  $aico = ['enter' => '📍', 'exit' => '🚶', 'sos' => '🆘', 'battery_low' => '🔋', 'tamper' => '⚠️', 'offline' => '📵'];
  ?>
  <div class="card">
    <b>Alertas recentes</b>
    <?php if (!$alerts): ?><p class="muted">Nenhum alerta ainda.</p><?php endif; ?>
    <?php foreach ($alerts as $al): $txt = match ($al['type']) {
      'sos' => 'Pediu ajuda (SOS)', 'enter' => 'Chegou' . ($al['glabel'] ? ' em ' . $al['glabel'] : ''), 'exit' => 'Saiu' . ($al['glabel'] ? ' de ' . $al['glabel'] : ''),
      'battery_low' => 'Bateria baixa' . ($al['label'] ? ' (' . $al['label'] . ')' : ''), 'tamper' => 'Proteção alterada' . ($al['label'] ? ': ' . $al['label'] : ''),
      'offline' => 'Sem sinal' . ($al['label'] ? ' (' . $al['label'] . ')' : ''), default => $al['type'] }; ?>
      <div class="cmd <?= in_array($al['type'], ['sos', 'tamper'], true) ? 'sos' : '' ?>">
        <span><?= $aico[$al['type']] ?? '🔔' ?></span>
        <span class="grow"><b><?= h($txt) ?></b><br><small class="muted"><?= date('d/m H:i', strtotime($al['created_at'])) ?></small></span>
        <?php if ($al['lat'] !== null && !((float)$al['lat'] == 0.0 && (float)$al['lng'] == 0.0)): ?><a class="btn sm ghost" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= $al['lat'] ?>,<?= $al['lng'] ?>">Mapa</a><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <form class="row" method="get"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="mapa">
      <span class="grow"><b>Trajeto do dia</b> <small class="muted">(<?= count($pts) ?> pontos)</small></span>
      <input type="date" name="day" value="<?= h($day) ?>" max="<?= $today ?>" data-autosubmit>
    </form>
    <?php foreach (array_reverse(array_slice($pts, -8)) as $pt): ?>
      <div class="cmd"><span class="vtime"><?= date('H:i', strtotime($pt['recorded_at'])) ?></span><span class="grow muted"><?= number_format((float)$pt['lat'], 5) ?>, <?= number_format((float)$pt['lng'], 5) ?></span></div>
    <?php endforeach; ?>
  </div>
  <script>
  window.__geofences = <?= json_encode(array_values(array_map(fn($g) => [(float)$g['lat'], (float)$g['lng'], (int)$g['radius_m'], $g['label']], array_filter($geos, fn($g) => $g['lat'] !== null)))) ?>;
  </script>
  <script>
  (function(){
    var last = <?= json_encode($dev['lat'] !== null ? [(float)$dev['lat'], (float)$dev['lng'], (int)$dev['loc_acc']] : null) ?>;
    var pts = <?= json_encode(array_map(fn($p) => [(float)$p['lat'], (float)$p['lng'], date('H:i', strtotime($p['recorded_at']))], $pts)) ?>;
    if (!window.L) { document.getElementById('map').innerHTML = '<p class="muted" style="padding:12px">Não foi possível carregar o mapa.</p>'; return; }
    var map = L.map('map').setView(last ? [last[0], last[1]] : [-14.2, -51.9], last ? 16 : 4);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(map);
    if (pts.length > 1) {
      var line = L.polyline(pts.map(function(p){return [p[0], p[1]];}), {color: '#4f46e5', weight: 4, opacity: .7}).addTo(map);
      pts.forEach(function(p){ L.circleMarker([p[0], p[1]], {radius: 4, color: '#4f46e5'}).bindTooltip(p[2]).addTo(map); });
      map.fitBounds(line.getBounds().pad(0.2));
    }
    if (last) {
      L.marker([last[0], last[1]]).addTo(map).bindPopup(<?= json_encode($dev['name']) ?>).openPopup();
      if (last[2]) L.circle([last[0], last[1]], {radius: last[2], color: '#16a34a', weight: 1, fillOpacity: .1}).addTo(map);
    }
    // zonas existentes
    (window.__geofences || []).forEach(function(g){
      L.circle([g[0], g[1]], {radius: g[2], color: '#f59e0b', weight: 2, fillOpacity: .12}).addTo(map).bindTooltip(g[3]);
    });
    // criar nova zona: toque no mapa define o centro
    var newC = null, newM = null;
    window.__geoRadius = function(r){ if (newC) newC.setRadius(r); };
    map.on('click', function(e){
      var r = +(document.getElementById('grad').value);
      if (!newC) { newC = L.circle(e.latlng, {radius: r, color: '#4f46e5', weight: 2, fillOpacity: .15}).addTo(map);
                   newM = L.marker(e.latlng).addTo(map); }
      else { newC.setLatLng(e.latlng); newM.setLatLng(e.latlng); newC.setRadius(r); }
      document.getElementById('glat').value = e.latlng.lat.toFixed(6);
      document.getElementById('glng').value = e.latlng.lng.toFixed(6);
      document.getElementById('geosave').disabled = false;
      document.getElementById('geohint').textContent = 'Centro marcado. Ajuste o raio e salve.';
    });
    <?php if ($openCmd): ?>
    var t0 = <?= json_encode($dev['loc_at']) ?>, n = 0;
    var iv = setInterval(function(){
      if (++n > 24) return clearInterval(iv);
      fetch('device.php?id=<?= $id ?>&ajax=status').then(function(r){return r.json();}).then(function(j){
        if (j.loc_at !== t0 || j.open_cmds === 0) location.reload();
      });
    }, 5000);
    <?php endif; ?>
  })();
  </script>

<?php elseif ($tab === 'acoes'):
    $cmds = q('SELECT * FROM commands WHERE device_id = ? ORDER BY id DESC LIMIT 40', [$id])->fetchAll();
    $tipo = ['locate' => '📍 Localizar', 'ring' => '🔔 Tocar alarme', 'lock_screen' => '🔒 Travar tela', 'reboot' => '🔄 Reiniciar',
             'message' => '💬 Mensagem', 'wipe' => '⚠️ Apagar aparelho', 'install' => '📦 Instalar', 'uninstall' => '🗑️ Desinstalar'];
    $stx = ['pending' => 'na fila', 'sent' => 'enviado', 'done' => 'concluído', 'failed' => 'falhou'];
    $anyOpen = false;
?>
  <?php if (!$dev['token']): ?><div class="card muted">Pareie o aparelho primeiro (aba Ajustes).</div><?php else: ?>
  <div class="card">
    <b>Ações remotas</b>
    <p class="muted">O aparelho recebe em até 1 minuto, se estiver ligado e com internet.</p>
    <div class="actions">
      <?php foreach (['locate' => '📍 Localizar', 'ring' => '🔔 Tocar alarme', 'lock_screen' => '🔒 Travar tela', 'reboot' => '🔄 Reiniciar'] as $t => $l): ?>
        <form method="post" <?= $t === 'reboot' ? 'data-confirm="Reiniciar o aparelho agora?"' : '' ?>>
          <?= csrf_field() ?><input type="hidden" name="action" value="command"><input type="hidden" name="type" value="<?= $t ?>">
          <button class="btn ghost"><?= $l ?></button>
        </form>
      <?php endforeach; ?>
    </div>
    <small class="muted">“Tocar alarme” toca no volume máximo por 30 s, mesmo no silencioso. Bom para achar o aparelho em casa.</small>
  </div>
  <div class="card">
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="command"><input type="hidden" name="type" value="message">
      <label>Mensagem na tela do aparelho<input name="text" maxlength="300" placeholder="Ex.: Hora de jantar! Desliga o jogo 🙂" required></label>
      <button class="btn">💬 Enviar mensagem</button>
    </form>
  </div>
  <?php endif; ?>

  <div class="card">
    <b>Histórico</b>
    <?php if (!$cmds): ?><p class="muted">Nenhuma ação ainda.</p><?php endif; ?>
    <?php foreach ($cmds as $c): $pl = json_decode($c['payload'] ?: '{}', true) ?: [];
      if (in_array($c['status'], ['pending', 'sent'], true)) $anyOpen = true; ?>
      <div class="cmd">
        <span class="grow"><?= $tipo[$c['type']] ?? h($c['type']) ?><?= !empty($pl['label']) ? ' · ' . h($pl['label']) : '' ?>
          <br><small class="muted"><?= date('d/m H:i', strtotime($c['created_at'])) ?><?= $c['result'] ? ' · ' . h($c['result']) : '' ?></small></span>
        <b class="st-<?= h($c['status']) ?>"><?= $stx[$c['status']] ?></b>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($dev['token']): ?>
  <details class="card danger">
    <summary><b class="error">Apagar aparelho (restaurar de fábrica)</b></summary>
    <p class="muted">Use só se o aparelho for perdido ou roubado. Apaga TUDO e não tem volta. O Guardião sai junto.</p>
    <form method="post" class="stack" data-confirm="Tem certeza absoluta? O aparelho será apagado.">
      <?= csrf_field() ?><input type="hidden" name="action" value="command"><input type="hidden" name="type" value="wipe">
      <label>Digite APAGAR para confirmar<input name="confirm" autocomplete="off" required></label>
      <button class="btn red">Apagar aparelho</button>
    </form>
  </details>
  <?php endif; ?>
  <?php if ($anyOpen): ?><script>setTimeout(function(){ location.reload(); }, 15000);</script><?php endif; ?>

<?php elseif ($tab === 'config'):
    $instOpen = $dev['install_until'] > time();
?>
  <?php if (!$dev['token']): ?>
    <div class="card pair">
      <p>No app <b>Guardião</b> do aparelho, entre no modo responsável → <b>Conectar ao painel</b> e digite:</p>
      <p><small class="muted">Endereço do painel</small><br><code id="srv"></code></p>
      <p><small class="muted">Código de pareamento</small><br><span class="code"><?= h($dev['pair_code']) ?></span></p>
      <script>document.getElementById('srv').textContent = location.href.replace(/device\.php.*$/, '');</script>
    </div>
  <?php else: ?>
    <div class="card">
      <div class="row"><span class="grow muted">Modelo</span><b><?= h($dev['model'] ?: '—') ?></b></div>
      <div class="row"><span class="grow muted">Android</span><b><?= h($dev['android_version'] ?: '—') ?></b></div>
      <div class="row"><span class="grow muted">Versão do app</span><b><?= h($dev['app_version'] ?: '—') ?></b></div>
      <div class="row"><span class="grow muted">Device Owner</span><b class="<?= $dev['is_device_owner'] ? 'ok' : 'error' ?>"><?= $dev['is_device_owner'] ? 'Ativo' : 'Não ativo' ?></b></div>
    </div>
  <?php endif; ?>

  <div class="card">
    <form method="post" class="row">
      <?= csrf_field() ?><input type="hidden" name="action" value="lock">
      <span class="grow"><b>Bloquear aparelho agora</b><br><small class="muted">Fecha tudo e mostra a tela de bloqueio</small></span>
      <label class="switch"><input type="checkbox" name="locked" value="1" data-autosubmit <?= $dev['locked'] ? 'checked' : '' ?>><span></span></label>
    </form>
    <form method="post" class="row" style="margin-top:12px">
      <?= csrf_field() ?><input type="hidden" name="action" value="netblock">
      <span class="grow"><b>Bloquear internet</b><br><small class="muted">Corta o acesso à internet da criança (apps e navegador)</small></span>
      <label class="switch"><input type="checkbox" name="net" value="1" data-autosubmit <?= $dev['net_blocked'] ? 'checked' : '' ?>><span></span></label>
    </form>
  </div>

  <div class="card">
    <form method="post" class="row">
      <?= csrf_field() ?><input type="hidden" name="action" value="loc_interval">
      <span class="grow"><b>Localização automática</b><br><small class="muted">De quanto em quanto tempo o aparelho envia onde está</small></span>
      <select name="minutes" data-autosubmit>
        <?php foreach ([0 => 'Desligada', 5 => '5 min', 10 => '10 min', 15 => '15 min', 30 => '30 min', 60 => '1 hora'] as $v => $l): ?>
          <option value="<?= $v ?>" <?= (int)$dev['location_interval'] === $v ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <div class="card">
    <form method="post" class="row">
      <?= csrf_field() ?><input type="hidden" name="action" value="set_daily">
      <span class="grow"><b>Limite total de tela por dia</b><br><small class="muted">Soma de todos os apps. 0 = sem limite.</small></span>
      <input class="num" type="number" name="minutes" min="0" max="1440" value="<?= (int)$dev['daily_limit_min'] ?>"> min
      <button class="btn sm">OK</button>
    </form>
  </div>

  <?php
  $scheds = q('SELECT * FROM schedules WHERE device_id = ? ORDER BY start_min', [$id])->fetchAll();
  $dayNames = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];
  $fmtMin = fn($m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
  ?>
  <div class="card">
    <b>Horários de bloqueio</b>
    <p class="muted">Nesses períodos o aparelho fica bloqueado (hora de dormir, aula, refeição). Atravessa a meia-noite se o fim for menor que o início.</p>
    <?php foreach ($scheds as $sc): ?>
      <div class="cmd">
        <span class="grow"><b><?= h($sc['label']) ?></b> <?= $fmtMin((int)$sc['start_min']) ?>–<?= $fmtMin((int)$sc['end_min']) ?><br>
          <small class="muted"><?= implode(', ', array_map(fn($d) => $dayNames[(int)$d], str_split($sc['days']))) ?></small></span>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="del_schedule"><input type="hidden" name="sched_id" value="<?= (int)$sc['id'] ?>">
          <button class="btn sm ghost">Remover</button></form>
      </div>
    <?php endforeach; ?>
    <form method="post" class="stack" style="margin-top:10px">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_schedule">
      <label>Nome<input name="label" placeholder="Ex.: Hora de dormir" maxlength="100"></label>
      <div class="row"><label style="flex:1">Início<input type="time" name="start" value="21:00" required></label>
        <label style="flex:1">Fim<input type="time" name="end" value="07:00" required></label></div>
      <div class="checks row" style="flex-wrap:wrap">
        <?php foreach ($dayNames as $n => $lbl): ?><label><input type="checkbox" name="d<?= $n ?>" checked onchange="this.closest('form').days.value=[1,2,3,4,5,6,7].filter(i=>this.form['d'+i].checked).join('')"> <?= $lbl ?></label><?php endforeach; ?>
      </div>
      <input type="hidden" name="days" value="1234567">
      <button class="btn">Adicionar horário</button>
    </form>
  </div>

  <?php
  $dnsOpts = ['' => 'Desligado', 'family.cloudflare-dns.com' => 'Cloudflare Família (adulto + malware)',
    'family.adguard-dns.com' => 'AdGuard Família'];
  $cur = $dev['safe_dns'] ?? '';
  $isCustom = $cur !== '' && !isset($dnsOpts[$cur]);
  ?>
  <div class="card">
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="set_filter">
      <div class="row">
        <span class="grow"><b>Filtro de sites (DNS seguro)</b><br><small class="muted">Bloqueia sites adultos. No Device Owner fica travado; vale em qualquer rede e em todos os apps.</small></span>
        <label class="switch"><input type="checkbox" name="filter_on" value="1" <?= $dev['filter_on'] ? 'checked' : '' ?>><span></span></label>
      </div>
      <label>Servidor DNS
        <select name="safe_dns" onchange="document.getElementById('dnscustom').style.display=this.value=='__custom__'?'block':'none'">
          <?php foreach ($dnsOpts as $v => $l): ?><option value="<?= h($v) ?>" <?= $cur === $v ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
          <option value="__custom__" <?= $isCustom ? 'selected' : '' ?>>Outro / personalizado (NextDNS, ControlD…)</option>
        </select>
      </label>
      <input id="dnscustom" name="safe_dns_custom" placeholder="ex.: abc123.dns.nextdns.io" value="<?= $isCustom ? h($cur) : '' ?>" style="display:<?= $isCustom ? 'block' : 'none' ?>">
      <button class="btn">Salvar filtro</button>
    </form>
    <small class="muted">Para bloquear <b>sites específicos</b> (tiktok.com etc.), crie uma conta grátis no <b>NextDNS</b> ou <b>ControlD</b>, monte sua lista lá e cole aqui o endereço (hostname) deles em "Outro". Assim o bloqueio de conteúdo adulto e a sua lista sob medida funcionam juntos, sem VPN.</small>
  </div>

  <div class="card">
    <form method="post" class="row">
      <?= csrf_field() ?><input type="hidden" name="action" value="set_safe_search">
      <span class="grow"><b>Modo seguro de busca</b><br><small class="muted">Força SafeSearch do Google, YouTube Restrito e navegação segura no Chrome (via Device Owner)</small></span>
      <label class="switch"><input type="checkbox" name="safe_search" value="1" data-autosubmit <?= $dev['safe_search'] ? 'checked' : '' ?>><span></span></label>
    </form>
  </div>

  <div class="card">
    <b>Instalação de apps</b>
    <p class="muted"><?= $instOpen ? 'Liberada até ' . date('H:i', (int)$dev['install_until']) : 'Bloqueada (a Play Store só abre com PIN ou liberação daqui).' ?></p>
    <form method="post" class="row">
      <?= csrf_field() ?><input type="hidden" name="action" value="install_window">
      <?php if ($instOpen): ?>
        <button class="btn ghost" name="minutes" value="0">Bloquear agora</button>
      <?php else: ?>
        <button class="btn ghost" name="minutes" value="10">10 min</button>
        <button class="btn ghost" name="minutes" value="20">20 min</button>
        <button class="btn ghost" name="minutes" value="60">1 hora</button>
      <?php endif; ?>
    </form>
  </div>

  <div class="card">
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="set_pin">
      <label>Novo PIN do responsável<input name="pin" inputmode="numeric" pattern="\d{4,8}" required></label>
      <button class="btn">Trocar PIN</button>
    </form>
  </div>

  <div class="card">
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="rename">
      <label>Nome do aparelho<input name="name" value="<?= h($dev['name']) ?>" required></label>
      <button class="btn ghost">Salvar nome</button>
    </form>
  </div>

  <div class="card danger">
    <form method="post" data-confirm="Desconectar o aparelho atual e gerar um novo código?">
      <?= csrf_field() ?><input type="hidden" name="action" value="repair">
      <button class="btn ghost">Gerar novo código de pareamento</button>
    </form>
    <form method="post" data-confirm="Remover este aparelho e todo o histórico do painel?">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete">
      <button class="btn red">Remover aparelho do painel</button>
    </form>
  </div>
<?php endif;
layout_bottom();
