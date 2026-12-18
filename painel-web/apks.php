<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$me = require_login();

if (!is_premium($me)) {
    layout_top('Meus APKs', $me);
    echo '<div class="card" style="text-align:center"><div style="font-size:40px">🔒</div><p><b>Recurso da assinatura</b></p>'
        . '<p class="muted">Instalar apps à distância faz parte do plano pago.</p>'
        . '<a class="btn block" href="assinatura.php">Ver planos</a></div>';
    layout_bottom();
    exit;
}

$maxMb = 300;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    if ($a === 'delete') {
        $apk = q('SELECT * FROM apks WHERE id = ? AND user_id = ?', [(int)$_POST['id'], $me['id']])->fetch();
        if ($apk) {
            @unlink(storage_dir() . '/' . $apk['filename']);
            q('DELETE FROM apks WHERE id = ?', [(int)$apk['id']]);
            flash('APK removido.');
        }
    } elseif ($a === 'upload') {
        $f = $_FILES['apk'] ?? null;
        $label = trim($_POST['label'] ?? '');
        $pkg = trim($_POST['package'] ?? '');
        $auto = empty($_POST['no_auto']) ? 1 : 0;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
            flash('Falha no envio (arquivo maior que o limite do servidor?).');
        } elseif ($f['size'] > $maxMb * 1048576) {
            flash("Arquivo acima de {$maxMb} MB.");
        } elseif (!is_apk($f['tmp_name'])) {
            flash('Isso não parece um APK válido.');
        } else {
            if ($label === '') $label = preg_replace('/\.apk$/i', '', $f['name']);
            if ($pkg !== '' && !preg_match('/^[A-Za-z0-9_.]{2,190}$/', $pkg)) $pkg = '';
            $meta = apk_meta($f['tmp_name']);
            if ($pkg === '' && $meta['package']) $pkg = $meta['package'];
            $sha = hash_file('sha256', $f['tmp_name']);
            $fn = 'apk_' . $me['id'] . '_' . bin2hex(random_bytes(6)) . '.apk';
            if (move_uploaded_file($f['tmp_name'], storage_dir() . '/' . $fn)) {
                q('INSERT INTO apks (user_id, label, package, version_name, version_code, filename, size, sha256, auto_allow, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [$me['id'], mb_substr($label, 0, 190), $pkg ?: null, $meta['vname'], $meta['vcode'], $fn, (int)$f['size'], $sha, $auto, now()]);
                flash('APK enviado. Agora é só instalar pela aba Apps de cada aparelho.');
            } else {
                flash('Não consegui salvar o arquivo. Confira as permissões da pasta storage/.');
            }
        }
    }
    header('Location: apks.php');
    exit;
}

$apks = q('SELECT a.*, (SELECT COUNT(*) FROM commands c WHERE c.type = \'install\' AND c.payload LIKE CONCAT(\'%"apk_id":\', a.id, \'%\')) uses
    FROM apks a WHERE user_id = ? ORDER BY created_at DESC', [$me['id']])->fetchAll();

layout_top('Meus APKs', $me);
?>
<p class="muted">Envie arquivos .apk aqui e instale remotamente em qualquer aparelho seu. Com o Device Owner ativo, a instalação é silenciosa (a criança não precisa aprovar nada).</p>

<?php if (!$apks): ?><div class="card muted">Nenhum APK enviado ainda.</div><?php endif; ?>
<?php foreach ($apks as $k): ?>
  <div class="card">
    <div class="row">
      <span class="grow"><b><?= h($k['label']) ?></b><?= $k['version_name'] ? ' <small class="muted">v' . h($k['version_name']) . '</small>' : '' ?><br>
        <small class="muted"><?= $k['package'] ? h($k['package']) . ' · ' : '' ?><?= fmt_bytes((int)$k['size']) ?> · enviado <?= h(time_ago($k['created_at'])) ?></small></span>
      <form method="post" data-confirm="Remover <?= h($k['label']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
        <button class="btn sm red">Remover</button></form>
    </div>
    <small class="muted"><?= $k['auto_allow'] ? '✓ Fica liberado para a criança após instalar' : 'Instala bloqueado (você libera depois)' ?></small>
  </div>
<?php endforeach; ?>

<details class="card" <?= $apks ? '' : 'open' ?>>
  <summary><b>+ Enviar APK</b></summary>
  <form method="post" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <label>Arquivo .apk (até <?= $maxMb ?> MB)<input type="file" name="apk" accept=".apk,application/vnd.android.package-archive" required></label>
    <label>Nome para exibir<input name="label" placeholder="Ex.: Jogo da Memória" maxlength="190"></label>
    <label>Pacote (opcional, preenche sozinho se der)<input name="package" placeholder="com.exemplo.jogo"></label>
    <label class="checks"><input type="checkbox" name="no_auto"> Instalar bloqueado (não liberar automaticamente)</label>
    <button class="btn">Enviar</button>
  </form>
  <small class="muted">Dica: só envie APKs de fonte confiável. O Guardião confere o tamanho e o código do arquivo (SHA-256) antes de instalar.</small>
</details>
<?php layout_bottom();
