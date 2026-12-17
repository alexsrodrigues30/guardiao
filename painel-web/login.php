<?php
require __DIR__ . '/inc/bootstrap.php';
start_session();
$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass = (string)($_POST['pass'] ?? '');
    $_SESSION['tries'] = ($_SESSION['tries'] ?? 0) + 1;
    if ($_SESSION['tries'] > 8) {
        sleep(3);
    }
    $a = q('SELECT * FROM users WHERE email = ? AND active = 1', [$email])->fetch();
    if ($a && password_verify($pass, $a['pass_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$a['id'];
        $_SESSION['tries'] = 0;
        header('Location: index.php');
        exit;
    }
    $err = 'E-mail ou senha incorretos.';
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#4f46e5">
<link rel="manifest" href="manifest.webmanifest">
<title>Entrar — <?= h(cfg('app_name')) ?></title><link rel="stylesheet" href="assets/style.css"></head>
<body class="auth"><div class="auth-card">
<div class="logo">🛡️</div>
<h1><?= h(cfg('app_name')) ?></h1>
<?php if ($err): ?><p class="error"><?= h($err) ?></p><?php endif; ?>
<form method="post">
  <label>E-mail<input name="email" type="email" autocomplete="username" required></label>
  <label>Senha<input name="pass" type="password" autocomplete="current-password" required></label>
  <button class="btn">Entrar</button>
</form>
<?php if (cfg('allow_signup')): ?><p class="center muted">Ainda não tem conta? <a class="link" href="register.php">Criar conta</a></p><?php endif; ?>
</div></body></html>
