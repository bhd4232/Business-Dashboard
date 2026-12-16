@file:OptIn(ExperimentalWasmJsInterop::class)

package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.rememberCoroutineScope
import kotlinx.coroutines.launch
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.toComposeImageBitmap
import com.zamzamint.ims.data.Photo
import kotlinx.coroutines.await
import org.jetbrains.skia.Image
import org.khronos.webgl.ArrayBuffer
import org.khronos.webgl.Uint8Array
import kotlin.js.Promise

/** The browser's File object from <input type="file">. */
actual class PlatformFile(internal val file: JsAny) {
    actual val name: String? = jsFileName(file).ifBlank { null }
    actual val mime: String? = jsFileType(file).ifBlank { null }
    actual val size: Long = jsFileSize(file).toLong()
}

private fun jsFileName(f: JsAny): String = js("f.name || ''")
private fun jsFileType(f: JsAny): String = js("f.type || ''")
private fun jsFileSize(f: JsAny): Double = js("f.size || 0")
private fun jsArrayBuffer(f: JsAny): Promise<ArrayBuffer> = js("f.arrayBuffer()")

actual suspend fun PlatformFile.readBytes(maxBytes: Long): ByteArray? = runCatching {
    if (size > maxBytes) return null
    Uint8Array(jsArrayBuffer(file).await<ArrayBuffer>()).toByteArray()
}.getOrNull()

/**
 * Draws the picture upright (the browser applies EXIF) and at most [side] px on its longest side
 * into a canvas, then JPEG 85% — the same result the Android app sends.
 */
private fun jsShrink(f: JsAny, side: Int, quality: Double): Promise<ArrayBuffer?> = js(
    """(async function(){
        var bmp;
        try { bmp = await createImageBitmap(f, {imageOrientation: 'from-image'}); } catch (e) { return null; }
        var w = bmp.width, h = bmp.height;
        if (!w || !h) return null;
        var scale = Math.min(1, side / Math.max(w, h));
        var cw = Math.max(1, Math.round(w * scale)), ch = Math.max(1, Math.round(h * scale));
        var c = document.createElement('canvas'); c.width = cw; c.height = ch;
        var g = c.getContext('2d'); g.imageSmoothingQuality = 'high'; g.drawImage(bmp, 0, 0, cw, ch);
        if (bmp.close) bmp.close();
        var blob = await new Promise(function(res){ c.toBlob(res, 'image/jpeg', quality); });
        return blob ? await blob.arrayBuffer() : null;
    })()""",
)

actual suspend fun PlatformFile.readPhoto(side: Int): Photo? = runCatching {
    val buffer = jsShrink(file, side, 0.85).await<ArrayBuffer?>() ?: return null
    Photo(Uint8Array(buffer).toByteArray(), "image/jpeg")
}.getOrNull()

actual suspend fun PlatformFile.thumbnail(side: Int): ImageBitmap? = runCatching {
    val buffer = jsShrink(file, side, 0.9).await<ArrayBuffer?>() ?: return null
    Uint8Array(buffer).toByteArray().toImageBitmap()
}.getOrNull()

actual fun ByteArray.toImageBitmap(): ImageBitmap? =
    runCatching { Image.makeFromEncoded(this).toComposeImageBitmap() }.getOrNull()

/** Opens the browser's file picker; [onFiles] gets the chosen File objects (an empty list on cancel). */
private fun jsPick(accept: String, multiple: Boolean, capture: Boolean, onFiles: (JsArray<JsAny>) -> Unit) {
    js(
        """(function(){
            var input = document.createElement('input');
            input.type = 'file';
            if (accept) input.accept = accept;
            input.multiple = multiple;
            if (capture) input.setAttribute('capture', 'environment');
            input.style.position = 'fixed'; input.style.left = '-9999px'; input.style.opacity = '0';
            var done = false;
            function finish(){ if (done) return; done = true; var list = Array.prototype.slice.call(input.files || []); input.remove(); onFiles(list); }
            input.addEventListener('change', finish);
            input.addEventListener('cancel', finish);
            document.body.appendChild(input);
            input.click();
        })()""",
    )
}

private fun JsArray<JsAny>.toFiles(): List<PlatformFile> = (0 until length).mapNotNull { get(it)?.let(::PlatformFile) }

@Composable
actual fun rememberFilePicker(mimeTypes: Array<String>, multiple: Boolean, onPicked: (List<PlatformFile>) -> Unit): () -> Unit {
    val callback = rememberUpdatedState(onPicked)
    val accept = mimeTypes.filter { it != "*/*" }.joinToString(",")
    return remember(accept, multiple) { { jsPick(accept, multiple, false) { callback.value(it.toFiles()) } } }
}

@Composable
actual fun rememberGalleryPicker(mime: String, multiple: Boolean, onPicked: (List<PlatformFile>) -> Unit): () -> Unit =
    rememberFilePicker(arrayOf(mime), multiple, onPicked)

@Composable
actual fun rememberCamera(onPicked: (PlatformFile?) -> Unit): () -> Unit {
    val callback = rememberUpdatedState(onPicked)
    return remember { { jsPick("image/*", false, true) { callback.value(it.toFiles().firstOrNull()) } } }
}

@Composable
actual fun rememberSaveAs(mime: String, onDone: (Boolean?) -> Unit): (fileName: String, bytes: ByteArray) -> Unit {
    val done = rememberUpdatedState(onDone)
    val scope = rememberCoroutineScope()
    return remember(mime) { { name, bytes -> scope.launch { done.value(saveFile(bytes, name, mime)) } } }
}

/**
 * The web app's scanner: the iPhone offers Take Photo / Photo Library / Choose File; each photo is made
 * upright and at most 2000 px, then all of them become one PDF on the phone (nothing is uploaded).
 */
@Composable
actual fun rememberDocumentScanner(onScanned: (ScannedDoc?) -> Unit, onUnavailable: () -> Unit): () -> Unit {
    val scanned = rememberUpdatedState(onScanned)
    val scope = rememberCoroutineScope()
    return remember {
        {
            jsPick("image/*", true, false) { list ->
                val files = list.toFiles().take(20)
                if (files.isEmpty()) {
                    scanned.value(null)
                } else {
                    scope.launch {
                        val photos = files.mapNotNull { it.readPhoto(2000)?.bytes }
                        val thumbs = files.mapNotNull { it.thumbnail(240) }
                        scanned.value(if (photos.isEmpty()) null else ScannedDoc(JpegPdf.build(photos), thumbs))
                    }
                }
            }
        }
    }
}

/** A browser File cannot be written into saved state; the page keeps it by number while the app runs. */
private val keptFiles = HashMap<Int, PlatformFile>()
private var nextKept = 0

actual val PlatformFileSaver: androidx.compose.runtime.saveable.Saver<PlatformFile?, Any> =
    androidx.compose.runtime.saveable.Saver(
        save = { file -> file?.let { nextKept += 1; keptFiles[nextKept] = it; nextKept } },
        restore = { saved -> (saved as? Int)?.let { keptFiles[it] } },
    )

@Composable
actual fun rememberCardScanner(onPicture: (PlatformFile) -> Unit): () -> Unit {
    val picture = rememberUpdatedState(onPicture)
    return rememberCamera { file -> file?.let { picture.value(it) } }
}

@androidx.compose.runtime.Composable
actual fun rememberImagePicker(onPicture: (PlatformFile) -> Unit): () -> Unit =
    rememberGalleryPicker("image/*") { files -> files.firstOrNull()?.let(onPicture) }
