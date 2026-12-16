package com.zamzamint.ims.ui.components

import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.OffsetMapping
import androidx.compose.ui.text.input.TransformedText
import androidx.compose.ui.text.input.VisualTransformation

/*
 * The feed's light text marks (owner 2026-12-15: the post writer has bold, italic and lists):
 * `**bold**`, `_italic_` and lines that start with "• ". The website draws the same marks
 * (FeedPost::formatBody) — keep the two patterns alike.
 */

private val BoldMark = Regex("""\*\*(?=\S)(.+?)(?<=\S)\*\*""")
private val ItalicMark = Regex("""(?<![\p{L}\p{N}_])_(?=\S)([^_\n]+?)(?<=\S)_(?![\p{L}\p{N}_])""")

private class Mark(val start: Int, val end: Int, val inner: IntRange, val style: SpanStyle)

private fun marks(text: String): List<Mark> {
    val bold = BoldMark.findAll(text).map { Mark(it.range.first, it.range.last + 1, it.groups[1]!!.range, SpanStyle(fontWeight = FontWeight.Bold)) }.toList()
    val italic = ItalicMark.findAll(text)
        .filter { m -> bold.none { b -> m.range.first < b.end && m.range.last >= b.start && !(m.range.first >= b.inner.first && m.range.last <= b.inner.last) } }
        .map { Mark(it.range.first, it.range.last + 1, it.groups[1]!!.range, SpanStyle(fontStyle = FontStyle.Italic)) }.toList()
    return bold + italic
}

/** A post's text for reading: the marks are taken away and their words drawn bold or italic. */
fun feedText(text: String): AnnotatedString {
    val all = marks(text).sortedBy { it.start }
    // Cut the mark characters out, keeping where each styled stretch lands in the shown text.
    val removed = BooleanArray(text.length)
    all.forEach { m ->
        for (i in m.start until m.inner.first) removed[i] = true
        for (i in m.inner.last + 1 until m.end) removed[i] = true
    }
    val newIndex = IntArray(text.length + 1)
    var n = 0
    for (i in text.indices) { newIndex[i] = n; if (!removed[i]) n++ }
    newIndex[text.length] = n
    return buildAnnotatedString {
        text.forEachIndexed { i, c -> if (!removed[i]) append(c) }
        all.forEach { m -> addStyle(m.style, newIndex[m.inner.first], newIndex[m.inner.last + 1]) }
    }
}

/** While writing: the marks stay (so the cursor never jumps) but are faded, and their words are already bold or italic. */
class FeedMarkTransformation(private val markColor: Color) : VisualTransformation {
    override fun filter(text: AnnotatedString): TransformedText {
        val styled = buildAnnotatedString {
            append(text)
            marks(text.text).forEach { m ->
                addStyle(m.style, m.inner.first, m.inner.last + 1)
                addStyle(SpanStyle(color = markColor), m.start, m.inner.first)
                addStyle(SpanStyle(color = markColor), m.inner.last + 1, m.end)
            }
        }
        return TransformedText(styled, OffsetMapping.Identity)
    }
}
