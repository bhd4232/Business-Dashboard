package com.zamzamint.ims.platform

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.IntentSenderRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.ui.platform.LocalContext
import com.google.mlkit.vision.documentscanner.GmsDocumentScannerOptions
import com.google.mlkit.vision.documentscanner.GmsDocumentScanning
import com.google.mlkit.vision.documentscanner.GmsDocumentScanningResult
import kotlinx.coroutines.launch

@Composable
actual fun rememberSaveAs(mime: String, onDone: (Boolean?) -> Unit): (fileName: String, bytes: ByteArray) -> Unit {
    val done = rememberUpdatedState(onDone)
    val pending = remember { arrayOfNulls<ByteArray>(1) }
    val scope = rememberCoroutineScope()
    val saver = rememberLauncherForActivityResult(ActivityResultContracts.CreateDocument(mime)) { target ->
        val bytes = pending[0]
        pending[0] = null
        if (target == null || bytes == null) {
            done.value(null)
        } else {
            scope.launch {
                val ok = kotlinx.coroutines.withContext(IoDispatcher) {
                    runCatching {
                        AndroidPlatform.context.contentResolver.openOutputStream(target)?.use { it.write(bytes) } != null
                    }.getOrDefault(false)
                }
                done.value(ok)
            }
        }
    }
    return remember(saver) { { name, bytes -> pending[0] = bytes; saver.launch(name) } }
}

/** Google's ML Kit document scanner (owner 2026-12-13): edges found, pages straightened, one PDF. */
@Composable
actual fun rememberDocumentScanner(onScanned: (ScannedDoc?) -> Unit, onUnavailable: () -> Unit): () -> Unit {
    val context = LocalContext.current
    val scanned = rememberUpdatedState(onScanned)
    val unavailable = rememberUpdatedState(onUnavailable)
    val scope = rememberCoroutineScope()
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.StartIntentSenderForResult()) { result ->
        if (result.resultCode != Activity.RESULT_OK) {
            scanned.value(null)
            return@rememberLauncherForActivityResult
        }
        val scan = GmsDocumentScanningResult.fromActivityResultIntent(result.data)
        val pdf = scan?.pdf?.uri
        if (pdf == null) {
            scanned.value(null)
            return@rememberLauncherForActivityResult
        }
        scope.launch {
            // Our own copy of the PDF (the scanner's file may be cleared) and a small picture of each page.
            val bytes = PlatformFile(pdf).readBytes()
            val pages = scan.pages.orEmpty().mapNotNull { page -> page.imageUri?.let { PlatformFile(it).thumbnail(240) } }
            scanned.value(bytes?.let { ScannedDoc(it, pages) })
        }
    }
    return remember(context, launcher) {
        {
            val activity = context.findHostActivity()
            if (activity == null) {
                unavailable.value()
            } else {
                val options = GmsDocumentScannerOptions.Builder()
                    .setScannerMode(GmsDocumentScannerOptions.SCANNER_MODE_FULL)
                    .setGalleryImportAllowed(true)
                    .setPageLimit(20)
                    .setResultFormats(GmsDocumentScannerOptions.RESULT_FORMAT_PDF, GmsDocumentScannerOptions.RESULT_FORMAT_JPEG)
                    .build()
                GmsDocumentScanning.getClient(options).getStartScanIntent(activity)
                    .addOnSuccessListener { launcher.launch(IntentSenderRequest.Builder(it).build()) }
                    .addOnFailureListener { unavailable.value() }
            }
        }
    }
}

private tailrec fun Context.findHostActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findHostActivity()
    else -> null
}

/**
 * Google's document scanner for one side of a card: finds the edges, straightens, crops and cleans
 * it, and gives back one JPEG. Falls back to the phone camera when Google Play services cannot run it.
 */
@Composable
actual fun rememberCardScanner(onPicture: (PlatformFile) -> Unit): () -> Unit {
    val context = LocalContext.current
    val picture = rememberUpdatedState(onPicture)
    val camera = rememberCamera { file -> file?.let { picture.value(it) } }
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.StartIntentSenderForResult()) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            GmsDocumentScanningResult.fromActivityResultIntent(result.data)?.pages?.firstOrNull()?.imageUri?.let { picture.value(PlatformFile(it)) }
        }
    }
    return remember(context, launcher, camera) {
        {
            val activity = context.findHostActivity()
            if (activity == null) {
                camera()
            } else {
                val options = GmsDocumentScannerOptions.Builder()
                    .setScannerMode(GmsDocumentScannerOptions.SCANNER_MODE_FULL)
                    .setResultFormats(GmsDocumentScannerOptions.RESULT_FORMAT_JPEG)
                    .setGalleryImportAllowed(true)
                    .setPageLimit(1)
                    .build()
                GmsDocumentScanning.getClient(options).getStartScanIntent(activity)
                    .addOnSuccessListener { launcher.launch(IntentSenderRequest.Builder(it).build()) }
                    .addOnFailureListener { camera() }
            }
        }
    }
}
