package com.i9computech.guardiao

import android.app.Activity
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Color
import android.graphics.drawable.GradientDrawable
import android.net.Uri
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView

/** Tela de contatos da criança: ligar com um toque e, se permitido, WhatsApp. */
class ContactsActivity : Activity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.statusBarColor = 0xFF1E1B4B.toInt()
        val root = ScrollView(this).apply {
            background = Themes.background(Prefs(this@ContactsActivity).theme)
            setPadding(dp(16), dp(28), dp(16), dp(16))
            setOnApplyWindowInsetsListener { v, insets ->
                val top = if (android.os.Build.VERSION.SDK_INT >= 30)
                    insets.getInsets(android.view.WindowInsets.Type.systemBars() or android.view.WindowInsets.Type.displayCutout()).top
                else @Suppress("DEPRECATION") insets.systemWindowInsetTop
                v.setPadding(dp(16), top + dp(12), dp(16), dp(16))
                insets
            }
        }
        val col = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
        root.addView(col)
        setContentView(root)

        col.addView(TextView(this).apply {
            text = "📞  Quem você quer chamar?"; textSize = 22f; setTextColor(Color.WHITE)
            setPadding(0, 0, 0, dp(16))
        })

        val arr = Prefs(this).contacts()
        if (arr.length() == 0) {
            col.addView(TextView(this).apply {
                text = "Nenhum contato cadastrado ainda.\nPeça para o responsável adicionar."
                setTextColor(0xCCFFFFFF.toInt()); textSize = 16f; gravity = Gravity.CENTER
                setPadding(0, dp(40), 0, 0)
            })
        }
        val waInstalled = isInstalled("com.whatsapp") || isInstalled("com.whatsapp.w4b")
        val waAllowed = Prefs(this).rules()["com.whatsapp"]?.allowed == true ||
            Prefs(this).rules()["com.whatsapp.w4b"]?.allowed == true || Prefs(this).parentActive

        for (i in 0 until arr.length()) {
            val c = arr.getJSONObject(i)
            val name = c.optString("name"); val phone = c.optString("phone"); val wa = c.optInt("wa", 1) == 1
            col.addView(contactCard(name, phone, wa && waInstalled && waAllowed))
        }

        col.addView(backButton())
    }

    private fun contactCard(name: String, phone: String, showWa: Boolean): View {
        val card = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            background = GradientDrawable().apply { setColor(0x1AFFFFFF); cornerRadius = dp(16).toFloat() }
            setPadding(dp(16), dp(14), dp(16), dp(14))
        }
        (card.layoutParams ?: LinearLayout.LayoutParams(-1, -2)).let {}
        card.addView(TextView(this).apply { text = name; textSize = 20f; setTextColor(Color.WHITE) })
        card.addView(TextView(this).apply { text = phone; textSize = 14f; setTextColor(0x99FFFFFF.toInt()) })
        val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(10), 0, 0) }
        row.addView(bigBtn("📞  Ligar", 0xFF16A34A.toInt()) { call(phone) },
            LinearLayout.LayoutParams(0, -2, 1f).apply { rightMargin = dp(6) })
        if (showWa) row.addView(bigBtn("💬  WhatsApp", 0xFF25D366.toInt()) { whatsapp(phone) },
            LinearLayout.LayoutParams(0, -2, 1f).apply { leftMargin = dp(6) })
        card.addView(row)
        val lp = LinearLayout.LayoutParams(-1, -2).apply { bottomMargin = dp(12) }
        card.layoutParams = lp
        return card
    }

    private fun bigBtn(label: String, color: Int, onClick: () -> Unit): TextView = TextView(this).apply {
        text = label; textSize = 17f; setTextColor(Color.WHITE); gravity = Gravity.CENTER
        background = GradientDrawable().apply { setColor(color); cornerRadius = dp(12).toFloat() }
        setPadding(dp(10), dp(14), dp(10), dp(14))
        setOnClickListener { onClick() }
    }

    private fun backButton(): View = TextView(this).apply {
        text = "‹ Voltar"; textSize = 16f; setTextColor(Color.WHITE); gravity = Gravity.CENTER
        setPadding(dp(10), dp(16), dp(10), dp(16))
        setOnClickListener { finish() }
    }

    private fun call(phone: String) {
        // Liga direto (ACTION_CALL) para funcionar mesmo com o app de telefone bloqueado;
        // se faltar permissão, cai no discador.
        val uri = Uri.parse("tel:" + phone.replace(" ", ""))
        val direct = Intent(Intent.ACTION_CALL, uri)
        try {
            if (checkSelfPermission(android.Manifest.permission.CALL_PHONE) == PackageManager.PERMISSION_GRANTED) {
                startActivity(direct); return
            }
        } catch (_: Exception) {
        }
        try { startActivity(Intent(Intent.ACTION_DIAL, uri)) } catch (e: Exception) { Ui.toast(this, "Não foi possível ligar") }
    }

    private fun whatsapp(phone: String) {
        val num = phone.replace(Regex("[^0-9]"), "")
        try {
            startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/$num")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
        } catch (e: Exception) {
            Ui.toast(this, "WhatsApp indisponível")
        }
    }

    private fun isInstalled(pkg: String): Boolean = try {
        packageManager.getPackageInfo(pkg, 0); true
    } catch (e: Exception) { false }

    private fun dp(v: Int) = Ui.dp(this, v)
}
