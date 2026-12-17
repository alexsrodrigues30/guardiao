<?php
/** Envio de e-mail simples via mail() do PHP (funciona na maioria dos cPanel). */
function mail_enabled(): bool {
    return (bool)cfg('mail_enabled', false) && function_exists('mail');
}

function send_mail(string $to, string $subject, string $html): bool {
    if (!mail_enabled()) return false;
    $from = cfg('mail_from', 'nao-responda@localhost');
    $name = cfg('app_name', 'Guardião Kids');
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=utf-8',
        'From: ' . sprintf('=?UTF-8?B?%s?= <%s>', base64_encode($name), $from),
    ];
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $wrap = '<div style="font-family:system-ui,Arial,sans-serif;max-width:560px;margin:auto;color:#1d2033">'
        . '<div style="background:#4f46e5;color:#fff;padding:14px 18px;border-radius:12px 12px 0 0;font-weight:600">🛡️ ' . h($name) . '</div>'
        . '<div style="border:1px solid #e4e6f0;border-top:0;border-radius:0 0 12px 12px;padding:18px">' . $html . '</div></div>';
    return @mail($to, $subj, $wrap, implode("\r\n", $headers));
}

/** Avisa o dono do aparelho sobre um alerta (chegada/saída/SOS), se o e-mail estiver ligado. */
function notify_alert(int $deviceId, string $type, ?string $label, ?float $lat, ?float $lng): void {
    $row = q('SELECT d.name dname, u.email, u.name uname, u.email_alerts
              FROM devices d JOIN users u ON u.id = d.user_id WHERE d.id = ?', [$deviceId])->fetch();
    if (!$row || !$row['email_alerts']) return;
    $map = ($lat !== null && $lng !== null)
        ? '<p><a href="https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng . '">📍 Ver no mapa</a></p>' : '';
    [$emoji, $titulo] = match ($type) {
        'sos' => ['🆘', 'SOS! ' . $row['dname'] . ' pediu ajuda'],
        'enter' => ['📍', $row['dname'] . ' chegou' . ($label ? ' em ' . $label : '')],
        'exit' => ['🚶', $row['dname'] . ' saiu' . ($label ? ' de ' . $label : '')],
        'battery_low' => ['🔋', 'Bateria baixa em ' . $row['dname'] . ($label ? ' (' . $label . ')' : '')],
        'tamper' => ['⚠️', 'Proteção alterada em ' . $row['dname'] . ($label ? ': ' . $label : '')],
        'offline' => ['📵', $row['dname'] . ' está sem sinal' . ($label ? ' (' . $label . ')' : '')],
        default => ['🔔', 'Alerta de ' . $row['dname']],
    };
    $body = '<h2 style="margin:0 0 8px">' . $emoji . ' ' . h($titulo) . '</h2>'
        . '<p style="color:#6b7090">' . date('d/m/Y H:i') . '</p>' . $map;
    send_mail($row['email'], $titulo, $body);
}
