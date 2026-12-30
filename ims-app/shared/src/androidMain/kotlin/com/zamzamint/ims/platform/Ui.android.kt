package com.zamzamint.ims.platform

import android.app.Activity
import androidx.activity.compose.BackHandler
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.DialogProperties
import androidx.core.view.WindowCompat
import androidx.compose.ui.graphics.asImageBitmap

@Composable
actual fun screenHeightDp(): Dp = LocalConfiguration.current.screenHeightDp.dp

@Composable
actual fun screenWidthDp(): Dp = LocalConfiguration.current.screenWidthDp.dp

@Composable
actual fun LightStatusIcons() {
    val view = LocalView.current
    DisposableEffect(view) {
        val window = (view.context as? Activity)?.window
        val controller = window?.let { WindowCompat.getInsetsController(it, view) }
        val before = controller?.isAppearanceLightStatusBars ?: true
        controller?.isAppearanceLightStatusBars = false
        onDispose { controller?.isAppearanceLightStatusBars = before }
    }
}

actual fun fullScreenDialog(): DialogProperties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)

actual fun fullWidthDialog(from: DialogProperties): DialogProperties = DialogProperties(
    dismissOnBackPress = from.dismissOnBackPress,
    dismissOnClickOutside = from.dismissOnClickOutside,
    securePolicy = from.securePolicy,
    usePlatformDefaultWidth = false,
    decorFitsSystemWindows = from.decorFitsSystemWindows,
)

@Composable
actual fun PlatformBackHandler(enabled: Boolean, onBack: () -> Unit) = BackHandler(enabled, onBack)

private val logoClient by lazy {
    okhttp3.OkHttpClient.Builder()
        .connectTimeout(10, java.util.concurrent.TimeUnit.SECONDS)
        .readTimeout(15, java.util.concurrent.TimeUnit.SECONDS)
        .build()
}

actual suspend fun loadLogo(url: String, side: Int): androidx.compose.ui.graphics.ImageBitmap? = kotlinx.coroutines.withContext(IoDispatcher) {
    runCatching {
        // The cache folder, not the app's files: Android trims it when the phone runs short of
        // space, so product photos no longer pile up for ever (lightweight, 2026-12-16).
        val file = java.io.File(java.io.File(AndroidPlatform.context.cacheDir, "logos"), sha1(url))
        val bytes = if (file.exists() && file.length() > 0) {
            file.readBytes()
        } else {
            val body = logoClient.newCall(okhttp3.Request.Builder().url(url).build()).execute().use { r ->
                if (!r.isSuccessful) null else r.body.bytes()
            } ?: return@runCatching null
            // Logos and product photos are small; anything over 8 MB is not one.
            if (body.size > 8 * 1024 * 1024) return@runCatching null
            file.parentFile?.mkdirs()
            file.writeBytes(body)
            body
        }
        decodeLogo(bytes, side)
    }.getOrNull()
}

/** Decoded small (about [side] px): a logo is never drawn bigger than a badge, a product photo than a card. */
private fun decodeLogo(bytes: ByteArray, side: Int): androidx.compose.ui.graphics.ImageBitmap? {
    val bounds = android.graphics.BitmapFactory.Options().apply { inJustDecodeBounds = true }
    android.graphics.BitmapFactory.decodeByteArray(bytes, 0, bytes.size, bounds)
    if (bounds.outWidth <= 0 || bounds.outHeight <= 0) return null
    var sample = 1
    while (bounds.outWidth / (sample * 2) >= side && bounds.outHeight / (sample * 2) >= side) sample *= 2
    return android.graphics.BitmapFactory.decodeByteArray(bytes, 0, bytes.size, android.graphics.BitmapFactory.Options().apply { inSampleSize = sample })
        ?.asImageBitmap()
}

private fun sha1(text: String): String =
    java.security.MessageDigest.getInstance("SHA-1").digest(text.toByteArray()).joinToString("") { "%02x".format(it) }

actual fun installHintWanted(): Boolean = false

@Composable
actual fun BindBrowserBack(nav: androidx.navigation.NavHostController) {}

@Composable
actual fun systemReducedMotion(): Boolean {
    val context = androidx.compose.ui.platform.LocalContext.current
    fun read(): Boolean = runCatching {
        android.provider.Settings.Global.getFloat(context.contentResolver, android.provider.Settings.Global.ANIMATOR_DURATION_SCALE, 1f) == 0f
    }.getOrDefault(false)
    val reduced = androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(read()) }
    DisposableEffect(context) {
        val observer = object : android.database.ContentObserver(android.os.Handler(android.os.Looper.getMainLooper())) {
            override fun onChange(selfChange: Boolean) { reduced.value = read() }
        }
        val uri = android.provider.Settings.Global.getUriFor(android.provider.Settings.Global.ANIMATOR_DURATION_SCALE)
        runCatching { context.contentResolver.registerContentObserver(uri, false, observer) }
        onDispose { runCatching { context.contentResolver.unregisterContentObserver(observer) } }
    }
    return reduced.value
}
