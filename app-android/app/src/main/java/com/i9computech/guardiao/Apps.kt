package com.i9computech.guardiao

import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.drawable.Drawable
import android.telecom.TelecomManager

class AppInfo(val pkg: String, val label: String, val icon: Drawable?)

object Apps {
    const val PLAY_STORE = "com.android.vending"

    /** Todos os apps que aparecem na gaveta de apps (têm ícone), exceto o próprio Guardião. */
    fun launchable(ctx: Context, withIcons: Boolean = true): List<AppInfo> {
        val pm = ctx.packageManager
        val i = Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_LAUNCHER)
        val list = pm.queryIntentActivities(i, PackageManager.MATCH_ALL)
        val seen = HashSet<String>()
        val out = ArrayList<AppInfo>()
        for (ri in list) {
            val p = ri.activityInfo.packageName
            if (p == ctx.packageName || !seen.add(p)) continue
            val label = try {
                pm.getApplicationLabel(pm.getApplicationInfo(p, 0)).toString()
            } catch (e: Exception) {
                ri.loadLabel(pm).toString()
            }
            out.add(AppInfo(p, label, if (withIcons) safeIcon(ctx, p) else null))
        }
        out.sortBy { it.label.lowercase() }
        return out
    }

    fun safeIcon(ctx: Context, pkg: String): Drawable? = try {
        ctx.packageManager.getApplicationIcon(pkg)
    } catch (e: Exception) {
        null
    }

    fun label(ctx: Context, pkg: String): String = try {
        val pm = ctx.packageManager
        pm.getApplicationLabel(pm.getApplicationInfo(pkg, 0)).toString()
    } catch (e: Exception) {
        pkg
    }

    /** Apps que nunca são bloqueados (telefone de emergência, o próprio Guardião). */
    fun essentials(ctx: Context): Set<String> {
        val s = HashSet<String>()
        s.add(ctx.packageName)
        try {
            val tm = ctx.getSystemService(TelecomManager::class.java)
            tm?.defaultDialerPackage?.let { s.add(it) }
        } catch (_: Exception) {
        }
        return s
    }

    /** Categoria do app (Android 8+): 0=jogo,1=áudio,2=vídeo,3=imagem,4=social,5=notícias,6=mapas,7=produtividade,-1=indefinido. */
    fun category(ctx: Context, pkg: String): Int = try {
        if (android.os.Build.VERSION.SDK_INT >= 26)
            ctx.packageManager.getApplicationInfo(pkg, 0).category
        else -1
    } catch (e: Exception) {
        -1
    }

    fun installTimeSec(ctx: Context, pkg: String): Long = try {
        ctx.packageManager.getPackageInfo(pkg, 0).firstInstallTime / 1000
    } catch (e: Exception) {
        0
    }

    fun launch(ctx: Context, pkg: String): Boolean {
        val i = ctx.packageManager.getLaunchIntentForPackage(pkg) ?: return false
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_RESET_TASK_IF_NEEDED)
        return try {
            ctx.startActivity(i); true
        } catch (e: Exception) {
            false
        }
    }
}
