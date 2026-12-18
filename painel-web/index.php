<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$me = require_login();

$count = (int)q('SELECT COUNT(*) c FROM devices WHERE user_id = ?', [$me['id']])->fetch()['c'];
$canAdd = $count < (int)$me['max_devices'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    check_csrf();
    $name = trim($_POST['name'] ?? '');
    $pin = trim($_POST['pin'] ?? '');
    if (!$canAdd) {
        flash('Você atingiu o limite de ' . (int)$me['max_devices'] . ' aparelhos da sua conta.');
    } elseif ($name === '' || !preg_match('/^\d{4,8}$/', $pin)) {
        flash('Informe o nome e um PIN de 4 a 8 números.');
    } else {
        $salt = bin2hex(random_bytes(8));
        do { $code = (string)random_int(100000, 999999); } while (q('SELECT id FROM devices WHERE pair_code = ?', [$code])->fetch());
        q('INSERT INTO devices (user_id, name, pair_code, pin_salt, pin_hash, created_at) VALUES (?,?,?,?,?,?)',
            [$me['id'], $name, $code, $salt, pin_hash_for($salt, $pin), now()]);
        header('Location: device.php?id=' . (int)db()->lastInsertId() . '&tab=config');
        exit;
    }
    header('Location: index.php');
    exit;
}

$today = date('Y-m-d');
$devices = q("SELECT d.*,
    (SELECT COALESCE(SUM(seconds),0) FROM usage_daily u WHERE u.device_id=d.id AND u.day=?) AS today_sec,
    (SELECT COUNT(*) FROM app_requests r WHERE r.device_id=d.id AND r.status='pending') AS pending,
    (SELECT COUNT(*) FROM alerts al WHERE al.device_id=d.id AND al.seen=0) AS alerts,
    (SELECT COUNT(*) FROM alerts al WHERE al.device_id=d.id AND al.seen=0 AND al.type='sos') AS sos,
    (SELECT a.label FROM device_apps a WHERE a.device_id=d.id AND a.package=d.current_app) AS current_label
  FROM devices d WHERE d.user_id = ? ORDER BY d.name", [$today, $me['id']])->fetchAll();

layout_top('Meus aparelhos', $me);
?>
<a class="card device" href="enroll.php"><div class="row"><span class="grow"><b>⚡ Matrícula rápida por QR</b><br><small class="muted">Vira Device Owner em 6 toques, sem cabo nem PC</small></span><span class="muted">›</span></div></a>
<?php if (!$devices): ?>
  <div class="card empty">
    <p>Nenhum aparelho cadastrado ainda.</p>
    <p class="muted">Cadastre o celular ou tablet abaixo e depois digite o código de pareamento no app Guardião instalado nele.</p>
  </div>
<?php endif; ?>

<?php foreach ($devices as $d): $on = is_online($d['last_seen']); ?>
  <a class="card device" href="device.php?id=<?= (int)$d['id'] ?>">
    <div class="row">
      <span class="dot <?= $on ? 'on' : 'off' ?>"></span>
      <b class="grow"><?= $d['device_type'] === 'tablet' ? '📲' : '📱' ?> <?= h($d['name']) ?></b>
      <?php if ($d['sos'] > 0): ?><span class="badge red">🆘 SOS</span><?php endif; ?>
      <?php if ($d['pending'] > 0): ?><span class="badge"><?= (int)$d['pending'] ?> pedido<?= $d['pending'] > 1 ? 's' : '' ?></span><?php endif; ?>
      <?php if ($d['alerts'] > 0 && $d['sos'] == 0): ?><span class="badge"><?= (int)$d['alerts'] ?> alerta<?= $d['alerts'] > 1 ? 's' : '' ?></span><?php endif; ?>
      <?php if ($d['locked']): ?><span class="badge red">Bloqueado</span><?php endif; ?>
    </div>
    <div class="stats">
      <div><small>Uso hoje</small><b><?= fmt_dur((int)$d['today_sec']) ?></b></div>
      <div><small><?= $on ? 'Usando agora' : 'Visto' ?></small><b><?= $on ? h($d['current_label'] ?: '—') : h(time_ago($d['last_seen'])) ?></b></div>
      <div><small>Bateria</small><b><?= $d['battery'] !== null ? (int)$d['battery'] . '%' : '—' ?></b></div>
    </div>
    <?php if ($d['loc_at']): ?><p class="muted small-p">📍 Localização de <?= h(time_ago($d['loc_at'])) ?></p><?php endif; ?>
    <?php if (!$d['token']): ?><p class="muted">Aguardando pareamento · código <b><?= h($d['pair_code']) ?></b></p><?php endif; ?>
  </a>
<?php endforeach; ?>

<?php if ($canAdd): ?>
<details class="card" <?= $devices ? '' : 'open' ?>>
  <summary><b>+ Cadastrar aparelho</b> <small class="muted">(<?= $count ?>/<?= (int)$me['max_devices'] ?>)</small></summary>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <label>Nome (ex.: Tablet do João, Celular da Ana)<input name="name" required maxlength="100"></label>
    <label>PIN do responsável no aparelho (4 a 8 números)<input name="pin" inputmode="numeric" pattern="\d{4,8}" required></label>
    <button class="btn">Cadastrar e gerar código</button>
  </form>
</details>
<?php else: ?>
  <p class="muted center">Limite de <?= (int)$me['max_devices'] ?> aparelhos atingido.</p>
<?php endif; ?>
<?php layout_bottom();
