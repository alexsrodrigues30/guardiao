package com.i9computech.guardiao

import android.content.Context
import android.content.pm.PackageInstaller
import android.os.Build
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest

/** Instala e desinstala apps silenciosamente usando o PackageInstaller (precisa de Device Owner). */
object Installer {

    fun installFromPanel(ctx: Context, pl: JSONObject): Pair<Boolean, String> {
        if (!Enforcer.isOwner(ctx)) return false to "precisa de Device Owner"
        val p = Prefs(ctx)
        val apkId = pl.optInt("apk_id")
        val wantSha = pl.optString("sha256").lowercase()
        val label = pl.optString("label", "App")
        val pkg = pl.optString("package")
        val autoAllow = pl.optBoolean("auto_allow", true)
        if (apkId <= 0 || p.serverUrl.isEmpty()) return false to "dados inválidos"

        // 1) Baixa o APK do painel (autenticado pelo token do aparelho)
        val tmp = java.io.File(ctx.cacheDir, "dl_$apkId.apk")
        val sha = try {
            download("${p.serverUrl}api/apk.php?id=$apkId", p.token, tmp)
        } catch (e: Exception) {
            return false to "download falhou: ${e.message}"
        }
        if (wantSha.isNotEmpty() && sha != wantSha) {
            tmp.delete()
            return false to "arquivo corrompido (SHA diferente)"
        }

        // 2) Instala via PackageInstaller
        return try {
            val pi = ctx.packageManager.packageInstaller
            val params = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL)
            if (pkg.isNotEmpty()) params.setAppPackageName(pkg)
            if (Build.VERSION.SDK_INT >= 31) params.setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED)
            val sessionId = pi.createSession(params)
            val session = pi.openSession(sessionId)
            tmp.inputStream().use { input ->
                session.openWrite("apk", 0, tmp.length()).use { out ->
                    input.copyTo(out); session.fsync(out)
                }
            }
            // registra que, ao concluir, o app deve ficar liberado
            if (autoAllow && pkg.isNotEmpty()) {
                val rules = p.rules(); rules[pkg] = AppRule(true, rules[pkg]?.limitMin ?: 0); p.saveRules(rules)
                p.queueChange(pkg, true, null)
                p.knownPackages = p.knownPackages + pkg
            }
            val intent = android.content.Intent(ctx, InstallResultReceiver::class.java).setAction("GUARDIAO_INSTALL")
            val flags = if (Build.VERSION.SDK_INT >= 31) android.app.PendingIntent.FLAG_MUTABLE else 0
            val pending = android.app.PendingIntent.getBroadcast(ctx, sessionId, intent, flags)
            session.commit(pending.intentSender)
            session.close()
            tmp.delete()
            true to "instalando $label"
        } catch (e: Exception) {
            tmp.delete()
            false to "falha ao instalar: ${e.message}"
        }
    }

    fun uninstall(ctx: Context, pkg: String): Pair<Boolean, String> {
        if (!Enforcer.isOwner(ctx)) return false to "precisa de Device Owner"
        return try {
            // libera a suspensão antes, senão falha
            try { Enforcer.dpm(ctx).setPackagesSuspended(Enforcer.admin(ctx), arrayOf(pkg), false) } catch (_: Exception) {}
            val pi = ctx.packageManager.packageInstaller
            val intent = android.content.Intent(ctx, InstallResultReceiver::class.java).setAction("GUARDIAO_UNINSTALL")
            val flags = if (Build.VERSION.SDK_INT >= 31) android.app.PendingIntent.FLAG_MUTABLE else 0
            val pending = android.app.PendingIntent.getBroadcast(ctx, pkg.hashCode(), intent, flags)
            pi.uninstall(pkg, pending.intentSender)
            // remove das regras
            val rules = p(ctx).rules(); rules.remove(pkg); p(ctx).saveRules(rules)
            true to "desinstalando"
        } catch (e: Exception) {
            false to "falha: ${e.message}"
        }
    }

    private fun p(ctx: Context) = Prefs(ctx)

    private fun download(urlStr: String, token: String, dest: java.io.File): String {
        val c = URL(urlStr).openConnection() as HttpURLConnection
        c.connectTimeout = 20000; c.readTimeout = 120000
        c.setRequestProperty("X-Device-Token", token)
        try {
            if (c.responseCode !in 200..299) throw RuntimeException("HTTP ${c.responseCode}")
            val md = MessageDigest.getInstance("SHA-256")
            c.inputStream.use { input ->
                dest.outputStream().use { out ->
                    val buf = ByteArray(65536)
                    while (true) {
                        val n = input.read(buf); if (n < 0) break
                        md.update(buf, 0, n); out.write(buf, 0, n)
                    }
                }
            }
            return md.digest().joinToString("") { "%02x".format(it) }
        } finally {
            c.disconnect()
        }
    }
}
