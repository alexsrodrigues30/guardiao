package com.i9computech.guardiao

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.Handler
import android.os.HandlerThread
import android.os.IBinder

/** Serviço permanente: aplica as regras a cada 20 s e sincroniza com o painel. */
class GuardService : Service() {
    private lateinit var thread: HandlerThread
    private lateinit var h: Handler
    private var lastSync = 0L
    private val warned = HashSet<String>()
    private var warnedDay = ""

    private val pkgReceiver = object : BroadcastReceiver() {
        override fun onReceive(c: Context, i: Intent) { h.post { cycle(false) } }
    }

    private val loop = object : Runnable {
        override fun run() {
            cycle(true)
            h.postDelayed(this, 20_000)
        }
    }

    override fun onCreate() {
        super.onCreate()
        startAsForeground()
        thread = HandlerThread("guard").also { it.start() }
        h = Handler(thread.looper)
        val f = IntentFilter().apply {
            addAction(Intent.ACTION_PACKAGE_ADDED)
            addAction(Intent.ACTION_PACKAGE_REPLACED)
            addDataScheme("package")
        }
        if (Build.VERSION.SDK_INT >= 33) registerReceiver(pkgReceiver, f, Context.RECEIVER_EXPORTED)
        else registerReceiver(pkgReceiver, f)
        h.post(loop)
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.getBooleanExtra("sync_now", false) == true) h.post { lastSync = 0; cycle(true) }
        else if (intent?.getBooleanExtra("apply_now", false) == true) h.post { cycle(false) }
        return START_STICKY
    }

    override fun onDestroy() {
        try { unregisterReceiver(pkgReceiver) } catch (_: Exception) {}
        h.removeCallbacksAndMessages(null)
        thread.quitSafely()
        super.onDestroy()
    }

    override fun onBind(intent: Intent?): IBinder? = null

    private var lastLoc = 0L

    private fun cycle(allowSync: Boolean) {
        val st = try { Enforcer.runCycle(this) } catch (e: Exception) { null }
        val p = Prefs(this)
        if (st != null) warnLimit(st)
        // Coleta de localização no intervalo configurado
        val iv = p.locationInterval
        if (iv > 0 && p.paired && System.currentTimeMillis() - lastLoc > iv * 60_000L) {
            lastLoc = System.currentTimeMillis()
            try { Locator.collect(this, fresh = false) { Geo.check(this) } } catch (_: Exception) {}
        }
        try { Geo.check(this) } catch (_: Exception) {}
        try { checkHealth(p) } catch (_: Exception) {}
        if (allowSync && p.paired && System.currentTimeMillis() - lastSync > 60_000) {
            lastSync = System.currentTimeMillis()
            Sync.run(this)
        }
    }

    /** Alertas de bateria baixa e de proteção removida (enviados ao painel). */
    private fun checkHealth(p: Prefs) {
        if (!p.paired) return
        // Bateria
        try {
            val bm = getSystemService(android.os.BatteryManager::class.java)
            val lvl = bm?.getIntProperty(android.os.BatteryManager.BATTERY_PROPERTY_CAPACITY) ?: -1
            if (lvl in 0..15 && !p.batteryLowSent) {
                p.batteryLowSent = true
                p.queueEvent("battery_low", null, "$lvl%", 0.0, 0.0)
                GuardService.syncNow(this)
            } else if (lvl > 30) {
                p.batteryLowSent = false
            }
        } catch (_: Exception) {
        }
        // Proteção (Device Owner / acessibilidade)
        val ownerNow = Enforcer.isOwner(this)
        val accNow = GuardAccessibility.isEnabled(this)
        if (!p.protectionInit) {
            p.lastOwnerState = ownerNow; p.lastAccState = accNow; p.protectionInit = true
            return
        }
        if (p.lastOwnerState && !ownerNow) {
            p.queueEvent("tamper", null, "Device Owner removido", 0.0, 0.0); GuardService.syncNow(this)
        }
        if (p.lastAccState && !accNow) {
            p.queueEvent("tamper", null, "acessibilidade desligada", 0.0, 0.0); GuardService.syncNow(this)
        }
        p.lastOwnerState = ownerNow; p.lastAccState = accNow
    }

    /** Avisa a criança quando faltam 5 minutos do limite do app aberto. */
    private fun warnLimit(st: Enforcer.State) {
        val day = Usage.today()
        if (day != warnedDay) { warned.clear(); warnedDay = day }
        val fg = st.usage.foreground ?: return
        val rem = st.remainingSec[fg] ?: return
        if (rem in 1..300 && warned.add(fg)) {
            val nm = getSystemService(NotificationManager::class.java) ?: return
            val n = Notification.Builder(this, CH_ALERT)
                .setSmallIcon(android.R.drawable.ic_lock_idle_alarm)
                .setContentTitle("Faltam ${(rem + 59) / 60} min")
                .setContentText("O tempo de ${Apps.label(this, fg)} de hoje está acabando.")
                .setAutoCancel(true)
                .build()
            nm.notify(fg.hashCode(), n)
        }
    }

    private fun startAsForeground() {
        val nm = getSystemService(NotificationManager::class.java)
        nm?.createNotificationChannel(NotificationChannel(CH_SVC, "Proteção ativa", NotificationManager.IMPORTANCE_MIN))
        nm?.createNotificationChannel(NotificationChannel(CH_ALERT, "Avisos de tempo", NotificationManager.IMPORTANCE_HIGH))
        val pi = PendingIntent.getActivity(
            this, 0, Intent(this, MainActivity::class.java),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT
        )
        val n = Notification.Builder(this, CH_SVC)
            .setSmallIcon(android.R.drawable.ic_lock_lock)
            .setContentTitle("Guardião ativo")
            .setContentIntent(pi)
            .setOngoing(true)
            .build()
        if (Build.VERSION.SDK_INT >= 34) startForeground(1, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE)
        else startForeground(1, n)
    }

    companion object {
        const val CH_SVC = "svc"
        const val CH_ALERT = "alert"

        fun start(ctx: Context, extra: String? = null) {
            val i = Intent(ctx, GuardService::class.java)
            if (extra != null) i.putExtra(extra, true)
            try {
                if (Build.VERSION.SDK_INT >= 26) ctx.startForegroundService(i) else ctx.startService(i)
            } catch (_: Exception) {
            }
        }

        /** Pede sincronização imediata (ex.: depois de um pedido da criança). */
        fun syncNow(ctx: Context) = start(ctx, "sync_now")

        /** Reaplica as regras imediatamente (ex.: ao entrar/sair do modo responsável). */
        fun applyNow(ctx: Context) = start(ctx, "apply_now")
    }
}
