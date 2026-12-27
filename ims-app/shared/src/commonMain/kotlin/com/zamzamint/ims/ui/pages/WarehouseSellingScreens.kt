package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.OrderFilter
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.SellingCenter
import com.zamzamint.ims.data.SellingProduct
import com.zamzamint.ims.data.SellingSource
import com.zamzamint.ims.data.SellingTrend
import com.zamzamint.ims.data.DocFile
import com.zamzamint.ims.data.SellingCustomer
import com.zamzamint.ims.data.SellingDues
import com.zamzamint.ims.data.SellingProductDetail
import com.zamzamint.ims.data.SellingProductList
import com.zamzamint.ims.data.SellingReseller
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.ImsAlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton
import com.zamzamint.ims.ui.components.SoftSearchField
import androidx.compose.runtime.rememberCoroutineScope
import kotlinx.coroutines.launch
import com.zamzamint.ims.platform.dayText
import com.zamzamint.ims.platform.rangeOf
import com.zamzamint.ims.platform.rangeText
import com.zamzamint.ims.platform.rememberDateRangePicker
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.MetricTile
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.RemoteImage
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.desktop.LocalContentWidth
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.whGridItems
import com.zamzamint.ims.ui.desktop.whRowColumns
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

// ================================================================ W7: Selling (owner 2026-12-24)

/** Where the Selling pages go. Kept together so each page takes one value. */
class SellingActions(
    /** The orders list narrowed by [OrderFilter], starting on a stage ("all", "waiting", "cancelled", …). */
    val openOrders: (filter: OrderFilter, status: String) -> Unit,
    val openCustomers: (companyId: Long) -> Unit,
    val openCustomer: (companyId: Long, customerId: Long) -> Unit,
    val newOrder: () -> Unit,
    val openProducts: (companyId: Long, period: String) -> Unit,
    val openProduct: (companyId: Long, productId: Long, period: String) -> Unit,
    val openDues: (companyId: Long) -> Unit,
    val openOrder: (companyId: Long, orderId: Long) -> Unit,
    /** The ERP's report file: type "sales" / "profit" / "customer-dues", format "pdf" / "xlsx". */
    val downloadReport: suspend (companyId: Long, type: String, period: String, format: String) -> DocFile,
)

/**
 * Warehouse → Selling: what the chosen company sold and where from, for the days picked.
 * Every figure is the server's (docs/mobile-app/SELLING-PLAN.md): sales are the ERP's counted
 * orders (confirmed, processing, completed) by order date, profit as the ERP's Profit report.
 * Tapping a figure opens what is behind it.
 */
@Composable
fun WarehouseSellingScreen(
    session: Session,
    companyId: Long,
    load: suspend (companyId: Long, period: String) -> SellingCenter,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    actions: SellingActions,
) {
    var period by rememberSaveable { mutableStateOf("today") }

    PageFrame(stringResource(R.string.wh_door_selling), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            PeriodChips(period) { period = it }
            Loadable(load = { load(companyId, period) }, onSignedOut = onSignedOut, reloadKey = "$companyId|$period") { data ->
                SellingBody(data, period, actions, onSignedOut)
            }
        }
    }
}

/** The widest the Selling pages get on a desktop. */
private val SellingDeskWidth = 1080.dp

/** A Selling list's own modifier: on the phone the 16 dp sides it always had; on a desktop the whole width (it scrolls anywhere). */
@Composable
private fun sellingListModifier(): Modifier =
    if (isDesktop()) Modifier.fillMaxSize() else Modifier.fillMaxSize().padding(horizontal = 16.dp)

/** On a desktop the list's content centred no wider than [SellingDeskWidth]; nothing on the phone. */
@Composable
private fun sellingListPadding(): PaddingValues =
    if (isDesktop()) PaddingValues(horizontal = ((LocalContentWidth.current - SellingDeskWidth) / 2).coerceAtLeast(16.dp)) else PaddingValues(0.dp)

/** The days: Today / 7 days / This month / any days on the calendar (as on Reports). */
@Composable
private fun PeriodChips(period: String, onChange: (String) -> Unit) {
    val chipScroll = rememberScrollState()
    LaunchedEffect(period) { if (period.startsWith("range:")) chipScroll.animateScrollTo(chipScroll.maxValue) }
    // On a desktop the chips line up with the centred list under them.
    val side = if (isDesktop()) ((LocalContentWidth.current - SellingDeskWidth) / 2).coerceAtLeast(16.dp) else 16.dp
    Row(
        Modifier.fillMaxWidth().horizontalScroll(chipScroll).padding(horizontal = side, vertical = 6.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        SoftChip(stringResource(R.string.report_today), period == "today", { onChange("today") })
        SoftChip(stringResource(R.string.report_week), period == "week", { onChange("week") })
        SoftChip(stringResource(R.string.report_month), period == "month", { onChange("month") })
        val range = rangeOf(period)
        val pickRange = rememberDateRangePicker { from, to -> onChange("range:$from:$to") }
        SoftChip(range?.let { (f, t) -> rangeText(f, t) } ?: stringResource(R.string.cal_pick_dates), range != null, { pickRange(range?.first, range?.second) })
    }
}

/** "1 Dec – 24 Dec" from the server's from / to. */
@Composable
private fun daysText(from: String, to: String): String {
    val f = runCatching { LocalDate.parse(from) }.getOrNull()
    val t = runCatching { LocalDate.parse(to) }.getOrNull()
    return if (f != null && t != null) rangeText(f, t) else ""
}

@Composable
private fun SellingBody(data: SellingCenter, period: String, actions: SellingActions, onSignedOut: () -> Unit) {
    val cur = data.currency
    val canOrders = data.can.orders
    val company = data.companyId
    // The orders the figures count: this company, these days, counted statuses only.
    val sold = OrderFilter(companyId = company, period = period, counted = true)
    val openSold: (() -> Unit)? = if (canOrders) { { actions.openOrders(sold, "all") } } else null
    var allResellers by remember(data) { mutableStateOf(false) }
    // Desktop (DESKTOP-WEB-PLAN.md): the list centred no wider than SellingDeskWidth, rows two to a line;
    // the phone keeps one column with the same 16 dp sides.
    val cols = whRowColumns()

    LazyColumn(
        sellingListModifier(),
        contentPadding = sellingListPadding(),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        item {
            BentoSummary(
                value = Money.short(data.totals.sales, cur),
                label = "${data.companyName} · ${stringResource(R.string.sell_total)}",
                icon = CeoIcons.TrendingUp,
                modifier = Modifier.padding(top = 2.dp),
                statsInside = true,
                action = openSold?.let { open -> { WhitePillButton(stringResource(R.string.orders_title), open) } },
                stats = listOf(
                    BentoStat(data.totals.orders.toString(), stringResource(R.string.sell_orders), CeoIcons.ShoppingBag, Pastel.Sky, onClick = openSold),
                    BentoStat(Money.short(data.totals.paid, cur), stringResource(R.string.sell_paid), CeoIcons.Savings, Pastel.Mint),
                    BentoStat(Money.short(data.totals.due, cur), stringResource(R.string.sell_due), CeoIcons.Payments, Pastel.Peach),
                ),
            )
        }
        // Up or down on the same number of days just before.
        data.previous.changePercent?.let { change ->
            item {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    val text = percentText(kotlin.math.abs(change))
                    StatusPill(
                        if (change >= 0) "↑ " + stringResource(R.string.sell_vs_before_up, text) else "↓ " + stringResource(R.string.sell_vs_before_down, text),
                        if (change >= 0) PillTone.Lime else PillTone.Red,
                    )
                    Spacer(Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.sell_vs_before_info, Money.full(data.previous.sales, cur) + " (" + daysText(data.previous.from, data.previous.to) + ")"))
                }
            }
        }

        // Money: profit, collected, what customers owe, cancelled / returned.
        item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                SoftSection(stringResource(R.string.sell_money), Modifier.weight(1f))
                InfoTipButton(stringResource(R.string.sell_money_info), stringResource(R.string.sell_money))
            }
        }
        item {
            val lostOrders = data.cancelled.orders + data.returned.orders
            val lostAmount = (data.cancelled.amount.toDoubleOrNull() ?: 0.0) + (data.returned.amount.toDoubleOrNull() ?: 0.0)
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    // Profit is a cost figure: only for someone who may see cost prices (null otherwise).
                    data.totals.profit?.let { profit ->
                        MetricTile(
                            Money.short(profit, cur),
                            stringResource(R.string.sell_profit_margin, percentText(data.totals.marginPercent ?: 0.0)),
                            CeoIcons.TrendingUp, if ((profit.toDoubleOrNull() ?: 0.0) < 0) Pastel.Rose else Pastel.Lime, Modifier.weight(1f),
                        )
                    }
                    MetricTile(Money.short(data.totals.collected, cur), stringResource(R.string.sell_collected), CeoIcons.Savings, Pastel.Mint, Modifier.weight(1f))
                }
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    MetricTile(
                        Money.short(data.customerDue.total, cur), stringResource(R.string.sell_customers_owe),
                        CeoIcons.AccountBalanceWallet, Pastel.Peach, Modifier.weight(1f),
                        onClick = { actions.openDues(company) },
                    )
                    MetricTile(
                        stringResource(R.string.sell_lost_line, lostOrders, Money.short(lostAmount.toString(), cur)),
                        stringResource(R.string.sell_cancelled_returned), CeoIcons.Cancel, Pastel.Rose, Modifier.weight(1f),
                        onClick = if (canOrders) { { actions.openOrders(OrderFilter(companyId = company, period = period), if (data.cancelled.orders > 0 || data.returned.orders == 0) "cancelled" else "returned") } } else null,
                    )
                }
            }
        }

        // What wants a look: sold at a loss, and selling while stock is low (plan §8).
        val att = data.attention
        if (att.loss.isNotEmpty() || att.lowStock.isNotEmpty()) {
            item {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    SoftSection(stringResource(R.string.sell_attention), Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.sell_attention_info), stringResource(R.string.sell_attention))
                }
            }
            whGridItems(att.loss, cols, key = { "loss-${it.productId}" }, spacing = 12.dp) { p ->
                SoftListRow(
                    icon = CeoIcons.WarningAmber, tone = Pastel.Rose,
                    title = p.name,
                    subtitle = stringResource(R.string.sell_loss_title) + " · " +
                        stringResource(R.string.sell_loss_line, p.quantity, Money.full(p.profit.removePrefix("-"), cur)).let(Money::digits),
                    onClick = { actions.openProduct(company, p.productId, period) },
                )
            }
            whGridItems(att.lowStock, cols, key = { "low-${it.productId}" }, spacing = 12.dp) { p ->
                SoftListRow(
                    icon = CeoIcons.Inventory2, tone = Pastel.Amber,
                    title = p.name,
                    subtitle = stringResource(R.string.sell_low_title) + " · " +
                        stringResource(R.string.sell_low_line, p.quantity, p.stock, p.reorderLevel).let(Money::digits),
                    onClick = { actions.openProduct(company, p.productId, period) },
                )
            }
        }

        if (data.totals.orders == 0) {
            item { EmptyBento(stringResource(R.string.sell_empty), art = "ill_website_store", compact = true) }
        } else {
            // Where it sold: one line per source (a website order by its website), biggest first.
            item {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    SoftSection(stringResource(R.string.sell_where), Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.sell_where_info), stringResource(R.string.sell_where))
                }
            }
            whGridItems(data.sources, cols, key = { "src-${it.key}" }, spacing = 12.dp) { src ->
                ShareRow(sourceIcon(src.source), src.source, src.label, listOfNotNull(src.site, stringResource(R.string.sell_orders_count, src.orders)).joinToString(" · "), Money.short(src.sales, cur), src.sharePercent, onClick = if (canOrders) {
                    { actions.openOrders(sold.copy(source = src.source, site = src.storefrontSettingId ?: 0L), "all") }
                } else null)
            }

            // Day by day (month by month for a long range): only worth a chart with two or more bars.
            if (data.trend.points.size > 1) {
                item { TrendCard(data.trend, cur, stringResource(R.string.sell_average, Money.full(data.totals.average, cur))) }
            }

            // Products: the top five with their profit, then every product or a search.
            item { SoftSection(stringResource(R.string.sell_top_products)) }
            if (data.products.isEmpty()) {
                item { EmptyBento(stringResource(R.string.sell_no_products), compact = true) }
            } else {
                whGridItems(data.products.take(5), cols, key = { "p-${it.productId}-${it.name}" }, spacing = 12.dp) { p ->
                    ProductRow(p, cur, onClick = p.productId?.let { id -> { actions.openProduct(company, id, period) } })
                }
            }
            item {
                SoftListRow(
                    icon = CeoIcons.Search, tone = Pastel.Lime,
                    title = stringResource(R.string.sell_products_all),
                    onClick = { actions.openProducts(company, period) },
                )
            }

            // Customers who bought most, and what customers owe.
            if (data.customers.isNotEmpty()) {
                item { SoftSection(stringResource(R.string.sell_top_customers)) }
                whGridItems(data.customers, cols, key = { "c-${it.customerId}" }, spacing = 12.dp) { c ->
                    CustomerRow(c, cur, onClick = if (data.can.customers) { { actions.openCustomer(company, c.customerId) } } else null)
                }
            }
        }

        if (data.customerDue.count > 0) {
            item {
                SoftListRow(
                    icon = CeoIcons.AccountBalanceWallet, tone = Pastel.Peach,
                    title = stringResource(R.string.sell_dues_row),
                    subtitle = stringResource(R.string.sell_dues_count, data.customerDue.count).let(Money::digits),
                    onClick = { actions.openDues(company) },
                    trailing = { StatusPill(Money.short(data.customerDue.total, cur), PillTone.Amber, compact = true) },
                )
            }
        }

        // Each reseller (where resellers are on and this person may see them).
        val resellers = data.resellers.orEmpty()
        if (resellers.isNotEmpty()) {
            item {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    SoftSection(stringResource(R.string.sell_resellers), Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.sell_reseller_info), stringResource(R.string.sell_resellers))
                }
            }
            val shown = if (allResellers) resellers else resellers.take(5)
            whGridItems(shown, cols, key = { "r-${it.id}" }, spacing = 12.dp) { r -> ResellerRow(r, cur) }
            if (resellers.size > 5) {
                item {
                    Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
                        TintPillButton(
                            if (allResellers) stringResource(R.string.sell_show_less) else stringResource(R.string.sell_see_all, resellers.size),
                            { allResellers = !allResellers },
                        )
                    }
                }
            }
        }

        // Orders in hand right now, whatever days are picked: tap a stage to see those orders.
        data.stages?.let { st ->
            item { SoftSection(stringResource(R.string.sell_in_hand)) }
            item {
                val inHand = OrderFilter(companyId = company)
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        MetricTile(st.waiting.toString(), stringResource(R.string.sell_stage_waiting), CeoIcons.HourglassTop, Pastel.Amber, Modifier.weight(1f), onClick = { actions.openOrders(inHand, "waiting") })
                        MetricTile(st.confirmed.toString(), stringResource(R.string.stat_confirmed), CeoIcons.CheckCircle, Pastel.Mint, Modifier.weight(1f), onClick = { actions.openOrders(inHand, "confirmed") })
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        MetricTile(st.processing.toString(), stringResource(R.string.sell_stage_processing), CeoIcons.Inventory2, Pastel.Lavender, Modifier.weight(1f), onClick = { actions.openOrders(inHand, "processing") })
                        MetricTile(st.shipping.toString(), stringResource(R.string.stat_shipping), CeoIcons.LocalShipping, Pastel.Sky, Modifier.weight(1f), onClick = { actions.openOrders(inHand, "shipping") })
                    }
                }
            }
        }

        // The ERP's own report files for these days.
        if (data.can.export) {
            item { SoftSection(stringResource(R.string.sell_reports)) }
            item { ReportRow(R.string.sell_report_sales, R.string.sell_report_sub, CeoIcons.ReceiptLong, Pastel.Sky, onSignedOut) { f -> actions.downloadReport(company, "sales", period, f) } }
            if (data.can.costPrice) item { ReportRow(R.string.sell_report_profit, R.string.sell_report_sub, CeoIcons.TrendingUp, Pastel.Lime, onSignedOut) { f -> actions.downloadReport(company, "profit", period, f) } }
            item { ReportRow(R.string.sell_report_dues, R.string.sell_report_dues_sub, CeoIcons.AccountBalanceWallet, Pastel.Peach, onSignedOut) { f -> actions.downloadReport(company, "customer-dues", period, f) } }
        }

        // The sales work of this company.
        if (data.can.orders || data.can.customers || data.can.createOrder) {
            item { SoftSection(stringResource(R.string.sell_tools)) }
        }
        if (data.can.orders) {
            item {
                SoftListRow(
                    icon = CeoIcons.ShoppingBag, tone = Pastel.Lime,
                    title = stringResource(R.string.orders_title),
                    subtitle = stringResource(R.string.sell_tool_orders_sub),
                    onClick = { actions.openOrders(OrderFilter(companyId = company), "all") },
                )
            }
        }
        if (data.can.customers) {
            item {
                SoftListRow(
                    icon = CeoIcons.Groups, tone = Pastel.Sky,
                    title = stringResource(R.string.customers_title),
                    subtitle = stringResource(R.string.sell_tool_customers_sub),
                    onClick = { actions.openCustomers(company) },
                )
            }
        }
        if (data.can.createOrder) {
            item {
                SoftListRow(
                    icon = CeoIcons.Add, tone = Pastel.Mint,
                    title = stringResource(R.string.order_new).removePrefix("+ "),
                    onClick = actions.newOrder,
                )
            }
        }
        item { Spacer(Modifier.height(pageBottom())) }
    }
}

/** One report file: tap, choose PDF or Excel, and the phone's share sheet opens with it. */
@Composable
private fun ReportRow(
    title: org.jetbrains.compose.resources.StringResource,
    sub: org.jetbrains.compose.resources.StringResource,
    icon: ImageVector,
    tone: Pastel,
    onSignedOut: () -> Unit,
    download: suspend (format: String) -> DocFile,
) {
    var asking by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val name = stringResource(title)
    val busyText = stringResource(R.string.sell_report_busy)
    fun fetch(format: String) {
        asking = false
        if (busy) return
        busy = true
        AppToast.info(busyText)
        scope.launch {
            runCatching { download(format) }
                .onSuccess { file -> com.zamzamint.ims.platform.shareFile(file.bytes, file.name, file.mime, name) }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e)) }
            busy = false
        }
    }
    SoftListRow(icon = icon, tone = tone, title = name, subtitle = stringResource(sub), onClick = { if (!busy) asking = true })
    if (asking) {
        ImsAlertDialog(
            onDismissRequest = { asking = false },
            title = { Text(name) },
            text = { Text(stringResource(R.string.sell_report_pick)) },
            confirmButton = { ImsTextButton(onClick = { fetch("pdf") }) { Text(stringResource(R.string.sell_report_pdf)) } },
            dismissButton = { ImsTextButton(onClick = { fetch("xlsx") }) { Text(stringResource(R.string.sell_report_excel)) } },
        )
    }
}

/** The order's source as a picture: the office, a website, a reseller, a challan… */
@Composable
private fun sourceIcon(source: String): ImageVector = when (source) {
    "storefront", "website_api", "woocommerce" -> CeoIcons.Language
    "crm" -> CeoIcons.SupportAgent
    "chat" -> CeoIcons.Forum
    "offer" -> CeoIcons.Campaign
    "reseller_portal" -> CeoIcons.Handshake
    "nuport_import", "nuport_open" -> CeoIcons.Store
    "trade_challan" -> CeoIcons.ReceiptLong
    else -> CeoIcons.Business
}

private val sourceTones = listOf(Pastel.Lime, Pastel.Sky, Pastel.Lavender, Pastel.Peach, Pastel.Mint, Pastel.Amber, Pastel.Rose)

/** A line with its share of the whole: where it sold, or where one product sold. */
@Composable
private fun ShareRow(icon: ImageVector, toneKey: String, title: String, subtitle: String, value: String, sharePercent: Double, onClick: (() -> Unit)?) {
    val tone = sourceTones[(toneKey.hashCode() and Int.MAX_VALUE) % sourceTones.size]
    BentoCard(Modifier.fillMaxWidth(), onClick, padding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(icon, tone, 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 16.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(Money.digits(subtitle), color = Ims.TextMuted, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Spacer(Modifier.width(8.dp))
            Column(horizontalAlignment = Alignment.End) {
                Text(value, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 16.sp, maxLines = 1)
                Text(Money.digits(percentText(sharePercent)), color = tone.fg, fontWeight = FontWeight.Bold, fontSize = 13.sp)
            }
        }
        Spacer(Modifier.height(10.dp))
        Box(Modifier.fillMaxWidth().height(6.dp).clip(CircleShape).background(Pastel.Neutral.bg)) {
            Box(Modifier.fillMaxWidth((sharePercent / 100.0).toFloat().coerceIn(0.02f, 1f)).height(6.dp).clip(CircleShape).background(tone.fg.copy(alpha = 0.75f)))
        }
    }
}

private fun percentText(p: Double): String {
    val r = kotlin.math.round(p * 10) / 10.0
    return (if (r == kotlin.math.floor(r)) r.toLong().toString() else r.toString()) + "%"
}

/** Bars day by day (or month by month); tap a bar for its day. [pieces]: show pieces too (one product). */
@Composable
private fun TrendCard(trend: SellingTrend, currency: String, subtitle: String, pieces: Boolean = false) {
    val points = trend.points
    val monthly = trend.unit == "month"
    var picked by remember(trend) { mutableIntStateOf(points.lastIndex) }
    val max = points.maxOfOrNull { it.sales.toDoubleOrNull() ?: 0.0 }?.takeIf { it > 0 } ?: 1.0
    fun label(date: String): String = runCatching {
        if (monthly) dayText(LocalDate.parse("$date-01"), "MMM yyyy") else dayText(LocalDate.parse(date), "d MMM")
    }.getOrDefault(date)

    BentoCard(Modifier.fillMaxWidth()) {
        Text(
            stringResource(if (monthly) R.string.sell_by_month else R.string.sell_by_day),
            style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink,
        )
        Text(subtitle, color = Ims.TextMuted, fontSize = 13.sp)
        Spacer(Modifier.height(10.dp))
        points.getOrNull(picked)?.let { p ->
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(label(p.date), color = Ims.TextMuted, fontSize = 13.sp, modifier = Modifier.weight(1f))
                Text(Money.full(p.sales, currency), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 15.sp)
                Spacer(Modifier.width(8.dp))
                StatusPill(
                    if (pieces) stringResource(R.string.sell_pieces, p.quantity) else stringResource(R.string.sell_orders_count, p.orders),
                    PillTone.Neutral, compact = true,
                )
            }
        }
        Spacer(Modifier.height(8.dp))
        val lime = Ims.Lime
        val soft = Pastel.Lime.bg
        val dim = Pastel.Neutral.bg
        Canvas(
            Modifier.fillMaxWidth().height(130.dp).pointerInput(points) {
                detectTapGestures { at ->
                    val slot = size.width.toFloat() / points.size
                    picked = (at.x / slot).toInt().coerceIn(0, points.lastIndex)
                }
            },
        ) {
            val slot = size.width / points.size
            val gap = (slot * 0.28f).coerceAtMost(8.dp.toPx())
            val bar = (slot - gap).coerceAtLeast(1.dp.toPx())
            points.forEachIndexed { i, p ->
                val v = (p.sales.toDoubleOrNull() ?: 0.0) / max
                val h = (size.height * v.toFloat()).coerceAtLeast(3.dp.toPx())
                val x = i * slot + gap / 2
                drawRoundRect(
                    color = if (i == picked) lime else if (v > 0) soft else dim,
                    topLeft = Offset(x, size.height - h),
                    size = Size(bar, h),
                    cornerRadius = CornerRadius((bar / 2).coerceAtMost(6.dp.toPx())),
                )
            }
        }
        Spacer(Modifier.height(6.dp))
        Row {
            Text(label(points.first().date), color = Ims.TextMuted, fontSize = 12.sp, modifier = Modifier.weight(1f))
            Text(label(points.last().date), color = Ims.TextMuted, fontSize = 12.sp)
        }
    }
}

@Composable
private fun ProductPicture(url: String?, size: androidx.compose.ui.unit.Dp = 44.dp) {
    Box(Modifier.size(size).clip(RoundedCornerShape(12.dp)).background(Pastel.Neutral.bg), contentAlignment = Alignment.Center) {
        RemoteImage(url, contentDescription = null, modifier = Modifier.size(size), side = 160) {
            PastelBadge(CeoIcons.Inventory2, Pastel.Lime, size)
        }
    }
}

@Composable
private fun ProductRow(p: SellingProduct, currency: String, onClick: (() -> Unit)?) {
    BentoCard(Modifier.fillMaxWidth(), onClick, padding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            ProductPicture(p.imageUrl)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(p.name, color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 15.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(
                    if (p.sold) p.profit?.let { stringResource(R.string.sell_revenue_profit, Money.full(p.revenue, currency), Money.full(it, currency)) } ?: Money.full(p.revenue, currency)
                    else listOfNotNull(p.sku, stringResource(R.string.sell_not_sold)).joinToString(" · "),
                    color = Ims.TextMuted, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
            }
            Spacer(Modifier.width(8.dp))
            StatusPill(stringResource(R.string.sell_pieces, p.quantity), if (p.sold) PillTone.Lime else PillTone.Neutral, compact = true)
        }
    }
}

@Composable
private fun CustomerRow(c: SellingCustomer, currency: String, onClick: (() -> Unit)?) {
    SoftListRow(
        icon = CeoIcons.Person, tone = Pastel.Sky,
        title = c.name,
        subtitle = stringResource(R.string.sell_customer_line, c.orders, Money.full(c.sales, currency)).let(Money::digits),
        onClick = onClick,
        trailing = if ((c.due.toDoubleOrNull() ?: 0.0) > 0) {
            { StatusPill(stringResource(R.string.sell_owes, Money.short(c.due, currency)), PillTone.Amber, compact = true) }
        } else null,
    )
}

@Composable
private fun ResellerRow(r: SellingReseller, currency: String) {
    SoftListRow(
        icon = CeoIcons.Handshake, tone = Pastel.Lavender,
        title = r.name,
        subtitle = stringResource(R.string.sell_reseller_line, r.orders, Money.full(r.profit, currency)).let(Money::digits),
        trailing = { StatusPill(Money.short(r.sales, currency), PillTone.Lime, compact = true) },
    )
}

// ---------------------------------------------------------------- All products, or find one

/** Every product sold in the days picked, most pieces first; the search also finds one that did not sell. */
@Composable
fun WarehouseSellingProductsScreen(
    session: Session,
    companyId: Long,
    initialPeriod: String,
    load: suspend (companyId: Long, period: String, q: String, sort: String) -> SellingProductList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenProduct: (companyId: Long, productId: Long, period: String) -> Unit,
) {
    var period by rememberSaveable { mutableStateOf(initialPeriod) }
    var query by rememberSaveable { mutableStateOf("") }
    var sort by rememberSaveable { mutableStateOf("quantity") }
    // "Most profit" only for someone who may see cost prices (the server says so with the list).
    var canSortByProfit by rememberSaveable { mutableStateOf(false) }

    PageFrame(stringResource(R.string.sell_products_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            PeriodChips(period) { period = it }
            SoftSearchField(query, { query = it }, stringResource(R.string.sell_products_search_hint))
            // Most pieces, most money or most profit first.
            Row(
                Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                SoftChip(stringResource(R.string.sell_sort_quantity), sort == "quantity", { sort = "quantity" })
                SoftChip(stringResource(R.string.sell_sort_revenue), sort == "revenue", { sort = "revenue" })
                if (canSortByProfit) SoftChip(stringResource(R.string.sell_sort_profit), sort == "profit", { sort = "profit" })
            }
            Loadable(load = { load(companyId, period, query, sort) }, onSignedOut = onSignedOut, reloadKey = "$companyId|$period|$query|$sort") { data ->
                LaunchedEffect(data.can.costPrice) { canSortByProfit = data.can.costPrice }
                val cols = whRowColumns()
                LazyColumn(
                    sellingListModifier(),
                    contentPadding = sellingListPadding(),
                    verticalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    item { Spacer(Modifier.height(2.dp)) }
                    if (data.items.isEmpty()) {
                        item { EmptyBento(stringResource(R.string.sell_no_products), compact = true) }
                    }
                    whGridItems(data.items, cols, key = { "p-${it.productId}-${it.name}" }, spacing = 10.dp) { p ->
                        ProductRow(p, data.currency, onClick = p.productId?.let { id -> { onOpenProduct(companyId, id, period) } })
                    }
                    item { Spacer(Modifier.height(pageBottom())) }
                }
            }
        }
    }
}

// ---------------------------------------------------------------- One product

/** One product's selling: pieces, money, profit, the prices, where from, day by day, latest orders. */
@Composable
fun WarehouseSellingProductScreen(
    session: Session,
    companyId: Long,
    productId: Long,
    initialPeriod: String,
    load: suspend (companyId: Long, productId: Long, period: String) -> SellingProductDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenOrder: (companyId: Long, orderId: Long) -> Unit,
) {
    var period by rememberSaveable { mutableStateOf(initialPeriod) }

    PageFrame(stringResource(R.string.wh_door_selling), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            PeriodChips(period) { period = it }
            Loadable(load = { load(companyId, productId, period) }, onSignedOut = onSignedOut, reloadKey = "$companyId|$productId|$period") { d ->
                ProductBody(d, onOpenOrder)
            }
        }
    }
}

@Composable
private fun ProductBody(d: SellingProductDetail, onOpenOrder: (companyId: Long, orderId: Long) -> Unit) {
    val cur = d.currency
    LazyColumn(
        sellingListModifier(),
        contentPadding = sellingListPadding(),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        // The product: picture, name, stock now, when it last sold.
        item {
            BentoCard(Modifier.fillMaxWidth().padding(top = 2.dp), padding = PaddingValues(14.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    ProductPicture(d.product.imageUrl, 64.dp)
                    Spacer(Modifier.width(14.dp))
                    Column(Modifier.weight(1f)) {
                        Text(d.product.name, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 18.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                        d.product.sku?.let { Text(it, color = Ims.TextMuted, fontSize = 13.sp, maxLines = 1) }
                        Spacer(Modifier.height(6.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            if (d.product.lowStock) {
                                StatusPill(stringResource(R.string.sell_product_low, d.product.stock), PillTone.Red, compact = true)
                            } else {
                                StatusPill(stringResource(R.string.sell_product_stock, d.product.stock), PillTone.Lime, compact = true)
                            }
                        }
                        Spacer(Modifier.height(4.dp))
                        Text(
                            d.product.lastSold?.let { last -> stringResource(R.string.sell_product_last, runCatching { dayText(LocalDate.parse(last)) }.getOrDefault(last)) }
                                ?: stringResource(R.string.sell_product_never),
                            color = Ims.TextMuted, fontSize = 13.sp,
                        )
                    }
                }
            }
        }
        item {
            BentoSummary(
                value = d.totals.quantity.toString(),
                label = stringResource(R.string.sell_product_sold),
                icon = CeoIcons.Inventory2,
                statsInside = true,
                stats = listOfNotNull(
                    BentoStat(Money.short(d.totals.revenue, cur), stringResource(R.string.sell_product_revenue), CeoIcons.Payments, Pastel.Sky),
                    d.totals.profit?.let { profit -> BentoStat(Money.short(profit, cur), stringResource(R.string.sell_profit), CeoIcons.TrendingUp, if ((profit.toDoubleOrNull() ?: 0.0) < 0) Pastel.Rose else Pastel.Mint) },
                    BentoStat(Money.short(d.totals.averagePrice, cur), stringResource(R.string.sell_product_avg), CeoIcons.Sell, Pastel.Lavender),
                ),
            )
        }
        d.previous.changePercent?.let { change ->
            item {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    val text = percentText(kotlin.math.abs(change))
                    StatusPill(
                        if (change >= 0) "↑ " + stringResource(R.string.sell_vs_before_up, text) else "↓ " + stringResource(R.string.sell_vs_before_down, text),
                        if (change >= 0) PillTone.Lime else PillTone.Red,
                    )
                    Spacer(Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.sell_product_vs_before_info, d.previous.quantity.toString(), Money.full(d.previous.revenue, cur)).let(Money::digits))
                }
            }
        }
        val low = d.totals.lowestPrice
        val high = d.totals.highestPrice
        if (low != null && high != null && d.totals.quantity > 0) {
            item {
                StatusPill(stringResource(R.string.sell_product_range, Money.full(low, cur), Money.full(high, cur)), PillTone.Neutral)
            }
        }
        if (d.totals.quantity == 0) {
            item { EmptyBento(stringResource(R.string.sell_not_sold), compact = true) }
        } else {
            item { SoftSection(stringResource(R.string.sell_where)) }
            items(d.sources, key = { "ps-${it.key}" }) { s ->
                ShareRow(sourceIcon(s.source), s.source, s.label, listOfNotNull(s.site, stringResource(R.string.sell_pieces, s.quantity)).joinToString(" · "), Money.short(s.revenue, cur), s.sharePercent, onClick = null)
            }
            if (d.trend.points.size > 1) {
                item { TrendCard(d.trend, cur, stringResource(R.string.sell_orders_count, d.totals.orders), pieces = true) }
            }
            if (d.recent.isNotEmpty()) {
                item { SoftSection(stringResource(R.string.sell_product_recent)) }
                items(d.recent, key = { "ro-${it.orderId}" }) { r ->
                    SoftListRow(
                        icon = CeoIcons.ReceiptLong, tone = Pastel.Sky,
                        title = r.orderNumber,
                        subtitle = listOfNotNull(
                            r.orderDate?.let { runCatching { dayText(LocalDate.parse(it), "d MMM") }.getOrDefault(it) },
                            stringResource(R.string.sell_recent_line, r.customerName, r.quantity, Money.full(r.unitPrice, cur)),
                        ).joinToString(" · ").let(Money::digits),
                        onClick = if (d.can.orders) { { onOpenOrder(r.companyId, r.orderId) } } else null,
                        trailing = { StatusPill(Money.short(r.total, cur), PillTone.Lime, compact = true) },
                    )
                }
            }
        }
        item { Spacer(Modifier.height(pageBottom())) }
    }
}

// ---------------------------------------------------------------- What customers owe

/** What customers owe now (the ERP's Customer dues report), biggest first. */
@Composable
fun WarehouseSellingDuesScreen(
    session: Session,
    companyId: Long,
    load: suspend (companyId: Long) -> SellingDues,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenCustomer: (companyId: Long, customerId: Long) -> Unit,
) {
    PageFrame(stringResource(R.string.sell_customers_owe), session, onBack) {
        Loadable(load = { load(companyId) }, onSignedOut = onSignedOut, reloadKey = companyId) { d ->
            LazyColumn(
                sellingListModifier(),
                contentPadding = sellingListPadding(),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                item {
                    BentoSummary(
                        value = Money.short(d.total, d.currency),
                        label = stringResource(R.string.sell_customers_owe),
                        icon = CeoIcons.AccountBalanceWallet,
                        modifier = Modifier.padding(top = 2.dp),
                        statsInside = true,
                        stats = listOf(BentoStat(d.count.toString(), stringResource(R.string.customers_title), CeoIcons.Groups, Pastel.Sky)),
                    )
                }
                if (d.items.isEmpty()) {
                    item { EmptyBento(stringResource(R.string.sell_dues_empty), compact = true) }
                }
                items(d.items, key = { "d-${it.customerId}" }) { c ->
                    SoftListRow(
                        icon = CeoIcons.Person, tone = Pastel.Peach,
                        title = c.name,
                        subtitle = c.phone,
                        onClick = if (d.can.customers) { { onOpenCustomer(c.companyId, c.customerId) } } else null,
                        trailing = { StatusPill(Money.full(c.due, d.currency), PillTone.Amber, compact = true) },
                    )
                }
                item { Spacer(Modifier.height(pageBottom())) }
            }
        }
    }
}
