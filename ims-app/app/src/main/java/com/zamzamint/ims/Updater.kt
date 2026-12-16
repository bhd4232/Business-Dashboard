package com.zamzamint.ims

import android.app.DownloadManager
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.net.Uri
import android.os.Build
import android.provider.Settings
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import com.zamzamint.ims.android.BuildConfig
import com.zamzamint.ims.android.R
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.File
import java.net.HttpURLConnection
import java.net.URL

/**
 * Self-update for the sideloaded APK, from GitHub Releases.
 *
 * Each release's tag is a plain integer equal to the APK's versionCode (release.ps1 makes them so).
 * On app start: read the latest release; if its tag is above the installed versionCode, download its first
 * asset to getExternalFilesDir(null)/update.apk with DownloadManager, then open Android's install screen.
 * Callers wrap [checkForUpdate] in runCatching: a network or GitHub error must never crash the app.
 */
object Updater {
    private const val APK_NAME = "update.apk"
    private const val APK_MIME = "application/vnd.android.package-archive"

    suspend fun checkForUpdate(context: Context) {
        val app = context.applicationContext
        val latest = withContext(Dispatchers.IO) { fetchLatest() } ?: return
        val installed = installedVersionCode(app)
        if (latest.version <= installed) return

        val apk = File(app.getExternalFilesDir(null), APK_NAME)
        // A download from an earlier start may already be complete (e.g. the person was sent to the
        // "install unknown apps" setting first): install it instead of downloading again.
        if (apk.exists() && archiveVersionCode(app, apk) >= latest.version) {
            install(app, apk)
            return
        }
        apk.delete() // DownloadManager would otherwise write update-1.apk next to it.
        download(app, latest.apkUrl, apk)
    }

    private class Release(val version: Long, val apkUrl: String)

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

    private fun download(context: Context, url: String, target: File) {
        val dm = context.getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager
        val request = DownloadManager.Request(Uri.parse(url))
            .setTitle(context.getString(R.string.update_download_title))
            .setMimeType(APK_MIME)
            .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE)
            .setDestinationInExternalFilesDir(context, null, target.name)
        val id = dm.enqueue(request)

        val receiver = object : BroadcastReceiver() {
            override fun onReceive(ctx: Context, intent: Intent) {
                if (intent.getLongExtra(DownloadManager.EXTRA_DOWNLOAD_ID, -1) != id) return
                runCatching { ctx.unregisterReceiver(this) }
                val ok = dm.query(DownloadManager.Query().setFilterById(id)).use { c ->
                    c.moveToFirst() &&
                        c.getInt(c.getColumnIndexOrThrow(DownloadManager.COLUMN_STATUS)) == DownloadManager.STATUS_SUCCESSFUL
                }
                if (ok) runCatching { install(ctx, target) }
            }
        }
        // The broadcast comes from the system's download app, so the receiver must be exported.
        ContextCompat.registerReceiver(
            context, receiver,
            IntentFilter(DownloadManager.ACTION_DOWNLOAD_COMPLETE),
            ContextCompat.RECEIVER_EXPORTED,
        )
    }

    private fun install(context: Context, apk: File) {
        if (!context.packageManager.canRequestPackageInstalls()) {
            // Android asks once per app: send the person to "Install unknown apps" for this app.
            // The next app start finds the downloaded file and opens the install screen.
            context.startActivity(
                Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${context.packageName}"))
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            )
            return
        }
        // Shared through the app's existing FileProvider (authority <applicationId>.files, res/xml/file_paths.xml).
        val uri = FileProvider.getUriForFile(context, "${context.packageName}.files", apk)
        context.startActivity(
            Intent(Intent.ACTION_VIEW)
                .setDataAndType(uri, APK_MIME)
                .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
        )
    }
}
