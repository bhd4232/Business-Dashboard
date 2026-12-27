package com.zamzamint.ims.ui.manager

import com.zamzamint.ims.ui.desktop.*
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.WarningAmber
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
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
import androidx.compose.ui.graphics.Color
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TradeCorrectBody
import com.zamzamint.ims.data.TradeDueLine
import com.zamzamint.ims.data.TradeDueOptions
import com.zamzamint.ims.data.TradeItemBody
import com.zamzamint.ims.data.TradeStockRow
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffActionPill
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffChip
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.StaffRow
import com.zamzamint.ims.ui.staff.StaffSearch
import com.zamzamint.ims.ui.staff.StatBento
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.TintIcon
import com.zamzamint.ims.ui.staff.staffText

/*
 * Manager portal M2 — Dues and Stock (MANAGER-PORTAL-PLAN.md §3): the web Trade Portal's
 * DueResource and StockItemResource / CreateStockItem in the Staff look. Money received,
 * new items and count corrections are done by the server (DeliveryChallanService,
 * TradeStockService), with the web's checks and words.
 */

// ================================================================ Dues

/** Dues tab: every buyer who owes money, most first; tap one to receive money. */
@Composable
fun ManagerDuesScreen(session: Session, repo: Repository, onSignedOut: () -> Unit) {
    var q by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var receiveFrom by remember { mutableStateOf<TradeDueLine?>(null) }
    val list = rememberPaged(
        key = listOf(q, ManagerCompany.selected),
        reload = reload,
        fetch = { page -> repo.tradeDues(session, ManagerCompany.selected, q, page) },
        rowsOf = { it.rows },
        moreOf = { it.hasMore },
        onSignedOut = onSignedOut,
    )
    val head = list.head
    val cur = head?.currency ?: "BDT"
    val desk = isDesktop()
    ManagerFrame(session, stringResource(R.string.mgr_nav_dues), stringResource(R.string.mgr_dues_b), onBack = null, maxWidth = MgrWidth.Detail) {
        LazyColumn(
            Modifier.fillMaxSize(),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            if (desk) {
                // Desktop: the total beside the search, then the buyers as one table.
                item {
                    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        if (head != null) ManagerCompanyTabs(head.companies, head.companyId) { ManagerCompany.selected = it }
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
                            if (head != null) StatBento(stringResource(R.string.mgr_total_to_collect), Money.full(head.total, cur), Icons.Outlined.Schedule, lime = true, modifier = Modifier.width(340.dp))
                            Box(Modifier.width(420.dp)) { StaffSearch(q, { q = it }, stringResource(R.string.mgr_search_buyers)) }
                        }
                    }
                }
                if (list.rows.isNotEmpty()) item {
                    StaffCard {
                        LedgerHead(stringResource(R.string.mgr_buyer_name), listOf(stringResource(R.string.mgr_due_now)), trailingWidth = 150.dp)
                        list.rows.forEachIndexed { i, row ->
                            if (i > 0) LedgerRule()
                            LedgerLine(
                                row.name, row.phone?.takeIf { it.isNotBlank() },
                                figures = listOf(LedgerFigure(Money.full(row.due, cur), Tint.Amber.fg, strong = true)),
                                onClick = { receiveFrom = row }, trailingWidth = 150.dp,
                            ) { StaffActionPill(stringResource(R.string.mgr_receive_money), Tint.Mint) { receiveFrom = row } }
                        }
                    }
                }
            } else {
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    if (head != null) {
                        ManagerCompanyTabs(head.companies, head.companyId) { ManagerCompany.selected = it }
                        // ListDues::getSubheading(): "Total to collect".
                        StatBento(stringResource(R.string.mgr_total_to_collect), Money.full(head.total, cur), Icons.Outlined.Schedule, lime = true, modifier = Modifier.fillMaxWidth())
                    }
                    StaffSearch(q, { q = it }, stringResource(R.string.mgr_search_buyers))
                }
            }
            items(list.rows, key = { it.id }) { row ->
                StaffRow(
                    Icons.Outlined.Person, Tint.Amber, row.name, row.phone?.takeIf { it.isNotBlank() },
                    onClick = { receiveFrom = row }, showArrow = false,
                ) {
                    Spacer(Modifier.width(8.dp))
                    StaffPill(Money.full(row.due, cur), Tint.Amber)
                }
            }
            }
            if (!list.loading && list.error == null && head != null && list.rows.isEmpty()) {
                item { StaffRow(Icons.Outlined.Schedule, Tint.Mint, stringResource(R.string.mgr_no_dues), onClick = null, titleMaxLines = 2) }
            }
            item { PagedFooter(list) }
        }
    }

    receiveFrom?.let { row ->
        val companyId = head?.companyId ?: 0
        DueReceive(session, repo, companyId, row, cur, onSignedOut, onDismiss = { receiveFrom = null }, onDone = { reload++ })
    }
}

/** Loads what the buyer's money can be put against, then the shared "Receive money" window. */
@Composable
private fun DueReceive(session: Session, repo: Repository, companyId: Long, row: TradeDueLine, cur: String, onSignedOut: () -> Unit, onDismiss: () -> Unit, onDone: () -> Unit) {
    var options by remember { mutableStateOf<TradeDueOptions?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val toast = rememberToast()
    LaunchedEffect(row.id) {
        runCatching { repo.tradeDueOptions(session, companyId, row.id) }
            .onSuccess { options = it }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
    }
    val o = options
    when {
        error != null -> AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
            onDismissRequest = onDismiss,
            containerColor = Color.White,
            text = { Text(errorText(error!!), style = staffText(14.sp)) },
            confirmButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.ok)) } },
        )
        o == null -> AlertDialog(
            onDismissRequest = onDismiss,
            containerColor = Color.White,
            text = { Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp) } },
            confirmButton = {},
        )
        else -> ReceiveMoneyDialog(
            title = stringResource(R.string.mgr_receive_from, o.name),
            dueText = stringResource(R.string.mgr_due_is, Money.full(o.due, cur)),
            against = o.against,
            accounts = o.accounts,
            onSignedOut = onSignedOut,
            onDismiss = onDismiss,
            save = { body -> repo.receiveTradeDue(session, companyId, row.id, body).also { toast(it.message); onDone() } },
        )
    }
}

// ================================================================ Stock

/** Stock tab: every item with how many are left, the low ones marked; new item, edit, correct count. */
@Composable
fun ManagerStockScreen(session: Session, repo: Repository, onSignedOut: () -> Unit) {
    var q by rememberSaveable { mutableStateOf("") }
    var lowOnly by rememberSaveable { mutableStateOf(false) }
    var reload by remember { mutableIntStateOf(0) }
    var editing by remember { mutableStateOf<TradeStockRow?>(null) }
    var creating by remember { mutableStateOf(false) }
    var correcting by remember { mutableStateOf<TradeStockRow?>(null) }
    // Home's "New item" quick job opens this page with the window open.
    LaunchedEffect(ManagerIntent.newItem) {
        if (ManagerIntent.newItem) {
            ManagerIntent.newItem = false
            creating = true
        }
    }
    val list = rememberPaged(
        key = listOf(q, lowOnly, ManagerCompany.selected),
        reload = reload,
        fetch = { page -> repo.tradeStock(session, ManagerCompany.selected, lowOnly, q, page) },
        rowsOf = { it.rows },
        moreOf = { it.hasMore },
        onSignedOut = onSignedOut,
    )
    val head = list.head
    val cur = head?.currency ?: "BDT"
    val desk = isDesktop()
    ManagerFrame(
        session, stringResource(R.string.mgr_nav_stock), stringResource(R.string.mgr_stock_b), onBack = null,
        actions = { StaffActionPill("+ " + stringResource(R.string.mgr_new_item), strong = true) { creating = true } },
    ) {
        LazyColumn(
            Modifier.fillMaxSize(),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            if (desk) {
                // Desktop: the low-stock box beside the search and filters, then the items as one table.
                item {
                    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        if (head != null) ManagerCompanyTabs(head.companies, head.companyId) { ManagerCompany.selected = it }
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
                            if (head != null) {
                                StatBento(
                                    stringResource(R.string.mgr_low_stock), head.lowCount.toString(), Icons.Outlined.WarningAmber, lime = lowOnly,
                                    modifier = Modifier.width(300.dp).handCursor(), pill = stringResource(R.string.mgr_only_low_stock), pillTint = Tint.Rose,
                                ) { lowOnly = !lowOnly }
                            }
                            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                                Box(Modifier.width(420.dp)) { StaffSearch(q, { q = it }, stringResource(R.string.mgr_search_items)) }
                                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                    StaffChip(stringResource(R.string.mgr_all), !lowOnly) { lowOnly = false }
                                    StaffChip(stringResource(R.string.mgr_only_low_stock), lowOnly) { lowOnly = true }
                                }
                            }
                        }
                    }
                }
                if (list.rows.isNotEmpty()) item {
                    StaffCard {
                        LedgerHead(
                            stringResource(R.string.mgr_item_name),
                            listOf(stringResource(R.string.mgr_sale_price), stringResource(R.string.mgr_nav_stock)),
                            trailingWidth = 250.dp,
                        )
                        list.rows.forEachIndexed { i, row ->
                            if (i > 0) LedgerRule()
                            LedgerLine(
                                row.name,
                                note = if (row.isLow) stringResource(R.string.mgr_low) else null,
                                figures = listOf(
                                    LedgerFigure(Money.full(row.salePrice, cur)),
                                    LedgerFigure("${row.stock} ${row.unit}", if (row.isLow) Tint.Rose.fg else Staff.Ink, strong = true),
                                ),
                                trailingWidth = 250.dp,
                            ) {
                                if (row.canCorrect) StaffActionPill(stringResource(R.string.mgr_correct_count), Tint.Sky) { correcting = row }
                                StaffActionPill(stringResource(R.string.mgr_edit), Tint.Plain) { editing = row }
                            }
                        }
                    }
                }
            } else {
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    if (head != null) {
                        ManagerCompanyTabs(head.companies, head.companyId) { ManagerCompany.selected = it }
                        StatBento(
                            stringResource(R.string.mgr_low_stock), head.lowCount.toString(), Icons.Outlined.WarningAmber, lime = lowOnly,
                            modifier = Modifier.fillMaxWidth(), pill = stringResource(R.string.mgr_only_low_stock), pillTint = Tint.Rose,
                        ) { lowOnly = !lowOnly }
                    }
                    StaffSearch(q, { q = it }, stringResource(R.string.mgr_search_items))
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        StaffChip(stringResource(R.string.mgr_all), !lowOnly) { lowOnly = false }
                        StaffChip(stringResource(R.string.mgr_only_low_stock), lowOnly) { lowOnly = true }
                    }
                }
            }
            items(list.rows, key = { it.id }) { row ->
                StockCard(row, cur, onCorrect = { correcting = row }, onEdit = { editing = row })
            }
            }
            if (!list.loading && list.error == null && head != null && list.rows.isEmpty()) {
                item {
                    StaffRow(Icons.Outlined.Inventory2, Tint.Plain, stringResource(R.string.mgr_no_item_yet), onClick = { creating = true }, titleMaxLines = 2) {
                        MgrTip(stringResource(R.string.mgr_tip_no_item))
                    }
                }
            }
            item { PagedFooter(list) }
        }
    }

    val companyId = head?.companyId ?: 0
    val toast = rememberToast()
    if (creating) {
        ItemDialog(null, onSignedOut, onDismiss = { creating = false }) { body ->
            repo.saveTradeItem(session, companyId, null, body).also { toast(it.message); reload++ }
        }
    }
    editing?.let { row ->
        ItemDialog(row, onSignedOut, onDismiss = { editing = null }) { body ->
            repo.saveTradeItem(session, companyId, row.id, body).also { toast(it.message); reload++ }
        }
    }
    correcting?.let { row ->
        CorrectDialog(row, onSignedOut, onDismiss = { correcting = null }) { body ->
            repo.correctTradeStock(session, companyId, row.id, body).also { toast(it.message); reload++ }
        }
    }
}

@Composable
private fun StockCard(row: TradeStockRow, cur: String, onCorrect: () -> Unit, onEdit: () -> Unit) {
    StaffCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            TintIcon(Icons.Outlined.Inventory2, if (row.isLow) Tint.Rose else Tint.Mint, size = 42.dp, iconSize = 20.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(row.name, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(
                    stringResource(R.string.mgr_sale_price_is, Money.full(row.salePrice, cur)),
                    style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
            }
            Spacer(Modifier.width(8.dp))
            Column(horizontalAlignment = Alignment.End) {
                StaffPill("${row.stock} ${row.unit}", if (row.isLow) Tint.Rose else Tint.Lime)
                if (row.isLow) {
                    Spacer(Modifier.height(4.dp))
                    Text(stringResource(R.string.mgr_low), style = staffText(11.sp, FontWeight.Bold, Tint.Rose.fg))
                }
            }
        }
        Spacer(Modifier.height(10.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            if (row.canCorrect) StaffActionPill(stringResource(R.string.mgr_correct_count), Tint.Sky, onClick = onCorrect)
            StaffActionPill(stringResource(R.string.mgr_edit), Tint.Plain, onClick = onEdit)
        }
    }
}

/** New item (with how many are in the shop now) or edit an item: the web form's fields. */
@Composable
private fun ItemDialog(row: TradeStockRow?, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (TradeItemBody) -> Unit) {
    var name by remember { mutableStateOf(row?.name.orEmpty()) }
    var unit by remember { mutableStateOf(row?.unit ?: "pcs") }
    var sale by remember { mutableStateOf(row?.salePrice?.let(::plainAmount) ?: "0") }
    var cost by remember { mutableStateOf(row?.costPrice?.let(::plainAmount) ?: "0") }
    var reorder by remember { mutableStateOf((row?.reorderLevel ?: 0).toString()) }
    var opening by remember { mutableStateOf("0") }
    var details by remember { mutableStateOf(row?.description.orEmpty()) }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = if (row == null) stringResource(R.string.mgr_new_item) else stringResource(R.string.mgr_edit_item, row.name),
        saveLabel = stringResource(R.string.mgr_save),
        canSave = name.isNotBlank() && unit.isNotBlank() && sale.isNotBlank(),
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        onSave = {
            val body = TradeItemBody(
                name = name.trim(), unit = unit.trim(), salePrice = sale.trim(), costPrice = cost.trim().ifBlank { null },
                reorderLevel = reorder.trim().toIntOrNull(), description = details.trim().ifBlank { null },
                openingStock = if (row == null) opening.trim().toIntOrNull() else null,
            )
            action.run({ save(body) }) { onDismiss() }
        },
    ) {
        MgrField(name, { name = it }, stringResource(R.string.mgr_item_name), required = true)
        MgrField(unit, { unit = it }, stringResource(R.string.mgr_unit), hint = stringResource(R.string.mgr_unit_hint), required = true)
        MgrField(sale, { sale = it }, stringResource(R.string.mgr_sale_price), keyboard = KeyboardType.Decimal, required = true)
        MgrField(cost, { cost = it }, stringResource(R.string.mgr_buying_price), keyboard = KeyboardType.Decimal)
        MgrField(reorder, { reorder = it }, stringResource(R.string.mgr_warn_at), keyboard = KeyboardType.Number)
        if (row == null) MgrField(opening, { opening = it }, stringResource(R.string.mgr_in_shop_now), keyboard = KeyboardType.Number)
        MgrField(details, { details = it }, stringResource(R.string.mgr_details), minLines = 2)
    }
}

/** "Correct count": how many are in the shop now, and why (the web's window). */
@Composable
private fun CorrectDialog(row: TradeStockRow, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (TradeCorrectBody) -> Unit) {
    var stock by remember { mutableStateOf(row.stock.toString()) }
    var reason by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_correct_count) + " — " + row.name,
        saveLabel = stringResource(R.string.mgr_save),
        canSave = stock.trim().toIntOrNull() != null && reason.isNotBlank(),
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        onSave = { action.run({ save(TradeCorrectBody(stock.trim().toIntOrNull(), reason.trim())) }) { onDismiss() } },
    ) {
        MgrField(stock, { stock = it }, stringResource(R.string.mgr_in_shop_now), keyboard = KeyboardType.Number, required = true)
        MgrField(reason, { reason = it }, stringResource(R.string.mgr_why), hint = stringResource(R.string.mgr_why_count_hint), required = true)
    }
}
