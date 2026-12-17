package com.i9computech.guardiao

import android.accessibilityservice.AccessibilityService
import android.app.admin.DeviceAdminReceiver
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.provider.Settings
import android.view.accessibility.AccessibilityEvent
import android.widget.Toast

class AdminReceiver : DeviceAdminReceiver() {
    override fun onEnabled(context: Context, intent: Intent) {
        Enforcer.ensureBase(context)
        GuardService.start(context)
    }
}

class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        GuardService.start(context)
    }
}

/**
 * Reforço de bloqueio: se um app bloqueado aparecer na tela (ex.: aparelho sem Device Owner,
 * ou o tempo acabou com o app aberto), volta para a tela inicial do Guardião.
 */
class GuardAccessibility : AccessibilityService() {
    private var lastKick = 0L

    override fun onAccessibilityEvent(e: AccessibilityEvent?) {
        if (e == null || e.eventType != AccessibilityEvent.TYPE_WINDOW_STATE_CHANGED) return
        val pkg = e.packageName?.toString() ?: return
        if (pkg == packageName || pkg == "com.android.systemui" || pkg == "android") return
        val st = Enforcer.last ?: return
        if (pkg in st.blocked) {
            val now = System.currentTimeMillis()
            if (now - lastKick < 1500) return
            lastKick = now
            performGlobalAction(GLOBAL_ACTION_HOME)
            val msg = if (pkg in st.timeUp) "Acabou o tempo de hoje deste app" else "App não liberado"
            Toast.makeText(this, msg, Toast.LENGTH_SHORT).show()
        }
    }

    override fun onInterrupt() {}

    companion object {
        fun isEnabled(ctx: Context): Boolean {
            val s = Settings.Secure.getString(ctx.contentResolver, Settings.Secure.ENABLED_ACCESSIBILITY_SERVICES) ?: return false
            return s.contains(ctx.packageName + "/")
        }
    }
}
