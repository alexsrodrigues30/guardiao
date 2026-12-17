<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/migrate.php';

$err = null;
$done = false;
$upgraded = null;
$hasConfig = file_exists(__DIR__ . '/config.php');

if ($hasConfig) {
    try {
        $pdo = db();
        $old = $pdo->query("SHOW TABLES LIKE 'admins'")->fetch() || $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
        if ($old) {
            // Já existe instalação: só atualiza o banco
            $upgraded = run_migrations();
        }
    } catch (Throwable $e) {
        $err = 'Não consegui conectar ao banco: ' . $e->getMessage();
    }
}

if ($hasConfig && !$err && $upgraded === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pass = (string)($_POST['pass'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
        $err = 'Preencha nome, e-mail válido e senha com pelo menos 8 caracteres.';
    } else {
        try {
            run_migrations();
            q("INSERT INTO users (name, email, pass_hash, role, max_devices, created_at) VALUES (?,?,?,'admin',50,?)",
                [$name, $email, password_hash($pass, PASSWORD_DEFAULT), now()]);
            storage_dir();
            $done = true;
        } catch (Throwable $e) {
            $err = 'Erro ao criar tabelas: ' . $e->getMessage();
        }
    }
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Instalação — Guardião Kids</title><link rel="stylesheet" href="assets/style.css"></head>
<body class="auth"><div class="auth-card">
<h1>Instalação</h1>
<?php if (!$hasConfig): ?>
  <p>Crie o arquivo <code>config.php</code> a partir de <code>config.sample.php</code> com os dados do banco MySQL e recarregue esta página.</p>
<?php elseif ($upgraded !== null): ?>
  <p class="ok">Banco atualizado para a versão 2.</p>
  <ul class="muted"><?php foreach ($upgraded as $l): ?><li><?= h($l) ?></li><?php endforeach; ?></ul>
  <p><b>Agora apague o arquivo <code>install.php</code> do servidor.</b></p>
  <a class="btn" href="login.php">Entrar no painel</a>
<?php elseif ($done): ?>
  <p class="ok">Pronto! Banco criado e administrador cadastrado.</p>
  <p><b>Agora apague o arquivo <code>install.php</code> do servidor.</b></p>
  <a class="btn" href="login.php">Entrar no painel</a>
<?php else: ?>
  <?php if ($err): ?><p class="error"><?= h($err) ?></p><?php endif; ?>
  <p class="muted">Este será o administrador da plataforma (você). Depois você cria as contas dos outros pais.</p>
  <form method="post">
    <label>Seu nome<input name="name" required></label>
    <label>E-mail (login)<input name="email" type="email" required></label>
    <label>Senha<input name="pass" type="password" minlength="8" required></label>
    <button class="btn">Instalar</button>
  </form>
<?php endif; ?>
</div></body></html>
