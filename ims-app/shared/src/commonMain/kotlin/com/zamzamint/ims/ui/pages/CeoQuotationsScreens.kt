package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.CeoQuotationDetail
import com.zamzamint.ims.data.CeoQuotationRow
import com.zamzamint.ims.data.CeoQuotations
import com.zamzamint.ims.data.CeoQuotationsHome
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.rangeOf
import com.zamzamint.ims.platform.rangeText
import com.zamzamint.ims.platform.rememberDateRangePicker
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.DetailRow
import com.zamzamint.ims.ui.components.DetailTable
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.MetricTile
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PhoneActions
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSearchField
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

// ================================================================ CEO Quotations (owner 2026-12-26)

/** The pill colour of a quotation's stage: lime once it became a sale, red when lost, amber while it waits. */
internal fun quotationTone(status: String): PillTone = when (status) {
    "won", "accepted" -> PillTone.Lime
    "rejected", "expired" -> PillTone.Red
    "sent" -> PillTone.Amber
    else -> PillTone.Neutral
}

/**
 * The Quotations card on the CEO home, under the four tiles (CEO-QUOTATIONS-PLAN.md §3): one plain line
 * ("4 waiting · ৳5.5L sold this month") and a door to the page. Hidden by the caller when [home] is null.
 */
@Composable
fun CeoQuotationsCard(home: CeoQuotationsHome, onOpen: () -> Unit, modifier: Modifier = Modifier) {
    BentoCard(modifier.fillMaxWidth(), onClick = onOpen) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.ReceiptLong, Pastel.Lime, 48.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.cq_title), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                Text(
                    Money.digits(
                        if (home.monthCount == 0 && home.openCount == 0) stringResource(R.string.cq_card_none)
                        else stringResource(R.string.cq_card_line, home.openCount, Money.short(home.monthWonAmount, home.currency)),
                    ),
                    style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis,
                )
            }
            Spacer(Modifier.width(8.dp))
            Icon(CeoIcons.KeyboardArrowRight, contentDescription = stringResource(R.string.cq_card_btn), tint = Ims.TextMuted)
        }
    }
}

/**
 * CEO Quotations: one company at a time, the days picked. Who got which quotation, how much, which became a
 * sale; tap one to see it. Every figure is the server's (CeoQuotationFigures); [onNewQuotation] is the staff
 * quotation form, null until that form is in the app.
 */
@Composable
fun CeoQuotationsScreen(
    session: Session,
    load: suspend (companyId: Long?, period: String, status: String, q: String) -> CeoQuotations,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpen: (companyId: Long, id: Long) -> Unit,
    onNewQuotation: ((companyId: Long) -> Unit)? = null,
) {
    var companyId by rememberSaveable { mutableStateOf<Long?>(null) }
    var period by rememberSaveable { mutableStateOf("month") }
    var status by rememberSaveable { mutableStateOf("all") }
    var query by rememberSaveable { mutableStateOf("") }

    PageFrame(stringResource(R.string.cq_title), session, onBack, info = stringResource(R.string.cq_money_info)) {
        Column(Modifier.fillMaxSize()) {
            QuotationPeriodChips(period) { period = it }
            Loadable(load = { load(companyId, period, status, query.trim()) }, onSignedOut = onSignedOut, reloadKey = "$companyId|$period|$status|${query.trim()}") { data ->
                QuotationsBody(
                    data, status, query,
                    onCompany = { companyId = it },
                    onStatus = { status = it },
                    onQuery = { query = it },
                    onOpen = onOpen,
                    onNew = onNewQuotation?.let { open -> { open(data.companyId) } },
                )
            }
        }
    }
}

@Composable
private fun QuotationPeriodChips(period: String, onChange: (String) -> Unit) {
    val chipScroll = rememberScrollState()
    LaunchedEffect(period) { if (period.startsWith("range:")) chipScroll.animateScrollTo(chipScroll.maxValue) }
    Row(
        Modifier.fillMaxWidth().horizontalScroll(chipScroll).padding(horizontal = 16.dp, vertical = 6.dp),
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

@Composable
private fun QuotationsBody(
    data: CeoQuotations,
    status: String,
    query: String,
    onCompany: (Long) -> Unit,
    onStatus: (String) -> Unit,
    onQuery: (String) -> Unit,
    onOpen: (Long, Long) -> Unit,
    /** The staff quotation form; null until it is in the app, when the button explains that in a toast. */
    onNew: (() -> Unit)?,
) {
    // Desktop / wide web window: CeoQuotationsDesktop.kt (the phone below is unchanged).
    if (com.zamzamint.ims.ui.desktop.isDesktop()) return QuotationsDesktopBody(data, status, query, onCompany, onStatus, onQuery, onOpen, onNew)
    val cur = data.currency
    val t = data.totals
    val soon = stringResource(R.string.cq_new_soon)
    LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        // One company at a time (as the Warehouse Center); each chip shows what waits there.
        if (data.companies.size > 1) {
            item {
                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    data.companies.forEach { c ->
                        val label = if (c.openCount > 0) "${c.name} · ${Money.digits(c.openCount.toString())}" else c.name
                        SoftChip(label, c.id == data.companyId, { onCompany(c.id) })
                    }
                }
            }
        }
        item {
            BentoSummary(
                value = Money.short(t.amount, cur),
                label = "${data.companyName} · ${stringResource(R.string.cq_total_quoted)}",
                icon = CeoIcons.ReceiptLong,
                statsInside = true,
                action = if (data.can.create) {
                    { WhitePillButton(stringResource(R.string.cq_new), { onNew?.invoke() ?: AppToast.info(soon) }, icon = CeoIcons.Add) }
                } else null,
                stats = listOf(
                    BentoStat(t.count.toString(), stringResource(R.string.cq_count), CeoIcons.Description, Pastel.Sky, onClick = { onStatus("all") }),
                    BentoStat(t.wonCount.toString(), stringResource(R.string.cq_became_sale), CeoIcons.CheckCircle, Pastel.Mint, onClick = { onStatus("won") }),
                    BentoStat(t.waitingCount.toString(), stringResource(R.string.cq_waiting), CeoIcons.HourglassTop, Pastel.Amber, onClick = { onStatus("waiting") }),
                ),
            )
        }
        item {
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                MetricTile(Money.short(t.soldAmount, cur), stringResource(R.string.cq_sold), CeoIcons.Savings, Pastel.Lime, Modifier.weight(1f), onClick = { onStatus("won") })
                MetricTile(
                    t.winPercent?.let { quotePercent(it) } ?: "—",
                    if (t.winPercent == null) stringResource(R.string.cq_win_none) else stringResource(R.string.cq_win_rate),
                    CeoIcons.TrendingUp, Pastel.Lavender, Modifier.weight(1f),
                )
            }
        }

        // "How much sold where": retail (খুচরা) and wholesale (পাইকারি).
        if (data.byPriceType.any { it.count > 0 }) {
            item { SoftSection(stringResource(R.string.cq_by_type)) }
            items(data.byPriceType.filter { it.count > 0 }, key = { "type-${it.key}" }) { pt ->
                SoftListRow(
                    if (pt.key == "wholesale") CeoIcons.Inventory2 else CeoIcons.ShoppingBag,
                    if (pt.key == "wholesale") Pastel.Peach else Pastel.Mint,
                    pt.label,
                    subtitle = Money.digits(stringResource(R.string.cq_type_line, pt.count, Money.short(pt.amount, cur), pt.wonCount)),
                    trailing = {
                        Column(horizontalAlignment = Alignment.End) {
                            Text(Money.short(pt.soldAmount, cur), fontWeight = FontWeight.ExtraBold, color = Ims.Ink, fontSize = 15.sp, maxLines = 1)
                            Text(stringResource(R.string.cq_sold_short), fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1)
                        }
                    },
                )
            }
        }

        if (data.byStaff.isNotEmpty()) {
            item { SoftSection(stringResource(R.string.cq_who)) }
            items(data.byStaff, key = { "maker-${it.id}-${it.name}" }) { m ->
                SoftListRow(
                    CeoIcons.Person, Pastel.Sky, m.name,
                    subtitle = Money.digits(stringResource(R.string.cq_who_line, m.count, m.wonCount)),
                    trailing = { Text(Money.short(m.amount, cur), fontWeight = FontWeight.ExtraBold, color = Ims.Ink, fontSize = 15.sp) },
                )
            }
        }

        item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                SoftSection(stringResource(R.string.cq_list), Modifier.weight(1f))
                InfoTipButton(stringResource(R.string.cq_money_info), stringResource(R.string.cq_title))
            }
        }
        item {
            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                SoftChip(stringResource(R.string.filter_all), status == "all", { onStatus("all") })
                SoftChip(stringResource(R.string.cq_waiting), status == "waiting", { onStatus("waiting") })
                if (t.acceptedCount > 0 || status == "accepted") SoftChip(stringResource(R.string.cq_accepted), status == "accepted", { onStatus("accepted") })
                SoftChip(stringResource(R.string.cq_became_sale), status == "won", { onStatus("won") })
                SoftChip(stringResource(R.string.cq_lost), status == "lost", { onStatus("lost") })
            }
        }
        item { SoftSearchField(query, onQuery, stringResource(R.string.cq_search)) }
        if (data.items.isEmpty()) {
            item { EmptyBento(stringResource(R.string.cq_empty), compact = true) }
        } else {
            items(data.items, key = { it.id }) { row -> QuotationRow(row, cur) { onOpen(data.companyId, row.id) } }
        }
        item { Spacer(Modifier.height(LocalBarSpace.current + 12.dp)) }
    }
}

@Composable
internal fun QuotationRow(row: CeoQuotationRow, currency: String, onClick: () -> Unit) {
    val name = row.customerName?.takeIf { it.isNotBlank() } ?: stringResource(R.string.cq_no_name)
    val sub = listOfNotNull(
        row.phone,
        row.priceTypeLabel.takeIf { it.isNotBlank() },
        row.reference?.takeIf { it.isNotBlank() }?.let { stringResource(R.string.cq_ref_short, it) },
        row.number,
        row.createdOn.takeIf { it.isNotBlank() },
    ).joinToString(" · ")
    SoftListRow(
        if (row.status == "won") CeoIcons.CheckCircle else CeoIcons.ReceiptLong,
        if (row.status == "won") Pastel.Mint else Pastel.Neutral,
        name,
        subtitle = Money.digits(sub),
        onClick = onClick,
        trailing = {
            Column(horizontalAlignment = Alignment.End) {
                Text(Money.short(row.total, currency), fontWeight = FontWeight.ExtraBold, color = Ims.Ink, fontSize = 15.sp, maxLines = 1)
                Spacer(Modifier.height(3.dp))
                StatusPill(row.statusLabel, quotationTone(row.status), compact = true)
            }
        },
    )
}

internal fun quotePercent(value: Double): String {
    val rounded = kotlin.math.round(value * 10) / 10
    val text = if (rounded == kotlin.math.floor(rounded)) rounded.toLong().toString() else rounded.toString()
    return Money.digits("$text%")
}

/** One quotation: who, phone, who made it, the products, the total, and the order it became. */
@Composable
fun CeoQuotationScreen(
    session: Session,
    load: suspend () -> CeoQuotationDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenOrder: (companyId: Long, orderId: Long) -> Unit,
) {
    PageFrame(stringResource(R.string.cq_title), session, onBack) {
        Loadable(load = load, onSignedOut = onSignedOut) { q -> QuotationDetailBody(q, onOpenOrder) }
    }
}

@Composable
private fun QuotationDetailBody(q: CeoQuotationDetail, onOpenOrder: (Long, Long) -> Unit) {
    if (com.zamzamint.ims.ui.desktop.isDesktop()) return QuotationDetailDesktop(q, onOpenOrder)
    val cur = q.currency
    LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item {
            BentoSummary(
                value = Money.short(q.total, cur),
                label = Money.digits(q.number),
                icon = CeoIcons.ReceiptLong,
                action = { StatusPill(q.statusLabel, quotationTone(q.status)) },
            )
        }
        item {
            DetailTable(
                listOf(
                    DetailRow(stringResource(R.string.cq_detail_customer), q.customerName),
                    DetailRow(
                        stringResource(R.string.cq_detail_phone), q.phone?.let { Money.digits(it) }, oneLine = true,
                        actions = if (q.phone.isNullOrBlank()) null else { { PhoneActions(q.phone) } },
                    ),
                    DetailRow(stringResource(R.string.cq_detail_email), q.email),
                    DetailRow(stringResource(R.string.cq_detail_reference), q.reference),
                    DetailRow(stringResource(R.string.cq_detail_price_type), q.priceTypeLabel),
                    DetailRow(stringResource(R.string.cq_detail_company), q.companyName),
                    DetailRow(stringResource(R.string.cq_detail_made_by), q.createdBy),
                    DetailRow(stringResource(R.string.cq_detail_date), Money.digits(q.createdOn)),
                    DetailRow(stringResource(R.string.cq_detail_valid), Money.digits(q.validUntil)),
                ) + listOfNotNull(
                    q.customerCompany?.takeIf { it.isNotBlank() }?.let { DetailRow(stringResource(R.string.cq_detail_customer_company), it) },
                    q.customerAddress?.takeIf { it.isNotBlank() }?.let { DetailRow(stringResource(R.string.cq_detail_address), it) },
                    q.customerSourceLabel?.takeIf { it.isNotBlank() }?.let { DetailRow(stringResource(R.string.cq_detail_source), it) },
                    q.requiredBy?.takeIf { it.isNotBlank() }?.let { DetailRow(stringResource(R.string.cq_detail_required_by), Money.digits(it)) },
                    q.paymentTerms?.takeIf { it.isNotBlank() }?.let { DetailRow(stringResource(R.string.cq_detail_payment), it) },
                    q.deliveryTerms?.takeIf { it.isNotBlank() }?.let { DetailRow(stringResource(R.string.cq_detail_delivery), it) },
                    q.notes?.takeIf { it.isNotBlank() }?.let { DetailRow(stringResource(R.string.cq_detail_notes), it) },
                ),
            )
        }
        q.order?.let { order ->
            item {
                SoftListRow(
                    CeoIcons.CheckCircle, Pastel.Mint, stringResource(R.string.cq_order),
                    subtitle = Money.digits(stringResource(R.string.cq_order_line, order.number, Money.full(order.total, cur))),
                    onClick = if (q.can.orders) { { onOpenOrder(q.companyId, order.id) } } else null,
                )
            }
        }
        item { SoftSection(stringResource(R.string.cq_items)) }
        items(q.lines, key = { it.id }) { line ->
            SoftListRow(
                CeoIcons.Inventory2, Pastel.Sky,
                listOfNotNull(line.product, line.variant, line.model?.takeIf { it.isNotBlank() }).joinToString(" · "),
                subtitle = Money.digits(
                    stringResource(R.string.cq_line_qty, line.quantity, Money.full(line.unitPrice, cur)) +
                        (line.unit?.takeIf { it.isNotBlank() }?.let { " · $it" } ?: ""),
                ),
                trailing = { Text(Money.short(line.subtotal, cur), fontWeight = FontWeight.ExtraBold, color = Ims.Ink, fontSize = 15.sp) },
            )
        }
        item {
            DetailTable(
                buildList {
                    add(DetailRow(stringResource(R.string.cq_subtotal), Money.full(q.subtotal, cur)))
                    if ((q.discount.toDoubleOrNull() ?: 0.0) > 0.0) add(DetailRow(stringResource(R.string.cq_discount), Money.full(q.discount, cur)))
                    add(DetailRow(stringResource(R.string.cq_total), content = { Text(Money.full(q.total, cur), fontWeight = FontWeight.ExtraBold, color = Ims.Ink) }))
                },
            )
        }
        item { Spacer(Modifier.height(LocalBarSpace.current + 12.dp)) }
    }
}
