package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.ui.desktop.MainAndSide
import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.gridItems
import com.zamzamint.ims.ui.desktop.DesktopFormWidth
import androidx.compose.foundation.layout.wrapContentWidth
import androidx.compose.foundation.layout.widthIn
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ceoSized
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.ui.unit.sp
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
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.PictureAsPdf
import androidx.compose.material.icons.rounded.Remove
import androidx.compose.material.icons.rounded.Search
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.CourierProviderOption
import com.zamzamint.ims.data.CreateOrderItemRequest
import com.zamzamint.ims.data.CreateOrderRequest
import com.zamzamint.ims.data.CustomerDetail
import com.zamzamint.ims.data.CustomerPaymentRequest
import com.zamzamint.ims.data.CustomerRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.OrderCreateOptions
import com.zamzamint.ims.data.OrderDetail
import com.zamzamint.ims.data.OrderList
import com.zamzamint.ims.data.OrderRow
import com.zamzamint.ims.data.OrderStageOption
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.SimpleAccount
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
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch

/*
 * ERP Orders & Customers screens (docs/mobile-app/ORDERS-API-PLAN.md):
 * Flat, practical ERP cards matching the Staff Workspace style.
 */

private fun stageTone(stage: String): PillTone = when (stage) {
    "completed", "delivered" -> PillTone.Lime
    "cancelled", "returned", "refunded" -> PillTone.Red
    "shipping", "processing" -> PillTone.Amber
    else -> PillTone.Neutral
}

@Composable
fun OrdersScreen(
    session: Session,
    load: suspend (status: String, query: String) -> OrderList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onCustomers: () -> Unit,
    onNewOrder: () -> Unit,
    onOpenOrder: (OrderRow) -> Unit,
    /** Opened from Warehouse → Selling: the stage to start on ("waiting", "confirmed", …). */
    initialStatus: String = "all",
    /** Opened narrowed (one source, some days): the ✕ on the filter pill shows every order again. */
    onClearFilter: (() -> Unit)? = null,
) {
    var status by remember { mutableStateOf(initialStatus) }
    var query by remember { mutableStateOf("") }
    var appliedQuery by remember { mutableStateOf("") }

    PageFrame(stringResource(R.string.orders_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            // Quick switch between Orders & Customers + New Order button
            Row(
                Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                FilterChipPill(stringResource(R.string.orders_title), selected = true) {}
                FilterChipPill(stringResource(R.string.customers_title), selected = false, onClick = onCustomers)
                Spacer(Modifier.weight(1f))
                if (session.user.hasPermission("sales.create")) {
                    NewPill(stringResource(R.string.order_new), onNewOrder)
                }
            }

            // Search box
            SoftSearchField(query, { query = it; appliedQuery = it }, stringResource(R.string.orders_search_hint))

            Loadable(
                load = { load(status, appliedQuery) },
                onSignedOut = onSignedOut,
                reloadKey = "$status|$appliedQuery",
            ) { data ->
                // Desktop: the order cards in a grid (DESKTOP-WEB-PLAN.md).
                val columns = desktopColumns(minCell = 380.dp, max = 3)
                Column(Modifier.fillMaxSize()) {
                    // What Warehouse → Selling narrowed the list to, with a ✕ to see every order.
                    data.narrowed?.let { n -> NarrowedPill(n, onClearFilter) }
                    // Status filter chips
                    Row(
                        Modifier
                            .fillMaxWidth()
                            .horizontalScroll(rememberScrollState())
                            .padding(horizontal = 16.dp, vertical = 4.dp),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        FilterChipPill(stringResource(R.string.order_status_all, data.counts.all), status == "all") { status = "all" }
                        // Draft orders waiting to be confirmed (2026-12-24): shown when there are some.
                        if (data.counts.waiting > 0 || status == "waiting") {
                            FilterChipPill(stringResource(R.string.order_status_waiting, data.counts.waiting), status == "waiting") { status = "waiting" }
                        }
                        FilterChipPill(stringResource(R.string.order_status_confirmed, data.counts.confirmed), status == "confirmed") { status = "confirmed" }
                        FilterChipPill(stringResource(R.string.order_status_processing, data.counts.processing), status == "processing") { status = "processing" }
                        FilterChipPill(stringResource(R.string.order_status_shipping, data.counts.shipping), status == "shipping") { status = "shipping" }
                        FilterChipPill(stringResource(R.string.order_status_completed, data.counts.completed), status == "completed") { status = "completed" }
                        // Cancelled and returned (2026-12-24): shown when there are some, or when picked.
                        if (data.counts.cancelled > 0 || status == "cancelled") {
                            FilterChipPill(stringResource(R.string.order_status_cancelled, data.counts.cancelled), status == "cancelled") { status = "cancelled" }
                        }
                        if (data.counts.returned > 0 || status == "returned") {
                            FilterChipPill(stringResource(R.string.order_status_returned, data.counts.returned), status == "returned") { status = "returned" }
                        }
                    }

                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        item {
                            BentoSummary(
                                value = data.counts.all.toString(),
                                label = stringResource(R.string.bento_orders_total),
                                icon = CeoIcons.ShoppingBag,
                                modifier = Modifier.padding(top = 4.dp),
                                stats = listOf(
                                    BentoStat(data.counts.confirmed.toString(), stringResource(R.string.stat_confirmed), CeoIcons.CheckCircle, Pastel.Mint) { status = "confirmed" },
                                    BentoStat(data.counts.shipping.toString(), stringResource(R.string.stat_shipping), CeoIcons.LocalShipping, Pastel.Sky) { status = "shipping" },
                                    BentoStat(data.counts.completed.toString(), stringResource(R.string.stat_completed), CeoIcons.DoneAll, Pastel.Lavender) { status = "completed" },
                                ),
                            )
                        }
                        if (data.items.isEmpty()) {
                            item { SoftEmpty() }
                        } else {
                            if (columns > 1) {
                                gridItems(data.items, columns, key = { "${it.companyId}-${it.id}" }, horizontalPadding = 0.dp) { row ->
                                    Box(Modifier.handCursor()) { OrderListCard(row) { onOpenOrder(row) } }
                                }
                            } else items(data.items, key = { "${it.companyId}-${it.id}" }) { row ->
                                OrderListCard(row) { onOpenOrder(row) }
                            }
                        }
                        item { Spacer(Modifier.height(pageBottom())) }
                    }
                }
            }
        }
    }
}

@Composable
private fun OrderListCard(row: OrderRow, onClick: () -> Unit) {
    SoftSurface(modifier = Modifier.fillMaxWidth().pressable(onClick)) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    row.orderNumber,
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.Bold,
                    color = Ims.Ink,
                    modifier = Modifier.weight(1f),
                )
                StatusPill(row.stageLabel.ifBlank { row.stage }, stageTone(row.stage))
            }
            Text(
                listOfNotNull(row.customerName.ifBlank { null }, row.customerPhone).joinToString(" · "),
                style = MaterialTheme.typography.bodyMedium,
                color = Ims.Ink,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
            )
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Text(
                    listOfNotNull(
                        row.orderDate,
                        stringResource(R.string.order_items_count, row.itemsCount),
                        row.trackingCode,
                    ).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall,
                    color = Ims.TextMuted,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f),
                )
                Spacer(Modifier.width(8.dp))
                Column(horizontalAlignment = Alignment.End) {
                    Text(Money.full(row.totalAmount, row.currency), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink)
                    val due = row.dueAmount.toDoubleOrNull() ?: 0.0
                    if (due > 0.0) {
                        Text(
                            "${stringResource(R.string.order_due_label)}: ${Money.full(row.dueAmount, row.currency)}",
                            style = MaterialTheme.typography.labelSmall,
                            color = Ims.Red,
                        )
                    }
                }
            }
        }
    }
}

@Composable
fun OrderDetailScreen(
    session: Session,
    load: suspend () -> OrderDetail,
    onChangeStage: suspend (stage: String, reason: String?) -> OrderDetail,
    onAddPayment: suspend (amount: String, method: String, note: String?) -> OrderDetail,
    onBookCourier: suspend (providerId: Long, note: String?) -> OrderDetail,
    onHandover: suspend (reference: String?) -> OrderDetail,
    onDownloadPdf: suspend (orderNumber: String) -> com.zamzamint.ims.data.DocFile,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var liveDetail by remember { mutableStateOf<OrderDetail?>(null) }
    var showStageDialog by remember { mutableStateOf(false) }
    var showPaymentDialog by remember { mutableStateOf(false) }
    var showCourierDialog by remember { mutableStateOf(false) }
    var showHandoverDialog by remember { mutableStateOf(false) }
    var pdfError by remember { mutableStateOf<Throwable?>(null) }
    var pdfBusy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    PageFrame(liveDetail?.orderNumber ?: stringResource(R.string.orders_title), session, onBack) {
        Loadable(load = { load().also { liveDetail = it } }, onSignedOut = onSignedOut, reloadKey = reload) { fetched ->
            val order = liveDetail ?: fetched
            val due = order.dueAmount.toDoubleOrNull() ?: 0.0

            // The cards of the page: the phone stacks them; a desktop window puts the money and the actions in a side column.
            val headerCard: @Composable () -> Unit = {
                // Header card
                FlatCard {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(order.orderNumber, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
                            Text(
                                listOfNotNull(order.companyName.ifBlank { null }, order.orderDate).joinToString(" · "),
                                style = MaterialTheme.typography.bodySmall,
                                color = Ims.TextMuted,
                            )
                        }
                        StatusPill(order.stageLabel.ifBlank { order.stage }, stageTone(order.stage))
                    }
                    order.note?.takeIf { it.isNotBlank() }?.let {
                        Text(it, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                    }
                }
            }
            val customerCard: @Composable () -> Unit = {
                // Customer card
                FlatCard {
                    Text(stringResource(R.string.order_customer_section), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(order.customerName, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                            order.customerPhone?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted) }
                            order.customerAddress?.takeIf { it.isNotBlank() }?.let {
                                Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                            }
                        }
                        order.customerPhone?.takeIf { it.isNotBlank() }?.let { phone ->
                            TintPillButton(stringResource(R.string.order_call_customer), {
                                com.zamzamint.ims.platform.dialNumber(phone)
                            }, tone = Pastel.Mint)
                        }
                    }
                }
            }
            val courierCard: @Composable () -> Unit = {
                // Courier card (if booked)
                order.courier?.let { c ->
                    FlatCard {
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Icon(CeoIcons.LocalShipping, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
                            Text(stringResource(R.string.order_courier_section), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                        }
                        Text(
                            listOfNotNull(c.provider, c.trackingCode, c.status.ifBlank { null }).joinToString(" · "),
                            style = MaterialTheme.typography.bodyMedium,
                            color = Ims.Ink,
                        )
                    }
                }
            }
            val itemsCard: @Composable () -> Unit = {
                // Items card
                FlatCard {
                    Text(stringResource(R.string.order_items_section), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                    order.items.forEachIndexed { idx, item ->
                        if (idx > 0) HorizontalDivider(color = Ims.Outline)
                        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(item.name, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                                val sub = listOfNotNull(
                                    item.variant?.takeIf { it.isNotBlank() },
                                    "${item.quantity} × ${Money.full(item.unitPrice, order.currency)}",
                                ).joinToString(" · ")
                                Text(sub, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                            }
                            Text(Money.full(item.subtotal, order.currency), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                        }
                    }
                }
            }
            val totalsCard: @Composable () -> Unit = {
                // Totals card
                FlatCard {
                    Text(stringResource(R.string.order_totals_section), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                    MoneyLine(stringResource(R.string.order_subtotal_label), Money.full(order.subtotal, order.currency))
                    if ((order.discount.toDoubleOrNull() ?: 0.0) > 0.0) {
                        MoneyLine(stringResource(R.string.order_discount_label), "-${Money.full(order.discount, order.currency)}")
                    }
                    if ((order.shippingFee.toDoubleOrNull() ?: 0.0) > 0.0) {
                        MoneyLine(stringResource(R.string.order_shipping_label), Money.full(order.shippingFee, order.currency))
                    }
                    HorizontalDivider(color = Ims.Outline)
                    MoneyLine(stringResource(R.string.order_total_label), Money.full(order.totalAmount, order.currency), bold = true)
                    MoneyLine(stringResource(R.string.order_paid_label), Money.full(order.paidAmount, order.currency))
                    MoneyLine(stringResource(R.string.order_due_label), Money.full(order.dueAmount, order.currency), bold = due > 0.0, alert = due > 0.0)
                }
            }
            val paymentsCard: @Composable () -> Unit = {
                // Payments history
                if (order.payments.isNotEmpty()) {
                    FlatCard {
                        Text(stringResource(R.string.order_payments_section), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                        order.payments.forEachIndexed { idx, p ->
                            if (idx > 0) HorizontalDivider(color = Ims.Outline)
                            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text(p.method, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                                    Text(listOfNotNull(p.paidAt, p.note).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                }
                                Text(Money.full(p.amount, order.currency), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                            }
                        }
                    }
                }
            }
            val actionsPart: @Composable () -> Unit = {
                // Actions
                if (order.canUpdate) {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        if (order.allowedStages.isNotEmpty()) {
                            LimeActionButton(stringResource(R.string.order_change_stage), { showStageDialog = true }, Modifier.weight(1f))
                        }
                        if (due > 0.0) {
                            LimeActionButton(stringResource(R.string.order_add_payment), { showPaymentDialog = true }, Modifier.weight(1f))
                        }
                    }
                    if (order.canBookCourier) {
                        LimeActionButton(stringResource(R.string.order_book_courier), { showCourierDialog = true }, Modifier.fillMaxWidth())
                    }
                    if (order.canHandover) {
                        LimeActionButton(stringResource(R.string.order_handover), { showHandoverDialog = true }, Modifier.fillMaxWidth())
                    }
                }
            }
            val pdfPart: @Composable () -> Unit = {
                // Share summary PDF button
                SoftSurface(modifier = Modifier.fillMaxWidth().pressable {
                        if (pdfBusy) return@pressable
                        pdfBusy = true; pdfError = null
                        scope.launch {
                            runCatching { onDownloadPdf(order.orderNumber) }
                                .onSuccess { file -> com.zamzamint.ims.platform.shareFile(file.bytes, file.name, "application/pdf", order.orderNumber) }
                                .onFailure { e ->
                                    if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else pdfError = e
                                }
                            pdfBusy = false
                        }
                    }) {
                    Row(
                        Modifier.padding(14.dp),
                        horizontalArrangement = Arrangement.Center,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Icon(CeoIcons.PictureAsPdf, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
                        Spacer(Modifier.width(8.dp))
                        Text(stringResource(R.string.order_share_pdf), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                    }
                }
                ErrorLine(pdfError?.let { errorText(it) })
            }
            if (isDesktop()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
                ) {
                    MainAndSide(
                        main = {
                            headerCard()
                            customerCard()
                            courierCard()
                            itemsCard()
                            paymentsCard()
                        },
                        side = {
                            totalsCard()
                            actionsPart()
                            pdfPart()
                        },
                    )
                    Spacer(Modifier.height(24.dp))
                }
            } else Column(
                Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                headerCard()
                customerCard()
                courierCard()
                itemsCard()
                totalsCard()
                paymentsCard()
                actionsPart()
                pdfPart()
                Spacer(Modifier.height(16.dp))
            }

            if (showCourierDialog) {
                BookCourierDialog(
                    providers = order.courierProviders,
                    onDismiss = { showCourierDialog = false },
                    onConfirm = { providerId, note ->
                        liveDetail = onBookCourier(providerId, note)
                        showCourierDialog = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            if (showHandoverDialog) {
                HandoverDialog(
                    onDismiss = { showHandoverDialog = false },
                    onConfirm = { ref ->
                        liveDetail = onHandover(ref)
                        showHandoverDialog = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            if (showStageDialog) {
                StagePickerDialog(
                    options = order.allowedStages,
                    onDismiss = { showStageDialog = false },
                    onConfirm = { stage, reason ->
                        val updated = onChangeStage(stage, reason)
                        liveDetail = updated
                        showStageDialog = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            if (showPaymentDialog) {
                OrderPaymentDialog(
                    defaultAmount = order.dueAmount,
                    methods = order.paymentMethods,
                    onDismiss = { showPaymentDialog = false },
                    onConfirm = { amount, method, note ->
                        val updated = onAddPayment(amount, method, note)
                        liveDetail = updated
                        showPaymentDialog = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }
        }
    }
}

@Composable
fun CustomersScreen(
    session: Session,
    load: suspend (query: String) -> List<CustomerRow>,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenCustomer: (CustomerRow) -> Unit,
) {
    var query by remember { mutableStateOf("") }

    PageFrame(stringResource(R.string.customers_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))

            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = query) { items ->
                val columns = desktopColumns(minCell = 360.dp, max = 3)
                run {
                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        item {
                            BentoSummary(
                                value = items.size.toString(),
                                label = stringResource(R.string.customers_title),
                                icon = CeoIcons.Groups,
                                modifier = Modifier.padding(top = 4.dp),
                                stats = listOf(
                                    BentoStat(items.count { (it.dueAmount.toDoubleOrNull() ?: 0.0) > 0.0 }.toString(), stringResource(R.string.stat_with_due), CeoIcons.Payments, Pastel.Rose),
                                    BentoStat(items.sumOf { it.ordersCount }.toString(), stringResource(R.string.orders_title), CeoIcons.ShoppingBag, Pastel.Sky),
                                ),
                            )
                        }
                        if (items.isEmpty()) item { SoftEmpty() }
                        val customerCard: @Composable (CustomerRow) -> Unit = { row ->
                            SoftSurface(modifier = Modifier.fillMaxWidth().pressable { onOpenCustomer(row) }) {
                                Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                                    Column(Modifier.weight(1f)) {
                                        Text(row.name, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                                        Text(
                                            listOfNotNull(row.phone, stringResource(R.string.customer_orders_count, row.ordersCount)).joinToString(" · "),
                                            style = MaterialTheme.typography.bodySmall,
                                            color = Ims.TextMuted,
                                        )
                                    }
                                    val due = row.dueAmount.toDoubleOrNull() ?: 0.0
                                    if (due > 0.0) {
                                        StatusPill("${stringResource(R.string.order_due_label)}: ${Money.full(row.dueAmount, row.currency)}", PillTone.Red)
                                    }
                                }
                            }
                        }
                        if (columns > 1) {
                            gridItems(items, columns, key = { "${it.companyId}-${it.id}" }, horizontalPadding = 0.dp) { row ->
                                Box(Modifier.handCursor()) { customerCard(row) }
                            }
                        } else items(items, key = { "${it.companyId}-${it.id}" }) { row -> customerCard(row) }
                        item { Spacer(Modifier.height(pageBottom())) }
                    }
                }
            }
        }
    }
}

@Composable
fun CustomerDetailScreen(
    session: Session,
    load: suspend () -> CustomerDetail,
    onRecordPayment: suspend (CustomerPaymentRequest) -> CustomerDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenOrder: (companyId: Long, orderId: Long) -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var liveCustomer by remember { mutableStateOf<CustomerDetail?>(null) }
    var showPaymentDialog by remember { mutableStateOf(false) }

    PageFrame(stringResource(R.string.customers_title), session, onBack) {
        Loadable(load = { load().also { liveCustomer = it } }, onSignedOut = onSignedOut, reloadKey = reload) { fetched ->
            val c = liveCustomer ?: fetched
            val due = c.dueAmount.toDoubleOrNull() ?: 0.0
            val nameCard: @Composable () -> Unit = {
                FlatCard {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(c.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
                            c.phone?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted) }
                            c.address?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted) }
                        }
                        c.phone?.takeIf { it.isNotBlank() }?.let { phone ->
                            TintPillButton(stringResource(R.string.order_call_customer), {
                                com.zamzamint.ims.platform.dialNumber(phone)
                            }, tone = Pastel.Mint)
                        }
                    }
                }
            }
            val moneyCard: @Composable () -> Unit = {
                FlatCard {
                    MoneyLine(stringResource(R.string.customer_purchased), Money.full(c.totalPurchased, c.currency))
                    MoneyLine(stringResource(R.string.order_paid_label), Money.full(c.totalPaid, c.currency))
                    MoneyLine(stringResource(R.string.order_due_label), Money.full(c.dueAmount, c.currency), bold = due > 0.0, alert = due > 0.0)
                }
            }
            val payButton: @Composable () -> Unit = {
                if (c.canRecordPayment && due > 0.0) {
                    LimeActionButton(stringResource(R.string.customer_receive_payment), { showPaymentDialog = true }, Modifier.fillMaxWidth())
                }
            }
            val recentOrders: @Composable () -> Unit = {
                if (c.recentOrders.isNotEmpty()) {
                    Text(stringResource(R.string.customer_recent_orders), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                    c.recentOrders.forEach { o ->
                        SoftSurface(modifier = Modifier.fillMaxWidth().pressable { onOpenOrder(c.companyId, o.id) }) {
                            Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text(o.orderNumber, style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                                    o.orderDate?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted) }
                                }
                                Column(horizontalAlignment = Alignment.End) {
                                    Text(Money.full(o.totalAmount, c.currency), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                                    StatusPill(o.stageLabel.ifBlank { o.stage }, stageTone(o.stage))
                                }
                            }
                        }
                    }
                }
            }
            if (isDesktop()) {
                Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp)) {
                    MainAndSide(
                        main = {
                            nameCard()
                            recentOrders()
                        },
                        side = {
                            moneyCard()
                            payButton()
                        },
                    )
                    Spacer(Modifier.height(24.dp))
                }
            } else Column(
                Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                nameCard()

                moneyCard()

                payButton()

                recentOrders()
                Spacer(Modifier.height(16.dp))
            }

            if (showPaymentDialog) {
                CustomerPaymentDialog(
                    defaultAmount = c.dueAmount,
                    accounts = c.accounts,
                    methods = c.paymentMethods,
                    onDismiss = { showPaymentDialog = false },
                    onConfirm = { body ->
                        liveCustomer = onRecordPayment(body)
                        showPaymentDialog = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }
        }
    }
}

private data class CartLine(
    val productId: Long,
    val variantId: Long?,
    val title: String,
    val unitPrice: Double,
    val quantity: Int,
)

@Composable
fun CreateOrderScreen(
    session: Session,
    loadOptions: suspend (companyId: Long?, q: String) -> OrderCreateOptions,
    onCreate: suspend (companyId: Long, body: CreateOrderRequest) -> OrderDetail,
    onCreated: (OrderDetail) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var selectedCompanyId by remember { mutableStateOf<Long?>(null) }
    var productQuery by remember { mutableStateOf("") }
    var useExistingCustomer by remember { mutableStateOf(false) }
    var selectedCustomerId by remember { mutableStateOf<Long?>(null) }
    var customerName by remember { mutableStateOf("") }
    var customerPhone by remember { mutableStateOf("") }
    var customerAddress by remember { mutableStateOf("") }
    var cart by remember { mutableStateOf<List<CartLine>>(emptyList()) }
    var deliveryMethod by remember { mutableStateOf("courier") }
    var shippingFee by remember { mutableStateOf("") }
    var discount by remember { mutableStateOf("") }
    var advance by remember { mutableStateOf("") }
    var advanceMethod by remember { mutableStateOf("cash") }
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var localError by remember { mutableStateOf<org.jetbrains.compose.resources.StringResource?>(null) }
    val scope = rememberCoroutineScope()

    PageFrame(stringResource(R.string.order_new_title), session, onBack) {
        Loadable(
            load = { loadOptions(selectedCompanyId, productQuery) },
            onSignedOut = onSignedOut,
            reloadKey = "${selectedCompanyId ?: 0}|$productQuery",
        ) { opts ->
            val activeCompanyId = selectedCompanyId ?: opts.companyId
            val subtotal = cart.sumOf { it.unitPrice * it.quantity }
            val ship = shippingFee.toDoubleOrNull() ?: 0.0
            val disc = discount.toDoubleOrNull() ?: 0.0
            val grandTotal = (subtotal + ship - disc).coerceAtLeast(0.0)

            Column(
                Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    // Desktop: the form is no wider than a comfortable form (plan §4.2), under the title.
                    .then(if (isDesktop()) Modifier.wrapContentWidth(Alignment.Start).widthIn(max = DesktopFormWidth + 40.dp) else Modifier)
                    .padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (opts.companies.size > 1) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        opts.companies.forEach { co ->
                            FilterChipPill(co.name, selected = activeCompanyId == co.id) {
                                selectedCompanyId = co.id
                                cart = emptyList()
                                selectedCustomerId = null
                            }
                        }
                    }
                }

                // Step 1: Customer
                FlatCard {
                    Text(stringResource(R.string.order_customer_section), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        FilterChipPill(stringResource(R.string.order_new_customer), !useExistingCustomer) { useExistingCustomer = false; selectedCustomerId = null }
                        if (opts.customers.isNotEmpty()) {
                            FilterChipPill(stringResource(R.string.order_pick_customer), useExistingCustomer) { useExistingCustomer = true }
                        }
                    }
                    if (useExistingCustomer) {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            opts.customers.take(10).forEach { cust ->
                                val picked = selectedCustomerId == cust.id
                                Row(
                                    Modifier
                                        .fillMaxWidth()
                                        .clip(RoundedCornerShape(12.dp))
                                        .background(if (picked) Ims.LimeSoft else Ims.SurfaceDim)
                                        .pressable { selectedCustomerId = cust.id }
                                        .padding(10.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    Text("${cust.name} ${cust.phone.orEmpty()}".trim(), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                                }
                            }
                        }
                    } else {
                        OutlinedTextField(customerName, { customerName = it }, label = { Text(stringResource(R.string.order_customer_name)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                        OutlinedTextField(customerPhone, { customerPhone = it }, label = { Text(stringResource(R.string.order_customer_phone)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), singleLine = true, modifier = Modifier.fillMaxWidth())
                        OutlinedTextField(customerAddress, { customerAddress = it }, label = { Text(stringResource(R.string.order_customer_address)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    }
                }

                // Step 2: Products
                FlatCard {
                    Text(stringResource(R.string.order_add_products), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                    OutlinedTextField(
                        value = productQuery,
                        onValueChange = { productQuery = it },
                        placeholder = { Text(stringResource(R.string.order_search_product)) },
                        leadingIcon = { Icon(CeoIcons.Search, contentDescription = null) },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                    )
                    opts.products.take(12).forEach { p ->
                        val price = p.price.toDoubleOrNull() ?: 0.0
                        Row(
                            Modifier.fillMaxWidth().padding(vertical = 4.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Column(Modifier.weight(1f)) {
                                Text(p.name, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                                Text(
                                    "${Money.full(p.price, opts.currency)} · ${stringResource(R.string.order_stock_left, p.stock)}",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = Ims.TextMuted,
                                )
                            }
                            IconButton(onClick = {
                                val existing = cart.indexOfFirst { it.productId == p.id && it.variantId == null }
                                cart = if (existing >= 0) {
                                    cart.mapIndexed { idx, line -> if (idx == existing) line.copy(quantity = line.quantity + 1) else line }
                                } else {
                                    cart + CartLine(p.id, null, p.name, price, 1)
                                }
                            }) {
                                Icon(CeoIcons.Add, contentDescription = null, tint = Ims.Ink)
                            }
                        }
                    }

                    if (cart.isNotEmpty()) {
                        HorizontalDivider(color = Ims.Outline)
                        cart.forEachIndexed { idx, line ->
                            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text(line.title, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                                    Text(Money.full((line.unitPrice * line.quantity).toString(), opts.currency), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                }
                                IconButton(onClick = {
                                    cart = if (line.quantity <= 1) cart.filterIndexed { i, _ -> i != idx }
                                    else cart.mapIndexed { i, l -> if (i == idx) l.copy(quantity = l.quantity - 1) else l }
                                }) { Icon(CeoIcons.Remove, contentDescription = null) }
                                Text("${line.quantity}", style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                                IconButton(onClick = {
                                    cart = cart.mapIndexed { i, l -> if (i == idx) l.copy(quantity = l.quantity + 1) else l }
                                }) { Icon(CeoIcons.Add, contentDescription = null) }
                            }
                        }
                    }
                }

                // Step 3: Delivery & Payment
                FlatCard {
                    Text(stringResource(R.string.order_delivery_method), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        opts.deliveryMethods.forEach { m ->
                            FilterChipPill(m.label, selected = deliveryMethod == m.key) { deliveryMethod = m.key }
                        }
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(shippingFee, { shippingFee = it }, label = { Text(stringResource(R.string.order_shipping_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                        OutlinedTextField(discount, { discount = it }, label = { Text(stringResource(R.string.order_discount_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                    }
                    OutlinedTextField(advance, { advance = it }, label = { Text(stringResource(R.string.order_advance_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                    if ((advance.toDoubleOrNull() ?: 0.0) > 0.0) {
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            opts.paymentMethods.forEach { m ->
                                FilterChipPill(m.label, selected = advanceMethod == m.key) { advanceMethod = m.key }
                            }
                        }
                    }
                    OutlinedTextField(note, { note = it }, label = { Text(stringResource(R.string.order_payment_note)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    HorizontalDivider(color = Ims.Outline)
                    MoneyLine(stringResource(R.string.order_total_label), Money.full(grandTotal.toString(), opts.currency), bold = true)
                }

                ErrorLine(localError?.let { stringResource(it) } ?: error?.let { errorText(it) })

                LimeActionButton(stringResource(R.string.order_create_submit), onClick = {
                    if (busy) return@LimeActionButton
                    val invalidCustomer = if (useExistingCustomer) selectedCustomerId == null else customerName.isBlank()
                    if (invalidCustomer || cart.isEmpty()) {
                        localError = R.string.error_fill_all
                        return@LimeActionButton
                    }
                    localError = null; error = null; busy = true
                    scope.launch {
                        runCatching {
                            onCreate(
                                activeCompanyId,
                                CreateOrderRequest(
                                    customerId = if (useExistingCustomer) selectedCustomerId else null,
                                    customerName = if (!useExistingCustomer) customerName.trim() else null,
                                    customerPhone = if (!useExistingCustomer) customerPhone.trim().ifBlank { null } else null,
                                    customerAddress = if (!useExistingCustomer) customerAddress.trim().ifBlank { null } else null,
                                    deliveryMethod = deliveryMethod,
                                    shippingFee = shippingFee.trim().ifBlank { null },
                                    discount = discount.trim().ifBlank { null },
                                    advanceAmount = advance.trim().ifBlank { null },
                                    advanceMethod = if ((advance.toDoubleOrNull() ?: 0.0) > 0.0) advanceMethod else null,
                                    note = note.trim().ifBlank { null },
                                    items = cart.map { CreateOrderItemRequest(it.productId, it.variantId, it.quantity, it.unitPrice.toString()) },
                                ),
                            )
                        }.onSuccess(onCreated)
                            .onFailure { e ->
                                if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e
                            }
                        busy = false
                    }
                }, modifier = Modifier.fillMaxWidth())

                Spacer(Modifier.height(20.dp))
            }
        }
    }
}

@Composable
private fun BookCourierDialog(
    providers: List<CourierProviderOption>,
    onDismiss: () -> Unit,
    onConfirm: suspend (providerId: Long, note: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    var selected by remember { mutableStateOf(providers.firstOrNull()) }
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.order_book_courier)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.order_courier_provider), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                providers.forEach { p ->
                    Row(Modifier.fillMaxWidth().pressable { selected = p }, verticalAlignment = Alignment.CenterVertically) {
                        RadioButton(selected = selected?.id == p.id, onClick = { selected = p })
                        Text(p.name, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                    }
                }
                OutlinedTextField(note, { note = it }, label = { Text(stringResource(R.string.order_payment_note)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && selected != null, onClick = {
                val p = selected ?: return@TextButton
                busy = true; error = null
                scope.launch {
                    runCatching { onConfirm(p.id, note) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

@Composable
private fun HandoverDialog(
    onDismiss: () -> Unit,
    onConfirm: suspend (reference: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    var reference by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.order_handover)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(reference, { reference = it }, label = { Text(stringResource(R.string.order_handover_ref)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy, onClick = {
                busy = true; error = null
                scope.launch {
                    runCatching { onConfirm(reference) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

@Composable
private fun CustomerPaymentDialog(
    defaultAmount: String,
    accounts: List<SimpleAccount>,
    methods: List<Choice>,
    onDismiss: () -> Unit,
    onConfirm: suspend (CustomerPaymentRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    var amount by remember { mutableStateOf(defaultAmount) }
    var accountId by remember { mutableStateOf(accounts.firstOrNull()?.id) }
    var method by remember { mutableStateOf(methods.firstOrNull()?.key ?: "cash") }
    var reference by remember { mutableStateOf("") }
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.customer_receive_payment)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(amount, { amount = it }, label = { Text(stringResource(R.string.order_payment_amount)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                Text(stringResource(R.string.customer_payment_account), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    accounts.forEach { acc -> FilterChipPill(acc.name, selected = accountId == acc.id) { accountId = acc.id } }
                }
                Text(stringResource(R.string.order_payment_method), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    methods.forEach { m -> FilterChipPill(m.label, selected = method == m.key) { method = m.key } }
                }
                OutlinedTextField(reference, { reference = it }, label = { Text(stringResource(R.string.customer_payment_ref)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(note, { note = it }, label = { Text(stringResource(R.string.order_payment_note)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && amount.isNotBlank() && accountId != null, onClick = {
                val acc = accountId ?: return@TextButton
                busy = true; error = null
                scope.launch {
                    runCatching {
                        onConfirm(
                            CustomerPaymentRequest(
                                amount = amount.trim(),
                                accountId = acc,
                                method = method,
                                reference = reference.trim().ifBlank { null },
                                note = note.trim().ifBlank { null },
                            ),
                        )
                    }.onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

@Composable
private fun FlatCard(content: @Composable () -> Unit) {
    SoftSurface(modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            content()
        }
    }
}

@Composable
private fun MoneyLine(label: String, value: String, bold: Boolean = false, alert: Boolean = false) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        Text(
            value,
            style = if (bold) MaterialTheme.typography.titleMedium else MaterialTheme.typography.bodyMedium,
            fontWeight = if (bold) FontWeight.Bold else FontWeight.Normal,
            color = if (alert) Ims.Red else Ims.Ink,
        )
    }
}

@Composable
private fun FilterChipPill(text: String, selected: Boolean, onClick: () -> Unit) = SoftChip(text, selected, onClick)

@Composable
private fun StagePickerDialog(
    options: List<OrderStageOption>,
    onDismiss: () -> Unit,
    onConfirm: suspend (stage: String, reason: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    var selected by remember { mutableStateOf(options.firstOrNull()) }
    var reason by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.order_change_stage)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                options.forEach { opt ->
                    Row(
                        Modifier.fillMaxWidth().pressable { selected = opt },
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        RadioButton(selected = selected?.key == opt.key, onClick = { selected = opt })
                        Text(opt.label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                    }
                }
                if (selected?.reasonRequired == true) {
                    OutlinedTextField(
                        value = reason,
                        onValueChange = { reason = it },
                        label = { Text(stringResource(R.string.order_stage_reason)) },
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(
                enabled = !busy && selected != null,
                onClick = {
                    val chosen = selected ?: return@TextButton
                    busy = true; error = null
                    scope.launch {
                        runCatching { onConfirm(chosen.key, if (chosen.reasonRequired) reason else null) }
                            .onFailure { e ->
                                if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e
                            }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = {
            TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) }
        },
    )
}

@Composable
private fun OrderPaymentDialog(
    defaultAmount: String,
    methods: List<Choice>,
    onDismiss: () -> Unit,
    onConfirm: suspend (amount: String, method: String, note: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    var amount by remember { mutableStateOf(defaultAmount) }
    var method by remember { mutableStateOf(methods.firstOrNull()?.key ?: "cash") }
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.order_add_payment)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                OutlinedTextField(
                    value = amount,
                    onValueChange = { amount = it },
                    label = { Text(stringResource(R.string.order_payment_amount)) },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth(),
                )
                Text(stringResource(R.string.order_payment_method), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    methods.forEach { m ->
                        FilterChipPill(m.label, selected = method == m.key) { method = m.key }
                    }
                }
                OutlinedTextField(
                    value = note,
                    onValueChange = { note = it },
                    label = { Text(stringResource(R.string.order_payment_note)) },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth(),
                )
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(
                enabled = !busy && amount.isNotBlank(),
                onClick = {
                    busy = true; error = null
                    scope.launch {
                        runCatching { onConfirm(amount, method, note) }
                            .onFailure { e ->
                                if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e
                            }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = {
            TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) }
        },
    )
}

/** "Storefront · shop.com · 1 Dec – 24 Dec" over a list Warehouse → Selling opened narrowed. */
@Composable
private fun NarrowedPill(n: com.zamzamint.ims.data.OrderNarrowed, onClear: (() -> Unit)?) {
    val from = n.from?.let { runCatching { com.zamzamint.ims.platform.time.LocalDate.parse(it) }.getOrNull() }
    val to = n.to?.let { runCatching { com.zamzamint.ims.platform.time.LocalDate.parse(it) }.getOrNull() }
    val days = if (from != null && to != null) com.zamzamint.ims.platform.rangeText(from, to) else null
    val text = listOfNotNull(n.sourceLabel, n.site, days).joinToString(" · ")
    if (text.isBlank()) return
    Row(
        Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Row(
            Modifier
                .clip(CircleShape)
                .background(Pastel.Lime.bg)
                .then(if (onClear != null) Modifier.pressable(onClear) else Modifier)
                .padding(start = 14.dp, end = if (onClear != null) 8.dp else 14.dp, top = 7.dp, bottom = 7.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Text(text, color = Pastel.Lime.fg, fontWeight = FontWeight.Bold, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
            if (onClear != null) {
                Spacer(Modifier.width(6.dp))
                Icon(CeoIcons.Close.ceoSized(16.dp), contentDescription = stringResource(R.string.orders_filter_clear), tint = Pastel.Lime.fg, modifier = Modifier.size(16.dp))
            }
        }
    }
}
