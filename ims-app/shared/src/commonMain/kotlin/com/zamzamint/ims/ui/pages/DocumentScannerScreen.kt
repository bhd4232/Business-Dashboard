package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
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
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.LimeHighlightCard
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.platform.time.LocalDateTime
import com.zamzamint.ims.platform.time.DateTimeFormatter
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.platform.ScannedDoc
import com.zamzamint.ims.platform.ShareTarget
import com.zamzamint.ims.platform.rememberDocumentScanner
import com.zamzamint.ims.platform.rememberSaveAs
import com.zamzamint.ims.platform.shareFileTo
import androidx.compose.runtime.rememberCoroutineScope
import kotlinx.coroutines.launch

/**
 * Document Scanner (owner 2026-12-13): Google's free ML Kit document scanner finds the paper's
 * edges, straightens and cleans each page, and gives back one PDF. The page then shows the
 * pages, a file name, and big buttons: Share (any app), WhatsApp, E-mail (the phone's own mail
 * app, where the person picks the account), Save (to Downloads, Drive … chosen by the person)
 * and Scan again. Nothing is uploaded to the ERP; the PDF stays on the phone until shared.
 */
/**
 * The last scan, kept while the app runs (a turn of the phone rebuilds the page; the PDF is too big
 * for the saved page state). Cleared when a new scan starts.
 */
private object LastScan {
    var doc by mutableStateOf<ScannedDoc?>(null)
}

@Composable
fun DocumentScannerScreen(session: Session, onBack: () -> Unit) {
    val scope = rememberCoroutineScope()
    var name by rememberSaveable { mutableStateOf(defaultScanName()) }
    var started by rememberSaveable { mutableStateOf(false) }
    val scan = LastScan.doc

    val startScan = rememberDocumentScanner(
        onScanned = { doc ->
            if (doc != null) {
                LastScan.doc = doc
                name = defaultScanName()
            }
        },
        onUnavailable = { com.zamzamint.ims.ui.components.AppToast.info(Strings.get(R.string.scanner_unavailable)) },
    )
    // Opening the page goes straight to the camera: one tap from the home to scanning.
    LaunchedEffect(Unit) {
        if (!started && LastScan.doc == null) {
            started = true
            startScan()
        }
    }

    val saver = rememberSaveAs("application/pdf") { ok ->
        if (ok != null) {
            com.zamzamint.ims.ui.components.AppToast.show(Strings.get(if (ok) R.string.scanner_saved else R.string.scanner_save_failed), if (ok) com.zamzamint.ims.ui.components.ToastKind.Success else com.zamzamint.ims.ui.components.ToastKind.Error)
        }
    }
    fun share(target: ShareTarget, fileName: String) {
        val doc = LastScan.doc ?: return
        scope.launch { shareNamedPdf(doc.pdf, fileName, target) }
    }

    PageFrame(stringResource(R.string.scanner_title), session, onBack) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            if (scan == null) {
                LimeHighlightCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                        Box(Modifier.size(84.dp).clip(RoundedCornerShape(28.dp)).background(Color.White.copy(alpha = 0.85f)), contentAlignment = Alignment.Center) {
                            Icon(CeoIcons.DocumentScanner, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(46.dp))
                        }
                        Spacer(Modifier.height(14.dp))
                        Text(stringResource(R.string.scanner_intro), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center)
                        Spacer(Modifier.height(16.dp))
                        WhitePillButton(stringResource(R.string.scanner_scan_btn), onClick = startScan, icon = CeoIcons.DocumentScanner)
                    }
                }
            } else {
                // The scanned pages and the PDF's name.
                BentoCard(Modifier.fillMaxWidth()) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        PastelBadge(CeoIcons.DocumentScanner, Pastel.Lime, 48.dp)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(stringResource(R.string.scanner_ready), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold)
                            Text(stringResource(R.string.scanner_pages_n, scan.pages.size.coerceAtLeast(1)), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                        }
                    }
                    if (scan.pages.isNotEmpty()) {
                        Spacer(Modifier.height(12.dp))
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            scan.pages.forEachIndexed { index, page -> PageThumb(page, index + 1) }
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
                    BigAction(CeoIcons.Share, stringResource(R.string.scanner_share), Pastel.Sky, Modifier.weight(1f)) {
                        share(ShareTarget.Any, fileName)
                    }
                    BigAction(CeoIcons.Forum, stringResource(R.string.scanner_whatsapp), Pastel.Mint, Modifier.weight(1f)) {
                        share(ShareTarget.WhatsApp, fileName)
                    }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    BigAction(CeoIcons.Email, stringResource(R.string.scanner_email), Pastel.Lavender, Modifier.weight(1f)) {
                        share(ShareTarget.Email, fileName)
                    }
                    BigAction(CeoIcons.SaveAlt, stringResource(R.string.scanner_save), Pastel.Lime, Modifier.weight(1f)) {
                        saver(fileName, scan.pdf)
                    }
                }
                BigAction(CeoIcons.Refresh, stringResource(R.string.scanner_scan_again), Pastel.Peach, Modifier.fillMaxWidth(), onClick = startScan)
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
private fun PageThumb(bitmap: ImageBitmap, number: Int) {
    Column(horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            Modifier.size(width = 78.dp, height = 104.dp).clip(RoundedCornerShape(14.dp)).background(Ims.SurfaceDim)
                .border(1.dp, Color.White, RoundedCornerShape(14.dp)),
            contentAlignment = Alignment.Center,
        ) {
            Image(bitmap, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize())
        }
        Spacer(Modifier.height(4.dp))
        Text(number.toString(), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
    }
}

private fun defaultScanName(): String = "Scan-" + LocalDateTime.now().format(DateTimeFormatter.ofPattern("yyyyMMdd-HHmm"))

/**
 * Shares the PDF under the name the person typed. [target]: every app (chooser), WhatsApp
 * (then WhatsApp Business, then the chooser), or only mail apps, where the person picks the account.
 */
private suspend fun shareNamedPdf(pdf: ByteArray, fileName: String, target: ShareTarget) {
    val ok = shareFileTo(target, pdf, fileName, "application/pdf", subject = fileName.removeSuffix(".pdf"), title = Strings.get(R.string.scanner_share))
    if (!ok) com.zamzamint.ims.ui.components.AppToast.info(Strings.get(R.string.scanner_no_app))
}

/** The small "Scan document" line used on the homes (a highlighted Bento card with a white pill button). */
@Composable
fun DocumentScannerHomeCard(onOpen: () -> Unit, modifier: Modifier = Modifier) {
    LimeHighlightCard(modifier.fillMaxWidth().clickable(onClick = onOpen)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(56.dp).clip(RoundedCornerShape(20.dp)).background(Color.White.copy(alpha = 0.85f)), contentAlignment = Alignment.Center) {
                Icon(CeoIcons.DocumentScanner, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(30.dp))
            }
            Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.scanner_title), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold)
                Text(stringResource(R.string.scanner_home_note), style = MaterialTheme.typography.bodySmall, color = Ims.Ink.copy(alpha = 0.7f))
                Spacer(Modifier.height(10.dp))
                WhitePillButton(stringResource(R.string.scanner_scan_btn), onClick = onOpen, icon = CeoIcons.DocumentScanner)
            }
        }
    }
}
