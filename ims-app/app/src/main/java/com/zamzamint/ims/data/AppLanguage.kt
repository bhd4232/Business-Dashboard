package com.zamzamint.ims.data

import android.app.Activity
import android.app.LocaleManager
import android.content.Context
import android.content.ContextWrapper
import android.content.res.Configuration
import android.os.Build
import android.os.LocaleList
import java.util.Locale

/**
 * In-app language switch (বাংলা / English) that works on every Android version (minSdk 26+).
 *
 * - Android 13+ (API 33+): uses the platform [LocaleManager] per-app locales and keeps
 *   [Locale.setDefault] + [activeTag] in sync so Retrofit's `Accept-Language` header and
 *   Bangla digit formatting follow the user's choice immediately.
 * - Android 8–12 (API 26–32): persists the chosen tag in SharedPreferences, wraps
 *   [com.zamzamint.ims.MainActivity.attachBaseContext] with a localized [Configuration],
 *   updates [Locale.setDefault] + [activeTag], and recreates the activity.
 */
object AppLanguage {
    private const val PREFS = "ims_language"
    private const val KEY_LANG = "lang"

    @Volatile
    var activeTag: String = Locale.getDefault().language.takeIf { it == "bn" || it == "en" } ?: "en"
        private set

    fun isBangla(context: Context): Boolean = current(context) == "bn"

    fun current(context: Context): String {
        val tag = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val manager = context.getSystemService(LocaleManager::class.java)
            manager?.applicationLocales?.takeIf { !it.isEmpty }?.get(0)?.language
                ?: context.resources.configuration.locales.get(0).language
        } else {
            savedTag(context) ?: context.resources.configuration.locales.get(0).language
        }
        val normalized = if (tag == "bn") "bn" else "en"
        activeTag = normalized
        return normalized
    }

    fun set(context: Context, tag: String) {
        val normalized = if (tag == "bn") "bn" else "en"
        if (current(context) == normalized) return
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .edit()
            .putString(KEY_LANG, normalized)
            .commit()
        activeTag = normalized
        AppCache.clear()
        Locale.setDefault(Locale.forLanguageTag(normalized))
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            context.getSystemService(LocaleManager::class.java)?.applicationLocales =
                LocaleList.forLanguageTags(normalized)
        } else {
            context.findActivity()?.recreate()
        }
    }

    /** Wraps the activity base context so Android 8–12 honours the saved in-app language. */
    fun wrapContext(base: Context): Context {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val lang = base.resources.configuration.locales.get(0).language
            val normalized = if (lang == "bn") "bn" else "en"
            activeTag = normalized
            Locale.setDefault(Locale.forLanguageTag(normalized))
            return base
        }
        val saved = savedTag(base)
        if (saved == null) {
            val lang = base.resources.configuration.locales.get(0).language
            activeTag = if (lang == "bn") "bn" else "en"
            return base
        }
        val locale = Locale.forLanguageTag(saved)
        activeTag = saved
        Locale.setDefault(locale)
        val config = Configuration(base.resources.configuration)
        config.setLocale(locale)
        config.setLocales(LocaleList(locale))
        return base.createConfigurationContext(config)
    }

    fun syncDefaultLocale(context: Context) {
        val tag = current(context)
        Locale.setDefault(Locale.forLanguageTag(tag))
    }

    private fun savedTag(context: Context): String? =
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getString(KEY_LANG, null)
            ?.takeIf { it == "bn" || it == "en" }

    private tailrec fun Context.findActivity(): Activity? = when (this) {
        is Activity -> this
        is ContextWrapper -> baseContext.findActivity()
        else -> null
    }
}
