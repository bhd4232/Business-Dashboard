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
 * Desktop pieces of the website area (website tools, the office Feed, Profile / More), owner
 * 2026-12-27, DESKTOP-WEB-PLAN.md. Used only behind isDesktop(); the phone app never draws them.
 */

/** [content] centred and no wider than [maxWidth] (a form, a feed column). */
@Composable
fun DesktopNarrow(maxWidth: Dp, modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    Box(modifier.fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
        Column(Modifier.widthIn(max = maxWidth).fillMaxWidth(), content = content)
    }
}

/**
 * A main column and a side column next to each other (an editor and its publish / settings box,
 * a detail and its actions). The side column has a fixed [sideWidth]; the main one takes the rest,
 * up to [mainMax].
 */
@Composable
fun DesktopSplit(
    modifier: Modifier = Modifier,
    sideWidth: Dp = 340.dp,
    mainMax: Dp = Dp.Unspecified,
    gap: Dp = 20.dp,
    spacing: Dp = 12.dp,
    main: @Composable ColumnScope.() -> Unit,
    side: @Composable ColumnScope.() -> Unit,
) {
    Box(modifier.fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
        val rowMod = if (mainMax == Dp.Unspecified) Modifier.fillMaxWidth() else Modifier.widthIn(max = mainMax + gap + sideWidth).fillMaxWidth()
        Row(rowMod, verticalAlignment = Alignment.Top) {
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(spacing), content = main)
            Spacer(Modifier.width(gap))
            Column(Modifier.width(sideWidth), verticalArrangement = Arrangement.spacedBy(spacing), content = side)
        }
    }
}

/**
 * A plain (not lazy) grid of [items] in [columns] equal columns, for short lists inside a page that
 * already scrolls. The last row is filled with empty cells so every card keeps the same width.
 */
@Composable
fun <T> DesktopGrid(
    items: List<T>,
    columns: Int,
    modifier: Modifier = Modifier,
    spacing: Dp = 14.dp,
    cell: @Composable (T) -> Unit,
) {
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(spacing)) {
        items.chunked(columns.coerceAtLeast(1)).forEach { row ->
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(spacing), verticalAlignment = Alignment.Top) {
                row.forEach { item -> Box(Modifier.weight(1f)) { cell(item) } }
                repeat(columns - row.size) { Spacer(Modifier.weight(1f)) }
            }
        }
    }
}
