package com.i9computech.guardiao

import android.app.AppOpsManager
import android.app.usage.UsageEvents
import android.app.usage.UsageStatsManager
import android.content.Context
import android.os.Build
import android.os.Process
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Date
import java.util.Locale

/** Calcula o tempo de uso de cada app no dia, a partir dos eventos do sistema. */
object Usage {
    fun today(): String = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())

    fun startOfDay(): Long {
        val c = Calendar.getInstance()
        c.set(Calendar.HOUR_OF_DAY, 0); c.set(Calendar.MINUTE, 0)
        c.set(Calendar.SECOND, 0); c.set(Calendar.MILLISECOND, 0)
        return c.timeInMillis
    }

    fun hasPermission(ctx: Context): Boolean {
        val ops = ctx.getSystemService(AppOpsManager::class.java) ?: return false
        val mode = if (Build.VERSION.SDK_INT >= 29)
            ops.unsafeCheckOpNoThrow(AppOpsManager.OPSTR_GET_USAGE_STATS, Process.myUid(), ctx.packageName)
        else
            @Suppress("DEPRECATION")
            ops.checkOpNoThrow(AppOpsManager.OPSTR_GET_USAGE_STATS, Process.myUid(), ctx.packageName)
        return mode == AppOpsManager.MODE_ALLOWED
    }

    class Result(val seconds: Map<String, Int>, val foreground: String?)

    /** Segundos de uso por pacote desde a meia-noite + app que está aberto agora. */
    fun compute(ctx: Context): Result {
        val usm = ctx.getSystemService(UsageStatsManager::class.java) ?: return Result(emptyMap(), null)
        val start = startOfDay()
        val now = System.currentTimeMillis()
        val totals = HashMap<String, Long>()
        val running = HashMap<String, Long>() // pacote -> instante em que entrou em primeiro plano
        val ev = UsageEvents.Event()
        var lastFg: String? = null

        val events = try { usm.queryEvents(start, now) } catch (e: Exception) { null } ?: return Result(emptyMap(), null)
        while (events.hasNextEvent()) {
            events.getNextEvent(ev)
            val p = ev.packageName ?: continue
            @Suppress("DEPRECATION")
            when (ev.eventType) {
                UsageEvents.Event.MOVE_TO_FOREGROUND -> {
                    // só um app fica em primeiro plano por vez: fecha os outros que ficaram abertos
                    val it = running.entries.iterator()
                    while (it.hasNext()) {
                        val e = it.next()
                        if (e.key != p) { totals[e.key] = (totals[e.key] ?: 0L) + (ev.timeStamp - e.value); it.remove() }
                    }
                    if (!running.containsKey(p)) running[p] = ev.timeStamp
                    lastFg = p
                }
                UsageEvents.Event.MOVE_TO_BACKGROUND -> {
                    val s = running.remove(p) // sem evento de abertura correspondente, NÃO conta (evita somar horas)
                    if (s != null) totals[p] = (totals[p] ?: 0L) + (ev.timeStamp - s)
                    if (lastFg == p) lastFg = null
                }
                16 /* SCREEN_NON_INTERACTIVE: tela apagou */ -> {
                    for ((rp, s) in running) totals[rp] = (totals[rp] ?: 0L) + (ev.timeStamp - s)
                    running.clear()
                    lastFg = null
                }
            }
        }
        // fecha o que ainda estiver aberto agora (normalmente só o app atual)
        for ((rp, s) in running) totals[rp] = (totals[rp] ?: 0L) + (now - s)

        val maxSec = ((now - start) / 1000).toInt().coerceAtLeast(0)
        val out = HashMap<String, Int>()
        for ((p, ms) in totals) {
            if (p == ctx.packageName) continue
            val sec = (ms / 1000).toInt()
            if (sec > 0) out[p] = sec.coerceAtMost(maxSec) // nunca mais que o tempo decorrido do dia
        }
        return Result(out, lastFg)
    }
}
