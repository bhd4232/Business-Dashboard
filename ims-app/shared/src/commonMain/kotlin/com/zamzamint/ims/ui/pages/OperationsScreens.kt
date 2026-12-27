package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.ui.desktop.adaptiveItems
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.isWideDesktop
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.wrapContentWidth
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.BentoStat
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.Search
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.draw.clip
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CourierBookingRow
import com.zamzamint.ims.data.CourierReturnRow
import com.zamzamint.ims.data.EmailThreadDetail
import com.zamzamint.ims.data.EmailThreadList
import com.zamzamint.ims.data.EmailThreadRow
import com.zamzamint.ims.data.FraudCheckResponse
import com.zamzamint.ims.data.MailboxOption
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.ResellerPayoutRow
import com.zamzamint.ims.data.ResellerRow
import com.zamzamint.ims.data.SalesReportResponse
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.SmsSummaryResponse
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.NewPill
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.SoftSearchField
import com.zamzamint.ims.ui.components.SoftSurface
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.components.RoundIconAction
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.platform.format

/*
 * ERP Reports, Courier / Fraud Check, Email & SMS, and Resellers screens
 * (docs/mobile-app/ERP-MODULES.md §1, §4, §7, §8).
 */

// ================================================================ Sales Reports

@Composable
fun ReportsScreen(
    session: Session,
    load: suspend (period: String) -> SalesReportResponse,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var period by remember { mutableStateOf("today") }

    PageFrame(stringResource(R.string.erp_reports), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            // A picked range is the last chip: bring it into view (owner 2026-12-17).
            val chipScroll = rememberScrollState()
            LaunchedEffect(period) { if (period.startsWith("range:")) chipScroll.animateScrollTo(chipScroll.maxValue) }
            Row(Modifier.fillMaxWidth().horizontalScroll(chipScroll).padding(horizontal = 16.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OpsChip(stringResource(R.string.report_today), period == "today") { period = "today" }
                OpsChip(stringResource(R.string.report_week), period == "week") { period = "week" }
                OpsChip(stringResource(R.string.report_month), period == "month") { period = "month" }
                // Any days on the calendar (owner 2026-12-17).
                val range = com.zamzamint.ims.platform.rangeOf(period)
                val pickRange = com.zamzamint.ims.platform.rememberDateRangePicker { from, to -> period = "range:$from:$to" }
                OpsChip(range?.let { (f, t) -> com.zamzamint.ims.platform.rangeText(f, t) } ?: stringResource(R.string.cal_pick_dates), range != null) { pickRange(range?.first, range?.second) }
            }

            Loadable(load = { load(period) }, onSignedOut = onSignedOut, reloadKey = period) { report ->
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    report.companies.forEach { co ->
                        // Desktop: the summary and the full figures of one company side by side.
                        val wideRow: @Composable (@Composable () -> Unit, @Composable () -> Unit) -> Unit = { a, b ->
                            if (isWideDesktop()) {
                                Row(horizontalArrangement = Arrangement.spacedBy(14.dp), verticalAlignment = Alignment.Top) {
                                    Column(Modifier.weight(1f)) { a() }
                                    Column(Modifier.weight(1f)) { b() }
                                }
                            } else {
                                a()
                                b()
                            }
                        }
                        wideRow({
                        BentoSummary(
                            value = Money.short(co.periodSales, co.currency),
                            label = "${co.companyName} · ${stringResource(R.string.report_period_sales)}",
                            icon = CeoIcons.TrendingUp,
                            stats = listOf(
                                BentoStat(Money.short(co.salesToday, co.currency), stringResource(R.string.stat_sales), CeoIcons.ShoppingBag, Pastel.Mint),
                                BentoStat(Money.short(co.collectionsToday, co.currency), stringResource(R.string.stat_collected), CeoIcons.Savings, Pastel.Sky),
                                BentoStat(Money.short(co.expensesToday, co.currency), stringResource(R.string.stat_spent), CeoIcons.Receipt, Pastel.Peach),
                            ),
                        )
                        }, {
                        OpsCard {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(co.companyName, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                StatusPill(co.currency, PillTone.Neutral)
                            }
                            OpsLine(stringResource(R.string.report_period_sales), "${Money.full(co.periodSales, co.currency)} (${co.periodOrders})", bold = true)
                            HorizontalDivider(color = Ims.Outline)
                            OpsLine(stringResource(R.string.report_sales_today), Money.full(co.salesToday, co.currency))
                            OpsLine(stringResource(R.string.report_collections_today), Money.full(co.collectionsToday, co.currency))
                            OpsLine(stringResource(R.string.report_expenses_today), Money.full(co.expensesToday, co.currency))
                            HorizontalDivider(color = Ims.Outline)
                            OpsLine(stringResource(R.string.report_account_balance), Money.full(co.accountBalance, co.currency), bold = true)
                            OpsLine(stringResource(R.string.report_customer_due), Money.full(co.customerDue, co.currency))
                            OpsLine(stringResource(R.string.report_supplier_due), Money.full(co.supplierDue, co.currency))
                            Text(
                                stringResource(R.string.report_alerts, co.lowStockCount, co.purchasesInProgress, co.storefrontPending),
                                style = MaterialTheme.typography.bodySmall,
                                color = Ims.TextMuted,
                            )
                            if (co.topProducts.isNotEmpty()) {
                                HorizontalDivider(color = Ims.Outline)
                                Text(stringResource(R.string.report_top_products), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                                co.topProducts.forEach { p ->
                                    OpsLine("${p.name} (${p.quantity})", Money.full(p.revenue, co.currency))
                                }
                            }
                        }
                        })
                    }
                    Spacer(Modifier.height(pageBottom()))
                }
            }
        }
    }
}

// ================================================================ Courier & Fraud Check

@Composable
fun CourierScreen(
    session: Session,
    loadBookings: suspend (status: String, q: String) -> List<CourierBookingRow>,
    onSync: suspend (companyId: Long, id: Long) -> String?,
    onFraudCheck: suspend (phone: String) -> FraudCheckResponse,
    loadReturns: suspend () -> List<CourierReturnRow>,
    onCompleteReturn: suspend (companyId: Long, id: Long) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var tab by remember { mutableStateOf("bookings") } // bookings | fraud | returns
    var bookingStatus by remember { mutableStateOf("active") }
    var query by remember { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var fraudPhone by remember { mutableStateOf("") }
    var fraudResult by remember { mutableStateOf<FraudCheckResponse?>(null) }
    var fraudError by remember { mutableStateOf<Throwable?>(null) }
    var busy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    PageFrame(stringResource(R.string.erp_courier), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OpsChip(stringResource(R.string.courier_tab_bookings), tab == "bookings") { tab = "bookings" }
                OpsChip(stringResource(R.string.courier_tab_fraud), tab == "fraud") { tab = "fraud" }
                OpsChip(stringResource(R.string.courier_tab_returns), tab == "returns") { tab = "returns" }
            }

            when (tab) {
                "bookings" -> {
                    Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OpsChip(stringResource(R.string.courier_filter_active), bookingStatus == "active") { bookingStatus = "active" }
                        OpsChip(stringResource(R.string.product_filter_all), bookingStatus == "all") { bookingStatus = "all" }
                    }
                    SoftSearchField(query, { query = it }, stringResource(R.string.orders_search_hint))
                    Loadable(load = { loadBookings(bookingStatus, query) }, onSignedOut = onSignedOut, reloadKey = "$bookingStatus|$query|$reload") { items ->
                        run {
                            // Desktop: the cards in a grid (DESKTOP-WEB-PLAN.md); the phone keeps one per row.
                            val cols = desktopColumns(minCell = 380.dp, max = 3)
                            LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                                item {
                                    BentoSummary(
                                        value = items.size.toString(),
                                        label = stringResource(R.string.courier_tab_bookings),
                                        icon = CeoIcons.LocalShipping,
                                        modifier = Modifier.padding(top = 4.dp),
                                        stats = listOf(
                                            BentoStat(items.count { !it.trackingId.isNullOrBlank() }.toString(), stringResource(R.string.stat_tracked), CeoIcons.QrCode2, Pastel.Sky),
                                            BentoStat(items.map { it.provider }.filter { it.isNotBlank() }.distinct().size.toString(), stringResource(R.string.stat_providers), CeoIcons.Business, Pastel.Lavender),
                                        ),
                                    )
                                }
                                if (items.isEmpty()) item { SoftEmpty() }
                                adaptiveItems(items, cols, key = { "${it.companyId}-${it.id}" }) { b ->
                                    OpsCard {
                                        Row(verticalAlignment = Alignment.CenterVertically) {
                                            Text(b.orderNumber.ifBlank { b.trackingId.orEmpty() }, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                            StatusPill(b.statusLabel, if (b.status == "delivered") PillTone.Lime else if (b.status == "returned" || b.status == "cancelled") PillTone.Red else PillTone.Amber)
                                        }
                                        Text(listOfNotNull(b.provider, b.trackingId, b.recipientName).joinToString(" · "), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                                        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                            Text("${stringResource(R.string.courier_cod_label)}: ${Money.full(b.codAmount, b.currency)}", style = MaterialTheme.typography.titleSmall, color = Ims.Ink, modifier = Modifier.weight(1f))
                                            b.recipientPhone?.takeIf { it.isNotBlank() }?.let { phone ->
                                                RoundIconAction(CeoIcons.Call, null, { com.zamzamint.ims.platform.dialNumber(phone) })
                                                Spacer(Modifier.width(8.dp))
                                            }
                                            if (b.canSync) {
                                                TintPillButton(stringResource(R.string.courier_sync_btn), tone = Pastel.Lime, strong = true, enabled = !busy, onClick = {
                                                    busy = true
                                                    scope.launch {
                                                        runCatching { onSync(b.companyId, b.id) }
                                                            .onSuccess { msg -> com.zamzamint.ims.ui.components.AppToast.show(msg ?: Strings.get(R.string.ok_done)); reload++ }
                                                            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else com.zamzamint.ims.ui.components.AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e)) }
                                                        busy = false
                                                    }
                                                })
                                            }
                                        }
                                    }
                                }
                                item { Spacer(Modifier.height(pageBottom())) }
                            }
                        }
                    }
                }

                "fraud" -> {
                    Column(
                        Modifier.fillMaxSize().then(if (isDesktop()) Modifier.widthIn(max = 760.dp) else Modifier)
                            .verticalScroll(rememberScrollState()).padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        OpsCard {
                            OutlinedTextField(
                                value = fraudPhone, onValueChange = { fraudPhone = it },
                                label = { Text(stringResource(R.string.order_customer_phone)) },
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                                singleLine = true, modifier = Modifier.fillMaxWidth(),
                            )
                            LimeActionButton(stringResource(R.string.fraud_check_btn), onClick = {
                                if (busy || fraudPhone.isBlank()) return@LimeActionButton
                                busy = true; fraudError = null
                                scope.launch {
                                    runCatching { onFraudCheck(fraudPhone) }
                                        .onSuccess { fraudResult = it }
                                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else fraudError = e }
                                    busy = false
                                }
                            }, modifier = Modifier.fillMaxWidth())
                            ErrorLine(fraudError?.let { errorText(it) })
                        }

                        fraudResult?.let { res ->
                            OpsCard {
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Text(res.phone, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                    res.overallRatio?.let { r ->
                                        StatusPill(
                                            stringResource(R.string.fraud_overall_ratio, String.format("%.1f", r)),
                                            if (r >= 75.0) PillTone.Lime else if (r >= 50.0) PillTone.Amber else PillTone.Red,
                                        )
                                    }
                                }
                                Text(
                                    stringResource(R.string.fraud_local_history, res.localOrders.total, res.localOrders.completed, res.localOrders.cancelled, res.localOrders.returned),
                                    style = MaterialTheme.typography.bodyMedium,
                                    color = Ims.Ink,
                                )
                                if (res.couriers.isEmpty()) {
                                    Text(stringResource(R.string.fraud_no_external), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                } else {
                                    HorizontalDivider(color = Ims.Outline)
                                    res.couriers.forEach { c ->
                                        OpsLine(c.name, "${c.delivered}/${c.total} (${c.cancelled} ✕)")
                                    }
                                }
                            }
                        }
                    }
                }

                else -> {
                    Loadable(load = loadReturns, onSignedOut = onSignedOut, reloadKey = reload) { items ->
                        run {
                            // Desktop: the cards in a grid (DESKTOP-WEB-PLAN.md); the phone keeps one per row.
                            val cols = desktopColumns(minCell = 380.dp, max = 3)
                            LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                                item {
                                    BentoSummary(
                                        value = items.size.toString(),
                                        label = stringResource(R.string.courier_tab_returns),
                                        icon = CeoIcons.AssignmentReturn,
                                        modifier = Modifier.padding(top = 4.dp),
                                        stats = listOf(
                                            BentoStat(items.count { it.canComplete }.toString(), stringResource(R.string.stat_waiting), CeoIcons.HourglassTop, Pastel.Amber),
                                        ),
                                    )
                                }
                                if (items.isEmpty()) item { SoftEmpty() }
                                adaptiveItems(items, cols, key = { "${it.companyId}-${it.id}" }) { r ->
                                    OpsCard {
                                        Row(verticalAlignment = Alignment.CenterVertically) {
                                            Text(r.orderNumber.ifBlank { r.trackingId.orEmpty() }, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                            StatusPill(r.statusLabel, if (r.status == "completed") PillTone.Lime else PillTone.Amber)
                                        }
                                        Text(listOfNotNull(r.provider, r.trackingId, r.reason).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                        if (r.canComplete) {
                                            TintPillButton(stringResource(R.string.courier_return_receive), tone = Pastel.Lime, strong = true, enabled = !busy, onClick = {
                                                busy = true
                                                scope.launch {
                                                    runCatching { onCompleteReturn(r.companyId, r.id) }
                                                        .onSuccess { msg -> com.zamzamint.ims.ui.components.AppToast.show(msg ?: Strings.get(R.string.ok_done)); reload++ }
                                                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else com.zamzamint.ims.ui.components.AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e)) }
                                                    busy = false
                                                }
                                            })
                                        }
                                    }
                                }
                                item { Spacer(Modifier.height(pageBottom())) }
                            }
                        }
                    }
                }
            }
        }
    }
}

// ================================================================ Email & SMS

@Composable
fun EmailSmsScreen(
    session: Session,
    loadThreads: suspend (folder: String, q: String) -> EmailThreadList,
    onCompose: suspend (companyId: Long, mailboxId: Long, to: String, subject: String, body: String) -> String?,
    loadSms: suspend () -> SmsSummaryResponse,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenThread: (EmailThreadRow) -> Unit,
) {
    var tab by remember { mutableStateOf("inbox") } // inbox | sent | sms
    var query by remember { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var showCompose by remember { mutableStateOf(false) }
    var latestList by remember { mutableStateOf<EmailThreadList?>(null) }

    PageFrame(stringResource(R.string.erp_email_sms), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                OpsChip(stringResource(R.string.email_tab_inbox), tab == "inbox") { tab = "inbox" }
                OpsChip(stringResource(R.string.email_tab_sent), tab == "sent") { tab = "sent" }
                OpsChip(stringResource(R.string.email_tab_sms), tab == "sms") { tab = "sms" }
                Spacer(Modifier.weight(1f))
                if (tab != "sms" && latestList?.canSend == true && latestList?.mailboxes?.isNotEmpty() == true) {
                    NewPill(stringResource(R.string.email_compose), { showCompose = true })
                }
            }

            if (tab == "sms") {
                Loadable(load = loadSms, onSignedOut = onSignedOut, reloadKey = reload) { sms ->
                    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        BentoSummary(
                            value = sms.sentToday.toString(),
                            label = stringResource(R.string.stat_sms_sent_today),
                            icon = CeoIcons.Sms,
                            stats = listOf(
                                BentoStat(sms.failedToday.toString(), stringResource(R.string.stat_failed), CeoIcons.ErrorOutline, if (sms.failedToday > 0) Pastel.Rose else Pastel.Mint),
                                BentoStat(sms.broadcasts.size.toString(), stringResource(R.string.sms_broadcasts_title), CeoIcons.Campaign, Pastel.Lavender),
                            ),
                        )
                        if (sms.broadcasts.isNotEmpty()) {
                            Text(stringResource(R.string.sms_broadcasts_title), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                            sms.broadcasts.forEach { b ->
                                OpsCard {
                                    OpsLine(b.name, "${b.sentCount} · ${b.status}", bold = true)
                                }
                            }
                        }
                        if (sms.logs.isNotEmpty()) {
                            Text(stringResource(R.string.sms_logs_title), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                            sms.logs.forEach { l ->
                                OpsCard {
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Column(Modifier.weight(1f)) {
                                            Text(l.phone, style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                                            Text("${l.companyName} · ${l.kind}", style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                        }
                                        StatusPill(l.status, if (l.status == "sent") PillTone.Lime else if (l.status == "failed") PillTone.Red else PillTone.Neutral)
                                    }
                                }
                            }
                        }
                    }
                }
            } else {
                SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))
                Loadable(load = { loadThreads(tab, query).also { latestList = it } }, onSignedOut = onSignedOut, reloadKey = "$tab|$query|$reload") { data ->
                    run {
                        LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                            item {
                                BentoSummary(
                                    value = data.items.size.toString(),
                                    label = stringResource(R.string.stat_threads),
                                    icon = CeoIcons.Email,
                                    modifier = Modifier.padding(top = 4.dp),
                                    stats = listOf(
                                        BentoStat(data.unreadTotal.toString(), stringResource(R.string.stat_unread), CeoIcons.MarkEmailUnread, Pastel.Rose),
                                        BentoStat(data.mailboxes.size.toString(), stringResource(R.string.stat_mailboxes), CeoIcons.Inbox, Pastel.Sky),
                                    ),
                                )
                            }
                            if (data.items.isEmpty()) item { SoftEmpty() }
                            items(data.items, key = { "${it.companyId}-${it.id}" }) { row ->
                                SoftSurface(modifier = Modifier.fillMaxWidth().pressable { onOpenThread(row) }) {
                                    Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                                        Row(verticalAlignment = Alignment.CenterVertically) {
                                            Text(row.subject, style = MaterialTheme.typography.titleMedium, fontWeight = if (row.unreadCount > 0) FontWeight.Bold else FontWeight.Medium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                                            if (row.unreadCount > 0) StatusPill("${row.unreadCount}", PillTone.Lime)
                                        }
                                        Text(listOfNotNull(row.contactName, row.contactEmail).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                        if (row.snippet.isNotBlank()) Text(row.snippet, style = MaterialTheme.typography.bodySmall, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
                                    }
                                }
                            }
                            item { Spacer(Modifier.height(pageBottom())) }
                        }
                    }
                }
            }
        }
    }

    if (showCompose) {
        ComposeEmailDialog(
            mailboxes = latestList?.mailboxes.orEmpty(),
            onDismiss = { showCompose = false },
            onSend = { companyId, mailboxId, to, subject, body ->
                onCompose(companyId, mailboxId, to, subject, body)
                showCompose = false
                reload++
            },
            onSignedOut = onSignedOut,
        )
    }
}

@Composable
fun EmailThreadScreen(
    session: Session,
    load: suspend () -> EmailThreadDetail,
    onReply: suspend (body: String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var replyText by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    PageFrame(stringResource(R.string.erp_email_sms), session, onBack) {
        Loadable(load = load, onSignedOut = onSignedOut, reloadKey = reload) { thread ->
            Column(
                Modifier.fillMaxSize()
                    // Desktop: a reading column no wider than reads well.
                    .then(if (isDesktop()) Modifier.wrapContentWidth(Alignment.CenterHorizontally).widthIn(max = 960.dp) else Modifier)
                    .imePadding().padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                Text(thread.subject, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
                LazyColumn(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(thread.messages, key = { it.id }) { m ->
                        Surface(
                            shape = RoundedCornerShape(20.dp),
                            color = if (m.direction == "out") Pastel.Lime.bg else Ims.Surface,
                            border = BorderStroke(1.dp, Color(0xFFEDEFE8)),
                            modifier = Modifier.fillMaxWidth(),
                        ) {
                            Column(Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                                Text(m.fromName ?: m.fromAddress.orEmpty(), style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
                                Text(m.bodyText, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                            }
                        }
                    }
                }
                if (thread.canReply) {
                    ErrorLine(error?.let { errorText(it) })
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                        OutlinedTextField(
                            value = replyText, onValueChange = { replyText = it },
                            placeholder = { Text(stringResource(R.string.email_reply_hint)) },
                            modifier = Modifier.weight(1f),
                        )
                        LimeActionButton(stringResource(R.string.email_send_btn), onClick = {
                            if (busy || replyText.isBlank()) return@LimeActionButton
                            busy = true; error = null
                            scope.launch {
                                runCatching { onReply(replyText) }
                                    .onSuccess { replyText = ""; reload++ }
                                    .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                                busy = false
                            }
                        })
                    }
                }
            }
        }
    }
}

@Composable
private fun ComposeEmailDialog(
    mailboxes: List<MailboxOption>,
    onDismiss: () -> Unit,
    onSend: suspend (companyId: Long, mailboxId: Long, to: String, subject: String, body: String) -> Unit,
    onSignedOut: () -> Unit,
) {
    var box by remember { mutableStateOf(mailboxes.firstOrNull()) }
    var to by remember { mutableStateOf("") }
    var subject by remember { mutableStateOf("") }
    var body by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.email_compose)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (mailboxes.size > 1) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        mailboxes.forEach { m -> OpsChip(m.name, box?.id == m.id) { box = m } }
                    }
                }
                OutlinedTextField(to, { to = it }, label = { Text(stringResource(R.string.email_to_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(subject, { subject = it }, label = { Text(stringResource(R.string.email_subject_label)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(body, { body = it }, label = { Text(stringResource(R.string.email_body_label)) }, minLines = 3, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && box != null && to.isNotBlank() && subject.isNotBlank() && body.isNotBlank(), onClick = {
                val chosen = box ?: return@TextButton
                busy = true; error = null
                scope.launch {
                    runCatching { onSend(chosen.companyId, chosen.id, to, subject, body) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.email_send_btn)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

// ================================================================ Resellers & Withdrawals

@Composable
fun ResellersScreen(
    session: Session,
    loadResellers: suspend (q: String) -> List<ResellerRow>,
    onApproveReseller: suspend (companyId: Long, id: Long) -> String?,
    onRejectReseller: suspend (companyId: Long, id: Long, note: String) -> String?,
    loadPayouts: suspend () -> List<ResellerPayoutRow>,
    onApprovePayout: suspend (companyId: Long, id: Long) -> String?,
    onRejectPayout: suspend (companyId: Long, id: Long, note: String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var tab by remember { mutableStateOf("list") } // list | payouts
    var query by remember { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var busy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    PageFrame(stringResource(R.string.erp_resellers), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OpsChip(stringResource(R.string.resellers_tab_list), tab == "list") { tab = "list" }
                OpsChip(stringResource(R.string.resellers_tab_payouts), tab == "payouts") { tab = "payouts" }
            }

            if (tab == "list") {
                SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))
                Loadable(load = { loadResellers(query) }, onSignedOut = onSignedOut, reloadKey = "$query|$reload") { items ->
                    run {
                        // Desktop: the cards in a grid (DESKTOP-WEB-PLAN.md); the phone keeps one per row.
                        val cols = desktopColumns(minCell = 380.dp, max = 3)
                        LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                            item {
                                BentoSummary(
                                    value = items.size.toString(),
                                    label = stringResource(R.string.erp_resellers),
                                    icon = CeoIcons.Storefront,
                                    modifier = Modifier.padding(top = 4.dp),
                                    stats = listOf(
                                        BentoStat(items.count { it.canApprove }.toString(), stringResource(R.string.stat_waiting), CeoIcons.HourglassTop, Pastel.Amber),
                                        BentoStat(items.sumOf { it.ordersCount }.toString(), stringResource(R.string.orders_title), CeoIcons.ShoppingBag, Pastel.Sky),
                                    ),
                                )
                            }
                            if (items.isEmpty()) item { SoftEmpty() }
                            adaptiveItems(items, cols, key = { "${it.companyId}-${it.id}" }) { r ->
                                OpsCard {
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Column(Modifier.weight(1f)) {
                                            Text(r.businessName?.takeIf { it.isNotBlank() } ?: r.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                                            Text(listOfNotNull(r.name, r.phone).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                        }
                                        StatusPill(r.statusLabel, if (r.status == "approved") PillTone.Lime else if (r.status == "rejected") PillTone.Red else PillTone.Amber)
                                    }
                                    Text(
                                        "${stringResource(R.string.customer_orders_count, r.ordersCount)} · ${stringResource(R.string.reseller_deposit_label)}: ${Money.full(r.depositBalance, r.currency)}",
                                        style = MaterialTheme.typography.bodySmall, color = Ims.Ink,
                                    )
                                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                        if (r.canApprove) {
                                            TintPillButton(stringResource(R.string.reseller_approve_btn), tone = Pastel.Lime, strong = true, enabled = !busy, onClick = {
                                                busy = true
                                                scope.launch {
                                                    runCatching { onApproveReseller(r.companyId, r.id) }
                                                        .onSuccess { msg -> com.zamzamint.ims.ui.components.AppToast.show(msg ?: Strings.get(R.string.ok_done)); reload++ }
                                                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else com.zamzamint.ims.ui.components.AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e)) }
                                                    busy = false
                                                }
                                            })
                                        }
                                        if (r.canReject) {
                                            TintPillButton(stringResource(R.string.reseller_reject_btn), tone = Pastel.Rose, enabled = !busy, onClick = {
                                                busy = true
                                                scope.launch {
                                                    runCatching { onRejectReseller(r.companyId, r.id, "") }
                                                        .onSuccess { msg -> com.zamzamint.ims.ui.components.AppToast.show(msg ?: Strings.get(R.string.ok_done)); reload++ }
                                                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else com.zamzamint.ims.ui.components.AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e)) }
                                                    busy = false
                                                }
                                            })
                                        }
                                    }
                                }
                            }
                            item { Spacer(Modifier.height(pageBottom())) }
                        }
                    }
                }
            } else {
                Loadable(load = loadPayouts, onSignedOut = onSignedOut, reloadKey = reload) { items ->
                    run {
                        // Desktop: the cards in a grid (DESKTOP-WEB-PLAN.md); the phone keeps one per row.
                        val cols = desktopColumns(minCell = 380.dp, max = 3)
                        LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                            item {
                                BentoSummary(
                                    value = items.size.toString(),
                                    label = stringResource(R.string.stat_payouts),
                                    icon = CeoIcons.Payments,
                                    modifier = Modifier.padding(top = 4.dp),
                                    stats = listOf(
                                        BentoStat(items.count { it.canApprove }.toString(), stringResource(R.string.stat_waiting), CeoIcons.HourglassTop, Pastel.Amber),
                                    ),
                                )
                            }
                            if (items.isEmpty()) item { SoftEmpty() }
                            adaptiveItems(items, cols, key = { "${it.companyId}-${it.id}" }) { p ->
                                OpsCard {
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Text(p.resellerName, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                        StatusPill(p.statusLabel, if (p.status == "paid" || p.status == "approved") PillTone.Lime else if (p.status == "rejected") PillTone.Red else PillTone.Amber)
                                    }
                                    Text("${Money.full(p.amount, p.currency)} · ${p.method}", style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                                    if (p.accountDetails.isNotBlank()) Text(p.accountDetails, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                        if (p.canApprove) {
                                            TintPillButton(stringResource(R.string.reseller_approve_btn), tone = Pastel.Lime, strong = true, enabled = !busy, onClick = {
                                                busy = true
                                                scope.launch {
                                                    runCatching { onApprovePayout(p.companyId, p.id) }
                                                        .onSuccess { msg -> com.zamzamint.ims.ui.components.AppToast.show(msg ?: Strings.get(R.string.ok_done)); reload++ }
                                                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else com.zamzamint.ims.ui.components.AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e)) }
                                                    busy = false
                                                }
                                            })
                                        }
                                        if (p.canReject) {
                                            TintPillButton(stringResource(R.string.reseller_reject_btn), tone = Pastel.Rose, enabled = !busy, onClick = {
                                                busy = true
                                                scope.launch {
                                                    runCatching { onRejectPayout(p.companyId, p.id, "") }
                                                        .onSuccess { msg -> com.zamzamint.ims.ui.components.AppToast.show(msg ?: Strings.get(R.string.ok_done)); reload++ }
                                                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else com.zamzamint.ims.ui.components.AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e)) }
                                                    busy = false
                                                }
                                            })
                                        }
                                    }
                                }
                            }
                            item { Spacer(Modifier.height(pageBottom())) }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun OpsCard(content: @Composable () -> Unit) {
    SoftSurface(modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { content() }
    }
}

@Composable
private fun OpsChip(text: String, selected: Boolean, onClick: () -> Unit) = SoftChip(text, selected, onClick)

@Composable
private fun OpsLine(label: String, value: String, bold: Boolean = false) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, modifier = Modifier.weight(1f))
        Text(value, style = if (bold) MaterialTheme.typography.titleSmall else MaterialTheme.typography.bodyMedium, fontWeight = if (bold) FontWeight.Bold else FontWeight.Normal, color = Ims.Ink)
    }
}
