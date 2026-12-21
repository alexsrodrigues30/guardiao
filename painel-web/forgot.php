<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/mailer.php';
start_session();
$done = false; $err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    rate_limit_or_die('forgot:' . client_ip(), 6, 1800);
    $email = trim($_POST['email'] ?? '');
    rate_limit_or_die('forgot_em:' . strtolower($email), 4, 1800);
    $u = q('SELECT * FROM users WHERE email = ? AND active = 1', [$email])->fetch();
    if ($u) {
        $token = bin2hex(random_bytes(32));
        q('INSERT INTO password_resets (user_id, token, expires_at, created_at) VALUES (?,?,?,?)',
            [$u['id'], $token, date('Y-m-d H:i:s', time() + 3600), now()]);
        $link = rtrim((string)cfg('base_url', ''), '/') . '/reset.php?t=' . $token;
        if (mail_enabled()) {
            send_mail($u['email'], 'Redefinir senha — ' . cfg('app_name'),
                '<h2>Redefinir senha</h2><p>Recebemos um pedido para redefinir sua senha. O link vale por 1 hora:</p>'
                . '<p><a href="' . h($link) . '">Redefinir minha senha</a></p>'
                . '<p style="color:#6b7090;font-size:13px">Se não foi você, ignore este e-mail.</p>');
        }
    }
    $done = true; // mensagem genérica (não revela se o e-mail existe)
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Recuperar senha — <?= h(cfg('app_name')) ?></title><link rel="stylesheet" href="assets/style.css"></head>
<body class="auth"><div class="auth-card">
<div class="logo">🛡️</div>
<h1>Recuperar senha</h1>
<?php if ($done): ?>
  <p class="ok">Se o e-mail estiver cadastrado, enviamos um link para redefinir a senha. Verifique sua caixa de entrada (e o spam).</p>
  <a class="btn block" href="login.php">Voltar ao login</a>
<?php else: ?>
  <?php if ($err): ?><p class="error"><?= h($err) ?></p><?php endif; ?>
  <p class="muted">Informe o e-mail da sua conta. Enviaremos um link para criar uma nova senha.</p>
  <form method="post">
    <?= csrf_field() ?>
    <label>E-mail<input name="email" type="email" required></label>
    <button class="btn">Enviar link</button>
  </form>
  <p class="center muted"><a class="link" href="login.php">Voltar ao login</a></p>
<?php endif; ?>
</div></body></html>
