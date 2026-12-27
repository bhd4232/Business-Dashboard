package com.zamzamint.ims.ui.desktop

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffBackground
import com.zamzamint.ims.ui.staff.StaffPageFrame
import com.zamzamint.ims.ui.staff.staffText

/*
 * Desktop pieces of the Manager portal (owner 2026-12-27, DESKTOP-WEB-PLAN.md, area "manager").
 * Every piece is the phone layout untouched on the phone app (each checks isDesktop()); on a
 * wide window it centres the page, lays lists in a grid, puts short fields side by side,
 * splits detail pages into a main and a side column, and shows ledgers as aligned tables.
 * Only layout: no colours, fonts, texts or figures of its own.
 */

/** How wide a Manager page grows on a desktop, by kind of page. */
object MgrWidth {
    /** Lists and dashboards (cards in a grid). */
    val List: Dp = DesktopMaxWidth

    /** Detail pages and ledgers (main + side column). */
    val Detail: Dp = 1180.dp

    /** A single form (fields in two columns where they are short). */
    val Form: Dp = 800.dp
}

/**
 * The Manager page frame: on the phone app exactly [StaffPageFrame]; on a desktop the same
 * frame (title row included) centred and no wider than [maxWidth], on the same page background.
 */
@Composable
fun ManagerFrame(
    session: Session,
    titleA: String,
    titleB: String,
    onBack: (() -> Unit)?,
    maxWidth: Dp = MgrWidth.List,
    actions: @Composable RowScope.() -> Unit = {},
    content: @Composable ColumnScope.() -> Unit,
) {
    if (!isDesktop()) {
        StaffPageFrame(session, titleA, titleB, onBack, actions, content)
        return
    }
    StaffBackground {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
            Box(Modifier.widthIn(max = maxWidth).fillMaxSize().padding(horizontal = 12.dp)) {
                StaffPageFrame(session, titleA, titleB, onBack, actions, content)
            }
        }
    }
}

/** A centred page body of at most [maxWidth] on a desktop (Manager Home has its own top bar, no frame). */
@Composable
fun ManagerCentered(maxWidth: Dp = MgrWidth.List, content: @Composable () -> Unit) {
    if (!isDesktop()) {
        content()
        return
    }
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
        Box(Modifier.widthIn(max = maxWidth).fillMaxSize().padding(horizontal = 12.dp)) { content() }
    }
}

/**
 * The rows of a lazy list as a grid of [columns] cells (from [desktopColumns]); with one column
 * it is the plain `items(...)` of the phone app. Cells of a row share the tallest cell's height.
 */
fun <T> LazyListScope.mgrGridItems(
    rows: List<T>,
    columns: Int,
    key: ((T) -> Any)? = null,
    gap: Dp = 12.dp,
    content: @Composable (T) -> Unit,
) {
    if (columns <= 1) {
        items(rows, key = key) { content(it) }
        return
    }
    items(rows.chunked(columns), key = key?.let { k -> { chunk: List<T> -> k(chunk.first()) } }) { chunk ->
        MgrGridRow(chunk, columns, gap, content)
    }
}

/** The same grid inside a scrolling column (no lazy list): [items] in rows of [columns]. */
@Composable
fun <T> MgrGrid(items: List<T>, columns: Int, gap: Dp = 12.dp, content: @Composable (T) -> Unit) {
    if (columns <= 1) {
        items.forEach { content(it) }
        return
    }
    Column(verticalArrangement = Arrangement.spacedBy(gap)) {
        items.chunked(columns).forEach { chunk -> MgrGridRow(chunk, columns, gap, content) }
    }
}

@Composable
private fun <T> MgrGridRow(chunk: List<T>, columns: Int, gap: Dp, content: @Composable (T) -> Unit) {
    Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(gap)) {
        chunk.forEach { item -> Box(Modifier.weight(1f).fillMaxHeight()) { content(item) } }
        repeat(columns - chunk.size) { Spacer(Modifier.weight(1f)) }
    }
}

/**
 * Two short fields: side by side on a desktop, one under the other (each full width, straight
 * into the surrounding column, as before) on the phone app.
 */
@Composable
fun MgrPair(gap: Dp = 12.dp, first: @Composable (Modifier) -> Unit, second: @Composable (Modifier) -> Unit) {
    if (isDesktop()) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(gap), verticalAlignment = Alignment.Top) {
            first(Modifier.weight(1f))
            second(Modifier.weight(1f))
        }
    } else {
        first(Modifier.fillMaxWidth())
        second(Modifier.fillMaxWidth())
    }
}

/**
 * Desktop only: a main column and a side column of [side] width (status, totals, actions).
 * On a narrow desktop window (under [MgrSplitMinWidth] for the page) the two stack, the side
 * column first when [asideFirst] (a detail page's status card), else after the main one.
 */
@Composable
fun MgrSplit(
    side: Dp = 380.dp,
    gap: Dp = 16.dp,
    modifier: Modifier = Modifier,
    asideFirst: Boolean = false,
    main: @Composable ColumnScope.() -> Unit,
    aside: @Composable ColumnScope.() -> Unit,
) {
    if (LocalContentWidth.current < MgrSplitMinWidth) {
        Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            if (asideFirst) { aside(); main() } else { main(); aside() }
        }
        return
    }
    Row(modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(gap), verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp), content = main)
        Column(Modifier.width(side), verticalArrangement = Arrangement.spacedBy(12.dp), content = aside)
    }
}

/** Below this page width [MgrSplit] stacks its two columns. */
val MgrSplitMinWidth: Dp = 1000.dp

/** Desktop only: [count] equal cells in one row (a Bento row of 3–4 tiles). */
@Composable
fun MgrBentoRow(count: Int, gap: Dp = 12.dp, cell: @Composable (index: Int, modifier: Modifier) -> Unit) {
    Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(gap)) {
        repeat(count) { i -> cell(i, Modifier.weight(1f).fillMaxHeight()) }
    }
}

// ---------------------------------------------------------------- ledger tables (desktop only)

/** Width of one figure column of a ledger table. */
val LedgerColumn: Dp = 170.dp

/** The header line of a ledger table: the first column's name, then the figure columns' names (right-aligned). */
@Composable
fun LedgerHead(first: String, figures: List<String>, column: Dp = LedgerColumn, trailingWidth: Dp = 0.dp) {
    Row(
        Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(first.uppercase(), style = staffText(11.sp, FontWeight.SemiBold, Staff.Muted).copy(letterSpacing = 0.6.sp), modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
        figures.forEach { f ->
            Text(
                f.uppercase(), style = staffText(11.sp, FontWeight.SemiBold, Staff.Muted).copy(letterSpacing = 0.6.sp),
                textAlign = TextAlign.End, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.width(column),
            )
        }
        if (trailingWidth > 0.dp) Spacer(Modifier.width(trailingWidth + 12.dp))
    }
    Box(Modifier.fillMaxWidth().height(1.dp).background(Staff.Line))
}

/** One figure of a ledger line: its text (blank = empty cell) and colour. */
class LedgerFigure(val text: String?, val color: Color = Staff.Ink, val strong: Boolean = false)

/**
 * One line of a ledger table: [label] (+ a small [note]) in the first column, then the figures
 * right-aligned in fixed columns so every number of a column lines up. [shaded] = soft row.
 */
@Composable
fun LedgerLine(
    label: String,
    note: String? = null,
    figures: List<LedgerFigure>,
    column: Dp = LedgerColumn,
    strong: Boolean = false,
    labelColor: Color = Staff.Ink,
    shaded: Boolean = false,
    onClick: (() -> Unit)? = null,
    trailingWidth: Dp = 0.dp,
    trailing: (@Composable RowScope.() -> Unit)? = null,
) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp))
            .then(if (shaded) Modifier.background(Staff.PageSoft) else Modifier)
            .then(if (onClick != null) Modifier.clickable(onClick = onClick).handCursor() else Modifier)
            .padding(horizontal = 12.dp, vertical = 9.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Text(label, style = staffText(14.sp, if (strong) FontWeight.Bold else FontWeight.SemiBold, labelColor), maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (!note.isNullOrBlank()) Text(note, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        figures.forEach { f ->
            Text(
                f.text.orEmpty(),
                style = staffText(14.5.sp, if (strong || f.strong) FontWeight.Bold else FontWeight.SemiBold, f.color),
                textAlign = TextAlign.End, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.width(column),
            )
        }
        if (trailing != null || trailingWidth > 0.dp) {
            Spacer(Modifier.width(12.dp))
            Row(
                if (trailingWidth > 0.dp) Modifier.width(trailingWidth) else Modifier,
                horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.End),
                verticalAlignment = Alignment.CenterVertically,
            ) { trailing?.invoke(this) }
        }
    }
}

/** A thin rule between ledger lines. */
@Composable
fun LedgerRule() {
    Box(Modifier.fillMaxWidth().padding(horizontal = 12.dp).height(1.dp).background(Staff.Line))
}

/**
 * A list page's search box and its filter chips: one line on a desktop (search 420 dp wide,
 * the chips beside it), one under the other on the phone app (as before).
 */
@Composable
fun MgrSearchBar(search: @Composable () -> Unit, filters: @Composable () -> Unit) {
    if (!isDesktop()) {
        search()
        filters()
        return
    }
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.width(420.dp)) { search() }
        Box(Modifier.weight(1f)) { filters() }
    }
}

/**
 * A page's action buttons: one scrolling line on the phone app (as before); on a desktop they
 * wrap onto more lines instead of hiding past the edge.
 */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun MgrButtonRow(content: @Composable () -> Unit) {
    if (isDesktop()) {
        FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { content() }
    } else {
        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) { content() }
    }
}
