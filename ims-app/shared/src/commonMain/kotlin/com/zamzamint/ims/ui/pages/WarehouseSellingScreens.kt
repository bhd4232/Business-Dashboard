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
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

// ================================================================ W7: Selling (owner 2026-12-24)

/**
 * Warehouse → Selling: what the chosen company sold and where from, for the days picked.
 * Every figure is the server's (docs/mobile-app/SELLING-PLAN.md): sales are the ERP's counted
 * orders (confirmed, processing, completed) by order date, as on the ERP's sales report.
 * Tapping a figure opens the orders behind it.
 */
@Composable
fun WarehouseSellingScreen(
    session: Session,
    companyId: Long,
    load: suspend (companyId: Long, period: String) -> SellingCenter,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** The orders list narrowed by [OrderFilter], starting on a stage ("all", "waiting", …). */
    onOpenOrders: (filter: OrderFilter, status: String) -> Unit,
    onOpenCustomers: (companyId: Long) -> Unit,
    onNewOrder: () -> Unit,
) {
    var period by rememberSaveable { mutableStateOf("today") }

    PageFrame(stringResource(R.string.wh_door_selling), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            // The days: Today / 7 days / This month / any days on the calendar (as on Reports).
            val chipScroll = rememberScrollState()
            LaunchedEffect(period) { if (period.startsWith("range:")) chipScroll.animateScrollTo(chipScroll.maxValue) }
            Row(
                Modifier.fillMaxWidth().horizontalScroll(chipScroll).padding(horizontal = 16.dp, vertical = 6.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                SoftChip(stringResource(R.string.report_today), period == "today", { period = "today" })
                SoftChip(stringResource(R.string.report_week), period == "week", { period = "week" })
                SoftChip(stringResource(R.string.report_month), period == "month", { period = "month" })
                val range = rangeOf(period)
                val pickRange = rememberDateRangePicker { from, to -> period = "range:$from:$to" }
                SoftChip(range?.let { (f, t) -> rangeText(f, t) } ?: stringResource(R.string.cal_pick_dates), range != null, { pickRange(range?.first, range?.second) })
            }

            Loadable(load = { load(companyId, period) }, onSignedOut = onSignedOut, reloadKey = "$companyId|$period") { data ->
                SellingBody(data, period, onOpenOrders, onOpenCustomers, onNewOrder)
            }
        }
    }
}

@Composable
private fun SellingBody(
    data: SellingCenter,
    period: String,
    onOpenOrders: (filter: OrderFilter, status: String) -> Unit,
    onOpenCustomers: (companyId: Long) -> Unit,
    onNewOrder: () -> Unit,
) {
    val cur = data.currency
    val canOrders = data.can.orders
    // The orders the figures count: this company, these days, counted statuses only.
    val sold = OrderFilter(companyId = data.companyId, period = period, counted = true)
    val openSold: (() -> Unit)? = if (canOrders) { { onOpenOrders(sold, "all") } } else null
    var allProducts by remember(data) { mutableStateOf(false) }

    LazyColumn(
        Modifier.fillMaxSize().padding(horizontal = 16.dp),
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
            items(data.sources, key = { "src-${it.key}" }) { src ->
                SourceRow(src, cur, onClick = if (canOrders) {
                    { onOpenOrders(sold.copy(source = src.source, site = src.storefrontSettingId ?: 0L), "all") }
                } else null)
            }

            // Day by day (month by month for a long range): only worth a chart with two or more bars.
            if (data.trend.points.size > 1) {
                item { TrendCard(data.trend, cur, data.totals.average) }
            }

            item { SoftSection(stringResource(R.string.sell_top_products)) }
            if (data.products.isEmpty()) {
                item { EmptyBento(stringResource(R.string.sell_no_products), compact = true) }
            } else {
                val shown = if (allProducts) data.products else data.products.take(5)
                items(shown, key = { "p-${it.productId}-${it.name}" }) { p -> ProductRow(p, cur) }
                if (data.products.size > 5) {
                    item {
                        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
                            TintPillButton(
                                if (allProducts) stringResource(R.string.sell_show_less) else stringResource(R.string.sell_see_all, data.products.size),
                                { allProducts = !allProducts },
                            )
                        }
                    }
                }
            }
        }

        // Orders in hand right now, whatever days are picked: tap a stage to see those orders.
        data.stages?.let { st ->
            item { SoftSection(stringResource(R.string.sell_in_hand)) }
            item {
                val inHand = OrderFilter(companyId = data.companyId)
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        MetricTile(st.waiting.toString(), stringResource(R.string.sell_stage_waiting), CeoIcons.HourglassTop, Pastel.Amber, Modifier.weight(1f), onClick = { onOpenOrders(inHand, "waiting") })
                        MetricTile(st.confirmed.toString(), stringResource(R.string.stat_confirmed), CeoIcons.CheckCircle, Pastel.Mint, Modifier.weight(1f), onClick = { onOpenOrders(inHand, "confirmed") })
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        MetricTile(st.processing.toString(), stringResource(R.string.sell_stage_processing), CeoIcons.Inventory2, Pastel.Lavender, Modifier.weight(1f), onClick = { onOpenOrders(inHand, "processing") })
                        MetricTile(st.shipping.toString(), stringResource(R.string.stat_shipping), CeoIcons.LocalShipping, Pastel.Sky, Modifier.weight(1f), onClick = { onOpenOrders(inHand, "shipping") })
                    }
                }
            }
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
                    onClick = { onOpenOrders(OrderFilter(companyId = data.companyId), "all") },
                )
            }
        }
        if (data.can.customers) {
            item {
                SoftListRow(
                    icon = CeoIcons.Groups, tone = Pastel.Sky,
                    title = stringResource(R.string.customers_title),
                    subtitle = stringResource(R.string.sell_tool_customers_sub),
                    onClick = { onOpenCustomers(data.companyId) },
                )
            }
        }
        if (data.can.createOrder) {
            item {
                SoftListRow(
                    icon = CeoIcons.Add, tone = Pastel.Mint,
                    title = stringResource(R.string.order_new).removePrefix("+ "),
                    onClick = onNewOrder,
                )
            }
        }
        item { Spacer(Modifier.height(pageBottom())) }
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

@Composable
private fun SourceRow(src: SellingSource, currency: String, onClick: (() -> Unit)?) {
    val tone = sourceTones[(src.source.hashCode() and Int.MAX_VALUE) % sourceTones.size]
    BentoCard(Modifier.fillMaxWidth(), onClick, padding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(sourceIcon(src.source), tone, 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(src.label, color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 16.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(
                    listOfNotNull(src.site, stringResource(R.string.sell_orders_count, src.orders)).joinToString(" · ").let(Money::digits),
                    color = Ims.TextMuted, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
            }
            Spacer(Modifier.width(8.dp))
            Column(horizontalAlignment = Alignment.End) {
                Text(Money.short(src.sales, currency), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 16.sp, maxLines = 1)
                Text(Money.digits(percentText(src.sharePercent)), color = tone.fg, fontWeight = FontWeight.Bold, fontSize = 13.sp)
            }
        }
        Spacer(Modifier.height(10.dp))
        // Its share of the sales.
        Box(Modifier.fillMaxWidth().height(6.dp).clip(CircleShape).background(Pastel.Neutral.bg)) {
            Box(Modifier.fillMaxWidth((src.sharePercent / 100.0).toFloat().coerceIn(0.02f, 1f)).height(6.dp).clip(CircleShape).background(tone.fg.copy(alpha = 0.75f)))
        }
    }
}

private fun percentText(p: Double): String {
    val r = kotlin.math.round(p * 10) / 10.0
    return (if (r == kotlin.math.floor(r)) r.toLong().toString() else r.toString()) + "%"
}

@Composable
private fun TrendCard(trend: SellingTrend, currency: String, average: String) {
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
        Text(stringResource(R.string.sell_average, Money.full(average, currency)), color = Ims.TextMuted, fontSize = 13.sp)
        Spacer(Modifier.height(10.dp))
        // The tapped bar's day, its sales and orders.
        points.getOrNull(picked)?.let { p ->
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(label(p.date), color = Ims.TextMuted, fontSize = 13.sp, modifier = Modifier.weight(1f))
                Text(Money.full(p.sales, currency), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 15.sp)
                Spacer(Modifier.width(8.dp))
                StatusPill(stringResource(R.string.sell_orders_count, p.orders), PillTone.Neutral, compact = true)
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
private fun ProductRow(p: SellingProduct, currency: String) {
    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(44.dp).clip(RoundedCornerShape(12.dp)).background(Pastel.Neutral.bg), contentAlignment = Alignment.Center) {
                RemoteImage(p.imageUrl, contentDescription = null, modifier = Modifier.size(44.dp), side = 120) {
                    PastelBadge(CeoIcons.Inventory2, Pastel.Lime, 44.dp)
                }
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(p.name, color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 15.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(Money.full(p.revenue, currency), color = Ims.TextMuted, fontSize = 13.sp, maxLines = 1)
            }
            Spacer(Modifier.width(8.dp))
            StatusPill(stringResource(R.string.sell_pieces, p.quantity), PillTone.Lime, compact = true)
        }
    }
}
