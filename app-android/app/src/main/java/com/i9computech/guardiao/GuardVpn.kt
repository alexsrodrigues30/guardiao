package com.i9computech.guardiao

import android.app.Notification
import android.app.NotificationManager
import android.content.Context
import android.content.Intent
import android.net.VpnService
import android.os.ParcelFileDescriptor
import java.io.FileInputStream
import java.io.FileOutputStream
import java.net.DatagramPacket
import java.net.DatagramSocket
import java.net.InetAddress
import java.nio.ByteBuffer

/**
 * VPN local que filtra apenas consultas DNS: bloqueia os domínios da lista
 * e repassa todo o resto normalmente (fail-open: em qualquer dúvida, deixa passar).
 * Só é usada para a lista de domínios específicos; o bloqueio de conteúdo adulto
 * é feito pelo DNS seguro do sistema (Device Owner), sem VPN.
 */
class GuardVpn : VpnService() {
    @Volatile private var running = false
    private var iface: ParcelFileDescriptor? = null
    private var worker: Thread? = null
    private val VIRTUAL_DNS = "10.111.0.1"
    private val upstream = "1.1.1.1"

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == "stop") { stopSelf(); return START_NOT_STICKY }
        if (!running) startTunnel()
        return START_STICKY
    }

    private fun startTunnel() {
        try {
            val b = Builder()
            b.setSession("Guardião")
            b.addAddress("10.111.0.2", 32)
            b.addDnsServer(VIRTUAL_DNS)
            b.addRoute(VIRTUAL_DNS, 32) // só o DNS passa pela VPN; o resto vai direto
            b.setBlocking(true)
            try { b.addDisallowedApplication(packageName) } catch (_: Exception) {}
            iface = b.establish() ?: return
            running = true
            foreground()
            worker = Thread { loop() }.also { it.start() }
        } catch (e: Exception) {
            stopSelf()
        }
    }

    private fun loop() {
        val fd = iface ?: return
        val input = FileInputStream(fd.fileDescriptor)
        val output = FileOutputStream(fd.fileDescriptor)
        val buf = ByteArray(32767)
        val blocked = Prefs(this).blockedDomains.map { it.lowercase() }
        val sock = DatagramSocket().also { protect(it); it.soTimeout = 5000 }

        while (running) {
            try {
                val n = input.read(buf)
                if (n <= 0) continue
                val pkt = buf.copyOf(n)
                val reply = handlePacket(pkt, blocked, sock)
                if (reply != null) output.write(reply)
            } catch (e: Exception) {
                // fail-open: ignora o pacote problemático e segue
            }
        }
        try { sock.close() } catch (_: Exception) {}
    }

    /** Recebe um pacote IPv4/UDP de DNS; devolve a resposta IP pronta para escrever, ou null. */
    private fun handlePacket(pkt: ByteArray, blocked: List<String>, sock: DatagramSocket): ByteArray? {
        if (pkt.size < 28) return null
        val ihl = (pkt[0].toInt() and 0x0F) * 4
        if ((pkt[0].toInt() ushr 4) != 4 || pkt[9].toInt() != 17) return null // só IPv4 + UDP
        val udp = ihl
        val dstPort = ((pkt[udp + 2].toInt() and 0xFF) shl 8) or (pkt[udp + 3].toInt() and 0xFF)
        if (dstPort != 53) return null
        val dnsOff = udp + 8
        val dns = pkt.copyOfRange(dnsOff, pkt.size)
        val qname = parseQName(dns) ?: return forward(pkt, ihl, dns, sock) // não entendeu: deixa passar

        if (isBlocked(qname, blocked)) {
            val answer = nxdomain(dns) ?: return null
            return buildReply(pkt, ihl, answer)
        }
        return forward(pkt, ihl, dns, sock)
    }

    /** Encaminha a consulta ao DNS real e monta a resposta de volta. */
    private fun forward(pkt: ByteArray, ihl: Int, dns: ByteArray, sock: DatagramSocket): ByteArray? {
        return try {
            val addr = InetAddress.getByName(upstream)
            sock.send(DatagramPacket(dns, dns.size, addr, 53))
            val rbuf = ByteArray(4096)
            val rp = DatagramPacket(rbuf, rbuf.size)
            sock.receive(rp)
            buildReply(pkt, ihl, rbuf.copyOf(rp.length))
        } catch (e: Exception) {
            null
        }
    }

    private fun isBlocked(host: String, blocked: List<String>): Boolean {
        val h = host.lowercase().trimEnd('.')
        return blocked.any { h == it || h.endsWith(".$it") }
    }

    private fun parseQName(dns: ByteArray): String? {
        return try {
            if (dns.size < 13) return null
            var i = 12
            val sb = StringBuilder()
            while (i < dns.size) {
                val len = dns[i].toInt() and 0xFF
                if (len == 0) break
                if (len and 0xC0 != 0) return null // compressão: não ocorre em pergunta
                i++
                if (i + len > dns.size) return null
                if (sb.isNotEmpty()) sb.append('.')
                sb.append(String(dns, i, len, Charsets.US_ASCII))
                i += len
            }
            if (sb.isEmpty()) null else sb.toString()
        } catch (e: Exception) {
            null
        }
    }

    /** Resposta DNS com código NXDOMAIN (domínio não existe) a partir da pergunta. */
    private fun nxdomain(query: ByteArray): ByteArray? {
        return try {
            val r = query.copyOf()
            r[2] = (0x81).toByte() // QR=1, RD=1
            r[3] = (0x83).toByte() // RA=1, RCODE=3 (NXDOMAIN)
            r[6] = 0; r[7] = 0     // ANCOUNT=0
            r[8] = 0; r[9] = 0; r[10] = 0; r[11] = 0
            r
        } catch (e: Exception) {
            null
        }
    }

    /** Monta um pacote IPv4/UDP de resposta trocando origem/destino do pacote original. */
    private fun buildReply(req: ByteArray, ihl: Int, dnsPayload: ByteArray): ByteArray {
        val total = ihl + 8 + dnsPayload.size
        val out = ByteArray(total)
        System.arraycopy(req, 0, out, 0, ihl) // copia cabeçalho IP
        // tamanho total
        out[2] = ((total ushr 8) and 0xFF).toByte(); out[3] = (total and 0xFF).toByte()
        // troca IP origem <-> destino
        for (k in 0 until 4) { out[12 + k] = req[16 + k]; out[16 + k] = req[12 + k] }
        out[10] = 0; out[11] = 0
        ipChecksum(out, ihl)
        // UDP: troca portas
        val u = ihl
        out[u] = req[u + 2]; out[u + 1] = req[u + 3]
        out[u + 2] = req[u]; out[u + 3] = req[u + 1]
        val ulen = 8 + dnsPayload.size
        out[u + 4] = ((ulen ushr 8) and 0xFF).toByte(); out[u + 5] = (ulen and 0xFF).toByte()
        // Checksum UDP é opcional em IPv4: 0 = desligado. Evita erros de cálculo quebrarem o DNS.
        out[u + 6] = 0; out[u + 7] = 0
        System.arraycopy(dnsPayload, 0, out, u + 8, dnsPayload.size)
        return out
    }

    private fun ipChecksum(p: ByteArray, ihl: Int) {
        var sum = 0L
        var i = 0
        while (i < ihl) { sum += ((p[i].toInt() and 0xFF) shl 8) or (p[i + 1].toInt() and 0xFF); i += 2 }
        while (sum shr 16 != 0L) sum = (sum and 0xFFFF) + (sum shr 16)
        val cs = sum.inv().toInt() and 0xFFFF
        p[10] = ((cs ushr 8) and 0xFF).toByte(); p[11] = (cs and 0xFF).toByte()
    }


    private fun foreground() {
        val nm = getSystemService(NotificationManager::class.java)
        nm?.createNotificationChannel(android.app.NotificationChannel("vpn", "Filtro de sites", NotificationManager.IMPORTANCE_MIN))
        val n = Notification.Builder(this, "vpn")
            .setSmallIcon(android.R.drawable.ic_menu_view)
            .setContentTitle("Filtro de sites ativo")
            .setOngoing(true).build()
        startForeground(7, n)
    }

    override fun onDestroy() {
        running = false
        try { worker?.interrupt() } catch (_: Exception) {}
        try { iface?.close() } catch (_: Exception) {}
        iface = null
        super.onDestroy()
    }

    companion object {
        /** True se o usuário já autorizou a VPN (consentimento do Android). */
        fun needsConsent(ctx: Context): Boolean = VpnService.prepare(ctx) != null

        fun start(ctx: Context) {
            if (needsConsent(ctx)) return // sem consentimento ainda; o modo responsável trata disso
            try { ctx.startService(Intent(ctx, GuardVpn::class.java)) } catch (_: Exception) {}
        }

        fun stop(ctx: Context) {
            try { ctx.startService(Intent(ctx, GuardVpn::class.java).setAction("stop")) } catch (_: Exception) {}
        }
    }
}
