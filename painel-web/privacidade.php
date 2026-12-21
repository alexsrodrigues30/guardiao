<?php
require __DIR__ . '/inc/bootstrap.php';
$app = h(cfg('app_name', 'Guardião Kids'));
$emp = h(cfg('company_name', 'I9COMPUTECH'));
$doc = h(cfg('company_doc', ''));
$mail = h(cfg('support_email', ''));
$city = h(cfg('company_city', 'Brasil'));
$upd = '21 de dezembro de 2026';
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Política de Privacidade — <?= $app ?></title>
<style>
 body{font-family:system-ui,Segoe UI,Roboto,sans-serif;max-width:800px;margin:0 auto;padding:28px 20px 60px;color:#1f2430;line-height:1.65;background:#f7f8fc}
 h1{font-size:26px;margin:0 0 4px} h2{font-size:19px;margin:28px 0 8px;color:#2d2f6b}
 .muted{color:#6b7090;font-size:14px} a{color:#4f46e5} ul{padding-left:20px}
 .box{background:#fff;border:1px solid #e6e8f0;border-radius:14px;padding:22px 24px;margin-top:16px}
 .top{display:flex;align-items:center;gap:10px}
</style></head>
<body>
<div class="top"><span style="font-size:30px">🛡️</span><div><h1>Política de Privacidade</h1>
<p class="muted"><?= $app ?> · Atualizada em <?= $upd ?></p></div></div>
<div class="box">
<p>Esta Política explica como o aplicativo e o painel <strong><?= $app ?></strong>, operados por <strong><?= $emp ?></strong><?= $doc ? " ($doc)" : '' ?>, tratam dados pessoais, em conformidade com a Lei Geral de Proteção de Dados (LGPD — Lei 13.709/2018).</p>

<h2>1. Quem é o responsável</h2>
<p>O <?= $app ?> é uma ferramenta de <strong>controle parental</strong>. A conta é criada por um <strong>adulto responsável</strong> (pai, mãe ou tutor legal), que configura o monitoramento do aparelho da criança ou adolescente sob sua guarda. O responsável atua como controlador dos dados do menor, e <?= $emp ?> atua como operador, tratando os dados conforme as instruções do responsável e esta Política.</p>

<h2>2. Dados que coletamos</h2>
<ul>
<li><strong>Cadastro:</strong> nome e e-mail do responsável, senha (armazenada de forma criptografada).</li>
<li><strong>Do aparelho monitorado:</strong> apps instalados e tempo de uso por app, títulos de vídeos abertos (ex.: YouTube), nível de bateria, modelo do aparelho, redes Wi‑Fi conhecidas (nome/SSID) e status de atividade.</li>
<li><strong>Localização:</strong> posição aproximada/precisa do aparelho, quando o recurso é ativado pelo responsável (recurso de assinatura).</li>
<li><strong>Pagamento:</strong> quando há assinatura, os dados de cobrança são tratados pelo <strong>Asaas</strong> (gateway de pagamento). Não armazenamos números de cartão.</li>
<li><strong>Técnicos:</strong> endereço IP e registros de acesso, para segurança e prevenção a fraudes.</li>
</ul>

<h2>3. Para que usamos</h2>
<ul>
<li>Permitir que o responsável acompanhe e gerencie o uso do aparelho (bloqueios, horários, limites, localização, alertas).</li>
<li>Processar assinaturas e pagamentos.</li>
<li>Enviar alertas e o resumo por e-mail, quando ativados.</li>
<li>Garantir a segurança e o funcionamento do serviço.</li>
</ul>

<h2>4. Base legal</h2>
<p>O tratamento se dá com base no <strong>consentimento</strong> do responsável e na proteção do menor sob sua guarda, bem como na execução do contrato de assinatura e no cumprimento de obrigações legais.</p>

<h2>5. Dados de crianças e adolescentes</h2>
<p>O serviço é destinado a ser configurado e controlado por um adulto responsável, no melhor interesse do menor. O responsável declara ter autoridade legal sobre o aparelho monitorado e o dever de informar o menor conforme sua idade e maturidade.</p>

<h2>6. Compartilhamento</h2>
<p><strong>Não vendemos</strong> dados pessoais. Compartilhamos apenas com: o provedor de hospedagem; o <strong>Asaas</strong> (para cobrança); e autoridades, quando exigido por lei. Os dados do aparelho só são visíveis para a conta do responsável que o cadastrou.</p>

<h2>7. Armazenamento e segurança</h2>
<p>Adotamos medidas como criptografia de senhas, conexão via HTTPS, isolamento de dados por conta, limite de tentativas de acesso e cabeçalhos de segurança. Nenhum sistema é 100% imune, mas trabalhamos para mitigar riscos.</p>

<h2>8. Retenção</h2>
<p>Mantemos os dados enquanto a conta estiver ativa. Registros de localização e eventos são mantidos por tempo limitado e podem ser apagados pelo responsável. Ao excluir a conta, os dados associados são removidos, salvo o que a lei exigir manter.</p>

<h2>9. Seus direitos</h2>
<p>Você pode acessar, corrigir, exportar ou excluir seus dados, e revogar o consentimento. Para isso, use o painel ou escreva para <strong><?= $mail ?: 'o e-mail de suporte' ?></strong>.</p>

<h2>10. Alterações</h2>
<p>Podemos atualizar esta Política. A data no topo indica a última revisão.</p>

<h2>11. Contato</h2>
<p><?= $emp ?> — <?= $city ?><?= $mail ? " · $mail" : '' ?></p>

<p class="muted" style="margin-top:24px"><a href="termos.php">Termos de Uso</a> · <a href="login.php">Voltar ao painel</a></p>
</div>
</body></html>
