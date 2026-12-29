@file:OptIn(ExperimentalComposeUiApi::class, ExperimentalWasmJsInterop::class)

package com.zamzamint.ims

import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.ExperimentalComposeUiApi
import androidx.compose.ui.platform.LocalFontFamilyResolver
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.platform.Font
import androidx.compose.ui.window.ComposeViewport
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.platform.ProvideSafeArea
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.platform.WebFonts
import com.zamzamint.ims.platform.toByteArray
import kotlinx.browser.document
import kotlinx.coroutines.MainScope
import kotlinx.coroutines.async
import kotlinx.coroutines.await
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.khronos.webgl.ArrayBuffer
import org.khronos.webgl.Uint8Array
import kotlin.js.Promise
import com.zamzamint.ims.Res as R

/*
 * The web app (iPhone "Add to Home Screen", WEB-IPHONE-PLAN.md): the same AppRoot as the Android app,
 * drawn by Compose into one canvas. A page cannot wait for a font or a text in the middle of drawing,
 * so the app's fonts, the Bangla fallback font and the texts are loaded first; index.html shows a
 * plain white screen with the logo until then.
 */

/** The app's own fonts (composeResources/font), the same files the Android app uses. */
private val APP_FONTS = listOf(
    "plus_jakarta_sans",
    "urbanist_light", "urbanist_regular", "urbanist_medium", "urbanist_semibold", "urbanist_bold",
)

/**
 * Android draws Bangla with the phone's Noto Sans Bengali; a browser canvas has no fonts of its own,
 * so the web app carries the same font (resources/fonts, SIL Open Font License) as the fallback.
 */
private const val BANGLA_FONT = "fonts/NotoSansBengali.ttf"

/** The longest the first page waits for the Bangla fallback font. */
private const val BANGLA_WAIT_MS = 6_000L

private fun jsFetchBytes(url: String): Promise<ArrayBuffer> =
    js("fetch(url).then(function (r) { if (!r.ok) throw new Error(r.status + ' ' + url); return r.arrayBuffer(); })")

private fun jsAppReady() {
    js("if (window.zzAppReady) window.zzAppReady()")
}

fun main() {
    // An agent's switch for the hidden sample sign-in buttons: the address ends in ?agent=sample (AgentSample).
    com.zamzamint.ims.data.AgentSample.unlocked = com.zamzamint.ims.data.AgentSample.wantedBy(kotlinx.browser.window.location.search)
    // An agent's look at the update window (the web itself never has one): ?agent=update (AppUpdate.preview).
    if (com.zamzamint.ims.data.AppUpdate.wantedBy(kotlinx.browser.window.location.search)) com.zamzamint.ims.data.AppUpdate.preview()
    MainScope().launch {
        val fonts = APP_FONTS.map { name -> async { name to R.readBytes("font/$name.ttf") } }
        val bangla = async { runCatching { Uint8Array(jsFetchBytes(BANGLA_FONT).await<ArrayBuffer>()).toByteArray() }.getOrNull() }
        Strings.load(AppLanguage.current())
        fonts.awaitAll().forEach { (name, bytes) -> WebFonts.files[name] = bytes }
        val banglaBytes = bangla.await()

        ComposeViewport(document.body!!) {
            val resolver = LocalFontFamilyResolver.current
            var fallbackReady by remember { mutableStateOf(banglaBytes == null) }
            LaunchedEffect(Unit) {
                if (banglaBytes != null) {
                    // A preloaded family is what Compose on the web falls back to for letters the
                    // app's fonts do not have (Bangla), as the phone's own fonts do on Android.
                    // Never waited for longer than a few seconds (owner 2026-12-28: a white screen that stayed):
                    // past that the app opens anyway, and the preload goes on in the background.
                    launch {
                        runCatching { resolver.preload(FontFamily(Font("NotoSansBengali", banglaBytes))) }
                        fallbackReady = true
                    }
                    delay(BANGLA_WAIT_MS)
                }
                fallbackReady = true
            }
            if (fallbackReady) {
                // The iPhone's notch and home bar as Android-style window insets (SafeArea.kt).
                ProvideSafeArea { AppRoot() }
                LaunchedEffect(Unit) { jsAppReady() }
            }
        }
    }
}
