package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.window.DialogProperties

/*
 * Small screen helpers that differ between the phone and the browser (WEB-IPHONE-PLAN.md §2).
 */

/** The screen's height (Android: the configuration's screenHeightDp, as before; web: the window). */
@Composable
expect fun screenHeightDp(): Dp

/** The screen's width (Android: the configuration's screenWidthDp, as before; web: the window). */
@Composable
expect fun screenWidthDp(): Dp

/**
 * Light status-bar icons over a dark picture while this is shown, dark again afterwards.
 * Android: the window's status bar; web: nothing (iPhone shows the web app's status bar as installed).
 */
@Composable
expect fun LightStatusIcons()

/** The app's full-width dialog, keeping what [from] asks (Android also keeps its window flags). */
expect fun fullWidthDialog(from: DialogProperties): DialogProperties

/** A dialog that covers the whole screen and draws behind the system bars (Android: decorFitsSystemWindows = false). */
expect fun fullScreenDialog(): DialogProperties

/** Runs [onBack] on the phone's Back (Android); the web app has no Back button, so nothing there yet. */
@Composable
expect fun PlatformBackHandler(enabled: Boolean = true, onBack: () -> Unit)

/**
 * A company logo from its public address (no sign-in token is sent), decoded small (about 256 px).
 * Android: kept in the app's files so it shows at once next time, even offline (unchanged);
 * web: the browser's own cache keeps it. Null when it cannot be fetched or read.
 */
expect suspend fun loadLogo(url: String, side: Int = 256): androidx.compose.ui.graphics.ImageBitmap?

/** Encodes [text] for a link or a page address, as Android's Uri.encode does (letters, digits and _-!.~'()* stay). */
fun uriEncode(text: String): String {
    val keep = "_-!.~'()*"
    val sb = StringBuilder()
    for (b in text.encodeToByteArray()) {
        val c = (b.toInt() and 0xFF)
        val ch = c.toChar()
        if (c < 0x80 && (ch.isLetterOrDigit() || ch in keep)) sb.append(ch) else {
            sb.append('%').append("0123456789ABCDEF"[c shr 4]).append("0123456789ABCDEF"[c and 0xF])
        }
    }
    return sb.toString()
}

/** True only on the web, in Safari on an iPhone / iPad, while the app is not yet on the Home Screen. */
expect fun installHintWanted(): Boolean

/** Web: ties the app's pages to the browser history (back button, Safari's back swipe). Android: nothing (BackHandler does it). */
@Composable
expect fun BindBrowserBack(nav: androidx.navigation.NavHostController)

/**
 * True when the person asked the device for less motion (micro-interactions, owner 2026-12-30):
 * Android's "Remove animations" (animator duration scale 0), the browser's `prefers-reduced-motion`.
 * Follows the setting live. Read through [com.zamzamint.ims.ui.theme.Motion.reduced].
 */
@Composable
expect fun systemReducedMotion(): Boolean
