package com.i9computech.guardiao

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageInstaller

/** Recebe o resultado da instalação/desinstalação silenciosa. */
class InstallResultReceiver : BroadcastReceiver() {
    override fun onReceive(ctx: Context, intent: Intent) {
        val status = intent.getIntExtra(PackageInstaller.EXTRA_STATUS, -999)
        if (status == PackageInstaller.STATUS_PENDING_USER_ACTION) {
            // Sem Device Owner o sistema pede confirmação; abrimos a tela de confirmação.
            val confirm = if (android.os.Build.VERSION.SDK_INT >= 33)
                intent.getParcelableExtra(Intent.EXTRA_INTENT, Intent::class.java)
            else @Suppress("DEPRECATION") intent.getParcelableExtra(Intent.EXTRA_INTENT)
            confirm?.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            try { if (confirm != null) ctx.startActivity(confirm) } catch (_: Exception) {}
            return
        }
        // Atualiza as regras e força uma sincronização para refletir no painel
        GuardService.applyNow(ctx)
        GuardService.syncNow(ctx)
    }
}
