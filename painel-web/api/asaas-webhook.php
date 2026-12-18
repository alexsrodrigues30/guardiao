<?php
/**
 * Webhook do Asaas. Configure no painel do Asaas apontando para:
 *   https://seusite.com.br/guardiao/api/asaas-webhook.php
 * Ele ativa/suspende a assinatura conforme os pagamentos.
 */
require __DIR__ . '/../inc/bootstrap.php';

$raw = file_get_contents('php://input');
$in = json_decode($raw ?: '{}', true) ?: [];

// (Opcional) valide um token em config: 'asaas_webhook_token'
$token = cfg('asaas_webhook_token');
if ($token && ($_SERVER['HTTP_ASAAS_ACCESS_TOKEN'] ?? '') !== $token) {
    http_response_code(401); exit('token inválido');
}

$event = $in['event'] ?? '';
$pay = $in['payment'] ?? [];
$subId = $pay['subscription'] ?? null;
$custId = $pay['customer'] ?? null;

// Descobre o usuário pela assinatura ou pelo cliente
$user = null;
if ($subId) $user = q('SELECT * FROM users WHERE asaas_sub_id = ?', [$subId])->fetch() ?: null;
if (!$user && $custId) $user = q('SELECT * FROM users WHERE asaas_customer_id = ?', [$custId])->fetch() ?: null;

q('INSERT INTO billing_log (user_id, event, payment_id, value, raw, created_at) VALUES (?,?,?,?,?,?)',
    [$user['id'] ?? null, $event, $pay['id'] ?? null, $pay['value'] ?? null, mb_substr($raw, 0, 4000), now()]);

if ($user) {
    if (in_array($event, ['PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED'], true)) {
        // paga: libera até ~1 mês após o vencimento (com alguns dias de folga)
        $due = $pay['dueDate'] ?? date('Y-m-d');
        $until = date('Y-m-d', strtotime($due . ' +1 month +3 days'));
        q("UPDATE users SET sub_status = 'active', sub_until = ? WHERE id = ?", [$until, $user['id']]);
    } elseif ($event === 'PAYMENT_OVERDUE') {
        q("UPDATE users SET sub_status = 'overdue' WHERE id = ?", [$user['id']]);
    } elseif (in_array($event, ['SUBSCRIPTION_DELETED', 'PAYMENT_DELETED', 'PAYMENT_REFUNDED'], true)) {
        q("UPDATE users SET sub_status = 'canceled' WHERE id = ?", [$user['id']]);
    }
}

http_response_code(200);
echo 'ok';
