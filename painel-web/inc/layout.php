<?php
function layout_top(string $title, array $user, ?string $back = null, string $extraHead = ''): void {
    $msg = flash();
    $GLOBALS['__layout_user'] = $user;
    ?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#4f46e5">
<link rel="manifest" href="manifest.webmanifest">
<link rel="apple-touch-icon" href="assets/icon-192.png">
<title><?= h($title) ?> — <?= h(cfg('app_name')) ?></title>
<link rel="stylesheet" href="assets/style.css?v=2">
<?= $extraHead ?>
</head><body class="has-nav">
<header class="top">
  <?php if ($back): ?><a class="back" href="<?= h($back) ?>" aria-label="Voltar">‹</a><?php else: ?><span class="logo-sm">🛡️</span><?php endif; ?>
  <span class="title"><?= h($title) ?></span>
  <span class="who"><?= h(explode(' ', $user['name'])[0]) ?></span>
</header>
<main>
<?php if ($msg): ?><div class="flash"><?= h($msg) ?></div><?php endif;
}

function layout_bottom(): void {
    $u = $GLOBALS['__layout_user'] ?? [];
    $cur = basename($_SERVER['SCRIPT_NAME']);
    $items = [['index.php', '📱', 'Aparelhos'], ['apks.php', '📦', 'APKs'], ['account.php', '👤', 'Conta']];
    if (is_admin($u)) $items[] = ['users.php', '👥', 'Pais'];
    ?></main>
<nav class="bottom">
  <?php foreach ($items as [$href, $ic, $lb]): ?>
    <a href="<?= $href ?>" class="<?= ($cur === $href || ($href === 'index.php' && $cur === 'device.php')) ? 'active' : '' ?>"><span><?= $ic ?></span><?= $lb ?></a>
  <?php endforeach; ?>
</nav>
<script>
document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => {
  if (!confirm(f.dataset.confirm)) e.preventDefault();
}));
document.querySelectorAll('[data-autosubmit]').forEach(el => el.addEventListener('change', () => el.form.submit()));
</script>
</body></html><?php
}
