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
        Theme("padrao", "Padrão (liso)", intArrayOf(0xFF4338CA.toInt(), 0xFF1E1B4B.toInt())),
        Theme("espaco", "Espaço", intArrayOf(0xFF1A1446.toInt(), 0xFF3B2A7A.toInt())),
        Theme("dinossauros", "Dinossauros", intArrayOf(0xFF2E7D32.toInt(), 0xFF8BC34A.toInt())),
        Theme("reino", "Reino Encantado", intArrayOf(0xFFEC4899.toInt(), 0xFFA78BFA.toInt())),
        Theme("corrida", "Corrida", intArrayOf(0xFFEF4444.toInt(), 0xFFF59E0B.toInt())),
        Theme("mar", "Fundo do Mar", intArrayOf(0xFF0277BD.toInt(), 0xFF4FC3F7.toInt())),
        Theme("floresta", "Floresta Mágica", intArrayOf(0xFF1B5E20.toInt(), 0xFF66BB6A.toInt())),
        Theme("robos", "Robôs", intArrayOf(0xFF1565C0.toInt(), 0xFF26C6DA.toInt())),
        Theme("gamer", "Gamer", intArrayOf(0xFF4A148C.toInt(), 0xFFAB47BC.toInt())),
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
