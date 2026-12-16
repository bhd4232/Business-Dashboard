package com.zamzamint.ims.platform

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.media.ExifInterface
import android.net.Uri
import android.provider.OpenableColumns
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import com.zamzamint.ims.data.Photo
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.coroutines.launch
import java.io.ByteArrayOutputStream
import java.io.File

/** A content Uri from the gallery, the file picker or the camera. */
actual class PlatformFile(val uri: Uri) {
    private val resolver get() = AndroidPlatform.context.contentResolver

    actual val name: String? by lazy {
        runCatching {
            resolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { c ->
                if (c.moveToFirst()) c.getString(0) else null
            }
        }.getOrNull() ?: uri.lastPathSegment?.substringAfterLast('/')
    }

    actual val mime: String? by lazy { runCatching { resolver.getType(uri) }.getOrNull() }

    actual val size: Long by lazy {
        runCatching {
            resolver.query(uri, arrayOf(OpenableColumns.SIZE), null, null, null)?.use { c ->
                if (c.moveToFirst() && !c.isNull(0)) c.getLong(0) else -1L
            }
        }.getOrNull() ?: -1L
    }

    override fun equals(other: Any?): Boolean = other is PlatformFile && other.uri == uri
    override fun hashCode(): Int = uri.hashCode()
}

actual suspend fun PlatformFile.readBytes(maxBytes: Long): ByteArray? = withContext(Dispatchers.IO) {
    runCatching {
        if (size > maxBytes) return@runCatching null
        val bytes = AndroidPlatform.context.contentResolver.openInputStream(uri)?.use { it.readBytes() } ?: return@runCatching null
        if (bytes.size > maxBytes) null else bytes
    }.getOrNull()
}

actual suspend fun PlatformFile.readPhoto(side: Int): Photo? = withContext(Dispatchers.IO) {
    runCatching {
        val resolver = AndroidPlatform.context.contentResolver
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        resolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
        if (bounds.outWidth <= 0 || bounds.outHeight <= 0) return@runCatching null
        var sample = 1
        while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= side) sample *= 2
        val decoded = resolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = sample }) }
            ?: return@runCatching null
        val degrees = resolver.openInputStream(uri)?.use {
            when (ExifInterface(it).getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL)) {
                ExifInterface.ORIENTATION_ROTATE_90 -> 90f
                ExifInterface.ORIENTATION_ROTATE_180 -> 180f
                ExifInterface.ORIENTATION_ROTATE_270 -> 270f
                else -> 0f
            }
        } ?: 0f
        val scale = minOf(1f, side.toFloat() / maxOf(decoded.width, decoded.height))
        val matrix = Matrix().apply { postScale(scale, scale); postRotate(degrees) }
        val upright = Bitmap.createBitmap(decoded, 0, 0, decoded.width, decoded.height, matrix, true)
        val out = ByteArrayOutputStream()
        upright.compress(Bitmap.CompressFormat.JPEG, 85, out)
        Photo(out.toByteArray(), "image/jpeg")
    }.getOrNull()
}

actual suspend fun PlatformFile.thumbnail(side: Int): ImageBitmap? = withContext(Dispatchers.IO) {
    runCatching {
        val resolver = AndroidPlatform.context.contentResolver
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        resolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
        var sample = 1
        while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= side) sample *= 2
        resolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = sample }) }?.asImageBitmap()
    }.getOrNull()
}

actual fun ByteArray.toImageBitmap(): ImageBitmap? =
    runCatching { BitmapFactory.decodeByteArray(this, 0, size)?.asImageBitmap() }.getOrNull()

@Composable
actual fun rememberFilePicker(mimeTypes: Array<String>, multiple: Boolean, onPicked: (List<PlatformFile>) -> Unit): () -> Unit {
    val one = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        onPicked(listOfNotNull(uri?.let(::PlatformFile)))
    }
    val many = rememberLauncherForActivityResult(ActivityResultContracts.OpenMultipleDocuments()) { uris ->
        onPicked(uris.map(::PlatformFile))
    }
    return remember(multiple, mimeTypes.joinToString()) { { if (multiple) many.launch(mimeTypes) else one.launch(mimeTypes) } }
}

/** The gallery's own picker (GetContent / GetMultipleContents), as the photo screens used before. */
@Composable
actual fun rememberGalleryPicker(mime: String, multiple: Boolean, onPicked: (List<PlatformFile>) -> Unit): () -> Unit {
    val one = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri -> onPicked(listOfNotNull(uri?.let(::PlatformFile))) }
    val many = rememberLauncherForActivityResult(ActivityResultContracts.GetMultipleContents()) { uris -> onPicked(uris.map(::PlatformFile)) }
    return remember(multiple, mime) { { if (multiple) many.launch(mime) else one.launch(mime) } }
}

@Composable
actual fun rememberCamera(onPicked: (PlatformFile?) -> Unit): () -> Unit {
    // Saved, not only remembered: the camera app often makes Android rebuild the screen
    // (turning the phone, little memory), and a forgotten address dropped the photo.
    var pending by androidx.compose.runtime.saveable.rememberSaveable { mutableStateOf<Uri?>(null) }
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val uri = pending
        pending = null
        onPicked(if (ok && uri != null) PlatformFile(uri) else null)
    }
    return {
        val dir = File(AndroidPlatform.context.cacheDir, "photos").apply { mkdirs() }
        val uri = AndroidPlatform.uriFor(File(dir, "photo-${System.currentTimeMillis()}.jpg"))
        pending = uri
        runCatching { camera.launch(uri) }.onFailure { pending = null; onPicked(null) }
    }
}

actual val PlatformFileSaver: androidx.compose.runtime.saveable.Saver<PlatformFile?, Any> =
    androidx.compose.runtime.saveable.Saver(
        save = { file -> file?.uri?.toString() },
        restore = { saved -> (saved as? String)?.let { PlatformFile(Uri.parse(it)) } },
    )

@Composable
actual fun rememberImagePicker(onPicture: (PlatformFile) -> Unit): () -> Unit {
    val context = androidx.compose.ui.platform.LocalContext.current
    val scope = androidx.compose.runtime.rememberCoroutineScope()
    val latest by androidx.compose.runtime.rememberUpdatedState(onPicture)
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { picked ->
        if (picked != null) {
            scope.launch {
                val copy = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) {
                    runCatching {
                        val dir = java.io.File(context.cacheDir, "photos").apply { mkdirs() }
                        val file = java.io.File(dir, "upload-${System.currentTimeMillis()}.jpg")
                        context.contentResolver.openInputStream(picked)?.use { input -> file.outputStream().use { input.copyTo(it) } } ?: return@runCatching null
                        androidx.core.content.FileProvider.getUriForFile(context, context.packageName + ".files", file)
                    }.getOrNull()
                }
                latest(PlatformFile(copy ?: picked))
            }
        }
    }
    return remember(launcher) { { launcher.launch("image/*") } }
}
