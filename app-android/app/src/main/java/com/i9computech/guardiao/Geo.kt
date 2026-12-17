package com.i9computech.guardiao

import android.content.Context
import org.json.JSONArray
import org.json.JSONObject

/** Zonas (geofences): detecta entrada/saída e gera eventos para o painel. */
object Geo {

    /** Distância aproximada em metros entre dois pontos (Haversine). */
    private fun meters(lat1: Double, lng1: Double, lat2: Double, lng2: Double): Double {
        val r = 6371000.0
        val dLat = Math.toRadians(lat2 - lat1)
        val dLng = Math.toRadians(lng2 - lng1)
        val a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(Math.toRadians(lat1)) * Math.cos(Math.toRadians(lat2)) *
            Math.sin(dLng / 2) * Math.sin(dLng / 2)
        return r * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))
    }

    /** Compara posição e rede Wi-Fi atuais com as zonas e enfileira eventos de entrada/saída. */
    fun check(ctx: Context) {
        val p = Prefs(ctx)
        val fences = p.geofences()
        if (fences.length() == 0) return
        val loc = p.lastLocation()
        val lat = loc?.optDouble("lat") ?: 0.0
        val lng = loc?.optDouble("lng") ?: 0.0
        val hasGps = !(lat == 0.0 && lng == 0.0)
        val ssidNow = Wifi.ssid(ctx)

        val inside = p.geofenceInside().toMutableSet()
        for (i in 0 until fences.length()) {
            val g = fences.getJSONObject(i)
            val gid = g.optInt("id")
            val wasInside = inside.contains(gid)
            val fenceSsid = g.optString("ssid", "")

            // Decide se está dentro: por Wi-Fi (se a zona tem rede) e/ou por GPS.
            var nowInside: Boolean? = null
            if (fenceSsid.isNotEmpty()) {
                if (ssidNow.isNotEmpty()) nowInside = ssidNow.equals(fenceSsid, ignoreCase = true)
                // sem Wi-Fi no momento: não decide pelo SSID (deixa o GPS decidir, se houver)
            }
            if (nowInside == null && hasGps && g.has("lat") && !g.isNull("lat")) {
                val dist = meters(lat, lng, g.optDouble("lat"), g.optDouble("lng"))
                val r = g.optInt("r", 150)
                nowInside = if (wasInside) dist <= r + 30 else dist <= r
            }
            if (nowInside == null) continue // sem dados para decidir agora

            if (nowInside && !wasInside) {
                inside.add(gid)
                if (g.optInt("ne", 1) == 1) p.queueEvent("enter", gid, g.optString("label"), lat, lng)
            } else if (!nowInside && wasInside) {
                inside.remove(gid)
                if (g.optInt("nx", 1) == 1) p.queueEvent("exit", gid, g.optString("label"), lat, lng)
            }
        }
        p.saveGeofenceInside(inside)
    }
}
