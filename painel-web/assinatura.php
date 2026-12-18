<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/asaas.php';
$me = require_login();

$invoice = null; $err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    if ($a === 'subscribe') {
        $plan = $_POST['plan'] ?? '';
        if (!asaas_enabled()) {
            $err = 'A cobrança ainda não está configurada (falta a API Key do Asaas no config.php).';
        } else {
            $user = fresh_user((int)$me['id']);
            $r = asaas_create_subscription($user, $plan);
            if ($r['ok']) $invoice = $r['invoice_url'] ?: '';
            else $err = $r['error'];
        }
    } elseif ($a === 'cancel') {
        if (!empty($me['asaas_sub_id']) && asaas_enabled()) asaas_cancel_subscription($me['asaas_sub_id']);
        q("UPDATE users SET sub_status = 'canceled' WHERE id = ?", [$me['id']]);
        flash('Assinatura cancelada. O acesso vale até o fim do período pago.');
        header('Location: assinatura.php'); exit;
    }
}

$me = fresh_user((int)$me['id']);
$premium = is_premium($me);
$plans = plans();

layout_top('Assinatura', $me);
?>
<div class="card">
  <div class="row">
    <span class="grow"><b>Status</b></span>
    <?php if ($premium): ?><span class="badge" style="background:#dcfce7;color:#166534">Ativa</span>
    <?php elseif ($me['sub_status'] === 'pending'): ?><span class="badge">Aguardando pagamento</span>
    <?php elseif ($me['sub_status'] === 'overdue'): ?><span class="badge red">Em atraso</span>
    <?php else: ?><span class="badge">Gratuito</span><?php endif; ?>
  </div>
  <?php if ($premium && $me['sub_until']): ?><p class="muted">Plano <b><?= h($plans[$me['plan']]['nome'] ?? $me['plan']) ?></b> · válido até <?= date('d/m/Y', strtotime($me['sub_until'])) ?></p><?php endif; ?>
  <p class="muted">No plano gratuito você controla apps, tempo e horários. A assinatura libera <b>localização, mapa, alertas, ações remotas e instalação de apps à distância</b>.</p>
</div>

<?php if ($invoice !== null): ?>
  <div class="card">
    <?php if ($invoice): ?>
      <p class="ok"><b>Assinatura criada!</b> Finalize o pagamento (Pix, boleto ou cartão):</p>
      <a class="btn block" href="<?= h($invoice) ?>" target="_blank" rel="noopener">Pagar agora</a>
      <p class="muted">Assim que o pagamento for confirmado, os recursos liberam automaticamente.</p>
    <?php else: ?>
      <p class="ok">Assinatura criada. Verifique seu e-mail do Asaas para pagar.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php if ($err): ?><div class="card"><p class="error"><?= h($err) ?></p></div><?php endif; ?>

<?php if (!$premium): ?>
  <?php foreach ($plans as $k => $pl): ?>
    <div class="card">
      <div class="row"><span class="grow"><b><?= h($pl['nome']) ?></b></span><b style="font-size:20px">R$ <?= number_format($pl['preco'], 2, ',', '.') ?><small class="muted">/mês</small></b></div>
      <p class="muted"><?= h($pl['desc']) ?></p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="subscribe"><input type="hidden" name="plan" value="<?= h($k) ?>">
        <button class="btn block">Assinar <?= h($pl['nome']) ?></button></form>
    </div>
  <?php endforeach; ?>
  <p class="muted center">Pagamento via Pix, boleto ou cartão, processado pelo Asaas. Cancele quando quiser.</p>
<?php else: ?>
  <form method="post" data-confirm="Cancelar a assinatura? O acesso continua até o fim do período já pago."><?= csrf_field() ?><input type="hidden" name="action" value="cancel">
    <button class="btn ghost block">Cancelar assinatura</button></form>
<?php endif; ?>
<?php layout_bottom();
