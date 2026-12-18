package com.i9computech.guardiao

import android.app.admin.DevicePolicyManager
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.os.Build
import android.os.UserManager
import android.provider.Settings

/** Decide o que fica bloqueado e aplica no aparelho (via Device Owner, quando disponível). */
object Enforcer {

    class State(
        val blocked: Set<String>,        // apps que não podem abrir agora
        val timeUp: Set<String>,         // bloqueados porque acabou o tempo do dia
        val remainingSec: Map<String, Int>, // apps com limite: segundos restantes
        val usage: Usage.Result,
        val reason: String = "",         // "", "locked", "schedule", "daily"
    )

    @Volatile var last: State? = null

    fun dpm(ctx: Context): DevicePolicyManager = ctx.getSystemService(DevicePolicyManager::class.java)!!
    fun admin(ctx: Context) = ComponentName(ctx, AdminReceiver::class.java)
    fun isOwner(ctx: Context): Boolean = try { dpm(ctx).isDeviceOwnerApp(ctx.packageName) } catch (e: Exception) { false }

    private fun baseRestrictions(): List<String> {
        val l = mutableListOf(
            UserManager.DISALLOW_INSTALL_UNKNOWN_SOURCES,
            UserManager.DISALLOW_UNINSTALL_APPS,
            UserManager.DISALLOW_APPS_CONTROL,
            UserManager.DISALLOW_FACTORY_RESET,
            UserManager.DISALLOW_ADD_USER,
            UserManager.DISALLOW_SAFE_BOOT,
            UserManager.DISALLOW_DEBUGGING_FEATURES,
        )
        if (Build.VERSION.SDK_INT >= 29) l.add("no_install_unknown_sources_globally")
        return l
    }

    /** Pacotes que nunca devem ser suspensos (teclado, discador, o próprio app). */
    fun protectedPackages(ctx: Context): Set<String> {
        val s = HashSet(Apps.essentials(ctx))
        try {
            Settings.Secure.getString(ctx.contentResolver, Settings.Secure.DEFAULT_INPUT_METHOD)
                ?.substringBefore('/')?.let { s.add(it) }
        } catch (_: Exception) {
        }
        return s
    }

    /** Calcula o estado atual (o que bloquear, tempo restante). */
    fun evaluate(ctx: Context, p: Prefs, pkgs: Collection<String>, usage: Usage.Result): State {
        val rules = p.rules()
        val extra = p.extra()
        val prot = protectedPackages(ctx)
        val parent = p.parentActive
        val blocked = HashSet<String>()
        val timeUp = HashSet<String>()
        val remaining = HashMap<String, Int>()

        // Bloqueios gerais (valem para todos os apps de uma vez)
        val totalUsed = usage.seconds.values.sum()
        val dailyTotal = p.dailyLimitMin
        val dailyUp = dailyTotal > 0 && totalUsed >= dailyTotal * 60
        val inWindow = p.inBlockWindow()
        val reason = when {
            parent -> ""
            p.locked -> "locked"
            inWindow -> "schedule"
            dailyUp -> "daily"
            else -> ""
        }

        for (pkg in pkgs) {
            if (pkg in prot || parent) continue
            if (p.locked || inWindow || dailyUp) { blocked.add(pkg); if (dailyUp && !inWindow && !p.locked) timeUp.add(pkg); continue }
            val rule = rules[pkg]
            if (pkg == Apps.PLAY_STORE && p.installOpen) continue
            if (rule == null || !rule.allowed) { blocked.add(pkg); continue }
            if (rule.limitMin > 0) {
                val total = (rule.limitMin + (extra[pkg] ?: 0)) * 60
                val used = usage.seconds[pkg] ?: 0
                if (used >= total) { blocked.add(pkg); timeUp.add(pkg) }
                else remaining[pkg] = total - used
            }
        }
        return State(blocked, timeUp, remaining, usage, reason)
    }

    /** Ciclo completo: detecta apps novos, calcula uso, decide e aplica. */
    @Synchronized
    fun runCycle(ctx: Context): State {
        val p = Prefs(ctx)
        val pkgs = Apps.launchable(ctx, withIcons = false).map { it.pkg }

        // Apps novos: se instalados durante a janela de instalação liberada, já ficam liberados.
        val known = p.knownPackages
        if (known.isEmpty()) {
            p.knownPackages = pkgs.toSet()
        } else {
            val fresh = pkgs.filter { it !in known }
            if (fresh.isNotEmpty()) {
                val rules = p.rules()
                val iu = p.installUntil
                for (pkg in fresh) {
                    val t = Apps.installTimeSec(ctx, pkg)
                    val inWindow = iu > 0 && t >= iu - 3 * 3600 && t <= iu + 600
                    if (inWindow && rules[pkg]?.allowed != true) {
                        rules[pkg] = AppRule(true, rules[pkg]?.limitMin ?: 0)
                        p.queueChange(pkg, true, null)
                    }
                }
                p.saveRules(rules)
                p.knownPackages = known + fresh
            }
        }

        val usage = if (Usage.hasPermission(ctx)) Usage.compute(ctx) else Usage.Result(emptyMap(), null)
        val st = evaluate(ctx, p, pkgs, usage)
        last = st
        if (isOwner(ctx)) applyOwner(ctx, p, pkgs, st)
        applyNetworkFilter(ctx, p)
        applySafeSearch(ctx, p, pkgs)
        return st
    }

    private var lastSafe: Boolean? = null

    /** Modo seguro de busca: configuração gerenciada do Chrome (e navegadores Chromium). */
    fun applySafeSearch(ctx: Context, p: Prefs, pkgs: Collection<String>) {
        if (!isOwner(ctx)) return
        if (lastSafe == p.safeSearch) return
        lastSafe = p.safeSearch
        val dpm = dpm(ctx); val adm = admin(ctx)
        val browsers = listOf("com.android.chrome", "com.chrome.beta", "com.chrome.dev", "com.brave.browser", "com.microsoft.emmx")
        for (b in browsers) {
            if (b !in pkgs) continue
            try {
                val bundle = android.os.Bundle()
                if (p.safeSearch) {
                    bundle.putBoolean("ForceGoogleSafeSearch", true)
                    bundle.putInt("ForceYouTubeRestrict", 2)      // 2 = restrito estrito
                    bundle.putInt("IncognitoModeAvailability", 1)  // 1 = anônimo desativado
                    bundle.putInt("SafeBrowsingProtectionLevel", 1)
                    bundle.putInt("DefaultSearchProviderEnabled", 1)
                }
                dpm.setApplicationRestrictions(adm, b, bundle) // bundle vazio = limpa
            } catch (_: Exception) {
            }
        }
    }

    /** Filtro de sites: DNS seguro via Device Owner + VPN local para a lista de domínios. */
    fun applyNetworkFilter(ctx: Context, p: Prefs) {
        // DNS seguro do sistema (bloqueia conteúdo adulto em qualquer rede)
        if (isOwner(ctx) && Build.VERSION.SDK_INT >= 29) {
            try {
                val dpm = dpm(ctx); val adm = admin(ctx)
                if (p.filterOn && p.safeDns.isNotEmpty()) {
                    if (dpm.getGlobalPrivateDnsMode(adm) != DevicePolicyManager.PRIVATE_DNS_MODE_PROVIDER_HOSTNAME ||
                        true) dpm.setGlobalPrivateDnsModeSpecifiedHost(adm, p.safeDns)
                } else {
                    // só desliga se tivermos sido nós a ligar (evita mexer sem necessidade)
                    if (dpm.getGlobalPrivateDnsMode(adm) == DevicePolicyManager.PRIVATE_DNS_MODE_PROVIDER_HOSTNAME)
                        dpm.setGlobalPrivateDnsModeOpportunistic(adm)
                }
            } catch (_: Exception) {
            }
        }
        // VPN local de filtro por domínio: DESATIVADA (quebrava todo o DNS).
        // O bloqueio de sites passa a ser feito por DNS filtrante (travado pelo Device Owner),
        // que é confiável e vale para todos os apps. Garante que qualquer VPN antiga seja desligada.
        try { GuardVpn.stop(ctx) } catch (_: Exception) {}
    }

    private fun applyOwner(ctx: Context, p: Prefs, pkgs: List<String>, st: State) {
        val dpm = dpm(ctx)
        val adm = admin(ctx)
        try {
            ensureBase(ctx)
            // Restrições: retiradas enquanto o responsável está com o modo liberado
            for (r in baseRestrictions()) {
                try {
                    if (p.parentActive) dpm.clearUserRestriction(adm, r) else dpm.addUserRestriction(adm, r)
                } catch (_: Exception) {
                }
            }
            val toSuspend = ArrayList<String>()
            val toRelease = ArrayList<String>()
            for (pkg in pkgs) {
                val isSusp = try { dpm.isPackageSuspended(adm, pkg) } catch (e: Exception) { false }
                val want = pkg in st.blocked
                if (want && !isSusp) toSuspend.add(pkg)
                if (!want && isSusp) toRelease.add(pkg)
            }
            if (toSuspend.isNotEmpty()) dpm.setPackagesSuspended(adm, toSuspend.toTypedArray(), true)
            if (toRelease.isNotEmpty()) dpm.setPackagesSuspended(adm, toRelease.toTypedArray(), false)
        } catch (_: Exception) {
        }
    }

    private var baseDone = false

    /** Configuração fixa do Device Owner: Guardião como tela inicial obrigatória, não desinstalável. */
    fun ensureBase(ctx: Context) {
        if (baseDone || !isOwner(ctx)) return
        val dpm = dpm(ctx)
        val adm = admin(ctx)
        try {
            val f = IntentFilter(Intent.ACTION_MAIN).apply {
                addCategory(Intent.CATEGORY_HOME)
                addCategory(Intent.CATEGORY_DEFAULT)
            }
            dpm.addPersistentPreferredActivity(adm, f, ComponentName(ctx, MainActivity::class.java))
            dpm.setUninstallBlocked(adm, ctx.packageName, true)
            // concede as permissões que o app usa, sem precisar incomodar a criança
            val grants = mutableListOf("android.permission.CALL_PHONE",
                "android.permission.ACCESS_FINE_LOCATION", "android.permission.ACCESS_COARSE_LOCATION")
            if (Build.VERSION.SDK_INT >= 33) grants.add("android.permission.POST_NOTIFICATIONS")
            for (perm in grants) try {
                dpm.setPermissionGrantState(adm, ctx.packageName, perm, DevicePolicyManager.PERMISSION_GRANT_STATE_GRANTED)
            } catch (_: Exception) {}
            baseDone = true
        } catch (_: Exception) {
        }
    }

    /** Remove todos os bloqueios e deixa de ser Device Owner (para desinstalar o Guardião). */
    fun releaseAll(ctx: Context): Boolean {
        if (!isOwner(ctx)) return false
        val dpm = dpm(ctx)
        val adm = admin(ctx)
        return try {
            val pkgs = Apps.launchable(ctx, withIcons = false).map { it.pkg }.toTypedArray()
            dpm.setPackagesSuspended(adm, pkgs, false)
            for (r in baseRestrictions()) try { dpm.clearUserRestriction(adm, r) } catch (_: Exception) {}
            dpm.clearPackagePersistentPreferredActivities(adm, ctx.packageName)
            dpm.setUninstallBlocked(adm, ctx.packageName, false)
            if (Build.VERSION.SDK_INT >= 29) try { dpm.setGlobalPrivateDnsModeOpportunistic(adm) } catch (_: Exception) {}
            GuardVpn.stop(ctx)
            @Suppress("DEPRECATION")
            dpm.clearDeviceOwnerApp(ctx.packageName)
            baseDone = false
            true
        } catch (e: Exception) {
            false
        }
    }
}
