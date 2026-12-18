<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    if ($a === 'name') {
        $n = trim($_POST['name'] ?? '');
        if ($n !== '') q('UPDATE users SET name = ? WHERE id = ?', [$n, $me['id']]);
        flash('Nome salvo.');
    } elseif ($a === 'email_prefs') {
        q('UPDATE users SET email_alerts = ?, weekly_report = ? WHERE id = ?',
            [empty($_POST['email_alerts']) ? 0 : 1, empty($_POST['weekly_report']) ? 0 : 1, $me['id']]);
        flash('Preferências de e-mail salvas.');
    } elseif ($a === 'pass') {
        $row = q('SELECT pass_hash FROM users WHERE id = ?', [$me['id']])->fetch();
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['cur'] ?? ''), $row['pass_hash'])) flash('Senha atual incorreta.');
        elseif (strlen($new) < 8) flash('A nova senha precisa ter pelo menos 8 caracteres.');
        elseif ($new !== ($_POST['new2'] ?? '')) flash('As senhas não conferem.');
        else {
            q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            flash('Senha alterada.');
        }
    }
    header('Location: account.php');
    exit;
}
$devs = (int)q('SELECT COUNT(*) c FROM devices WHERE user_id = ?', [$me['id']])->fetch()['c'];
$prefs = q('SELECT email_alerts, weekly_report FROM users WHERE id = ?', [$me['id']])->fetch();

layout_top('Minha conta', $me);
?>
<a class="card device" href="assinatura.php">
  <div class="row">
    <span class="grow"><b>💳 Assinatura</b><br><small class="muted"><?= is_premium($me) ? 'Plano ativo' : 'Plano gratuito — toque para ver os planos' ?></small></span>
    <span class="muted">›</span>
  </div>
</a>
<div class="card">
  <div class="row"><span class="grow muted">E-mail</span><b><?= h($me['email']) ?></b></div>
  <div class="row"><span class="grow muted">Aparelhos</span><b><?= $devs ?> de <?= (int)$me['max_devices'] ?></b></div>
  <div class="row"><span class="grow muted">Tipo de conta</span><b><?= is_admin($me) ? 'Administrador' : 'Pai/mãe' ?></b></div>
</div>
<div class="card">
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="name">
    <label>Seu nome<input name="name" value="<?= h($me['name']) ?>" required></label>
    <button class="btn ghost">Salvar nome</button>
  </form>
</div>
<div class="card">
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="email_prefs">
    <b>Avisos por e-mail</b>
    <label class="checks"><input type="checkbox" name="email_alerts" <?= $prefs['email_alerts'] ? 'checked' : '' ?>> Alertas na hora (chegada/saída de zonas e SOS)</label>
    <label class="checks"><input type="checkbox" name="weekly_report" <?= $prefs['weekly_report'] ? 'checked' : '' ?>> Resumo semanal de uso</label>
    <button class="btn ghost">Salvar avisos</button>
  </form>
</div>
<div class="card">
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="pass">
    <label>Senha atual<input name="cur" type="password" required autocomplete="current-password"></label>
    <label>Nova senha<input name="new" type="password" minlength="8" required autocomplete="new-password"></label>
    <label>Repita a nova senha<input name="new2" type="password" minlength="8" required autocomplete="new-password"></label>
    <button class="btn">Trocar senha</button>
  </form>
</div>
<a class="btn ghost block" href="logout.php">Sair da conta</a>
<?php layout_bottom();
