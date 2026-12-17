package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.runtime.rememberCoroutineScope
import kotlinx.coroutines.launch
import com.zamzamint.ims.platform.readBytes
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.AttachFile
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.FormatBold
import androidx.compose.material.icons.rounded.FormatItalic
import androidx.compose.material.icons.rounded.FormatListBulleted
import androidx.compose.material.icons.rounded.FormatUnderlined
import androidx.compose.material.icons.rounded.Link
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.MailFile
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.platform.format

/*
 * The mailbox's rich text (owner 2026-12-10): a plain Android text box with bold / italic / underline /
 * list / link, written out as HTML; the ERP cleans that HTML with the web's own sanitizer before sending.
 * Received mail is drawn as styled text only: no scripts, no remote pictures.
 */

/** All the files of one message together: the ERP's own limit (EmailAttachment::MAX_TOTAL_BYTES). */
const val MAIL_MAX_BYTES = 12L * 1024 * 1024

/**
 * The text and its bold / italic / underline / list / link marks. Android: the phone's own text box
 * (unchanged); web: a Compose text box that keeps the marks itself. Both write the same kind of HTML.
 */
expect class RichEditorState() {
    /** Bumped on every change, so Compose knows when the box goes from empty to filled. */
    val version: Int
    val isBlank: Boolean
    fun html(): String
    fun clear()
    fun toggleBold()
    fun toggleItalic()
    fun toggleUnderline()
    fun toggleList()
    fun link(url: String)
}

/** The text box itself (below the formatting bar). */
@Composable
internal expect fun RichTextBox(state: RichEditorState, hint: String, minLines: Int)

@Composable
fun rememberRichEditor(): RichEditorState = remember { RichEditorState() }

/** The text box with its little formatting bar on top. */
@Composable
fun RichMailEditor(state: RichEditorState, hint: String, modifier: Modifier = Modifier, minLines: Int = 5) {
    var askLink by remember { mutableStateOf(false) }
    Column(
        modifier.clip(RoundedCornerShape(20.dp)).background(Color.White).border(1.dp, Ims.Outline, RoundedCornerShape(20.dp)),
    ) {
        Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 8.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            FormatButton(CeoIcons.FormatBold, stringResource(R.string.fmt_bold)) { state.toggleBold() }
            FormatButton(CeoIcons.FormatItalic, stringResource(R.string.fmt_italic)) { state.toggleItalic() }
            FormatButton(CeoIcons.FormatUnderlined, stringResource(R.string.fmt_underline)) { state.toggleUnderline() }
            FormatButton(CeoIcons.FormatListBulleted, stringResource(R.string.fmt_list)) { state.toggleList() }
            FormatButton(CeoIcons.Link, stringResource(R.string.email_link_title)) { askLink = true }
        }
        Box(Modifier.fillMaxWidth().background(Ims.Outline).padding(top = 1.dp))
        RichTextBox(state, hint, minLines)
    }
    if (askLink) {
        var url by remember { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { askLink = false },
            title = { Text(stringResource(R.string.email_link_title)) },
            text = { OutlinedTextField(url, { url = it }, label = { Text(stringResource(R.string.email_link_url)) }, singleLine = true, modifier = Modifier.fillMaxWidth()) },
            confirmButton = { TextButton(enabled = url.isNotBlank(), onClick = { state.link(url.trim()); askLink = false }) { Text(stringResource(R.string.save)) } },
            dismissButton = { TextButton(onClick = { askLink = false }) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
}

@Composable
private fun FormatButton(icon: androidx.compose.ui.graphics.vector.ImageVector, label: String, onClick: () -> Unit) {
    Box(Modifier.size(38.dp).clip(CircleShape).background(Pastel.Neutral.bg).pressable(onClick), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = label, tint = Ims.Ink, modifier = Modifier.size(20.dp))
    }
}

/** A received or sent e-mail as styled text: links can be tapped, pictures and styles from the sender are left out. */
@Composable
expect fun MailHtmlText(html: String, modifier: Modifier = Modifier)

/** The mail's HTML without its head, styles, scripts and pictures. */
internal fun cleanMailHtml(html: String): String =
    html.replace(Regex("(?is)<(head|style|script|title)[^>]*>.*?</\\1>"), "")
        .replace(Regex("(?is)<img[^>]*>"), "")

/** Reads picked files into memory, keeping the whole message under the ERP's limit. Returns null when too big. */
suspend fun readMailFiles(uris: List<com.zamzamint.ims.platform.PlatformFile>, already: List<MailFile>): List<MailFile>? {
    val picked = uris.mapNotNull { uri ->
        val bytes = runCatching { uri.readBytes() }.getOrNull() ?: return@mapNotNull null
        MailFile(uri.name ?: "file", uri.mime ?: "application/octet-stream", bytes)
    }
    val all = already + picked
    return if (all.sumOf { it.bytes.size.toLong() } > MAIL_MAX_BYTES) null else all
}

/** "Attach file" + the list of chosen files, each with a remove cross. */
@Composable
fun MailAttachments(files: List<MailFile>, onChange: (List<MailFile>) -> Unit, onTooBig: () -> Unit) {
    val scope = rememberCoroutineScope()
    val pick = com.zamzamint.ims.platform.rememberGalleryPicker("*/*", multiple = true) { uris ->
        if (uris.isNotEmpty()) scope.launch { readMailFiles(uris, files)?.let(onChange) ?: onTooBig() }
    }
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        files.forEachIndexed { i, f ->
            Row(
                Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Pastel.Sky.bg).padding(horizontal = 12.dp, vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(CeoIcons.Description, contentDescription = null, tint = Pastel.Sky.fg, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(8.dp))
                Text(f.name, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                Text(sizeLabel(f.bytes.size.toLong()), style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted)
                Spacer(Modifier.width(6.dp))
                Icon(CeoIcons.Close, contentDescription = stringResource(R.string.close), tint = Ims.Ink, modifier = Modifier.size(20.dp).pressable { onChange(files.filterIndexed { j, _ -> j != i }) })
            }
        }
        Row(
            Modifier.clip(CircleShape).background(Pastel.Neutral.bg).pressable { pick() }.padding(horizontal = 14.dp, vertical = 8.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Icon(CeoIcons.AttachFile, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(18.dp))
            Spacer(Modifier.width(6.dp))
            Text(stringResource(R.string.email_attach), style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.SemiBold)
        }
    }
}

fun sizeLabel(bytes: Long): String = when {
    bytes >= 1024 * 1024 -> String.format(com.zamzamint.ims.platform.time.Locale.US, "%.1f MB", bytes / 1024.0 / 1024.0)
    bytes >= 1024 -> "${bytes / 1024} KB"
    else -> "$bytes B"
}
