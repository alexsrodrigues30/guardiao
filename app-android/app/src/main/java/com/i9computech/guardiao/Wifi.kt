package com.i9computech.guardiao

import android.content.Context
import android.net.wifi.WifiManager

/** Lê o nome (SSID) da rede Wi-Fi conectada, para os locais por Wi-Fi. */
object Wifi {
    fun ssid(ctx: Context): String {
        return try {
            val wm = ctx.applicationContext.getSystemService(Context.WIFI_SERVICE) as? WifiManager ?: return ""
            @Suppress("DEPRECATION")
            val info = wm.connectionInfo ?: return ""
            var s = info.ssid ?: return ""
            // vem entre aspas; remove
            if (s.startsWith("\"") && s.endsWith("\"") && s.length >= 2) s = s.substring(1, s.length - 1)
            if (s == "<unknown ssid>" || s == "0x" || s.isBlank()) "" else s
        } catch (e: Exception) {
            ""
        }
    }
}
