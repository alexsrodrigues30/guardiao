<?php
/**
 * Cria as tabelas (instalação nova) ou atualiza um banco da versão 1 para a versão 2.
 * Pode ser executado várias vezes sem problema.
 */
function run_migrations(): array {
    $log = [];
    $pdo = db();
    $has = fn(string $t) => (bool)$pdo->query('SHOW TABLES LIKE ' . $pdo->quote($t))->fetch();
    $col = fn(string $t, string $c) => (bool)$pdo->query("SHOW COLUMNS FROM `$t` LIKE " . $pdo->quote($c))->fetch();

    // v1 usava a tabela "admins"
    if ($has('admins') && !$has('users')) {
        $pdo->exec('RENAME TABLE admins TO users');
        $log[] = 'Tabela admins renomeada para users';
    }
    if ($has('users') && !$col('users', 'role')) {
        $pdo->exec("ALTER TABLE users ADD role ENUM('admin','parent') NOT NULL DEFAULT 'parent',
                    ADD active TINYINT(1) NOT NULL DEFAULT 1, ADD max_devices INT NOT NULL DEFAULT 5");
        $pdo->exec("UPDATE users SET role = 'admin'");
        $log[] = 'Usuários existentes viraram administradores';
    }
    if ($has('users') && !$col('users', 'email_alerts')) {
        $pdo->exec("ALTER TABLE users ADD email_alerts TINYINT(1) NOT NULL DEFAULT 1,
                    ADD weekly_report TINYINT(1) NOT NULL DEFAULT 1");
        $log[] = 'Preferências de e-mail criadas';
    }
    if ($has('users') && !$col('users', 'plan')) {
        $pdo->exec("ALTER TABLE users ADD plan VARCHAR(20) NOT NULL DEFAULT 'free',
                    ADD sub_status VARCHAR(20) NOT NULL DEFAULT 'none', ADD sub_until DATE NULL,
                    ADD asaas_customer_id VARCHAR(40) NULL, ADD asaas_sub_id VARCHAR(40) NULL");
        // administradores já existentes ganham acesso total
        $pdo->exec("UPDATE users SET plan='admin', sub_status='active' WHERE role='admin'");
        $log[] = 'Campos de assinatura criados';
    }
    if ($has('devices') && !$col('devices', 'user_id')) {
        $pdo->exec('ALTER TABLE devices ADD user_id INT NULL AFTER id');
        $pdo->exec('UPDATE devices SET user_id = (SELECT MIN(id) FROM users)');
        $pdo->exec('ALTER TABLE devices MODIFY user_id INT NOT NULL, ADD KEY idx_dev_user (user_id),
                    ADD CONSTRAINT fk_dev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $log[] = 'Aparelhos vinculados ao administrador';
    }
    $addCols = [
        'devices' => [
            'device_type' => "VARCHAR(10) NOT NULL DEFAULT 'phone' AFTER name",
            'daily_limit_min' => 'INT NOT NULL DEFAULT 0',
            'filter_on' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'safe_search' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'net_blocked' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'safe_dns' => 'VARCHAR(190) NULL',
            'location_interval' => 'INT NOT NULL DEFAULT 15',
            'lat' => 'DOUBLE NULL',
            'lng' => 'DOUBLE NULL',
            'loc_acc' => 'INT NULL',
            'loc_at' => 'DATETIME NULL',
        ],
        'device_apps' => [
            'is_system' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'category' => 'INT NOT NULL DEFAULT -1',
        ],
        'geofences' => [
            'ssid' => 'VARCHAR(64) NULL',
        ],
    ];
    foreach ($addCols as $t => $cols) {
        if (!$has($t)) continue;
        foreach ($cols as $c => $def) {
            if (!$col($t, $c)) {
                $pdo->exec("ALTER TABLE `$t` ADD `$c` $def");
                $log[] = "Coluna $t.$c criada";
            }
        }
    }

    // geofences por Wi-Fi podem não ter coordenadas
    if ($has('geofences')) {
        foreach (['lat', 'lng'] as $c) {
            try { $pdo->exec("ALTER TABLE geofences MODIFY `$c` DOUBLE NULL"); } catch (Throwable $e) {}
        }
    }
    // novos tipos de alerta
    if ($has('alerts')) {
        try { $pdo->exec("ALTER TABLE alerts MODIFY type ENUM('enter','exit','sos','battery_low','tamper','offline') NOT NULL"); } catch (Throwable $e) {}
    }

    $sql = file_get_contents(__DIR__ . '/schema.sql');
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $pdo->exec($stmt);
    }
    $log[] = 'Tabelas conferidas';
    return $log;
}
