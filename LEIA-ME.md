# Guardião Kids — MDM de controle parental (app Android + painel web)

Plataforma de controle parental estilo MDM, para **vários pais** controlarem **vários aparelhos** (celulares e tablets Android).

- **`app-android/`**: app que vira a tela inicial do aparelho da criança. Mostra só os apps liberados, pede PIN ou digital para o modo responsável, controla tempo de uso e horários, bloqueia instalações, filtra sites, envia localização e executa comandos remotos.
- **`painel-web/`**: painel em PHP + MySQL, responsivo (funciona no celular, dá para instalar como app pela tela inicial). Cada pai tem login próprio e só enxerga os aparelhos dele.

---

## 1. Instalar / atualizar o painel web (cPanel ou qualquer PHP 7.4+)

1. No cPanel → **Bancos de dados MySQL**, crie um banco e um usuário com todos os privilégios.
2. Envie a pasta `painel-web` para a hospedagem, ex.: `public_html/guardiao/`.
3. Copie `config.sample.php` para `config.php` e preencha banco, usuário e senha. Ali também dá para ligar `allow_signup` (deixar pais criarem a própria conta) e o limite padrão de aparelhos.
4. Abra `https://seusite.com.br/guardiao/install.php`:
   - **Instalação nova:** crie o login do administrador (você).
   - **Já tinha a versão 1:** o instalador detecta e **migra o banco** sozinho, mantendo seus aparelhos.
5. **Apague o `install.php`** do servidor.
6. Dê permissão de escrita à pasta `storage/` (geralmente 755 já basta no cPanel).

### E-mail e resumo semanal (opcional)
- Em `config.php`: ligue `mail_enabled`, preencha `mail_from` com um e-mail do seu domínio e troque `cron_key`.
- **Alertas na hora** (chegada/saída de zonas e SOS) saem assim que o aparelho avisa. Cada pai liga/desliga em **Minha conta**.
- **Resumo semanal:** no cPanel → **Cron Jobs**, agende (ex.: segunda 8h):
  ```
  wget -q -O /dev/null "https://seusite.com.br/guardiao/cron/tasks.php?key=SUA_CRON_KEY"
  ```
  Pode rodar todo dia — o resumo só é enviado uma vez por semana. **Dica:** agende também a cada 1–2 h; nessas chamadas ele verifica os aparelhos que **ficaram sem sinal** e avisa (o limite é o `offline_minutes` do config).

> Use **HTTPS** (AutoSSL do cPanel). No celular: Chrome → ⋮ → **Adicionar à tela inicial**, e o painel abre como app.
>
> **APKs grandes:** o `.htaccess` já tenta liberar envio até 320 MB. Se o upload falhar, aumente `upload_max_filesize` e `post_max_size` no php.ini (ou PHP Selector do cPanel).

### Contas de pais
- Menu **👥 Pais** (só o administrador vê): crie uma conta para cada amigo, defina o limite de aparelhos, redefina senha, ative/desative.
- Cada pai entra com o próprio e-mail e **só vê os aparelhos dele**. Ninguém enxerga o aparelho do outro.

---

## 2. Gerar o APK (sem instalar nada no PC)

O projeto traz um robô do GitHub que compila sozinho:

1. Crie um repositório **PRIVADO** no GitHub.
2. Suba todo o conteúdo desta pasta, incluindo a pasta oculta `.github`.
3. Aba **Actions** → aguarde o ✅ (uns 5 min).
4. Em **Releases**, baixe o **Guardiao.apk** direto no celular.

> Repositório privado é obrigatório: a chave de assinatura (`app/guardiao.jks`) vem junta para as atualizações instalarem por cima.

---

## 3. Preparar o aparelho da criança (Device Owner = bloqueio real)

Com Device Owner a criança **não** troca o launcher, desinstala o app, instala APK, abre Configurações nem reseta pelo menu. É o modo que libera instalação silenciosa, filtro de DNS, localização automática e os comandos remotos.

**Precisa de:** um PC com `adb` ([Platform Tools](https://developer.android.com/tools/releases/platform-tools)) e cabo USB.

1. **Restaure de fábrica** e, na configuração inicial, **não adicione conta Google**.
2. Ative **Opções do desenvolvedor** (toque 7× em "Número da versão") e ligue a **Depuração USB**.
3. Conecte ao PC e rode, nesta ordem:

```bash
adb install Guardiao.apk

adb shell appops set com.i9computech.guardiao GET_USAGE_STATS allow
adb shell cmd notification allow_listener com.i9computech.guardiao/com.i9computech.guardiao.MediaListener
adb shell settings put secure enabled_accessibility_services com.i9computech.guardiao/com.i9computech.guardiao.GuardAccessibility
adb shell settings put secure accessibility_enabled 1

adb shell dpm set-device-owner com.i9computech.guardiao/.AdminReceiver
```

   Se der *"there are already some accounts"*, ainda há conta no aparelho — remova ou resete de novo.

4. **Home → Guardião** e crie o PIN.
5. No **modo responsável** (PIN/digital):
   - Confira os ✅ em **Proteção** (inclui Localização; o Device Owner concede sozinho).
   - Em **Painel web**, informe o endereço e o código de 6 dígitos gerado ao cadastrar o aparelho.
   - Se usar a **lista de domínios** do filtro, toque em **Autorizar** a VPN local uma vez.
   - Adicione a conta Google da criança, se precisar, em **Configurações**.
6. **Encerrar modo responsável**.

> **Modo simples (sem reset):** instala o APK e ativa as permissões pelos botões, mas sem instalação silenciosa, sem travar DNS e contornável por uma criança mais esperta. Para valer, use o Device Owner.

---

## 4. O que a plataforma faz

**Tempo e apps**
- Liberar/bloquear cada app; limite por app e **limite total de tela por dia**.
- **Horários de bloqueio** (hora de dormir, aula, refeição) — aceita virar a meia-noite.
- Avisos de "faltam 5 min"; a criança pode **pedir mais tempo**, **liberar** um app ou **instalar** um jogo, e você aprova pelo painel.

**Localização (aba Mapa)**
- Posição no mapa, **trajeto do dia** e botão **Localizar agora**.
- Localização automática no intervalo que você escolher (5 a 60 min).

**Ações remotas (aba Ações)**
- 📍 Localizar · 🔔 Tocar alarme (achar o aparelho) · 🔒 Travar tela · 🔄 Reiniciar · 💬 Mensagem na tela · ⚠️ Apagar (perda/roubo). Histórico com status de cada comando.

**Instalar apps à distância (aba 📦 APKs + aba Apps)**
- Envie um `.apk` ao painel e instale em qualquer aparelho seu. Com Device Owner, instala **sozinho**. O Guardião confere o SHA-256 do arquivo antes de instalar. Também dá para **desinstalar** remotamente.

**Localização por zonas (aba Mapa)**
- Crie **zonas** (escola, casa) tocando no mapa e definindo o raio. Você recebe **alerta de chegada e saída**, no painel e por e-mail.
- **Locais por Wi-Fi** (casa da avó, do tio): escolha a rede que o aparelho já usou e dê um nome. O aviso de chegada/saída é pela conexão Wi-Fi — mais confiável dentro de casa e gasta menos bateria que o GPS.

**Contatos (aba Contatos)**
- Monte a lista de quem a criança pode **ligar com um toque** (📞 Ligar na tela dela). Funciona mesmo com o app de telefone bloqueado. Marque "WhatsApp" para liberar a chamada no WhatsApp — só aparece se o WhatsApp estiver liberado para ela. Para bloquear o WhatsApp de quem não pode, é só desligar o app na aba Apps.

**Bloqueio rápido por categoria (aba Apps)**
- Bloqueie ou libere de uma vez **Jogos, Vídeo ou Redes sociais** (o Android classifica os apps sozinho).

**Avisos de segurança (aba Mapa → Alertas)**
- **Bateria baixa** (≤15%), **aparelho sem sinal** (parou de sincronizar) e **proteção alterada** (tiraram o Device Owner ou desligaram a acessibilidade). Tudo no painel e por e-mail.

**Botão de SOS (criança)**
- Na tela inicial da criança há **🆘 Preciso de ajuda**. Ao tocar, envia um alerta na hora com a localização — aparece em destaque no painel e por e-mail.

**Modo seguro de busca (aba Ajustes)**
- Força **SafeSearch do Google**, **YouTube Restrito** e navegação segura no **Chrome** (e navegadores Chromium), via configuração gerenciada do Device Owner. Para o app do YouTube e buscas fora do Chrome, combine com um DNS seguro que force SafeSearch.

**Filtro de sites (aba Ajustes)**
- **DNS seguro** (Cloudflare Família, AdGuard, OpenDNS FamilyShield): travado pelo Device Owner, bloqueia conteúdo adulto em **qualquer rede** (WiFi ou dados), sem depender de VPN.
- **Lista de domínios** (ex.: tiktok.com): usa uma VPN local que descarta as consultas desses domínios. Em HTTPS o bloqueio é por domínio.
- **Complemento no MikroTik:** dá para bloquear domínios no seu roteador para reforçar **em casa** — mas isso só vale no WiFi de casa, por isso o filtro no aparelho é o principal.

O aparelho sincroniza a cada ~1 min. Sem internet, as regras continuam valendo e os dados vão quando a conexão voltar.

---

## 5. Pontos de atenção

- **Digital:** aceita qualquer digital cadastrada no aparelho — cadastre só a sua, ou use só o PIN.
- **Esqueceu o PIN?** Troque pelo painel (Ajustes → Trocar PIN); o aparelho recebe no próximo sync.
- **O mapa** usa a biblioteca Leaflet via internet; aparece no seu navegador normalmente (precisa de conexão).
- **Filtro por lista (VPN):** é a parte mais nova; teste num aparelho antes de confiar. O DNS seguro (sem VPN) é o caminho mais robusto e já cobre a maior parte.
- **Atualizar o app:** aumente `versionCode` em `app-android/app/build.gradle.kts`, gere o APK e instale por cima.
- **Remover o Guardião:** modo responsável → **Desativar Guardião neste aparelho** (tira bloqueios, DNS e Device Owner), depois desinstale.
- **Privacidade:** a plataforma **não** tem câmera nem espelhamento de tela, de propósito. É para o seu filho e para pais controlarem os próprios aparelhos — instalar em aparelho de outra pessoa sem ela saber é ilegal.
- **iPhone não é compatível** (o iOS não permite launcher personalizado).

---

## 6. Estrutura

```
painel-web/        PHP + MySQL
  install.php      instala/migra o banco
  index.php        aparelhos do pai logado
  device.php       abas: Resumo, Mapa, Apps, Vídeos, Pedidos, Ações, Ajustes
  apks.php         biblioteca de APKs
  users.php        contas de pais (admin)
  account.php      minha conta
  api/             pair.php, sync.php, apk.php, policy.php
  cron/tasks.php   resumo semanal por e-mail (agende no cPanel)
  storage/apks/    arquivos APK (protegido; só o app baixa com token)
app-android/       app Kotlin (Android 8+), compila no GitHub Actions
```

---

## Novidades (assinatura, QR, trava de internet, vendas)

- **Trava de internet:** no painel (Ajustes do aparelho) → "Bloquear internet" corta o acesso da criança (apps e navegador), de forma confiável. Precisa autorizar a VPN uma vez no modo responsável (ou é automático no Device Owner).
- **Matrícula por QR (`enroll.php`):** vira Device Owner em 6 toques, sem cabo/adb. Suba o `Guardiao.apk` para a pasta `painel-web/app/` (ou qualquer URL pública) e gere o QR. Em `config.php`, preencha `base_url`.
- **Assinatura (Asaas):** em `config.php`, ligue `asaas_enabled`, cole `asaas_key` e defina `asaas_env`. Configure o webhook do Asaas para `.../guardiao/api/asaas-webhook.php`. Planos editáveis em `inc/bootstrap.php` (função `plans()`). Recursos de nuvem (localização, mapa, ações, APK, vídeos) ficam liberados só com assinatura ativa; bloqueios locais continuam grátis.
- **Página de vendas:** `site/index.html` — landing pronta. Troque o placeholder `PAINEL/` pelos links do seu painel (ex.: `https://seusite.com.br/guardiao/`).
