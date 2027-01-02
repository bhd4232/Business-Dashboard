package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowBack
import androidx.compose.material.icons.automirrored.outlined.Assignment
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.BarChart
import androidx.compose.material.icons.outlined.Cancel
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.People
import androidx.compose.material.icons.outlined.QrCodeScanner
import androidx.compose.material.icons.outlined.Receipt
import androidx.compose.material.icons.outlined.Sell
import androidx.compose.material.icons.outlined.Storefront
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.OrderList
import com.zamzamint.ims.data.OrderRow
import com.zamzamint.ims.data.SalesReportResponse
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.desktop.DesktopBody
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.isWideDesktop
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.gridItems
import com.zamzamint.ims.ui.desktop.handCursor

/*
 * Staff-only versions of the Reports and Orders pages (owner 2026-12-08: the new look is
 * for the Staff side only; the CEO keeps the old pages). Same API, same permissions and the
 * same actions as ReportsScreen / OrdersScreen — only the look differs.
 */

/** Page frame: back button + optional actions, sample mark, two-tone title. */
@Composable
fun StaffPageFrame(
    session: Session,
    titleA: String,
    titleB: String,
    onBack: (() -> Unit)?,
    actions: @Composable RowScope.() -> Unit = {},
    content: @Composable ColumnScope.() -> Unit,
) {
    StaffBackground {
        // Desktop (DESKTOP-WEB-PLAN.md): the page body is centred and no wider than DesktopMaxWidth.
        val body: @Composable (@Composable ColumnScope.() -> Unit) -> Unit = { inner ->
            if (isDesktop()) DesktopBody(modifier = Modifier.safeDrawingPadding(), content = inner)
            else Column(Modifier.fillMaxSize().safeDrawingPadding(), content = inner)
        }
        body {
            Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                if (onBack != null) CircleButton(Icons.AutoMirrored.Outlined.ArrowBack, stringResource(R.string.back), onBack)
                else Row(verticalAlignment = Alignment.CenterVertically) {
                    // Tab pages have no back button: the brand dots sit there instead, as on Staff Home.
                    Box(Modifier.size(10.dp).clip(CircleShape).background(Staff.Ink))
                    Spacer(Modifier.width(4.dp))
                    Box(Modifier.size(10.dp).clip(CircleShape).background(Staff.LimeStrong))
                }
                Spacer(Modifier.weight(1f))
                if (session.sample) {
                    StaffSampleMark(stringResource(R.string.sample_badge))
                    Spacer(Modifier.width(8.dp))
                }
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), content = actions)
            }
            Box(Modifier.padding(start = 18.dp, end = 18.dp, top = 16.dp, bottom = 4.dp)) {
                TwoToneTitle(titleA, titleB, 32.sp)
            }
            content()
        }
    }
}

// ================================================================ Sales report

@Composable
fun StaffReportsScreen(
    session: Session,
    load: suspend (period: String) -> SalesReportResponse,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var period by rememberSaveable { mutableStateOf("today") }
    var companyIndex by rememberSaveable { mutableIntStateOf(0) }

    StaffPageFrame(session, stringResource(R.string.staff_report_a), stringResource(R.string.staff_report_b), onBack) {
        // A picked range is the last chip: bring it into view (owner 2026-12-17).
        val chipScroll = rememberScrollState()
        LaunchedEffect(period) { if (period.startsWith("range:")) chipScroll.animateScrollTo(chipScroll.maxValue) }
        Row(
            Modifier.fillMaxWidth().horizontalScroll(chipScroll).padding(horizontal = 16.dp, vertical = 10.dp),
            horizontalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            StaffChip(stringResource(R.string.report_today), period == "today") { period = "today" }
            StaffChip(stringResource(R.string.report_week), period == "week") { period = "week" }
            StaffChip(stringResource(R.string.report_month), period == "month") { period = "month" }
            // Any days on the calendar (owner 2026-12-17).
            val range = com.zamzamint.ims.platform.rangeOf(period)
            val pickRange = com.zamzamint.ims.platform.rememberDateRangePicker { from, to -> period = "range:$from:$to" }
            StaffChip(range?.let { (f, t) -> com.zamzamint.ims.platform.rangeText(f, t) } ?: stringResource(R.string.cal_pick_dates), range != null) { pickRange(range?.first, range?.second) }
        }
        Loadable(load = { load(period) }, onSignedOut = onSignedOut, reloadKey = period) { report ->
            val companies = report.companies
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState())
                    .padding(start = 16.dp, end = 16.dp, top = 2.dp, bottom = 16.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (companies.size > 1) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        companies.forEachIndexed { i, c -> StaffChip(c.companyName, i == companyIndex) { companyIndex = i } }
                    }
                }
                val co = companies.getOrNull(companyIndex.coerceIn(0, (companies.size - 1).coerceAtLeast(0)))
                if (co == null) {
                    StaffEmpty()
                    return@Column
                }

                // Shared pieces: the phone stacks them, a desktop window lays them in a Bento grid.
                val salesCard: @Composable () -> Unit = {
                    StaffCard {
                        CardHeader(Icons.Outlined.BarChart, stringResource(R.string.report_period_sales), co.companyName) {
                            StaffPill(co.currency, Tint.Plain)
                        }
                        Spacer(Modifier.height(12.dp))
                        BigNumber(Money.full(co.periodSales, co.currency), 48.sp)
                        Text(stringResource(R.string.staff_orders_n, co.periodOrders), style = staffText(12.sp, FontWeight.Normal, Staff.Muted))
                        if (co.topProducts.isNotEmpty()) {
                            Spacer(Modifier.height(16.dp))
                            StaffBarChart(
                                co.topProducts.take(5).map { p ->
                                    BarItem(p.name, p.revenue.toFloatOrNull() ?: 0f, Money.short(p.revenue, co.currency))
                                },
                                height = 120.dp,
                            )
                            Spacer(Modifier.height(4.dp))
                            Text(
                                stringResource(R.string.report_top_products),
                                style = staffText(11.sp, FontWeight.Medium, Staff.Muted),
                                modifier = Modifier.align(Alignment.CenterHorizontally),
                            )
                        }
                    }
                }
                val kpis: @Composable () -> Unit = {
                    KpiStrip(
                        listOf(
                            Kpi(stringResource(R.string.stat_collected), Money.short(co.collectionsToday, co.currency), Icons.Outlined.Payments, Tint.Mint),
                            Kpi(stringResource(R.string.stat_spent), Money.short(co.expensesToday, co.currency), Icons.Outlined.Receipt, Tint.Peach),
                            Kpi(stringResource(R.string.report_account_balance), Money.short(co.accountBalance, co.currency), Icons.Outlined.AccountBalance, Tint.Sky),
                        ),
                    )
                }
                val dues: @Composable () -> Unit = {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        SmallStat(stringResource(R.string.report_customer_due), Money.short(co.customerDue, co.currency), Icons.Outlined.People, Modifier.weight(1f))
                        SmallStat(stringResource(R.string.report_supplier_due), Money.short(co.supplierDue, co.currency), Icons.Outlined.Storefront, Modifier.weight(1f))
                    }
                }
                val watchRows: List<@Composable () -> Unit> = listOf(
                    {
                        StaffRow(Icons.Outlined.Inventory2, Tint.Rose, stringResource(R.string.stat_low_stock), onClick = null) {
                            StaffPill(co.lowStockCount.toString(), if (co.lowStockCount > 0) Tint.Rose else Tint.Plain)
                        }
                    },
                    {
                        StaffRow(Icons.AutoMirrored.Outlined.Assignment, Tint.Lavender, stringResource(R.string.staff_purchases_running), onClick = null) {
                            StaffPill(co.purchasesInProgress.toString(), Tint.Lavender)
                        }
                    },
                    {
                        StaffRow(Icons.Outlined.Sell, Tint.Amber, stringResource(R.string.staff_web_pending), onClick = null) {
                            StaffPill(co.storefrontPending.toString(), if (co.storefrontPending > 0) Tint.Amber else Tint.Plain)
                        }
                    },
                )
                if (isDesktop()) {
                    if (isWideDesktop()) {
                        Row(horizontalArrangement = Arrangement.spacedBy(14.dp), verticalAlignment = Alignment.Top) {
                            Box(Modifier.weight(1.3f)) { salesCard() }
                            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                                kpis()
                                dues()
                            }
                        }
                    } else {
                        salesCard()
                        kpis()
                        dues()
                    }
                    SectionHead(stringResource(R.string.staff_watch))
                    val cols = desktopColumns(minCell = 300.dp, max = 3)
                    com.zamzamint.ims.ui.desktop.SimpleGrid(watchRows, cols) { it() }
                    return@Column
                }
                salesCard()
                kpis()
                dues()

                SectionHead(stringResource(R.string.staff_watch))
                watchRows.forEach { it() }
            }
        }
    }
}

@Composable
private fun SmallStat(label: String, value: String, icon: androidx.compose.ui.graphics.vector.ImageVector, modifier: Modifier = Modifier) {
    Column(
        modifier
            .clip(RoundedCornerShape(24.dp))
            .background(Color.White.copy(alpha = 0.9f))
            .border(1.dp, Color.White, RoundedCornerShape(24.dp))
            .padding(14.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, null, tint = Staff.Muted, modifier = Modifier.size(15.dp))
            Spacer(Modifier.width(6.dp))
            Text(label, style = staffText(11.5.sp, FontWeight.Medium, Staff.Muted), maxLines = 1)
        }
        Spacer(Modifier.height(8.dp))
        Text(value, style = staffText(22.sp, FontWeight.Normal).copy(letterSpacing = (-0.4).sp), maxLines = 1)
    }
}

@Composable
fun StaffEmpty() {
    StaffCard {
        Column(Modifier.fillMaxWidth().padding(vertical = 20.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            TintIcon(Icons.Outlined.Inbox, Tint.Plain, size = 56.dp, iconSize = 26.dp)
            Spacer(Modifier.height(10.dp))
            Text(stringResource(R.string.staff_nothing_here), style = staffText(14.sp, FontWeight.Medium, Staff.Muted))
        }
    }
}

// ================================================================ Orders

private val OrderStages = listOf("all", "confirmed", "processing", "shipping", "completed")

private fun stageTint(stage: String): Tint = when (stage) {
    "confirmed" -> Tint.Lime
    "processing" -> Tint.Amber
    "shipping" -> Tint.Sky
    "completed", "delivered" -> Tint.Mint
    "cancelled", "returned" -> Tint.Rose
    else -> Tint.Plain
}

private fun stageIcon(stage: String) = when (stage) {
    "shipping" -> Icons.Outlined.LocalShipping
    "completed", "delivered" -> Icons.Outlined.TaskAlt
    "cancelled", "returned" -> Icons.Outlined.Cancel
    else -> Icons.Outlined.Receipt
}

@Composable
fun StaffOrdersScreen(
    session: Session,
    load: suspend (status: String, query: String) -> OrderList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onCustomers: () -> Unit,
    onNewOrder: () -> Unit,
    onOpenOrder: (OrderRow) -> Unit,
    /**
     * Desktop only (DESKTOP-WEB-PLAN.md): when given, a wide desktop window shows the list on
     * the left and the picked order in this pane on the right, instead of opening a new page.
     */
    orderPane: (@Composable (row: OrderRow, onClose: () -> Unit) -> Unit)? = null,
    /** Scan parcels (ERP audit A5, StaffScanParcels.kt); shown with sales.update. */
    scanParcels: ScanParcelsActions? = null,
) {
    var status by rememberSaveable { mutableStateOf("all") }
    var query by rememberSaveable { mutableStateOf("") }
    var scanning by remember { mutableStateOf(false) }
    var reload by remember { mutableStateOf(0) }
    val canScan = scanParcels != null && session.user.hasPermission("sales.update")
    if (scanning && scanParcels != null) {
        ScanParcelsDialog(session, scanParcels, onSignedOut, onDismiss = { scanning = false }, onMoved = { reload++ })
    }

    if (isDesktop()) {
        StaffOrdersDesktop(session, load, onSignedOut, onBack, onCustomers, onNewOrder, onOpenOrder, orderPane, status, { status = it }, query, { query = it })
        return
    }

    Box(Modifier.fillMaxSize()) {
        StaffPageFrame(
            session, stringResource(R.string.staff_orders_a), stringResource(R.string.staff_orders_b), onBack,
            actions = {
                if (canScan) CircleButton(Icons.Outlined.QrCodeScanner, stringResource(R.string.scan_parcel_title), { scanning = true })
                CircleButton(Icons.Outlined.People, stringResource(R.string.customers_title), onCustomers)
            },
        ) {
            Box(Modifier.padding(horizontal = 16.dp, vertical = 10.dp)) {
                StaffSearch(query, { query = it }, stringResource(R.string.orders_search_hint))
            }
            Loadable(load = { load(status, query) }, onSignedOut = onSignedOut, reloadKey = "$status|$query|$reload") { data ->
                val counts = data.counts
                LazyColumn(
                    Modifier.fillMaxSize(),
                    verticalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    item {
                        Row(
                            Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 2.dp),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                        ) {
                            OrderStages.forEach { st ->
                                val n = when (st) {
                                    "confirmed" -> counts.confirmed
                                    "processing" -> counts.processing
                                    "shipping" -> counts.shipping
                                    "completed" -> counts.completed
                                    else -> counts.all
                                }
                                StaffChip(stageLabel(st), status == st, n) { status = st }
                            }
                        }
                    }
                    item {
                        Row(Modifier.padding(horizontal = 16.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            StageBento(
                                label = stringResource(R.string.stat_shipping), value = counts.shipping, icon = Icons.Outlined.LocalShipping,
                                lime = true, action = stringResource(R.string.staff_open_list), modifier = Modifier.weight(1f),
                            ) { status = "shipping" }
                            StageBento(
                                label = stringResource(R.string.stat_completed), value = counts.completed, icon = Icons.Outlined.TaskAlt,
                                lime = false, action = stringResource(R.string.staff_open_list), modifier = Modifier.weight(1f),
                            ) { status = "completed" }
                        }
                    }
                    if (data.items.isEmpty()) {
                        item { Box(Modifier.padding(horizontal = 16.dp)) { StaffEmpty() } }
                    } else {
                        items(data.items, key = { "${it.companyId}-${it.id}" }) { row ->
                            Box(Modifier.padding(horizontal = 16.dp)) { OrderLine(row) { onOpenOrder(row) } }
                        }
                    }
                    item { Spacer(Modifier.height(96.dp + LocalBarSpace.current)) }
                }
            }
        }
        if (session.user.hasPermission("sales.create")) {
            InkFab(
                Icons.Outlined.Add, stringResource(R.string.order_new), onNewOrder,
                Modifier.align(Alignment.BottomEnd).navigationBarsPadding().padding(end = 18.dp, bottom = 18.dp + LocalBarSpace.current),
            )
        }
    }
}

// ---------------------------------------------------------------- Orders on a desktop window

@Composable
private fun StaffOrdersDesktop(
    session: Session,
    load: suspend (status: String, query: String) -> OrderList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onCustomers: () -> Unit,
    onNewOrder: () -> Unit,
    onOpenOrder: (OrderRow) -> Unit,
    orderPane: (@Composable (row: OrderRow, onClose: () -> Unit) -> Unit)?,
    status: String,
    onStatus: (String) -> Unit,
    query: String,
    onQuery: (String) -> Unit,
) {
    var picked by remember { mutableStateOf<OrderRow?>(null) }
    val twoPane = orderPane != null && isWideDesktop()
    val open: (OrderRow) -> Unit = { row -> if (twoPane) picked = row else onOpenOrder(row) }

    StaffPageFrame(
        session, stringResource(R.string.staff_orders_a), stringResource(R.string.staff_orders_b), onBack,
        actions = {
            if (session.user.hasPermission("sales.create")) {
                Box(Modifier.handCursor()) { StaffActionPill(stringResource(R.string.order_new), strong = true, onClick = onNewOrder) }
            }
            Box(Modifier.handCursor()) { CircleButton(Icons.Outlined.People, stringResource(R.string.customers_title), onCustomers) }
        },
    ) {
        Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.widthIn(max = 460.dp).weight(1f, fill = false)) {
                StaffSearch(query, onQuery, stringResource(R.string.orders_search_hint))
            }
        }
        Loadable(load = { load(status, query) }, onSignedOut = onSignedOut, reloadKey = "$status|$query") { data ->
            val counts = data.counts
            val list: @Composable (Modifier, Int) -> Unit = { modifier, columns ->
                LazyColumn(modifier, verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    item {
                        Row(
                            Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 2.dp),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                        ) {
                            OrderStages.forEach { st ->
                                val n = when (st) {
                                    "confirmed" -> counts.confirmed
                                    "processing" -> counts.processing
                                    "shipping" -> counts.shipping
                                    "completed" -> counts.completed
                                    else -> counts.all
                                }
                                Box(Modifier.handCursor()) { StaffChip(stageLabel(st), status == st, n) { onStatus(st) } }
                            }
                        }
                    }
                    if (data.items.isEmpty()) {
                        item { Box(Modifier.padding(horizontal = 16.dp)) { StaffEmpty() } }
                    } else {
                        gridItems(data.items, columns, key = { "${it.companyId}-${it.id}" }) { row ->
                            val selected = picked?.let { it.id == row.id && it.companyId == row.companyId } == true
                            Box(
                                Modifier.handCursor().then(
                                    if (selected) Modifier.border(2.dp, Staff.LimeStrong, RoundedCornerShape(24.dp)) else Modifier,
                                ),
                            ) { OrderLine(row) { open(row) } }
                        }
                    }
                    item { Spacer(Modifier.height(24.dp)) }
                }
            }
            Column(Modifier.fillMaxSize()) {
                // One Bento row of the four stages; a tap filters the list.
                Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    listOf(
                        Triple("confirmed", counts.confirmed, Icons.Outlined.Receipt),
                        Triple("processing", counts.processing, Icons.Outlined.Receipt),
                        Triple("shipping", counts.shipping, Icons.Outlined.LocalShipping),
                        Triple("completed", counts.completed, Icons.Outlined.TaskAlt),
                    ).forEach { (st, n, icon) ->
                        StageBento(
                            label = stageLabel(st), value = n, icon = icon,
                            lime = status == st, action = stringResource(R.string.staff_open_list),
                            modifier = Modifier.weight(1f).handCursor(),
                        ) { onStatus(st) }
                    }
                }
                Spacer(Modifier.height(6.dp))
                val row = picked
                if (twoPane && row != null) {
                    Row(Modifier.fillMaxSize(), horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                        list(Modifier.weight(0.85f).fillMaxHeight(), 1)
                        Box(
                            Modifier.weight(1.15f).fillMaxHeight().padding(end = 16.dp, bottom = 16.dp)
                                .clip(RoundedCornerShape(26.dp)).border(1.dp, Staff.Line, RoundedCornerShape(26.dp)),
                        ) {
                            // The pane's own width, so the order page inside lays out for it (one column).
                            androidx.compose.foundation.layout.BoxWithConstraints(Modifier.fillMaxSize()) {
                                val paneWidth = maxWidth
                                androidx.compose.runtime.CompositionLocalProvider(com.zamzamint.ims.ui.desktop.LocalContentWidth provides paneWidth) {
                                    orderPane(row) { picked = null }
                                }
                            }
                        }
                    }
                } else {
                    list(Modifier.fillMaxSize(), desktopColumns(minCell = 400.dp, max = 3))
                }
            }
        }
    }
}

@Composable
private fun stageLabel(stage: String): String = when (stage) {
    "confirmed" -> stringResource(R.string.stat_confirmed)
    "processing" -> stringResource(R.string.staff_stage_processing)
    "shipping" -> stringResource(R.string.stat_shipping)
    "completed" -> stringResource(R.string.stat_completed)
    else -> stringResource(R.string.staff_all)
}

@Composable
private fun StageBento(
    label: String,
    value: Int,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    lime: Boolean,
    action: String,
    modifier: Modifier = Modifier,
    onClick: () -> Unit,
) {
    Column(
        modifier
            .clip(RoundedCornerShape(24.dp))
            .background(if (lime) Staff.Lime else Color.White.copy(alpha = 0.9f))
            .border(1.dp, Color.White.copy(alpha = if (lime) 0.6f else 1f), RoundedCornerShape(24.dp))
            .pressable(onClick)
            .padding(14.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, null, tint = if (lime) Staff.Ink.copy(alpha = 0.65f) else Staff.Muted, modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(6.dp))
            Text(label, style = staffText(12.sp, FontWeight.Medium, if (lime) Staff.Ink.copy(alpha = 0.65f) else Staff.Muted), maxLines = 1)
        }
        Spacer(Modifier.height(6.dp))
        Text(value.toString(), style = staffText(30.sp, FontWeight.Light).copy(letterSpacing = (-0.6).sp))
        Spacer(Modifier.height(8.dp))
        StaffPill(action, if (lime) Tint.Plain else Tint.Mint, white = lime)
    }
}

@Composable
private fun OrderLine(row: OrderRow, onClick: () -> Unit) {
    val tint = stageTint(row.stage)
    StaffRow(
        stageIcon(row.stage), tint,
        title = row.orderNumber,
        note = listOfNotNull(
            row.customerName.ifBlank { null },
            staffItemsLabel(row.itemsCount),
        ).joinToString(" · "),
        onClick = onClick,
        showArrow = false,
    ) {
        Column(horizontalAlignment = Alignment.End) {
            Text(Money.full(row.totalAmount, row.currency), style = staffText(14.sp, FontWeight.SemiBold), maxLines = 1)
            Spacer(Modifier.height(4.dp))
            StaffPill(row.stageLabel.ifBlank { row.stage }, tint, height = 22.dp)
        }
    }
}
