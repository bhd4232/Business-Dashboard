package com.zamzamint.ims.ui.manager

import com.zamzamint.ims.ui.desktop.*
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Draw
import androidx.compose.material.icons.outlined.ExpandLess
import androidx.compose.material.icons.outlined.ExpandMore
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.Sell
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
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
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TradeAccount
import com.zamzamint.ims.data.TradeAgainst
import com.zamzamint.ims.data.TradeChallan
import com.zamzamint.ims.data.TradeChallanBody
import com.zamzamint.ims.data.TradeChallanForm
import com.zamzamint.ims.data.TradeChallanLineBody
import com.zamzamint.ims.data.TradeChallanPreview
import com.zamzamint.ims.data.TradeChallanRow
import com.zamzamint.ims.data.TradeCustomerOption
import com.zamzamint.ims.data.TradeProductOption
import com.zamzamint.ims.data.TradeReceiveBody
import com.zamzamint.ims.data.TradeSerialOption
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.staff.CardHeader
import com.zamzamint.ims.ui.staff.HeroTile
import com.zamzamint.ims.ui.staff.LimeHeroCard
import com.zamzamint.ims.ui.staff.SectionHead
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffActionPill
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffChip
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.StaffRow
import com.zamzamint.ims.ui.staff.StaffSearch
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.staffText
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * Manager portal M2 — Sales (owner 2026-12-11, MANAGER-PORTAL-PLAN.md §3): the web Trade
 * Portal's Delivery Challans (DeliveryChallanResource, CreateDeliveryChallan,
 * ViewDeliveryChallan) in the Staff look. The sale, the money and every refusal are the
 * server's (DeliveryChallanService); the app sends what was typed and shows the answer.
 */

// ================================================================ List

/** Sales tab: the challans, newest first, with the web's search, status and "Only with due". */
@Composable
fun ManagerSalesScreen(session: Session, repo: Repository, onSignedOut: () -> Unit, onOpen: (companyId: Long, id: Long) -> Unit, onNew: () -> Unit) {
    var q by rememberSaveable { mutableStateOf("") }
    var status by rememberSaveable { mutableStateOf("all") }
    var withDue by rememberSaveable { mutableStateOf(false) }
    val company = ManagerCompany.selected
    val list = rememberPaged(
        key = listOf(q, status, withDue, company),
        reload = 0,
        fetch = { page -> repo.tradeChallans(session, ManagerCompany.selected, status, withDue, q, page) },
        rowsOf = { it.rows },
        moreOf = { it.hasMore },
        onSignedOut = onSignedOut,
    )
    val head = list.head
    val cols = desktopColumns(minCell = 360.dp, max = 3)
    ManagerFrame(
        session, stringResource(R.string.mgr_nav_sales), stringResource(R.string.mgr_sales_b), onBack = null,
        actions = { StaffActionPill("+ " + stringResource(R.string.mgr_new_challan), strong = true, onClick = onNew) },
    ) {
        LazyColumn(
            Modifier.fillMaxSize(),
            contentPadding = androidx.compose.foundation.layout.PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    if (head != null) ManagerCompanyTabs(head.companies, head.companyId) { ManagerCompany.selected = it }
                    MgrSearchBar(search = { StaffSearch(q, { q = it }, stringResource(R.string.mgr_search_challans)) }) {
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            StaffChip(stringResource(R.string.mgr_all), status == "all") { status = "all" }
                            StaffChip(stringResource(R.string.mgr_status_given), status == "given") { status = "given" }
                            StaffChip(stringResource(R.string.mgr_status_cancelled), status == "cancelled") { status = "cancelled" }
                            StaffChip(stringResource(R.string.mgr_only_with_due), withDue) { withDue = !withDue }
                        }
                    }
                }
            }
            mgrGridItems(list.rows, cols, key = { it.id }) { row -> ChallanRow(row, head?.currency ?: "BDT") { onOpen(head?.companyId ?: 0, row.id) } }
            if (!list.loading && list.error == null && head != null && list.rows.isEmpty()) {
                item {
                    StaffRow(Icons.AutoMirrored.Outlined.ReceiptLong, Tint.Plain, stringResource(R.string.mgr_no_challan_yet), stringResource(R.string.mgr_no_challan_note), onClick = onNew, titleMaxLines = 2)
                }
            }
            item { PagedFooter(list) }
        }
    }
}

@Composable
private fun ChallanRow(row: TradeChallanRow, currency: String, onClick: () -> Unit) {
    val cancelled = row.status == "cancelled"
    StaffRow(
        Icons.AutoMirrored.Outlined.ReceiptLong,
        if (cancelled) Tint.Plain else if (isPositive(row.due)) Tint.Amber else Tint.Mint,
        title = row.buyerName,
        note = listOf(stringResource(R.string.mgr_sl_no, row.number), row.dateText, Money.full(row.total, currency)).filter { it.isNotBlank() }.joinToString(" · "),
        onClick = onClick,
        showArrow = false,
    ) {
        Spacer(Modifier.width(8.dp))
        when {
            cancelled -> StaffPill(stringResource(R.string.mgr_status_cancelled), Tint.Plain)
            isPositive(row.due) -> StaffPill(Money.full(row.due, currency), Tint.Amber)
            else -> StaffPill(stringResource(R.string.mgr_status_given), Tint.Mint)
        }
    }
}

// ================================================================ New challan

/** One line of the challan form (a Repeater row on the web). */
@Stable
private class LineState {
    var productId by mutableStateOf<Long?>(null)
    var productLabel by mutableStateOf<String?>(null)
    var description by mutableStateOf("")
    var quantity by mutableStateOf("1")
    var unit by mutableStateOf("")
    var price by mutableStateOf("")
    var remarks by mutableStateOf("")

    fun body() = TradeChallanLineBody(
        productId = productId,
        description = description.trim().ifBlank { null },
        quantity = quantity.trim().toIntOrNull(),
        unit = unit.trim().ifBlank { null },
        unitPrice = price.trim().ifBlank { null },
        remarks = remarks.trim().ifBlank { null },
    )
}

/**
 * New Delivery Challan = the web form (DeliveryChallanResource::form()) section by section:
 * challan and buyer, goods (lines), money, signed by. The total and the due are the
 * server's (preview); "Save challan" makes the sale and opens the challan.
 */
@Composable
fun ManagerNewChallanScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit, onSaved: (companyId: Long, id: Long) -> Unit) {
    ManagerFrame(session, stringResource(R.string.mgr_new_challan_a), stringResource(R.string.mgr_new_challan_b), onBack, maxWidth = MgrWidth.Detail) {
        Loadable(load = { repo.tradeChallanForm(session, ManagerCompany.selected) }, onSignedOut = onSignedOut) { form ->
            ChallanForm(session, repo, form, onSignedOut, onSaved)
        }
    }
}

@Composable
private fun ChallanForm(session: Session, repo: Repository, form: TradeChallanForm, onSignedOut: () -> Unit, onSaved: (Long, Long) -> Unit) {
    val cur = form.currency
    var number by remember { mutableStateOf(form.challanNumber) }
    var date by remember { mutableStateOf(form.challanDate.ifBlank { LocalDate.now().toString() }) }
    var customer by remember { mutableStateOf<TradeCustomerOption?>(null) }
    var buyerName by remember { mutableStateOf("") }
    var buyerPhone by remember { mutableStateOf("") }
    var buyerAddress by remember { mutableStateOf("") }
    val lines = remember { mutableStateListOf(LineState()) }
    var advance by remember { mutableStateOf("0") }
    var advanceDate by remember { mutableStateOf("") }
    var advanceNote by remember { mutableStateOf("") }
    var cash by remember { mutableStateOf("0") }
    var cashDate by remember { mutableStateOf("") }
    var account by remember { mutableStateOf<Long?>(null) }
    var chequeNumber by remember { mutableStateOf("") }
    var chequeBank by remember { mutableStateOf("") }
    var dueTerms by remember { mutableStateOf("") }
    var signedOpen by remember { mutableStateOf(false) }
    var authName by remember { mutableStateOf(form.authorisedName.orEmpty()) }
    var authDesignation by remember { mutableStateOf(form.authorisedDesignation.orEmpty()) }
    var authPhone by remember { mutableStateOf(form.authorisedPhone.orEmpty()) }
    var note by remember { mutableStateOf("") }
    var pickCustomer by remember { mutableStateOf(false) }
    var pickProductFor by remember { mutableStateOf<LineState?>(null) }
    var preview by remember { mutableStateOf(TradeChallanPreview()) }
    val save = rememberMgrAction(onSignedOut)
    val toast = rememberToast()

    fun body() = TradeChallanBody(
        challanNumber = number.trim(), challanDate = date, customerId = customer?.id,
        buyerName = buyerName.trim(), buyerPhone = buyerPhone.trim().ifBlank { null }, buyerAddress = buyerAddress.trim().ifBlank { null },
        items = lines.map { it.body() },
        advanceAmount = advance.trim().ifBlank { "0" }, advanceDate = advanceDate.ifBlank { null }, advanceNote = advanceNote.trim().ifBlank { null },
        cashAmount = cash.trim().ifBlank { "0" }, cashDate = cashDate.ifBlank { null }, paymentAccountId = account,
        chequeNumber = chequeNumber.trim().ifBlank { null }, chequeBank = chequeBank.trim().ifBlank { null }, dueTerms = dueTerms.trim().ifBlank { null },
        authorisedName = authName.trim().ifBlank { null }, authorisedDesignation = authDesignation.trim().ifBlank { null },
        authorisedPhone = authPhone.trim().ifBlank { null }, note = note.trim().ifBlank { null },
    )

    // The web form's live "Total price" and "Due" lines, from the server (the app adds nothing up).
    val previewKey = lines.joinToString("|") { "${it.quantity}x${it.price}" } + "|$advance|$cash"
    LaunchedEffect(previewKey) {
        kotlinx.coroutines.delay(500)
        runCatching { repo.tradeChallanPreview(session, form.companyId, body()) }.onSuccess { preview = it }
    }

    val desk = isDesktop()
    // ---- Challan and buyer
    val buyerCard: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.Outlined.Person, stringResource(R.string.mgr_challan_and_buyer))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                MgrPair(
                    first = { m -> MgrField(number, { number = it }, stringResource(R.string.mgr_challan_sl_no), tip = stringResource(R.string.mgr_tip_challan_no), required = true, modifier = m) },
                    second = { m -> MgrDateField(date, { date = it.ifBlank { date } }, stringResource(R.string.mgr_date), required = true, modifier = m) },
                )
                MgrPickField(
                    stringResource(R.string.mgr_buyer_from_list), customer?.name, stringResource(R.string.mgr_pick_buyer),
                    tip = stringResource(R.string.mgr_tip_buyer_from_list), onClear = { customer = null },
                ) { pickCustomer = true }
                MgrPair(
                    first = { m -> MgrField(buyerName, { buyerName = it }, stringResource(R.string.mgr_buyer_name), required = true, modifier = m) },
                    second = { m -> MgrField(buyerPhone, { buyerPhone = it }, stringResource(R.string.mgr_phone), keyboard = KeyboardType.Phone, modifier = m) },
                )
                MgrField(buyerAddress, { buyerAddress = it }, stringResource(R.string.mgr_address), minLines = 2)
            }
        }
    }

    // ---- Goods
    val goodsCard: @Composable () -> Unit = {
        StaffCard {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) { CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.mgr_goods)) }
                MgrTip(stringResource(R.string.mgr_tip_goods))
            }
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                lines.forEachIndexed { index, line ->
                    Column(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(Staff.PageSoft).padding(12.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(stringResource(R.string.mgr_line_n, index + 1), style = staffText(13.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                            if (lines.size > 1) {
                                Icon(
                                    Icons.Outlined.Delete, stringResource(R.string.mgr_remove_line), tint = Staff.Muted,
                                    modifier = Modifier.size(22.dp).clickable { lines.remove(line) },
                                )
                            }
                        }
                        MgrPickField(
                            stringResource(R.string.mgr_item_from_stock), line.productLabel, stringResource(R.string.mgr_pick_item),
                            onClear = { line.productId = null; line.productLabel = null },
                        ) { pickProductFor = line }
                        MgrField(line.description, { line.description = it }, stringResource(R.string.mgr_description_of_goods), minLines = 2, required = true)
                        if (desk) {
                            // One line of four short fields on a desktop.
                            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                                MgrField(line.quantity, { line.quantity = it }, stringResource(R.string.mgr_quantity), keyboard = KeyboardType.Number, modifier = Modifier.weight(0.8f))
                                MgrField(line.unit, { line.unit = it }, stringResource(R.string.mgr_unit), hint = stringResource(R.string.mgr_unit_hint), modifier = Modifier.weight(0.8f))
                                MgrField(line.price, { line.price = it }, stringResource(R.string.mgr_price_per_unit), keyboard = KeyboardType.Decimal, modifier = Modifier.weight(1f))
                                MgrField(line.remarks, { line.remarks = it }, stringResource(R.string.mgr_remarks), modifier = Modifier.weight(1.4f))
                            }
                        } else {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MgrField(line.quantity, { line.quantity = it }, stringResource(R.string.mgr_quantity), keyboard = KeyboardType.Number, modifier = Modifier.weight(1f))
                            MgrField(line.unit, { line.unit = it }, stringResource(R.string.mgr_unit), hint = stringResource(R.string.mgr_unit_hint), modifier = Modifier.weight(1f))
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MgrField(line.price, { line.price = it }, stringResource(R.string.mgr_price_per_unit), keyboard = KeyboardType.Decimal, modifier = Modifier.weight(1f))
                            MgrField(line.remarks, { line.remarks = it }, stringResource(R.string.mgr_remarks), modifier = Modifier.weight(1f))
                        }
                        }
                    }
                }
                StaffActionPill("+ " + stringResource(R.string.mgr_add_line), Tint.Sky) { lines.add(LineState()) }
                Text(stringResource(R.string.mgr_total_price_is, Money.full(preview.total, cur)), style = staffText(16.sp, FontWeight.Bold))
            }
        }
    }

    // ---- Money
    val moneyCard: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.Outlined.Payments, stringResource(R.string.mgr_money))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                MgrPair(
                    first = { m -> MgrField(advance, { advance = it }, stringResource(R.string.mgr_advance), keyboard = KeyboardType.Decimal, modifier = m) },
                    second = { m -> MgrDateField(advanceDate, { advanceDate = it }, stringResource(R.string.mgr_advance_date), optional = true, modifier = m) },
                )
                MgrField(advanceNote, { advanceNote = it }, stringResource(R.string.mgr_advance_note), hint = stringResource(R.string.mgr_advance_note_hint))
                MgrPair(
                    first = { m -> MgrField(cash, { cash = it }, stringResource(R.string.mgr_cash_paid), keyboard = KeyboardType.Decimal, modifier = m) },
                    second = { m -> MgrDateField(cashDate, { cashDate = it }, stringResource(R.string.mgr_cash_paid_date), optional = true, modifier = m) },
                )
                val paid = (advance.toBigDecimalOrNull()?.signum() ?: 0) > 0 || (cash.toBigDecimalOrNull()?.signum() ?: 0) > 0
                MgrAccountPicker(form.accounts, account, { account = it }, tip = stringResource(R.string.mgr_tip_where_money_went), required = paid)
                Text(stringResource(R.string.mgr_due_is, Money.full(preview.due, cur)), style = staffText(16.sp, FontWeight.Bold))
                MgrPair(
                    first = { m -> MgrField(chequeNumber, { chequeNumber = it }, stringResource(R.string.mgr_cheque_no), modifier = m) },
                    second = { m -> MgrField(chequeBank, { chequeBank = it }, stringResource(R.string.mgr_cheque_bank), modifier = m) },
                )
                MgrField(dueTerms, { dueTerms = it }, stringResource(R.string.mgr_due_terms), hint = stringResource(R.string.mgr_due_terms_hint), minLines = 2)
            }
        }
    }

    // ---- Signed by (closed at first, as on the web)
    val signedCard: @Composable () -> Unit = {
        StaffCard {
            Row(Modifier.fillMaxWidth().clickable(role = androidx.compose.ui.semantics.Role.Button) { signedOpen = !signedOpen }, verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) { CardHeader(Icons.Outlined.Draw, stringResource(R.string.mgr_signed_by)) }
                Icon(if (signedOpen) Icons.Outlined.ExpandLess else Icons.Outlined.ExpandMore, null, tint = Staff.Muted)
            }
            // Opens and closes smoothly: height and fade together (accordion, Motion tokens 2026-12-30).
            androidx.compose.animation.AnimatedVisibility(
                signedOpen,
                enter = androidx.compose.animation.expandVertically(com.zamzamint.ims.ui.theme.Motion.move(com.zamzamint.ims.ui.theme.Motion.Tab)) +
                    androidx.compose.animation.fadeIn(com.zamzamint.ims.ui.theme.Motion.enter(com.zamzamint.ims.ui.theme.Motion.Tab)),
                exit = androidx.compose.animation.shrinkVertically(com.zamzamint.ims.ui.theme.Motion.move(com.zamzamint.ims.ui.theme.Motion.Menu)) +
                    androidx.compose.animation.fadeOut(com.zamzamint.ims.ui.theme.Motion.exit(com.zamzamint.ims.ui.theme.Motion.Quick)),
            ) {
              Column {
                Spacer(Modifier.height(8.dp))
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    MgrPair(
                        first = { m -> MgrField(authName, { authName = it }, stringResource(R.string.mgr_name), modifier = m) },
                        second = { m -> MgrField(authDesignation, { authDesignation = it }, stringResource(R.string.mgr_designation), modifier = m) },
                    )
                    MgrField(authPhone, { authPhone = it }, stringResource(R.string.mgr_phone), keyboard = KeyboardType.Phone)
                    MgrField(note, { note = it }, stringResource(R.string.mgr_note), minLines = 2)
                }
              }
            }
        }
    }

    val saveBlock: @Composable () -> Unit = {
        save.error?.let { Text(com.zamzamint.ims.ui.auth.errorText(it), style = staffText(14.sp, FontWeight.Medium, Staff.Red)) }
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            if (save.busy) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
            else StaffActionPill(stringResource(R.string.mgr_save_challan), strong = true, enabled = number.isNotBlank() && buyerName.isNotBlank()) {
                save.run({ repo.saveTradeChallan(session, form.companyId, body()) }) { r ->
                    toast(r.message)
                    onSaved(r.challan.companyId, r.challan.id)
                }
            }
        }
    }

    if (desk) {
        // Desktop: the challan and its goods on the left; the money, signer and Save on the right.
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp)) {
            MgrSplit(
                side = 420.dp,
                main = {
                    if (form.companies.size > 1) StaffPill(form.companyName, white = true, height = 28.dp)
                    buyerCard()
                    goodsCard()
                },
                aside = {
                    moneyCard()
                    signedCard()
                    saveBlock()
                },
            )
        }
    } else {
    Column(
        Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        if (form.companies.size > 1) StaffPill(form.companyName, white = true, height = 28.dp)
        buyerCard()
        goodsCard()
        moneyCard()
        signedCard()
        saveBlock()
    }
    }

    if (pickCustomer) {
        MgrPickerDialog(
            stringResource(R.string.mgr_buyer_from_list), form.customers, labelOf = { it.name }, noteOf = { it.phone },
            onPick = { c ->
                // As the web form: choosing a buyer fills the name, phone and address.
                customer = c
                buyerName = c.name
                buyerPhone = c.phone.orEmpty()
                buyerAddress = c.address.orEmpty()
                pickCustomer = false
            },
            onDismiss = { pickCustomer = false },
        )
    }
    pickProductFor?.let { line ->
        MgrPickerDialog(
            stringResource(R.string.mgr_item_from_stock), form.products, labelOf = { it.label.ifBlank { it.name } },
            onPick = { p: TradeProductOption ->
                // As the web form: the item's name and unit go in when those boxes are empty.
                line.productId = p.id
                line.productLabel = p.label.ifBlank { p.name }
                if (line.description.isBlank()) line.description = p.name
                if (line.unit.isBlank()) line.unit = p.unit.orEmpty()
                pickProductFor = null
            },
            onDismiss = { pickProductFor = null },
        )
    }
}

// ================================================================ One challan

/**
 * One challan = the web's ViewDeliveryChallan: the paper (buyer, goods, money), then its
 * buttons on the web's conditions: Print / Share (the server's PDF), Receive money, Serial
 * numbers, Cancel challan.
 */
@Composable
fun ManagerChallanScreen(session: Session, repo: Repository, companyId: Long, id: Long, onBack: () -> Unit, onSignedOut: () -> Unit) {
    var shown by remember { mutableStateOf<TradeChallan?>(null) }
    ManagerFrame(session, stringResource(R.string.mgr_challan_a), shown?.number ?: "", onBack, maxWidth = MgrWidth.Detail) {
        Loadable(load = { repo.tradeChallan(session, companyId, id) }, onSignedOut = onSignedOut) { loaded ->
            LaunchedEffect(loaded) { shown = loaded }
            ChallanBody(session, repo, shown ?: loaded, onSignedOut, onChanged = { shown = it })
        }
    }
}

@Composable
private fun ChallanBody(session: Session, repo: Repository, c: TradeChallan, onSignedOut: () -> Unit, onChanged: (TradeChallan) -> Unit) {
    val cur = c.currency
    val pdf = rememberMgrPdf(onSignedOut)
    var receiving by remember { mutableStateOf(false) }
    var serials by remember { mutableStateOf(false) }
    var cancelling by remember { mutableStateOf(false) }
    val toast = rememberToast()
    val download: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadTradeChallanPdf(session, c.companyId, c.id, c.number) }

    val desk = isDesktop()
    val cancelledBanner: @Composable () -> Unit = {
        c.cancelledText?.let { text ->
            Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(Tint.Rose.bg).padding(14.dp)) {
                Text(text, style = staffText(14.sp, FontWeight.SemiBold, Tint.Rose.fg))
            }
        }
    }

    // The page's one lime card: what the buyer still owes.
    val hero: @Composable () -> Unit = {
        LimeHeroCard(
            icon = Icons.Outlined.Payments,
            title = stringResource(R.string.mgr_due_now),
            note = listOfNotNull(c.dateText.takeIf { it.isNotBlank() }, stringResource(R.string.mgr_sl_no, c.number)).joinToString(" · "),
            amount = Money.full(c.dueNow, cur),
            tiles = listOf(
                HeroTile(stringResource(R.string.mgr_total_price), Money.full(c.total, cur), Icons.Outlined.Sell),
                HeroTile(stringResource(R.string.mgr_received), Money.full(c.paidSoFar, cur), Icons.Outlined.Payments),
            ),
        )
    }

    // The web page's buttons (they wrap on a desktop's side column).
    val buttons: @Composable () -> Unit = {
        MgrButtonRow {
            StaffActionPill(stringResource(R.string.mgr_print), strong = true, enabled = !pdf.busy()) { pdf.open(download) }
            StaffActionPill(stringResource(R.string.mgr_share), Tint.Sky, enabled = !pdf.busy()) { pdf.share(download) }
            if (c.can.receive) StaffActionPill(stringResource(R.string.mgr_receive_money), Tint.Mint) { receiving = true }
            if (c.can.serials) StaffActionPill(stringResource(R.string.mgr_serials), Tint.Plain) { serials = true }
            if (c.can.cancel) StaffActionPill(stringResource(R.string.mgr_cancel_challan), Tint.Rose) { cancelling = true }
            if (pdf.busy()) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(22.dp))
        }
    }

    // Buyer.
    val buyerCard: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.Outlined.Person, stringResource(R.string.mgr_buyer_name))
            Spacer(Modifier.height(8.dp))
            Fact(stringResource(R.string.mgr_buyer_name), c.buyerName)
            Fact(stringResource(R.string.mgr_date), c.dateText)
            c.buyerPhone?.takeIf { it.isNotBlank() }?.let { Fact(stringResource(R.string.mgr_phone), it) }
            c.buyerAddress?.takeIf { it.isNotBlank() }?.let { Fact(stringResource(R.string.mgr_address), it) }
        }
    }

    // Goods.
    val goodsCard: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.mgr_goods))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                c.items.forEach { item ->
                    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(12.dp), verticalAlignment = Alignment.Top) {
                        Column(Modifier.weight(1f)) {
                            Text(item.description, style = staffText(14.sp, FontWeight.SemiBold))
                            item.remarks?.takeIf { it.isNotBlank() }?.let { Text(it, style = staffText(12.sp, FontWeight.Normal, Staff.Muted)) }
                            if (item.unitPrice != null && item.lineTotal != null) {
                                Text(stringResource(R.string.mgr_price_line, Money.full(item.unitPrice, cur), item.quantity.toString(), Money.full(item.lineTotal, cur)), style = staffText(12.sp, FontWeight.Normal, Staff.Muted))
                            }
                            item.serials?.let { Text(stringResource(R.string.mgr_serials_line, it), style = staffText(12.sp, FontWeight.Medium, Tint.Sky.fg)) }
                        }
                        Spacer(Modifier.width(8.dp))
                        StaffPill(listOfNotNull(item.quantity.toString(), item.unit).joinToString(" "), Tint.Plain, white = true)
                    }
                }
            }
        }
    }

    // Money.
    val moneyCard: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.Outlined.Payments, stringResource(R.string.mgr_money))
            Spacer(Modifier.height(8.dp))
            MoneyLine(stringResource(R.string.mgr_total_price), null, Money.full(c.total, cur))
            c.payments.forEach { p ->
                MoneyLine(
                    (if (p.kind == "advance") stringResource(R.string.mgr_advance) else stringResource(R.string.mgr_received)) + " · " + p.dateText,
                    p.note,
                    Money.full(p.amount, cur),
                )
            }
            MoneyLine(stringResource(R.string.mgr_due_now), null, Money.full(c.dueNow, cur), strong = true)
            c.chequeNumber?.takeIf { it.isNotBlank() }?.let { Fact(stringResource(R.string.mgr_cheque_no), listOfNotNull(it, c.chequeBank).joinToString(" ")) }
            c.dueTerms?.takeIf { it.isNotBlank() }?.let { Fact(stringResource(R.string.mgr_due_terms), it) }
        }
    }

    val signedCard: @Composable () -> Unit = {
        val signer = listOfNotNull(c.authorisedName, c.authorisedDesignation, c.authorisedPhone).filter { it.isNotBlank() }
        if (signer.isNotEmpty() || !c.note.isNullOrBlank()) {
            StaffCard {
                CardHeader(Icons.Outlined.Draw, stringResource(R.string.mgr_signed_by))
                Spacer(Modifier.height(8.dp))
                if (signer.isNotEmpty()) Text(signer.joinToString("\n"), style = staffText(14.sp))
                c.note?.takeIf { it.isNotBlank() }?.let { Fact(stringResource(R.string.mgr_note), it) }
            }
        }
    }

    if (desk) {
        // Desktop: the paper (buyer, goods, signer) on the left; the due, buttons and money on the right.
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp)) {
            MgrSplit(
                side = 400.dp,
                asideFirst = true,
                main = {
                    cancelledBanner()
                    buyerCard()
                    goodsCard()
                    signedCard()
                },
                aside = {
                    hero()
                    buttons()
                    moneyCard()
                },
            )
        }
    } else {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        cancelledBanner()
        hero()
        buttons()
        buyerCard()
        goodsCard()
        moneyCard()
        signedCard()
    }
    }

    MgrPdfError(pdf)

    if (receiving) {
        ReceiveMoneyDialog(
            title = stringResource(R.string.mgr_receive_money),
            dueText = stringResource(R.string.mgr_due_now_is, Money.full(c.dueNow, cur)),
            against = emptyList(),
            accounts = c.accounts,
            onSignedOut = onSignedOut,
            onDismiss = { receiving = false },
            save = { body -> repo.receiveOnTradeChallan(session, c.companyId, c.id, body).also { toast(it.message); onChanged(it.challan) } },
        )
    }
    if (serials) {
        SerialsDialog(c.serialOptions, onSignedOut, onDismiss = { serials = false }) { ids ->
            repo.setTradeChallanSerials(session, c.companyId, c.id, ids).also { toast(it.message); onChanged(it.challan) }
        }
    }
    if (cancelling) {
        CancelDialog(c.cancelWarning.orEmpty(), onSignedOut, onDismiss = { cancelling = false }) { reason ->
            repo.cancelTradeChallan(session, c.companyId, c.id, reason).also { toast(it.message); onChanged(it.challan) }
        }
    }
}

@Composable
private fun Fact(label: String, value: String) {
    Column(Modifier.fillMaxWidth().padding(vertical = 4.dp)) {
        Text(label, style = staffText(11.5.sp, FontWeight.Medium, Staff.Muted))
        Text(value, style = staffText(14.sp, FontWeight.Medium))
    }
}

@Composable
private fun MoneyLine(label: String, note: String?, amount: String, strong: Boolean = false) {
    Row(Modifier.fillMaxWidth().padding(vertical = 5.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            Text(label, style = staffText(14.sp, if (strong) FontWeight.Bold else FontWeight.Medium))
            note?.takeIf { it.isNotBlank() }?.let { Text(it, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 2, overflow = TextOverflow.Ellipsis) }
        }
        Spacer(Modifier.width(8.dp))
        Text(amount, style = staffText(15.sp, if (strong) FontWeight.Bold else FontWeight.SemiBold, if (strong) Tint.Amber.fg else Staff.Ink))
    }
}

// ================================================================ Dialogs

/**
 * "Receive money" (the challan page's and the Dues page's): amount, date, where the money
 * went, note; on the Dues page also "For" (a challan with a due, or the old due).
 */
@Composable
internal fun ReceiveMoneyDialog(
    title: String,
    dueText: String?,
    against: List<TradeAgainst>,
    accounts: List<TradeAccount>,
    onSignedOut: () -> Unit,
    onDismiss: () -> Unit,
    save: suspend (TradeReceiveBody) -> Unit,
) {
    var forKey by remember { mutableStateOf(against.singleOrNull()?.key) }
    var amount by remember { mutableStateOf("") }
    var date by remember { mutableStateOf(LocalDate.now().toString()) }
    var account by remember { mutableStateOf(accounts.singleOrNull()?.id) }
    var note by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    val needsFor = against.isNotEmpty()

    MgrDialog(
        title = title,
        saveLabel = stringResource(R.string.mgr_receive_money),
        canSave = (amount.toBigDecimalOrNull()?.signum() ?: 0) > 0 && account != null && (!needsFor || forKey != null),
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        onSave = {
            action.run({ save(TradeReceiveBody(amount.trim(), date, account, note.trim().ifBlank { null }, forKey)) }) { onDismiss() }
        },
    ) {
        dueText?.let { Text(it, style = staffText(14.sp, FontWeight.SemiBold)) }
        if (needsFor) {
            MgrLabel(stringResource(R.string.mgr_for), required = true)
            against.forEach { a ->
                Row(
                    Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp))
                        .background(if (a.key == forKey) Staff.Lime else Staff.PageSoft)
                        .clickable { forKey = a.key }
                        .padding(horizontal = 12.dp, vertical = 10.dp),
                ) { Text(a.label, style = staffText(13.5.sp, if (a.key == forKey) FontWeight.SemiBold else FontWeight.Medium)) }
            }
        }
        MgrField(amount, { amount = it }, stringResource(R.string.mgr_amount), keyboard = KeyboardType.Decimal, required = true)
        MgrDateField(date, { if (it.isNotBlank()) date = it }, stringResource(R.string.mgr_date), required = true)
        MgrAccountPicker(accounts, account, { account = it })
        MgrField(note, { note = it }, stringResource(R.string.mgr_note), hint = stringResource(R.string.mgr_note_cheque_hint))
    }
}

/** "Serial numbers": which machines left with this challan (the web's checkbox list). */
@Composable
private fun SerialsDialog(options: List<TradeSerialOption>, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (List<Long>) -> Unit) {
    val chosen = remember { mutableStateListOf<Long>().apply { addAll(options.filter { it.chosen }.map { it.id }) } }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_serials),
        saveLabel = stringResource(R.string.mgr_save),
        canSave = true,
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        onSave = { action.run({ save(chosen.toList()) }) { onDismiss() } },
    ) {
        MgrLabel(stringResource(R.string.mgr_serials_left_with))
        options.forEach { o ->
            Row(
                Modifier.fillMaxWidth().clickable { if (o.id in chosen) chosen.remove(o.id) else chosen.add(o.id) },
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Checkbox(
                    checked = o.id in chosen,
                    onCheckedChange = { on -> if (on) chosen.add(o.id) else chosen.remove(o.id) },
                    colors = CheckboxDefaults.colors(checkedColor = Staff.Ink),
                )
                Text(o.label, style = staffText(13.5.sp, FontWeight.Medium))
            }
        }
    }
}

/** "Cancel challan": the web's warning, then why (at least 5 letters, as the web). */
@Composable
private fun CancelDialog(warning: String, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (String) -> Unit) {
    var reason by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_cancel_challan),
        saveLabel = stringResource(R.string.mgr_cancel_challan),
        canSave = reason.trim().length >= 5,
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        danger = true,
        onSave = { action.run({ save(reason.trim()) }) { onDismiss() } },
    ) {
        if (warning.isNotBlank()) Text(warning, style = staffText(14.sp, FontWeight.Medium))
        MgrField(reason, { reason = it }, stringResource(R.string.mgr_why), minLines = 2, required = true)
    }
}
