package com.i9computech.guardiao

import android.content.Context
import android.graphics.drawable.GradientDrawable

/**
 * Temas de fundo da tela inicial (todos originais, sem marcas registradas).
 * Cada tema pode ter uma IMAGEM embutida no app (res/drawable-nodpi/bg_<id>.webp).
 * Se a imagem existir, ela é usada; senão, cai no gradiente de cor.
 *
 * Para ADICIONAR um tema novo:
 *   1) coloque a arte em app/src/main/res/drawable-nodpi/bg_<id>.webp
 *      (retrato, 1080 x 2340 px, .webp/.png/.jpg) — fica embutida, sem internet.
 *   2) adicione uma linha na lista "all" abaixo com o mesmo <id>.
 */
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
        Theme("doce", "Doce", intArrayOf(0xFFEC008C.toInt(), 0xFFFC6767.toInt())),
    )

    /** Gradiente de cor do tema (usado como fundo quando não há imagem). */
    fun background(id: String?): GradientDrawable {
        val t = all.firstOrNull { it.id == id } ?: all[0]
        return GradientDrawable(GradientDrawable.Orientation.TL_BR, t.colors)
    }

    /** Id do recurso de imagem do tema (bg_<id>), ou 0 se não houver arte embutida. */
    fun imageRes(ctx: Context, id: String?): Int {
        if (id == null) return 0
        return try {
            ctx.resources.getIdentifier("bg_$id", "drawable", ctx.packageName)
        } catch (e: Exception) {
            0
        }
    }
}
