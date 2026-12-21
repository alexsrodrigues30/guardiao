package com.i9computech.guardiao

import android.Manifest
import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.graphics.Color
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.provider.Settings
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.Switch
import android.widget.TextView
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/** Modo responsável: configurações, liberação de apps, conexão com o painel. */
class ParentActivity : Activity() {
    private lateinit var list: LinearLayout
    private val ui = Handler(Looper.getMainLooper())
    private val p by lazy { Prefs(this) }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        // Barra de status clara (nada de faixa azul passando no entalhe da câmera)
        window.statusBarColor = 0xFFF4F5FB.toInt()
        if (Build.VERSION.SDK_INT >= 23) {
            @Suppress("DEPRECATION")
            window.decorView.systemUiVisibility =
                window.decorView.systemUiVisibility or android.view.View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR
        }
        val scroll = ScrollView(this).apply { setBackgroundColor(0xFFF4F5FB.toInt()) }
        list = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(14), dp(14), dp(14), dp(40))
        }
        scroll.addView(list)
        setContentView(scroll)

        if (!p.hasPin) {
            ensureConsent {
                Auth.createPin(this, cancelable = false) {
                    startParentSession()
                    build()
                }
            }
        } else {
            startParentSession()
        }
    }

    /** Aviso de privacidade (exigência da Play Store e da LGPD) antes de qualquer coleta. */
    private fun ensureConsent(onOk: () -> Unit) {
        if (p.consentGiven) { onOk(); return }
        val msg = "O Guardião é uma ferramenta de controle parental.\n\n" +
            "Para proteger a criança, o app coleta no aparelho: apps usados e tempo de uso, " +
            "títulos de vídeos abertos, nível de bateria, redes Wi‑Fi conhecidas e, quando você ativar, " +
            "a localização. Esses dados ficam visíveis apenas para a sua conta de responsável.\n\n" +
            "Ao continuar, você declara que é o responsável legal (ou dono do aparelho) e consente " +
            "com essa coleta, de acordo com os Termos de Uso e a Política de Privacidade."
        val b = android.app.AlertDialog.Builder(this)
            .setTitle("Antes de começar")
            .setMessage(msg)
            .setCancelable(false)
            .setPositiveButton("Sou responsável e aceito") { _, _ -> p.consentGiven = true; onOk() }
            .setNegativeButton("Agora não") { _, _ -> finish() }
        val base = p.serverUrl.trim()
        if (base.startsWith("http")) {
            val url = base.trimEnd('/').removeSuffix("/api") + "/privacidade.php"
            b.setNeutralButton("Ler política") { _, _ ->
                try { startActivity(Intent(Intent.ACTION_VIEW, android.net.Uri.parse(url))) } catch (_: Exception) {}
                finish() // reabre a configuração depois; evita seguir sem aceitar
            }
        }
        b.create().show()
    }

    override fun onResume() {
        super.onResume()
        if (p.hasPin && !p.parentActive) {
            // Sessão expirou: volta para a tela da criança
            finish(); return
        }
        build()
    }

    override fun onUserInteraction() {
        super.onUserInteraction()
        if (p.hasPin && p.parentActive) p.parentUntil = System.currentTimeMillis() + 10 * 60_000L
    }

    private fun startParentSession() {
        p.parentUntil = System.currentTimeMillis() + 10 * 60_000L
        applyThen { }
    }

    /** Reaplica as regras em segundo plano e depois executa a ação na tela. */
    private fun applyThen(action: () -> Unit) {
        Thread {
            try { Enforcer.runCycle(this) } catch (_: Exception) {}
            ui.post(action)
        }.start()
    }

    // ================= Montagem da tela =================
    private fun build() {
        list.removeAllViews()
        header()
        statusCard()
        panelCard()
        controlCard()
        appsSection()
        appearanceCard()
        securityCard()
        exitCard()
    }

    private fun header() {
        val h = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER_VERTICAL }
        h.addView(Ui.text(this, "🛡️ Modo responsável", 22f, Ui.TEXT, true), LinearLayout.LayoutParams(0, -2, 1f))
        list.addView(h)
        list.addView(Ui.text(this, "Fecha sozinho após 10 min sem uso.", 13f, Ui.MUTED))
    }

    private fun section(title: String): LinearLayout {
        list.addView(Ui.text(this, title.uppercase(), 12f, Ui.MUTED, true), Ui.lp(this, 20))
        val c = Ui.card(this)
        list.addView(c, Ui.lp(this, 6))
        return c
    }

    private fun statusRow(c: LinearLayout, label: String, ok: Boolean, fixLabel: String?, fix: (() -> Unit)?) {
        val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER_VERTICAL }
        row.addView(Ui.text(this, (if (ok) "✅  " else "⚠️  ") + label), LinearLayout.LayoutParams(0, -2, 1f))
        if (!ok && fix != null && fixLabel != null) row.addView(Ui.button(this, fixLabel, filled = false, onClick = fix))
        c.addView(row, Ui.lp(this, 6))
    }

    private fun statusCard() {
        val c = section("Proteção")
        if (!Enforcer.isOwner(this)) {
            c.addView(Ui.text(this, "Modo normal: toque em cada item para conceder. No Device Owner tudo é concedido e travado sozinho.", 12f, Ui.MUTED))
        }
        statusRow(c, "Device Owner (bloqueio total)", Enforcer.isOwner(this), "Como?", { ownerHelp() })
        statusRow(c, "Acesso ao tempo de uso", Usage.hasPermission(this), "Ativar") {
            openSettings(Intent(Settings.ACTION_USAGE_ACCESS_SETTINGS))
        }
        statusRow(c, "Leitura dos vídeos assistidos", MediaListener.isEnabled(this), "Ativar") {
            openSettings(Intent(Settings.ACTION_NOTIFICATION_LISTENER_SETTINGS))
        }
        statusRow(c, "Reforço de bloqueio (acessibilidade)", GuardAccessibility.isEnabled(this), "Ativar") {
            openSettings(Intent(Settings.ACTION_ACCESSIBILITY_SETTINGS))
        }
        if (p.netBlocked) {
            statusRow(c, "Trava de internet (autorização da VPN)", !NetBlock.needsConsent(this), "Autorizar") {
                val prep = android.net.VpnService.prepare(this)
                if (prep != null) startActivityForResult(prep, 42) else { GuardService.applyNow(this); build() }
            }
        }
        statusRow(c, "Localização", Locator.hasPermission(this), "Permitir") {
            if (Enforcer.isOwner(this)) { Locator.ensurePermission(this); build() }
            else requestPermissions(arrayOf(
                Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION), 41)
        }
        // No modo normal, localização em segundo plano é um passo à parte ("Permitir o tempo todo").
        if (!Enforcer.isOwner(this) && Locator.hasPermission(this) && Build.VERSION.SDK_INT >= 29 &&
            checkSelfPermission(Manifest.permission.ACCESS_BACKGROUND_LOCATION) != android.content.pm.PackageManager.PERMISSION_GRANTED) {
            statusRow(c, "Localização o tempo todo (segundo plano)", false, "Ajustar") {
                openSettings(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, android.net.Uri.parse("package:$packageName")))
            }
        }
        // Isenção de economia de bateria: sem isso, Xiaomi/Samsung/etc. "matam" o app e ele para de bloquear.
        statusRow(c, "Ignorar economia de bateria", isBatteryExempt(), "Ativar") {
            try {
                startActivity(Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS,
                    android.net.Uri.parse("package:$packageName")))
            } catch (_: Exception) {
                openSettings(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS))
            }
        }
    }

    private fun isBatteryExempt(): Boolean {
        return try {
            val pm = getSystemService(android.os.PowerManager::class.java)
            pm?.isIgnoringBatteryOptimizations(packageName) ?: true
        } catch (_: Exception) { true }
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode == 42 && resultCode == RESULT_OK) { GuardService.applyNow(this); Ui.toast(this, "Trava de internet autorizada") }
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == 41) { Locator.collect(this, fresh = true); build() }
    }

    private fun panelCard() {
        val c = section("Painel web")
        if (p.paired) {
            val last = if (p.lastSyncOk > 0) SimpleDateFormat("dd/MM HH:mm", Locale.US).format(Date(p.lastSyncOk)) else "nunca"
            c.addView(Ui.text(this, "Conectado como “${p.deviceName}”", 15f, Ui.TEXT, true))
            c.addView(Ui.text(this, p.serverUrl, 13f, Ui.MUTED))
            c.addView(Ui.text(this, "Última sincronização: $last" + (if (p.lastSyncError.isNotEmpty()) "\nÚltimo erro: ${p.lastSyncError}" else ""), 13f, Ui.MUTED))
            c.addView(Ui.button(this, "Sincronizar agora") {
                Thread {
                    val ok = Sync.run(this)
                    ui.post { Ui.toast(this, if (ok) "Sincronizado" else "Falhou: ${p.lastSyncError}"); build() }
                }.start()
            }, Ui.lp(this, 10))
            c.addView(Ui.button(this, "Desconectar do painel", filled = false) {
                confirm("Desconectar este aparelho do painel? As regras atuais continuam valendo.") {
                    p.token = ""; build()
                }
            }, Ui.lp(this, 8))
        } else {
            c.addView(Ui.text(this, "Cadastre o aparelho no painel e digite aqui o endereço e o código de 6 dígitos.", 13f, Ui.MUTED))
            val url = EditText(this).apply {
                hint = "Endereço do painel (ex.: seusite.com.br/guardiao)"
                inputType = InputType.TYPE_TEXT_VARIATION_URI or InputType.TYPE_CLASS_TEXT
                setText(p.serverUrl)
            }
            val code = Ui.numberInput(this, "Código de pareamento")
            c.addView(url, Ui.lp(this, 8))
            c.addView(code, Ui.lp(this, 4))
            c.addView(Ui.button(this, "Conectar ao painel") {
                val u = url.text.toString(); val k = code.text.toString()
                Ui.toast(this, "Conectando…")
                Thread {
                    val err = Sync.pair(this, u, k)
                    ui.post {
                        Ui.toast(this, err ?: "Conectado! O PIN agora é o definido no painel.")
                        build()
                    }
                }.start()
            }, Ui.lp(this, 10))
        }
    }

    private fun controlCard() {
        val c = section("Controles")
        val lockRow = switchRow("Bloquear aparelho", "A criança vê só a tela de bloqueio", p.locked) { on ->
            p.locked = on
            p.queueFlag("set_locked", if (on) 1 else 0)
            GuardService.syncNow(this)
        }
        c.addView(lockRow)

        val open = p.installOpen
        val txt = if (open) "Play Store liberada até " + SimpleDateFormat("HH:mm", Locale.US).format(Date(p.installUntil * 1000))
        else "Play Store bloqueada para a criança"
        c.addView(Ui.text(this, txt, 14f, Ui.MUTED), Ui.lp(this, 14))
        c.addView(Ui.button(this, if (open) "Bloquear Play Store agora" else "Liberar Play Store por 20 min", filled = !open) {
            val v = if (open) 0L else System.currentTimeMillis() / 1000 + 20 * 60
            p.installUntil = v
            p.queueFlag("set_install_until", v)
            GuardService.syncNow(this)
            applyThen { build() }
        }, Ui.lp(this, 6))
        c.addView(Ui.text(this, "Apps instalados enquanto a Play Store está liberada já ficam disponíveis para a criança.", 12f, Ui.MUTED), Ui.lp(this, 4))

        val btns = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        btns.addView(Ui.button(this, "Abrir Play Store", filled = false) { launch(Apps.PLAY_STORE) },
            LinearLayout.LayoutParams(0, -2, 1f).apply { rightMargin = dp(4) })
        btns.addView(Ui.button(this, "Configurações", filled = false) { openSettings(Intent(Settings.ACTION_SETTINGS)) },
            LinearLayout.LayoutParams(0, -2, 1f).apply { leftMargin = dp(4) })
        c.addView(btns, Ui.lp(this, 12))
    }

    private fun appsSection() {
        val c = section("Apps liberados para a criança")
        c.addView(Ui.text(this, "Toque no limite para definir minutos por dia (0 = sem limite).", 12f, Ui.MUTED))
        val rules = p.rules()
        val prot = Enforcer.protectedPackages(this)
        val usage = Enforcer.last?.usage?.seconds ?: emptyMap()
        for (a in Apps.launchable(this)) {
            if (a.pkg in prot) continue
            val r = rules[a.pkg] ?: AppRule(false, 0)
            val row = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = Gravity.CENTER_VERTICAL
                setPadding(0, dp(8), 0, dp(8))
            }
            row.addView(ImageView(this).apply { setImageDrawable(a.icon) }, LinearLayout.LayoutParams(dp(36), dp(36)))
            val texts = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(dp(10), 0, dp(6), 0) }
            texts.addView(Ui.text(this, a.label, 15f))
            val used = usage[a.pkg] ?: 0
            val limTxt = (if (r.limitMin > 0) "Limite ${r.limitMin} min/dia" else "Sem limite") +
                (if (used >= 60) " · hoje ${Ui.fmtMin(used)}" else "")
            val lim = Ui.text(this, limTxt, 12f, Ui.PRIMARY)
            lim.setOnClickListener { askLimit(a, r) }
            if (r.allowed) texts.addView(lim)
            row.addView(texts, LinearLayout.LayoutParams(0, -2, 1f))
            val sw = Switch(this).apply { isChecked = r.allowed }
            sw.setOnCheckedChangeListener { _, on ->
                val all = p.rules()
                all[a.pkg] = AppRule(on, all[a.pkg]?.limitMin ?: 0)
                p.saveRules(all)
                p.queueChange(a.pkg, on, null)
                GuardService.syncNow(this)
                ui.post { build() }
            }
            row.addView(sw)
            c.addView(row)
        }
    }

    private fun askLimit(a: AppInfo, r: AppRule) {
        val input = Ui.numberInput(this, "Minutos por dia").apply { setText(r.limitMin.toString()) }
        AlertDialog.Builder(this)
            .setTitle("Limite diário — ${a.label}")
            .setView(Ui.padded(this, input))
            .setPositiveButton("Salvar") { _, _ ->
                val m = input.text.toString().toIntOrNull()?.coerceIn(0, 1440) ?: 0
                val all = p.rules()
                all[a.pkg] = AppRule(all[a.pkg]?.allowed ?: true, m)
                p.saveRules(all)
                p.queueChange(a.pkg, null, m)
                GuardService.syncNow(this)
                build()
            }
            .setNegativeButton("Cancelar", null)
            .show()
    }

    private fun appearanceCard() {
        val c = section("Aparência da tela inicial")
        c.addView(Ui.text(this, "Toque num tema para aplicar no fundo da tela da criança.", 12f, Ui.MUTED))
        val sel = p.theme
        val holder = android.widget.LinearLayout(this).apply { orientation = android.widget.LinearLayout.VERTICAL }
        var rowView: android.widget.LinearLayout = holder
        var count = 0
        for (t in Themes.all) {
            if (count % 4 == 0) {
                rowView = android.widget.LinearLayout(this).apply { orientation = android.widget.LinearLayout.HORIZONTAL }
                holder.addView(rowView, Ui.lp(this, 8))
            }
            val swatch = android.widget.TextView(this).apply {
                text = if (t.id == sel) "✓" else ""
                gravity = Gravity.CENTER
                setTextColor(android.graphics.Color.WHITE)
                textSize = 20f
                background = Themes.background(t.id).apply { cornerRadius = Ui.dp(this@ParentActivity, 12).toFloat() }
                setOnClickListener { p.theme = t.id; GuardService.applyNow(this@ParentActivity); build() }
            }
            val lp = android.widget.LinearLayout.LayoutParams(0, Ui.dp(this, 54), 1f)
            lp.rightMargin = Ui.dp(this, 6)
            rowView.addView(swatch, lp)
            count++
        }
        c.addView(holder)
        c.addView(Ui.text(this, "Tema atual: " + (Themes.all.firstOrNull { it.id == sel }?.label ?: "Padrão"), 12f, Ui.MUTED), Ui.lp(this, 8))
    }

    private fun securityCard() {
        val c = section("Segurança")
        c.addView(switchRow("Entrar com digital", "Cadastre só a digital do responsável no aparelho", p.biometricEnabled) {
            p.biometricEnabled = it
        })
        if (p.paired) {
            c.addView(Ui.text(this, "O PIN é definido no painel web (aba Ajustes do aparelho).", 13f, Ui.MUTED), Ui.lp(this, 12))
        } else {
            c.addView(Ui.button(this, "Trocar PIN", filled = false) {
                Auth.createPin(this, cancelable = true) { Ui.toast(this, "PIN alterado") }
            }, Ui.lp(this, 12))
        }
    }

    private fun exitCard() {
        list.addView(Ui.button(this, "Encerrar modo responsável") {
            p.parentUntil = 0
            applyThen { finish() }
        }, Ui.lp(this, 24))

        list.addView(Ui.button(this, "Desativar Guardião neste aparelho", filled = false) {
            confirm("Isso remove TODOS os bloqueios e o modo Device Owner. Depois você pode desinstalar o app normalmente. Continuar?") {
                val ok = Enforcer.releaseAll(this)
                Ui.toast(this, if (ok) "Bloqueios removidos. Agora é possível desinstalar." else "Não era Device Owner; só desinstale o app.")
                build()
            }
        }, Ui.lp(this, 10))
        list.addView(Ui.text(this, "Guardião v${Sync.APP_VERSION} · I9COMPUTECH", 11f, Ui.MUTED).apply { gravity = Gravity.CENTER }, Ui.lp(this, 16))
    }

    // ================= Utilitários =================
    private fun switchRow(title: String, sub: String, checked: Boolean, onChange: (Boolean) -> Unit): View {
        val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER_VERTICAL }
        val texts = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
        texts.addView(Ui.text(this, title, 15f, Ui.TEXT, true))
        texts.addView(Ui.text(this, sub, 12f, Ui.MUTED))
        row.addView(texts, LinearLayout.LayoutParams(0, -2, 1f))
        row.addView(Switch(this).apply {
            isChecked = checked
            setOnCheckedChangeListener { _, on -> onChange(on) }
        })
        return row
    }

    private fun openSettings(i: Intent) {
        applyThen {
            try { startActivity(i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)) }
            catch (e: Exception) { startActivity(Intent(Settings.ACTION_SETTINGS).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)) }
        }
    }

    private fun launch(pkg: String) {
        applyThen { if (!Apps.launch(this, pkg)) Ui.toast(this, "App não encontrado") }
    }

    private fun confirm(msg: String, onYes: () -> Unit) {
        AlertDialog.Builder(this).setMessage(msg)
            .setPositiveButton("Sim") { _, _ -> onYes() }
            .setNegativeButton("Cancelar", null).show()
    }

    private fun ownerHelp() {
        AlertDialog.Builder(this)
            .setTitle("Ativar Device Owner")
            .setMessage(
                "1. Restaure o aparelho de fábrica e NÃO adicione conta Google no início.\n" +
                    "2. Instale o Guardião e ligue a Depuração USB.\n" +
                    "3. No computador, rode:\n\nadb shell dpm set-device-owner com.i9computech.guardiao/.AdminReceiver\n\n" +
                    "4. Depois adicione a conta Google normalmente.\n\nO passo a passo completo está no LEIA-ME."
            )
            .setPositiveButton("OK", null)
            .show()
    }

    private fun dp(v: Int) = Ui.dp(this, v)
}
