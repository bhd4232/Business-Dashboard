package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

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
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.platform.IoDispatcher
import kotlinx.coroutines.async
import com.zamzamint.ims.platform.format

/**
 * A company's logo (owner 2026-12-14): the one kept in the ERP (Companies → the company →
 * "Branding and Contact"; the server sends its address). Fetched once and kept on the phone,
 * so it shows at once next time, even offline. No logo yet, or it cannot be read: the
 * company's initials. The address is public; no sign-in token is ever sent with it.
 */
@Composable
fun CompanyLogo(name: String, url: String?, size: Dp, modifier: Modifier = Modifier, corner: Dp = size * 0.3f) {
    val logo by produceState(LogoStore.peek(url), url) {
        if (value == null && !url.isNullOrBlank()) value = LogoStore.load(url)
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
    var failed by androidx.compose.runtime.remember(url) { androidx.compose.runtime.mutableStateOf(url.isNullOrBlank()) }
    val image by produceState(LogoStore.peek(url, side), url) {
        if (value == null && !url.isNullOrBlank()) {
            value = LogoStore.load(url, side)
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
    private const val MAX = 48
    /** The last [MAX] pictures drawn, newest last (an LRU kept in memory), per size. */
    private val memory = LinkedHashMap<String, ImageBitmap>()

    private fun key(url: String, side: Int) = if (side == 256) url else "$side|$url"

    fun peek(url: String?, side: Int = 256): ImageBitmap? = url?.let { u -> locked(memory) { memory[key(u, side)] } }

    /** One download per picture at a time: ten rows with the same logo share one request (lightweight, 2026-12-16). */
    private val inFlight = HashMap<String, kotlinx.coroutines.Deferred<ImageBitmap?>>()
    private val loadScope = kotlinx.coroutines.CoroutineScope(kotlinx.coroutines.SupervisorJob() + IoDispatcher)

    suspend fun load(url: String, side: Int = 256): ImageBitmap? {
        peek(url, side)?.let { return it }
        val k = key(url, side)
        val job = locked(inFlight) {
            inFlight.getOrPut(k) {
                loadScope.async {
                    try {
                        loadLogo(url, side)?.also { image ->
                            locked(memory) {
                                memory.remove(k)
                                memory[k] = image
                                while (memory.size > MAX) memory.remove(memory.keys.first())
                            }
                        }
                    } finally {
                        locked(inFlight) { inFlight.remove(k) }
                    }
                }
            }
        }
        return job.await()
    }
}
