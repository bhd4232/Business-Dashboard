package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.gridItems
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.isWideDesktop
import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.border
import androidx.compose.ui.draw.clip
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Assignment
import androidx.compose.material.icons.automirrored.outlined.AssignmentReturn
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Campaign
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Handshake
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.Mail
import androidx.compose.material.icons.outlined.MarkEmailUnread
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.QrCode2
import androidx.compose.material.icons.outlined.Sms
import androidx.compose.material.icons.outlined.Storefront
import androidx.compose.material.icons.outlined.VerifiedUser
import androidx.compose.material.icons.outlined.Warehouse
import androidx.compose.material.icons.outlined.WarningAmber
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AdjustStockRequest
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.CourierBookingRow
import com.zamzamint.ims.data.CourierReturnRow
import com.zamzamint.ims.data.EmailThreadList
import com.zamzamint.ims.data.EmailThreadRow
import com.zamzamint.ims.data.FraudCheckResponse
import com.zamzamint.ims.data.MailboxOption
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.ProductList
import com.zamzamint.ims.data.ProductRow
import com.zamzamint.ims.data.PurchaseRow
import com.zamzamint.ims.data.ResellerPayoutRow
import com.zamzamint.ims.data.ResellerRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.SmsSummaryResponse
import com.zamzamint.ims.data.StockList
import com.zamzamint.ims.data.StockRow
import com.zamzamint.ims.data.SupplierRow
import com.zamzamint.ims.data.TransferStockRequest
import com.zamzamint.ims.data.WarehouseOption
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.launch
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.platform.format
import androidx.compose.material.icons.outlined.Send
import androidx.compose.runtime.LaunchedEffect
import com.zamzamint.ims.ui.pages.MailBarTab
import com.zamzamint.ims.ui.pages.MailBottomBar
import com.zamzamint.ims.ui.pages.MailCompanyCard

/*
 * Staff-only versions of the remaining ERP list pages (owner 2026-12-08: Products, Courier,
 * Email & SMS, Resellers, Inventory, Purchases, Suppliers). Same loaders, same actions and
 * the same can_* / permission checks as the pages in ui/pages/ — only the look is new.
 * Detail pages (one product, one purchase, one e-mail thread, new product) stay shared.
 */

// ---------------------------------------------------------------- shared bits

/** Runs one server action, shows its message as a toast, then reloads; signed-out goes to sign-in. */
private class ActionRunner(
    private val scope: CoroutineScope,
    private val onSignedOut: () -> Unit,
    private val setBusy: (Boolean) -> Unit,
    private val onDone: () -> Unit,
) {
    fun run(action: suspend () -> String?) {
        setBusy(true)
        scope.launch {
            runCatching { action() }
                .onSuccess { msg -> com.zamzamint.ims.ui.components.AppToast.show(msg ?: Strings.get(R.string.ok_done)); onDone() }
                .onFailure { e ->
                    if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut()
                    else com.zamzamint.ims.ui.components.AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e))
                }
            setBusy(false)
        }
    }
}

@Composable
private fun ChipRow(content: @Composable RowScope.() -> Unit) {
    Row(
        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        content = content,
    )
}

@Composable
private fun SearchRow(value: String, onChange: (String) -> Unit, hint: String) {
    // Desktop: a search box no wider than reads well (DESKTOP-WEB-PLAN.md §4.3).
    Box(Modifier.padding(horizontal = 16.dp, vertical = 6.dp).then(if (isDesktop()) Modifier.widthIn(max = 560.dp) else Modifier)) { StaffSearch(value, onChange, hint) }
}

/** List body: summary row on top, rows, empty card, room for the navbar and a FAB. */
@Composable
private fun <T> StaffList(
    items: List<T>,
    key: (T) -> Any,
    summary: @Composable RowScope.() -> Unit,
    row: @Composable (T) -> Unit,
) {
    // Desktop: the rows become a grid of cards (2–3 columns), the summary keeps one row.
    val columns = desktopColumns(minCell = 380.dp, max = 3)
    LazyColumn(Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(if (columns > 1) 12.dp else 8.dp)) {
        item {
            Row(
                Modifier.padding(horizontal = 16.dp, vertical = 6.dp).then(if (columns > 1) Modifier.widthIn(max = 760.dp) else Modifier),
                horizontalArrangement = Arrangement.spacedBy(8.dp), content = summary,
            )
        }
        if (items.isEmpty()) item { Box(Modifier.padding(horizontal = 16.dp)) { StaffEmpty() } }
        if (columns > 1) gridItems(items, columns, key) { row(it) }
        else items(items, key = key) { Box(Modifier.padding(horizontal = 16.dp)) { row(it) } }
        bottomRoom()
    }
}

private fun LazyListScope.bottomRoom() {
    item { Spacer(Modifier.height(96.dp)) }
}

private fun statusTint(status: String): Tint = when (status) {
    "delivered", "approved", "paid", "completed", "received", "sent" -> Tint.Mint
    "returned", "cancelled", "rejected", "failed" -> Tint.Rose
    else -> Tint.Amber
}

private fun dial(phone: String) {
    com.zamzamint.ims.platform.dialNumber(phone)
}

/** Card with a title, a note line, a trailing pill and an optional action row. */
@Composable
private fun ActionCard(
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    tint: Tint,
    title: String,
    note: String?,
    pill: String?,
    pillTint: Tint,
    detail: String? = null,
    onClick: (() -> Unit)? = null,
    actions: (@Composable RowScope.() -> Unit)? = null,
) {
    StaffCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            TintIcon(icon, tint, size = 42.dp, iconSize = 20.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 1)
                if (!note.isNullOrBlank()) Text(note, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 2)
            }
            if (pill != null) StaffPill(pill, pillTint, height = 24.dp)
        }
        if (!detail.isNullOrBlank()) {
            Spacer(Modifier.height(8.dp))
            Text(detail, style = staffText(13.sp, FontWeight.Medium), maxLines = 2)
        }
        if (actions != null) {
            Spacer(Modifier.height(10.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically, content = actions)
        }
    }
}

// ================================================================ Products

@Composable
fun StaffProductsScreen(
    session: Session,
    load: suspend (q: String, status: String?, lowOnly: Boolean) -> ProductList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onNewProduct: () -> Unit,
    onOpenProduct: (ProductRow) -> Unit,
) {
    var query by rememberSaveable { mutableStateOf("") }
    var filter by rememberSaveable { mutableStateOf("all") } // all | low | coming_soon

    Box(Modifier.fillMaxSize()) {
        StaffPageFrame(session, stringResource(R.string.staff_products_a), stringResource(R.string.staff_products_b), onBack) {
            ChipRow {
                StaffChip(stringResource(R.string.product_filter_all), filter == "all") { filter = "all" }
                StaffChip(stringResource(R.string.product_filter_low), filter == "low") { filter = "low" }
                StaffChip(stringResource(R.string.product_filter_coming_soon), filter == "coming_soon") { filter = "coming_soon" }
            }
            SearchRow(query, { query = it }, stringResource(R.string.order_search_product))
            Loadable(
                load = { load(query, if (filter == "coming_soon") "coming_soon" else null, filter == "low") },
                onSignedOut = onSignedOut,
                reloadKey = "$query|$filter",
            ) { data ->
                StaffList(
                    data.items, key = { "${it.companyId}-${it.id}" },
                    summary = {
                        StatBento(stringResource(R.string.products_title), data.items.size.toString(), Icons.Outlined.Inventory2, lime = true, modifier = Modifier.weight(1f))
                        StatBento(
                            stringResource(R.string.stat_low_stock), data.items.count { it.isLowStock }.toString(), Icons.Outlined.WarningAmber, lime = false,
                            modifier = Modifier.weight(1f), pill = stringResource(R.string.staff_open_list), pillTint = Tint.Rose,
                        ) { filter = "low" }
                    },
                ) { p ->
                    StaffRow(
                        Icons.Outlined.Inventory2, if (p.isLowStock) Tint.Rose else Tint.Mint,
                        title = p.name,
                        note = listOfNotNull(p.sku, p.categoryName, if (!p.isActive) stringResource(R.string.product_inactive) else null).joinToString(" · "),
                        onClick = { onOpenProduct(p) },
                        showArrow = false,
                    ) {
                        Column(horizontalAlignment = Alignment.End) {
                            Text(Money.full(p.salePrice, p.currency), style = staffText(14.sp, FontWeight.SemiBold), maxLines = 1)
                            Spacer(Modifier.height(4.dp))
                            StaffPill(stringResource(R.string.order_stock_left, p.stock), if (p.isLowStock) Tint.Rose else Tint.Lime, height = 22.dp)
                        }
                    }
                }
            }
        }
        if (session.user.hasPermission("inventory.create")) {
            InkFab(
                Icons.Outlined.Add, stringResource(R.string.product_new), onNewProduct,
                Modifier.align(Alignment.BottomEnd).navigationBarsPadding().padding(end = 18.dp, bottom = 18.dp + LocalBarSpace.current),
            )
        }
    }
}

// ================================================================ Courier & fraud check

@Composable
fun StaffCourierScreen(
    session: Session,
    loadBookings: suspend (status: String, q: String) -> List<CourierBookingRow>,
    onSync: suspend (companyId: Long, id: Long) -> String?,
    onFraudCheck: suspend (phone: String) -> FraudCheckResponse,
    loadReturns: suspend () -> List<CourierReturnRow>,
    onCompleteReturn: suspend (companyId: Long, id: Long) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var tab by rememberSaveable { mutableStateOf("bookings") } // bookings | fraud | returns
    var bookingStatus by rememberSaveable { mutableStateOf("active") }
    var query by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var busy by remember { mutableStateOf(false) }
    var fraudPhone by rememberSaveable { mutableStateOf("") }
    var fraudResult by remember { mutableStateOf<FraudCheckResponse?>(null) }
    var fraudError by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()
    val runner = ActionRunner(scope, onSignedOut, { busy = it }) { reload++ }

    StaffPageFrame(session, stringResource(R.string.staff_courier_a), stringResource(R.string.staff_courier_b), onBack) {
        ChipRow {
            StaffChip(stringResource(R.string.courier_tab_bookings), tab == "bookings") { tab = "bookings" }
            StaffChip(stringResource(R.string.courier_tab_fraud), tab == "fraud") { tab = "fraud" }
            StaffChip(stringResource(R.string.courier_tab_returns), tab == "returns") { tab = "returns" }
        }
        when (tab) {
            "bookings" -> {
                SearchRow(query, { query = it }, stringResource(R.string.orders_search_hint))
                Loadable(load = { loadBookings(bookingStatus, query) }, onSignedOut = onSignedOut, reloadKey = "$bookingStatus|$query|$reload") { items ->
                    StaffList(
                        items, key = { "${it.companyId}-${it.id}" },
                        summary = {
                            StatBento(
                                stringResource(R.string.courier_filter_active), items.size.toString(), Icons.Outlined.LocalShipping, lime = bookingStatus == "active",
                                modifier = Modifier.weight(1f), pill = stringResource(R.string.staff_open_list), pillTint = Tint.Sky,
                            ) { bookingStatus = "active" }
                            StatBento(
                                stringResource(R.string.stat_tracked), items.count { !it.trackingId.isNullOrBlank() }.toString(), Icons.Outlined.QrCode2, lime = bookingStatus == "all",
                                modifier = Modifier.weight(1f), pill = stringResource(R.string.product_filter_all), pillTint = Tint.Sky,
                            ) { bookingStatus = "all" }
                        },
                    ) { b ->
                        ActionCard(
                            Icons.Outlined.LocalShipping, statusTint(b.status),
                            title = b.orderNumber.ifBlank { b.trackingId.orEmpty() },
                            note = listOfNotNull(b.provider.ifBlank { null }, b.trackingId, b.recipientName.ifBlank { null }).joinToString(" · "),
                            pill = b.statusLabel.ifBlank { b.status }, pillTint = statusTint(b.status),
                            detail = "${stringResource(R.string.courier_cod_label)}: ${Money.full(b.codAmount, b.currency)}",
                            actions = if (b.canSync || !b.recipientPhone.isNullOrBlank()) {
                                {
                                    b.recipientPhone?.takeIf { it.isNotBlank() }?.let { phone ->
                                        StaffActionPill(stringResource(R.string.staff_call), Tint.Mint) { dial(phone) }
                                    }
                                    if (b.canSync) {
                                        StaffActionPill(stringResource(R.string.courier_sync_btn), strong = true, enabled = !busy) {
                                            runner.run { onSync(b.companyId, b.id) }
                                        }
                                    }
                                }
                            } else null,
                        )
                    }
                }
            }
            "fraud" -> {
                Column(
                    Modifier.fillMaxSize().then(if (isDesktop()) Modifier.widthIn(max = 760.dp) else Modifier)
                        .verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    StaffCard {
                        CardHeader(Icons.Outlined.VerifiedUser, stringResource(R.string.courier_tab_fraud), stringResource(R.string.order_customer_phone))
                        Spacer(Modifier.height(12.dp))
                        StaffSearch(fraudPhone, { fraudPhone = it }, stringResource(R.string.order_customer_phone))
                        Spacer(Modifier.height(10.dp))
                        StaffActionPill(stringResource(R.string.fraud_check_btn), strong = true, enabled = !busy && fraudPhone.isNotBlank()) {
                            busy = true; fraudError = null
                            scope.launch {
                                runCatching { onFraudCheck(fraudPhone) }
                                    .onSuccess { fraudResult = it }
                                    .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else fraudError = e }
                                busy = false
                            }
                        }
                        ErrorLine(fraudError?.let { errorText(it) })
                    }
                    fraudResult?.let { res ->
                        val ratio = res.overallRatio
                        val tint = when {
                            ratio == null -> Tint.Plain
                            ratio >= 75.0 -> Tint.Mint
                            ratio >= 50.0 -> Tint.Amber
                            else -> Tint.Rose
                        }
                        StaffCard {
                            CardHeader(Icons.Outlined.VerifiedUser, res.phone, null) {
                                ratio?.let { StaffPill(stringResource(R.string.fraud_overall_ratio, String.format("%.1f", it)), tint) }
                            }
                            Spacer(Modifier.height(10.dp))
                            Text(
                                stringResource(R.string.fraud_local_history, res.localOrders.total, res.localOrders.completed, res.localOrders.cancelled, res.localOrders.returned),
                                style = staffText(13.sp, FontWeight.Normal),
                            )
                            Spacer(Modifier.height(8.dp))
                            if (res.couriers.isEmpty()) {
                                Text(stringResource(R.string.fraud_no_external), style = staffText(12.sp, FontWeight.Normal, Staff.Muted))
                            } else {
                                StaffBarChart(
                                    res.couriers.map { c -> BarItem(c.name, c.delivered.toFloat(), "${c.delivered}/${c.total}") },
                                    height = 110.dp,
                                )
                            }
                        }
                    }
                    Spacer(Modifier.height(96.dp))
                }
            }
            else -> {
                Loadable(load = loadReturns, onSignedOut = onSignedOut, reloadKey = reload) { items ->
                    StaffList(
                        items, key = { "${it.companyId}-${it.id}" },
                        summary = {
                            StatBento(stringResource(R.string.courier_tab_returns), items.size.toString(), Icons.AutoMirrored.Outlined.AssignmentReturn, lime = true, modifier = Modifier.weight(1f))
                            StatBento(stringResource(R.string.stat_waiting), items.count { it.canComplete }.toString(), Icons.Outlined.HourglassTop, lime = false, modifier = Modifier.weight(1f))
                        },
                    ) { r ->
                        ActionCard(
                            Icons.AutoMirrored.Outlined.AssignmentReturn, statusTint(r.status),
                            title = r.orderNumber.ifBlank { r.trackingId.orEmpty() },
                            note = listOfNotNull(r.provider.ifBlank { null }, r.trackingId, r.reason).joinToString(" · "),
                            pill = r.statusLabel.ifBlank { r.status }, pillTint = statusTint(r.status),
                            actions = if (r.canComplete) {
                                {
                                    StaffActionPill(stringResource(R.string.courier_return_receive), strong = true, enabled = !busy) {
                                        runner.run { onCompleteReturn(r.companyId, r.id) }
                                    }
                                }
                            } else null,
                        )
                    }
                }
            }
        }
    }
}

// ================================================================ Email & SMS

@Composable
fun StaffEmailSmsScreen(
    session: Session,
    loadThreads: suspend (folder: String, q: String) -> EmailThreadList,
    onCompose: suspend (companyId: Long, mailboxId: Long, to: String, subject: String, body: String) -> String?,
    loadSms: suspend () -> SmsSummaryResponse,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenThread: (EmailThreadRow) -> Unit,
    onSetNotify: (suspend (companyId: Long, mailboxId: Long, on: Boolean) -> String?)? = null,
    /**
     * Desktop only (DESKTOP-WEB-PLAN.md): when given, a wide desktop window reads the picked
     * conversation in this pane beside the list instead of opening a new page.
     */
    threadPane: (@Composable (row: EmailThreadRow, onClose: () -> Unit) -> Unit)? = null,
) {
    var tab by rememberSaveable { mutableStateOf("inbox") } // inbox | sent | sms
    val desktop = isDesktop()
    var picked by remember { mutableStateOf<EmailThreadRow?>(null) }
    val twoPane = threadPane != null && isWideDesktop()
    var query by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var showCompose by remember { mutableStateOf(false) }
    var latestList by remember { mutableStateOf<EmailThreadList?>(null) }
    // Company switch with the logo (owner 2026-12-15), the same card as the executive's inbox.
    var company by rememberSaveable { mutableStateOf<Long?>(null) }
    var companyPicked by rememberSaveable { mutableStateOf(false) }
    var notifyError by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()
    val setNotify: (MailboxOption, Boolean) -> Unit = { m, on ->
        notifyError = null
        scope.launch {
            runCatching { onSetNotify?.invoke(m.companyId, m.id, on) }
                .onSuccess { reload++ }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else notifyError = e }
        }
    }

    Box(Modifier.fillMaxSize()) {
        val composeBoxes = latestList?.mailboxes.orEmpty().filter { company == null || it.companyId == company }
        val canCompose = latestList?.canSend == true && composeBoxes.isNotEmpty()
        StaffPageFrame(
            session, stringResource(R.string.staff_email_a), stringResource(R.string.staff_email_b), onBack,
            actions = {
                // Desktop: Compose sits in the page header (the phone has it in the bottom bar).
                if (desktop && canCompose) Box(Modifier.handCursor()) { StaffActionPill(stringResource(R.string.inbox_compose), strong = true) { showCompose = true } }
            },
        ) {
            if (desktop) {
                // Desktop: the folders as chips with the search beside them, in place of the bottom bar.
                Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    val inboxUnread = if (tab == "inbox") latestList?.items.orEmpty().filter { company == null || it.companyId == company }.sumOf { it.unreadCount } else 0
                    Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.email_tab_inbox), tab == "inbox", inboxUnread.takeIf { it > 0 }) { tab = "inbox"; picked = null } }
                    Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.email_tab_sent), tab == "sent") { tab = "sent"; picked = null } }
                    Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.email_tab_sms), tab == "sms") { tab = "sms"; picked = null } }
                    Spacer(Modifier.weight(1f))
                    if (tab != "sms") Box(Modifier.width(420.dp)) { StaffSearch(query, { query = it }, stringResource(R.string.search_hint)) }
                }
            }
            if (tab == "sms" && desktop) {
                Loadable(load = loadSms, onSignedOut = onSignedOut, reloadKey = reload) { sms ->
                    Column(
                        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 6.dp, bottom = 24.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                            StatBento(stringResource(R.string.stat_sms_sent_today), sms.sentToday.toString(), Icons.Outlined.Sms, lime = true, modifier = Modifier.width(260.dp))
                            StatBento(
                                stringResource(R.string.stat_failed), sms.failedToday.toString(), Icons.Outlined.ErrorOutline, lime = false, modifier = Modifier.width(260.dp),
                                pill = if (sms.failedToday > 0) stringResource(R.string.stat_failed) else null, pillTint = Tint.Rose,
                            )
                        }
                        // Broadcasts and the send log side by side.
                        Row(horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Top) {
                            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                SectionHead(stringResource(R.string.sms_broadcasts_title))
                                if (sms.broadcasts.isEmpty()) StaffEmpty()
                                sms.broadcasts.forEach { b ->
                                    StaffRow(Icons.Outlined.Campaign, Tint.Lavender, b.name, "${b.companyName} · ${b.sentCount}", onClick = null) {
                                        StaffPill(b.status, statusTint(b.status), height = 22.dp)
                                    }
                                }
                            }
                            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                SectionHead(stringResource(R.string.sms_logs_title))
                                if (sms.logs.isEmpty()) StaffEmpty()
                                sms.logs.forEach { l ->
                                    StaffRow(Icons.Outlined.Sms, Tint.Sky, l.phone, "${l.companyName} · ${l.kind}", onClick = null) {
                                        StaffPill(l.status, statusTint(l.status), height = 22.dp)
                                    }
                                }
                            }
                        }
                    }
                }
            } else if (tab == "sms") {
                Loadable(load = loadSms, onSignedOut = onSignedOut, reloadKey = reload) { sms ->
                    Column(
                        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            StatBento(stringResource(R.string.stat_sms_sent_today), sms.sentToday.toString(), Icons.Outlined.Sms, lime = true, modifier = Modifier.weight(1f))
                            StatBento(
                                stringResource(R.string.stat_failed), sms.failedToday.toString(), Icons.Outlined.ErrorOutline, lime = false, modifier = Modifier.weight(1f),
                                pill = if (sms.failedToday > 0) stringResource(R.string.stat_failed) else null, pillTint = Tint.Rose,
                            )
                        }
                        if (sms.broadcasts.isNotEmpty()) {
                            SectionHead(stringResource(R.string.sms_broadcasts_title))
                            sms.broadcasts.forEach { b ->
                                StaffRow(Icons.Outlined.Campaign, Tint.Lavender, b.name, "${b.companyName} · ${b.sentCount}", onClick = null) {
                                    StaffPill(b.status, statusTint(b.status), height = 22.dp)
                                }
                            }
                        }
                        if (sms.logs.isNotEmpty()) {
                            SectionHead(stringResource(R.string.sms_logs_title))
                            sms.logs.forEach { l ->
                                StaffRow(Icons.Outlined.Sms, Tint.Sky, l.phone, "${l.companyName} · ${l.kind}", onClick = null) {
                                    StaffPill(l.status, statusTint(l.status), height = 22.dp)
                                }
                            }
                        }
                        Spacer(Modifier.height(96.dp))
                    }
                }
            } else {
                if (!desktop) SearchRow(query, { query = it }, stringResource(R.string.search_hint))
                Loadable(load = { loadThreads(tab, query).also { latestList = it } }, onSignedOut = onSignedOut, reloadKey = "$tab|$query|$reload") { data ->
                    val companyIds = data.mailboxes.map { it.companyId }.distinct()
                    LaunchedEffect(companyIds) {
                        if (!companyPicked && company == null && companyIds.isNotEmpty()) company = companyIds.first()
                    }
                    val rows = data.items.filter { company == null || it.companyId == company }
                    val shownBoxes = data.mailboxes.filter { company == null || it.companyId == company }
                    val threadLine: @Composable (EmailThreadRow) -> Unit = { row ->
                        StaffRow(
                            Icons.Outlined.Mail, if (row.unreadCount > 0) Tint.Lime else Tint.Plain,
                            title = row.subject,
                            note = listOfNotNull(row.contactName, row.contactEmail).joinToString(" · ").ifBlank { row.snippet },
                            onClick = { if (twoPane) picked = row else onOpenThread(row) },
                            showArrow = row.unreadCount == 0,
                        ) {
                            if (row.unreadCount > 0) StaffPill(row.unreadCount.toString(), Tint.Lime, height = 22.dp)
                        }
                    }
                    if (desktop) {
                        // Desktop: company card and counters on the left, the conversations in one
                        // column in the middle, and (with [threadPane]) the open one on the right.
                        val open = picked
                        Row(Modifier.fillMaxSize().padding(start = 16.dp, end = 16.dp, top = 4.dp), horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                            Column(Modifier.width(if (isWideDesktop()) 320.dp else 260.dp).fillMaxHeight().verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                                if (companyIds.isNotEmpty()) {
                                    val cardData = if (onSetNotify == null) data.copy(mailboxes = data.mailboxes.map { it.copy(canChangeNotify = false) }) else data
                                    Box(Modifier.handCursor()) {
                                        MailCompanyCard(
                                            data = cardData,
                                            company = company,
                                            notifyError = notifyError,
                                            onCompany = { company = it; companyPicked = true; picked = null },
                                            onNotify = { boxesToSet, on -> boxesToSet.filter { it.notify != on }.forEach { setNotify(it, on) } },
                                        )
                                    }
                                }
                                StatBento(stringResource(R.string.stat_unread), rows.sumOf { it.unreadCount }.toString(), Icons.Outlined.MarkEmailUnread, lime = true, modifier = Modifier.fillMaxWidth())
                                StatBento(stringResource(R.string.stat_threads), rows.size.toString(), Icons.Outlined.Inbox, lime = false, modifier = Modifier.fillMaxWidth(),
                                    pill = stringResource(R.string.stat_mailboxes) + " " + shownBoxes.size, pillTint = Tint.Sky)
                                Spacer(Modifier.height(16.dp))
                            }
                            LazyColumn(Modifier.weight(if (twoPane && open != null) 0.9f else 1f).fillMaxHeight(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                if (rows.isEmpty()) item { StaffEmpty() }
                                items(rows, key = { "${it.companyId}-${it.id}" }) { row ->
                                    val selected = open != null && open.id == row.id && open.companyId == row.companyId
                                    Box(
                                        Modifier.handCursor().then(
                                            if (selected) Modifier.border(2.dp, Staff.LimeStrong, RoundedCornerShape(24.dp)) else Modifier,
                                        ),
                                    ) { threadLine(row) }
                                }
                                item { Spacer(Modifier.height(24.dp)) }
                            }
                            if (twoPane && open != null) {
                                Box(
                                    Modifier.weight(1.2f).fillMaxHeight().padding(bottom = 16.dp)
                                        .clip(RoundedCornerShape(26.dp)).border(1.dp, Staff.Line, RoundedCornerShape(26.dp)),
                                ) { androidx.compose.runtime.key(open.companyId, open.id) { threadPane(open) { picked = null } } }
                            }
                        }
                        return@Loadable
                    }
                    Column(Modifier.fillMaxSize()) {
                    if (companyIds.isNotEmpty()) {
                        // Without a way to change the alerts, the card hides the switch (it only shows changeable mailboxes).
                        val cardData = if (onSetNotify == null) data.copy(mailboxes = data.mailboxes.map { it.copy(canChangeNotify = false) }) else data
                        Box(Modifier.padding(horizontal = 14.dp, vertical = 4.dp)) {
                            MailCompanyCard(
                                data = cardData,
                                company = company,
                                notifyError = notifyError,
                                onCompany = { company = it; companyPicked = true },
                                onNotify = { boxesToSet, on -> boxesToSet.filter { it.notify != on }.forEach { setNotify(it, on) } },
                            )
                        }
                    }
                    StaffList(
                        rows, key = { "${it.companyId}-${it.id}" },
                        summary = {
                            StatBento(stringResource(R.string.stat_unread), rows.sumOf { it.unreadCount }.toString(), Icons.Outlined.MarkEmailUnread, lime = true, modifier = Modifier.weight(1f))
                            StatBento(stringResource(R.string.stat_threads), rows.size.toString(), Icons.Outlined.Inbox, lime = false, modifier = Modifier.weight(1f),
                                pill = stringResource(R.string.stat_mailboxes) + " " + shownBoxes.size, pillTint = Tint.Sky)
                        },
                    ) { row -> threadLine(row) }
                    }
                }
            }
        }
        // Gmail's bottom bar inside the page (owner 2026-12-15): Inbox · Sent · round Compose · SMS.
        if (!desktop) MailBottomBar(
            tabs = listOf(
                MailBarTab("inbox", stringResource(R.string.email_tab_inbox), Icons.Outlined.Inbox, if (tab == "inbox") latestList?.items.orEmpty().filter { company == null || it.companyId == company }.sumOf { it.unreadCount } else 0),
                MailBarTab("sent", stringResource(R.string.email_tab_sent), Icons.Outlined.Send),
                MailBarTab("sms", stringResource(R.string.email_tab_sms), Icons.Outlined.Sms),
            ),
            selected = tab,
            canWrite = canCompose,
            onSelect = { tab = it },
            onCompose = { showCompose = true },
            modifier = Modifier.align(Alignment.BottomCenter).padding(bottom = LocalBarSpace.current),
            underNavBar = LocalBarSpace.current == 0.dp,
        )
    }

    if (showCompose) {
        StaffComposeDialog(
            mailboxes = latestList?.mailboxes.orEmpty().filter { company == null || it.companyId == company }.ifEmpty { latestList?.mailboxes.orEmpty() },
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
private fun StaffComposeDialog(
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
        containerColor = Color.White,
        shape = RoundedCornerShape(28.dp),
        title = { Text(stringResource(R.string.email_compose), style = staffText(20.sp, FontWeight.SemiBold)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (mailboxes.size > 1) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        mailboxes.forEach { m -> StaffChip(m.name, box?.id == m.id) { box = m } }
                    }
                }
                OutlinedTextField(to, { to = it }, label = { Text(stringResource(R.string.email_to_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), singleLine = true, shape = RoundedCornerShape(18.dp), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(subject, { subject = it }, label = { Text(stringResource(R.string.email_subject_label)) }, singleLine = true, shape = RoundedCornerShape(18.dp), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(body, { body = it }, label = { Text(stringResource(R.string.email_body_label)) }, minLines = 3, shape = RoundedCornerShape(18.dp), modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            StaffActionPill(stringResource(R.string.email_send_btn), strong = true, enabled = !busy && box != null && to.isNotBlank() && subject.isNotBlank() && body.isNotBlank()) {
                val chosen = box ?: return@StaffActionPill
                busy = true; error = null
                scope.launch {
                    runCatching { onSend(chosen.companyId, chosen.id, to, subject, body) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

// ================================================================ Resellers & payouts

@Composable
fun StaffResellersScreen(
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
    var tab by rememberSaveable { mutableStateOf("list") } // list | payouts
    var query by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var busy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val runner = ActionRunner(scope, onSignedOut, { busy = it }) { reload++ }

    StaffPageFrame(session, stringResource(R.string.staff_resellers_a), stringResource(R.string.staff_resellers_b), onBack) {
        ChipRow {
            StaffChip(stringResource(R.string.resellers_tab_list), tab == "list") { tab = "list" }
            StaffChip(stringResource(R.string.resellers_tab_payouts), tab == "payouts") { tab = "payouts" }
        }
        if (tab == "list") {
            SearchRow(query, { query = it }, stringResource(R.string.search_hint))
            Loadable(load = { loadResellers(query) }, onSignedOut = onSignedOut, reloadKey = "$query|$reload") { items ->
                StaffList(
                    items, key = { "${it.companyId}-${it.id}" },
                    summary = {
                        StatBento(stringResource(R.string.stat_waiting), items.count { it.canApprove }.toString(), Icons.Outlined.HourglassTop, lime = true, modifier = Modifier.weight(1f))
                        StatBento(stringResource(R.string.erp_resellers), items.size.toString(), Icons.Outlined.Storefront, lime = false, modifier = Modifier.weight(1f))
                    },
                ) { r ->
                    ActionCard(
                        Icons.Outlined.Storefront, statusTint(r.status),
                        title = r.businessName?.takeIf { it.isNotBlank() } ?: r.name,
                        note = listOfNotNull(r.name, r.phone).joinToString(" · "),
                        pill = r.statusLabel.ifBlank { r.status }, pillTint = statusTint(r.status),
                        detail = "${stringResource(R.string.customer_orders_count, r.ordersCount)} · ${stringResource(R.string.reseller_deposit_label)}: ${Money.full(r.depositBalance, r.currency)}",
                        actions = if (r.canApprove || r.canReject) {
                            {
                                if (r.canApprove) StaffActionPill(stringResource(R.string.reseller_approve_btn), strong = true, enabled = !busy) { runner.run { onApproveReseller(r.companyId, r.id) } }
                                if (r.canReject) StaffActionPill(stringResource(R.string.reseller_reject_btn), Tint.Rose, enabled = !busy) { runner.run { onRejectReseller(r.companyId, r.id, "") } }
                            }
                        } else null,
                    )
                }
            }
        } else {
            Loadable(load = loadPayouts, onSignedOut = onSignedOut, reloadKey = reload) { items ->
                StaffList(
                    items, key = { "${it.companyId}-${it.id}" },
                    summary = {
                        StatBento(stringResource(R.string.stat_waiting), items.count { it.canApprove }.toString(), Icons.Outlined.HourglassTop, lime = true, modifier = Modifier.weight(1f))
                        StatBento(stringResource(R.string.stat_payouts), items.size.toString(), Icons.Outlined.Payments, lime = false, modifier = Modifier.weight(1f))
                    },
                ) { p ->
                    ActionCard(
                        Icons.Outlined.Payments, statusTint(p.status),
                        title = p.resellerName,
                        note = p.accountDetails.ifBlank { null },
                        pill = p.statusLabel.ifBlank { p.status }, pillTint = statusTint(p.status),
                        detail = "${Money.full(p.amount, p.currency)} · ${p.method}",
                        actions = if (p.canApprove || p.canReject) {
                            {
                                if (p.canApprove) StaffActionPill(stringResource(R.string.reseller_approve_btn), strong = true, enabled = !busy) { runner.run { onApprovePayout(p.companyId, p.id) } }
                                if (p.canReject) StaffActionPill(stringResource(R.string.reseller_reject_btn), Tint.Rose, enabled = !busy) { runner.run { onRejectPayout(p.companyId, p.id, "") } }
                            }
                        } else null,
                    )
                }
            }
        }
    }
}

// ================================================================ Inventory (stock)

@Composable
fun StaffInventoryScreen(
    session: Session,
    load: suspend (warehouseId: Long?, lowOnly: Boolean, q: String) -> StockList,
    onAdjust: suspend (companyId: Long, body: AdjustStockRequest) -> String?,
    onTransfer: suspend (companyId: Long, body: TransferStockRequest) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onPurchases: () -> Unit,
    onSuppliers: () -> Unit,
) {
    var warehouseId by rememberSaveable { mutableStateOf<Long?>(null) }
    var lowOnly by rememberSaveable { mutableStateOf(false) }
    var query by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var adjustTarget by remember { mutableStateOf<StockRow?>(null) }
    var transferTarget by remember { mutableStateOf<StockRow?>(null) }
    var latest by remember { mutableStateOf<StockList?>(null) }

    StaffPageFrame(session, stringResource(R.string.staff_stock_a), stringResource(R.string.staff_stock_b), onBack) {
        if (session.user.hasPermission("purchasing.view")) {
            ChipRow {
                StaffChip(stringResource(R.string.inventory_title), true) {}
                StaffChip(stringResource(R.string.purchases_title), false, onClick = onPurchases)
                StaffChip(stringResource(R.string.suppliers_title), false, onClick = onSuppliers)
            }
        }
        SearchRow(query, { query = it }, stringResource(R.string.order_search_product))
        Loadable(
            load = { load(warehouseId, lowOnly, query).also { latest = it } },
            onSignedOut = onSignedOut,
            reloadKey = "${warehouseId ?: 0}|$lowOnly|$query|$reload",
        ) { data ->
            Column(Modifier.fillMaxSize()) {
                ChipRow {
                    StaffChip(stringResource(R.string.stock_all_warehouses), warehouseId == null) { warehouseId = null }
                    data.warehouses.forEach { w -> StaffChip(w.name, warehouseId == w.id) { warehouseId = w.id } }
                }
                StaffList(
                    data.items, key = { "${it.companyId}-${it.id}" },
                    summary = {
                        StatBento(stringResource(R.string.stat_in_stock), data.inStockCount.toString(), Icons.Outlined.Warehouse, lime = !lowOnly, modifier = Modifier.weight(1f)) { lowOnly = false }
                        StatBento(
                            stringResource(R.string.stat_low_stock), data.lowStockCount.toString(), Icons.Outlined.WarningAmber, lime = lowOnly, modifier = Modifier.weight(1f),
                            pill = stringResource(R.string.staff_open_list), pillTint = Tint.Rose,
                        ) { lowOnly = !lowOnly }
                    },
                ) { row ->
                    val canTransfer = row.canUpdate && data.warehouses.count { it.companyId == row.companyId } >= 2
                    ActionCard(
                        Icons.Outlined.Inventory2, if (row.isLowStock) Tint.Rose else Tint.Mint,
                        title = row.name,
                        note = listOfNotNull(row.sku, Money.full(row.price, row.currency), stringResource(R.string.stock_reorder_at, row.reorderLevel)).joinToString(" · "),
                        pill = stringResource(R.string.order_stock_left, row.stock), pillTint = if (row.isLowStock) Tint.Rose else Tint.Lime,
                        actions = if (row.canUpdate) {
                            {
                                StaffActionPill(stringResource(R.string.stock_adjust_btn), Tint.Sky) { adjustTarget = row }
                                if (canTransfer) StaffActionPill(stringResource(R.string.stock_transfer_btn), Tint.Sky) { transferTarget = row }
                            }
                        } else null,
                    )
                }
            }
        }
    }

    adjustTarget?.let { target ->
        StaffAdjustDialog(
            product = target,
            warehouses = latest?.warehouses?.filter { it.companyId == target.companyId }.orEmpty(),
            damageSources = latest?.damageSources.orEmpty(),
            onDismiss = { adjustTarget = null },
            onConfirm = { body ->
                val message = onAdjust(target.companyId, body)
                // A count says what it found and what it booked (the server's sentence).
                if (body.type == "count") com.zamzamint.ims.ui.components.AppToast.show(message)
                adjustTarget = null; reload++
            },
            onSignedOut = onSignedOut,
        )
    }
    transferTarget?.let { target ->
        StaffTransferDialog(
            product = target,
            warehouses = latest?.warehouses?.filter { it.companyId == target.companyId }.orEmpty(),
            onDismiss = { transferTarget = null },
            onConfirm = { body -> onTransfer(target.companyId, body); transferTarget = null; reload++ },
            onSignedOut = onSignedOut,
        )
    }
}

/** Same fields and request as the shared AdjustStockDialog (InventoryScreens.kt). */
@Composable
private fun StaffAdjustDialog(
    product: StockRow,
    warehouses: List<WarehouseOption>,
    damageSources: List<Choice>,
    onDismiss: () -> Unit,
    onConfirm: suspend (AdjustStockRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    var type by remember { mutableStateOf("damage") }
    var warehouseId by remember { mutableStateOf(warehouses.firstOrNull()?.id) }
    var damageSource by remember { mutableStateOf(damageSources.firstOrNull()?.key ?: "other") }
    var qty by remember { mutableStateOf("1") }
    var reason by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        containerColor = Color.White,
        shape = RoundedCornerShape(28.dp),
        title = { Text("${stringResource(R.string.stock_adjust_btn)} — ${product.name}", style = staffText(18.sp, FontWeight.SemiBold)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    StaffChip(stringResource(R.string.stock_type_damage), type == "damage") { type = "damage" }
                    StaffChip(stringResource(R.string.stock_type_adjustment), type == "adjustment") { type = "adjustment" }
                    // Count (ERP audit A7): type what is on the shelf; the server books the difference.
                    StaffChip(stringResource(R.string.stock_type_count), type == "count") { type = "count" }
                }
                if (warehouses.size > 1) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        warehouses.forEach { w -> StaffChip(w.name, warehouseId == w.id) { warehouseId = w.id } }
                    }
                }
                if (type == "damage" && damageSources.isNotEmpty()) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        damageSources.forEach { s -> StaffChip(s.label, damageSource == s.key) { damageSource = s.key } }
                    }
                }
                OutlinedTextField(qty, { qty = it }, label = { Text(stringResource(if (type == "count") R.string.stock_counted_label else R.string.stock_qty_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, shape = RoundedCornerShape(18.dp), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(reason, { reason = it }, label = { Text(stringResource(R.string.stock_reason_label)) }, singleLine = true, shape = RoundedCornerShape(18.dp), modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            StaffActionPill(stringResource(R.string.order_save), strong = true, enabled = !busy && reason.isNotBlank() && (if (type == "count") (qty.toIntOrNull() ?: -1) >= 0 else (qty.toIntOrNull() ?: 0) != 0)) {
                val n = qty.toIntOrNull() ?: return@StaffActionPill
                val counting = type == "count"
                busy = true; error = null
                scope.launch {
                    runCatching {
                        onConfirm(
                            AdjustStockRequest(
                                productId = product.id,
                                warehouseId = warehouseId,
                                type = type,
                                quantity = if (counting) null else n,
                                counted = if (counting) n else null,
                                damageSource = if (type == "damage") damageSource else null,
                                reason = reason.trim(),
                            ),
                        )
                    }.onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

/** Same fields and request as the shared TransferStockDialog (InventoryScreens.kt). */
@Composable
private fun StaffTransferDialog(
    product: StockRow,
    warehouses: List<WarehouseOption>,
    onDismiss: () -> Unit,
    onConfirm: suspend (TransferStockRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    var fromId by remember { mutableStateOf(warehouses.firstOrNull()?.id) }
    var toId by remember { mutableStateOf(warehouses.getOrNull(1)?.id ?: warehouses.firstOrNull()?.id) }
    var qty by remember { mutableStateOf("1") }
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        containerColor = Color.White,
        shape = RoundedCornerShape(28.dp),
        title = { Text("${stringResource(R.string.stock_transfer_btn)} — ${product.name}", style = staffText(18.sp, FontWeight.SemiBold)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.stock_from_warehouse), style = staffText(12.sp, FontWeight.Medium, Staff.Muted))
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    warehouses.forEach { w -> StaffChip(w.name, fromId == w.id) { fromId = w.id } }
                }
                Text(stringResource(R.string.stock_to_warehouse), style = staffText(12.sp, FontWeight.Medium, Staff.Muted))
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    warehouses.forEach { w -> StaffChip(w.name, toId == w.id) { toId = w.id } }
                }
                OutlinedTextField(qty, { qty = it }, label = { Text(stringResource(R.string.stock_qty_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, shape = RoundedCornerShape(18.dp), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(note, { note = it }, label = { Text(stringResource(R.string.order_payment_note)) }, singleLine = true, shape = RoundedCornerShape(18.dp), modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            StaffActionPill(stringResource(R.string.order_save), strong = true, enabled = !busy && fromId != null && toId != null && (qty.toIntOrNull() ?: 0) > 0) {
                val f = fromId ?: return@StaffActionPill
                val t = toId ?: return@StaffActionPill
                val n = qty.toIntOrNull() ?: return@StaffActionPill
                busy = true; error = null
                scope.launch {
                    runCatching { onConfirm(TransferStockRequest(product.id, f, t, n, note.trim().ifBlank { null })) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

// ================================================================ Purchases

@Composable
fun StaffPurchasesScreen(
    session: Session,
    load: suspend (inTransitOnly: Boolean, q: String) -> List<PurchaseRow>,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onSuppliers: () -> Unit,
    onOpenPurchase: (PurchaseRow) -> Unit,
) {
    var inTransitOnly by rememberSaveable { mutableStateOf(true) }
    var query by rememberSaveable { mutableStateOf("") }

    StaffPageFrame(
        session, stringResource(R.string.staff_purchases_a), stringResource(R.string.staff_purchases_b), onBack,
        actions = { CircleButton(Icons.Outlined.Handshake, stringResource(R.string.suppliers_title), onSuppliers) },
    ) {
        ChipRow {
            StaffChip(stringResource(R.string.purchases_in_transit), inTransitOnly) { inTransitOnly = true }
            StaffChip(stringResource(R.string.purchases_all), !inTransitOnly) { inTransitOnly = false }
        }
        SearchRow(query, { query = it }, stringResource(R.string.search_hint))
        Loadable(load = { load(inTransitOnly, query) }, onSignedOut = onSignedOut, reloadKey = "$inTransitOnly|$query") { items ->
            StaffList(
                items, key = { "${it.companyId}-${it.id}" },
                summary = {
                    StatBento(stringResource(R.string.stat_in_transit), items.count { it.inTransit }.toString(), Icons.Outlined.LocalShipping, lime = true, modifier = Modifier.weight(1f))
                    StatBento(stringResource(R.string.stat_with_due), items.count { (it.dueAmount.toDoubleOrNull() ?: 0.0) > 0.0 }.toString(), Icons.Outlined.Payments, lime = false, modifier = Modifier.weight(1f))
                },
            ) { row ->
                val tint = when {
                    row.status == "received" -> Tint.Mint
                    row.status == "cancelled" -> Tint.Rose
                    row.inTransit -> Tint.Sky
                    else -> Tint.Plain
                }
                StaffRow(
                    Icons.AutoMirrored.Outlined.Assignment, tint,
                    title = row.purchaseNumber,
                    note = listOfNotNull(row.supplierName.ifBlank { null }, staffItemsLabel(row.itemsCount)).joinToString(" · "),
                    onClick = { onOpenPurchase(row) },
                    showArrow = false,
                ) {
                    Column(horizontalAlignment = Alignment.End) {
                        Text(Money.full(row.totalAmount, row.currency), style = staffText(14.sp, FontWeight.SemiBold), maxLines = 1)
                        Spacer(Modifier.height(4.dp))
                        StaffPill(row.statusLabel.ifBlank { row.status }, tint, height = 22.dp)
                    }
                }
            }
        }
    }
}

// ================================================================ Suppliers

@Composable
fun StaffSuppliersScreen(
    session: Session,
    load: suspend (q: String) -> List<SupplierRow>,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var query by rememberSaveable { mutableStateOf("") }

    StaffPageFrame(session, stringResource(R.string.staff_suppliers_a), stringResource(R.string.staff_suppliers_b), onBack) {
        SearchRow(query, { query = it }, stringResource(R.string.search_hint))
        Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = query) { items ->
            StaffList(
                items, key = { "${it.companyId}-${it.id}" },
                summary = {
                    StatBento(stringResource(R.string.stat_with_balance), items.count { (it.balance.toDoubleOrNull() ?: 0.0) != 0.0 }.toString(), Icons.Outlined.Payments, lime = true, modifier = Modifier.weight(1f))
                    StatBento(stringResource(R.string.suppliers_title), items.size.toString(), Icons.Outlined.Handshake, lime = false, modifier = Modifier.weight(1f))
                },
            ) { row ->
                val bal = row.balance.toDoubleOrNull() ?: 0.0
                StaffRow(
                    Icons.Outlined.Handshake, if (bal > 0.0) Tint.Peach else Tint.Mint,
                    title = row.name,
                    note = listOfNotNull(row.companyLabel, row.phone).joinToString(" · "),
                    onClick = row.phone?.takeIf { it.isNotBlank() }?.let { phone -> { dial(phone) } },
                    showArrow = false,
                ) {
                    Column(horizontalAlignment = Alignment.End) {
                        if (bal > 0.0) {
                            Text(stringResource(R.string.supplier_payable), style = staffText(10.5.sp, FontWeight.Medium, Staff.Muted))
                            Text(Money.full(row.balance, row.currency), style = staffText(14.sp, FontWeight.SemiBold, Tint.Rose.fg), maxLines = 1)
                        }
                        if (!row.phone.isNullOrBlank()) {
                            Spacer(Modifier.height(4.dp))
                            StaffPill(stringResource(R.string.staff_call), Tint.Mint, height = 22.dp)
                        }
                    }
                }
            }
        }
    }
}
