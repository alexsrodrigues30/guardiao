package com.i9computech.guardiao

import android.content.Context
import android.content.SharedPreferences
import org.json.JSONArray
import org.json.JSONObject
import java.security.MessageDigest
import java.security.SecureRandom

/** Regra de um app: liberado? limite diário em minutos (0 = sem limite). */
data class AppRule(val allowed: Boolean, val limitMin: Int)

/** Armazenamento local de tudo que o app precisa (funciona mesmo sem internet). */
class Prefs(ctx: Context) {
    private val sp: SharedPreferences =
        ctx.applicationContext.getSharedPreferences("guardiao", Context.MODE_PRIVATE)

    // ---------- Conexão com o painel ----------
    var serverUrl: String
        get() = sp.getString("server", "") ?: ""
        set(v) = sp.edit().putString("server", v).apply()
    var token: String
        get() = sp.getString("token", "") ?: ""
        set(v) = sp.edit().putString("token", v).apply()
    val paired: Boolean get() = token.isNotEmpty() && serverUrl.isNotEmpty()
    var deviceName: String
        get() = sp.getString("dev_name", "") ?: ""
        set(v) = sp.edit().putString("dev_name", v).apply()
    var lastSyncOk: Long
        get() = sp.getLong("last_sync", 0)
        set(v) = sp.edit().putLong("last_sync", v).apply()
    var lastSyncError: String
        get() = sp.getString("last_err", "") ?: ""
        set(v) = sp.edit().putString("last_err", v).apply()

    // ---------- PIN ----------
    var pinSalt: String
        get() = sp.getString("pin_salt", "") ?: ""
        set(v) = sp.edit().putString("pin_salt", v).apply()
    var pinHash: String
        get() = sp.getString("pin_hash", "") ?: ""
        set(v) = sp.edit().putString("pin_hash", v).apply()
    val hasPin: Boolean get() = pinHash.isNotEmpty()

    fun setLocalPin(pin: String) {
        val b = ByteArray(8); SecureRandom().nextBytes(b)
        val salt = b.joinToString("") { "%02x".format(it) }
        pinSalt = salt
        pinHash = sha256("$salt:$pin")
    }

    fun checkPin(pin: String): Boolean = hasPin && sha256("$pinSalt:$pin") == pinHash

    var failedPins: Int
        get() = sp.getInt("pin_fail", 0)
        set(v) = sp.edit().putInt("pin_fail", v).apply()
    var pinBlockedUntil: Long
        get() = sp.getLong("pin_block", 0)
        set(v) = sp.edit().putLong("pin_block", v).apply()
    var biometricEnabled: Boolean
        get() = sp.getBoolean("bio", true)
        set(v) = sp.edit().putBoolean("bio", v).apply()
    var theme: String
        get() = sp.getString("theme", "padrao") ?: "padrao"
        set(v) = sp.edit().putString("theme", v).apply()
    /** Consentimento do responsável aceito (aviso de privacidade na 1ª configuração). */
    var consentGiven: Boolean
        get() = sp.getBoolean("consent", false)
        set(v) = sp.edit().putBoolean("consent", v).apply()

    // ---------- Modo responsável (sessão desbloqueada) ----------
    var parentUntil: Long
        get() = sp.getLong("parent_until", 0)
        set(v) = sp.edit().putLong("parent_until", v).apply()
    val parentActive: Boolean get() = System.currentTimeMillis() < parentUntil

    // ---------- Política ----------
    var locked: Boolean
        get() = sp.getBoolean("locked", false)
        set(v) = sp.edit().putBoolean("locked", v).apply()
    /** Epoch em segundos até quando a Play Store / instalação fica liberada. */
    var installUntil: Long
        get() = sp.getLong("install_until", 0)
        set(v) = sp.edit().putLong("install_until", v).apply()
    val installOpen: Boolean get() = System.currentTimeMillis() / 1000 < installUntil
    var policyVersion: Int
        get() = sp.getInt("policy_ver", 0)
        set(v) = sp.edit().putInt("policy_ver", v).apply()

    /** Limite total de tela por dia, em minutos (0 = sem limite). */
    var dailyLimitMin: Int
        get() = sp.getInt("daily_limit", 0)
        set(v) = sp.edit().putInt("daily_limit", v).apply()
    var locationInterval: Int
        get() = sp.getInt("loc_interval", 15)
        set(v) = sp.edit().putInt("loc_interval", v).apply()
    var filterOn: Boolean
        get() = sp.getBoolean("filter_on", false)
        set(v) = sp.edit().putBoolean("filter_on", v).apply()
    var safeSearch: Boolean
        get() = sp.getBoolean("safe_search", false)
        set(v) = sp.edit().putBoolean("safe_search", v).apply()
    var netBlocked: Boolean
        get() = sp.getBoolean("net_blocked", false)
        set(v) = sp.edit().putBoolean("net_blocked", v).apply()
    var safeDns: String
        get() = sp.getString("safe_dns", "") ?: ""
        set(v) = sp.edit().putString("safe_dns", v).apply()
    var blockedDomains: List<String>
        get() = (sp.getString("blocked_domains", "") ?: "").split(',').filter { it.isNotBlank() }
        set(v) = sp.edit().putString("blocked_domains", v.joinToString(",")).apply()

    /** Janelas de bloqueio: lista de [label, days, startMin, endMin]. */
    fun schedules(): List<IntArray> {
        val arr = JSONArray(sp.getString("schedules", "[]"))
        val out = ArrayList<IntArray>()
        for (i in 0 until arr.length()) {
            val o = arr.getJSONObject(i)
            // guarda dias como bitmask (bit 0 = seg ... bit 6 = dom), início e fim em minutos
            var mask = 0
            for (c in o.optString("days", "1234567")) { val d = c - '0'; if (d in 1..7) mask = mask or (1 shl (d - 1)) }
            out.add(intArrayOf(mask, o.optInt("s"), o.optInt("e")))
        }
        return out
    }

    fun saveSchedules(arr: JSONArray) = sp.edit().putString("schedules", arr.toString()).apply()

    // ---------- Zonas (geofences) ----------
    fun geofences(): JSONArray = JSONArray(sp.getString("geofences", "[]"))
    fun saveGeofences(arr: JSONArray) = sp.edit().putString("geofences", arr.toString()).apply()
    fun geofenceInside(): Set<Int> = (sp.getStringSet("geo_inside", emptySet()) ?: emptySet()).mapNotNull { it.toIntOrNull() }.toSet()
    fun saveGeofenceInside(ids: Set<Int>) = sp.edit().putStringSet("geo_inside", ids.map { it.toString() }.toSet()).apply()

    // ---------- Contatos (lista que a criança pode ligar) ----------
    fun contacts(): JSONArray = JSONArray(sp.getString("contacts", "[]"))
    fun saveContacts(arr: JSONArray) = sp.edit().putString("contacts", arr.toString()).apply()

    // ---------- Estado para alertas de bateria e violação ----------
    var batteryLowSent: Boolean
        get() = sp.getBoolean("bat_low_sent", false)
        set(v) = sp.edit().putBoolean("bat_low_sent", v).apply()
    /** Último estado conhecido de proteção, para detectar quando é desligada. */
    var lastOwnerState: Boolean
        get() = sp.getBoolean("last_owner", false)
        set(v) = sp.edit().putBoolean("last_owner", v).apply()
    var lastAccState: Boolean
        get() = sp.getBoolean("last_acc", false)
        set(v) = sp.edit().putBoolean("last_acc", v).apply()
    var protectionInit: Boolean
        get() = sp.getBoolean("prot_init", false)
        set(v) = sp.edit().putBoolean("prot_init", v).apply()

    /** True se agora está dentro de alguma janela de bloqueio. */
    fun inBlockWindow(): Boolean {
        val cal = java.util.Calendar.getInstance()
        // Calendar: domingo=1..sábado=7; converto para seg=0..dom=6
        val dow = (cal.get(java.util.Calendar.DAY_OF_WEEK) + 5) % 7
        val minsPrev = ((dow + 6) % 7)
        val nowMin = cal.get(java.util.Calendar.HOUR_OF_DAY) * 60 + cal.get(java.util.Calendar.MINUTE)
        for (s in schedules()) {
            val (mask, start, end) = Triple(s[0], s[1], s[2])
            if (start == end) continue
            if (start < end) {
                if ((mask and (1 shl dow)) != 0 && nowMin in start until end) return true
            } else {
                // atravessa a meia-noite
                if ((mask and (1 shl dow)) != 0 && nowMin >= start) return true
                if ((mask and (1 shl minsPrev)) != 0 && nowMin < end) return true
            }
        }
        return false
    }

    /** Se houver uma janela de bloqueio ativa agora, devolve o minuto do dia em que ela termina (0..1439); senão null. */
    fun activeBlockEnd(): Int? {
        val cal = java.util.Calendar.getInstance()
        val dow = (cal.get(java.util.Calendar.DAY_OF_WEEK) + 5) % 7
        val minsPrev = ((dow + 6) % 7)
        val nowMin = cal.get(java.util.Calendar.HOUR_OF_DAY) * 60 + cal.get(java.util.Calendar.MINUTE)
        for (s in schedules()) {
            val (mask, start, end) = Triple(s[0], s[1], s[2])
            if (start == end) continue
            if (start < end) {
                if ((mask and (1 shl dow)) != 0 && nowMin in start until end) return end
            } else {
                if ((mask and (1 shl dow)) != 0 && nowMin >= start) return end
                if ((mask and (1 shl minsPrev)) != 0 && nowMin < end) return end
            }
        }
        return null
    }

    fun rules(): MutableMap<String, AppRule> {
        val out = mutableMapOf<String, AppRule>()
        val o = JSONObject(sp.getString("rules", "{}") ?: "{}")
        for (k in o.keys()) {
            val r = o.getJSONObject(k)
            out[k] = AppRule(r.optInt("a") == 1, r.optInt("l"))
        }
        return out
    }

    fun saveRules(rules: Map<String, AppRule>) {
        val o = JSONObject()
        for ((k, r) in rules) o.put(k, JSONObject().put("a", if (r.allowed) 1 else 0).put("l", r.limitMin))
        sp.edit().putString("rules", o.toString()).apply()
    }

    /** Minutos extras de hoje por app (vindos do painel). */
    fun extra(): Map<String, Int> {
        val day = sp.getString("extra_day", "")
        if (day != Usage.today()) return emptyMap()
        val o = JSONObject(sp.getString("extra", "{}") ?: "{}")
        return o.keys().asSequence().associateWith { o.optInt(it) }
    }

    fun saveExtra(day: String, json: JSONObject) {
        sp.edit().putString("extra_day", day).putString("extra", json.toString()).apply()
    }

    /** Pacotes já vistos neste aparelho (para detectar apps recém-instalados). */
    var knownPackages: Set<String>
        get() = sp.getStringSet("known", emptySet()) ?: emptySet()
        set(v) = sp.edit().putStringSet("known", HashSet(v)).apply()

    // ---------- Filas para enviar ao painel ----------
    @Synchronized
    fun queueChange(pkg: String, allowed: Boolean?, limit: Int?) {
        val arr = JSONArray(sp.getString("q_changes", "[]"))
        val o = JSONObject().put("p", pkg)
        if (allowed != null) o.put("a", if (allowed) 1 else 0)
        if (limit != null) o.put("l", limit)
        arr.put(o)
        sp.edit().putString("q_changes", arr.toString()).apply()
    }

    @Synchronized
    fun queueFlag(key: String, value: Long) {
        val o = JSONObject(sp.getString("q_flags", "{}") ?: "{}")
        o.put(key, value)
        sp.edit().putString("q_flags", o.toString()).apply()
    }

    @Synchronized
    fun queueMedia(item: JSONObject) {
        val arr = JSONArray(sp.getString("q_media", "[]"))
        arr.put(item)
        // guarda no máximo 500 itens enquanto estiver sem internet
        val trimmed = if (arr.length() > 500) JSONArray().also { n ->
            for (i in arr.length() - 500 until arr.length()) n.put(arr.get(i))
        } else arr
        sp.edit().putString("q_media", trimmed.toString()).apply()
    }

    /** Pega e limpa as filas (para o envio). */
    @Synchronized
    fun takeQueues(): Triple<JSONArray, JSONObject, JSONArray> {
        val c = JSONArray(sp.getString("q_changes", "[]"))
        val f = JSONObject(sp.getString("q_flags", "{}") ?: "{}")
        val m = JSONArray(sp.getString("q_media", "[]"))
        sp.edit().putString("q_changes", "[]").putString("q_flags", "{}").putString("q_media", "[]").apply()
        return Triple(c, f, m)
    }

    /** Devolve itens para a fila se o envio falhar. */
    @Synchronized
    fun restoreQueues(c: JSONArray, f: JSONObject, m: JSONArray) {
        val c2 = JSONArray(sp.getString("q_changes", "[]"))
        val all = JSONArray(); for (i in 0 until c.length()) all.put(c.get(i)); for (i in 0 until c2.length()) all.put(c2.get(i))
        val f2 = JSONObject(sp.getString("q_flags", "{}") ?: "{}")
        for (k in f.keys()) if (!f2.has(k)) f2.put(k, f.get(k))
        val m2 = JSONArray(sp.getString("q_media", "[]"))
        val allM = JSONArray(); for (i in 0 until m.length()) allM.put(m.get(i)); for (i in 0 until m2.length()) allM.put(m2.get(i))
        sp.edit().putString("q_changes", all.toString()).putString("q_flags", f2.toString())
            .putString("q_media", allM.toString()).apply()
    }

    // ---------- Localização (última conhecida, enviada no próximo sync) ----------
    @Synchronized
    fun saveLocation(lat: Double, lng: Double, acc: Int, ts: Long) {
        sp.edit().putString("loc", JSONObject().put("lat", lat).put("lng", lng).put("acc", acc).put("ts", ts).toString())
            .putLong("loc_ts", ts).apply()
    }
    fun lastLocation(): JSONObject? {
        val s = sp.getString("loc", "") ?: ""
        return if (s.isEmpty()) null else JSONObject(s)
    }
    var lastLocationTs: Long
        get() = sp.getLong("loc_ts", 0)
        set(v) = sp.edit().putLong("loc_ts", v).apply()

    // ---------- Eventos (entrada/saída de zona, SOS) ----------
    @Synchronized
    fun queueEvent(type: String, gid: Int?, label: String?, lat: Double, lng: Double) {
        val arr = JSONArray(sp.getString("q_events", "[]"))
        val o = JSONObject().put("id", "e" + System.currentTimeMillis() + "_" + (gid ?: 0))
            .put("type", type).put("lat", lat).put("lng", lng).put("ts", System.currentTimeMillis() / 1000)
        if (gid != null) o.put("gid", gid)
        if (label != null) o.put("label", label)
        arr.put(o)
        sp.edit().putString("q_events", arr.toString()).apply()
    }
    @Synchronized
    fun takeEvents(): JSONArray {
        val a = JSONArray(sp.getString("q_events", "[]"))
        sp.edit().putString("q_events", "[]").apply()
        return a
    }
    @Synchronized
    fun restoreEvents(a: JSONArray) {
        val cur = JSONArray(sp.getString("q_events", "[]"))
        val all = JSONArray(); for (i in 0 until a.length()) all.put(a.get(i)); for (i in 0 until cur.length()) all.put(cur.get(i))
        sp.edit().putString("q_events", all.toString()).apply()
    }

    // ---------- Resultados de comandos a confirmar ----------
    @Synchronized
    fun queueCommandResult(id: Int, ok: Boolean, result: String) {
        val arr = JSONArray(sp.getString("q_cmdres", "[]"))
        arr.put(JSONObject().put("id", id).put("ok", ok).put("result", result.take(500)))
        sp.edit().putString("q_cmdres", arr.toString()).apply()
    }
    @Synchronized
    fun takeCommandResults(): JSONArray {
        val a = JSONArray(sp.getString("q_cmdres", "[]"))
        sp.edit().putString("q_cmdres", "[]").apply()
        return a
    }
    @Synchronized
    fun restoreCommandResults(a: JSONArray) {
        val cur = JSONArray(sp.getString("q_cmdres", "[]"))
        val all = JSONArray(); for (i in 0 until a.length()) all.put(a.get(i)); for (i in 0 until cur.length()) all.put(cur.get(i))
        sp.edit().putString("q_cmdres", all.toString()).apply()
    }
    /** IDs de comandos já executados, para não repetir. */
    fun commandDone(id: Int): Boolean {
        val set = sp.getStringSet("cmd_done", emptySet()) ?: emptySet()
        if (set.contains(id.toString())) return true
        val n = HashSet(set); n.add(id.toString())
        while (n.size > 200) n.remove(n.first())
        sp.edit().putStringSet("cmd_done", n).apply()
        return false
    }

    // ---------- Pedidos da criança ----------
    @Synchronized
    fun requests(): JSONArray = JSONArray(sp.getString("requests", "[]"))

    @Synchronized
    fun saveRequests(arr: JSONArray) {
        // mantém só os últimos 3 dias
        val limit = System.currentTimeMillis() - 3 * 86_400_000L
        val keep = JSONArray()
        for (i in 0 until arr.length()) {
            val o = arr.getJSONObject(i)
            if (o.optLong("ts") >= limit) keep.put(o)
        }
        sp.edit().putString("requests", keep.toString()).apply()
    }

    @Synchronized
    fun addRequest(type: String, pkg: String?, label: String, note: String) {
        val arr = requests()
        arr.put(
            JSONObject()
                .put("id", "r" + System.currentTimeMillis())
                .put("type", type)
                .put("p", pkg ?: JSONObject.NULL)
                .put("l", label)
                .put("note", note)
                .put("status", "pending")
                .put("ts", System.currentTimeMillis())
        )
        saveRequests(arr)
    }

    companion object {
        fun sha256(s: String): String =
            MessageDigest.getInstance("SHA-256").digest(s.toByteArray()).joinToString("") { "%02x".format(it) }
    }
}
