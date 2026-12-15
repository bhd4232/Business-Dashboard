package com.zamzamint.ims.ui.pages

import android.content.Context
import com.zamzamint.ims.ui.components.CeoIcons
import android.graphics.Typeface
import android.net.Uri
import android.provider.OpenableColumns
import android.text.Editable
import android.text.Html
import android.text.Spannable
import android.text.TextWatcher
import android.text.method.LinkMovementMethod
import android.text.style.BulletSpan
import android.text.style.StyleSpan
import android.text.style.URLSpan
import android.text.style.UnderlineSpan
import android.util.TypedValue
import android.view.Gravity
import android.widget.EditText
import android.widget.TextView
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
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
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.zamzamint.ims.R
import com.zamzamint.ims.data.MailFile
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Ims

/*
 * The mailbox's rich text (owner 2026-12-10): a plain Android text box with bold / italic / underline /
 * list / link, written out as HTML; the ERP cleans that HTML with the web's own sanitizer before sending.
 * Received mail is drawn as styled text only: no scripts, no remote pictures.
 */

/** All the files of one message together: the ERP's own limit (EmailAttachment::MAX_TOTAL_BYTES). */
const val MAIL_MAX_BYTES = 12L * 1024 * 1024

class RichEditorState {
    internal var edit: EditText? = null
    /** Bumped on every change, so Compose knows when the box goes from empty to filled. */
    var version by mutableIntStateOf(0)
        internal set

    val isBlank: Boolean get() = version >= 0 && edit?.text?.isBlank() != false

    fun html(): String {
        val text = edit?.text ?: return ""
        return Html.toHtml(text, Html.TO_HTML_PARAGRAPH_LINES_INDIVIDUAL)
    }

    fun clear() {
        edit?.setText("")
    }

    internal fun toggleStyle(make: () -> Any, isSame: (Any) -> Boolean) {
        val e = edit ?: return
        val start = e.selectionStart.coerceAtLeast(0)
        val end = e.selectionEnd.coerceAtLeast(0)
        if (start == end) return
        val text = e.text
        val existing = text.getSpans(start, end, Any::class.java).filter(isSame)
        if (existing.isNotEmpty()) existing.forEach { text.removeSpan(it) } else text.setSpan(make(), start, end, Spannable.SPAN_EXCLUSIVE_INCLUSIVE)
        version++
    }

    internal fun toggleList() {
        val e = edit ?: return
        val text = e.text
        val s = e.selectionStart.coerceAtLeast(0)
        val en = e.selectionEnd.coerceAtLeast(0)
        val start = text.lastIndexOf('\n', (s - 1).coerceAtLeast(0)).let { if (it < 0 || s == 0) 0 else it + 1 }
        val end = text.indexOf('\n', en).let { if (it < 0) text.length else it }
        val existing = text.getSpans(start, end, BulletSpan::class.java)
        if (existing.isNotEmpty()) existing.forEach { text.removeSpan(it) } else {
            // One bullet per line of the chosen text.
            var lineStart = start
            while (lineStart <= end) {
                val lineEnd = text.indexOf('\n', lineStart).let { if (it < 0 || it > end) end else it }
                text.setSpan(BulletSpan(24), lineStart, lineEnd, Spannable.SPAN_PARAGRAPH)
                lineStart = lineEnd + 1
            }
        }
        version++
    }

    internal fun link(url: String) {
        val e = edit ?: return
        val start = e.selectionStart.coerceAtLeast(0)
        val end = e.selectionEnd.coerceAtLeast(0)
        val full = if (url.startsWith("http://") || url.startsWith("https://") || url.startsWith("mailto:")) url else "https://$url"
        if (start == end) {
            e.text.insert(start, full)
            e.text.setSpan(URLSpan(full), start, start + full.length, Spannable.SPAN_EXCLUSIVE_EXCLUSIVE)
        } else {
            e.text.setSpan(URLSpan(full), start, end, Spannable.SPAN_EXCLUSIVE_EXCLUSIVE)
        }
        version++
    }
}

@Composable
fun rememberRichEditor(): RichEditorState = remember { RichEditorState() }

/** The text box with its little formatting bar on top. */
@Composable
fun RichMailEditor(state: RichEditorState, hint: String, modifier: Modifier = Modifier, minLines: Int = 5) {
    var askLink by remember { mutableStateOf(false) }
    val ink = Ims.Ink.toArgb()
    val muted = Ims.TextMuted.toArgb()
    Column(
        modifier.clip(RoundedCornerShape(20.dp)).background(Color.White).border(1.dp, Ims.Outline, RoundedCornerShape(20.dp)),
    ) {
        Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 8.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            FormatButton(CeoIcons.FormatBold, stringResource(R.string.fmt_bold)) { state.toggleStyle({ StyleSpan(Typeface.BOLD) }) { it is StyleSpan && it.style == Typeface.BOLD } }
            FormatButton(CeoIcons.FormatItalic, stringResource(R.string.fmt_italic)) { state.toggleStyle({ StyleSpan(Typeface.ITALIC) }) { it is StyleSpan && it.style == Typeface.ITALIC } }
            FormatButton(CeoIcons.FormatUnderlined, stringResource(R.string.fmt_underline)) { state.toggleStyle({ UnderlineSpan() }) { it is UnderlineSpan } }
            FormatButton(CeoIcons.FormatListBulleted, stringResource(R.string.fmt_list)) { state.toggleList() }
            FormatButton(CeoIcons.Link, stringResource(R.string.email_link_title)) { askLink = true }
        }
        Box(Modifier.fillMaxWidth().background(Ims.Outline).padding(top = 1.dp))
        AndroidView(
            factory = { ctx: Context ->
                EditText(ctx).apply {
                    background = null
                    setTextColor(ink)
                    setHintTextColor(muted)
                    setHint(hint)
                    setTextSize(TypedValue.COMPLEX_UNIT_SP, 16f)
                    gravity = Gravity.TOP or Gravity.START
                    setMinLines(minLines)
                    setPadding(36, 24, 36, 24)
                    addTextChangedListener(object : TextWatcher {
                        override fun beforeTextChanged(s: CharSequence?, start: Int, count: Int, after: Int) {}
                        override fun onTextChanged(s: CharSequence?, start: Int, before: Int, count: Int) {}
                        override fun afterTextChanged(s: Editable?) { state.version++ }
                    })
                    state.edit = this
                }
            },
            modifier = Modifier.fillMaxWidth().heightIn(min = (minLines * 24).dp),
        )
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
fun MailHtmlText(html: String, modifier: Modifier = Modifier) {
    val ink = Ims.Ink.toArgb()
    val clean = remember(html) {
        html.replace(Regex("(?is)<(head|style|script|title)[^>]*>.*?</\\1>"), "")
            .replace(Regex("(?is)<img[^>]*>"), "")
    }
    AndroidView(
        factory = { ctx ->
            TextView(ctx).apply {
                setTextColor(ink)
                setTextSize(TypedValue.COMPLEX_UNIT_SP, 15f)
                movementMethod = LinkMovementMethod.getInstance()
                linksClickable = true
            }
        },
        update = { it.text = Html.fromHtml(clean, Html.FROM_HTML_MODE_COMPACT).trim() },
        modifier = modifier,
    )
}

/** Reads picked files into memory, keeping the whole message under the ERP's limit. Returns null when too big. */
fun readMailFiles(context: Context, uris: List<Uri>, already: List<MailFile>): List<MailFile>? {
    val picked = uris.mapNotNull { uri ->
        val resolver = context.contentResolver
        val name = resolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { c ->
            if (c.moveToFirst()) c.getString(0) else null
        } ?: uri.lastPathSegment ?: "file"
        val bytes = runCatching { resolver.openInputStream(uri)?.use { it.readBytes() } }.getOrNull() ?: return@mapNotNull null
        MailFile(name, resolver.getType(uri) ?: "application/octet-stream", bytes)
    }
    val all = already + picked
    return if (all.sumOf { it.bytes.size.toLong() } > MAIL_MAX_BYTES) null else all
}

/** "Attach file" + the list of chosen files, each with a remove cross. */
@Composable
fun MailAttachments(files: List<MailFile>, onChange: (List<MailFile>) -> Unit, onTooBig: () -> Unit) {
    val context = LocalContext.current
    val pick = rememberLauncherForActivityResult(ActivityResultContracts.GetMultipleContents()) { uris ->
        if (uris.isNotEmpty()) readMailFiles(context, uris, files)?.let(onChange) ?: onTooBig()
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
            Modifier.clip(CircleShape).background(Pastel.Neutral.bg).pressable { pick.launch("*/*") }.padding(horizontal = 14.dp, vertical = 8.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Icon(CeoIcons.AttachFile, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(18.dp))
            Spacer(Modifier.width(6.dp))
            Text(stringResource(R.string.email_attach), style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.SemiBold)
        }
    }
}

fun sizeLabel(bytes: Long): String = when {
    bytes >= 1024 * 1024 -> String.format(java.util.Locale.US, "%.1f MB", bytes / 1024.0 / 1024.0)
    bytes >= 1024 -> "${bytes / 1024} KB"
    else -> "$bytes B"
}
