package com.zamzamint.ims.platform

import android.annotation.SuppressLint
import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.MediaStore
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import androidx.core.content.FileProvider
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.withContext
import java.io.File
import java.lang.ref.WeakReference
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/**
 * The Android app hands its context to the shared code at start (MainActivity, ImsPushService).
 * [activity] is the screen on top, used to start other apps the way the screens did before.
 */
@SuppressLint("StaticFieldLeak")
object AndroidPlatform {
    lateinit var context: Context
        private set
    private var activityRef: WeakReference<Activity>? = null
    val activity: Activity? get() = activityRef?.get()

    fun init(context: Context) {
        this.context = context.applicationContext
    }

    fun attach(activity: Activity) {
        init(activity)
        activityRef = WeakReference(activity)
    }

    /** The FileProvider of the app (`${applicationId}.files`, res/xml/file_paths.xml). */
    fun uriFor(file: File): Uri = FileProvider.getUriForFile(context, context.packageName + ".files", file)

    /** Starts [intent] from the screen on top (or as a new task when there is none). */
    fun start(intent: Intent): Boolean {
        val host = activity
        return try {
            if (host != null) host.startActivity(intent) else context.startActivity(intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
            true
        } catch (_: ActivityNotFoundException) {
            false
        } catch (_: SecurityException) {
            false
        }
    }
}

actual val isWeb: Boolean = false

actual fun nowMillis(): Long = System.currentTimeMillis()

actual val IoDispatcher: CoroutineDispatcher = Dispatchers.IO

actual inline fun <T> locked(lock: Any, block: () -> T): T = synchronized(lock, block)

actual fun randomId(): String = java.util.UUID.randomUUID().toString()

actual fun appUserAgent(version: String): String = "ZamZamOne/$version (Android ${Build.VERSION.RELEASE}; ${Build.MODEL})"

actual fun deviceName(): String = "${Build.MANUFACTURER} ${Build.MODEL}".trim()

actual object Prefs {
    actual fun get(file: String, key: String): String? =
        AndroidPlatform.context.getSharedPreferences(file, Context.MODE_PRIVATE).getString(key, null)

    actual fun put(file: String, key: String, value: String?) {
        AndroidPlatform.context.getSharedPreferences(file, Context.MODE_PRIVATE).edit().apply {
            if (value == null) remove(key) else putString(key, value)
        }.commit()
    }

    private fun prefs(file: String) = AndroidPlatform.context.getSharedPreferences(file, Context.MODE_PRIVATE)

    actual fun getLong(file: String, key: String, default: Long): Long = prefs(file).getLong(key, default)

    actual fun putLong(file: String, key: String, value: Long) {
        prefs(file).edit().putLong(key, value).apply()
    }

    actual fun getStrings(file: String, key: String): Set<String> = prefs(file).getStringSet(key, emptySet()).orEmpty()

    actual fun putStrings(file: String, key: String, value: Set<String>) {
        prefs(file).edit().putStringSet(key, value).apply()
    }
}

private val Context.sessionStore by preferencesDataStore(name = "session")

actual object SessionStore {
    actual suspend fun read(): Map<String, String> =
        AndroidPlatform.context.sessionStore.data.first().asMap().entries
            .mapNotNull { (k, v) -> (v as? String)?.let { k.name to it } }.toMap()

    actual suspend fun write(values: Map<String, String?>) {
        AndroidPlatform.context.sessionStore.edit { prefs ->
            values.forEach { (k, v) -> if (v == null) prefs.remove(stringPreferencesKey(k)) else prefs[stringPreferencesKey(k)] = v }
        }
    }

    actual suspend fun clear() {
        AndroidPlatform.context.sessionStore.edit { it.clear() }
    }
}

/**
 * Keeps the sign-in token encrypted on the phone (TRD.md §3, before Play Store).
 *
 * The AES-256 key lives in the Android Keystore and never leaves it; only
 * "IV + ciphertext" (Base64) is written to the app's DataStore. If the key is
 * lost (backup restored on another phone, Keystore reset) [decrypt] returns
 * null and the person simply signs in again.
 */
actual object TokenCipher {
    private const val KEYSTORE = "AndroidKeyStore"
    private const val ALIAS = "ims_session_token_key"
    private const val TRANSFORMATION = "AES/GCM/NoPadding"
    private const val IV_BYTES = 12
    private const val TAG_BITS = 128

    actual fun encrypt(plain: String): String {
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.ENCRYPT_MODE, key())
        val iv = cipher.iv
        val sealed = cipher.doFinal(plain.toByteArray(Charsets.UTF_8))
        return Base64.encodeToString(iv + sealed, Base64.NO_WRAP)
    }

    actual fun decrypt(stored: String): String? = runCatching {
        val bytes = Base64.decode(stored, Base64.NO_WRAP)
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.DECRYPT_MODE, existingKey() ?: return null, GCMParameterSpec(TAG_BITS, bytes, 0, IV_BYTES))
        String(cipher.doFinal(bytes, IV_BYTES, bytes.size - IV_BYTES), Charsets.UTF_8)
    }.getOrNull()

    private fun existingKey(): SecretKey? {
        val store = KeyStore.getInstance(KEYSTORE).apply { load(null) }
        return (store.getEntry(ALIAS, null) as? KeyStore.SecretKeyEntry)?.secretKey
    }

    private fun key(): SecretKey = existingKey() ?: KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, KEYSTORE).run {
        init(
            KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setKeySize(256)
                .build(),
        )
        generateKey()
    }
}

actual fun openUrl(url: String) {
    AndroidPlatform.start(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
}

actual fun dialNumber(number: String) {
    AndroidPlatform.start(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$number")))
}

actual fun composeEmail(to: String, subject: String?, body: String?) {
    val intent = Intent(Intent.ACTION_SENDTO, Uri.parse("mailto:")).putExtra(Intent.EXTRA_EMAIL, arrayOf(to))
    subject?.let { intent.putExtra(Intent.EXTRA_SUBJECT, it) }
    body?.let { intent.putExtra(Intent.EXTRA_TEXT, it) }
    AndroidPlatform.start(intent)
}

actual fun shareText(text: String, subject: String?, title: String?): Boolean {
    val send = Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, text)
    subject?.let { send.putExtra(Intent.EXTRA_SUBJECT, it) }
    return AndroidPlatform.start(Intent.createChooser(send, title))
}

/** Writes [bytes] to the app's private cache ("documents/", shared read-only through the FileProvider). */
private suspend fun cacheFile(bytes: ByteArray, fileName: String): File = withContext(Dispatchers.IO) {
    val dir = File(AndroidPlatform.context.cacheDir, "documents").apply { mkdirs() }
    File(dir, fileName.replace(Regex("[\\\\/:*?\"<>|\\x00-\\x1f]"), "_").trim().ifBlank { "file" }).apply { writeBytes(bytes) }
}

actual suspend fun openFile(bytes: ByteArray, fileName: String, mime: String): Boolean {
    val file = cacheFile(bytes, fileName)
    val intent = Intent(Intent.ACTION_VIEW).setDataAndType(AndroidPlatform.uriFor(file), mime).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    return AndroidPlatform.start(intent)
}

actual suspend fun shareFile(bytes: ByteArray, fileName: String, mime: String, title: String?, text: String?): Boolean =
    shareFileTo(ShareTarget.Any, bytes, fileName, mime, null, text, title)

actual suspend fun shareFileTo(
    target: ShareTarget,
    bytes: ByteArray,
    fileName: String,
    mime: String,
    subject: String?,
    text: String?,
    title: String?,
): Boolean {
    val file = cacheFile(bytes, fileName)
    val uri = AndroidPlatform.uriFor(file)
    fun send(): Intent = Intent(Intent.ACTION_SEND).apply {
        type = mime
        putExtra(Intent.EXTRA_STREAM, uri)
        subject?.let { putExtra(Intent.EXTRA_SUBJECT, it) }
        text?.let { putExtra(Intent.EXTRA_TEXT, it) }
        clipData = android.content.ClipData.newRawUri(fileName, uri)
        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    }
    fun chooser(intent: Intent) = Intent.createChooser(intent, title).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    return when (target) {
        ShareTarget.Any -> AndroidPlatform.start(chooser(send()))
        ShareTarget.WhatsApp -> listOf("com.whatsapp", "com.whatsapp.w4b").any { pkg -> AndroidPlatform.start(send().setPackage(pkg)) } ||
            AndroidPlatform.start(chooser(send()))
        // Only mail apps: the selector limits the list to apps that open "mailto:"; else every app.
        ShareTarget.Email -> AndroidPlatform.start(chooser(send().apply { selector = Intent(Intent.ACTION_SENDTO, Uri.parse("mailto:")) })) ||
            AndroidPlatform.start(chooser(send()))
    }
}

actual suspend fun saveFile(bytes: ByteArray, fileName: String, mime: String): Boolean = withContext(Dispatchers.IO) {
    runCatching {
        if (Build.VERSION.SDK_INT >= 29) {
            val values = ContentValues().apply {
                put(MediaStore.Downloads.DISPLAY_NAME, fileName)
                put(MediaStore.Downloads.MIME_TYPE, mime)
            }
            val resolver = AndroidPlatform.context.contentResolver
            val uri = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values) ?: return@runCatching false
            resolver.openOutputStream(uri)?.use { it.write(bytes) } != null
        } else {
            false
        }
    }.getOrDefault(false)
}

actual fun createHttpClient(): io.ktor.client.HttpClient = io.ktor.client.HttpClient(io.ktor.client.engine.okhttp.OkHttp) {
    expectSuccess = false
    engine {
        config {
            connectTimeout(15, java.util.concurrent.TimeUnit.SECONDS)
            readTimeout(30, java.util.concurrent.TimeUnit.SECONDS)
        }
    }
}

actual fun apiBaseUrl(): String = com.zamzamint.ims.BuildConfig.API_BASE_URL

actual suspend fun pushToken(): String? {
    if (com.google.firebase.FirebaseApp.getApps(AndroidPlatform.context).isEmpty()) return null
    return kotlinx.coroutines.suspendCancellableCoroutine { cont ->
        com.google.firebase.messaging.FirebaseMessaging.getInstance().token
            .addOnCompleteListener { t -> cont.resumeWith(Result.success(if (t.isSuccessful) t.result else null)) }
    }
}

actual fun clearDownloadedFiles() {
    File(AndroidPlatform.context.cacheDir, "documents").deleteRecursively()
    // The photos the camera wrote for a post, an update or a scan belong to the person who signed
    // out too (security check 2026-12-16: they stayed on the phone).
    File(AndroidPlatform.context.cacheDir, "photos").deleteRecursively()
}

actual fun forgetPhotoCopies() {
    File(AndroidPlatform.context.cacheDir, "photos").listFiles()
        ?.filter { it.name.startsWith("photo-") || it.name.startsWith("upload-") }
        ?.forEach { it.delete() }
}
