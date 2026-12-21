package com.i9computech.guardiao

import android.content.Context
import android.os.BatteryManager
import android.os.Build
import org.json.JSONArray
import org.json.JSONObject
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL

/** Comunicação com o painel web (PHP). */
object Sync {
    const val APP_VERSION = "3.1"

    @Volatile var running = false

    fun normalizeUrl(raw: String): String {
        var u = raw.trim()
        if (u.isEmpty()) return u
        if (!u.startsWith("http://") && !u.startsWith("https://")) u = "https://$u"
        u = u.substringBefore("?").removeSuffix("index.php").removeSuffix("login.php")
        if (!u.endsWith("/")) u += "/"
        return u
    }

    private fun post(url: String, body: JSONObject, token: String?): Pair<Int, JSONObject?> {
        val c = URL(url).openConnection() as HttpURLConnection
        try {
            c.requestMethod = "POST"
            c.connectTimeout = 15000
            c.readTimeout = 20000
            c.doOutput = true
            c.setRequestProperty("Content-Type", "application/json; charset=utf-8")
            c.setRequestProperty("Accept", "application/json")
            if (token != null) c.setRequestProperty("X-Device-Token", token)
            c.outputStream.use { it.write(body.toString().toByteArray(Charsets.UTF_8)) }
            val code = c.responseCode
            val stream = if (code in 200..299) c.inputStream else c.errorStream
            val txt = stream?.bufferedReader()?.use { it.readText() } ?: ""
            val json = try { JSONObject(txt) } catch (e: Exception) { null }
            return Pair(code, json)
        } finally {
            c.disconnect()
        }
    }

    private fun deviceInfo(ctx: Context): JSONObject {
        val bm = ctx.getSystemService(BatteryManager::class.java)
        val o = JSONObject()
            .put("model", "${Build.MANUFACTURER} ${Build.MODEL}".trim())
            .put("android", Build.VERSION.RELEASE)
            .put("app_version", APP_VERSION)
            .put("device_owner", Enforcer.isOwner(ctx))
        try { bm?.getIntProperty(BatteryManager.BATTERY_PROPERTY_CAPACITY)?.let { if (it in 0..100) o.put("battery", it) } } catch (_: Exception) {}
        Enforcer.last?.usage?.foreground?.let { o.put("current_app", it) }
        Wifi.ssid(ctx).takeIf { it.isNotEmpty() }?.let { o.put("wifi", it) }
        return o
    }

    /** Pareia com o painel usando o código de 6 dígitos. Retorna null se deu certo, ou a mensagem de erro. */
    fun pair(ctx: Context, rawUrl: String, code: String): String? {
        val p = Prefs(ctx)
        val url = normalizeUrl(rawUrl)
        if (url.isEmpty()) return "Informe o endereço do painel"
        return try {
            val info = deviceInfo(ctx).put("code", code.trim())
            val (status, json) = post(url + "api/pair.php", info, null)
            if (status == 200 && json != null && json.optBoolean("ok")) {
                p.serverUrl = url
                p.token = json.getString("token")
                applyPolicy(ctx, p, json)
                // Envia a lista de apps e as regras locais já configuradas
                Thread { run(ctx) }.start()
                null
            } else {
                json?.optString("error")?.takeIf { it.isNotEmpty() } ?: "Erro $status no servidor"
            }
        } catch (e: IOException) {
            "Sem conexão com o painel: ${e.message}"
        } catch (e: Exception) {
            "Erro: ${e.message}"
        }
    }

    /** Envia dados e recebe a política. Chamar fora da thread principal. */
    @Synchronized
    fun run(ctx: Context): Boolean {
        val p = Prefs(ctx)
        if (!p.paired) return false
        running = true
        MediaTracker.flushProgress(ctx)
        val (changes, flags, media) = p.takeQueues()
        val cmdResults = p.takeCommandResults()
        val events = p.takeEvents()
        try {
            val body = JSONObject()
            body.put("info", deviceInfo(ctx))

            val rules = p.rules()
            val apps = JSONArray()
            for (a in Apps.launchable(ctx, withIcons = false)) {
                apps.put(JSONObject().put("p", a.pkg).put("l", a.label)
                    .put("a", if (rules[a.pkg]?.allowed == true) 1 else 0)
                    .put("c", Apps.category(ctx, a.pkg)))
            }
            body.put("apps", apps)

            val st = Enforcer.last
            if (st != null) {
                val items = JSONObject()
                for ((k, v) in st.usage.seconds) items.put(k, v)
                body.put("usage", JSONArray().put(JSONObject().put("day", Usage.today()).put("items", items)))
            }
            body.put("media", media)
            body.put("changes", changes)
            for (k in flags.keys()) body.put(k, flags.get(k))

            // localização (se houver uma recente) e resultados de comandos já executados
            p.lastLocation()?.let { body.put("location", it) }
            body.put("command_results", cmdResults)
            body.put("events", events)

            val reqs = p.requests()
            val pend = JSONArray()
            for (i in 0 until reqs.length()) {
                val r = reqs.getJSONObject(i)
                if (r.optString("status") == "pending") pend.put(r)
            }
            body.put("requests", pend)

            val (status, json) = post(p.serverUrl + "api/sync.php", body, p.token)
            if (status == 401 && json?.optString("error") == "unpaired") {
                p.token = ""
                p.lastSyncError = "Aparelho desconectado do painel"
                return false
            }
            if (status != 200 || json == null || !json.optBoolean("ok")) {
                p.restoreQueues(changes, flags, media)
                p.restoreCommandResults(cmdResults); p.restoreEvents(events)
                p.lastSyncError = "Erro $status"
                return false
            }
            applyPolicy(ctx, p, json)
            dispatchCommands(ctx, p, json)
            p.lastSyncOk = System.currentTimeMillis()
            p.lastSyncError = ""
            return true
        } catch (e: Exception) {
            p.restoreQueues(changes, flags, media)
            p.restoreCommandResults(cmdResults); p.restoreEvents(events)
            p.lastSyncError = e.message ?: "sem conexão"
            return false
        } finally {
            running = false
        }
    }

    private fun applyPolicy(ctx: Context, p: Prefs, j: JSONObject) {
        val offsetSec = j.optLong("server_time", System.currentTimeMillis() / 1000) - System.currentTimeMillis() / 1000
        j.optString("name").takeIf { it.isNotEmpty() }?.let { p.deviceName = it }
        val salt = j.optString("pin_salt")
        val hash = j.optString("pin_hash")
        if (salt.isNotEmpty() && hash.isNotEmpty()) { p.pinSalt = salt; p.pinHash = hash }
        p.locked = j.optBoolean("locked")
        val iu = j.optLong("install_until")
        p.installUntil = if (iu > 0) iu - offsetSec else 0
        p.policyVersion = j.optInt("policy_version")
        p.dailyLimitMin = j.optInt("daily_limit_min")
        p.locationInterval = j.optInt("location_interval", 15)
        p.filterOn = j.optBoolean("filter_on")
        p.safeSearch = j.optBoolean("safe_search")
        p.netBlocked = j.optBoolean("net_blocked")
        p.safeDns = j.optString("safe_dns")
        j.optJSONArray("geofences")?.let { p.saveGeofences(it) }
        j.optJSONArray("contacts")?.let { p.saveContacts(it) }
        j.optJSONArray("blocked_domains")?.let { arr ->
            p.blockedDomains = (0 until arr.length()).map { arr.optString(it) }.filter { it.isNotBlank() }
        }
        j.optJSONArray("schedules")?.let { p.saveSchedules(it) }

        val server = j.optJSONObject("apps")
        if (server != null) {
            val rules = p.rules()
            for (k in server.keys()) {
                val r = server.getJSONObject(k)
                rules[k] = AppRule(r.optInt("a") == 1, r.optInt("l"))
            }
            p.saveRules(rules)
        }
        j.optJSONObject("extra")?.let { p.saveExtra(j.optString("today", Usage.today()), it) }

        val statuses = j.optJSONObject("requests")
        if (statuses != null) {
            val reqs = p.requests()
            for (i in 0 until reqs.length()) {
                val r = reqs.getJSONObject(i)
                val s = statuses.optString(r.optString("id"))
                if (s.isNotEmpty()) r.put("status", s)
            }
            p.saveRequests(reqs)
        }
        Enforcer.runCycle(ctx)
    }

    /** Executa os comandos remotos recebidos do painel. */
    private fun dispatchCommands(ctx: Context, p: Prefs, j: JSONObject) {
        val arr = j.optJSONArray("commands") ?: return
        if (arr.length() == 0) return
        val list = ArrayList<Pair<Int, Pair<String, JSONObject>>>()
        for (i in 0 until arr.length()) {
            val c = arr.getJSONObject(i)
            val payload = c.optJSONObject("payload") ?: JSONObject()
            list.add(c.optInt("id") to (c.optString("type") to payload))
        }
        Commands.handle(ctx, list)
    }
}
