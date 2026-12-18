package com.i9computech.guardiao

import android.app.Notification
import android.app.NotificationManager
import android.content.Context
import android.content.Intent
import android.net.VpnService
import android.os.ParcelFileDescriptor

/**
 * Trava de internet: uma VPN local que captura TODO o tráfego e simplesmente não o repassa,
 * cortando o acesso à internet da criança. O próprio Guardião fica de fora (continua
 * sincronizando com o painel para poder receber o comando de liberar).
 * É confiável porque não decifra nem reconstrói pacote nenhum — só bloqueia.
 */
class NetBlock : VpnService() {
    private var iface: ParcelFileDescriptor? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == "stop") { stopSelf(); return START_NOT_STICKY }
        if (iface == null) start()
        return START_STICKY
    }

    private fun start() {
        try {
            val b = Builder()
            b.setSession("Guardião — internet bloqueada")
            b.addAddress("10.120.0.2", 32)
            b.addRoute("0.0.0.0", 0)                 // captura todo o IPv4
            try { b.addRoute("::", 0) } catch (_: Exception) {} // e IPv6
            try { b.addDisallowedApplication(packageName) } catch (_: Exception) {} // Guardião continua online
            b.setBlocking(true)
            iface = b.establish()
            foreground()
            // Não lemos nem escrevemos no túnel: tudo que entra é descartado = sem internet.
        } catch (e: Exception) {
            stopSelf()
        }
    }

    private fun foreground() {
        val nm = getSystemService(NotificationManager::class.java)
        nm?.createNotificationChannel(
            android.app.NotificationChannel("netblock", "Internet bloqueada", NotificationManager.IMPORTANCE_MIN))
        val n = Notification.Builder(this, "netblock")
            .setSmallIcon(android.R.drawable.ic_lock_lock)
            .setContentTitle("Internet bloqueada pelo responsável")
            .setOngoing(true).build()
        startForeground(9, n)
    }

    override fun onDestroy() {
        try { iface?.close() } catch (_: Exception) {}
        iface = null
        super.onDestroy()
    }

    companion object {
        fun needsConsent(ctx: Context): Boolean = VpnService.prepare(ctx) != null

        fun start(ctx: Context) {
            if (needsConsent(ctx)) return // sem autorização ainda; o modo responsável trata disso
            try { ctx.startService(Intent(ctx, NetBlock::class.java)) } catch (_: Exception) {}
        }

        fun stop(ctx: Context) {
            try { ctx.startService(Intent(ctx, NetBlock::class.java).setAction("stop")) } catch (_: Exception) {}
        }
    }
}
