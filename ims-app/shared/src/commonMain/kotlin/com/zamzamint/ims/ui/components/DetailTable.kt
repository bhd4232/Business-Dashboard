package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.ui.theme.Ims

/**
 * A details card laid out like a neat office spreadsheet (owner 2026-12-17, investor page): a shaded
 * label column on the left, the values on the right, a hairline between rows and between the two
 * columns. Every label starts at the same place and every value at the same place, so a long value
 * (an e-mail, an address) wraps inside its own cell instead of pushing the label aside.
 */
class DetailRow(
    val label: String,
    /** The value as text; null or blank shows a soft "—". Ignored when [content] is given. */
    val value: String? = null,
    /** A value that is not plain text (status pills …). */
    val content: (@Composable () -> Unit)? = null,
    /** Small round buttons at the end of the value cell (call, SMS, WhatsApp …). */
    val actions: (@Composable RowScope.() -> Unit)? = null,
    /** Tapping the value (a WhatsApp number opens WhatsApp). */
    val onClick: (() -> Unit)? = null,
    /** Keep the value on one line (a phone number must never break in two). */
    val oneLine: Boolean = false,
)

private val TableLine = Color(0xFFE6E9E2)
private val LabelCell = Color(0xFFF5F7F2)
private val TableShape = RoundedCornerShape(20.dp)

@Composable
fun DetailTable(rows: List<DetailRow>, modifier: Modifier = Modifier) {
    Column(
        modifier
            .fillMaxWidth()
            .clip(TableShape)
            .background(Color.White)
            .border(1.dp, TableLine, TableShape),
    ) {
        rows.forEachIndexed { i, row ->
            if (i > 0) Box(Modifier.fillMaxWidth().height(1.dp).background(TableLine))
            Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
                Box(
                    Modifier.weight(0.34f).fillMaxHeight().background(LabelCell).padding(horizontal = 12.dp, vertical = 11.dp),
                    contentAlignment = Alignment.CenterStart,
                ) {
                    Text(row.label, fontSize = 12.5.sp, lineHeight = 16.sp, fontWeight = FontWeight.SemiBold, color = Ims.TextMuted)
                }
                Box(Modifier.width(1.dp).fillMaxHeight().background(TableLine))
                Row(
                    Modifier
                        .weight(0.66f)
                        .fillMaxHeight()
                        .then(if (row.onClick != null) Modifier.pressable(row.onClick) else Modifier)
                        .padding(start = 12.dp, end = 8.dp, top = 8.dp, bottom = 8.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Box(Modifier.weight(1f).padding(vertical = 3.dp), contentAlignment = Alignment.CenterStart) {
                        when {
                            row.content != null -> row.content.invoke()
                            row.value.isNullOrBlank() -> Text("—", fontSize = 14.sp, color = Ims.TextMuted)
                            else -> Text(
                                row.value, fontSize = 14.sp, lineHeight = 19.sp, fontWeight = FontWeight.Medium, color = Ims.Ink,
                                softWrap = !row.oneLine, maxLines = if (row.oneLine) 1 else Int.MAX_VALUE,
                            )
                        }
                    }
                    if (row.actions != null) {
                        Spacer(Modifier.width(6.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(5.dp), verticalAlignment = Alignment.CenterVertically, content = row.actions)
                    }
                }
            }
        }
    }
}

/** A small round button inside a [DetailTable] row (call, SMS, WhatsApp): soft colour behind a line icon. */
@Composable
fun DetailAction(icon: ImageVector, description: String, bg: Color, fg: Color, onClick: () -> Unit) {
    Box(
        Modifier.size(30.dp).clip(CircleShape).background(bg).pressable(onClick),
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon, contentDescription = description, tint = fg, modifier = Modifier.size(16.dp))
    }
}

/** The colours of the three phone buttons: call green-grey, SMS blue, WhatsApp its own green. */
object DetailActionTone {
    val CallBg = Color(0xFFEAF3E1); val CallFg = Color(0xFF4E7A12)
    val SmsBg = Color(0xFFE4EEFB); val SmsFg = Color(0xFF2F6FB8)
    val WhatsAppBg = Color(0xFFDDF6E6); val WhatsAppFg = Color(0xFF1A9E4B)
}

/** wa.me link for a phone number; Bangladeshi numbers (01…) get the 880 country code. Null if it is not a number. */
fun whatsAppLink(phone: String?): String? {
    val number = phone?.filter { it.isDigit() || it == '+' }?.takeIf { it.length >= 6 } ?: return null
    val digits = number.trimStart('+').let { if (it.startsWith("01")) "88$it" else it }
    return "https://wa.me/$digits"
}

/** The number as the dialler / SMS app wants it (digits and +), or null if it is not a number. */
fun dialable(phone: String?): String? = phone?.filter { it.isDigit() || it == '+' }?.takeIf { it.length >= 6 }
