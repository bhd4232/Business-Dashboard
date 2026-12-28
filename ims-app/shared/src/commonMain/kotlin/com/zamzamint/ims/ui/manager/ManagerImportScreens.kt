package com.zamzamint.ims.ui.manager

import com.zamzamint.ims.ui.desktop.*
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.platform.readPicked
import com.zamzamint.ims.platform.rememberFilePicker
import kotlinx.coroutines.launch
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Anchor
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.DirectionsBoat
import androidx.compose.material.icons.outlined.Flight
import androidx.compose.material.icons.outlined.History
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Route
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.Tune
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TradeGoodsInBody
import com.zamzamint.ims.data.TradeGoodsInForm
import com.zamzamint.ims.data.TradeGoodsInLine
import com.zamzamint.ims.data.TradeImport
import com.zamzamint.ims.data.TradeImportRow
import com.zamzamint.ims.data.TradeProductOption
import com.zamzamint.ims.data.TradeSupplierOption
import com.zamzamint.ims.data.UpdateImportLogisticsRequest
import com.zamzamint.ims.data.WarehouseFlowStep
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.pages.BankLetterDialog
import com.zamzamint.ims.ui.pages.PiDetailsDialog
import com.zamzamint.ims.ui.pages.rememberWhPdfOpener
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.staff.CardHeader
import com.zamzamint.ims.ui.staff.HeroTile
import com.zamzamint.ims.ui.staff.InkFab
import com.zamzamint.ims.ui.staff.Kpi
import com.zamzamint.ims.ui.staff.KpiStrip
import com.zamzamint.ims.ui.staff.LimeHeroCard
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffActionPill
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffChip
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.StaffRow
import com.zamzamint.ims.ui.staff.StaffSearch
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.TintIcon
import com.zamzamint.ims.ui.staff.staffText
import com.zamzamint.ims.platform.BigDecimal
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.DecimalZero
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * Manager portal M3 — Imports (MANAGER-PORTAL-PLAN.md §3): the web Trade "Goods in"
 * (GoodsInResource, CreateGoodsIn) and the import journey the CEO Warehouse shows (sea or
 * air steps, each step's papers, move to the next step, LC or TT), laid out like the CEO
 * Warehouse but drawn with the Staff pieces. Every step and "Goods arrived" goes through
 * the server's PurchaseWorkflowService; the app sends what was typed and shows the answer.
 */

// ================================================================ List

private val IMPORT_FILTERS = listOf("all", "waiting", "on_the_way", "at_port", "arrived")

@Composable
private fun importFilterLabel(key: String): String = stringResource(
    when (key) {
        "waiting" -> R.string.mgr_waiting
        "on_the_way" -> R.string.mgr_on_the_way
        "at_port" -> R.string.mgr_at_port
        "arrived" -> R.string.mgr_arrived
        else -> R.string.mgr_all
    },
)

/** The colour of a purchase's place on its journey: waiting, on the way, in stock, cancelled. */
internal fun stepTint(status: String): Tint = when (status) {
    "draft" -> Tint.Amber
    "received" -> Tint.Mint
    "cancelled" -> Tint.Rose
    else -> Tint.Sky
}

/** Imports: every purchase that is not cancelled (the web Goods in list), with its place on the journey. */
@Composable
fun ManagerImportsScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit, onOpen: (companyId: Long, id: Long) -> Unit, onNew: () -> Unit) {
    var q by rememberSaveable { mutableStateOf("") }
    var filter by rememberSaveable { mutableStateOf("all") }
    val list = rememberPaged(
        key = listOf(q, filter, ManagerCompany.selected),
        reload = 0,
        fetch = { page -> repo.tradeImports(session, ManagerCompany.selected, filter, q, page) },
        rowsOf = { it.rows },
        moreOf = { it.hasMore },
        onSignedOut = onSignedOut,
    )
    val head = list.head
    val cur = head?.currency ?: "BDT"
    val cols = desktopColumns(minCell = 380.dp, max = 3)
    ManagerFrame(session, stringResource(R.string.mgr_imports_a), stringResource(R.string.mgr_imports_b), onBack) {
        Box(Modifier.fillMaxSize()) {
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 96.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                item {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        if (head != null) {
                            ManagerCompanyTabs(head.companies, head.companyId) { ManagerCompany.selected = it }
                            KpiStrip(
                                listOf(
                                    Kpi(stringResource(R.string.mgr_waiting), head.counts.waiting.toString(), Icons.Outlined.Schedule, Tint.Amber),
                                    Kpi(stringResource(R.string.mgr_on_the_way), head.counts.onTheWay.toString(), Icons.Outlined.DirectionsBoat, Tint.Sky),
                                    Kpi(stringResource(R.string.mgr_at_port), head.counts.atPort.toString(), Icons.Outlined.Anchor, Tint.Lavender),
                                    Kpi(stringResource(R.string.mgr_arrived), head.counts.arrived.toString(), Icons.Outlined.Inventory2, Tint.Mint),
                                ),
                            )
                        }
                        MgrSearchBar(search = { StaffSearch(q, { q = it }, stringResource(R.string.mgr_search_imports)) }) {
                            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                IMPORT_FILTERS.forEach { f -> StaffChip(importFilterLabel(f), f == filter) { filter = f } }
                            }
                        }
                    }
                }
                mgrGridItems(list.rows, cols, key = { it.id }) { row -> ImportCard(row, cur) { onOpen(row.companyId, row.id) } }
                if (!list.loading && list.error == null && head != null && list.rows.isEmpty()) {
                    item {
                        StaffRow(Icons.Outlined.LocalShipping, Tint.Plain, stringResource(R.string.mgr_no_import_yet), onClick = onNew, titleMaxLines = 2) {
                            MgrTip(stringResource(R.string.mgr_tip_no_import))
                        }
                    }
                }
                item { PagedFooter(list) }
            }
            InkFab(
                Icons.Outlined.Add, stringResource(R.string.mgr_new_purchase), onNew,
                Modifier.align(Alignment.BottomEnd).padding(end = 20.dp, bottom = 20.dp + LocalBarSpace.current),
            )
        }
    }
}

@Composable
private fun ImportCard(row: TradeImportRow, cur: String, onClick: () -> Unit) {
    StaffCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            TintIcon(if (row.status == "received") Icons.Outlined.Inventory2 else Icons.Outlined.LocalShipping, stepTint(row.status), size = 42.dp, iconSize = 20.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(row.supplierName.ifBlank { "—" }, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(
                    listOfNotNull(row.dateText.ifBlank { null }, row.lcNumber?.takeIf { it.isNotBlank() }?.let { stringResource(R.string.mgr_lc_no_is, it) } ?: row.purchaseNumber.ifBlank { null }).joinToString(" · "),
                    style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
            }
            Spacer(Modifier.width(8.dp))
            StaffPill(Money.full(row.totalAmount, cur), Tint.Plain)
        }
        if (row.goods.isNotBlank()) {
            Spacer(Modifier.height(8.dp))
            Text(row.goods, style = staffText(13.sp, FontWeight.Medium), maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.height(10.dp))
        StepBar(row.stepIndex, row.totalSteps, row.progressPercent)
        Spacer(Modifier.height(8.dp))
        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            StaffPill(row.statusLabel, stepTint(row.status))
            if (row.late) StaffPill(stringResource(R.string.mgr_days_late, row.daysLate), Tint.Rose)
            if (row.portOverdue) StaffPill(stringResource(R.string.mgr_days_at_port, row.daysAtPort), Tint.Amber)
        }
    }
}

/** "Step 3 of 8" with a thin bar. */
@Composable
internal fun StepBar(step: Int, total: Int, percent: Int) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        LinearProgressIndicator(
            progress = { (percent.coerceIn(0, 100)) / 100f },
            color = Staff.Ink,
            trackColor = Staff.PageSoft,
            modifier = Modifier.weight(1f).height(6.dp).clip(RoundedCornerShape(3.dp)),
        )
        Spacer(Modifier.width(10.dp))
        Text(stringResource(R.string.mgr_step_of, step, total), style = staffText(12.sp, FontWeight.SemiBold, Staff.Muted))
    }
}

// ================================================================ Goods in (new purchase)

/** New purchase: the web Goods in form (supplier, date, LC no., "already in the shop", note, items). */
@Composable
fun ManagerGoodsInScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit, onSaved: (companyId: Long, id: Long) -> Unit) {
    ManagerFrame(session, stringResource(R.string.mgr_new_purchase_a), stringResource(R.string.mgr_new_purchase_b), onBack, maxWidth = MgrWidth.Detail) {
        Loadable(load = { repo.tradeGoodsInForm(session, ManagerCompany.selected) }, onSignedOut = onSignedOut, reloadKey = ManagerCompany.selected ?: 0L) { form ->
            GoodsInForm(session, repo, form, onSignedOut, onSaved)
        }
    }
}

@Stable
private class GoodsLine {
    var product by mutableStateOf<TradeProductOption?>(null)
    var quantity by mutableStateOf("1")
    var cost by mutableStateOf("0")
}

@Composable
private fun GoodsInForm(session: Session, repo: Repository, form: TradeGoodsInForm, onSignedOut: () -> Unit, onSaved: (Long, Long) -> Unit) {
    var suppliers by remember(form) { mutableStateOf(form.suppliers) }
    var supplier by remember(form) { mutableStateOf<TradeSupplierOption?>(null) }
    var date by remember(form) { mutableStateOf(form.purchaseDate.ifBlank { LocalDate.now().toString() }) }
    var lcNumber by remember(form) { mutableStateOf("") }
    var arrived by remember(form) { mutableStateOf(false) }
    var note by remember(form) { mutableStateOf("") }
    val lines = remember(form) { mutableStateListOf(GoodsLine()) }
    var pickSupplier by remember { mutableStateOf(false) }
    var addingSupplier by remember { mutableStateOf(false) }
    var pickFor by remember { mutableStateOf<GoodsLine?>(null) }
    val action = rememberMgrAction(onSignedOut)
    val toast = rememberToast()

    val total = lines.fold(DecimalZero) { sum, l ->
        sum + (l.quantity.trim().toBigDecimalOrNull() ?: DecimalZero) * (l.cost.trim().toBigDecimalOrNull() ?: DecimalZero)
    }
    val canSave = supplier != null && date.isNotBlank() && lines.isNotEmpty() &&
        lines.all { it.product != null && (it.quantity.trim().toIntOrNull() ?: 0) >= 1 && (it.cost.trim().toBigDecimalOrNull()?.signum() ?: -1) >= 0 }

    val part0: @Composable () -> Unit = {
        ManagerCompanyTabs(form.companies, form.companyId) { ManagerCompany.selected = it }

    }
    val part1: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.AutoMirrored.Outlined.ReceiptLong, stringResource(R.string.mgr_purchase))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                MgrPickField(stringResource(R.string.mgr_supplier), supplier?.name, stringResource(R.string.mgr_pick_supplier), onClear = null) { pickSupplier = true }
                StaffActionPill("+ " + stringResource(R.string.mgr_add_supplier), Tint.Plain) { addingSupplier = true }
                MgrDateField(date, { if (it.isNotBlank()) date = it }, stringResource(R.string.mgr_date), required = true)
                MgrField(lcNumber, { lcNumber = it }, stringResource(R.string.mgr_lc_no_label))
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Box(Modifier.weight(1f)) { MgrLabel(stringResource(R.string.mgr_already_in_shop), stringResource(R.string.mgr_tip_already_in_shop)) }
                    Switch(
                        checked = arrived, onCheckedChange = { arrived = it },
                        colors = SwitchDefaults.colors(checkedTrackColor = Staff.Ink, checkedThumbColor = Staff.Lime),
                    )
                }
                MgrField(note, { note = it }, stringResource(R.string.mgr_note), minLines = 2)
            }
        }

    }
    val part2: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.mgr_items))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                lines.forEachIndexed { i, line ->
                    Column(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(Staff.PageSoft).padding(12.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(stringResource(R.string.mgr_line_n, i + 1), style = staffText(13.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                            if (lines.size > 1) {
                                Text(
                                    stringResource(R.string.mgr_remove_line), style = staffText(12.sp, FontWeight.SemiBold, Staff.Red),
                                    modifier = Modifier.clickable { lines.remove(line) },
                                )
                            }
                        }
                        MgrPickField(stringResource(R.string.mgr_item), line.product?.label?.ifBlank { line.product?.name }, stringResource(R.string.mgr_pick_item), onClear = null) { pickFor = line }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MgrField(line.quantity, { line.quantity = it }, stringResource(R.string.mgr_quantity), keyboard = KeyboardType.Number, required = true, modifier = Modifier.weight(1f))
                            MgrField(line.cost, { line.cost = it }, stringResource(R.string.mgr_buying_price_per_unit), keyboard = KeyboardType.Decimal, required = true, modifier = Modifier.weight(1f))
                        }
                    }
                }
                StaffActionPill("+ " + stringResource(R.string.mgr_add_line), Tint.Plain) { lines.add(GoodsLine()) }
            }
        }

    }
    val part3: @Composable () -> Unit = {
        Text(stringResource(R.string.mgr_total_is, Money.full(total.toPlainString(), form.currency)), style = staffText(16.sp, FontWeight.Bold))
    }
    val part4: @Composable () -> Unit = {
        action.error?.let { Text(errorText(it), style = staffText(13.sp, FontWeight.Medium, Staff.Red)) }
    }
    val part5: @Composable () -> Unit = {
        Row(verticalAlignment = Alignment.CenterVertically) {
            StaffActionPill(stringResource(R.string.mgr_save_purchase), strong = true, enabled = canSave && !action.busy) {
                val body = TradeGoodsInBody(
                    supplierId = supplier?.id,
                    purchaseDate = date,
                    lcNumber = lcNumber.trim().ifBlank { null },
                    arrived = arrived,
                    note = note.trim().ifBlank { null },
                    items = lines.mapNotNull { l -> l.product?.let { TradeGoodsInLine(it.id, l.quantity.trim().toIntOrNull() ?: 0, l.cost.trim()) } },
                )
                action.run({ repo.saveTradeGoodsIn(session, form.companyId, body) }) { saved ->
                    toast(saved.extra.message)
                    onSaved(saved.detail.companyId, saved.detail.id)
                }
            }
            if (action.busy) {
                Spacer(Modifier.width(10.dp))
                CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(22.dp))
            }
        }

    }
    if (isDesktop()) {
        // Desktop: a main column and a side column of the same cards.
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp)) {
            MgrSplit(
                side = 420.dp,
                main = {
                    part0()
                    part2()
                },
                aside = {
                    part1()
                    part3()
                    part4()
                    part5()
                },
            )
        }
    } else {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        part0()
        part1()
        part2()
        part3()
        part4()
        part5()
    }
    }

    if (pickSupplier) {
        MgrPickerDialog(stringResource(R.string.mgr_supplier), suppliers, labelOf = { it.name }, onPick = { supplier = it; pickSupplier = false }, onDismiss = { pickSupplier = false })
    }
    pickFor?.let { line ->
        MgrPickerDialog(stringResource(R.string.mgr_item), form.products, labelOf = { it.label.ifBlank { it.name } }, onPick = { line.product = it; pickFor = null }, onDismiss = { pickFor = null })
    }
    if (addingSupplier) {
        NameDialog(stringResource(R.string.mgr_add_supplier), stringResource(R.string.mgr_supplier_name), onSignedOut, onDismiss = { addingSupplier = false }) { name ->
            val added = repo.addTradeSupplier(session, form.companyId, name)
            suppliers = (suppliers + added.supplier).sortedBy { it.name.lowercase() }
            supplier = added.supplier
            toast(added.message)
        }
    }
}

/** One name and a save button (the web's "+ supplier"). */
@Composable
private fun NameDialog(title: String, label: String, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (String) -> Unit) {
    var name by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = title, saveLabel = stringResource(R.string.mgr_save), canSave = name.isNotBlank(), busy = action.busy, error = action.error,
        onDismiss = onDismiss, onSave = { action.run({ save(name.trim()) }) { onDismiss() } },
    ) {
        MgrField(name, { name = it }, label, required = true)
    }
}

// ================================================================ The journey of one purchase

/** One purchase's journey: progress, steps with their papers, next step, sea / air, LC / TT, papers, costs. */
@Composable
fun ManagerImportScreen(
    session: Session,
    repo: Repository,
    companyId: Long,
    id: Long,
    onBack: () -> Unit,
    onSignedOut: () -> Unit,
    onOpenLc: (companyId: Long, lcId: Long) -> Unit,
    onNewLc: (purchaseId: Long) -> Unit,
) {
    var shown by remember { mutableStateOf<TradeImport?>(null) }
    ManagerFrame(session, stringResource(R.string.mgr_import_a), shown?.detail?.purchaseNumber ?: "", onBack, maxWidth = MgrWidth.Detail) {
        Loadable(load = { repo.tradeImport(session, companyId, id) }, onSignedOut = onSignedOut) { loaded ->
            LaunchedEffect(loaded) { shown = loaded }
            ImportBody(session, repo, shown ?: loaded, onSignedOut, onChanged = { shown = it }, onOpenLc = onOpenLc, onNewLc = onNewLc)
        }
    }
}

@Composable
private fun ImportBody(
    session: Session,
    repo: Repository,
    t: TradeImport,
    onSignedOut: () -> Unit,
    onChanged: (TradeImport) -> Unit,
    onOpenLc: (Long, Long) -> Unit,
    onNewLc: (Long) -> Unit,
) {
    val d = t.detail
    val x = t.extra
    val cur = d.currency
    val pdf = rememberMgrPdf(onSignedOut)
    val toast = rememberToast()
    val quick = rememberMgrAction(onSignedOut)
    var moving by remember { mutableStateOf(false) }
    var editingStep by remember { mutableStateOf<WarehouseFlowStep?>(null) }
    var arriving by remember { mutableStateOf(false) }
    var editingShipment by remember { mutableStateOf(false) }
    var uploadKind by remember { mutableStateOf<String?>(null) }
    // PI details and the bank request letter (owner 2026-12-14: the same as the CEO Warehouse).
    var editPi by remember { mutableStateOf(false) }
    var letterOpen by remember { mutableStateOf(false) }
    val mail = rememberWhPdfOpener()
    val changed: (TradeImport) -> Unit = { n -> onChanged(n); toast(n.extra.message) }
    val copyKind = if (d.paymentRoute == "tt") "tt_copy" else "lc_copy"
    fun email(type: String, get: suspend () -> com.zamzamint.ims.data.DocFile) = mail.email("mail-$type", d.emailDrafts[type], get)
    val canSeeLc = ManagerPages.canOpen(session.user, ManagerDest.LcFiles)

    fun paperTap(key: String) {
        val doc = d.documents.firstOrNull { it.type == key }
        when {
            key == "bank_letter" -> if (d.canUpdate && d.bankLetter != null) letterOpen = true
            doc != null && doc.ready -> pdf.open { repo.downloadTradeImportDocument(session, d.companyId, d.id, key) }
            doc != null -> toast(doc.missingReason)
            x.paperKinds.any { it.key == key } && d.canUpdate -> uploadKind = key
            else -> d.attachments.firstOrNull { it.kind == key }?.let { paper -> pdf.open { repo.downloadTradeImportPaper(session, d.companyId, d.id, paper) } }
        }
    }

    val part0: @Composable () -> Unit = {
        // The page's one lime card: how far the goods have come.
        LimeHeroCard(
            icon = if (d.transportMode == "air") Icons.Outlined.Flight else Icons.Outlined.DirectionsBoat,
            title = d.statusLabel,
            note = listOfNotNull(d.supplierName.ifBlank { null }, x.dateText.ifBlank { null }).joinToString(" · "),
            amount = "${d.progressPercent}%",
            tiles = listOf(
                HeroTile(stringResource(R.string.mgr_step), stringResource(R.string.mgr_step_of, d.stepIndex, d.totalSteps), Icons.Outlined.Route),
                HeroTile(stringResource(R.string.mgr_total_price), Money.full(d.totalAmount, cur), Icons.Outlined.Payments),
            ),
        )
    }
    val part1: @Composable () -> Unit = {
        if (d.late) Banner(stringResource(R.string.mgr_days_late, d.daysLate), Tint.Rose)
    }
    val part2: @Composable () -> Unit = {
        if (d.portOverdue) Banner(stringResource(R.string.mgr_days_at_port, d.daysAtPort), Tint.Amber)
    }
    val part3: @Composable () -> Unit = {
        // At factory pickup the bank's LC or TT copy comes first (owner 2026-12-13).
        if (d.needsBankCopy) {
            Banner(stringResource(R.string.wh_needs_bank_copy), Tint.Amber)
            if (d.canUpdate) StaffActionPill(stringResource(R.string.wh_upload_now), strong = true) { uploadKind = copyKind }
        }

    }
    val part4: @Composable () -> Unit = {
        // The page's buttons.
        MgrButtonRow {
            if (d.canUpdate && d.allowedTransitions.isNotEmpty()) {
                StaffActionPill(d.nextStatus?.let { stringResource(R.string.mgr_move_to, it.label) } ?: stringResource(R.string.mgr_change_step), strong = true) { moving = true }
            }
            if (x.canArrive) StaffActionPill(stringResource(R.string.mgr_goods_arrived), Tint.Mint) { arriving = true }
            if (d.canEditLogistics) StaffActionPill(stringResource(R.string.mgr_edit_shipment), Tint.Sky) { editingShipment = true }
            if (d.canUpdate) StaffActionPill(stringResource(R.string.mgr_upload_paper), Tint.Plain) { uploadKind = "" }
            if (d.canUpdate) StaffActionPill(stringResource(R.string.wh_pi_edit), Tint.Mint) { editPi = true }
            if (d.canUpdate && d.bankLetter != null) StaffActionPill(stringResource(R.string.wh_bank_letter_title), Tint.Sky) { letterOpen = true }
            if (pdf.busy() || quick.busy || mail.openingKey() != null) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(22.dp))
        }
    }
    val part5: @Composable () -> Unit = {
        quick.error?.let { Text(errorText(it), style = staffText(13.sp, FontWeight.Medium, Staff.Red)) }

    }
    val part6: @Composable () -> Unit = {
        // Sea or air, LC or TT.
        StaffCard {
            CardHeader(Icons.Outlined.Tune, stringResource(R.string.mgr_route_and_payment))
            Spacer(Modifier.height(8.dp))
            MgrLabel(stringResource(R.string.mgr_by_sea_or_air), if (d.canChangeMode) null else stringResource(R.string.mgr_tip_mode_locked))
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                d.transportModes.forEach { m ->
                    StaffChip(m.label, m.key == d.transportMode) {
                        if (d.canChangeMode && m.key != d.transportMode) quick.run({ repo.tradeImportTransportMode(session, d.companyId, d.id, m.key) }, changed)
                    }
                }
            }
            Spacer(Modifier.height(8.dp))
            MgrLabel(stringResource(R.string.mgr_payment_route))
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                listOf("lc" to R.string.mgr_pay_lc, "tt" to R.string.mgr_pay_tt).forEach { (key, label) ->
                    StaffChip(stringResource(label), d.paymentRoute == key) {
                        if (d.canUpdate && d.paymentRoute != key) quick.run({ repo.tradeImportPaymentTerms(session, d.companyId, d.id, key) }, changed)
                    }
                }
            }
            d.paymentMethodSummary?.takeIf { it.isNotBlank() }?.let {
                Spacer(Modifier.height(6.dp))
                Text(it, style = staffText(13.sp, FontWeight.Medium))
            }
        }

    }
    val part7: @Composable () -> Unit = {
        // The steps, each with its papers.
        StaffCard {
            CardHeader(Icons.Outlined.Route, stringResource(R.string.mgr_journey_steps))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                d.flow.forEach { step ->
                    StepLine(
                        step, paperLabel = { key -> paperLabel(key, x.paperKinds) }, paperDone = { key -> paperDone(key, t) }, onPaper = ::paperTap,
                        onEditDate = if (step.canEdit) { { editingStep = step } } else null,
                    )
                }
            }
        }

    }
    val part8: @Composable () -> Unit = {
        // Papers: the ERP's PI / CI / PL, and the uploaded ones.
        StaffCard {
            CardHeader(Icons.Outlined.Description, stringResource(R.string.mgr_papers))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                d.documents.forEach { doc ->
                    val get: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadTradeImportDocument(session, d.companyId, d.id, doc.type) }
                    PaperRow(
                        doc.title, doc.number, ready = doc.ready, missing = doc.missingReason,
                        // The PI also as Word (owner 2026-12-13); every paper by e-mail from the phone's mail app.
                        onWord = if (doc.type == "pi") { { pdf.open { repo.downloadTradeImportDocument(session, d.companyId, d.id, "pi", "docx") } } } else null,
                        onEmail = { email(doc.type, get) },
                    ) { share ->
                        if (share) pdf.share(get) else pdf.open(get)
                    }
                }
                if (d.attachments.isEmpty()) {
                    Text(stringResource(R.string.mgr_no_papers_yet), style = staffText(13.sp, FontWeight.Medium, Staff.Muted))
                } else {
                    MgrLabel(stringResource(R.string.mgr_uploaded_papers))
                    d.attachments.forEach { paper ->
                        PaperRow(paper.label?.takeIf { it.isNotBlank() } ?: paper.filename, paper.kindLabel, ready = true, missing = null) { share ->
                            val get: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadTradeImportPaper(session, d.companyId, d.id, paper) }
                            if (share) pdf.share(get) else pdf.open(get)
                        }
                    }
                }
            }
        }

    }
    val part9: @Composable () -> Unit = {
        // The LC file of this purchase.
        if (d.lcFile != null || d.canCreateLc) {
            StaffCard {
                CardHeader(Icons.Outlined.Description, stringResource(R.string.mgr_lc_files))
                Spacer(Modifier.height(8.dp))
                val lc = d.lcFile
                if (lc != null) {
                    StaffRow(
                        Icons.Outlined.Description, Tint.Sky,
                        lc.lcNumber?.takeIf { it.isNotBlank() }?.let { stringResource(R.string.mgr_lc_no_is, it) } ?: stringResource(R.string.mgr_not_opened_yet),
                        listOfNotNull(lc.stageLabel, lc.docStatusLabel.ifBlank { null }).joinToString(" · "),
                        onClick = if (canSeeLc) { { onOpenLc(d.companyId, lc.id) } } else null,
                    )
                } else if (canSeeLc) {
                    StaffActionPill("+ " + stringResource(R.string.mgr_new_lc_file), strong = true) { onNewLc(d.id) }
                }
            }
        }

    }
    val part10: @Composable () -> Unit = {
        // Shipment details.
        StaffCard {
            CardHeader(Icons.Outlined.LocalShipping, stringResource(R.string.mgr_shipment))
            Spacer(Modifier.height(8.dp))
            Fact2(stringResource(R.string.mgr_supplier), listOfNotNull(d.supplierName, d.supplierPhone).joinToString(" · "))
            Fact2(stringResource(R.string.mgr_by_sea_or_air), d.transportModeLabel)
            Fact2(stringResource(R.string.mgr_port_of_loading), d.portOfLoading)
            Fact2(stringResource(R.string.mgr_port_of_discharge), d.portOfDischarge)
            Fact2(stringResource(R.string.mgr_delivery_terms), d.deliveryTerms)
            Fact2(stringResource(R.string.mgr_lc_no_label), d.lcNumber)
            Fact2(stringResource(R.string.mgr_eta), d.eta?.let(::shownDate))
            Fact2(stringResource(R.string.mgr_note), d.note)
            d.shipments.forEach { s ->
                Fact2(
                    stringResource(R.string.mgr_shipment) + " " + s.trackingNumber,
                    listOfNotNull(s.statusLabel, s.carrier, s.containerNumber, s.estimatedArrival?.let(::shownDate)).joinToString(" · "),
                )
            }
        }

    }
    val part11: @Composable () -> Unit = {
        // Goods and money.
        StaffCard {
            CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.mgr_goods))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                d.items.forEach { item ->
                    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(item.name, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                            Text(
                                stringResource(R.string.mgr_qty_at_price, item.quantity, Money.full(item.unitCost, cur)),
                                style = staffText(12.sp, FontWeight.Normal, Staff.Muted),
                            )
                            if (isPositive(item.landedUnitCost)) {
                                Text(stringResource(R.string.mgr_landed_unit_is, Money.full(item.landedUnitCost, cur)), style = staffText(12.sp, FontWeight.Medium, Tint.Mint.fg))
                            }
                        }
                    }
                }
                MoneyRow(stringResource(R.string.mgr_goods_price), Money.full(d.subtotal, cur))
                if (isPositive(d.chinaToBdCosts)) MoneyRow(stringResource(R.string.mgr_china_to_bd_costs), Money.full(d.chinaToBdCosts, cur))
                MoneyRow(stringResource(R.string.mgr_total_price), Money.full(d.totalAmount, cur), strong = true)
                MoneyRow(stringResource(R.string.mgr_paid), Money.full(d.paidAmount, cur))
                MoneyRow(stringResource(R.string.mgr_due_now), Money.full(d.dueAmount, cur), strong = isPositive(d.dueAmount))
            }
        }

    }
    val part12: @Composable () -> Unit = {
        // Who moved which step, when.
        if (d.history.isNotEmpty()) {
            StaffCard {
                CardHeader(Icons.Outlined.History, stringResource(R.string.mgr_history))
                Spacer(Modifier.height(8.dp))
                d.history.forEach { h ->
                    Fact2(
                        listOfNotNull(h.fromLabel, h.toLabel).joinToString(" → "),
                        listOfNotNull(h.changedBy, h.createdAt?.take(16), h.note?.takeIf { it.isNotBlank() }).joinToString(" · "),
                    )
                }
            }
        }

    }
    if (isDesktop()) {
        // Desktop: a main column and a side column of the same cards.
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp)) {
            MgrSplit(
                side = 400.dp,
                asideFirst = true,
                main = {
                    part7()
                    part11()
                    part8()
                    part12()
                },
                aside = {
                    part0()
                    part1()
                    part2()
                    part3()
                    part4()
                    part5()
                    part6()
                    part9()
                    part10()
                },
            )
        }
    } else {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        part0()
        part1()
        part2()
        part3()
        part4()
        part5()
        part6()
        part7()
        part8()
        part9()
        part10()
        part11()
        part12()
    }
    }
    MgrPdfError(pdf)
    mail.ErrorDialog()

    if (editPi) {
        PiDetailsDialog(
            detail = d,
            onDismiss = { editPi = false },
            onSave = { body ->
                changed(repo.saveTradeImportPiDetails(session, d.companyId, d.id, body))
                editPi = false
            },
            onSignedOut = onSignedOut,
        )
    }
    if (letterOpen) {
        d.bankLetter?.let { info ->
            BankLetterDialog(
                detail = d,
                info = info,
                pdfOpener = mail,
                onMake = { body -> repo.downloadTradeBankLetter(session, d.companyId, d.id, body) },
                onDismiss = {
                    letterOpen = false
                    quick.run({ repo.tradeImport(session, d.companyId, d.id) }) { onChanged(it) }
                },
            )
        }
    }

    if (moving) {
        MoveStepDialog(d.allowedTransitions, d.nextStatus?.key, d.needsBankCopy, onSignedOut, onDismiss = { moving = false }) { status, note, date ->
            changed(repo.advanceTradeImport(session, d.companyId, d.id, status, note, date, d.needsBankCopy && status != "cancelled"))
        }
    }
    editingStep?.let { step ->
        EditStepDateDialog(step, onSignedOut, onDismiss = { editingStep = null }) { date, note ->
            changed(repo.correctTradeImportStep(session, d.companyId, d.id, step.key, date, note))
        }
    }
    if (arriving) {
        ConfirmDialog(stringResource(R.string.mgr_goods_arrived), x.arriveText, stringResource(R.string.mgr_goods_arrived), onSignedOut, onDismiss = { arriving = false }) {
            changed(repo.tradeImportArrived(session, d.companyId, d.id))
        }
    }
    if (editingShipment) {
        ShipmentDialog(t, onSignedOut, onDismiss = { editingShipment = false }) { body ->
            changed(repo.tradeImportLogistics(session, d.companyId, d.id, body))
        }
    }
    uploadKind?.let { kind ->
        UploadDialog(
            title = stringResource(R.string.mgr_upload_paper),
            kinds = x.paperKinds,
            startKind = kind.ifBlank { x.paperKinds.firstOrNull()?.key },
            onSignedOut = onSignedOut,
            onDismiss = { uploadKind = null },
        ) { k, name, mime, bytes, label ->
            changed(repo.uploadTradeImportPaper(session, d.companyId, d.id, k ?: "other", name, mime, bytes, label))
        }
    }
}

/** A paper key of a step: PI / PL from the ERP, a paid-by choice, or an uploaded kind. */
@Composable
private fun paperLabel(key: String, kinds: List<Choice>): String = when (key) {
    "pi" -> stringResource(R.string.mgr_paper_pi)
    "pl" -> stringResource(R.string.mgr_paper_pl)
    "ci" -> stringResource(R.string.mgr_paper_ci)
    "payment" -> stringResource(R.string.mgr_payment_route)
    "bank_letter" -> stringResource(R.string.wh_bank_letter_title)
    else -> kinds.firstOrNull { it.key == key }?.label ?: key
}

private fun paperDone(key: String, t: TradeImport): Boolean = when (key) {
    "pi", "pl", "ci" -> t.detail.documents.firstOrNull { it.type == key }?.ready == true
    "payment" -> t.detail.paymentRoute != null
    "bank_letter" -> t.detail.bankLetter?.made == true
    else -> t.detail.attachments.any { it.kind == key }
}

@Composable
private fun StepLine(step: WarehouseFlowStep, paperLabel: @Composable (String) -> String, paperDone: (String) -> Boolean, onPaper: (String) -> Unit, onEditDate: (() -> Unit)? = null) {
    Row(verticalAlignment = Alignment.Top) {
        Box(
            Modifier.size(28.dp).clip(CircleShape).background(
                when {
                    step.done -> Tint.Mint.bg
                    step.current -> Staff.Lime
                    else -> Staff.PageSoft
                },
            ),
            contentAlignment = Alignment.Center,
        ) {
            if (step.done) Icon(Icons.Outlined.Check, null, tint = Tint.Mint.fg, modifier = Modifier.size(16.dp))
            else Text(step.stepNumber.toString(), style = staffText(12.sp, FontWeight.Bold))
        }
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            Text(step.label, style = staffText(14.sp, if (step.current) FontWeight.Bold else FontWeight.Medium, if (step.done || step.current) Staff.Ink else Staff.Muted))
            listOfNotNull(step.changedBy, step.changedAt?.take(16)).takeIf { it.isNotEmpty() }?.let {
                Text(it.joinToString(" · "), style = staffText(11.5.sp, FontWeight.Normal, Staff.Muted))
            }
            step.note?.takeIf { it.isNotBlank() }?.let { Text(it, style = staffText(12.sp, FontWeight.Normal, Staff.Muted)) }
            if (onEditDate != null) {
                Spacer(Modifier.height(6.dp))
                Box(Modifier.clip(RoundedCornerShape(14.dp)).background(Staff.PageSoft).clickable(onClick = onEditDate).padding(horizontal = 10.dp, vertical = 6.dp)) {
                    Text(stringResource(R.string.wh_edit_date_btn), style = staffText(12.sp, FontWeight.SemiBold))
                }
            }
            if (step.papers.isNotEmpty()) {
                Spacer(Modifier.height(6.dp))
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    step.papers.forEach { key ->
                        val done = paperDone(key)
                        Row(
                            Modifier.clip(RoundedCornerShape(14.dp)).background(if (done) Tint.Mint.bg else Staff.PageSoft).clickable { onPaper(key) }
                                .padding(horizontal = 10.dp, vertical = 6.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            if (done) {
                                Icon(Icons.Outlined.Check, null, tint = Tint.Mint.fg, modifier = Modifier.size(14.dp))
                                Spacer(Modifier.width(4.dp))
                            }
                            Text(paperLabel(key), style = staffText(12.sp, FontWeight.SemiBold, if (done) Tint.Mint.fg else Staff.Ink))
                        }
                    }
                }
            }
        }
    }
}

// ================================================================ Shared small pieces (M3)

@Composable
internal fun Banner(text: String, tint: Tint) {
    Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(tint.bg).padding(14.dp)) {
        Text(text, style = staffText(14.sp, FontWeight.SemiBold, tint.fg))
    }
}

/** A label and its value, hidden when the value is empty. */
@Composable
internal fun Fact2(label: String, value: String?) {
    if (value.isNullOrBlank()) return
    Column(Modifier.fillMaxWidth().padding(vertical = 4.dp)) {
        Text(label, style = staffText(11.5.sp, FontWeight.Medium, Staff.Muted))
        Text(value, style = staffText(14.sp, FontWeight.Medium))
    }
}

@Composable
internal fun MoneyRow(label: String, amount: String, strong: Boolean = false) {
    Row(Modifier.fillMaxWidth().padding(vertical = 3.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(label, style = staffText(14.sp, if (strong) FontWeight.Bold else FontWeight.Medium), modifier = Modifier.weight(1f))
        Text(amount, style = staffText(15.sp, if (strong) FontWeight.Bold else FontWeight.SemiBold))
    }
}

/** A paper: open and share when ready, else why not (in an ⓘ). */
@Composable
internal fun PaperRow(
    title: String,
    note: String?,
    ready: Boolean,
    missing: String?,
    icon: ImageVector = Icons.Outlined.Description,
    onWord: (() -> Unit)? = null,
    onEmail: (() -> Unit)? = null,
    onGet: (share: Boolean) -> Unit,
) {
    Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            TintIcon(icon, if (ready) Tint.Sky else Tint.Plain, size = 34.dp, iconSize = 17.dp)
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Text(title, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                note?.takeIf { it.isNotBlank() }?.let { Text(it, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis) }
            }
            if (!ready) {
                StaffPill(stringResource(R.string.mgr_not_ready), Tint.Amber)
                missing?.takeIf { it.isNotBlank() }?.let { MgrTip(it) }
            }
        }
        if (ready) {
            Spacer(Modifier.height(8.dp))
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StaffActionPill(stringResource(R.string.mgr_open), strong = true) { onGet(false) }
                onWord?.let { StaffActionPill(stringResource(R.string.wh_btn_word), Tint.Mint) { it() } }
                onEmail?.let { StaffActionPill(stringResource(R.string.wh_btn_email), Tint.Amber) { it() } }
                StaffActionPill(stringResource(R.string.mgr_share), Tint.Sky) { onGet(true) }
            }
        }
    }
}

/** Corrects the day, and the note, of a step already done (owner 2026-12-26). */
@Composable
private fun EditStepDateDialog(step: WarehouseFlowStep, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (String, String?) -> Unit) {
    var date by remember { mutableStateOf(step.date.orEmpty()) }
    var note by remember { mutableStateOf(step.note.orEmpty()) }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.wh_edit_date_title, step.label), saveLabel = stringResource(R.string.mgr_save), canSave = date.isNotBlank(),
        busy = action.busy, error = action.error, onDismiss = onDismiss,
        onSave = { action.run({ save(date, note.trim().ifBlank { null }) }) { onDismiss() } },
    ) {
        MgrDateField(date, { if (it.isNotBlank()) date = it }, stringResource(R.string.mgr_date), required = true)
        MgrField(note, { note = it }, stringResource(R.string.mgr_note), minLines = 2)
    }
}

/** "Move to the next step" (or another step the journey allows, such as cancel), with its date and a note. */
@Composable
private fun MoveStepDialog(options: List<Choice>, next: String?, needsBankCopy: Boolean, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (String, String?, String?) -> Unit) {
    var status by remember { mutableStateOf(next ?: options.firstOrNull()?.key) }
    var note by remember { mutableStateOf("") }
    val today = remember { LocalDate.now().toString() }
    var date by remember { mutableStateOf(today) }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_change_step), saveLabel = stringResource(R.string.mgr_save), canSave = status != null,
        busy = action.busy, error = action.error, onDismiss = onDismiss,
        danger = status == "cancelled",
        onSave = { status?.let { s -> action.run({ save(s, note.trim().ifBlank { null }, date.takeIf { it != today && s != "cancelled" }) }) { onDismiss() } } },
    ) {
        options.forEach { o ->
            Row(
                Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(if (o.key == status) Staff.Lime else Staff.PageSoft)
                    .clickable { status = o.key }.padding(horizontal = 12.dp, vertical = 10.dp),
            ) { Text(o.label, style = staffText(13.5.sp, if (o.key == status) FontWeight.SemiBold else FontWeight.Medium)) }
        }
        if (needsBankCopy && status != "cancelled") Text(stringResource(R.string.wh_moving_without_bank_copy), style = staffText(13.sp, FontWeight.SemiBold))
        if (status != "cancelled") MgrDateField(date, { date = it }, stringResource(R.string.mgr_date))
        MgrField(note, { note = it }, stringResource(R.string.mgr_note), minLines = 2)
    }
}

/** A yes / no window with the server's own words. */
@Composable
internal fun ConfirmDialog(title: String, text: String, yes: String, onSignedOut: () -> Unit, onDismiss: () -> Unit, danger: Boolean = false, work: suspend () -> Unit) {
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = title, saveLabel = yes, canSave = true, busy = action.busy, error = action.error, danger = danger,
        onDismiss = onDismiss, onSave = { action.run({ work() }) { onDismiss() } },
    ) {
        if (text.isNotBlank()) Text(text, style = staffText(14.sp))
    }
}

/** "Edit shipment details": ports, terms, carrier, vessel, B/L, container, dates, note (the CEO window's fields). */
@Composable
private fun ShipmentDialog(t: TradeImport, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (UpdateImportLogisticsRequest) -> Unit) {
    val d = t.detail
    val lc = d.lcFile
    var loading by remember { mutableStateOf(d.portOfLoading.orEmpty()) }
    var discharge by remember { mutableStateOf(d.portOfDischarge.orEmpty()) }
    var terms by remember { mutableStateOf(d.deliveryTerms.orEmpty()) }
    var carrier by remember { mutableStateOf(lc?.carrier ?: d.shipments.firstOrNull()?.carrier.orEmpty()) }
    var vessel by remember { mutableStateOf(lc?.vesselName.orEmpty()) }
    var bl by remember { mutableStateOf(lc?.blNumber.orEmpty()) }
    var container by remember { mutableStateOf(lc?.containerNumber ?: d.shipments.firstOrNull()?.containerNumber.orEmpty()) }
    var etd by remember { mutableStateOf(lc?.etd.orEmpty()) }
    var eta by remember { mutableStateOf(d.eta ?: lc?.eta.orEmpty()) }
    var note by remember { mutableStateOf(d.note.orEmpty()) }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_edit_shipment), saveLabel = stringResource(R.string.mgr_save), canSave = true,
        busy = action.busy, error = action.error, onDismiss = onDismiss,
        onSave = {
            val body = UpdateImportLogisticsRequest(
                portOfLoading = loading.trim().ifBlank { null }, portOfDischarge = discharge.trim().ifBlank { null }, deliveryTerms = terms.trim().ifBlank { null },
                carrier = carrier.trim().ifBlank { null }, vesselName = vessel.trim().ifBlank { null }, blNumber = bl.trim().ifBlank { null },
                containerNumber = container.trim().ifBlank { null }, eta = eta.ifBlank { null }, etd = etd.ifBlank { null }, note = note.trim().ifBlank { null },
            )
            action.run({ save(body) }) { onDismiss() }
        },
    ) {
        MgrField(loading, { loading = it }, stringResource(R.string.mgr_port_of_loading))
        MgrField(discharge, { discharge = it }, stringResource(R.string.mgr_port_of_discharge))
        MgrField(terms, { terms = it }, stringResource(R.string.mgr_delivery_terms))
        MgrField(carrier, { carrier = it }, stringResource(R.string.mgr_carrier))
        MgrField(vessel, { vessel = it }, stringResource(R.string.mgr_vessel_name))
        MgrField(bl, { bl = it }, stringResource(R.string.mgr_bl_number))
        MgrField(container, { container = it }, stringResource(R.string.mgr_container_number))
        MgrDateField(etd, { etd = it }, stringResource(R.string.mgr_etd), optional = true, allowFuture = true)
        MgrDateField(eta, { eta = it }, stringResource(R.string.mgr_eta), optional = true, allowFuture = true)
        MgrField(note, { note = it }, stringResource(R.string.mgr_note), minLines = 2)
    }
}

/**
 * Upload a paper (PDF, JPG or PNG up to 10 MB, the server's rule): its kind when [kinds] is
 * given, an optional name, then the file from the phone.
 */
@Composable
internal fun UploadDialog(
    title: String,
    kinds: List<Choice>,
    startKind: String?,
    onSignedOut: () -> Unit,
    onDismiss: () -> Unit,
    upload: suspend (kind: String?, name: String, mime: String, bytes: ByteArray, label: String?) -> Unit,
) {
    var kind by remember { mutableStateOf(startKind) }
    var label by remember { mutableStateOf("") }
    var picked by remember { mutableStateOf<Triple<String, String, ByteArray>?>(null) }
    var tooBig by remember { mutableStateOf(false) }
    val action = rememberMgrAction(onSignedOut)
    val scope = rememberCoroutineScope()
    val picker = rememberFilePicker(PAPER_TYPES) { files ->
        files.firstOrNull()?.let { uri ->
            scope.launch {
                val file = uri.readPicked(10 * 1024 * 1024L, "paper.pdf", "application/pdf", guessType = true)
                tooBig = file == null
                picked = file
            }
        }
    }
    MgrDialog(
        title = title, saveLabel = stringResource(R.string.mgr_upload), canSave = picked != null && (kinds.isEmpty() || kind != null),
        busy = action.busy, error = action.error, onDismiss = onDismiss,
        onSave = { picked?.let { (name, mime, bytes) -> action.run({ upload(kind, name, mime, bytes, label.trim().ifBlank { null }) }) { onDismiss() } } },
    ) {
        if (kinds.isNotEmpty()) {
            MgrLabel(stringResource(R.string.mgr_paper_kind), required = true)
            kinds.forEach { k ->
                Row(
                    Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(if (k.key == kind) Staff.Lime else Staff.PageSoft)
                        .clickable { kind = k.key }.padding(horizontal = 12.dp, vertical = 10.dp),
                ) { Text(k.label, style = staffText(13.5.sp, if (k.key == kind) FontWeight.SemiBold else FontWeight.Medium)) }
            }
        }
        MgrField(label, { label = it }, stringResource(R.string.mgr_name_optional))
        StaffActionPill(stringResource(R.string.mgr_pick_file), Tint.Sky) { picker() }
        picked?.let { Text(it.first, style = staffText(13.sp, FontWeight.SemiBold)) }
        if (tooBig) Text(stringResource(R.string.mgr_file_too_big), style = staffText(13.sp, FontWeight.Medium, Staff.Red))
    }
}

/** What the paper picker offers: PDF, JPEG, PNG (the server checks again; at most 10 MB). */
private val PAPER_TYPES = arrayOf("application/pdf", "image/jpeg", "image/png")
