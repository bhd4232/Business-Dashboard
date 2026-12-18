package com.zamzamint.ims

import android.app.DownloadManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.SystemClock
import android.provider.Settings
import androidx.core.content.FileProvider
import com.zamzamint.ims.android.BuildConfig
import com.zamzamint.ims.android.R
import com.zamzamint.ims.data.AppUpdate
import com.zamzamint.ims.data.AppUpdate.State
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.File
import java.net.HttpURLConnection
import java.net.URL

/**
 * Self-update for the sideloaded APK, from GitHub Releases.
 *
 * Each release's tag is a plain integer equal to the APK's versionCode (the release workflow makes them so).
 * When the app starts or comes back (at most every 30 minutes) it reads the latest release; if it is above
 * the installed versionCode, the app's own window asks the person (owner 2026-12-17, data/AppUpdate.kt,
 * ui/components/AppUpdateDialog.kt): "Update" downloads it with DownloadManager into
 * getExternalFilesDir(null)/update.apk while the window shows the percent, then Android's install screen
 * opens. Nothing is downloaded before the person says so.
 * Callers wrap [onResume] in runCatching: a network or GitHub error must never crash the app.
 */
object Updater {
    private const val APK_NAME = "update.apk"
    private const val APK_MIME = "application/vnd.android.package-archive"
    private const val PREFS = "app_update"
    private const val KEY_DOWNLOAD = "download_id"
    private const val CHECK_EVERY_MS = 30 * 60 * 1000L
    /** After a failed look (no internet, GitHub busy) the next return to the app tries again after this. */
    private const val RETRY_AFTER_MS = 2 * 60 * 1000L
    /** The one file of every release (bhd4232/zamzam-one-releases publish.yml uploads app-release.apk). */
    private const val ASSET_NAME = "app-release.apk"

    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Main.immediate)
    private var lastCheck = 0L
    private var latest: Release? = null
    private var watching: Job? = null

    private class Release(val version: Long, val apkUrl: String)

    /** Called by MainActivity on every resume (release builds only). */
    suspend fun onResume(context: Context) {
        if (AppUpdate.previewing) return // an agent is looking at the window (AppUpdate.preview)
        val app = context.applicationContext
        attach(app)
        // Back from Android's "Install unknown apps" setting with the switch on: go on with the install.
        if (AppUpdate.state is State.NeedsPermission && app.packageManager.canRequestPackageInstalls()) {
            install(app)
            return
        }
        if (AppUpdate.state is State.Downloading) return
        val now = SystemClock.elapsedRealtime()
        if (lastCheck != 0L && now - lastCheck < CHECK_EVERY_MS) return
        lastCheck = now
        check(app)
    }

    private fun attach(app: Context) {
        if (AppUpdate.actions != null) return
        AppUpdate.actions = object : AppUpdate.Actions {
            override fun download() = startDownload(app)
            override fun install() = install(app)
            override fun allowInstalls() = openInstallSetting(app)
        }
    }

    private suspend fun check(app: Context) {
        val release = withContext(Dispatchers.IO) { runCatching { fetchLatest() }.getOrNull() ?: runCatching { fetchLatestFromPage() }.getOrNull() }
        if (release == null) {
            // Nothing learned: try again soon instead of in 30 minutes.
            lastCheck = SystemClock.elapsedRealtime() - CHECK_EVERY_MS + RETRY_AFTER_MS
            return
        }
        val installed = installedVersionCode(app)
        val apk = apkFile(app)
        if (release.version <= installed) {
            latest = null
            AppUpdate.state = State.None
            withContext(Dispatchers.IO) { apk.delete() } // the update that is now installed
            return
        }
        latest = release
        // A download from an earlier start may still be running (the app was closed meanwhile): follow it.
        val running = downloadId(app)
        if (running != -1L && downloadStatus(app, running) in RUNNING) {
            watch(app, running, release.version)
            return
        }
        val ready = withContext(Dispatchers.IO) { apk.exists() && archiveVersionCode(app, apk) >= release.version }
        AppUpdate.state = if (ready) State.Ready(release.version) else State.Available(release.version)
    }

    private fun fetchLatest(): Release? {
        val url = URL("https://api.github.com/repos/${BuildConfig.UPDATE_REPO}/releases/latest")
        val conn = (url.openConnection() as HttpURLConnection).apply {
            connectTimeout = 10_000
            readTimeout = 10_000
            setRequestProperty("Accept", "application/vnd.github+json")
        }
        try {
            if (conn.responseCode != HttpURLConnection.HTTP_OK) return null
            val json = JSONObject(conn.inputStream.bufferedReader().use { it.readText() })
            val version = json.optString("tag_name").trim().toLongOrNull() ?: return null
            val assets = json.optJSONArray("assets") ?: return null
            if (assets.length() == 0) return null
            val apkUrl = assets.getJSONObject(0).optString("browser_download_url")
            if (apkUrl.isBlank()) return null
            return Release(version, apkUrl)
        } finally {
            conn.disconnect()
        }
    }

    /**
     * Fallback without GitHub's API (its unauthenticated limit is 60 an hour per internet address, shared by
     * every phone behind one mobile or office network): github.com/<repo>/releases/latest answers with a
     * redirect to .../releases/tag/<n>, and the file is at .../releases/download/<n>/app-release.apk.
     */
    private fun fetchLatestFromPage(): Release? {
        val repo = BuildConfig.UPDATE_REPO
        val conn = (URL("https://github.com/$repo/releases/latest").openConnection() as HttpURLConnection).apply {
            instanceFollowRedirects = false
            connectTimeout = 10_000
            readTimeout = 10_000
        }
        try {
            if (conn.responseCode !in 301..308) return null
            val version = AppUpdate.versionFromReleaseUrl(conn.getHeaderField("Location")) ?: return null
            return Release(version, "https://github.com/$repo/releases/download/$version/$ASSET_NAME")
        } finally {
            conn.disconnect()
        }
    }

    private fun startDownload(app: Context) {
        val release = latest ?: return
        val dm = app.getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager
        // An earlier, unfinished download of ours is dropped (DownloadManager also deletes its file).
        downloadId(app).takeIf { it != -1L }?.let { runCatching { dm.remove(it) } }
        val apk = apkFile(app)
        apk.delete() // DownloadManager would otherwise write update-1.apk next to it.
        val request = DownloadManager.Request(Uri.parse(release.apkUrl))
            .setTitle(app.getString(R.string.update_download_title))
            .setMimeType(APK_MIME)
            .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE)
            .setDestinationInExternalFilesDir(app, null, apk.name)
        val id = dm.enqueue(request)
        prefs(app).edit().putLong(KEY_DOWNLOAD, id).apply()
        watch(app, id, release.version)
    }

    /** Follows the download and keeps the window's percent up to date; opens the install screen at the end. */
    private fun watch(app: Context, id: Long, version: Long) {
        watching?.cancel()
        AppUpdate.state = State.Downloading(version, null)
        watching = scope.launch {
            while (true) {
                val row = withContext(Dispatchers.IO) { query(app, id) }
                when (row?.status) {
                    DownloadManager.STATUS_SUCCESSFUL -> {
                        prefs(app).edit().remove(KEY_DOWNLOAD).apply()
                        AppUpdate.state = State.Ready(version)
                        AppUpdate.showAgain() // the person may have hidden the download; this step needs them
                        runCatching { install(app) }
                        return@launch
                    }
                    DownloadManager.STATUS_FAILED, null -> { // null: the download was cancelled from the notification
                        prefs(app).edit().remove(KEY_DOWNLOAD).apply()
                        AppUpdate.state = State.Failed(version)
                        AppUpdate.showAgain()
                        return@launch
                    }
                    else -> AppUpdate.state = State.Downloading(version, AppUpdate.percent(row.done, row.total))
                }
                delay(400)
            }
        }
    }

    private class Row(val status: Int, val done: Long, val total: Long)

    private fun query(app: Context, id: Long): Row? {
        val dm = app.getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager
        return dm.query(DownloadManager.Query().setFilterById(id)).use { c ->
            if (!c.moveToFirst()) return null
            Row(
                c.getInt(c.getColumnIndexOrThrow(DownloadManager.COLUMN_STATUS)),
                c.getLong(c.getColumnIndexOrThrow(DownloadManager.COLUMN_BYTES_DOWNLOADED_SO_FAR)),
                c.getLong(c.getColumnIndexOrThrow(DownloadManager.COLUMN_TOTAL_SIZE_BYTES)),
            )
        }
    }

    private suspend fun downloadStatus(app: Context, id: Long): Int? = withContext(Dispatchers.IO) { query(app, id)?.status }

    private val RUNNING = setOf(DownloadManager.STATUS_PENDING, DownloadManager.STATUS_RUNNING, DownloadManager.STATUS_PAUSED)

    private fun install(app: Context) {
        val version = AppUpdate.state.version
        if (!app.packageManager.canRequestPackageInstalls()) {
            // Android asks once per app; the window explains it and its "Allow" opens the setting.
            AppUpdate.state = State.NeedsPermission(version)
            AppUpdate.showAgain()
            return
        }
        val apk = apkFile(app)
        if (!apk.exists()) {
            AppUpdate.state = if (latest != null) State.Available(version) else State.None
            return
        }
        AppUpdate.state = State.Ready(version)
        // Shared through the app's existing FileProvider (authority <applicationId>.files, res/xml/file_paths.xml).
        val uri = FileProvider.getUriForFile(app, "${app.packageName}.files", apk)
        app.startActivity(
            Intent(Intent.ACTION_VIEW)
                .setDataAndType(uri, APK_MIME)
                .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
        )
    }

    private fun openInstallSetting(app: Context) {
        app.startActivity(
            Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${app.packageName}"))
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        )
    }

    private fun apkFile(app: Context) = File(app.getExternalFilesDir(null), APK_NAME)

    private fun prefs(app: Context) = app.getSharedPreferences(PREFS, Context.MODE_PRIVATE)

    private fun downloadId(app: Context): Long = prefs(app).getLong(KEY_DOWNLOAD, -1L)

    private fun installedVersionCode(context: Context): Long {
        val info = context.packageManager.getPackageInfo(context.packageName, 0)
        @Suppress("DEPRECATION")
        return if (Build.VERSION.SDK_INT >= 28) info.longVersionCode else info.versionCode.toLong()
    }

    private fun archiveVersionCode(context: Context, apk: File): Long {
        val info = context.packageManager.getPackageArchiveInfo(apk.path, 0) ?: return -1
        @Suppress("DEPRECATION")
        return if (Build.VERSION.SDK_INT >= 28) info.longVersionCode else info.versionCode.toLong()
    }
}
