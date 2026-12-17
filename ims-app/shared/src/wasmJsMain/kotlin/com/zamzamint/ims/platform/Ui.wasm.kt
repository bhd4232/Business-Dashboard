package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.navigation.compose.currentBackStackEntryAsState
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

actual fun fullScreenDialog(): DialogProperties = DialogProperties(usePlatformDefaultWidth = false)

actual fun fullWidthDialog(from: DialogProperties): DialogProperties = DialogProperties(
    dismissOnBackPress = from.dismissOnBackPress,
    dismissOnClickOutside = from.dismissOnClickOutside,
    usePlatformDefaultWidth = false,
)

@Composable
actual fun PlatformBackHandler(enabled: Boolean, onBack: () -> Unit) {
    // Same rule as Android's BackHandler: the newest enabled handler takes the back press first.
    val handler = androidx.compose.runtime.remember { BrowserBack.Handler() }
    handler.enabled = enabled
    handler.onBack = onBack
    androidx.compose.runtime.DisposableEffect(handler) {
        BrowserBack.handlers.add(handler)
        onDispose { BrowserBack.handlers.remove(handler) }
    }
}

private val logoClient by lazy { createHttpClient() }

actual suspend fun loadLogo(url: String, side: Int): androidx.compose.ui.graphics.ImageBitmap? = runCatching {
    val response = logoClient.get(url)
    if (response.status.value !in 200..299) return@runCatching null
    val bytes = response.bodyAsBytes()
    // Logos and product photos are small; anything over 8 MB is not one.
    if (bytes.size > 8 * 1024 * 1024) null else bytes.toImageBitmap()
}.getOrNull()

@OptIn(kotlin.js.ExperimentalWasmJsInterop::class)
private fun jsIosBrowserNotInstalled(): Boolean = js(
    "(function(){var u=navigator.userAgent||'';var ios=/iPhone|iPad|iPod/.test(u)||(/Macintosh/.test(u)&&navigator.maxTouchPoints>1);" +
        "var installed=navigator.standalone===true||(window.matchMedia&&window.matchMedia('(display-mode: standalone)').matches);return ios&&!installed;})()"
)

actual fun installHintWanted(): Boolean = jsIosBrowserNotInstalled()

/*
 * The browser's back (Android Chrome's back button, Safari's back swipe) works like Android's back:
 * a page's own back handler first (a sheet, a step), else the previous page of the app; on the
 * app's first page it leaves the app. One extra history entry ("guard") is kept while there is
 * somewhere to go back to; its back press is taken here and never changes the address.
 */
private object BrowserBack {
    class Handler {
        var enabled by androidx.compose.runtime.mutableStateOf(true)
        var onBack: () -> Unit = {}
    }

    val handlers = androidx.compose.runtime.mutableStateListOf<Handler>()
    var nav: androidx.navigation.NavHostController? = null
    var guard = false
    var listening = false

    fun canGoBack(): Boolean = handlers.any { it.enabled } || nav?.previousBackStackEntry != null

    fun sync() {
        if (!guard && canGoBack()) {
            jsPushGuard()
            guard = true
        }
    }

    fun onPopState() {
        if (!guard) return
        guard = false
        val handler = handlers.lastOrNull { it.enabled }
        when {
            handler != null -> handler.onBack()
            nav?.previousBackStackEntry != null -> nav?.popBackStack()
        }
        sync()
    }
}

@OptIn(kotlin.js.ExperimentalWasmJsInterop::class)
private fun jsPushGuard() { js("history.pushState({ zzBack: true }, '')") }

@Composable
actual fun BindBrowserBack(nav: androidx.navigation.NavHostController) {
    val entry = nav.currentBackStackEntryAsState()
    BrowserBack.nav = nav
    if (!BrowserBack.listening) {
        BrowserBack.listening = true
        kotlinx.browser.window.addEventListener("popstate", { BrowserBack.onPopState() })
    }
    val handlersOn = BrowserBack.handlers.count { it.enabled }
    androidx.compose.runtime.LaunchedEffect(entry.value, handlersOn) { BrowserBack.sync() }
}
