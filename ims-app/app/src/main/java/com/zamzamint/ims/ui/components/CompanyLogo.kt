package com.zamzamint.ims.ui.components

import android.content.Context
import android.graphics.BitmapFactory
import android.util.LruCache
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.compose.runtime.produceState
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.async
import okhttp3.OkHttpClient
import okhttp3.Request
import java.io.File
import java.security.MessageDigest
import java.util.concurrent.TimeUnit

/**
 * A company's logo (owner 2026-12-14): the one kept in the ERP (Companies → the company →
 * "Branding and Contact"; the server sends its address). Fetched once and kept on the phone,
 * so it shows at once next time, even offline. No logo yet, or it cannot be read: the
 * company's initials. The address is public; no sign-in token is ever sent with it.
 */
@Composable
fun CompanyLogo(name: String, url: String?, size: Dp, modifier: Modifier = Modifier, corner: Dp = size * 0.3f) {
    val context = LocalContext.current
    val logo by produceState(LogoStore.peek(url), url) {
        if (value == null && !url.isNullOrBlank()) value = LogoStore.load(context, url)
    }
    val shape = RoundedCornerShape(corner)
    Box(
        modifier
            .size(size)
            .clip(shape)
            .background(Color.White)
            .border(1.dp, Color(0xFFE9ECE6), shape),
        contentAlignment = Alignment.Center,
    ) {
        val image = logo
        if (image != null) {
            Image(image, contentDescription = name, contentScale = ContentScale.Fit, modifier = Modifier.padding(size * 0.12f).size(size))
        } else {
            val initials = name.split(' ', '-').filter { it.isNotBlank() }.take(2).joinToString("") { it.take(1).uppercase() }.ifBlank { "?" }
            Box(Modifier.size(size).background(Color(0xFFF4F6F1)), contentAlignment = Alignment.Center) {
                Text(initials, fontWeight = FontWeight.ExtraBold, fontSize = (size.value * 0.34f).sp, color = Ims.Ink)
            }
        }
    }
}

/**
 * A picture from the website (a product's photo, owner 2026-12-15), fetched once and kept on the
 * phone like the logos. Draws nothing until it is loaded; [onMissing] is drawn when there is no
 * address or the picture cannot be read. The address is public; no sign-in token is sent.
 */
@Composable
fun RemoteImage(
    url: String?,
    contentDescription: String?,
    modifier: Modifier = Modifier,
    contentScale: ContentScale = ContentScale.Crop,
    side: Int = 480,
    onMissing: @Composable () -> Unit = {},
) {
    val context = LocalContext.current
    var failed by androidx.compose.runtime.remember(url) { androidx.compose.runtime.mutableStateOf(url.isNullOrBlank()) }
    val image by produceState(LogoStore.peek(url, side), url) {
        if (value == null && !url.isNullOrBlank()) {
            value = LogoStore.load(context, url, side)
            if (value == null) failed = true
        }
    }
    val loaded = image
    when {
        loaded != null -> Image(loaded, contentDescription = contentDescription, contentScale = contentScale, modifier = modifier)
        failed -> onMissing()
        else -> Box(modifier.background(Color(0xFFF2F4EF)))
    }
}

internal object LogoStore {
    private val memory = LruCache<String, ImageBitmap>(48)
    private val client by lazy {
        OkHttpClient.Builder().connectTimeout(10, TimeUnit.SECONDS).readTimeout(15, TimeUnit.SECONDS).build()
    }

    fun peek(url: String?, side: Int = 256): ImageBitmap? = url?.let { memory.get(key(it, side)) }

    private fun key(url: String, side: Int) = if (side == 256) url else "$side|$url"

    /** One download per picture at a time: ten rows with the same logo share one request (lightweight, 2026-12-16). */
    private val inFlight = java.util.concurrent.ConcurrentHashMap<String, kotlinx.coroutines.Deferred<ImageBitmap?>>()
    private val loadScope = kotlinx.coroutines.CoroutineScope(kotlinx.coroutines.SupervisorJob() + Dispatchers.IO)

    suspend fun load(context: Context, url: String, side: Int = 256): ImageBitmap? {
        memory.get(key(url, side))?.let { return it }
        val app = context.applicationContext
        val job = inFlight.computeIfAbsent(key(url, side)) {
            loadScope.async {
                try { fetch(app, url, side) } finally { inFlight.remove(key(url, side)) }
            }
        }
        return job.await()
    }

    private fun fetch(context: Context, url: String, side: Int): ImageBitmap? {
        memory.get(key(url, side))?.let { return it }
        return runCatching {
            // The cache folder, not the app's files: Android trims it when the phone runs short of
            // space, so product photos no longer pile up for ever (lightweight, 2026-12-16).
            val file = File(File(context.cacheDir, "logos"), sha1(url))
            val bytes = if (file.exists() && file.length() > 0) {
                file.readBytes()
            } else {
                val body = client.newCall(Request.Builder().url(url).build()).execute().use { r ->
                    if (!r.isSuccessful) null else r.body.bytes()
                } ?: return@runCatching null
                // Logos and product photos are small; anything over 8 MB is not one.
                if (body.size > 8 * 1024 * 1024) return@runCatching null
                file.parentFile?.mkdirs()
                file.writeBytes(body)
                body
            }
            decode(bytes, side)?.also { memory.put(key(url, side), it) }
        }.getOrNull()
    }

    /** The old folder (in the app's files, never trimmed) is removed once; the pictures come again into the cache. */
    fun dropOldFolder(context: Context) {
        runCatching { File(context.applicationContext.filesDir, "logos").takeIf { it.exists() }?.deleteRecursively() }
    }

    /** Decoded small (about [side] px): a logo is never drawn bigger than a badge, a product photo than a card. */
    private fun decode(bytes: ByteArray, side: Int): ImageBitmap? {
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeByteArray(bytes, 0, bytes.size, bounds)
        if (bounds.outWidth <= 0 || bounds.outHeight <= 0) return null
        var sample = 1
        while (bounds.outWidth / (sample * 2) >= side && bounds.outHeight / (sample * 2) >= side) sample *= 2
        return BitmapFactory.decodeByteArray(bytes, 0, bytes.size, BitmapFactory.Options().apply { inSampleSize = sample })?.asImageBitmap()
    }

    private fun sha1(text: String): String =
        MessageDigest.getInstance("SHA-1").digest(text.toByteArray()).joinToString("") { "%02x".format(it) }
}
