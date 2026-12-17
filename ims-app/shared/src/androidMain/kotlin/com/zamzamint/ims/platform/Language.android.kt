package com.zamzamint.ims.platform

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
 *   [Locale.setDefault] in sync so the API's `Accept-Language` header and
 *   Bangla digit formatting follow the user's choice immediately.
 * - Android 8–12 (API 26–32): persists the chosen tag in SharedPreferences, wraps
 *   MainActivity.attachBaseContext with a localized [Configuration] ([wrapContext]),
 *   updates [Locale.setDefault], and recreates the activity.
 */
actual object PlatformLanguage {
    private const val PREFS = "ims_language"
    private const val KEY_LANG = "lang"

    actual fun initialTag(): String = Locale.getDefault().language.takeIf { it == "bn" || it == "en" } ?: "en"

    actual fun current(): String {
        val context = AndroidPlatform.context
        val tag = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val manager = context.getSystemService(LocaleManager::class.java)
            manager?.applicationLocales?.takeIf { !it.isEmpty }?.get(0)?.language
                ?: (AndroidPlatform.activity ?: context).resources.configuration.locales.get(0).language
        } else {
            savedTag(context) ?: (AndroidPlatform.activity ?: context).resources.configuration.locales.get(0).language
        }
        return if (tag == "bn") "bn" else "en"
    }

    actual fun apply(tag: String) {
        val context = AndroidPlatform.context
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .edit()
            .putString(KEY_LANG, tag)
            .commit()
        Locale.setDefault(Locale.forLanguageTag(tag))
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            context.getSystemService(LocaleManager::class.java)?.applicationLocales = LocaleList.forLanguageTags(tag)
        } else {
            AndroidPlatform.activity?.recreate()
        }
    }

    /** Wraps the activity base context so Android 8–12 honours the saved in-app language. */
    fun wrapContext(base: Context): Context {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val lang = base.resources.configuration.locales.get(0).language
            val normalized = if (lang == "bn") "bn" else "en"
            Locale.setDefault(Locale.forLanguageTag(normalized))
            return base
        }
        val saved = savedTag(base) ?: return base
        val locale = Locale.forLanguageTag(saved)
        Locale.setDefault(locale)
        val config = Configuration(base.resources.configuration)
        config.setLocale(locale)
        config.setLocales(LocaleList(locale))
        return base.createConfigurationContext(config)
    }

    /** Keeps Locale.getDefault() on the app's language at every start. */
    fun syncDefaultLocale() {
        Locale.setDefault(Locale.forLanguageTag(current()))
    }

    private fun savedTag(context: Context): String? =
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getString(KEY_LANG, null)
            ?.takeIf { it == "bn" || it == "en" }

    @Suppress("unused")
    private tailrec fun Context.findActivity(): Activity? = when (this) {
        is Activity -> this
        is ContextWrapper -> baseContext.findActivity()
        else -> null
    }
}
