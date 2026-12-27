package com.zamzamint.ims.ui.desktop

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp

/*
 * Small layout helpers for the Staff side and the office modules on a desktop window
 * (docs/mobile-app/DESKTOP-WEB-PLAN.md, area "staff"). They are only called inside an
 * `isDesktop()` branch, so the phone app never runs them.
 */

/** Forms and single-column cards on a desktop are no wider than this (plan §4.2). */
val DesktopFormWidth = 720.dp

/**
 * Lays [items] in rows of [columns] cards inside a LazyColumn. Every cell gets the same
 * width; a short last row keeps the empty cells so cards never stretch.
 */
fun <T> LazyListScope.gridItems(
    items: List<T>,
    columns: Int,
    key: (T) -> Any,
    gap: Dp = 12.dp,
    horizontalPadding: Dp = 16.dp,
    cell: @Composable (T) -> Unit,
) {
    val rows = items.chunked(columns.coerceAtLeast(1))
    items(rows.size, key = { i -> "grid-" + rows[i].joinToString("|") { key(it).toString() } }) { i ->
        GridRow(rows[i], columns, gap, horizontalPadding, cell)
    }
}

/**
 * [items] as a grid of [columns] cards on a desktop, or as the usual one-per-row list when
 * [columns] is 1 (the phone), so the phone keeps exactly its LazyColumn items.
 */
fun <T> LazyListScope.adaptiveItems(
    items: List<T>,
    columns: Int,
    key: (T) -> Any,
    gap: Dp = 12.dp,
    horizontalPadding: Dp = 0.dp,
    cell: @Composable (T) -> Unit,
) {
    if (columns > 1) gridItems(items, columns, key, gap, horizontalPadding, cell)
    else items(items.size, key = { key(items[it]) }) { cell(items[it]) }
}

/** One row of an evenly divided grid ([columns] cells), used by [gridItems] and plain Columns. */
@Composable
fun <T> GridRow(row: List<T>, columns: Int, gap: Dp = 12.dp, horizontalPadding: Dp = 0.dp, cell: @Composable (T) -> Unit) {
    Row(
        Modifier.fillMaxWidth().padding(horizontal = horizontalPadding),
        horizontalArrangement = Arrangement.spacedBy(gap),
        verticalAlignment = Alignment.Top,
    ) {
        row.forEach { Box(Modifier.weight(1f)) { cell(it) } }
        repeat(columns - row.size) { Spacer(Modifier.weight(1f)) }
    }
}

/** A plain (non-lazy) grid of [items] in [columns] columns. */
@Composable
fun <T> SimpleGrid(items: List<T>, columns: Int, gap: Dp = 12.dp, cell: @Composable (T) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(gap)) {
        items.chunked(columns.coerceAtLeast(1)).forEach { GridRow(it, columns, gap, cell = cell) }
    }
}

/**
 * A desktop page split in a main column and a side column ([sideWidth]); the side column
 * holds status, totals and actions (plan §4.2 "detail pages").
 */
@Composable
fun MainAndSide(
    modifier: Modifier = Modifier,
    sideWidth: Dp = 380.dp,
    gap: Dp = 16.dp,
    main: @Composable ColumnScope.() -> Unit,
    side: @Composable ColumnScope.() -> Unit,
) {
    // Two columns only with room for them: a narrow window, or a page shown in a side pane
    // (LocalContentWidth is then the pane's width), puts the side under the main column.
    val room = LocalContentWidth.current.let { it == 0.dp || it >= 900.dp }
    if (!isWideDesktop() || !room) {
        // A narrow desktop window has no room for two columns: the side goes under the main column.
        Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            main()
            side()
        }
        return
    }
    Row(modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(gap), verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp), content = main)
        Column(Modifier.width(sideWidth), verticalArrangement = Arrangement.spacedBy(12.dp), content = side)
    }
}

/** Centres a form or a narrow column at [maxWidth] on a desktop. */
@Composable
fun CentredColumn(maxWidth: Dp = DesktopFormWidth, modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
        Column(modifier.widthIn(max = maxWidth).fillMaxWidth(), content = content)
    }
}
