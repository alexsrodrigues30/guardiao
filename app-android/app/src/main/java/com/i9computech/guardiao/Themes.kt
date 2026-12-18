package com.i9computech.guardiao

import android.graphics.drawable.GradientDrawable

/** Temas de fundo da tela inicial da criança (todos originais, sem marcas registradas). */
object Themes {
    data class Theme(val id: String, val label: String, val colors: IntArray)

    val all = listOf(
        Theme("padrao", "Padrão", intArrayOf(0xFF4338CA.toInt(), 0xFF1E1B4B.toInt())),
        Theme("gamer", "Gamer neon", intArrayOf(0xFF0F0C29.toInt(), 0xFF302B63.toInt(), 0xFF24243E.toInt())),
        Theme("espaco", "Espaço", intArrayOf(0xFF0B1026.toInt(), 0xFF243B55.toInt())),
        Theme("oceano", "Oceano", intArrayOf(0xFF2193B0.toInt(), 0xFF6DD5ED.toInt())),
        Theme("sunset", "Pôr do sol", intArrayOf(0xFFFF512F.toInt(), 0xFFDD2476.toInt())),
        Theme("floresta", "Floresta", intArrayOf(0xFF134E5E.toInt(), 0xFF71B280.toInt())),
        Theme("heroi", "Super-herói", intArrayOf(0xFF16222A.toInt(), 0xFF3A6073.toInt())),
        Theme("rosa", "Doce", intArrayOf(0xFFEC008C.toInt(), 0xFFFC6767.toInt())),
    )

    fun background(id: String?): GradientDrawable {
        val t = all.firstOrNull { it.id == id } ?: all[0]
        return GradientDrawable(GradientDrawable.Orientation.TL_BR, t.colors)
    }
}
