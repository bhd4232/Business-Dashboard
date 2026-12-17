@file:OptIn(ExperimentalWasmJsInterop::class)

package com.zamzamint.ims.platform

import kotlinx.browser.localStorage
import kotlinx.browser.window
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.await
import org.khronos.webgl.Int8Array
import org.khronos.webgl.Uint8Array
import org.khronos.webgl.get
import org.khronos.webgl.set
import kotlin.js.Promise

actual val isWeb: Boolean = true

actual fun nowMillis(): Long = jsNow().toLong()

private fun jsNow(): Double = js("Date.now()")

actual val IoDispatcher: CoroutineDispatcher = Dispatchers.Default

actual inline fun <T> locked(lock: Any, block: () -> T): T = block()

private fun jsRandomUuid(): String = js(
    "(globalThis.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c){var r=Math.random()*16|0;return (c=='x'?r:(r&0x3|0x8)).toString(16);})",
)

actual fun randomId(): String = jsRandomUuid()

private fun jsDeviceKind(): String = js(
    "(function(){var u=navigator.userAgent||'';if(/iPhone/.test(u))return 'iPhone';if(/iPad/.test(u)||(/Macintosh/.test(u)&&navigator.maxTouchPoints>1))return 'iPad';if(/Android/.test(u))return 'Android';if(/Mac/.test(u))return 'Mac';if(/Windows/.test(u))return 'Windows';return 'Browser';})()",
)

actual fun appUserAgent(version: String): String = "ZamZamOne/$version (Web; ${jsDeviceKind()})"

actual fun deviceName(): String = "${jsDeviceKind()} (web)"

actual object Prefs {
    private fun k(file: String, key: String) = "zz.$file.$key"
    actual fun get(file: String, key: String): String? = localStorage.getItem(k(file, key))
    actual fun put(file: String, key: String, value: String?) {
        if (value == null) localStorage.removeItem(k(file, key)) else localStorage.setItem(k(file, key), value)
    }

    actual fun getLong(file: String, key: String, default: Long): Long = get(file, key)?.toLongOrNull() ?: default

    actual fun putLong(file: String, key: String, value: Long) = put(file, key, value.toString())

    /** Kept as one line per value. */
    actual fun getStrings(file: String, key: String): Set<String> =
        get(file, key)?.split('\n')?.filter { it.isNotEmpty() }?.toSet().orEmpty()

    actual fun putStrings(file: String, key: String, value: Set<String>) = put(file, key, value.joinToString("\n"))
}

actual object SessionStore {
    private const val PREFIX = "zz.session."

    actual suspend fun read(): Map<String, String> {
        val out = mutableMapOf<String, String>()
        for (i in 0 until localStorage.length) {
            val key = localStorage.key(i) ?: continue
            if (key.startsWith(PREFIX)) localStorage.getItem(key)?.let { out[key.removePrefix(PREFIX)] = it }
        }
        return out
    }

    actual suspend fun write(values: Map<String, String?>) {
        values.forEach { (k, v) -> if (v == null) localStorage.removeItem(PREFIX + k) else localStorage.setItem(PREFIX + k, v) }
    }

    actual suspend fun clear() {
        val keys = (0 until localStorage.length).mapNotNull { localStorage.key(it) }.filter { it.startsWith(PREFIX) }
        keys.forEach { localStorage.removeItem(it) }
    }
}

/** A web page cannot hold a hardware key: the token stays in this site's own storage, readable by this site only. */
actual object TokenCipher {
    actual fun encrypt(plain: String): String = plain
    actual fun decrypt(stored: String): String? = stored
}

actual fun openUrl(url: String) {
    // tel: / mailto: / wa.me open their app from the same tab; web pages open in a new tab.
    if (url.startsWith("http")) window.open(url, "_blank") else window.location.href = url
}

actual fun dialNumber(number: String) {
    window.location.href = "tel:$number"
}

private fun encode(text: String): String = jsEncode(text)
private fun jsEncode(text: String): String = js("encodeURIComponent(text)")

actual fun composeEmail(to: String, subject: String?, body: String?) {
    val query = listOfNotNull(subject?.let { "subject=" + encode(it) }, body?.let { "body=" + encode(it) }).joinToString("&")
    window.location.href = "mailto:$to" + if (query.isNotEmpty()) "?$query" else ""
}

private fun jsCanShare(): Boolean = js("typeof navigator.share === 'function'")
private fun jsShareText(text: String, title: String?): Promise<JsAny?> = js("navigator.share(title ? {text: text, title: title} : {text: text})")

actual fun shareText(text: String, subject: String?, title: String?): Boolean {
    if (!jsCanShare()) return false
    runCatching { jsShareText(text, subject) }
    return true
}

/** Kotlin bytes → a JS Uint8Array (copied once). */
internal fun ByteArray.toUint8Array(): Uint8Array {
    val out = Int8Array(size)
    for (i in indices) out[i] = this[i]
    return Uint8Array(out.buffer)
}

/** A JS Uint8Array → Kotlin bytes. */
internal fun Uint8Array.toByteArray(): ByteArray {
    val view = Int8Array(buffer, byteOffset, length)
    return ByteArray(length) { view[it] }
}

private fun jsBlobUrl(data: Uint8Array, mime: String): String = js("URL.createObjectURL(new Blob([data], {type: mime}))")
private fun jsRevokeLater(url: String) { js("setTimeout(function(){ URL.revokeObjectURL(url); }, 60000)") }
private fun jsDownload(url: String, name: String) {
    js("(function(){var a=document.createElement('a');a.href=url;a.download=name;a.rel='noopener';document.body.appendChild(a);a.click();a.remove();})()")
}
private fun jsOpenTab(url: String): Boolean = js("!!window.open(url, '_blank')")
private fun jsCanShareFile(data: Uint8Array, name: String, mime: String): Boolean = js(
    "(function(){try{var f=new File([data], name, {type: mime});return !!(navigator.canShare && navigator.canShare({files:[f]}));}catch(e){return false;}})()",
)
/** Resolves "ok", "cancel" (the person closed the share sheet) or "blocked" (Safari wanted a fresh tap). */
private fun jsShareFile(data: Uint8Array, name: String, mime: String, title: String?, text: String?): Promise<JsString> = js(
    "(function(){try{var f=new File([data], name, {type: mime});var d={files:[f]};if(title)d.title=title;if(text)d.text=text;" +
        "return navigator.share(d).then(function(){return 'ok';},function(e){return (e&&e.name==='NotAllowedError')?'blocked':'cancel';});}" +
        "catch(e){return Promise.resolve('blocked');}})()",
)

actual suspend fun openFile(bytes: ByteArray, fileName: String, mime: String): Boolean {
    val url = jsBlobUrl(bytes.toUint8Array(), mime)
    // PDFs and pictures open in Safari's own viewer (with its Share button); other files download.
    val viewable = mime == "application/pdf" || mime.startsWith("image/") || mime.startsWith("text/")
    if (viewable && !jsOpenTab(url)) {
        // Safari blocked the new tab (no fresh tap): offer it, and the next tap opens it.
        ReadyFile.offer(fileName, ReadyFile.Kind.Open) { if (!jsOpenTab(url)) jsDownload(url, fileName) }
        jsRevokeLater(url)
        return true
    }
    if (!viewable) jsDownload(url, fileName)
    jsRevokeLater(url)
    return true
}

actual suspend fun shareFile(bytes: ByteArray, fileName: String, mime: String, title: String?, text: String?): Boolean {
    val data = bytes.toUint8Array()
    if (jsCanShareFile(data, fileName, mime)) {
        val result = runCatching { jsShareFile(data, fileName, mime, title, text).await<JsString>().toString() }.getOrDefault("cancel")
        // Safari wanted a fresh tap: "<file> is ready — Share"; that tap opens the share sheet.
        if (result == "blocked") ReadyFile.offer(fileName, ReadyFile.Kind.Share) { jsShareFile(data, fileName, mime, title, text) }
        return true
    }
    return saveFile(bytes, fileName, mime)
}

actual suspend fun shareFileTo(
    target: ShareTarget,
    bytes: ByteArray,
    fileName: String,
    mime: String,
    subject: String?,
    text: String?,
    title: String?,
): Boolean = shareFile(bytes, fileName, mime, subject ?: title, text)

actual suspend fun saveFile(bytes: ByteArray, fileName: String, mime: String): Boolean {
    val url = jsBlobUrl(bytes.toUint8Array(), mime)
    jsDownload(url, fileName)
    jsRevokeLater(url)
    return true
}

actual fun createHttpClient(): io.ktor.client.HttpClient = io.ktor.client.HttpClient(io.ktor.client.engine.js.Js) {
    expectSuccess = false
}

actual fun apiBaseUrl(): String = com.zamzamint.ims.BuildConfig.API_BASE_URL.ifBlank { window.location.origin + "/" }

actual suspend fun pushToken(): String? = null

/** The web app keeps downloads in memory only; nothing is left behind. */
actual fun clearDownloadedFiles() {}

actual fun forgetPhotoCopies() {}
