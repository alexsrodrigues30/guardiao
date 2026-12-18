<?php
/** Integração com o Asaas para cobrança de assinaturas. */

function asaas_enabled(): bool {
    return (bool)cfg('asaas_enabled', false) && cfg('asaas_key');
}

function asaas_base(): string {
    return cfg('asaas_env') === 'production'
        ? 'https://api.asaas.com/v3'
        : 'https://api-sandbox.asaas.com/v3';
}

/** Faz uma chamada à API do Asaas. Retorna [httpCode, arrayDecodificado]. */
function asaas_request(string $method, string $path, array $body = null): array {
    $ch = curl_init(asaas_base() . $path);
    $headers = ['Content-Type: application/json', 'access_token: ' . cfg('asaas_key')];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 25,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($resp === false) return [0, ['error' => $err]];
    return [$code, json_decode($resp, true) ?: []];
}

/** Garante que o usuário tem um cliente no Asaas; devolve o customerId. */
function asaas_customer(array $user): ?string {
    if (!empty($user['asaas_customer_id'])) return $user['asaas_customer_id'];
    [$code, $data] = asaas_request('POST', '/customers', [
        'name' => $user['name'],
        'email' => $user['email'],
        'externalReference' => (string)$user['id'],
    ]);
    if ($code >= 200 && $code < 300 && !empty($data['id'])) {
        q('UPDATE users SET asaas_customer_id = ? WHERE id = ?', [$data['id'], $user['id']]);
        return $data['id'];
    }
    return null;
}

/**
 * Cria uma assinatura mensal e devolve o link de pagamento (fatura).
 * billingType: 'PIX', 'CREDIT_CARD' ou 'UNDEFINED' (deixa o cliente escolher).
 */
function asaas_create_subscription(array $user, string $plan): array {
    $plans = plans();
    if (!isset($plans[$plan])) return ['ok' => false, 'error' => 'Plano inválido'];
    $cust = asaas_customer($user);
    if (!$cust) return ['ok' => false, 'error' => 'Não consegui criar o cliente no Asaas'];

    [$code, $data] = asaas_request('POST', '/subscriptions', [
        'customer' => $cust,
        'billingType' => 'UNDEFINED',
        'value' => $plans[$plan]['preco'],
        'nextDueDate' => date('Y-m-d'),
        'cycle' => 'MONTHLY',
        'description' => 'Guardião Kids — plano ' . $plans[$plan]['nome'],
        'externalReference' => (string)$user['id'] . ':' . $plan,
    ]);
    if ($code < 200 || $code >= 300 || empty($data['id'])) {
        return ['ok' => false, 'error' => $data['errors'][0]['description'] ?? 'Erro no Asaas'];
    }
    q('UPDATE users SET asaas_sub_id = ?, plan = ?, sub_status = ? WHERE id = ?',
        [$data['id'], $plan, 'pending', $user['id']]);

    // Busca a primeira fatura para devolver o link de pagamento
    $link = '';
    [$pc, $pay] = asaas_request('GET', '/subscriptions/' . $data['id'] . '/payments');
    if ($pc >= 200 && $pc < 300 && !empty($pay['data'][0]['invoiceUrl'])) {
        $link = $pay['data'][0]['invoiceUrl'];
    }
    return ['ok' => true, 'subscription' => $data['id'], 'invoice_url' => $link];
}

function asaas_cancel_subscription(string $subId): bool {
    [$code] = asaas_request('DELETE', '/subscriptions/' . $subId);
    return $code >= 200 && $code < 300;
}
