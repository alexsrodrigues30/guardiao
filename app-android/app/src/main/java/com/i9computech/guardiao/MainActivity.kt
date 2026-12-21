package com.i9computech.guardiao

import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.graphics.Color
import android.graphics.drawable.GradientDrawable
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.BaseAdapter
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.GridView
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextClock
import android.widget.TextView
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.concurrent.Executors

/** Tela inicial da criança: mostra só os apps liberados. */
class MainActivity : Activity() {
    private class Item(val app: AppInfo, val sub: String?, val timeUp: Boolean)

    private val items = ArrayList<Item>()
    private val bg = Executors.newSingleThreadExecutor()
    private val ui = Handler(Looper.getMainLooper())
    private lateinit var grid: GridView
    private lateinit var adapter: AppsAdapter
    private lateinit var content: LinearLayout
    private lateinit var root: FrameLayout
    private lateinit var bgImage: ImageView
    private lateinit var scrim: View

    /** Aplica o tema: imagem embutida se houver, senão o gradiente de cor. */
    private fun applyTheme(id: String) {
        val res = Themes.imageRes(this, id)
        if (res != 0) {
            bgImage.setImageResource(res); bgImage.visibility = View.VISIBLE
            root.setBackgroundColor(0xFF1E1B4B.toInt())
            scrim.visibility = View.VISIBLE   // escurece topo/base pra dar contraste ao texto
        } else {
            bgImage.setImageDrawable(null); bgImage.visibility = View.GONE
            root.background = Themes.background(id)
            scrim.visibility = View.GONE
        }
    }
    private lateinit var lockView: LinearLayout
    private lateinit var banner: TextView
    private lateinit var nameView: TextView
    private lateinit var dateView: TextView
    private var resumed = false

    private val ticker = object : Runnable {
        override fun run() {
            if (resumed) { refresh(); ui.postDelayed(this, 15_000) }
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.statusBarColor = Color.TRANSPARENT
        window.navigationBarColor = Color.TRANSPARENT
        // Faz o fundo (imagem) desenhar atrás da barra de status e da barra de navegação,
        // preenchendo o topo onde fica a câmera. O conteúdo ganha a margem certa pelos insets.
        @Suppress("DEPRECATION")
        window.decorView.systemUiVisibility =
            android.view.View.SYSTEM_UI_FLAG_LAYOUT_STABLE or
            android.view.View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN or
            android.view.View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION
        // Desenha atrás da barra de status e do entalhe (notch); o conteúdo recebe a margem certa.
        if (Build.VERSION.SDK_INT >= 28) {
            window.attributes = window.attributes.apply {
                layoutInDisplayCutoutMode =
                    android.view.WindowManager.LayoutParams.LAYOUT_IN_DISPLAY_CUTOUT_MODE_SHORT_EDGES
            }
        }
        buildUi()
        GuardService.start(this)
    }

    private fun buildUi() {
        root = FrameLayout(this)
        bgImage = ImageView(this).apply { scaleType = ImageView.ScaleType.CENTER_CROP }
        root.addView(bgImage, FrameLayout.LayoutParams(-1, -1))
        // Véu escuro em degradê: mais escuro no topo (relógio) e embaixo (botões), claro no meio (arte).
        scrim = View(this).apply {
            background = GradientDrawable(GradientDrawable.Orientation.TOP_BOTTOM,
                intArrayOf(0xB3000000.toInt(), 0x40000000, 0x26000000, 0x40000000, 0xC2000000.toInt()))
        }
        root.addView(scrim, FrameLayout.LayoutParams(-1, -1))
        applyTheme(Prefs(this).theme)

        content = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(12), dp(36), dp(12), dp(12))
            // Ajusta topo/base conforme a barra de status, o entalhe (notch) e a barra de navegação.
            setOnApplyWindowInsetsListener { v, insets ->
                val top: Int; val bottom: Int
                if (Build.VERSION.SDK_INT >= 30) {
                    val bars = insets.getInsets(
                        android.view.WindowInsets.Type.systemBars() or android.view.WindowInsets.Type.displayCutout())
                    top = bars.top; bottom = bars.bottom
                } else {
                    @Suppress("DEPRECATION")
                    run { top = insets.systemWindowInsetTop; bottom = insets.systemWindowInsetBottom }
                }
                v.setPadding(dp(12), top + dp(8), dp(12), bottom + dp(10))
                insets
            }
        }
        val clock = TextClock(this).apply {
            format24Hour = "HH:mm"; format12Hour = "HH:mm"
            textSize = 44f; setTextColor(Color.WHITE); gravity = Gravity.CENTER
            setShadowLayer(8f, 0f, 2f, 0x66000000)
        }
        dateView = TextView(this).apply { textSize = 14f; setTextColor(0xDDFFFFFF.toInt()); gravity = Gravity.CENTER; setShadowLayer(6f, 0f, 1f, 0x66000000) }
        nameView = TextView(this).apply { textSize = 13f; setTextColor(0xBBFFFFFF.toInt()); gravity = Gravity.CENTER }
        banner = TextView(this).apply {
            textSize = 13f; setTextColor(Color.WHITE); gravity = Gravity.CENTER
            background = Ui.rounded(0x33FFFFFF, dp(10).toFloat())
            setPadding(dp(10), dp(6), dp(10), dp(6))
            visibility = View.GONE
        }
        content.addView(clock)
        content.addView(dateView)
        content.addView(nameView)
        content.addView(banner, LinearLayout.LayoutParams(-1, -2).apply { topMargin = dp(10) })

        adapter = AppsAdapter()
        grid = GridView(this).apply {
            numColumns = GridView.AUTO_FIT
            columnWidth = dp(84)
            verticalSpacing = dp(14)
            stretchMode = GridView.STRETCH_COLUMN_WIDTH
            this.adapter = this@MainActivity.adapter
            setOnItemClickListener { _, _, pos, _ -> onAppClick(items[pos]) }
            setPadding(0, dp(18), 0, dp(36)) // folga embaixo pra não cortar o "resta Xh" da última linha
            clipToPadding = false
        }
        content.addView(grid, LinearLayout.LayoutParams(-1, 0, 1f))

        // Barra inferior: 4 botões redondos numa linha só (não corta o conteúdo da grade).
        val bar = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER }
        bar.addView(roundBtn("🙋", "Pedir", 0xE64F46E5.toInt()) { requestDialog() }, rowItem())
        bar.addView(roundBtn("📞", "Ligar", 0xE616A34A.toInt()) { startActivity(Intent(this, ContactsActivity::class.java)) }, rowItem())
        bar.addView(roundBtn("🆘", "SOS", 0xE6DC2626.toInt()) { sosDialog() }, rowItem())
        bar.addView(roundBtn("🔒", "Responsável", 0xE6334155.toInt()) { openParent() }, rowItem())
        content.addView(bar, LinearLayout.LayoutParams(-1, -2).apply { topMargin = dp(6) })
        root.addView(content, FrameLayout.LayoutParams(-1, -1))

        lockView = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER
            setBackgroundColor(0xF01E1B4B.toInt())
            isClickable = true
            visibility = View.GONE
            addView(TextView(this@MainActivity).apply { id = 0x7f00; text = "🔒"; textSize = 64f; gravity = Gravity.CENTER })
            addView(TextView(this@MainActivity).apply {
                id = 0x7f01
                text = "Aparelho bloqueado\npelo responsável"; textSize = 22f
                setTextColor(Color.WHITE); gravity = Gravity.CENTER
                setPadding(dp(24), dp(16), dp(24), 0)
            })
            addView(pill("Responsável") { openParent() }, LinearLayout.LayoutParams(dp(200), -2).apply { topMargin = dp(32) })
        }
        root.addView(lockView, FrameLayout.LayoutParams(-1, -1))
        setContentView(root)
    }

    private fun rowItem() = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)

    /** Botão redondo com emoji + rótulo pequeno embaixo. */
    private fun roundBtn(emoji: String, label: String, circleColor: Int, onClick: () -> Unit): LinearLayout =
        LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            setOnClickListener { onClick() }
            addView(TextView(this@MainActivity).apply {
                text = emoji; textSize = 24f; gravity = Gravity.CENTER
                background = Ui.rounded(circleColor, dp(28).toFloat())
            }, LinearLayout.LayoutParams(dp(54), dp(54)))
            addView(TextView(this@MainActivity).apply {
                text = label; textSize = 11f; setTextColor(Color.WHITE); gravity = Gravity.CENTER
                maxLines = 1; setShadowLayer(4f, 0f, 1f, 0x88000000.toInt())
            }, LinearLayout.LayoutParams(-1, -2).apply { topMargin = dp(4) })
        }

    private fun pill(s: String, onClick: () -> Unit) = TextView(this).apply {
        text = s; textSize = 15f; setTextColor(Color.WHITE); gravity = Gravity.CENTER
        background = Ui.rounded(0x33FFFFFF, dp(24).toFloat())
        setPadding(dp(12), dp(12), dp(12), dp(12))
        setOnClickListener { onClick() }
    }

    override fun onResume() {
        super.onResume()
        resumed = true
        val p = Prefs(this)
        if (!p.hasPin && !p.paired) {
            // Primeira vez: configurar
            startActivity(Intent(this, ParentActivity::class.java).putExtra("setup", true))
            return
        }
        appCache = null                       // recarrega a lista de apps ao voltar (pode ter mudado)
        applyTheme(p.theme)                   // aplica o tema escolhido (imagem ou cor)
        ui.removeCallbacks(ticker)
        ui.post(ticker)
    }

    override fun onPause() {
        resumed = false
        ui.removeCallbacks(ticker)
        super.onPause()
    }

    @Deprecated("Deprecated in Java")
    override fun onBackPressed() {
        // Launcher: o botão voltar não faz nada.
    }

    @Volatile private var appCache: List<AppInfo>? = null

    /** Lista de apps com ícones, carregada só uma vez e reaproveitada (evita recarregar ícones a cada atualização). */
    private fun apps(): List<AppInfo> {
        var c = appCache
        if (c == null) { c = Apps.launchable(this); appCache = c }
        return c
    }

    private fun refresh() {
        bg.execute {
            val p = Prefs(this)
            // Usa o resultado que o serviço já calcula a cada 20s; só roda um ciclo se ainda não houver.
            val st = Enforcer.last ?: try { Enforcer.runCycle(this) } catch (e: Exception) { null }
            val rules = p.rules()
            val prot = Enforcer.protectedPackages(this)
            val list = ArrayList<Item>()
            for (a in apps()) {
                val r = rules[a.pkg]
                val visible = p.parentActive || a.pkg in prot || r?.allowed == true ||
                    (a.pkg == Apps.PLAY_STORE && p.installOpen)
                if (!visible) continue
                val timeUp = st?.timeUp?.contains(a.pkg) == true && !p.parentActive
                val rem = st?.remainingSec?.get(a.pkg)
                val sub = when {
                    timeUp -> "tempo esgotado"
                    rem != null -> "resta ${Ui.fmtMin(rem)}"
                    else -> null
                }
                list.add(Item(a, sub, timeUp))
            }
            val bannerTxt = when {
                p.parentActive -> "Modo responsável ativo — todos os apps liberados"
                p.installOpen -> "Play Store liberada até " + SimpleDateFormat("HH:mm", Locale.US).format(Date(p.installUntil * 1000))
                !p.locked && p.activeBlockEnd() == null && list.isEmpty() -> "Nenhum app liberado ainda. Toque em 🔒 Responsável e ligue os apps."
                else -> null
            }
            // Motivo do bloqueio da tela inteira: responsável, horário, ou nada
            val blockEnd = if (p.parentActive) null else p.activeBlockEnd()
            val lockInfo: Pair<String, String>? = when {
                p.locked && !p.parentActive -> "🔒" to "Aparelho bloqueado\npelo responsável"
                blockEnd != null -> "😴" to "Hora de descanso\nLiberado às %02d:%02d".format(blockEnd / 60, blockEnd % 60)
                else -> null
            }
            ui.post {
                items.clear(); items.addAll(list); adapter.notifyDataSetChanged()
                lockView.visibility = if (lockInfo != null) View.VISIBLE else View.GONE
                if (lockInfo != null) {
                    (lockView.findViewById<TextView>(0x7f00)).text = lockInfo.first
                    (lockView.findViewById<TextView>(0x7f01)).text = lockInfo.second
                }
                banner.text = bannerTxt ?: ""
                banner.visibility = if (bannerTxt != null) View.VISIBLE else View.GONE
                nameView.text = p.deviceName
                dateView.text = SimpleDateFormat("EEEE, d 'de' MMMM", Locale("pt", "BR")).format(Date())
                    .replaceFirstChar { it.uppercase() }
            }
        }
    }

    private fun onAppClick(it: Item) {
        if (it.timeUp) {
            AlertDialog.Builder(this)
                .setTitle("Acabou o tempo de ${it.app.label} hoje")
                .setMessage("Quer pedir mais tempo para o responsável?")
                .setPositiveButton("Pedir mais tempo") { _, _ ->
                    Prefs(this).addRequest("time", it.app.pkg, it.app.label, "")
                    GuardService.syncNow(this)
                    Ui.toast(this, "Pedido enviado!")
                }
                .setNegativeButton("Agora não", null)
                .show()
            return
        }
        if (!Apps.launch(this, it.app.pkg)) Ui.toast(this, "Não foi possível abrir")
    }

    private fun sosDialog() {
        AlertDialog.Builder(this)
            .setTitle("Enviar SOS?")
            .setMessage("O responsável recebe um aviso na hora, com a sua localização.")
            .setPositiveButton("Enviar SOS") { _, _ ->
                val p = Prefs(this)
                // envia já com a última localização; e tenta uma posição nova
                val l = Locator.lastKnown(this)
                p.queueEvent("sos", null, "SOS", l?.latitude ?: 0.0, l?.longitude ?: 0.0)
                GuardService.syncNow(this)
                // pega uma posição fresca e manda de novo (atualiza o mapa do responsável)
                Locator.collect(this, fresh = true) { GuardService.syncNow(this) }
                Ui.toast(this, "SOS enviado! Logo o responsável vê onde você está.")
            }
            .setNegativeButton("Cancelar", null)
            .show()
    }

    private fun openParent() {
        Auth.ask(this) {
            Prefs(this).parentUntil = System.currentTimeMillis() + 10 * 60_000L
            startActivity(Intent(this, ParentActivity::class.java))
        }
    }

    // ---------- Pedidos da criança ----------
    private fun requestDialog() {
        val opts = arrayOf("Liberar um app que já está no aparelho", "Instalar um app novo", "Ver meus pedidos")
        AlertDialog.Builder(this)
            .setTitle("O que você quer pedir?")
            .setItems(opts) { _, w ->
                when (w) {
                    0 -> pickHiddenApp()
                    1 -> askInstall()
                    2 -> showRequests()
                }
            }
            .show()
    }

    private fun pickHiddenApp() {
        val rules = Prefs(this).rules()
        val prot = Enforcer.protectedPackages(this)
        val hidden = Apps.launchable(this, withIcons = false)
            .filter { rules[it.pkg]?.allowed != true && it.pkg !in prot && it.pkg != Apps.PLAY_STORE }
        if (hidden.isEmpty()) { Ui.toast(this, "Não há outros apps no aparelho."); return }
        AlertDialog.Builder(this)
            .setTitle("Qual app?")
            .setItems(hidden.map { it.label }.toTypedArray()) { _, w ->
                val a = hidden[w]
                Prefs(this).addRequest("unlock", a.pkg, a.label, "")
                GuardService.syncNow(this)
                Ui.toast(this, "Pedido enviado para o responsável!")
            }
            .show()
    }

    private fun askInstall() {
        val name = EditText(this).apply { hint = "Nome do app ou jogo"; inputType = InputType.TYPE_CLASS_TEXT }
        val note = EditText(this).apply { hint = "Por que você quer? (opcional)"; inputType = InputType.TYPE_CLASS_TEXT }
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; addView(name); addView(note) }
        AlertDialog.Builder(this)
            .setTitle("Pedir para instalar")
            .setView(Ui.padded(this, box))
            .setPositiveButton("Enviar") { _, _ ->
                val n = name.text.toString().trim()
                if (n.isEmpty()) return@setPositiveButton
                Prefs(this).addRequest("install", null, n, note.text.toString().trim())
                GuardService.syncNow(this)
                Ui.toast(this, "Pedido enviado para o responsável!")
            }
            .setNegativeButton("Cancelar", null)
            .show()
    }

    private fun showRequests() {
        val arr = Prefs(this).requests()
        if (arr.length() == 0) { Ui.toast(this, "Você ainda não fez pedidos."); return }
        val names = mapOf("unlock" to "Liberar", "install" to "Instalar", "time" to "Mais tempo")
        val st = mapOf("pending" to "⏳ aguardando", "approved" to "✅ aprovado", "denied" to "❌ recusado")
        val lines = (arr.length() - 1 downTo 0).map {
            val o = arr.getJSONObject(it)
            "${names[o.optString("type")]}: ${o.optString("l")}\n${st[o.optString("status")] ?: ""}"
        }
        AlertDialog.Builder(this)
            .setTitle("Meus pedidos")
            .setItems(lines.toTypedArray(), null)
            .setPositiveButton("OK", null)
            .show()
    }

    private fun dp(v: Int) = Ui.dp(this, v)

    private inner class AppsAdapter : BaseAdapter() {
        override fun getCount() = items.size
        override fun getItem(position: Int): Any = items[position]
        override fun getItemId(position: Int) = position.toLong()

        override fun getView(position: Int, convertView: View?, parent: ViewGroup?): View {
            val it = items[position]
            val v = (convertView as? LinearLayout) ?: LinearLayout(this@MainActivity).apply {
                orientation = LinearLayout.VERTICAL
                gravity = Gravity.CENTER_HORIZONTAL
                addView(ImageView(context), LinearLayout.LayoutParams(dp(56), dp(56)))
                addView(TextView(context).apply {
                    setTextColor(Color.WHITE); textSize = 12f; gravity = Gravity.CENTER
                    maxLines = 2; setShadowLayer(4f, 0f, 1f, 0x88000000.toInt())
                }, LinearLayout.LayoutParams(-1, -2).apply { topMargin = dp(4) })
                addView(TextView(context).apply { textSize = 10f; gravity = Gravity.CENTER })
            }
            (v.getChildAt(0) as ImageView).apply {
                setImageDrawable(it.app.icon)
                alpha = if (it.timeUp) 0.35f else 1f
            }
            (v.getChildAt(1) as TextView).text = it.app.label
            (v.getChildAt(2) as TextView).apply {
                text = it.sub ?: ""
                setTextColor(if (it.timeUp) 0xFFFCA5A5.toInt() else 0xFFFDE68A.toInt())
                visibility = if (it.sub != null) View.VISIBLE else View.GONE
            }
            return v
        }
    }
}
