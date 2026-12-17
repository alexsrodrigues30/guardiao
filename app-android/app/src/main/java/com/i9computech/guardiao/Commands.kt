package com.i9computech.guardiao

import android.app.admin.DevicePolicyManager
import android.content.Context
import android.content.Intent
import android.media.AudioManager
import android.media.MediaPlayer
import android.media.RingtoneManager
import android.os.Build
import android.os.Handler
import android.os.Looper
import org.json.JSONObject

/** Executa os comandos remotos recebidos do painel. */
object Commands {

    /** Processa a lista de comandos vinda do sync. Roda fora da thread principal. */
    fun handle(ctx: Context, cmds: List<Pair<Int, Pair<String, JSONObject>>>) {
        val p = Prefs(ctx)
        for ((id, tp) in cmds) {
            if (p.commandDone(id)) continue
            val (type, payload) = tp
            try {
                val (ok, msg) = exec(ctx, type, payload)
                p.queueCommandResult(id, ok, msg)
            } catch (e: Exception) {
                p.queueCommandResult(id, false, e.message ?: "erro")
            }
        }
    }

    private fun exec(ctx: Context, type: String, pl: JSONObject): Pair<Boolean, String> = when (type) {
        "locate" -> {
            Locator.collect(ctx, fresh = true) { GuardService.syncNow(ctx) }
            true to "localizando"
        }
        "ring" -> { ring(ctx, pl.optInt("seconds", 30)); true to "tocando" }
        "message" -> {
            val txt = pl.optString("text")
            Handler(Looper.getMainLooper()).post {
                val i = Intent(ctx, MessageActivity::class.java)
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP)
                    .putExtra("text", txt)
                ctx.startActivity(i)
            }
            true to "exibida"
        }
        "lock_screen" -> {
            if (Enforcer.isOwner(ctx)) { Enforcer.dpm(ctx).lockNow(); true to "tela travada" }
            else false to "precisa de Device Owner"
        }
        "reboot" -> {
            if (Enforcer.isOwner(ctx) && Build.VERSION.SDK_INT >= 24) {
                try { Enforcer.dpm(ctx).reboot(Enforcer.admin(ctx)); true to "reiniciando" }
                catch (e: Exception) { false to "não foi possível reiniciar agora" }
            } else false to "precisa de Device Owner"
        }
        "wipe" -> {
            if (Enforcer.isOwner(ctx)) { Enforcer.dpm(ctx).wipeData(0); true to "apagando" }
            else false to "precisa de Device Owner"
        }
        "install" -> Installer.installFromPanel(ctx, pl)
        "uninstall" -> {
            val pkg = pl.optString("package")
            if (pkg.isEmpty()) false to "sem pacote"
            else Installer.uninstall(ctx, pkg)
        }
        else -> false to "comando desconhecido"
    }

    private fun ring(ctx: Context, seconds: Int) {
        Handler(Looper.getMainLooper()).post {
            try {
                val am = ctx.getSystemService(AudioManager::class.java)
                val prev = am.getStreamVolume(AudioManager.STREAM_ALARM)
                am.setStreamVolume(AudioManager.STREAM_ALARM, am.getStreamMaxVolume(AudioManager.STREAM_ALARM), 0)
                val uri = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM)
                    ?: RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE)
                val mp = MediaPlayer()
                mp.setAudioStreamType(AudioManager.STREAM_ALARM)
                mp.setDataSource(ctx, uri)
                mp.isLooping = true
                mp.setOnPreparedListener { it.start() }
                mp.prepareAsync()
                Handler(Looper.getMainLooper()).postDelayed({
                    try { mp.stop(); mp.release() } catch (_: Exception) {}
                    try { am.setStreamVolume(AudioManager.STREAM_ALARM, prev, 0) } catch (_: Exception) {}
                }, seconds.coerceIn(5, 120) * 1000L)
            } catch (_: Exception) {
            }
        }
    }
}
