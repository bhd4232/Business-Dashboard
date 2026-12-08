package com.zamzamint.ims.ui.pages

import android.content.Intent
import android.net.Uri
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
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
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
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.CustomerDetail
import com.zamzamint.ims.data.CustomerRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.OrderDetail
import com.zamzamint.ims.data.OrderList
import com.zamzamint.ims.data.OrderRow
import com.zamzamint.ims.data.OrderStageOption
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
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
    onOpenOrder: (OrderRow) -> Unit,
) {
    var status by remember { mutableStateOf("all") }
    var query by remember { mutableStateOf("") }
    var appliedQuery by remember { mutableStateOf("") }

    PageFrame(stringResource(R.string.orders_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            // Quick switch between Orders & Customers
            Row(
                Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                FilterChipPill(stringResource(R.string.orders_title), selected = true) {}
                FilterChipPill(stringResource(R.string.customers_title), selected = false, onClick = onCustomers)
            }

            // Search box
            OutlinedTextField(
                value = query,
                onValueChange = { query = it; appliedQuery = it },
                placeholder = { Text(stringResource(R.string.orders_search_hint)) },
                leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
                singleLine = true,
                shape = RoundedCornerShape(16.dp),
                colors = OutlinedTextFieldDefaults.colors(
                    focusedBorderColor = Ims.Ink,
                    unfocusedBorderColor = Ims.Outline,
                    focusedContainerColor = Ims.Surface,
                    unfocusedContainerColor = Ims.Surface,
                ),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp),
            )

            Loadable(
                load = { load(status, appliedQuery) },
                onSignedOut = onSignedOut,
                reloadKey = "$status|$appliedQuery",
            ) { data ->
                Column(Modifier.fillMaxSize()) {
                    // Status filter chips
                    Row(
                        Modifier
                            .fillMaxWidth()
                            .horizontalScroll(rememberScrollState())
                            .padding(horizontal = 16.dp, vertical = 4.dp),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        FilterChipPill(stringResource(R.string.order_status_all, data.counts.all), status == "all") { status = "all" }
                        FilterChipPill(stringResource(R.string.order_status_confirmed, data.counts.confirmed), status == "confirmed") { status = "confirmed" }
                        FilterChipPill(stringResource(R.string.order_status_processing, data.counts.processing), status == "processing") { status = "processing" }
                        FilterChipPill(stringResource(R.string.order_status_shipping, data.counts.shipping), status == "shipping") { status = "shipping" }
                        FilterChipPill(stringResource(R.string.order_status_completed, data.counts.completed), status == "completed") { status = "completed" }
                    }

                    if (data.items.isEmpty()) {
                        Box(Modifier.fillMaxSize().padding(32.dp), contentAlignment = Alignment.Center) {
                            Text(stringResource(R.string.empty_list), style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
                        }
                    } else {
                        LazyColumn(
                            Modifier.fillMaxSize().padding(horizontal = 16.dp),
                            verticalArrangement = Arrangement.spacedBy(10.dp),
                        ) {
                            item { Spacer(Modifier.height(4.dp)) }
                            items(data.items, key = { "${it.companyId}-${it.id}" }) { row ->
                                OrderListCard(row) { onOpenOrder(row) }
                            }
                            item { Spacer(Modifier.height(16.dp)) }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun OrderListCard(row: OrderRow, onClick: () -> Unit) {
    Surface(
        shape = RoundedCornerShape(16.dp),
        color = Ims.Surface,
        border = BorderStroke(1.dp, Ims.Outline),
        modifier = Modifier.fillMaxWidth().pressable(onClick),
    ) {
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
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var liveDetail by remember { mutableStateOf<OrderDetail?>(null) }
    var showStageDialog by remember { mutableStateOf(false) }
    var showPaymentDialog by remember { mutableStateOf(false) }
    val context = LocalContext.current

    PageFrame(liveDetail?.orderNumber ?: stringResource(R.string.orders_title), session, onBack) {
        Loadable(load = { load().also { liveDetail = it } }, onSignedOut = onSignedOut, reloadKey = reload) { fetched ->
            val order = liveDetail ?: fetched
            val due = order.dueAmount.toDoubleOrNull() ?: 0.0

            Column(
                Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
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
                            TextButton(onClick = {
                                context.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$phone")))
                            }) {
                                Icon(Icons.Rounded.Call, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(18.dp))
                                Spacer(Modifier.width(4.dp))
                                Text(stringResource(R.string.order_call_customer), color = Ims.Ink)
                            }
                        }
                    }
                }

                // Courier card (if booked)
                order.courier?.let { c ->
                    FlatCard {
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Icon(Icons.Rounded.LocalShipping, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
                            Text(stringResource(R.string.order_courier_section), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                        }
                        Text(
                            listOfNotNull(c.provider, c.trackingCode, c.status.ifBlank { null }).joinToString(" · "),
                            style = MaterialTheme.typography.bodyMedium,
                            color = Ims.Ink,
                        )
                    }
                }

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

                // Actions
                if (order.canUpdate) {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        if (order.allowedStages.isNotEmpty()) {
                            InkButton(stringResource(R.string.order_change_stage), { showStageDialog = true }, Modifier.weight(1f))
                        }
                        if (due > 0.0) {
                            InkButton(stringResource(R.string.order_add_payment), { showPaymentDialog = true }, Modifier.weight(1f))
                        }
                    }
                }

                Spacer(Modifier.height(16.dp))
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
            OutlinedTextField(
                value = query,
                onValueChange = { query = it },
                placeholder = { Text(stringResource(R.string.search_hint)) },
                leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
                singleLine = true,
                shape = RoundedCornerShape(16.dp),
                colors = OutlinedTextFieldDefaults.colors(
                    focusedBorderColor = Ims.Ink,
                    unfocusedBorderColor = Ims.Outline,
                    focusedContainerColor = Ims.Surface,
                    unfocusedContainerColor = Ims.Surface,
                ),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp),
            )

            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = query) { items ->
                if (items.isEmpty()) {
                    Box(Modifier.fillMaxSize().padding(32.dp), contentAlignment = Alignment.Center) {
                        Text(stringResource(R.string.empty_list), style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
                    }
                } else {
                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        item { Spacer(Modifier.height(4.dp)) }
                        items(items, key = { "${it.companyId}-${it.id}" }) { row ->
                            Surface(
                                shape = RoundedCornerShape(16.dp),
                                color = Ims.Surface,
                                border = BorderStroke(1.dp, Ims.Outline),
                                modifier = Modifier.fillMaxWidth().pressable { onOpenCustomer(row) },
                            ) {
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
                        item { Spacer(Modifier.height(16.dp)) }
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
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenOrder: (companyId: Long, orderId: Long) -> Unit,
) {
    val context = LocalContext.current
    PageFrame(stringResource(R.string.customers_title), session, onBack) {
        Loadable(load = load, onSignedOut = onSignedOut) { c ->
            Column(
                Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                FlatCard {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(c.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
                            c.phone?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted) }
                            c.address?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted) }
                        }
                        c.phone?.takeIf { it.isNotBlank() }?.let { phone ->
                            TextButton(onClick = {
                                context.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$phone")))
                            }) {
                                Icon(Icons.Rounded.Call, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(18.dp))
                                Spacer(Modifier.width(4.dp))
                                Text(stringResource(R.string.order_call_customer), color = Ims.Ink)
                            }
                        }
                    }
                }

                FlatCard {
                    MoneyLine(stringResource(R.string.customer_purchased), Money.full(c.totalPurchased, c.currency))
                    MoneyLine(stringResource(R.string.order_paid_label), Money.full(c.totalPaid, c.currency))
                    val due = c.dueAmount.toDoubleOrNull() ?: 0.0
                    MoneyLine(stringResource(R.string.order_due_label), Money.full(c.dueAmount, c.currency), bold = due > 0.0, alert = due > 0.0)
                }

                if (c.recentOrders.isNotEmpty()) {
                    Text(stringResource(R.string.customer_recent_orders), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                    c.recentOrders.forEach { o ->
                        Surface(
                            shape = RoundedCornerShape(14.dp),
                            color = Ims.Surface,
                            border = BorderStroke(1.dp, Ims.Outline),
                            modifier = Modifier.fillMaxWidth().pressable { onOpenOrder(c.companyId, o.id) },
                        ) {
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
                Spacer(Modifier.height(16.dp))
            }
        }
    }
}

@Composable
private fun FlatCard(content: @Composable () -> Unit) {
    Surface(
        shape = RoundedCornerShape(16.dp),
        color = Ims.Surface,
        border = BorderStroke(1.dp, Ims.Outline),
        modifier = Modifier.fillMaxWidth(),
    ) {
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
private fun FilterChipPill(text: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        Modifier
            .clip(RoundedCornerShape(50))
            .background(if (selected) Ims.Lime else Ims.SurfaceDim)
            .pressable(onClick)
            .padding(horizontal = 14.dp, vertical = 7.dp),
    ) {
        Text(text, style = MaterialTheme.typography.labelMedium, color = Ims.Ink)
    }
}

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
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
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
