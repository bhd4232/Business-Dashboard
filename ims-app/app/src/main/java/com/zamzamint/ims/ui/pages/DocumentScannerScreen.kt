package com.zamzamint.ims.ui.pages

import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.ClipData
import android.content.Context
import android.content.ContextWrapper
import android.content.Intent
import android.graphics.BitmapFactory
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.IntentSenderRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.DocumentScanner
import androidx.compose.material.icons.rounded.Email
import androidx.compose.material.icons.rounded.Forum
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.SaveAlt
import androidx.compose.material.icons.rounded.Share
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.core.content.FileProvider
import com.google.mlkit.vision.documentscanner.GmsDocumentScannerOptions
import com.google.mlkit.vision.documentscanner.GmsDocumentScanning
import com.google.mlkit.vision.documentscanner.GmsDocumentScanningResult
import com.zamzamint.ims.R
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.LimeHighlightCard
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.File
import java.time.LocalDateTime
import java.time.format.DateTimeFormatter

/**
 * Document Scanner (owner 2026-12-13): Google's free ML Kit document scanner finds the paper's
 * edges, straightens and cleans each page, and gives back one PDF. The page then shows the
 * pages, a file name, and big buttons: Share (any app), WhatsApp, E-mail (the phone's own mail
 * app, where the person picks the account), Save (to Downloads, Drive … chosen by the person)
 * and Scan again. Nothing is uploaded to the ERP; the PDF stays on the phone until shared.
 */
@Composable
fun DocumentScannerScreen(session: Session, onBack: () -> Unit) {
    val context = LocalContext.current
    var pdfPath by rememberSaveable { mutableStateOf<String?>(null) }
    var pages by rememberSaveable { mutableStateOf<List<String>>(emptyList()) }
    var name by rememberSaveable { mutableStateOf(defaultScanName()) }
    var started by rememberSaveable { mutableStateOf(false) }

    val scanned = rememberLauncherForActivityResult(ActivityResultContracts.StartIntentSenderForResult()) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            val scan = GmsDocumentScanningResult.fromActivityResultIntent(result.data)
            val pdf = scan?.pdf?.uri
            if (pdf != null) {
                // Keep our own copy in the shared documents folder (the scanner's file may be cleared).
                val copy = copyIntoDocuments(context, pdf, "scan-${System.currentTimeMillis()}.pdf")
                if (copy != null) {
                    pdfPath = copy.absolutePath
                    pages = scan?.pages?.mapNotNull { it.imageUri?.toString() } ?: emptyList()
                    name = defaultScanName()
                }
            }
        }
    }
    val startScan: () -> Unit = remember(context) {
        {
            val activity = context.findHostActivity()
            if (activity == null) {
                com.zamzamint.ims.ui.components.AppToast.info(context.getString(R.string.scanner_unavailable))
            } else {
                val options = GmsDocumentScannerOptions.Builder()
                    .setScannerMode(GmsDocumentScannerOptions.SCANNER_MODE_FULL)
                    .setGalleryImportAllowed(true)
                    .setPageLimit(20)
                    .setResultFormats(GmsDocumentScannerOptions.RESULT_FORMAT_PDF, GmsDocumentScannerOptions.RESULT_FORMAT_JPEG)
                    .build()
                GmsDocumentScanning.getClient(options).getStartScanIntent(activity)
                    .addOnSuccessListener { scanned.launch(IntentSenderRequest.Builder(it).build()) }
                    .addOnFailureListener { com.zamzamint.ims.ui.components.AppToast.info(context.getString(R.string.scanner_unavailable)) }
            }
        }
    }
    // Opening the page goes straight to the camera: one tap from the home to scanning.
    LaunchedEffect(Unit) {
        if (!started && pdfPath == null) {
            started = true
            startScan()
        }
    }

    val saver = rememberLauncherForActivityResult(ActivityResultContracts.CreateDocument("application/pdf")) { target ->
        val path = pdfPath
        if (target != null && path != null) {
            val ok = runCatching {
                context.contentResolver.openOutputStream(target)?.use { out -> File(path).inputStream().use { it.copyTo(out) } } != null
            }.getOrDefault(false)
            com.zamzamint.ims.ui.components.AppToast.show(context.getString(if (ok) R.string.scanner_saved else R.string.scanner_save_failed), if (ok) com.zamzamint.ims.ui.components.ToastKind.Success else com.zamzamint.ims.ui.components.ToastKind.Error)
        }
    }

    PageFrame(stringResource(R.string.scanner_title), session, onBack) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            val path = pdfPath
            if (path == null) {
                LimeHighlightCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                        Box(Modifier.size(84.dp).clip(RoundedCornerShape(28.dp)).background(Color.White.copy(alpha = 0.85f)), contentAlignment = Alignment.Center) {
                            Icon(Icons.Rounded.DocumentScanner, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(46.dp))
                        }
                        Spacer(Modifier.height(14.dp))
                        Text(stringResource(R.string.scanner_intro), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center)
                        Spacer(Modifier.height(16.dp))
                        WhitePillButton(stringResource(R.string.scanner_scan_btn), onClick = startScan, icon = Icons.Rounded.DocumentScanner)
                    }
                }
            } else {
                // The scanned pages and the PDF's name.
                BentoCard(Modifier.fillMaxWidth()) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        PastelBadge(Icons.Rounded.DocumentScanner, Pastel.Lime, 48.dp)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(stringResource(R.string.scanner_ready), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold)
                            Text(stringResource(R.string.scanner_pages_n, pages.size.coerceAtLeast(1)), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                        }
                    }
                    if (pages.isNotEmpty()) {
                        Spacer(Modifier.height(12.dp))
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            pages.forEachIndexed { index, uri -> PageThumb(uri, index + 1) }
                        }
                    }
                    Spacer(Modifier.height(12.dp))
                    OutlinedTextField(
                        value = name,
                        onValueChange = { name = it.replace(Regex("[\\\\/:*?\"<>|]"), "").take(80) },
                        label = { Text(stringResource(R.string.scanner_file_name)) },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                    )
                }

                val fileName = (name.trim().ifBlank { defaultScanName() }) + ".pdf"
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    BigAction(Icons.Rounded.Share, stringResource(R.string.scanner_share), Pastel.Sky, Modifier.weight(1f)) {
                        shareNamedPdf(context, path, fileName, null)
                    }
                    BigAction(Icons.Rounded.Forum, stringResource(R.string.scanner_whatsapp), Pastel.Mint, Modifier.weight(1f)) {
                        shareNamedPdf(context, path, fileName, "whatsapp")
                    }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    BigAction(Icons.Rounded.Email, stringResource(R.string.scanner_email), Pastel.Lavender, Modifier.weight(1f)) {
                        shareNamedPdf(context, path, fileName, "email")
                    }
                    BigAction(Icons.Rounded.SaveAlt, stringResource(R.string.scanner_save), Pastel.Lime, Modifier.weight(1f)) {
                        saver.launch(fileName)
                    }
                }
                BigAction(Icons.Rounded.Refresh, stringResource(R.string.scanner_scan_again), Pastel.Peach, Modifier.fillMaxWidth(), onClick = startScan)
            }
            Spacer(Modifier.height(24.dp))
        }
    }
}

/** A big, plain button: a pastel icon and one or two words (for people not used to apps). */
@Composable
private fun BigAction(icon: ImageVector, label: String, tone: Pastel, modifier: Modifier = Modifier, onClick: () -> Unit) {
    BentoCard(modifier.heightIn(min = 112.dp), onClick = onClick) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
            PastelBadge(icon, tone, 54.dp)
            Spacer(Modifier.height(10.dp))
            Text(label, style = MaterialTheme.typography.titleSmall, color = Ims.Ink, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center, maxLines = 2)
        }
    }
}

@Composable
private fun PageThumb(uri: String, number: Int) {
    val context = LocalContext.current
    val bitmap by produceState<ImageBitmap?>(null, uri) { value = scanThumbnail(context, Uri.parse(uri)) }
    Column(horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            Modifier.size(width = 78.dp, height = 104.dp).clip(RoundedCornerShape(14.dp)).background(Ims.SurfaceDim)
                .border(1.dp, Color.White, RoundedCornerShape(14.dp)),
            contentAlignment = Alignment.Center,
        ) {
            bitmap?.let { Image(it, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize()) }
        }
        Spacer(Modifier.height(4.dp))
        Text(number.toString(), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
    }
}

private fun defaultScanName(): String = "Scan-" + LocalDateTime.now().format(DateTimeFormatter.ofPattern("yyyyMMdd-HHmm"))

private suspend fun scanThumbnail(context: Context, uri: Uri): ImageBitmap? = withContext(Dispatchers.IO) {
    runCatching {
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        context.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
        var sample = 1
        while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= 240) sample *= 2
        context.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = sample }) }?.asImageBitmap()
    }.getOrNull()
}

/** Copies the scanner's PDF into cache/documents/ (shared through the app's FileProvider). */
private fun copyIntoDocuments(context: Context, source: Uri, fileName: String): File? = runCatching {
    val dir = File(context.cacheDir, "documents").apply { mkdirs() }
    val target = File(dir, fileName)
    context.contentResolver.openInputStream(source)?.use { input -> target.outputStream().use { input.copyTo(it) } } ?: return null
    target
}.getOrNull()

/**
 * Shares the PDF under the name the person typed. [target]: null = every app (chooser),
 * "whatsapp" = WhatsApp (then WhatsApp Business, then the chooser), "email" = only mail apps,
 * where the person picks the account to send from.
 */
private fun shareNamedPdf(context: Context, path: String, fileName: String, target: String?) {
    val named = runCatching {
        val dir = File(context.cacheDir, "documents/share").apply { mkdirs() }
        File(dir, fileName).also { File(path).copyTo(it, overwrite = true) }
    }.getOrNull() ?: File(path)
    val uri = FileProvider.getUriForFile(context, context.packageName + ".files", named)
    fun send(): Intent = Intent(Intent.ACTION_SEND).apply {
        type = "application/pdf"
        putExtra(Intent.EXTRA_STREAM, uri)
        putExtra(Intent.EXTRA_SUBJECT, fileName.removeSuffix(".pdf"))
        clipData = ClipData.newRawUri(fileName, uri)
        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    }
    val chooserTitle = context.getString(R.string.scanner_share)
    fun chooser(intent: Intent) = Intent.createChooser(intent, chooserTitle).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    try {
        when (target) {
            "whatsapp" -> {
                val opened = listOf("com.whatsapp", "com.whatsapp.w4b").any { pkg ->
                    try {
                        context.startActivity(send().setPackage(pkg)); true
                    } catch (_: ActivityNotFoundException) {
                        false
                    }
                }
                if (!opened) context.startActivity(chooser(send()))
            }
            "email" -> context.startActivity(chooser(send().apply { selector = Intent(Intent.ACTION_SENDTO, Uri.parse("mailto:")) }))
            else -> context.startActivity(chooser(send()))
        }
    } catch (_: ActivityNotFoundException) {
        com.zamzamint.ims.ui.components.AppToast.info(context.getString(R.string.scanner_no_app))
    }
}

private tailrec fun Context.findHostActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findHostActivity()
    else -> null
}

/** The small "Scan document" line used on the homes (a highlighted Bento card with a white pill button). */
@Composable
fun DocumentScannerHomeCard(onOpen: () -> Unit, modifier: Modifier = Modifier) {
    LimeHighlightCard(modifier.fillMaxWidth().clickable(onClick = onOpen)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(56.dp).clip(RoundedCornerShape(20.dp)).background(Color.White.copy(alpha = 0.85f)), contentAlignment = Alignment.Center) {
                Icon(Icons.Rounded.DocumentScanner, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(30.dp))
            }
            Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.scanner_title), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold)
                Text(stringResource(R.string.scanner_home_note), style = MaterialTheme.typography.bodySmall, color = Ims.Ink.copy(alpha = 0.7f))
                Spacer(Modifier.height(10.dp))
                WhitePillButton(stringResource(R.string.scanner_scan_btn), onClick = onOpen, icon = Icons.Rounded.DocumentScanner)
            }
        }
    }
}
