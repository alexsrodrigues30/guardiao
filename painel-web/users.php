<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$me = require_login();
require_admin($me);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    $uid = (int)($_POST['uid'] ?? 0);
    if ($a === 'create') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass = (string)($_POST['pass'] ?? '');
        $max = max(1, min(100, (int)($_POST['max'] ?? 5)));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
            flash('Preencha nome, e-mail válido e senha com pelo menos 8 caracteres.');
        } elseif (q('SELECT id FROM users WHERE email = ?', [$email])->fetch()) {
            flash('Já existe uma conta com esse e-mail.');
        } else {
            q("INSERT INTO users (name, email, pass_hash, role, max_devices, created_at) VALUES (?,?,?,'parent',?,?)",
                [$name, $email, password_hash($pass, PASSWORD_DEFAULT), $max, now()]);
            flash("Conta criada. Passe para $name: e-mail $email e a senha que você definiu.");
        }
    } elseif ($uid && $uid !== (int)$me['id']) {
        if ($a === 'toggle') {
            q('UPDATE users SET active = 1 - active WHERE id = ?', [$uid]);
            flash('Conta atualizada.');
        } elseif ($a === 'max') {
            q('UPDATE users SET max_devices = ? WHERE id = ?', [max(1, min(100, (int)$_POST['max'])), $uid]);
            flash('Limite atualizado.');
        } elseif ($a === 'reset') {
            $pass = (string)($_POST['pass'] ?? '');
            if (strlen($pass) >= 8) {
                q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $uid]);
                flash('Senha redefinida.');
            } else flash('A senha precisa ter pelo menos 8 caracteres.');
        } elseif ($a === 'delete') {
            q('DELETE FROM users WHERE id = ?', [$uid]);
            flash('Conta e aparelhos removidos.');
        }
    }
    header('Location: users.php');
    exit;
}

$users = q("SELECT u.*, (SELECT COUNT(*) FROM devices d WHERE d.user_id = u.id) devs,
  (SELECT MAX(d.last_seen) FROM devices d WHERE d.user_id = u.id) seen
  FROM users u ORDER BY u.role = 'admin' DESC, u.name")->fetchAll();

$plans = plans();
$active = q("SELECT plan, COUNT(*) c FROM users WHERE sub_status='active' AND role<>'admin' GROUP BY plan")->fetchAll();
$mrr = 0; $actCount = 0;
foreach ($active as $r) { $actCount += (int)$r['c']; $mrr += (int)$r['c'] * ($plans[$r['plan']]['preco'] ?? 0); }
$pend = (int)q("SELECT COUNT(*) c FROM users WHERE sub_status='pending'")->fetch()['c'];

layout_top('Contas de pais', $me);
?>
<div class="card">
  <b>💰 Assinaturas</b>
  <div class="stats" style="margin-top:8px">
    <div><small>Ativas</small><b><?= $actCount ?></b></div>
    <div><small>Receita/mês</small><b>R$ <?= number_format($mrr, 2, ',', '.') ?></b></div>
    <div><small>Pendentes</small><b><?= $pend ?></b></div>
  </div>
</div>
<p class="muted">Cada pai entra com o próprio e-mail e só vê os aparelhos dele. Você, como administrador, também só vê os seus.</p>

<?php foreach ($users as $u): $self = (int)$u['id'] === (int)$me['id']; ?>
  <details class="card">
    <summary class="row">
      <span class="grow"><b><?= h($u['name']) ?></b><?= $u['role'] === 'admin' ? ' <span class="badge blue">admin</span>' : '' ?><?= !$u['active'] ? ' <span class="badge red">desativada</span>' : '' ?><br>
        <small class="muted"><?= h($u['email']) ?> · <?= (int)$u['devs'] ?>/<?= (int)$u['max_devices'] ?> aparelhos · ativo <?= h(time_ago($u['seen'])) ?></small></span>
      <span class="muted">›</span>
    </summary>
    <?php if ($self): ?>
      <p class="muted">Esta é a sua conta. Para trocar a sua senha, use <a class="link" href="account.php">Minha conta</a>.</p>
    <?php else: ?>
      <form method="post" class="row small"><?= csrf_field() ?><input type="hidden" name="uid" value="<?= (int)$u['id'] ?>"><input type="hidden" name="action" value="max">
        <span class="grow">Máximo de aparelhos</span><input class="num" type="number" name="max" min="1" max="100" value="<?= (int)$u['max_devices'] ?>"><button class="btn sm">OK</button></form>
      <form method="post" class="row small"><?= csrf_field() ?><input type="hidden" name="uid" value="<?= (int)$u['id'] ?>"><input type="hidden" name="action" value="reset">
        <input class="grow" type="text" name="pass" placeholder="Nova senha (mín. 8)" minlength="8"><button class="btn sm ghost">Redefinir senha</button></form>
      <div class="row small">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="uid" value="<?= (int)$u['id'] ?>"><input type="hidden" name="action" value="toggle">
          <button class="btn sm ghost"><?= $u['active'] ? 'Desativar conta' : 'Reativar conta' ?></button></form>
        <form method="post" data-confirm="Excluir a conta de <?= h($u['name']) ?> e TODOS os aparelhos e históricos dela?"><?= csrf_field() ?><input type="hidden" name="uid" value="<?= (int)$u['id'] ?>"><input type="hidden" name="action" value="delete">
          <button class="btn sm red">Excluir</button></form>
      </div>
    <?php endif; ?>
  </details>
<?php endforeach; ?>

<details class="card" open>
  <summary><b>+ Nova conta de pai/mãe</b></summary>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <label>Nome<input name="name" required maxlength="100"></label>
    <label>E-mail (login)<input name="email" type="email" required></label>
    <label>Senha inicial (mín. 8)<input name="pass" type="text" minlength="8" required></label>
    <label>Máximo de aparelhos<input name="max" type="number" min="1" max="100" value="<?= (int)cfg('default_max_devices', 5) ?>"></label>
    <button class="btn">Criar conta</button>
  </form>
</details>
<?php layout_bottom();
