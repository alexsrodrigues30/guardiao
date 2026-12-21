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
<title>Termos de Uso — <?= $app ?></title>
<style>
 body{font-family:system-ui,Segoe UI,Roboto,sans-serif;max-width:800px;margin:0 auto;padding:28px 20px 60px;color:#1f2430;line-height:1.65;background:#f7f8fc}
 h1{font-size:26px;margin:0 0 4px} h2{font-size:19px;margin:28px 0 8px;color:#2d2f6b}
 .muted{color:#6b7090;font-size:14px} a{color:#4f46e5} ul{padding-left:20px}
 .box{background:#fff;border:1px solid #e6e8f0;border-radius:14px;padding:22px 24px;margin-top:16px}
 .top{display:flex;align-items:center;gap:10px}
</style></head>
<body>
<div class="top"><span style="font-size:30px">🛡️</span><div><h1>Termos de Uso</h1>
<p class="muted"><?= $app ?> · Atualizados em <?= $upd ?></p></div></div>
<div class="box">
<p>Ao usar o aplicativo e o painel <strong><?= $app ?></strong>, operados por <strong><?= $emp ?></strong><?= $doc ? " ($doc)" : '' ?>, você concorda com estes Termos.</p>

<h2>1. O que é o serviço</h2>
<p>O <?= $app ?> é uma ferramenta de <strong>controle parental</strong> que permite ao responsável gerenciar o uso de um aparelho (bloqueio de apps, horários, limites de tempo, filtro de conteúdo, localização e alertas), por meio de um app Android e de um painel web.</p>

<h2>2. Quem pode usar</h2>
<p>Você declara ser maior de 18 anos e <strong>responsável legal</strong> (pai, mãe ou tutor) pela criança ou adolescente cujo aparelho será monitorado, ou o proprietário do aparelho. Você é responsável por usar a ferramenta de forma legal e ética, no interesse do menor, e por informá-lo conforme sua idade.</p>

<h2>3. Uso correto</h2>
<ul>
<li>Não use o app para monitorar adultos sem o conhecimento e consentimento deles — isso pode ser crime.</li>
<li>Não tente burlar, revender ou usar o serviço para fins ilícitos.</li>
<li>Mantenha a senha da sua conta em segurança.</li>
</ul>

<h2>4. Planos, assinatura e pagamento</h2>
<ul>
<li>Há um plano <strong>gratuito</strong> (recursos locais no aparelho) e planos <strong>pagos</strong> que liberam recursos em nuvem (localização, mapa, comandos remotos, relatórios, alertas).</li>
<li>As assinaturas são <strong>mensais e renovadas automaticamente</strong>, cobradas via <strong>Asaas</strong>, até que você cancele.</li>
<li>Você pode cancelar a qualquer momento pelo painel; o acesso pago continua até o fim do período já pago.</li>
<li>Conforme o Código de Defesa do Consumidor, compras à distância podem ser canceladas em até 7 dias (direito de arrependimento).</li>
</ul>

<h2>5. Disponibilidade</h2>
<p>Buscamos manter o serviço disponível, mas ele pode sofrer interrupções para manutenção ou por fatores fora do nosso controle (rede, fabricante do aparelho, sistema operacional). Recursos de bloqueio e localização dependem do aparelho estar ligado, conectado e com as permissões concedidas.</p>

<h2>6. Limitação de responsabilidade</h2>
<p>O <?= $app ?> é uma ferramenta de apoio e não substitui a supervisão dos responsáveis. Não garantimos que bloqueios ou filtros sejam infalíveis. Na máxima extensão permitida em lei, não nos responsabilizamos por danos indiretos decorrentes do uso ou da impossibilidade de uso do serviço.</p>

<h2>7. Propriedade intelectual</h2>
<p>O software, a marca e o conteúdo do <?= $app ?> pertencem a <?= $emp ?>. O uso do serviço não transfere esses direitos.</p>

<h2>8. Encerramento</h2>
<p>Você pode encerrar sua conta quando quiser. Podemos suspender contas que violem estes Termos ou a lei.</p>

<h2>9. Lei aplicável</h2>
<p>Estes Termos seguem a legislação brasileira. Eventuais conflitos serão resolvidos no foro do domicílio do consumidor.</p>

<h2>10. Contato</h2>
<p><?= $emp ?> — <?= $city ?><?= $mail ? " · $mail" : '' ?></p>

<p class="muted" style="margin-top:24px"><a href="privacidade.php">Política de Privacidade</a> · <a href="login.php">Voltar ao painel</a></p>
</div>
</body></html>
