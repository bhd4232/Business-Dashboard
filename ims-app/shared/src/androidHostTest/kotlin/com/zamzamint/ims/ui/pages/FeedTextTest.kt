package com.zamzamint.ims.ui.pages

import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.TextFieldValue
import com.zamzamint.ims.ui.components.feedText
import org.junit.Assert.assertEquals
import org.junit.Test

/** The feed post writer's marks (owner 2026-12-15); the website draws the same (FeedPost::formatBody). */
class FeedTextTest {
    @Test
    fun boldAndItalicMarksAreDrawnAndHidden() {
        val shown = feedText("**Eid** sale on _gift boxes_")
        assertEquals("Eid sale on gift boxes", shown.text)
        val styles = shown.spanStyles
        assertEquals(FontWeight.Bold, styles.first { it.item.fontWeight != null }.item.fontWeight)
        assertEquals(0 to 3, styles.first { it.item.fontWeight != null }.let { it.start to it.end })
        assertEquals(12 to 22, styles.first { it.item.fontStyle == FontStyle.Italic }.let { it.start to it.end })
    }

    @Test
    fun anEmailWithUnderscoresStaysAsItIs() {
        assertEquals("mail sales_team_bd@example.com", feedText("mail sales_team_bd@example.com").text)
    }

    @Test
    fun boldWrapsTheChosenWordsAndUnwrapsThemAgain() {
        val once = wrapSelection(TextFieldValue("big sale", TextRange(4, 8)), "**")
        assertEquals("big **sale**", once.text)
        assertEquals("big sale", wrapSelection(once, "**").text)
        val empty = wrapSelection(TextFieldValue("hi ", TextRange(3)), "_")
        assertEquals("hi __", empty.text)
        assertEquals(TextRange(4), empty.selection)
    }

    @Test
    fun theListButtonStartsAndClearsDots() {
        val on = toggleBullets(TextFieldValue("one\ntwo", TextRange(0, 7)))
        assertEquals("• one\n• two", on.text)
        assertEquals("one\ntwo", toggleBullets(on.copy(selection = TextRange(0, on.text.length))).text)
    }

    @Test
    fun anEmojiGoesWhereTheCursorIs() {
        assertEquals("Eid 🎉 Mubarak", insertText(TextFieldValue("Eid  Mubarak", TextRange(4)), "🎉").text)
    }
}
