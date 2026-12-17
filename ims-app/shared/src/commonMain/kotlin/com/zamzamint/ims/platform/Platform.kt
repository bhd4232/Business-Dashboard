package com.zamzamint.ims.platform

import kotlinx.coroutines.CoroutineDispatcher

/*
 * What the app asks of the phone (Android) or the browser (iPhone web app), WEB-IPHONE-PLAN.md §2.
 * Screens call these instead of android.* so the same code runs on both.
 */

/** True in the web app (iPhone / browser), false on Android. */
expect val isWeb: Boolean

/** Milliseconds since 1970 (System.currentTimeMillis()). */
expect fun nowMillis(): Long

/** Dispatchers.IO on Android; the web has one thread, so the default dispatcher. */
expect val IoDispatcher: CoroutineDispatcher

/** `synchronized(lock) { }` on Android; the web runs one thread, so the block simply runs. */
expect inline fun <T> locked(lock: Any, block: () -> T): T

/** A random id (UUID text). */
expect fun randomId(): String

/** "ZamZamOne/0.1.0 (Android 15; Pixel 8)" / "ZamZamOne/0.1.0 (Web; iPhone)": what the sign-in protection sees. */
expect fun appUserAgent(version: String): String

/** "Google Pixel 8" / "iPhone (web)": the name of this device on the server's device list. */
expect fun deviceName(): String

/**
 * Small saved values outside the session (install id, known-device token, language).
 * Android: the same SharedPreferences files as before ("device", "ims_language"); web: localStorage.
 */
expect object Prefs {
    fun get(file: String, key: String): String?
    fun put(file: String, key: String, value: String?)
    /** A whole number ([default] when none is kept); Android keeps it as a Long, as before. */
    fun getLong(file: String, key: String, default: Long): Long
    fun putLong(file: String, key: String, value: Long)
    /** A set of texts; Android keeps it as a string set, as before. */
    fun getStrings(file: String, key: String): Set<String>
    fun putStrings(file: String, key: String, value: Set<String>)
}

/**
 * The signed-in session (token + user). Android: the same DataStore ("session") as before, so a phone
 * that updates stays signed in; web: localStorage.
 */
expect object SessionStore {
    suspend fun read(): Map<String, String>
    suspend fun write(values: Map<String, String?>)
    suspend fun clear()
}

/**
 * Keeps the sign-in token sealed on the device. Android: AES key in the Android Keystore (unchanged);
 * web: the browser keeps it in this site's own storage (a page cannot hold a hardware key).
 */
expect object TokenCipher {
    fun encrypt(plain: String): String
    fun decrypt(stored: String): String?
}

/** Opens a web link (or wa.me) in the browser / the right app. */
expect fun openUrl(url: String)

/** Opens the dialler with [number] filled in (nothing is dialled without the person). */
expect fun dialNumber(number: String)

/** Opens the mail app to write to [to]. */
expect fun composeEmail(to: String, subject: String? = null, body: String? = null)

/** Shares a text (WhatsApp, Messenger, mail …); [title] heads the chooser where the platform has one. */
expect fun shareText(text: String, subject: String? = null, title: String? = null): Boolean

/**
 * Opens a downloaded file with something that can show it (PDF viewer, Word, image viewer).
 * Returns false when nothing can open it (the caller shows its own message).
 */
expect suspend fun openFile(bytes: ByteArray, fileName: String, mime: String): Boolean

/** Shares a file (WhatsApp, mail, Drive …). Web: the share sheet, or a download where sharing files is not possible. */
expect suspend fun shareFile(bytes: ByteArray, fileName: String, mime: String, title: String? = null, text: String? = null): Boolean

/** Saves a file to the phone's Downloads (Android) / the browser's downloads (web). */
expect suspend fun saveFile(bytes: ByteArray, fileName: String, mime: String): Boolean

/** "application/pdf" for "x.pdf", etc. */
fun mimeFor(fileName: String): String = when (fileName.substringAfterLast('.', "").lowercase()) {
    "pdf" -> "application/pdf"
    "jpg", "jpeg" -> "image/jpeg"
    "png" -> "image/png"
    "webp" -> "image/webp"
    "gif" -> "image/gif"
    "doc" -> "application/msword"
    "docx" -> "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
    "xls" -> "application/vnd.ms-excel"
    "xlsx" -> "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
    "csv" -> "text/csv"
    "txt" -> "text/plain"
    "zip" -> "application/zip"
    else -> "application/octet-stream"
}

/** "pdf" for "application/pdf" (MimeTypeMap.getExtensionFromMimeType). */
fun extensionFor(mime: String?): String? = when (mime?.substringBefore(';')?.trim()?.lowercase()) {
    "application/pdf" -> "pdf"
    "image/jpeg", "image/jpg" -> "jpg"
    "image/png" -> "png"
    "image/webp" -> "webp"
    "image/gif" -> "gif"
    "application/msword" -> "doc"
    "application/vnd.openxmlformats-officedocument.wordprocessingml.document" -> "docx"
    "application/vnd.ms-excel" -> "xls"
    "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" -> "xlsx"
    "text/csv" -> "csv"
    "text/plain" -> "txt"
    "application/zip" -> "zip"
    else -> null
}

/** The HTTP client: OkHttp on Android (15 s to connect, 30 s to read, as before); the browser's fetch on the web. */
expect fun createHttpClient(): io.ktor.client.HttpClient

/**
 * The ERP's address. Android: the build's imsApiBaseUrl. Web: the site the app is served from
 * (same origin, so no cross-site rules), unless a build gives one.
 */
expect fun apiBaseUrl(): String

/**
 * This device's push token for the ERP, or null when push is not available.
 * Android: Firebase (only in a build with google-services.json). Web: none yet (Phase 3, web push).
 */
expect suspend fun pushToken(): String?

/** Removes downloaded papers kept on the device (on sign-out: they belong to the person who left). */
expect fun clearDownloadedFiles()

/** Removes the copies the camera and the picture picker wrote for an upload (Android cache; nothing on the web). */
expect fun forgetPhotoCopies()

/** Where [shareFileTo] sends a file. */
enum class ShareTarget {
    /** Every app (the share sheet). */
    Any,
    /** WhatsApp, then WhatsApp Business, then the share sheet. */
    WhatsApp,
    /** Only mail apps, where the person picks the account. */
    Email,
}

/**
 * Shares a file to [target], with [subject] and [text] filled in where the app takes them.
 * Web: the iPhone share sheet (Mail and WhatsApp are on it), or a download where sharing files is not possible.
 * Returns false when nothing can take it (the caller shows its own message).
 */
expect suspend fun shareFileTo(
    target: ShareTarget,
    bytes: ByteArray,
    fileName: String,
    mime: String,
    subject: String? = null,
    text: String? = null,
    title: String? = null,
): Boolean
