package com.zamzamint.ims.ui.desktop

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.layout
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.theme.Ims

/*
 * Desktop pieces of the CEO area: the CEO home and the Investment Center pages
 * (DESKTOP-WEB-PLAN.md §6, area "ceo"). Every helper here is a no-op on the phone app,
 * so the phone keeps its exact layout.
 */

/** Widest a CEO form gets on a desktop (DESKTOP-WEB-PLAN.md §4: forms max ~720 dp). */
val CeoFormWidth = 720.dp

/** Widest a CEO detail page with one column (a report, a confirmation) gets on a desktop. */
val CeoReadingWidth = 880.dp

/**
 * On a desktop, keeps the content no wider than [max] and centres it, while the element
 * itself still takes the whole width (so a scrolling column scrolls anywhere under the mouse).
 * Put it after `verticalScroll(...)`. On the phone it changes nothing.
 */
@Composable
fun Modifier.deskCentre(max: Dp = CeoFormWidth): Modifier {
    if (!isDesktop()) return this
    return this.layout { measurable, c ->
        val cap = max.roundToPx()
        val w = minOf(c.maxWidth, cap)
        val p = measurable.measure(c.copy(minWidth = minOf(c.minWidth, w), maxWidth = w))
        val outer = if (c.hasBoundedWidth) c.maxWidth else p.width
        layout(outer, p.height) { p.place((outer - p.width) / 2, 0) }
    }
}

/**
 * A main column with a side column beside it on a desktop (detail pages: the record on the
 * left, its figures and actions on the right). Only call it behind `isDesktop()`.
 */
@Composable
fun DeskSplit(
    modifier: Modifier = Modifier,
    sideWidth: Dp = 380.dp,
    gap: Dp = 20.dp,
    main: @Composable ColumnScope.() -> Unit,
    side: @Composable ColumnScope.() -> Unit,
) {
    Row(modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(gap), verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(14.dp), content = main)
        Column(Modifier.width(sideWidth), verticalArrangement = Arrangement.spacedBy(14.dp), content = side)
    }
}

/**
 * [items] laid out [columns] to a row, every cell the same width; a short last row keeps
 * the cell width. For a few cards inside a scrolling column (not a lazy list).
 */
@Composable
fun <T> DeskGrid(
    items: List<T>,
    columns: Int,
    modifier: Modifier = Modifier,
    gap: Dp = 14.dp,
    cell: @Composable (T) -> Unit,
) {
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(gap)) {
        items.chunked(columns.coerceAtLeast(1)).forEach { row ->
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(gap)) {
                row.forEach { item -> Column(Modifier.weight(1f)) { cell(item) } }
                repeat(columns - row.size) { Spacer(Modifier.weight(1f)) }
            }
        }
    }
}

/**
 * One soft Bento KPI card for the desktop CEO home: a pastel icon badge, the figure's name,
 * and the figure (or a pill) under it. [onClick] opens the area the figure belongs to.
 */
@Composable
fun DeskKpiCard(
    icon: ImageVector,
    tone: Pastel,
    label: String,
    modifier: Modifier = Modifier,
    onClick: (() -> Unit)? = null,
    value: @Composable ColumnScope.() -> Unit,
) {
    BentoCard(
        modifier.then(if (onClick != null) Modifier.handCursor() else Modifier),
        onClick = onClick,
        padding = androidx.compose.foundation.layout.PaddingValues(horizontal = 16.dp, vertical = 16.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(icon, tone, 40.dp)
            Spacer(Modifier.width(10.dp))
            Text(
                label, style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted, maxLines = 1,
                overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
            )
            if (onClick != null) {
                Icon(
                    com.zamzamint.ims.ui.components.CeoIcons.KeyboardArrowRight, contentDescription = null,
                    tint = Ims.TextMuted, modifier = Modifier.size(20.dp),
                )
            }
        }
        Spacer(Modifier.height(12.dp))
        value()
    }
}

/** The figure line of a [DeskKpiCard]. */
@Composable
fun DeskKpiValue(text: String) {
    Text(
        text, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, fontWeight = FontWeight.ExtraBold,
        maxLines = 1, overflow = TextOverflow.Ellipsis,
    )
}
