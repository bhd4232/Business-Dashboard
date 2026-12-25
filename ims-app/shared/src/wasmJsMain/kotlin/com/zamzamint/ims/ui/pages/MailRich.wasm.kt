package com.zamzamint.ims.ui.pages

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextLinkStyles
import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.OffsetMapping
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.text.input.TransformedText
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.ui.theme.Ims

/*
 * The web side of the mailbox's rich text (WEB-IPHONE-PLAN.md §2): a Compose text box that keeps the
 * bold / italic / underline / link marks and the bullet lines itself, and writes them out as HTML
 * (one <p> per line, <ul><li> for bullets), as the Android text box does. The ERP cleans the HTML.
 */

private enum class MarkKind { Bold, Italic, Underline, Link }

private class Mark(val kind: MarkKind, val start: Int, val end: Int, val url: String? = null)

actual class RichEditorState actual constructor() {
    internal var value by mutableStateOf(TextFieldValue(""))
    private val marks = mutableStateListOf<Mark>()
    /** Lines (by number) that are bullets. */
    private val bullets = mutableStateListOf<Int>()

    private var changes by mutableIntStateOf(0)
    actual val version: Int get() = changes

    actual val isBlank: Boolean get() = version >= 0 && value.text.isBlank()

    internal fun onChange(next: TextFieldValue) {
        val old = value.text
        val new = next.text
        if (old != new) {
            var p = 0
            while (p < old.length && p < new.length && old[p] == new[p]) p++
            var s = 0
            while (s < old.length - p && s < new.length - p && old[old.length - 1 - s] == new[new.length - 1 - s]) s++
            val oldEnd = old.length - s
            val newEnd = new.length - s
            val delta = new.length - old.length
            // Like the phone's spans: a style grows when typing at its end; a link does not.
            fun move(pos: Int, grows: Boolean, isEnd: Boolean): Int = when {
                pos < p -> pos
                pos > oldEnd -> pos + delta
                pos == oldEnd && (pos > p || grows) -> pos + delta
                pos == oldEnd -> pos
                else -> if (isEnd) newEnd else p
            }
            val moved = marks.map { m -> Mark(m.kind, move(m.start, true, false), move(m.end, m.kind != MarkKind.Link, true), m.url) }
                .filter { it.start < it.end }
            marks.clear()
            marks.addAll(moved)
            // Bullet lines follow the line breaks added or removed before them.
            val oldLine = old.substring(0, p).count { it == '\n' }
            val lineDelta = new.count { it == '\n' } - old.count { it == '\n' }
            if (lineDelta != 0) {
                val shifted = bullets.map { if (it > oldLine) (it + lineDelta).coerceAtLeast(oldLine) else it }.distinct()
                bullets.clear()
                bullets.addAll(shifted)
            }
            changes++
        }
        value = next
    }

    private fun selection(): Pair<Int, Int> = value.selection.min to value.selection.max

    private fun toggle(kind: MarkKind) {
        val (start, end) = selection()
        if (start == end) return
        val existing = marks.filter { it.kind == kind && it.start < end && it.end > start }
        if (existing.isNotEmpty()) marks.removeAll(existing) else marks.add(Mark(kind, start, end))
        changes++
    }

    actual fun toggleBold() = toggle(MarkKind.Bold)
    actual fun toggleItalic() = toggle(MarkKind.Italic)
    actual fun toggleUnderline() = toggle(MarkKind.Underline)

    actual fun toggleList() {
        val text = value.text
        val (start, end) = selection()
        val first = text.substring(0, start).count { it == '\n' }
        val last = text.substring(0, end).count { it == '\n' }
        val lines = (first..last).toList()
        if (lines.any { it in bullets }) bullets.removeAll(lines) else bullets.addAll(lines)
        changes++
    }

    actual fun link(url: String) {
        val full = if (url.startsWith("http://") || url.startsWith("https://") || url.startsWith("mailto:")) url else "https://$url"
        val (start, end) = selection()
        if (start == end) {
            val text = value.text
            onChange(TextFieldValue(text.substring(0, start) + full + text.substring(start), TextRange(start + full.length)))
            marks.add(Mark(MarkKind.Link, start, start + full.length, full))
        } else {
            marks.add(Mark(MarkKind.Link, start, end, full))
        }
        changes++
    }

    actual fun clear() {
        marks.clear()
        bullets.clear()
        value = TextFieldValue("")
        changes++
    }

    actual fun html(): String {
        val text = value.text
        val out = StringBuilder()
        var lineStart = 0
        var inList = false
        text.split('\n').forEachIndexed { line, part ->
            val isBullet = line in bullets
            if (isBullet && !inList) { out.append("<ul>"); inList = true }
            if (!isBullet && inList) { out.append("</ul>"); inList = false }
            out.append(if (isBullet) "<li>" else "<p dir=\"ltr\">")
            out.append(lineHtml(lineStart, lineStart + part.length))
            out.append(if (isBullet) "</li>" else "</p>")
            out.append('\n')
            lineStart += part.length + 1
        }
        if (inList) out.append("</ul>\n")
        return out.toString()
    }

    /** One line: each run of text with the same marks, wrapped in their tags. */
    private fun lineHtml(from: Int, to: Int): String {
        val text = value.text
        val cuts = mutableSetOf(from, to)
        marks.forEach { m -> if (m.start in from..to) cuts += m.start; if (m.end in from..to) cuts += m.end }
        val list = cuts.sorted()
        val sb = StringBuilder()
        for (i in 0 until list.size - 1) {
            val a = list[i]
            val b = list[i + 1]
            if (a >= b) continue
            val on = marks.filter { it.start <= a && it.end >= b }
            var piece = escape(text.substring(a, b))
            if (on.any { it.kind == MarkKind.Underline }) piece = "<u>$piece</u>"
            if (on.any { it.kind == MarkKind.Italic }) piece = "<i>$piece</i>"
            if (on.any { it.kind == MarkKind.Bold }) piece = "<b>$piece</b>"
            on.firstOrNull { it.kind == MarkKind.Link }?.let { piece = "<a href=\"${escape(it.url.orEmpty())}\">$piece</a>" }
            sb.append(piece)
        }
        return sb.toString()
    }

    private fun escape(s: String) = s.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace("\"", "&quot;")

    /** Shows the marks and a "• " before each bullet line (not part of the text). */
    internal val visual = VisualTransformation { annotated ->
        val text = annotated.text
        val lineStarts = buildList {
            add(0)
            text.forEachIndexed { i, c -> if (c == '\n') add(i + 1) }
        }
        val inserts = lineStarts.filterIndexed { line, _ -> line in bullets }
        val styled = buildAnnotatedString {
            var at = 0
            for (pos in inserts) {
                append(text.substring(at, pos))
                append("• ")
                at = pos
            }
            append(text.substring(at))
            fun t(o: Int) = o + 2 * inserts.count { it <= o }
            marks.forEach { m ->
                val style = when (m.kind) {
                    MarkKind.Bold -> SpanStyle(fontWeight = FontWeight.Bold)
                    MarkKind.Italic -> SpanStyle(fontStyle = FontStyle.Italic)
                    MarkKind.Underline -> SpanStyle(textDecoration = TextDecoration.Underline)
                    MarkKind.Link -> SpanStyle(color = Ims.Ink, textDecoration = TextDecoration.Underline)
                }
                val s = t(m.start).coerceAtMost(length)
                val e = (m.end + 2 * inserts.count { it < m.end }).coerceAtMost(length)
                if (s < e) addStyle(style, s, e)
            }
        }
        TransformedText(
            styled,
            object : OffsetMapping {
                override fun originalToTransformed(offset: Int): Int = offset + 2 * inserts.count { it <= offset }
                override fun transformedToOriginal(offset: Int): Int {
                    var o = offset
                    for (pos in inserts) {
                        val shown = pos + 2 * inserts.count { it < pos }
                        if (offset >= shown + 2) o -= 2 else if (offset >= shown) { o -= offset - shown; break } else break
                    }
                    return o.coerceIn(0, text.length)
                }
            },
        )
    }
}

@Composable
internal actual fun RichTextBox(state: RichEditorState, hint: String, minLines: Int) {
    val style = TextStyle(color = Ims.Ink, fontSize = 16.sp, lineHeight = 22.sp)
    BasicTextField(
        value = state.value,
        onValueChange = state::onChange,
        textStyle = style,
        cursorBrush = SolidColor(Ims.Ink),
        minLines = minLines,
        visualTransformation = state.visual,
        modifier = Modifier.fillMaxWidth().heightIn(min = (minLines * 24).dp),
        decorationBox = { field ->
            Box(Modifier.padding(horizontal = 12.dp, vertical = 8.dp)) {
                if (state.value.text.isEmpty()) Text(hint, style = style.copy(color = Ims.TextMuted))
                field()
            }
        },
    )
}

@Composable
actual fun MailHtmlText(html: String, modifier: Modifier) {
    val uri = androidx.compose.ui.platform.LocalUriHandler.current
    val text = remember(html) { htmlToText(cleanMailHtml(html)) }
    androidx.compose.foundation.text.ClickableText(text, modifier, style = TextStyle(color = Ims.Ink, fontSize = 15.sp)) { offset ->
        text.getStringAnnotations("url", offset, offset).firstOrNull()?.let { runCatching { uri.openUri(it.item) } }
    }
}

/**
 * The mail's HTML as styled text: bold, italic, underline, links, paragraphs, line breaks and list
 * points (what Android's Html.fromHtml shows); everything else is left out, scripts and pictures too.
 */
internal fun htmlToText(html: String): AnnotatedString = buildAnnotatedString {
    val tag = Regex("<(/?)([a-zA-Z0-9]+)([^>]*)>|([^<]+)", RegexOption.DOT_MATCHES_ALL)
    val open = ArrayList<Pair<String, Int>>()
    fun newLine() { if (length > 0 && !toString().endsWith("\n")) append('\n') }
    for (m in tag.findAll(html)) {
        val textPart = m.groups[4]?.value
        if (textPart != null) {
            append(decodeEntities(textPart.replace(Regex("\\s+"), " ")))
            continue
        }
        val closing = m.groupValues[1] == "/"
        val name = m.groupValues[2].lowercase()
        when (name) {
            "br" -> append('\n')
            "p", "div", "h1", "h2", "h3", "h4", "h5", "h6", "ul", "ol", "tr" -> newLine()
            "li" -> if (!closing) { newLine(); append("• ") }
            "b", "strong", "i", "em", "u", "a" -> if (!closing) {
                when (name) {
                    "b", "strong" -> pushStyle(SpanStyle(fontWeight = FontWeight.Bold))
                    "i", "em" -> pushStyle(SpanStyle(fontStyle = FontStyle.Italic))
                    "u" -> pushStyle(SpanStyle(textDecoration = TextDecoration.Underline))
                    else -> {
                        val href = Regex("href\\s*=\\s*[\"']([^\"']*)[\"']", RegexOption.IGNORE_CASE).find(m.groupValues[3])?.groupValues?.get(1)
                        if (href != null && (href.startsWith("http") || href.startsWith("mailto:") || href.startsWith("tel:"))) {
                            pushStringAnnotation("url", decodeEntities(href))
                            pushStyle(SpanStyle(textDecoration = TextDecoration.Underline))
                            open += "a" to 2
                        } else {
                            open += "a" to 0
                        }
                        continue
                    }
                }
                open += name to 1
            } else {
                val at = open.indexOfLast { it.first == name }
                if (at >= 0) {
                    // Close what was opened after it too (badly nested mail), then it.
                    while (open.size > at) {
                        val (_, pushed) = open.removeAt(open.size - 1)
                        repeat(pushed) { pop() }
                    }
                }
            }
        }
    }
}.let { t ->
    val s = t.text
    val start = s.indexOfFirst { !it.isWhitespace() }
    if (start < 0) AnnotatedString("") else t.subSequence(start, s.indexOfLast { !it.isWhitespace() } + 1)
}

private fun decodeEntities(s: String): String = s
    .replace("&nbsp;", " ").replace("&lt;", "<").replace("&gt;", ">").replace("&quot;", "\"")
    .replace("&#39;", "'").replace("&apos;", "'")
    .replace(Regex("&#(\\d+);")) { m -> m.groupValues[1].toIntOrNull()?.let { code -> if (code in 1..0xFFFF) code.toChar().toString() else "" } ?: "" }
    .replace("&amp;", "&")
