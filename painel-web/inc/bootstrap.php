<?php
declare(strict_types=1);

$cfgFile = __DIR__ . '/../config.php';
if (!file_exists($cfgFile)) {
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'install.php') {
        header('Location: install.php');
        exit;
    }
    $CFG = null;
} else {
    $CFG = require $cfgFile;
    date_default_timezone_set($CFG['timezone'] ?? 'America/Sao_Paulo');
}

function cfg(string $k, $default = null) {
    global $CFG;
    return $CFG[$k] ?? $default;
}

require_once __DIR__ . '/security.php';
apply_security();

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . cfg('db_host') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $off = (new DateTime())->format('P');
        $pdo->exec("SET time_zone = '$off'");
    }
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st;
}

function h($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function now(): string {
    return date('Y-m-d H:i:s');
}

function pin_hash_for(string $salt, string $pin): string {
    return hash('sha256', $salt . ':' . $pin);
}

function fmt_dur(int $sec): string {
    if ($sec < 60) return $sec > 0 ? '<1 min' : '0 min';
    $m = intdiv($sec, 60);
    if ($m < 60) return $m . ' min';
    return intdiv($m, 60) . 'h' . str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT);
}

function time_ago(?string $dt): string {
    if (!$dt) return 'nunca';
    $d = time() - strtotime($dt);
    if ($d < 90) return 'agora';
    if ($d < 3600) return 'há ' . intdiv($d, 60) . ' min';
    if ($d < 86400) return 'há ' . intdiv($d, 3600) . ' h';
    return date('d/m H:i', strtotime($dt));
}

function is_online(?string $dt): bool {
    return $dt && (time() - strtotime($dt)) < 300;
}

/* ---------- Sessão / autenticação do painel ---------- */
function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 60 * 60 * 24 * 30,
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_name('guardiao');
        session_start();
    }
}

function require_login(): array {
    start_session();
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }
    $a = q('SELECT id, name, email, role, max_devices, plan, sub_status, sub_until, asaas_customer_id, asaas_sub_id FROM users WHERE id = ? AND active = 1', [$_SESSION['admin_id']])->fetch();
    if (!$a) {
        session_destroy();
        header('Location: login.php');
        exit;
    }
    return $a;
}

function is_admin(array $u): bool {
    return ($u['role'] ?? '') === 'admin';
}

/** Planos disponíveis (preço mensal e nº de aparelhos). Editável aqui. */
function plans(): array {
    return [
        'individual' => ['nome' => 'Individual', 'preco' => 9.90, 'aparelhos' => 1,
            'desc' => '1 criança, todos os recursos'],
        'familia' => ['nome' => 'Família', 'preco' => 17.90, 'aparelhos' => 5,
            'desc' => 'Até 5 crianças, todos os recursos'],
    ];
}

/** Assinatura ativa? (admin tem acesso total; conta com sub_status active e dentro da validade) */
function is_premium(array $u): bool {
    if (($u['role'] ?? '') === 'admin') return true;
    if (($u['sub_status'] ?? 'none') !== 'active') return false;
    $until = $u['sub_until'] ?? null;
    return $until === null || $until >= date('Y-m-d');
}

/** Recarrega o usuário do banco (para pegar status de assinatura atualizado). */
function fresh_user(int $id): ?array {
    $u = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
    return $u ?: null;
}

function require_admin(array $u): void {
    if (!is_admin($u)) { http_response_code(403); exit('Acesso restrito ao administrador.'); }
}

/** Aparelho do usuário logado (cada pai só enxerga os seus). */
function own_device(array $u, int $id): ?array {
    $d = q('SELECT * FROM devices WHERE id = ? AND user_id = ?', [$id, $u['id']])->fetch();
    return $d ?: null;
}

/** Coloca um comando na fila do aparelho (ele recebe na próxima sincronização, até ~1 min). */
function queue_command(int $deviceId, string $type, array $payload = []): int {
    q('INSERT INTO commands (device_id, type, payload, created_at) VALUES (?,?,?,?)',
        [$deviceId, $type, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now()]);
    return (int)db()->lastInsertId();
}

function fmt_bytes(int $b): string {
    if ($b >= 1073741824) return number_format($b / 1073741824, 1, ',', '.') . ' GB';
    if ($b >= 1048576) return number_format($b / 1048576, 1, ',', '.') . ' MB';
    return number_format($b / 1024, 0, ',', '.') . ' KB';
}

function storage_dir(): string {
    $d = __DIR__ . '/../storage/apks';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}

/** Confere se o arquivo é mesmo um APK (zip com AndroidManifest.xml). */
function is_apk(string $path): bool {
    if (!class_exists('ZipArchive')) {
        $fh = fopen($path, 'rb');
        $sig = $fh ? fread($fh, 4) : '';
        if ($fh) fclose($fh);
        return str_starts_with($sig, "PK\x03\x04");
    }
    $z = new ZipArchive();
    if ($z->open($path) !== true) return false;
    $ok = $z->locateName('AndroidManifest.xml') !== false && $z->locateName('classes.dex') !== false;
    $z->close();
    return $ok;
}

/** Lê package, versionName e versionCode do AndroidManifest.xml binário. Best-effort. */
function apk_meta(string $path): array {
    $out = ['package' => null, 'vname' => null, 'vcode' => null];
    if (!class_exists('ZipArchive')) return $out;
    try {
        $z = new ZipArchive();
        if ($z->open($path) !== true) return $out;
        $data = $z->getFromName('AndroidManifest.xml');
        $z->close();
        if ($data === false || strlen($data) < 32) return $out;

        // Cabeçalho do arquivo: type(2) headerSize(2) fileSize(4)
        $pos = 8;
        // Pool de strings
        if (strlen($data) < $pos + 28) return $out;
        $poolType = unpack('v', substr($data, $pos, 2))[1];
        if ($poolType !== 0x0001) return $out;
        $poolSize = unpack('V', substr($data, $pos + 4, 4))[1];
        $stringCount = unpack('V', substr($data, $pos + 8, 4))[1];
        $flags = unpack('V', substr($data, $pos + 16, 4))[1];
        $stringsStart = unpack('V', substr($data, $pos + 20, 4))[1];
        $isUtf8 = ($flags & (1 << 8)) !== 0;

        $strings = [];
        $offTableAt = $pos + 28;
        $strBase = $pos + $stringsStart;
        for ($i = 0; $i < $stringCount; $i++) {
            $so = unpack('V', substr($data, $offTableAt + $i * 4, 4))[1];
            $p = $strBase + $so;
            if ($p >= strlen($data)) { $strings[] = ''; continue; }
            if ($isUtf8) {
                // len de chars (u8/u16 var), len de bytes (u8/u16 var), bytes, \0
                $u = ord($data[$p]); $p++;
                if ($u & 0x80) { $p++; }
                $b = ord($data[$p]); $p++;
                if ($b & 0x80) { $b = (($b & 0x7f) << 8) | ord($data[$p]); $p++; }
                $strings[] = substr($data, $p, $b);
            } else {
                $len = unpack('v', substr($data, $p, 2))[1]; $p += 2;
                if ($len & 0x8000) { $len = (($len & 0x7fff) << 16) | unpack('v', substr($data, $p, 2))[1]; $p += 2; }
                $strings[] = mb_convert_encoding(substr($data, $p, $len * 2), 'UTF-8', 'UTF-16LE');
            }
        }

        // Percorre os chunks a partir do fim do pool até achar o START_TAG "manifest"
        $cur = $pos + $poolSize;
        $len = strlen($data);
        while ($cur + 8 <= $len) {
            $type = unpack('v', substr($data, $cur, 2))[1];
            $size = unpack('V', substr($data, $cur + 4, 4))[1];
            if ($size < 8) break;
            if ($type === 0x0102) { // START_TAG
                $nameRef = unpack('V', substr($data, $cur + 20, 4))[1];
                $attrCount = unpack('v', substr($data, $cur + 28, 2))[1];
                $name = $strings[$nameRef] ?? '';
                if ($name === 'manifest') {
                    $attrStart = $cur + 36;
                    for ($a = 0; $a < $attrCount; $a++) {
                        $ao = $attrStart + $a * 20;
                        $anName = unpack('V', substr($data, $ao + 4, 4))[1];
                        $rawRef = unpack('V', substr($data, $ao + 8, 4))[1];
                        $dataType = ord($data[$ao + 15]);
                        $valData = unpack('V', substr($data, $ao + 16, 4))[1];
                        $attr = $strings[$anName] ?? '';
                        $strVal = ($rawRef !== 0xFFFFFFFF && isset($strings[$rawRef])) ? $strings[$rawRef] : null;
                        if ($attr === 'package') $out['package'] = $strVal;
                        elseif ($attr === 'versionName') $out['vname'] = $strVal !== null ? mb_substr($strVal, 0, 60) : null;
                        elseif ($attr === 'versionCode') $out['vcode'] = $dataType === 0x10 ? $valData : (int)$strVal;
                    }
                    break;
                }
            }
            $cur += $size;
        }
    } catch (Throwable $e) {
        // ignora: metadados são só conveniência
    }
    return $out;
}

function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function check_csrf(): void {
    start_session();
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sessão expirada. Volte e tente de novo.');
    }
}

function flash(?string $msg = null): ?string {
    start_session();
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

function bump_policy(int $deviceId): void {
    q('UPDATE devices SET policy_version = policy_version + 1 WHERE id = ?', [$deviceId]);
}

/* ---------- API JSON ---------- */
function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_in(): array {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw ?: '[]', true);
    return is_array($d) ? $d : [];
}
