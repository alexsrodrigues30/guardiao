package com.i9computech.guardiao

import android.content.Context
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationManager
import android.os.Handler
import android.os.Looper

/** Localização via LocationManager do sistema (sem depender do Google Play Services). */
object Locator {
    fun hasPermission(ctx: Context): Boolean =
        ctx.checkSelfPermission(android.Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED ||
            ctx.checkSelfPermission(android.Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED

    /** Com Device Owner, concede a permissão de localização sozinho. */
    fun ensurePermission(ctx: Context) {
        if (!Enforcer.isOwner(ctx)) return
        try {
            val dpm = Enforcer.dpm(ctx); val adm = Enforcer.admin(ctx)
            for (perm in arrayOf(android.Manifest.permission.ACCESS_FINE_LOCATION,
                android.Manifest.permission.ACCESS_BACKGROUND_LOCATION)) {
                dpm.setPermissionGrantState(adm, ctx.packageName, perm,
                    android.app.admin.DevicePolicyManager.PERMISSION_GRANT_STATE_GRANTED)
            }
            // mantém a localização do aparelho ligada
            dpm.setLocationEnabled(adm, true)
        } catch (_: Exception) {
        }
    }

    fun lastKnown(ctx: Context): Location? {
        if (!hasPermission(ctx)) return null
        val lm = ctx.getSystemService(LocationManager::class.java) ?: return null
        var best: Location? = null
        try {
            for (prov in lm.getProviders(true)) {
                val l = try { lm.getLastKnownLocation(prov) } catch (e: SecurityException) { null } ?: continue
                if (best == null || l.time > best!!.time) best = l
            }
        } catch (_: Exception) {
        }
        return best
    }

    /** Pede uma posição nova (fresca) e chama onResult quando chegar, ou devolve a última conhecida. */
    fun requestFresh(ctx: Context, onResult: (Location?) -> Unit) {
        if (!hasPermission(ctx)) { onResult(null); return }
        val lm = ctx.getSystemService(LocationManager::class.java) ?: run { onResult(null); return }
        val main = Handler(Looper.getMainLooper())
        var done = false
        val finish = { loc: Location? -> if (!done) { done = true; onResult(loc ?: lastKnown(ctx)) } }
        try {
            val provider = when {
                lm.isProviderEnabled(LocationManager.GPS_PROVIDER) -> LocationManager.GPS_PROVIDER
                lm.isProviderEnabled(LocationManager.NETWORK_PROVIDER) -> LocationManager.NETWORK_PROVIDER
                else -> null
            }
            if (provider == null) { finish(null); return }
            lm.requestSingleUpdateCompat(provider) { loc -> finish(loc) }
            main.postDelayed({ finish(null) }, 25_000) // timeout: usa a última conhecida
        } catch (e: Exception) {
            finish(null)
        }
    }

    private fun LocationManager.requestSingleUpdateCompat(provider: String, cb: (Location) -> Unit) {
        val listener = object : android.location.LocationListener {
            override fun onLocationChanged(location: Location) {
                try { removeUpdates(this) } catch (_: Exception) {}
                cb(location)
            }
            override fun onProviderDisabled(provider: String) {}
            override fun onProviderEnabled(provider: String) {}
            @Deprecated("Deprecated in Java")
            override fun onStatusChanged(provider: String?, status: Int, extras: android.os.Bundle?) {}
        }
        requestLocationUpdates(provider, 0L, 0f, listener, Looper.getMainLooper())
    }

    /** Coleta e guarda a posição para enviar no próximo sync. */
    fun collect(ctx: Context, fresh: Boolean = false, after: (() -> Unit)? = null) {
        ensurePermission(ctx)
        val save: (Location?) -> Unit = { loc ->
            if (loc != null) Prefs(ctx).saveLocation(loc.latitude, loc.longitude, loc.accuracy.toInt(), System.currentTimeMillis())
            after?.invoke()
            Unit
        }
        if (fresh) requestFresh(ctx, save) else save(lastKnown(ctx))
    }
}
