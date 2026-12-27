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
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp

/*
 * Desktop layout pieces of the Warehouse area (Warehouse, Inventory, Products, the website
 * product page) — DESKTOP-WEB-PLAN.md §4. Each one gives the phone app exactly what it had
 * before (one card under the other) and only arranges things side by side on a desktop.
 */

/** The widest a form grows on a desktop (DESKTOP-WEB-PLAN.md §4: forms max ~720 dp). */
val WhFormMaxWidth = 760.dp

/** The side column of a detail page on a desktop (status, totals, actions). */
val WhSideWidth = 400.dp

/** Below this page width a [WhSplit] stacks its two columns. */
val WhSplitMinWidth = 1000.dp

/**
 * [items] as cards in a LazyColumn. With [columns] = 1 (the phone app) this is exactly
 * `items(items, key) { content(it) }`; on a desktop the cards sit [columns] to a row.
 */
fun <T> LazyListScope.whGridItems(
    items: List<T>,
    columns: Int,
    key: ((T) -> Any)? = null,
    spacing: Dp = 14.dp,
    content: @Composable (T) -> Unit,
) {
    if (columns <= 1) {
        if (key != null) items(items.size, key = { key(items[it]) }) { content(items[it]) }
        else items(items.size) { content(items[it]) }
        return
    }
    val rows = items.chunked(columns)
    items(rows.size, key = if (key != null) { i -> "row-" + key(rows[i].first()).toString() } else null) { i ->
        WhGridRow(rows[i], columns, spacing, content)
    }
}

/**
 * [items] [columns] to a row in a plain Column (no lazy list). With one column (the phone app)
 * the items go straight into the caller's own Column, exactly as before.
 */
@Composable
fun <T> WhGrid(items: List<T>, columns: Int, spacing: Dp = 14.dp, content: @Composable (T) -> Unit) {
    if (columns <= 1) {
        items.forEach { content(it) }
        return
    }
    Column(verticalArrangement = Arrangement.spacedBy(spacing)) {
        items.chunked(columns).forEach { WhGridRow(it, columns, spacing, content) }
    }
}

@Composable
private fun <T> WhGridRow(row: List<T>, columns: Int, spacing: Dp, content: @Composable (T) -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(spacing), verticalAlignment = Alignment.Top) {
        row.forEach { Box(Modifier.weight(1f)) { content(it) } }
        repeat(columns - row.size) { Spacer(Modifier.weight(1f)) }
    }
}

/**
 * A detail page's two columns on a desktop: [main] takes the room, [side] (status, totals,
 * actions) keeps [sideWidth]. Only call it when [isDesktop] is true.
 */
@Composable
fun WhSplit(
    modifier: Modifier = Modifier,
    sideWidth: Dp = WhSideWidth,
    spacing: Dp = 18.dp,
    main: @Composable ColumnScope.() -> Unit,
    side: @Composable ColumnScope.() -> Unit,
) {
    // A narrow window (tablet): one column, the side's status and actions first.
    if (LocalContentWidth.current < WhSplitMinWidth) {
        Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(14.dp)) {
            side()
            main()
        }
        return
    }
    Row(modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(spacing), verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(14.dp), content = main)
        Column(Modifier.width(sideWidth), verticalArrangement = Arrangement.spacedBy(14.dp), content = side)
    }
}

/** On a desktop: [content] centred and no wider than [maxWidth]; on the phone: [content] as it is. */
@Composable
fun WhNarrow(maxWidth: Dp = WhFormMaxWidth, content: @Composable () -> Unit) {
    if (!isDesktop()) {
        content()
        return
    }
    Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
        Box(Modifier.widthIn(max = maxWidth)) { content() }
    }
}

/**
 * Two short fields side by side on a desktop (English + বাংলা, label + value …); on the phone
 * both go straight into the caller's Column, one under the other, exactly as before.
 */
@Composable
fun WhPair(first: @Composable () -> Unit, second: @Composable () -> Unit, spacing: Dp = 10.dp) {
    if (!isDesktop()) {
        first()
        second()
        return
    }
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(spacing), verticalAlignment = Alignment.Top) {
        Box(Modifier.weight(1f)) { first() }
        Box(Modifier.weight(1f)) { second() }
    }
}

/**
 * Columns for a list of row cards (icon, two lines, a pill): wider cells than [desktopColumns]'
 * default so the second line is not cut short — 2 on a desktop, 1 on the phone.
 */
@Composable
fun whRowColumns(): Int = desktopColumns(minCell = 420.dp, max = 2)

/** Columns for row cards inside the main column of a [WhSplit]: 2 only on a very wide window. */
@Composable
fun whSplitRowColumns(): Int = if (isDesktop() && LocalContentWidth.current >= 1260.dp) 2 else 1
