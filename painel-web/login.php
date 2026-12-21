<?php
require __DIR__ . '/inc/bootstrap.php';
start_session();
$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass = (string)($_POST['pass'] ?? '');
    // Anti-força-bruta: por IP e por e-mail
    if (!rate_limit('login_ip:' . client_ip(), 15, 300) || !rate_limit('login_em:' . strtolower($email), 8, 600)) {
        $err = 'Muitas tentativas. Aguarde alguns minutos e tente de novo.';
    }
    $a = $err ? false : q('SELECT * FROM users WHERE email = ? AND active = 1', [$email])->fetch();
    if ($a && password_verify($pass, $a['pass_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$a['id'];
        header('Location: index.php');
        exit;
    }
    if (!$err) $err = 'E-mail ou senha incorretos.';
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
<p class="center muted"><a class="link" href="forgot.php">Esqueci minha senha</a></p>
<?php if (cfg('allow_signup')): ?><p class="center muted">Ainda não tem conta? <a class="link" href="register.php">Criar conta</a></p><?php endif; ?>
<p class="center muted" style="font-size:12px;margin-top:18px"><a class="link" href="privacidade.php">Privacidade</a> · <a class="link" href="termos.php">Termos</a></p>
</div></body></html>
