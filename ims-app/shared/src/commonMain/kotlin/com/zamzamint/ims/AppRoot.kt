package com.zamzamint.ims

import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.ui.components.AppToastHost
import com.zamzamint.ims.ui.components.InstallHintHost
import com.zamzamint.ims.ui.components.ReadyFileHost
import com.zamzamint.ims.ui.theme.FollowSystemMotion
import com.zamzamint.ims.ui.theme.ImsTheme

/**
 * The whole app, the same on Android (MainActivity) and on the web (main.kt): the theme, the app's
 * pages and its toast. The app's texts are loaded first, and loaded again when the language changes,
 * so every page and every button action reads them at once (Strings.get).
 */
@Composable
fun AppRoot() {
    val language = AppLanguage.activeTag
    var ready by remember { mutableStateOf(Strings.isLoaded) }
    LaunchedEffect(language) {
        Strings.load(language)
        ready = true
    }
    // Less motion when the device asks for it (Android "Remove animations", the browser's reduce-motion).
    FollowSystemMotion()
    if (!ready) return
    ImsTheme {
        ImsApp()
        // The app's own toast (ImsDialog.kt): a floating white pill above every page and window.
        AppToastHost()
        // On an iPhone's Safari only: how to put the app on the Home Screen (InstallHint.kt).
        InstallHintHost()
        // Web on iPhone only: "<file> is ready — Share / Open" when Safari wanted a fresh tap (ReadyFile.kt).
        ReadyFileHost()
    }
}
