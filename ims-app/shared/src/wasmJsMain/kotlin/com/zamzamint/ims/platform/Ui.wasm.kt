package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.platform.LocalWindowInfo
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.window.DialogProperties
import io.ktor.client.request.get
import io.ktor.client.statement.bodyAsBytes

@Composable
actual fun screenHeightDp(): Dp = with(LocalDensity.current) { LocalWindowInfo.current.containerSize.height.toDp() }

@Composable
actual fun screenWidthDp(): Dp = with(LocalDensity.current) { LocalWindowInfo.current.containerSize.width.toDp() }

@Composable
actual fun LightStatusIcons() {}

actual fun fullWidthDialog(from: DialogProperties): DialogProperties = DialogProperties(
    dismissOnBackPress = from.dismissOnBackPress,
    dismissOnClickOutside = from.dismissOnClickOutside,
    usePlatformDefaultWidth = false,
)

@Composable
actual fun PlatformBackHandler(enabled: Boolean, onBack: () -> Unit) {}

private val logoClient by lazy { createHttpClient() }

actual suspend fun loadLogo(url: String): androidx.compose.ui.graphics.ImageBitmap? = runCatching {
    val response = logoClient.get(url)
    if (response.status.value !in 200..299) return@runCatching null
    val bytes = response.bodyAsBytes()
    // Logos are small; anything over 4 MB is not a logo.
    if (bytes.size > 4 * 1024 * 1024) null else bytes.toImageBitmap()
}.getOrNull()

@OptIn(kotlin.js.ExperimentalWasmJsInterop::class)
private fun jsIosBrowserNotInstalled(): Boolean = js(
    "(function(){var u=navigator.userAgent||'';var ios=/iPhone|iPad|iPod/.test(u)||(/Macintosh/.test(u)&&navigator.maxTouchPoints>1);" +
        "var installed=navigator.standalone===true||(window.matchMedia&&window.matchMedia('(display-mode: standalone)').matches);return ios&&!installed;})()"
)

actual fun installHintWanted(): Boolean = jsIosBrowserNotInstalled()
