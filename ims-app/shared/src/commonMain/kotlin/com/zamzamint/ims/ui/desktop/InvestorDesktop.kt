package com.zamzamint.ims.ui.desktop

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.layout.layout
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp

/*
 * Desktop pieces for the investor side (DESKTOP-WEB-PLAN.md §4, area "investor").
 * Used only behind isDesktop() / desktopColumns() > 1, so the phone app never reaches them.
 */

/** Widest a form reads well on a desktop (plan §4.2). */
val InvestorFormWidth = 720.dp

/** Widest a single reading column (feed, statement sheet) grows on a desktop. */
val InvestorReadWidth = 820.dp

/** [content] centred and no wider than [maxWidth]: forms and reading columns on a desktop. */
@Composable
fun InvestorCentered(maxWidth: Dp = InvestorFormWidth, content: @Composable ColumnScope.() -> Unit) {
    Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
        Column(Modifier.widthIn(max = maxWidth).fillMaxWidth(), content = content)
    }
}

/**
 * [items] laid out [columns] to a row; a short last row keeps empty cells so every card has
 * the same width. Rows are [gap] apart, cells [gap] apart.
 */
@Composable
fun <T> InvestorGrid(items: List<T>, columns: Int, gap: Dp = 14.dp, modifier: Modifier = Modifier, cell: @Composable (T) -> Unit) {
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(gap)) {
        items.chunked(columns.coerceAtLeast(1)).forEach { row -> InvestorGridRow(row, columns, gap, cell) }
    }
}

/** One row of [InvestorGrid]; also used inside a LazyColumn's `items(rows.chunked(n))`. */
@Composable
fun <T> InvestorGridRow(row: List<T>, columns: Int, gap: Dp = 14.dp, cell: @Composable (T) -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(gap)) {
        row.forEach { Box(Modifier.weight(1f)) { cell(it) } }
        repeat(columns - row.size) { Spacer(Modifier.weight(1f)) }
    }
}

/**
 * A main column and a side column next to each other (plan §4.2: detail pages, home):
 * [main] takes the rest, [side] gets [sideWidth].
 */
@Composable
fun InvestorSplit(
    sideWidth: Dp = 400.dp,
    gap: Dp = 24.dp,
    modifier: Modifier = Modifier,
    main: @Composable ColumnScope.() -> Unit,
    side: @Composable ColumnScope.() -> Unit,
) {
    Row(modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(gap), verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f), content = main)
        Column(Modifier.width(sideWidth), content = side)
    }
}

/**
 * A LazyColumn whose items are no wider than [maxWidth] and centred, while the whole page still
 * scrolls with the mouse wheel anywhere (the side room is content padding, not a narrower list).
 */
@Composable
fun InvestorLazyColumn(
    maxWidth: Dp,
    modifier: Modifier = Modifier,
    verticalArrangement: Arrangement.Vertical = Arrangement.spacedBy(12.dp),
    content: LazyListScope.() -> Unit,
) {
    BoxWithConstraints(modifier.fillMaxSize()) {
        val side = ((this.maxWidth - maxWidth) / 2).coerceAtLeast(16.dp)
        LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(horizontal = side), verticalArrangement = verticalArrangement, content = content)
    }
}

/** A page's one big button on a desktop: no wider than 420 dp (plan §4.3). */
val InvestorButtonWidth = 420.dp

/**
 * The content no wider than [max] and centred in the room it is given, when [on] (a desktop).
 * Put it after `verticalScroll(…)` so the whole page still scrolls with the wheel anywhere.
 * With [on] false it is no modifier at all, so the phone layout is untouched.
 */
fun Modifier.investorMaxWidth(on: Boolean, max: Dp = InvestorFormWidth): Modifier = if (!on) this else layout { measurable, constraints ->
    val w = if (constraints.hasBoundedWidth) minOf(constraints.maxWidth, max.roundToPx()) else max.roundToPx()
    val placeable = measurable.measure(constraints.copy(minWidth = w, maxWidth = w))
    val outer = if (constraints.hasBoundedWidth) constraints.maxWidth else w
    layout(outer, placeable.height) { placeable.place((outer - placeable.width) / 2, 0) }
}
