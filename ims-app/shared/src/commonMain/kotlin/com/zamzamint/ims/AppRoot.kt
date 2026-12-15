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
    if (!ready) return
    ImsTheme {
        ImsApp()
        // The app's own toast (ImsDialog.kt): a floating white pill above every page and window.
        AppToastHost()
    }
}
