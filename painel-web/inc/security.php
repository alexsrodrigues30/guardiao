<?php
/** Camada de segurança: cabeçalhos, HTTPS e limite de requisições (anti-força-bruta). */

function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['HTTP_CF_VISITOR'] ?? '') && str_contains($_SERVER['HTTP_CF_VISITOR'], 'https'));
}

/** IP real do cliente (considera Cloudflare / proxy). */
function client_ip(): string {
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null;
    if (!$ip && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    if (!$ip) $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr($ip, 0, 45);
}

function is_api_request(): bool {
    return str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');
}

/** Cabeçalhos de segurança + HTTPS. Chamado em toda página. */
function apply_security(): void {
    if (headers_sent()) return;
    // Força HTTPS (só em navegador GET; nunca quebra chamadas de API/dispositivo)
    if (cfg('force_https', false) && !is_https() && !is_api_request()
        && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && php_sapi_name() !== 'cli') {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        if ($host) { header('Location: https://' . $host . $uri, true, 301); exit; }
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
    if (is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    if (!is_api_request()) {
        header("Content-Security-Policy: default-src 'self'; "
            . "img-src 'self' data: https://*.tile.openstreetmap.org https://cdnjs.cloudflare.com; "
            . "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; "
            . "script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; "
            . "connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    }
}

/**
 * Limite de requisições. Retorna true se permitido, false se estourou.
 * Ex.: rate_limit('login:'.client_ip(), 10, 300) = 10 tentativas por 5 min.
 */
function rate_limit(string $key, int $max, int $window): bool {
    $key = substr($key, 0, 190);
    $now = time();
    try {
        $row = q('SELECT hits, reset_at FROM rate_limits WHERE k = ?', [$key])->fetch();
        if (!$row || (int)$row['reset_at'] < $now) {
            q('REPLACE INTO rate_limits (k, hits, reset_at) VALUES (?,1,?)', [$key, $now + $window]);
            if (random_int(1, 50) === 1) q('DELETE FROM rate_limits WHERE reset_at < ?', [$now]); // limpeza eventual
            return true;
        }
        if ((int)$row['hits'] >= $max) return false;
        q('UPDATE rate_limits SET hits = hits + 1 WHERE k = ?', [$key]);
        return true;
    } catch (Throwable $e) {
        return true; // em erro, não trava o usuário legítimo
    }
}

/** Bloqueia com 429 se estourou o limite. */
function rate_limit_or_die(string $key, int $max, int $window): void {
    if (!rate_limit($key, $max, $window)) {
        http_response_code(429);
        header('Retry-After: ' . $window);
        exit('Muitas tentativas. Aguarde alguns minutos e tente de novo.');
    }
}
