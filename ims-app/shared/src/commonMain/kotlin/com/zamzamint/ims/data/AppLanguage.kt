package com.zamzamint.ims.data

import com.zamzamint.ims.platform.*

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.zamzamint.ims.platform.PlatformLanguage

/**
 * In-app language switch (বাংলা / English), the same on Android and on the web.
 *
 * - Android: per-app locales on Android 13+, a saved choice + localized context on 8–12
 *   (PlatformLanguage in androidMain, unchanged behaviour).
 * - Web: the choice is saved in the browser and the texts are reloaded at once.
 *
 * [activeTag] follows the choice at once, so the API's `Accept-Language` header and the
 * Bangla digits (Money.digits) follow it too.
 */
object AppLanguage {
    var activeTag: String by mutableStateOf(PlatformLanguage.initialTag())
        internal set // internal: the app sets it through set(); unit tests set it directly

    fun isBangla(): Boolean = current() == "bn"

    fun current(): String {
        val normalized = if (PlatformLanguage.current() == "bn") "bn" else "en"
        if (activeTag != normalized) activeTag = normalized
        return normalized
    }

    fun set(tag: String) {
        val normalized = if (tag == "bn") "bn" else "en"
        if (current() == normalized) return
        activeTag = normalized
        AppCache.clear()
        PlatformLanguage.apply(normalized)
    }
}
