@file:OptIn(ExperimentalWasmJsInterop::class)

package com.zamzamint.ims.platform

private fun jsBrowserLanguage(): String = js("(navigator.language || 'en').toLowerCase()")
private fun jsSetCustomLocale(tag: String) { js("window.__customLocale = tag") }

/**
 * The web app keeps the choice in the browser. Compose's resources read the browser language, so
 * index.html lets `window.__customLocale` decide it (the documented Compose Multiplatform way);
 * the app root reloads the texts when the language changes.
 */
actual object PlatformLanguage {
    private const val FILE = "ims_language"
    private const val KEY = "lang"

    private fun normalized(tag: String?) = if (tag?.startsWith("bn") == true) "bn" else "en"

    actual fun initialTag(): String {
        val tag = normalized(Prefs.get(FILE, KEY) ?: jsBrowserLanguage())
        jsSetCustomLocale(tag)
        return tag
    }

    actual fun current(): String = normalized(Prefs.get(FILE, KEY) ?: jsBrowserLanguage())

    actual fun apply(tag: String) {
        Prefs.put(FILE, KEY, tag)
        jsSetCustomLocale(tag)
    }
}
