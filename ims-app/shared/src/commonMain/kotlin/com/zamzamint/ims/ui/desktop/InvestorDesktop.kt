package com.zamzamint.ims.ui.desktop

import androidx.compose.foundation.layout.Arrangement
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
