<?php
require __DIR__ . '/inc/bootstrap.php';
start_session();
if (!cfg('allow_signup')) { header('Location: login.php'); exit; }
$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    rate_limit_or_die('register:' . client_ip(), 6, 3600); // no máx. 6 contas/hora por IP
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pass = (string)($_POST['pass'] ?? '');
    if (empty($_POST['accept'])) {
        $err = 'É preciso aceitar os Termos de Uso e a Política de Privacidade.';
    } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
        $err = 'Preencha nome, e-mail válido e senha com pelo menos 8 caracteres.';
    } elseif (q('SELECT id FROM users WHERE email = ?', [$email])->fetch()) {
        $err = 'Já existe uma conta com esse e-mail.';
    } else {
        q("INSERT INTO users (name, email, pass_hash, role, max_devices, created_at) VALUES (?,?,?,'parent',?,?)",
            [$name, $email, password_hash($pass, PASSWORD_DEFAULT), (int)cfg('default_max_devices', 5), now()]);
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)db()->lastInsertId();
        header('Location: index.php');
        exit;
    }
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#4f46e5">
<title>Criar conta — <?= h(cfg('app_name')) ?></title><link rel="stylesheet" href="assets/style.css"></head>
<body class="auth"><div class="auth-card">
<div class="logo">🛡️</div>
<h1>Criar conta</h1>
<?php if ($err): ?><p class="error"><?= h($err) ?></p><?php endif; ?>
<form method="post">
  <?= csrf_field() ?>
  <label>Seu nome<input name="name" required maxlength="100" value="<?= h($_POST['name'] ?? '') ?>"></label>
  <label>E-mail<input name="email" type="email" required value="<?= h($_POST['email'] ?? '') ?>"></label>
  <label>Senha (mín. 8)<input name="pass" type="password" minlength="8" required></label>
  <label class="check"><input type="checkbox" name="accept" value="1" <?= !empty($_POST['accept']) ? 'checked' : '' ?>> Li e aceito os <a class="link" href="termos.php" target="_blank">Termos de Uso</a> e a <a class="link" href="privacidade.php" target="_blank">Política de Privacidade</a>.</label>
  <button class="btn">Criar conta</button>
</form>
<p class="center muted">Já tem conta? <a class="link" href="login.php">Entrar</a></p>
</div></body></html>
