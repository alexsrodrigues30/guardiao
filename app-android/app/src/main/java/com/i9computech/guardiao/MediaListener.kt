package com.i9computech.guardiao

import android.content.ComponentName
import android.content.Context
import android.media.MediaMetadata
import android.media.session.MediaController
import android.media.session.MediaSessionManager
import android.media.session.PlaybackState
import android.os.Handler
import android.os.Looper
import android.service.notification.NotificationListenerService
import org.json.JSONObject

/**
 * Escuta as sessões de mídia do aparelho (YouTube, YouTube Kids, etc.)
 * para registrar o título e o canal do que está sendo assistido.
 */
class MediaListener : NotificationListenerService() {
    private var msm: MediaSessionManager? = null
    private val callbacks = HashMap<MediaController, MediaController.Callback>()
    private val main = Handler(Looper.getMainLooper())

    private val sessionsListener = MediaSessionManager.OnActiveSessionsChangedListener { list -> update(list) }

    override fun onListenerConnected() {
        super.onListenerConnected()
        try {
            val m = getSystemService(MediaSessionManager::class.java) ?: return
            msm = m
            val cn = ComponentName(this, MediaListener::class.java)
            m.addOnActiveSessionsChangedListener(sessionsListener, cn, main)
            update(m.getActiveSessions(cn))
        } catch (_: Exception) {
        }
    }

    override fun onListenerDisconnected() {
        try { msm?.removeOnActiveSessionsChangedListener(sessionsListener) } catch (_: Exception) {}
        for ((c, cb) in callbacks) try { c.unregisterCallback(cb) } catch (_: Exception) {}
        callbacks.clear()
        super.onListenerDisconnected()
    }

    private fun update(list: List<MediaController>?) {
        val current = list ?: emptyList()
        // remove controladores que sumiram
        val gone = callbacks.keys.filter { old -> current.none { it.sessionToken == old.sessionToken } }
        for (c in gone) {
            try { c.unregisterCallback(callbacks[c]!!) } catch (_: Exception) {}
            callbacks.remove(c)
            MediaTracker.update(this, c.packageName, null, null, false)
        }
        for (c in current) {
            if (callbacks.keys.any { it.sessionToken == c.sessionToken }) continue
            val cb = object : MediaController.Callback() {
                override fun onMetadataChanged(metadata: MediaMetadata?) = check(c)
                override fun onPlaybackStateChanged(state: PlaybackState?) = check(c)
            }
            try { c.registerCallback(cb, main) } catch (_: Exception) {}
            callbacks[c] = cb
            check(c)
        }
    }

    private fun check(c: MediaController) {
        try {
            val md = c.metadata
            val title = md?.getString(MediaMetadata.METADATA_KEY_TITLE)
                ?: md?.getString(MediaMetadata.METADATA_KEY_DISPLAY_TITLE)
            val artist = md?.getString(MediaMetadata.METADATA_KEY_ARTIST)
                ?: md?.getString(MediaMetadata.METADATA_KEY_DISPLAY_SUBTITLE)
                ?: md?.getString(MediaMetadata.METADATA_KEY_ALBUM_ARTIST)
            val playing = c.playbackState?.state == PlaybackState.STATE_PLAYING
            MediaTracker.update(this, c.packageName, title, artist, playing)
        } catch (_: Exception) {
        }
    }

    companion object {
        fun isEnabled(ctx: Context): Boolean {
            val s = android.provider.Settings.Secure.getString(ctx.contentResolver, "enabled_notification_listeners") ?: return false
            return s.contains(ctx.packageName)
        }
    }
}

/** Acompanha o item que está tocando em cada app e coloca na fila de envio. */
object MediaTracker {
    private class Track(val title: String, val channel: String, val startTs: Long) {
        var logged = false
        var playedMs = 0L
        var playStart = 0L
        fun seconds(now: Long) = ((playedMs + if (playStart > 0) now - playStart else 0) / 1000).toInt()
    }

    private val tracks = HashMap<String, Track>()

    @Synchronized
    fun update(ctx: Context, pkg: String, title: String?, channel: String?, playing: Boolean) {
        if (pkg == ctx.packageName) return
        val now = System.currentTimeMillis()
        val t = tracks[pkg]
        val clean = title?.trim().orEmpty()

        if (clean.isEmpty()) {
            if (t != null) { pause(t, now); if (!playing) { finish(ctx, pkg, t, now); tracks.remove(pkg) } }
            return
        }
        val old = t
        val cur: Track = if (old == null || old.title != clean) {
            if (old != null) finish(ctx, pkg, old, now)
            val nt = Track(clean, channel?.trim().orEmpty(), now)
            tracks[pkg] = nt
            nt
        } else old
        if (playing) {
            if (cur.playStart == 0L) cur.playStart = now
            if (!cur.logged) {
                cur.logged = true
                queue(ctx, pkg, cur, 0)
            }
        } else {
            pause(cur, now)
        }
    }

    private fun pause(t: Track, now: Long) {
        if (t.playStart > 0) { t.playedMs += now - t.playStart; t.playStart = 0 }
    }

    private fun finish(ctx: Context, pkg: String, t: Track, now: Long) {
        pause(t, now)
        if (t.logged) queue(ctx, pkg, t, t.seconds(now))
    }

    private fun queue(ctx: Context, pkg: String, t: Track, sec: Int) {
        Prefs(ctx).queueMedia(
            JSONObject().put("p", pkg).put("t", t.title).put("c", t.channel).put("ts", t.startTs / 1000).put("s", sec)
        )
    }

    /** Antes de sincronizar, registra o tempo parcial do que está tocando agora. */
    @Synchronized
    fun flushProgress(ctx: Context) {
        val now = System.currentTimeMillis()
        for ((pkg, t) in tracks) if (t.logged) queue(ctx, pkg, t, t.seconds(now))
    }
}
