<?php
require __DIR__ . '/inc/bootstrap.php';
start_session();
$token = preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? ($_POST['t'] ?? ''));
$err = null; $ok = false;

function valid_reset(string $token) {
    if (strlen($token) !== 64) return null;
    $r = q('SELECT * FROM password_resets WHERE token = ? AND used = 0 AND expires_at > ?', [$token, now()])->fetch();
    return $r ?: null;
}

$row = $token ? valid_reset($token) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $row) {
    check_csrf();
    rate_limit_or_die('reset:' . client_ip(), 10, 1800);
    $new = (string)($_POST['new'] ?? '');
    if (strlen($new) < 8) $err = 'A senha precisa ter pelo menos 8 caracteres.';
    elseif ($new !== ($_POST['new2'] ?? '')) $err = 'As senhas não conferem.';
    else {
        q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $row['user_id']]);
        q('UPDATE password_resets SET used = 1 WHERE id = ?', [$row['id']]);
        q('DELETE FROM password_resets WHERE user_id = ? AND id <> ?', [$row['user_id'], $row['id']]);
        $ok = true;
    }
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Nova senha — <?= h(cfg('app_name')) ?></title><link rel="stylesheet" href="assets/style.css"></head>
<body class="auth"><div class="auth-card">
<div class="logo">🛡️</div>
<h1>Criar nova senha</h1>
<?php if ($ok): ?>
  <p class="ok">Senha alterada com sucesso!</p>
  <a class="btn block" href="login.php">Entrar</a>
<?php elseif (!$row): ?>
  <p class="error">Link inválido ou expirado. Peça um novo.</p>
  <a class="btn block" href="forgot.php">Pedir novo link</a>
<?php else: ?>
  <?php if ($err): ?><p class="error"><?= h($err) ?></p><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="t" value="<?= h($token) ?>">
    <label>Nova senha<input name="new" type="password" minlength="8" required autocomplete="new-password"></label>
    <label>Repita a senha<input name="new2" type="password" minlength="8" required autocomplete="new-password"></label>
    <button class="btn">Salvar nova senha</button>
  </form>
<?php endif; ?>
</div></body></html>
