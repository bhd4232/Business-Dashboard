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
import androidx.compose.material.icons.rounded.*
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.BentoStat
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.RadioButtonUnchecked
import androidx.compose.material.icons.rounded.Search
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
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
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AdjustStockRequest
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.PurchaseDetail
import com.zamzamint.ims.data.PurchaseRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.StockList
import com.zamzamint.ims.data.StockRow
import com.zamzamint.ims.data.SupplierRow
import com.zamzamint.ims.data.TransferStockRequest
import com.zamzamint.ims.data.WarehouseOption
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

/*
 * ERP Inventory, Purchases & Suppliers screens (docs/mobile-app/STOCK-API-PLAN.md).
 */

@Composable
fun InventoryScreen(
    session: Session,
    load: suspend (warehouseId: Long?, lowOnly: Boolean, q: String, categoryId: Long?) -> StockList,
    onAdjust: suspend (companyId: Long, body: AdjustStockRequest) -> String?,
    onTransfer: suspend (companyId: Long, body: TransferStockRequest) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onPurchases: () -> Unit,
    onSuppliers: () -> Unit,
    // Opened from the CEO Warehouse (owner 2026-12-13): the company is already chosen there, so the
    // page shows only that company and no Purchases / Suppliers switch on top.
    fromWarehouse: Boolean = false,
    /** Tapping a product opens its detail page (owner 2026-12-13: stock rows went nowhere). Null = not tappable. */
    onOpenProduct: ((StockRow) -> Unit)? = null,
) {
    var warehouseId by remember { mutableStateOf<Long?>(null) }
    var lowOnly by remember { mutableStateOf(false) }
    var query by remember { mutableStateOf("") }
    var categoryId by remember { mutableStateOf<Long?>(null) }
    var reload by remember { mutableIntStateOf(0) }
    var adjustTarget by remember { mutableStateOf<StockRow?>(null) }
    var transferTarget by remember { mutableStateOf<StockRow?>(null) }
    var latestData by remember { mutableStateOf<StockList?>(null) }
    var pickWarehouse by remember { mutableStateOf(false) }

    PageFrame(stringResource(R.string.inventory_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            if (!fromWarehouse) {
                // Quick navigation strip
                Row(
                    Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 4.dp),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    InvChip(stringResource(R.string.inventory_title), selected = true) {}
                    if (session.user.hasPermission("purchasing.view")) {
                        InvChip(stringResource(R.string.purchases_title), selected = false, onClick = onPurchases)
                        InvChip(stringResource(R.string.suppliers_title), selected = false, onClick = onSuppliers)
                    }
                }
            }

            SoftSearchField(query, { query = it }, stringResource(R.string.order_search_product))

            // Categories under the search bar (owner 2026-12-13); the list keeps the last loaded ones while it reloads.
            val categories = latestData?.categories.orEmpty()
            if (categories.isNotEmpty()) {
                Row(
                    Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 4.dp),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    InvChip(stringResource(R.string.stock_all_categories), selected = categoryId == null) { categoryId = null }
                    categories.forEach { c ->
                        InvChip("${c.name} · ${c.count}", selected = categoryId == c.id) { categoryId = if (categoryId == c.id) null else c.id }
                    }
                }
            }

            Loadable(
                load = { load(warehouseId, lowOnly, query, categoryId).also { latestData = it } },
                onSignedOut = onSignedOut,
                reloadKey = "${warehouseId ?: 0}|$lowOnly|$query|${categoryId ?: 0}|$reload",
            ) { data ->
                Column(Modifier.fillMaxSize()) {
                    run {
                        LazyColumn(
                            Modifier.fillMaxSize().padding(horizontal = 16.dp),
                            verticalArrangement = Arrangement.spacedBy(12.dp),
                        ) {
                            item {
                                val pickedWarehouse = data.warehouses.firstOrNull { it.id == warehouseId }
                                // Low stock and godowns sit inside the one card (owner 2026-12-13).
                                BentoSummary(
                                    value = data.inStockCount.toString(),
                                    label = stringResource(R.string.stat_in_stock),
                                    icon = Icons.Rounded.Warehouse,
                                    modifier = Modifier.padding(top = 4.dp),
                                    statsInside = true,
                                    stats = listOf(
                                        BentoStat(
                                            data.lowStockCount.toString(),
                                            stringResource(if (lowOnly) R.string.stock_low_showing else R.string.stat_low_stock),
                                            if (lowOnly) Icons.Rounded.FilterAlt else Icons.Rounded.WarningAmber,
                                            Pastel.Rose,
                                        ) { lowOnly = !lowOnly },
                                        BentoStat(
                                            if (pickedWarehouse != null) "1" else data.warehouses.size.toString(),
                                            pickedWarehouse?.name ?: stringResource(R.string.stat_warehouses),
                                            Icons.Rounded.Store,
                                            Pastel.Sky,
                                            onClick = if (data.warehouses.size > 1 || pickedWarehouse != null) { { pickWarehouse = true } } else null,
                                        ),
                                    ),
                                )
                            }
                            if (data.items.isEmpty()) item { SoftEmpty() }
                            items(data.items, key = { "${it.companyId}-${it.id}" }) { row ->
                                val companyWarehouses = data.warehouses.filter { it.companyId == row.companyId }
                                StockCard(
                                    row = row,
                                    canTransfer = row.canUpdate && companyWarehouses.size >= 2,
                                    onAdjust = { adjustTarget = row },
                                    onTransfer = { transferTarget = row },
                                    onOpen = onOpenProduct?.let { open -> { open(row) } },
                                )
                            }
                            item { Spacer(Modifier.height(pageBottom())) }
                        }
                    }
                }
            }
        }
    }

    if (pickWarehouse) {
        val warehouses = latestData?.warehouses.orEmpty()
        AlertDialog(
            onDismissRequest = { pickWarehouse = false },
            title = { Text(stringResource(R.string.stat_warehouses)) },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    WarehousePickRow(stringResource(R.string.stock_all_warehouses), warehouseId == null) { warehouseId = null; pickWarehouse = false }
                    warehouses.forEach { w ->
                        WarehousePickRow(w.name, warehouseId == w.id) { warehouseId = w.id; pickWarehouse = false }
                    }
                }
            },
            confirmButton = { TextButton(onClick = { pickWarehouse = false }) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }

    adjustTarget?.let { target ->
        val data = latestData
        val warehouses = data?.warehouses?.filter { it.companyId == target.companyId }.orEmpty()
        AdjustStockDialog(
            product = target,
            warehouses = warehouses,
            damageSources = data?.damageSources.orEmpty(),
            onDismiss = { adjustTarget = null },
            onConfirm = { body ->
                onAdjust(target.companyId, body)
                adjustTarget = null
                reload++
            },
            onSignedOut = onSignedOut,
        )
    }

    transferTarget?.let { target ->
        val warehouses = latestData?.warehouses?.filter { it.companyId == target.companyId }.orEmpty()
        TransferStockDialog(
            product = target,
            warehouses = warehouses,
            onDismiss = { transferTarget = null },
            onConfirm = { body ->
                onTransfer(target.companyId, body)
                transferTarget = null
                reload++
            },
            onSignedOut = onSignedOut,
        )
    }
}

@Composable
private fun WarehousePickRow(name: String, selected: Boolean, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).pressable(onClick).padding(vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        RadioButton(selected = selected, onClick = onClick)
        Spacer(Modifier.width(6.dp))
        Text(name, style = MaterialTheme.typography.titleSmall, color = Ims.Ink, fontWeight = if (selected) FontWeight.Bold else FontWeight.Normal)
    }
}

@Composable
private fun StockCard(row: StockRow, canTransfer: Boolean, onAdjust: () -> Unit, onTransfer: () -> Unit, onOpen: (() -> Unit)? = null) {
    SoftSurface(modifier = Modifier.fillMaxWidth().then(if (onOpen != null) Modifier.pressable(onOpen) else Modifier)) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            // The name may take two lines; the stock pill stays at the top right with a gap, so it never covers the name.
            Row(verticalAlignment = Alignment.Top) {
                Column(Modifier.weight(1f)) {
                    Text(row.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis, lineHeight = 20.sp)
                    Text(
                        listOfNotNull(row.sku, Money.full(row.price, row.currency), stringResource(R.string.stock_reorder_at, row.reorderLevel)).joinToString(" · "),
                        style = MaterialTheme.typography.bodySmall,
                        color = Ims.TextMuted,
                    )
                }
                Spacer(Modifier.width(10.dp))
                StatusPill(
                    stringResource(R.string.order_stock_left, row.stock),
                    if (row.isLowStock) PillTone.Red else PillTone.Lime,
                )
                if (onOpen != null) {
                    Spacer(Modifier.width(6.dp))
                    androidx.compose.material3.Icon(androidx.compose.material.icons.Icons.Rounded.ChevronRight, contentDescription = stringResource(R.string.stock_open_product), tint = Ims.TextMuted)
                }
            }
            if (row.canUpdate || onOpen != null) {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (onOpen != null) TintPillButton(stringResource(R.string.stock_open_product), onOpen, tone = Pastel.Lime)
                    if (row.canUpdate) TintPillButton(stringResource(R.string.stock_adjust_btn), onAdjust, tone = Pastel.Sky)
                    if (row.canUpdate && canTransfer) {
                        TintPillButton(stringResource(R.string.stock_transfer_btn), onTransfer, tone = Pastel.Sky)
                    }
                }
            }
        }
    }
}

@Composable
fun PurchasesScreen(
    session: Session,
    load: suspend (inTransitOnly: Boolean, q: String) -> List<PurchaseRow>,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onSuppliers: () -> Unit,
    onOpenPurchase: (PurchaseRow) -> Unit,
) {
    var inTransitOnly by remember { mutableStateOf(true) }
    var query by remember { mutableStateOf("") }

    PageFrame(stringResource(R.string.purchases_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Row(
                Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                InvChip(stringResource(R.string.purchases_in_transit), selected = inTransitOnly) { inTransitOnly = true }
                InvChip(stringResource(R.string.purchases_all), selected = !inTransitOnly) { inTransitOnly = false }
                Spacer(Modifier.weight(1f))
                InvChip(stringResource(R.string.suppliers_title), selected = false, onClick = onSuppliers)
            }

            SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))

            Loadable(load = { load(inTransitOnly, query) }, onSignedOut = onSignedOut, reloadKey = "$inTransitOnly|$query") { items ->
                run {
                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        item {
                            BentoSummary(
                                value = items.size.toString(),
                                label = stringResource(R.string.purchases_title),
                                icon = Icons.Rounded.ShoppingCart,
                                modifier = Modifier.padding(top = 4.dp),
                                stats = listOf(
                                    BentoStat(items.count { it.inTransit }.toString(), stringResource(R.string.stat_in_transit), Icons.Rounded.LocalShipping, Pastel.Sky),
                                    BentoStat(items.count { (it.dueAmount.toDoubleOrNull() ?: 0.0) > 0.0 }.toString(), stringResource(R.string.stat_with_due), Icons.Rounded.Payments, Pastel.Rose),
                                ),
                            )
                        }
                        if (items.isEmpty()) item { SoftEmpty() }
                        items(items, key = { "${it.companyId}-${it.id}" }) { row ->
                            SoftSurface(modifier = Modifier.fillMaxWidth().pressable { onOpenPurchase(row) }) {
                                Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Text(row.purchaseNumber, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                        StatusPill(
                                            row.statusLabel.ifBlank { row.status },
                                            when {
                                                row.status == "received" -> PillTone.Lime
                                                row.status == "cancelled" -> PillTone.Red
                                                row.inTransit -> PillTone.Amber
                                                else -> PillTone.Neutral
                                            },
                                        )
                                    }
                                    Text(row.supplierName, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                        Text(
                                            listOfNotNull(row.purchaseDate, stringResource(R.string.order_items_count, row.itemsCount)).joinToString(" · "),
                                            style = MaterialTheme.typography.bodySmall,
                                            color = Ims.TextMuted,
                                        )
                                        Text(Money.full(row.totalAmount, row.currency), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink)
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

@Composable
fun PurchaseDetailScreen(
    session: Session,
    load: suspend () -> PurchaseDetail,
    onAdvance: suspend (status: String, note: String?) -> PurchaseDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var live by remember { mutableStateOf<PurchaseDetail?>(null) }
    var showAdvance by remember { mutableStateOf(false) }

    PageFrame(live?.purchaseNumber ?: stringResource(R.string.purchases_title), session, onBack) {
        Loadable(load = { load().also { live = it } }, onSignedOut = onSignedOut, reloadKey = reload) { fetched ->
            val p = live ?: fetched
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                InvCard {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(p.purchaseNumber, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
                            Text(listOfNotNull(p.supplierName, p.purchaseDate, p.warehouseName).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                        }
                        StatusPill(p.statusLabel, if (p.status == "received") PillTone.Lime else PillTone.Amber)
                    }
                    HorizontalDivider(color = Ims.Outline)
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Text(stringResource(R.string.order_total_label), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                        Text(Money.full(p.totalAmount, p.currency), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                    }
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Text(stringResource(R.string.order_due_label), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                        Text(Money.full(p.dueAmount, p.currency), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                    }
                }

                // 8-step import flow
                InvCard {
                    Text(stringResource(R.string.purchase_flow_title), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                    p.flow.forEach { step ->
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Icon(
                                if (step.done) Icons.Rounded.CheckCircle else Icons.Rounded.RadioButtonUnchecked,
                                contentDescription = null,
                                tint = if (step.done) Ims.Ink else Ims.TextMuted,
                                modifier = Modifier.size(18.dp),
                            )
                            Text(
                                step.label,
                                style = MaterialTheme.typography.bodyMedium,
                                fontWeight = if (step.key == p.status) FontWeight.Bold else FontWeight.Normal,
                                color = if (step.done) Ims.Ink else Ims.TextMuted,
                            )
                        }
                    }
                }

                // Items
                if (p.items.isNotEmpty()) {
                    InvCard {
                        Text(stringResource(R.string.order_items_section), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                        p.items.forEachIndexed { idx, item ->
                            if (idx > 0) HorizontalDivider(color = Ims.Outline)
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text(item.name, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, modifier = Modifier.weight(1f))
                                Text("${item.quantity} × ${Money.full(item.unitCost, p.currency)}", style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                            }
                        }
                    }
                }

                // Shipments
                if (p.shipments.isNotEmpty()) {
                    InvCard {
                        Text(stringResource(R.string.purchase_shipments_title), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                        p.shipments.forEach { s ->
                            Text(
                                listOfNotNull(s.trackingNumber, s.carrier, s.status, s.estimatedArrival).joinToString(" · "),
                                style = MaterialTheme.typography.bodyMedium,
                                color = Ims.Ink,
                            )
                        }
                    }
                }

                if (p.canUpdate && p.allowedTransitions.isNotEmpty()) {
                    LimeActionButton(stringResource(R.string.purchase_advance_btn), { showAdvance = true }, Modifier.fillMaxWidth())
                }
                Spacer(Modifier.height(16.dp))
            }

            if (showAdvance) {
                AdvancePurchaseDialog(
                    options = p.allowedTransitions,
                    onDismiss = { showAdvance = false },
                    onConfirm = { status, note ->
                        live = onAdvance(status, note)
                        showAdvance = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }
        }
    }
}

@Composable
fun SuppliersScreen(
    session: Session,
    load: suspend (q: String) -> List<SupplierRow>,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var query by remember { mutableStateOf("") }
    val context = LocalContext.current

    PageFrame(stringResource(R.string.suppliers_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))

            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = query) { items ->
                run {
                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        item {
                            BentoSummary(
                                value = items.size.toString(),
                                label = stringResource(R.string.suppliers_title),
                                icon = Icons.Rounded.Handshake,
                                modifier = Modifier.padding(top = 4.dp),
                                stats = listOf(
                                    BentoStat(items.count { (it.balance.toDoubleOrNull() ?: 0.0) != 0.0 }.toString(), stringResource(R.string.stat_with_balance), Icons.Rounded.Payments, Pastel.Amber),
                                    BentoStat(items.count { !it.phone.isNullOrBlank() }.toString(), stringResource(R.string.stat_with_phone), Icons.Rounded.Call, Pastel.Mint),
                                ),
                            )
                        }
                        if (items.isEmpty()) item { SoftEmpty() }
                        items(items, key = { "${it.companyId}-${it.id}" }) { row ->
                            SoftSurface(modifier = Modifier.fillMaxWidth()) {
                                Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                                    Column(Modifier.weight(1f)) {
                                        Text(row.name, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                                        Text(
                                            listOfNotNull(row.companyLabel, row.phone).joinToString(" · "),
                                            style = MaterialTheme.typography.bodySmall,
                                            color = Ims.TextMuted,
                                        )
                                        val bal = row.balance.toDoubleOrNull() ?: 0.0
                                        if (bal > 0.0) {
                                            Text(
                                                "${stringResource(R.string.supplier_payable)}: ${Money.full(row.balance, row.currency)}",
                                                style = MaterialTheme.typography.labelSmall,
                                                color = Ims.Red,
                                            )
                                        }
                                    }
                                    row.phone?.takeIf { it.isNotBlank() }?.let { phone ->
                                        RoundIconAction(Icons.Rounded.Call, null, {
                                            context.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$phone")))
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

@Composable
private fun InvCard(content: @Composable () -> Unit) {
    SoftSurface(modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { content() }
    }
}

@Composable
private fun InvChip(text: String, selected: Boolean, onClick: () -> Unit) = SoftChip(text, selected, onClick)

@Composable
private fun AdjustStockDialog(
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
        title = { Text("${stringResource(R.string.stock_adjust_btn)} — ${product.name}") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    InvChip(stringResource(R.string.stock_type_damage), type == "damage") { type = "damage" }
                    InvChip(stringResource(R.string.stock_type_adjustment), type == "adjustment") { type = "adjustment" }
                }
                if (warehouses.size > 1) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        warehouses.forEach { w -> InvChip(w.name, warehouseId == w.id) { warehouseId = w.id } }
                    }
                }
                if (type == "damage" && damageSources.isNotEmpty()) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        damageSources.forEach { s -> InvChip(s.label, damageSource == s.key) { damageSource = s.key } }
                    }
                }
                OutlinedTextField(qty, { qty = it }, label = { Text(stringResource(R.string.stock_qty_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(reason, { reason = it }, label = { Text(stringResource(R.string.stock_reason_label)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && reason.isNotBlank() && (qty.toIntOrNull() ?: 0) != 0, onClick = {
                val n = qty.toIntOrNull() ?: return@TextButton
                busy = true; error = null
                scope.launch {
                    runCatching {
                        onConfirm(
                            AdjustStockRequest(
                                productId = product.id,
                                warehouseId = warehouseId,
                                type = type,
                                quantity = n,
                                damageSource = if (type == "damage") damageSource else null,
                                reason = reason.trim(),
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
private fun TransferStockDialog(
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
        title = { Text("${stringResource(R.string.stock_transfer_btn)} — ${product.name}") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.stock_from_warehouse), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    warehouses.forEach { w -> InvChip(w.name, fromId == w.id) { fromId = w.id } }
                }
                Text(stringResource(R.string.stock_to_warehouse), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    warehouses.forEach { w -> InvChip(w.name, toId == w.id) { toId = w.id } }
                }
                OutlinedTextField(qty, { qty = it }, label = { Text(stringResource(R.string.stock_qty_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(note, { note = it }, label = { Text(stringResource(R.string.order_payment_note)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && fromId != null && toId != null && (qty.toIntOrNull() ?: 0) > 0, onClick = {
                val f = fromId ?: return@TextButton
                val t = toId ?: return@TextButton
                val n = qty.toIntOrNull() ?: return@TextButton
                busy = true; error = null
                scope.launch {
                    runCatching { onConfirm(TransferStockRequest(product.id, f, t, n, note.trim().ifBlank { null })) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

@Composable
private fun AdvancePurchaseDialog(
    options: List<Choice>,
    onDismiss: () -> Unit,
    onConfirm: suspend (status: String, note: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    var selected by remember { mutableStateOf(options.firstOrNull()) }
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.purchase_advance_btn)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                options.forEach { opt ->
                    Row(Modifier.fillMaxWidth().pressable { selected = opt }, verticalAlignment = Alignment.CenterVertically) {
                        RadioButton(selected = selected?.key == opt.key, onClick = { selected = opt })
                        Text(opt.label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                    }
                }
                OutlinedTextField(note, { note = it }, label = { Text(stringResource(R.string.order_payment_note)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && selected != null, onClick = {
                val chosen = selected ?: return@TextButton
                busy = true; error = null
                scope.launch {
                    runCatching { onConfirm(chosen.key, note) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}
