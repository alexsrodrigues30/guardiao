<?php
// Copie este arquivo para config.php e preencha com os dados do seu banco MySQL (cPanel > Bancos de dados MySQL).
return [
    'db_host'  => 'localhost',
    'db_name'  => 'usuario_guardiao',
    'db_user'  => 'usuario_guardiao',
    'db_pass'  => 'SENHA_DO_BANCO',
    'timezone' => 'America/Sao_Paulo',
    // Nome exibido no painel
    'app_name' => 'Guardião Kids',
    // true = qualquer pessoa pode criar conta em register.php; false = só o administrador cria contas
    'allow_signup' => false,
    // quantos aparelhos cada conta nova pode cadastrar
    'default_max_devices' => 5,
    // E-mail (alertas e resumo semanal). Precisa do mail() do PHP ativo na hospedagem.
    'mail_enabled' => false,
    'mail_from' => 'guardiao@seudominio.com.br',
    // Senha para o cron do resumo semanal chamar cron/tasks.php?key=...
    'cron_key' => 'troque-esta-chave',
    // Minutos sem sincronizar para considerar o aparelho "silenciou" (offline)
    'offline_minutes' => 180,
    // Asaas (cobrança de assinatura). Pegue a API Key no painel do Asaas.
    'asaas_enabled' => false,
    'asaas_key' => 'COLE_SUA_API_KEY_DO_ASAAS',
    'asaas_env' => 'sandbox', // 'sandbox' para testes, 'production' quando for pra valer
    // Endereço público do painel (usado nos links de retorno e no QR de matrícula)
    'base_url' => 'https://seusite.com.br/guardiao/',
];
