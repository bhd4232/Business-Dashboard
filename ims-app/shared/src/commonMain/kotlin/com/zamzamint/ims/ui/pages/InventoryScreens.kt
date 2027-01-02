package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.ui.draw.shadow
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.ui.graphics.Color
import androidx.compose.runtime.SideEffect
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.contentDescription
import com.zamzamint.ims.ui.components.ceoSized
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
import androidx.compose.foundation.clickable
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
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AdjustStockRequest
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.PurchaseDetail
import com.zamzamint.ims.data.PurchaseFlowStep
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
import com.zamzamint.ims.ui.desktop.WhSplit
import com.zamzamint.ims.ui.desktop.whGridItems
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.whRowColumns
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
                        val columns = desktopColumns(minCell = 360.dp)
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
                                    icon = CeoIcons.Warehouse,
                                    modifier = Modifier.padding(top = 4.dp),
                                    statsInside = true,
                                    stats = listOf(
                                        BentoStat(
                                            data.lowStockCount.toString(),
                                            stringResource(if (lowOnly) R.string.stock_low_showing else R.string.stat_low_stock),
                                            if (lowOnly) CeoIcons.FilterAlt else CeoIcons.WarningAmber,
                                            Pastel.Rose,
                                        ) { lowOnly = !lowOnly },
                                        BentoStat(
                                            if (pickedWarehouse != null) "1" else data.warehouses.size.toString(),
                                            pickedWarehouse?.name ?: stringResource(R.string.stat_warehouses),
                                            CeoIcons.Store,
                                            Pastel.Sky,
                                            onClick = if (data.warehouses.size > 1 || pickedWarehouse != null) { { pickWarehouse = true } } else null,
                                        ),
                                    ),
                                )
                            }
                            if (data.items.isEmpty()) item { SoftEmpty() }
                            // Desktop: the stock cards in a grid (DESKTOP-WEB-PLAN.md §4).
                            whGridItems(data.items, columns, key = { "${it.companyId}-${it.id}" }) { row ->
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
                val message = onAdjust(target.companyId, body)
                // A count says what it found and what it booked (the server's sentence).
                if (body.type == "count") com.zamzamint.ims.ui.components.AppToast.show(message)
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

/**
 * One product of the stock list, laid out like the owner's product-card image (2026-12-15):
 * the website's picture on the left (no picture → none, the text takes the room), the name
 * with the stock pill (green "In stock", amber "Low stock"), the website's short text, and at
 * the bottom the price with round buttons for open / adjust / transfer.
 */
/** The picture frame of a stock card: the same for every product. */
private val StockPhotoSize = 96.dp

@Composable
private fun StockCard(row: StockRow, canTransfer: Boolean, onAdjust: () -> Unit, onTransfer: () -> Unit, onOpen: (() -> Unit)? = null) {
    val shape = RoundedCornerShape(26.dp)
    Row(
        Modifier
            .fillMaxWidth()
            .shadow(12.dp, shape, ambientColor = Color(0x22202A18), spotColor = Color(0x1A202A18))
            .clip(shape)
            .background(Color.White)
            .then(if (onOpen != null) Modifier.pressable(onOpen) else Modifier)
            .padding(10.dp)
            .height(IntrinsicSize.Min),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (!row.imageUrl.isNullOrBlank()) {
            var hasPicture by remember(row.imageUrl) { mutableStateOf(true) }
            if (hasPicture) {
                // One fixed frame for every card (owner 2026-12-17): a tall or wide picture is scaled to
                // fit inside it, so no picture makes its card longer than the others.
                Box(
                    Modifier.size(StockPhotoSize).clip(RoundedCornerShape(20.dp)).background(Color(0xFFF4F6F1)),
                    contentAlignment = Alignment.Center,
                ) {
                    com.zamzamint.ims.ui.components.RemoteImage(
                        row.imageUrl, row.name,
                        Modifier.fillMaxSize().padding(6.dp),
                        contentScale = androidx.compose.ui.layout.ContentScale.Fit,
                        side = 336,
                        onMissing = { SideEffect { hasPicture = false } },
                    )
                }
                Spacer(Modifier.width(12.dp))
            }
        }
        Column(Modifier.weight(1f).padding(start = if (row.imageUrl.isNullOrBlank()) 6.dp else 0.dp, top = 4.dp, bottom = 2.dp)) {
            // The name may take two lines; the stock pill stays at the top right with a gap.
            Row(verticalAlignment = Alignment.Top) {
                Text(
                    row.name, fontSize = 17.sp, fontWeight = FontWeight.SemiBold, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis,
                    lineHeight = 21.sp, modifier = Modifier.weight(1f),
                )
                Spacer(Modifier.width(8.dp))
                StockPill(row)
            }
            val sub = row.shortDescription?.takeIf { it.isNotBlank() } ?: row.sku?.takeIf { it.isNotBlank() }
            if (sub != null) {
                Spacer(Modifier.height(4.dp))
                Text(sub, fontSize = 13.sp, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis, lineHeight = 18.sp)
            }
            Spacer(Modifier.weight(1f).heightIn(min = 10.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    // The whole price always shows (owner 2026-12-17): a long one is drawn a little smaller.
                    val price = Money.full(row.price, row.currency)
                    val priceSize = when {
                        price.length <= 7 -> 20.sp
                        price.length <= 9 -> 17.sp
                        else -> 15.sp
                    }
                    Text(price, fontSize = priceSize, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, softWrap = false, overflow = TextOverflow.Ellipsis)
                    Text(stringResource(R.string.stock_reorder_at, row.reorderLevel), fontSize = 11.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                if (row.canUpdate && canTransfer) {
                    RoundAction(CeoIcons.SwapHoriz, stringResource(R.string.stock_transfer_btn), dark = false, onClick = onTransfer)
                    Spacer(Modifier.width(6.dp))
                }
                if (row.canUpdate) {
                    RoundAction(CeoIcons.EditNote, stringResource(R.string.stock_adjust_btn), dark = onOpen == null, onClick = onAdjust)
                }
                if (onOpen != null) {
                    if (row.canUpdate) Spacer(Modifier.width(6.dp))
                    RoundAction(CeoIcons.NorthEast, stringResource(R.string.stock_open_product), dark = true, onClick = onOpen)
                }
            }
        }
    }
}

/** "In stock: 40" in soft green, "Low stock: 10" in soft amber, "Out of stock" in soft red. */
@Composable
private fun StockPill(row: StockRow) {
    val (text, bg, fg) = when {
        row.stock <= 0 -> Triple(stringResource(R.string.stock_out), Color(0xFFFFE9E9), Color(0xFFD64545))
        row.isLowStock -> Triple(stringResource(R.string.stock_low_count, row.stock), Color(0xFFFFF4D6), Color(0xFFC08A00))
        else -> Triple(stringResource(R.string.stock_in_count, row.stock), Color(0xFFE7F7EA), Color(0xFF2E9E4F))
    }
    Text(
        Money.digits(text), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = fg, maxLines = 1,
        modifier = Modifier.clip(CircleShape).background(bg).padding(horizontal = 10.dp, vertical = 5.dp),
    )
}

/** A round button at the bottom of a product card: dark (the main step) or soft. */
@Composable
private fun RoundAction(icon: androidx.compose.ui.graphics.vector.ImageVector, label: String, dark: Boolean, onClick: () -> Unit) {
    Box(
        Modifier.size(42.dp).clip(CircleShape)
            .background(if (dark) Ims.Ink else Color(0xFFF1F3EE))
            .pressable(onClick)
            .semantics { contentDescription = label },
        contentAlignment = Alignment.Center,
    ) {
        androidx.compose.material3.Icon(icon.ceoSized(20.dp), contentDescription = null, tint = if (dark) Ims.Lime else Ims.Ink, modifier = Modifier.size(20.dp))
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
                    val columns = whRowColumns()
                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        item {
                            BentoSummary(
                                value = items.size.toString(),
                                label = stringResource(R.string.purchases_title),
                                icon = CeoIcons.ShoppingCart,
                                modifier = Modifier.padding(top = 4.dp),
                                stats = listOf(
                                    BentoStat(items.count { it.inTransit }.toString(), stringResource(R.string.stat_in_transit), CeoIcons.LocalShipping, Pastel.Sky),
                                    BentoStat(items.count { (it.dueAmount.toDoubleOrNull() ?: 0.0) > 0.0 }.toString(), stringResource(R.string.stat_with_due), CeoIcons.Payments, Pastel.Rose),
                                ),
                            )
                        }
                        if (items.isEmpty()) item { SoftEmpty() }
                        whGridItems(items, columns, key = { "${it.companyId}-${it.id}" }) { row ->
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
    onAdvance: suspend (status: String, note: String?, date: String?, withoutBankCopy: Boolean) -> PurchaseDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    // The day and note of a step already done (owner 2026-12-26).
    onCorrectStep: suspend (step: String, date: String, note: String?) -> PurchaseDetail,
) {
    var reload by remember { mutableIntStateOf(0) }
    var editingStep by remember { mutableStateOf<PurchaseFlowStep?>(null) }
    var live by remember { mutableStateOf<PurchaseDetail?>(null) }
    var showAdvance by remember { mutableStateOf(false) }

    PageFrame(live?.purchaseNumber ?: stringResource(R.string.purchases_title), session, onBack) {
        Loadable(load = { load().also { live = it } }, onSignedOut = onSignedOut, reloadKey = reload) { fetched ->
            val p = live ?: fetched
            // The cards of the page, shared by the phone column and the desktop columns.
            val headCard: @Composable () -> Unit = {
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
            }
            val flowCard: @Composable () -> Unit = {
            InvCard {
                Text(stringResource(R.string.purchase_flow_title), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                p.flow.forEach { step ->
                    Row(
                        Modifier.fillMaxWidth()
                            .then(if (step.canEdit) Modifier.clip(RoundedCornerShape(12.dp)).clickable { editingStep = step } else Modifier)
                            .padding(vertical = 4.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        Icon(
                            if (step.done) CeoIcons.CheckCircle else CeoIcons.RadioButtonUnchecked,
                            contentDescription = null,
                            tint = if (step.done) Ims.Ink else Ims.TextMuted,
                            modifier = Modifier.size(18.dp),
                        )
                        Text(
                            step.label,
                            style = MaterialTheme.typography.bodyMedium,
                            fontWeight = if (step.key == p.status) FontWeight.Bold else FontWeight.Normal,
                            color = if (step.done) Ims.Ink else Ims.TextMuted,
                            modifier = Modifier.weight(1f),
                        )
                        step.date?.let { day ->
                            val shown = runCatching { com.zamzamint.ims.platform.dayText(com.zamzamint.ims.platform.time.LocalDate.parse(day)) }.getOrDefault(day)
                            Text(shown, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                        }
                        if (step.canEdit) {
                            Icon(CeoIcons.Edit, contentDescription = stringResource(R.string.wh_edit_date_btn), tint = Ims.TextMuted, modifier = Modifier.size(16.dp))
                        }
                    }
                }
            }
            }
            val itemsCard: @Composable () -> Unit = {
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
            }
            val shipmentsCard: @Composable () -> Unit = {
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
            }
            if (isDesktop()) {
                // Desktop (DESKTOP-WEB-PLAN.md §4): the steps, items and shipments on the left; the
                // totals and the next-step button in a side column.
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
                ) {
                    WhSplit(
                        main = {
                            flowCard()
                            itemsCard()
                            shipmentsCard()
                        },
                        side = {
                            headCard()
                        if (p.canUpdate && p.allowedTransitions.isNotEmpty()) {
                            LimeActionButton(stringResource(R.string.purchase_advance_btn), { showAdvance = true }, Modifier.fillMaxWidth())
                        }
                        },
                    )
                    Spacer(Modifier.height(16.dp))
                }
            } else
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                headCard()

                // 8-step import flow
                flowCard()

                // Items
                itemsCard()

                // Shipments
                shipmentsCard()

                if (p.canUpdate && p.allowedTransitions.isNotEmpty()) {
                    LimeActionButton(stringResource(R.string.purchase_advance_btn), { showAdvance = true }, Modifier.fillMaxWidth())
                }
                Spacer(Modifier.height(16.dp))
            }

            editingStep?.let { step ->
                StepDateDialog(
                    stepLabel = step.label,
                    initialDate = step.date,
                    initialNote = step.note,
                    onDismiss = { editingStep = null },
                    onSignedOut = onSignedOut,
                    onSave = { date, note ->
                        live = onCorrectStep(step.key, date, note)
                        editingStep = null
                        reload++
                    },
                )
            }
            if (showAdvance) {
                AdvancePurchaseDialog(
                    options = p.allowedTransitions,
                    needsBankCopy = p.needsBankCopy,
                    onDismiss = { showAdvance = false },
                    onConfirm = { status, note, date ->
                        live = onAdvance(status, note, date, p.needsBankCopy && status != "cancelled")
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

    PageFrame(stringResource(R.string.suppliers_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))

            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = query) { items ->
                run {
                    val columns = whRowColumns()
                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        item {
                            BentoSummary(
                                value = items.size.toString(),
                                label = stringResource(R.string.suppliers_title),
                                icon = CeoIcons.Handshake,
                                modifier = Modifier.padding(top = 4.dp),
                                stats = listOf(
                                    BentoStat(items.count { (it.balance.toDoubleOrNull() ?: 0.0) != 0.0 }.toString(), stringResource(R.string.stat_with_balance), CeoIcons.Payments, Pastel.Amber),
                                    BentoStat(items.count { !it.phone.isNullOrBlank() }.toString(), stringResource(R.string.stat_with_phone), CeoIcons.Call, Pastel.Mint),
                                ),
                            )
                        }
                        if (items.isEmpty()) item { SoftEmpty() }
                        whGridItems(items, columns, key = { "${it.companyId}-${it.id}" }) { row ->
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
                                        RoundIconAction(CeoIcons.Call, null, {
                                            com.zamzamint.ims.platform.dialNumber(phone)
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
                    // Count (ERP audit A7): type what is on the shelf; the server books the difference.
                    InvChip(stringResource(R.string.stock_type_count), type == "count") { type = "count" }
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
                OutlinedTextField(qty, { qty = it }, label = { Text(stringResource(if (type == "count") R.string.stock_counted_label else R.string.stock_qty_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(reason, { reason = it }, label = { Text(stringResource(R.string.stock_reason_label)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && reason.isNotBlank() && (if (type == "count") (qty.toIntOrNull() ?: -1) >= 0 else (qty.toIntOrNull() ?: 0) != 0), onClick = {
                val n = qty.toIntOrNull() ?: return@TextButton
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
    needsBankCopy: Boolean,
    onDismiss: () -> Unit,
    onConfirm: suspend (status: String, note: String?, date: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    var selected by remember { mutableStateOf(options.firstOrNull()) }
    var note by remember { mutableStateOf("") }
    val today = remember { com.zamzamint.ims.platform.time.LocalDate.now().toString() }
    var date by remember { mutableStateOf(today) }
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
                if (needsBankCopy && selected?.key != "cancelled") {
                    Text(stringResource(R.string.wh_moving_without_bank_copy), style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                }
                if (selected?.key != "cancelled") {
                    com.zamzamint.ims.ui.components.PickDateField(
                        value = date,
                        onChange = { date = it },
                        label = stringResource(R.string.mgr_date),
                        max = com.zamzamint.ims.platform.time.LocalDate.now(),
                    )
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
                    runCatching { onConfirm(chosen.key, note, date.takeIf { it != today && chosen.key != "cancelled" }) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}
