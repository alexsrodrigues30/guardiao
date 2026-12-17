package com.i9computech.guardiao

import android.app.Activity
import android.graphics.Color
import android.graphics.drawable.GradientDrawable
import android.os.Bundle
import android.view.Gravity
import android.widget.LinearLayout
import android.widget.TextView

/** Mostra em tela cheia a mensagem que o responsável enviou pelo painel. */
class MessageActivity : Activity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val msg = intent.getStringExtra("text") ?: "Mensagem do responsável"
        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER
            setPadding(Ui.dp(this@MessageActivity, 28), 0, Ui.dp(this@MessageActivity, 28), 0)
            background = GradientDrawable(GradientDrawable.Orientation.TL_BR,
                intArrayOf(0xFF4338CA.toInt(), 0xFF1E1B4B.toInt()))
        }
        root.addView(TextView(this).apply { text = "💬"; textSize = 60f; gravity = Gravity.CENTER })
        root.addView(TextView(this).apply {
            this.text = msg; textSize = 24f; setTextColor(Color.WHITE); gravity = Gravity.CENTER
            setPadding(0, Ui.dp(this@MessageActivity, 16), 0, Ui.dp(this@MessageActivity, 36))
        })
        root.addView(Ui.button(this, "OK, entendi") { finish() }, LinearLayout.LayoutParams(Ui.dp(this, 200), -2))
        setContentView(root)
    }
}
