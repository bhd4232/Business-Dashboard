package com.zamzamint.ims.ui.pages

import android.content.Context
import android.graphics.Typeface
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
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.zamzamint.ims.ui.theme.Ims

/* The Android side of the mailbox's rich text (owner 2026-12-10): the phone's own text box, unchanged. */

actual class RichEditorState actual constructor() {
    internal var edit: EditText? = null
    /** Bumped on every change, so Compose knows when the box goes from empty to filled. */
    private var changes by mutableIntStateOf(0)
    actual val version: Int get() = changes

    internal fun bump() { changes++ }

    actual val isBlank: Boolean get() = version >= 0 && edit?.text?.isBlank() != false

    actual fun html(): String {
        val text = edit?.text ?: return ""
        return Html.toHtml(text, Html.TO_HTML_PARAGRAPH_LINES_INDIVIDUAL)
    }

    actual fun clear() {
        edit?.setText("")
    }

    actual fun toggleBold() = toggleStyle({ StyleSpan(Typeface.BOLD) }) { it is StyleSpan && it.style == Typeface.BOLD }
    actual fun toggleItalic() = toggleStyle({ StyleSpan(Typeface.ITALIC) }) { it is StyleSpan && it.style == Typeface.ITALIC }
    actual fun toggleUnderline() = toggleStyle({ UnderlineSpan() }) { it is UnderlineSpan }

    private fun toggleStyle(make: () -> Any, isSame: (Any) -> Boolean) {
        val e = edit ?: return
        val start = e.selectionStart.coerceAtLeast(0)
        val end = e.selectionEnd.coerceAtLeast(0)
        if (start == end) return
        val text = e.text
        val existing = text.getSpans(start, end, Any::class.java).filter(isSame)
        if (existing.isNotEmpty()) existing.forEach { text.removeSpan(it) } else text.setSpan(make(), start, end, Spannable.SPAN_EXCLUSIVE_INCLUSIVE)
        changes++
    }

    actual fun toggleList() {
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
        changes++
    }

    actual fun link(url: String) {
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
        changes++
    }
}

@Composable
internal actual fun RichTextBox(state: RichEditorState, hint: String, minLines: Int) {
    val ink = Ims.Ink.toArgb()
    val muted = Ims.TextMuted.toArgb()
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
                        override fun afterTextChanged(s: Editable?) { state.bump() }
                    })
                    state.edit = this
                }
            },
            modifier = Modifier.fillMaxWidth().heightIn(min = (minLines * 24).dp),
        )
}

/** A received or sent e-mail as styled text: links can be tapped, pictures and styles from the sender are left out. */
@Composable
actual fun MailHtmlText(html: String, modifier: Modifier) {
    val ink = Ims.Ink.toArgb()
    val clean = remember(html) { cleanMailHtml(html) }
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

