package com.zamzamint.ims.platform

import com.zamzamint.ims.*

import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.platform.time.Locale
import org.jetbrains.compose.resources.StringResource

/*
 * App texts (WEB-IPHONE-PLAN.md §2). The strings.xml files are Android's own, unchanged; this file
 * gives them Android's exact behaviour on both platforms:
 *  - Android escapes (\' \" \n \\ \uXXXX) are resolved;
 *  - format arguments follow java.util.Formatter (%1$s, %d, %.1f, %%), and numbers (%d, %f) get
 *    Bangla digits in Bangla, as Android's Resources.getString(id, args) does.
 * Screens import stringResource from here instead of androidx.compose.ui.res.
 */

/** The text of [resource] in the app's language (androidx.compose.ui.res.stringResource). */
@Composable
fun stringResource(resource: StringResource): String = Strings.get(resource)

/** The formatted text of [resource] (androidx.compose.ui.res.stringResource(id, args)). */
@Composable
fun stringResource(resource: StringResource, vararg formatArgs: Any): String = Strings.get(resource, *formatArgs)

/**
 * All texts of the current language, loaded once (and again on a language change) so that code
 * outside a screen (button actions, toasts, share texts) can read them at once: Strings.get(R.string.x).
 */
object Strings {
    private var texts by mutableStateOf<Map<String, String>>(emptyMap())
    private var loadedFor: String? = null

    val isLoaded: Boolean get() = texts.isNotEmpty()

    /**
     * Loads every text of [language] ("en" or "bn") once, and again after a language change.
     * Reads the compiled text files directly (English first, then Bangla on top), so a text that
     * has no Bangla yet shows in English, as on Android, whatever language the phone or browser uses.
     */
    suspend fun load(language: String) {
        if (loadedFor == language && texts.isNotEmpty()) return
        val out = HashMap<String, String>(4096)
        readTexts("values/strings.commonMain.cvr", out)
        if (language == "bn") readTexts("values-bn/strings.commonMain.cvr", out)
        texts = out
        loadedFor = language
    }

    @OptIn(kotlin.io.encoding.ExperimentalEncodingApi::class)
    private suspend fun readTexts(path: String, into: MutableMap<String, String>) {
        val file = runCatching { R.readBytes(path) }.getOrNull() ?: return
        for (line in file.decodeToString().lineSequence()) {
            // Each line: string|<key>|<base64 of the text as written in strings.xml>
            val first = line.indexOf('|')
            val second = line.indexOf('|', first + 1)
            if (first < 0 || second < 0 || line.substring(0, first) != "string") continue
            val text = kotlin.io.encoding.Base64.decode(line.substring(second + 1)).decodeToString()
            into[line.substring(first + 1, second)] = unescapeAndroid(text)
        }
    }

    /** context.getString(R.string.x). */
    fun get(resource: StringResource): String = texts[resource.key] ?: resource.key

    /** context.getString(R.string.x, args). */
    fun get(resource: StringResource, vararg formatArgs: Any): String =
        javaFormat(Locale.getDefault(), get(resource), *formatArgs)
}

/** Android resource escapes → characters (aapt does this when building an Android app). */
internal fun unescapeAndroid(text: String): String {
    if (!text.contains('\\')) return text
    val sb = StringBuilder(text.length)
    var i = 0
    while (i < text.length) {
        val c = text[i]
        if (c == '\\' && i + 1 < text.length) {
            val n = text[i + 1]
            when (n) {
                'n' -> { sb.append('\n'); i += 2 }
                't' -> { sb.append('\t'); i += 2 }
                'u' -> {
                    val hex = text.substring(i + 2, minOf(i + 6, text.length))
                    val code = hex.toIntOrNull(16)
                    if (hex.length == 4 && code != null) { sb.append(code.toChar()); i += 6 } else { sb.append(n); i += 2 }
                }
                else -> { sb.append(n); i += 2 } // \' \" \\ \@ \?
            }
        } else {
            sb.append(c); i++
        }
    }
    return sb.toString()
}

private val banglaDigits = charArrayOf('০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯')

private fun localize(digits: String, locale: Locale): String =
    if (locale.language != "bn") digits else buildString { for (ch in digits) append(if (ch in '0'..'9') banglaDigits[ch - '0'] else ch) }

/**
 * java.util.Formatter for the conversions the app uses: s S d f x X c b and %% %n, with argument
 * index (1$), flags (- 0 , +), width and precision. [locale] "bn" gives Bangla digits for d and f.
 */
fun javaFormat(locale: Locale?, format: String, vararg args: Any?): String {
    val l = locale ?: Locale.getDefault()
    val spec = Regex("%(\\d+\\$)?([-#+ 0,(]*)?(\\d+)?(\\.\\d+)?([a-zA-Z%])")
    val sb = StringBuilder()
    var last = 0
    var ordinary = 0
    for (m in spec.findAll(format)) {
        sb.append(format, last, m.range.first)
        last = m.range.last + 1
        val (indexText, flags, widthText, precisionText, conv) = m.destructured
        if (conv == "%") { sb.append('%'); continue }
        if (conv == "n") { sb.append('\n'); continue }
        val arg = if (indexText.isNotEmpty()) args.getOrNull(indexText.dropLast(1).toInt() - 1) else args.getOrNull(ordinary++)
        val precision = precisionText.drop(1).toIntOrNull()
        var text = when (conv) {
            "s", "S" -> (arg?.toString() ?: "null").let { if (precision != null) it.take(precision) else it }.let { if (conv == "S") it.uppercase() else it }
            "b", "B" -> (arg != null && arg != false).toString()
            "c" -> arg.toString()
            "d" -> {
                val n = arg.toString()
                val grouped = if (flags.contains(',')) groupThousands(n) else n
                localize(if (flags.contains('+') && !n.startsWith("-")) "+$grouped" else grouped, l)
            }
            "x", "X" -> when (arg) {
                is Byte -> (arg.toInt() and 0xFF).toString(16)
                is Short -> (arg.toInt() and 0xFFFF).toString(16)
                is Int -> arg.toUInt().toString(16)
                is Long -> arg.toULong().toString(16)
                else -> arg.toString()
            }.let { if (conv == "X") it.uppercase() else it }
            "f" -> {
                val v = when (arg) {
                    is BigDecimal -> arg.setScale(precision ?: 6, RoundingMode.HALF_UP).toPlainString()
                    is Number -> arg.toDouble().toBigDecimal().setScale(precision ?: 6, RoundingMode.HALF_UP).toPlainString()
                    else -> arg.toString()
                }
                val grouped = if (flags.contains(',')) groupThousands(v.substringBefore('.')) + (if (v.contains('.')) "." + v.substringAfter('.') else "") else v
                localize(grouped, l)
            }
            else -> m.value
        }
        val width = widthText.toIntOrNull()
        if (width != null && text.length < width) {
            text = when {
                flags.contains('-') -> text.padEnd(width)
                flags.contains('0') -> {
                    val neg = text.startsWith("-")
                    val body = if (neg) text.drop(1) else text
                    val zero = if (l.language == "bn" && conv in setOf("d", "f")) '০' else '0'
                    (if (neg) "-" else "") + body.padStart(width - (if (neg) 1 else 0), zero)
                }
                else -> text.padStart(width)
            }
        }
        sb.append(text)
    }
    sb.append(format, last, format.length)
    return sb.toString()
}

private fun groupThousands(n: String): String {
    val neg = n.startsWith("-")
    val digits = if (neg) n.drop(1) else n
    val grouped = digits.reversed().chunked(3).joinToString(",").reversed()
    return if (neg) "-$grouped" else grouped
}

/** String.format(format, args) — java's, with the app's language. */
fun String.Companion.format(format: String, vararg args: Any?): String = javaFormat(null, format, *args)

/** String.format(locale, format, args). */
fun String.Companion.format(locale: Locale, format: String, vararg args: Any?): String = javaFormat(locale, format, *args)

/** "%02x".format(b) etc. */
fun String.format(vararg args: Any?): String = javaFormat(null, this, *args)

/** The language the texts are loaded for; the root waits for it. */
internal val currentTextsLanguage: String get() = AppLanguage.activeTag
