package com.i9computech.guardiao

import android.app.Activity
import android.app.AlertDialog
import android.content.Context
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.os.Build
import android.os.CancellationSignal
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast

object Ui {
    const val PRIMARY = 0xFF4F46E5.toInt()
    const val PRIMARY_LIGHT = 0xFFEEF0FF.toInt()
    const val TEXT = 0xFF1D2033.toInt()
    const val MUTED = 0xFF6B7090.toInt()
    const val OK = 0xFF16A34A.toInt()
    const val ERR = 0xFFDC2626.toInt()

    fun dp(ctx: Context, v: Int): Int = (v * ctx.resources.displayMetrics.density).toInt()

    fun rounded(color: Int, radiusPx: Float): GradientDrawable =
        GradientDrawable().apply { setColor(color); cornerRadius = radiusPx }

    fun text(ctx: Context, s: CharSequence, size: Float = 15f, color: Int = TEXT, bold: Boolean = false): TextView =
        TextView(ctx).apply {
            text = s; textSize = size; setTextColor(color)
            if (bold) typeface = Typeface.DEFAULT_BOLD
        }

    fun button(ctx: Context, s: String, filled: Boolean = true, onClick: () -> Unit): Button =
        Button(ctx).apply {
            text = s
            isAllCaps = false
            textSize = 15f
            setTextColor(if (filled) Color.WHITE else PRIMARY)
            background = rounded(if (filled) PRIMARY else PRIMARY_LIGHT, dp(ctx, 12).toFloat())
            stateListAnimator = null
            setPadding(dp(ctx, 16), dp(ctx, 10), dp(ctx, 16), dp(ctx, 10))
            setOnClickListener { onClick() }
        }

    fun lp(ctx: Context, top: Int = 8): LinearLayout.LayoutParams =
        LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT)
            .apply { topMargin = dp(ctx, top) }

    fun card(ctx: Context): LinearLayout = LinearLayout(ctx).apply {
        orientation = LinearLayout.VERTICAL
        background = rounded(Color.WHITE, dp(ctx, 14).toFloat())
        val pd = dp(ctx, 14)
        setPadding(pd, pd, pd, pd)
        elevation = dp(ctx, 1).toFloat()
    }

    fun numberInput(ctx: Context, hint: String, password: Boolean = false): EditText = EditText(ctx).apply {
        this.hint = hint
        inputType = InputType.TYPE_CLASS_NUMBER or (if (password) InputType.TYPE_NUMBER_VARIATION_PASSWORD else 0)
        gravity = Gravity.CENTER
        textSize = 22f
    }

    fun padded(ctx: Context, v: View): View = LinearLayout(ctx).apply {
        val pd = dp(ctx, 20)
        setPadding(pd, dp(ctx, 8), pd, 0)
        addView(v, LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT))
    }

    fun toast(ctx: Context, s: String) = Toast.makeText(ctx, s, Toast.LENGTH_LONG).show()

    fun fmtMin(sec: Int): String {
        val m = (sec + 59) / 60
        return if (m < 60) "$m min" else "${m / 60}h${"%02d".format(m % 60)}"
    }
}

/** Autenticação do responsável: digital/biometria ou PIN. */
object Auth {
    fun ask(act: Activity, onOk: () -> Unit) {
        val p = Prefs(act)
        if (!p.hasPin) { onOk(); return }
        if (p.biometricEnabled && Build.VERSION.SDK_INT >= 29 && canBio(act)) biometric(act, onOk)
        else pin(act, onOk)
    }

    private fun canBio(act: Activity): Boolean = try {
        if (Build.VERSION.SDK_INT >= 30) {
            val bm = act.getSystemService(android.hardware.biometrics.BiometricManager::class.java)
            bm?.canAuthenticate(android.hardware.biometrics.BiometricManager.Authenticators.BIOMETRIC_WEAK) ==
                android.hardware.biometrics.BiometricManager.BIOMETRIC_SUCCESS
        } else if (Build.VERSION.SDK_INT >= 29) {
            val bm = act.getSystemService(android.hardware.biometrics.BiometricManager::class.java)
            @Suppress("DEPRECATION")
            bm?.canAuthenticate() == android.hardware.biometrics.BiometricManager.BIOMETRIC_SUCCESS
        } else false
    } catch (e: Exception) {
        false
    }

    private fun biometric(act: Activity, onOk: () -> Unit) {
        if (Build.VERSION.SDK_INT < 29) { pin(act, onOk); return }
        val exec = act.mainExecutor
        val prompt = android.hardware.biometrics.BiometricPrompt.Builder(act)
            .setTitle("Modo responsável")
            .setSubtitle("Use a digital do responsável")
            .setNegativeButton("Usar PIN", exec) { _, _ -> pin(act, onOk) }
            .build()
        prompt.authenticate(CancellationSignal(), exec,
            object : android.hardware.biometrics.BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: android.hardware.biometrics.BiometricPrompt.AuthenticationResult?) {
                    Prefs(act).failedPins = 0
                    onOk()
                }

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence?) {
                    if (errorCode != android.hardware.biometrics.BiometricPrompt.BIOMETRIC_ERROR_USER_CANCELED &&
                        errorCode != android.hardware.biometrics.BiometricPrompt.BIOMETRIC_ERROR_CANCELED &&
                        errorCode != 13 /* botão "Usar PIN" */
                    ) pin(act, onOk)
                }
            })
    }

    fun pin(act: Activity, onOk: () -> Unit) {
        val p = Prefs(act)
        val wait = p.pinBlockedUntil - System.currentTimeMillis()
        if (wait > 0) {
            Ui.toast(act, "Muitas tentativas. Aguarde ${(wait / 1000) + 1} s.")
            return
        }
        val input = Ui.numberInput(act, "PIN", password = true)
        AlertDialog.Builder(act)
            .setTitle("PIN do responsável")
            .setView(Ui.padded(act, input))
            .setPositiveButton("Entrar") { _, _ ->
                if (p.checkPin(input.text.toString().trim())) {
                    p.failedPins = 0
                    onOk()
                } else {
                    val f = p.failedPins + 1
                    p.failedPins = f
                    if (f >= 5) p.pinBlockedUntil = System.currentTimeMillis() + 60_000L * (f - 4)
                    Ui.toast(act, "PIN incorreto")
                }
            }
            .setNegativeButton("Cancelar", null)
            .show()
        input.requestFocus()
    }

    /** Cria/troca o PIN local (pede duas vezes). */
    fun createPin(act: Activity, cancelable: Boolean, onDone: () -> Unit) {
        val a = Ui.numberInput(act, "Novo PIN (4 a 8 números)", password = true)
        val b = Ui.numberInput(act, "Repita o PIN", password = true)
        val box = LinearLayout(act).apply {
            orientation = LinearLayout.VERTICAL
            addView(a); addView(b)
        }
        val d = AlertDialog.Builder(act)
            .setTitle("Criar PIN do responsável")
            .setMessage("Esse PIN libera o modo responsável no aparelho.")
            .setView(Ui.padded(act, box))
            .setCancelable(cancelable)
            .setPositiveButton("Salvar", null)
            .apply { if (cancelable) setNegativeButton("Cancelar", null) }
            .create()
        d.setOnShowListener {
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val x = a.text.toString().trim()
                if (!Regex("^\\d{4,8}$").matches(x)) { a.error = "Use de 4 a 8 números"; return@setOnClickListener }
                if (x != b.text.toString().trim()) { b.error = "Os PINs não conferem"; return@setOnClickListener }
                Prefs(act).setLocalPin(x)
                d.dismiss()
                onDone()
            }
        }
        d.show()
    }
}
