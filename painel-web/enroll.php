<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$me = require_login();

// Checksum da assinatura do APK (SHA-256 do certificado, base64 url-safe). Fixo enquanto a chave não mudar.
$checksum = 'XTCHx6pE-KqUfmY5zg551jM1C-52W5t_A9Zm7q5PBdc';
$component = 'com.i9computech.guardiao/com.i9computech.guardiao.AdminReceiver';
$apkDefault = rtrim((string)cfg('base_url', ''), '/') . '/app/Guardiao.apk';

layout_top('Matrícula por QR', $me, 'index.php');
?>
<div class="card">
  <b>Device Owner em 6 toques (sem PC)</b>
  <p class="muted">Vira o Guardião em Device Owner num aparelho novo ou recém-restaurado, só lendo um QR. Sem cabo, sem adb.</p>
  <ol class="muted" style="padding-left:18px;line-height:1.7">
    <li>Restaure o aparelho de fábrica (ou um aparelho novo).</li>
    <li>Na primeira tela ("Olá" / idioma), <b>toque 6 vezes no mesmo ponto</b> — abre o leitor de QR.</li>
    <li>Se pedir, conecte no Wi-Fi e deixe baixar o leitor.</li>
    <li>Aponte para o QR abaixo. O aparelho baixa o Guardião e vira Device Owner sozinho.</li>
    <li>Depois, abra o Guardião → Modo responsável → Painel web → digite o código do aparelho.</li>
  </ol>
</div>

<div class="card">
  <form id="f" onsubmit="return false" class="stack">
    <label>Endereço do APK (precisa estar público, sem login)
      <input id="apk" value="<?= h($apkDefault) ?>" placeholder="https://seusite.com.br/guardiao/app/Guardiao.apk"></label>
    <div class="row">
      <label style="flex:1">Wi-Fi (opcional)<input id="ssid" placeholder="Nome da rede"></label>
      <label style="flex:1">Senha do Wi-Fi<input id="wpass" placeholder="(se tiver)"></label>
    </div>
    <button class="btn" onclick="gen()">Gerar QR</button>
  </form>
  <small class="muted">O aparelho precisa de internet para baixar o APK. Com o Wi-Fi preenchido, ele conecta sozinho; senão, conecte na mão no passo 3.</small>
</div>

<div class="card" style="text-align:center">
  <div id="qr" style="display:flex;justify-content:center;padding:8px"></div>
  <small class="muted" id="hint">Toque em "Gerar QR".</small>
</div>

<div class="card danger">
  <b>Importante</b>
  <p class="muted">Suba o arquivo <code>Guardiao.apk</code> para a pasta <code>app/</code> do painel (ou qualquer URL pública) e confira que abre no navegador. O QR aponta pra esse endereço. O checksum da assinatura já está embutido; se um dia você trocar a chave de assinatura, me peça o novo checksum.</p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
function gen() {
  var apk = document.getElementById('apk').value.trim();
  if (!apk) { alert('Informe o endereço do APK.'); return; }
  var data = {
    "android.app.extra.PROVISIONING_DEVICE_ADMIN_COMPONENT_NAME": <?= json_encode($component) ?>,
    "android.app.extra.PROVISIONING_DEVICE_ADMIN_SIGNATURE_CHECKSUM": <?= json_encode($checksum) ?>,
    "android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_DOWNLOAD_LOCATION": apk,
    "android.app.extra.PROVISIONING_SKIP_ENCRYPTION": true,
    "android.app.extra.PROVISIONING_LEAVE_ALL_SYSTEM_APPS_ENABLED": true
  };
  var ssid = document.getElementById('ssid').value.trim();
  if (ssid) {
    data["android.app.extra.PROVISIONING_WIFI_SSID"] = ssid;
    var pw = document.getElementById('wpass').value;
    if (pw) { data["android.app.extra.PROVISIONING_WIFI_SECURITY_TYPE"] = "WPA"; data["android.app.extra.PROVISIONING_WIFI_PASSWORD"] = pw; }
    else data["android.app.extra.PROVISIONING_WIFI_SECURITY_TYPE"] = "NONE";
  }
  var box = document.getElementById('qr'); box.innerHTML = '';
  new QRCode(box, { text: JSON.stringify(data), width: 260, height: 260, correctLevel: QRCode.CorrectLevel.L });
  document.getElementById('hint').textContent = 'Pronto! Leia este QR na tela inicial do aparelho (após os 6 toques).';
}
window.addEventListener('load', gen);
</script>
<?php layout_bottom();
