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
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.MenuBook
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.ChevronLeft
import androidx.compose.material.icons.outlined.ChevronRight
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.PhoneAndroid
import androidx.compose.material.icons.outlined.Savings
import androidx.compose.material.icons.outlined.Scale
import androidx.compose.material.icons.outlined.Store
import androidx.compose.material3.Icon
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.SideEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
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
import com.zamzamint.ims.data.TradeBookDay
import com.zamzamint.ims.data.TradeBookLine
import com.zamzamint.ims.data.TradeBookMonth
import com.zamzamint.ims.data.TradeCashBook
import com.zamzamint.ims.data.TradeCostBody
import com.zamzamint.ims.data.TradeCostKind
import com.zamzamint.ims.data.TradeKind
import com.zamzamint.ims.data.TradeMoneyAccount
import com.zamzamint.ims.data.TradeMoneyAccountBody
import com.zamzamint.ims.data.TradeMoveMoneyBody
import com.zamzamint.ims.data.TradePaySupplierBody
import com.zamzamint.ims.data.TradeSupplierPick
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.staff.BigNumber
import com.zamzamint.ims.ui.staff.CardHeader
import com.zamzamint.ims.ui.staff.CircleButton
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffActionPill
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffChip
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.StaffRow
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.StatBento
import com.zamzamint.ims.ui.staff.TintIcon
import com.zamzamint.ims.ui.staff.staffText
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.nowMillis

/*
 * Manager portal M4 — Cash and bank accounts, Cash book, Balance sheet (MANAGER-PORTAL-PLAN.md
 * §3): the web Trade Portal's MoneyAccountResource, CashBook and BalanceSheet pages in the Staff
 * look. Every figure, the day shown and the back / forward days come from the server
 * (TradeCashBookService, TradeMoneyAccountService); the app adds nothing up.
 */

private fun accountIcon(type: String): ImageVector = when (type) {
    "bank" -> Icons.Outlined.AccountBalance
    "mobile_banking" -> Icons.Outlined.PhoneAndroid
    else -> Icons.Outlined.Payments
}

private fun accountTint(type: String): Tint = when (type) {
    "bank" -> Tint.Sky
    "mobile_banking" -> Tint.Lavender
    else -> Tint.Mint
}

/** "Where the money went / came from": the cash and bank accounts as chips, or the web's callout. */
@Composable
private fun AccountChips(label: String, accounts: List<TradeAccount>, selected: Long?, onPick: (Long) -> Unit) {
    Column {
        MgrLabel(label, required = true)
        if (accounts.isEmpty()) {
            Text(stringResource(R.string.mgr_no_account_yet), style = staffText(13.sp, FontWeight.Medium, Tint.Amber.fg))
        } else {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                accounts.forEach { a -> StaffChip(a.name, a.id == selected) { onPick(a.id) } }
            }
        }
    }
}

// ================================================================ Cash and bank accounts

/** Cash and bank accounts: each with the money in it now; new account, edit (MoneyAccountResource). */
@Composable
fun ManagerAccountsScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit, onOpen: (ManagerDest) -> Unit) {
    var reload by remember { mutableIntStateOf(0) }
    var creating by remember { mutableStateOf(false) }
    var editing by remember { mutableStateOf<TradeMoneyAccount?>(null) }
    var types by remember { mutableStateOf<List<TradeKind>>(emptyList()) }
    var companyId by remember { mutableStateOf(0L) }
    ManagerFrame(
        session, stringResource(R.string.mgr_money_accounts_a), stringResource(R.string.mgr_money_accounts_b), onBack,
        actions = { StaffActionPill("+ " + stringResource(R.string.mgr_new_account), strong = true) { creating = true } },
    ) {
        Loadable(load = { repo.tradeAccounts(session, ManagerCompany.selected) }, onSignedOut = onSignedOut, reloadKey = listOf(ManagerCompany.selected, reload)) { list ->
            SideEffect {
                types = list.types
                companyId = list.companyId
            }
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                ManagerCompanyTabs(list.companies, list.companyId) { ManagerCompany.selected = it }
                if (list.rows.isEmpty()) {
                    StaffRow(Icons.Outlined.AccountBalanceWallet, Tint.Plain, stringResource(R.string.mgr_no_account_title), onClick = { creating = true }, titleMaxLines = 2) {
                        MgrTip(stringResource(R.string.mgr_add_accounts_first))
                    }
                }
                MgrGrid(list.rows, desktopColumns(minCell = 320.dp, max = 3)) { row ->
                    StaffCard(if (row.canEdit && isDesktop()) Modifier.handCursor() else Modifier, onClick = if (row.canEdit) ({ editing = row }) else null) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            TintIcon(accountIcon(row.type), accountTint(row.type), size = 42.dp, iconSize = 20.dp)
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(row.name, style = staffText(14.5.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                                Text(row.typeLabel, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1)
                            }
                            Spacer(Modifier.width(8.dp))
                            Column(horizontalAlignment = Alignment.End) {
                                Text(stringResource(R.string.mgr_money_in_it_now), style = staffText(11.sp, FontWeight.Medium, Staff.Muted))
                                Text(Money.full(row.balance, list.currency), style = staffText(15.sp, FontWeight.SemiBold))
                                if (!row.isActive) {
                                    Spacer(Modifier.height(4.dp))
                                    StaffPill(stringResource(R.string.mgr_not_in_use), Tint.Amber)
                                }
                            }
                        }
                    }
                }
                if (list.canCashBook) {
                    StaffRow(Icons.AutoMirrored.Outlined.MenuBook, Tint.Mint, stringResource(R.string.mgr_cash_book), onClick = { onOpen(ManagerDest.CashBook) })
                }
            }
        }
    }

    val toast = rememberToast()
    if (creating && types.isNotEmpty()) {
        AccountDialog(null, types, onSignedOut, onDismiss = { creating = false }) { body ->
            repo.saveTradeAccount(session, companyId, null, body).also { toast(it.message); reload++ }
        }
    }
    editing?.let { row ->
        AccountDialog(row, types, onSignedOut, onDismiss = { editing = null }) { body ->
            repo.saveTradeAccount(session, companyId, row.id, body).also { toast(it.message); reload++ }
        }
    }
}

/** New account / edit: name, kind (fixed once saved), the money in it when you started, in use. */
@Composable
private fun AccountDialog(row: TradeMoneyAccount?, types: List<TradeKind>, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (TradeMoneyAccountBody) -> Unit) {
    var name by remember { mutableStateOf(row?.name.orEmpty()) }
    var type by remember { mutableStateOf(row?.type ?: "cash") }
    var opening by remember { mutableStateOf(row?.openingBalance?.let(::plainAmount) ?: "0") }
    var active by remember { mutableStateOf(row?.isActive ?: true) }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = if (row == null) stringResource(R.string.mgr_new_account) else stringResource(R.string.mgr_edit_item, row.name),
        saveLabel = stringResource(R.string.mgr_save),
        canSave = name.isNotBlank() && opening.isNotBlank(),
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        onSave = {
            val body = TradeMoneyAccountBody(name.trim(), if (row == null) type else null, opening.trim(), active)
            action.run({ save(body) }) { onDismiss() }
        },
    ) {
        MgrField(name, { name = it }, stringResource(R.string.mgr_name), hint = stringResource(R.string.mgr_account_name_hint), required = true)
        Column {
            MgrLabel(stringResource(R.string.mgr_kind), tip = if (row != null) stringResource(R.string.mgr_tip_kind_locked) else null, required = true)
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                types.forEach { t -> StaffChip(t.label, t.key == type) { if (row == null) type = t.key } }
            }
        }
        MgrField(opening, { opening = it }, stringResource(R.string.mgr_opening_money), keyboard = KeyboardType.Decimal, tip = stringResource(R.string.mgr_tip_opening_money), required = true)
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(stringResource(R.string.mgr_in_use), style = staffText(14.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
            Switch(
                checked = active,
                onCheckedChange = { active = it },
                colors = SwitchDefaults.colors(checkedTrackColor = Staff.Ink, checkedThumbColor = Staff.Lime),
            )
        }
    }
}

// ================================================================ Cash book

/**
 * Cash book: one day (money at the start, every line, in, out, the end, each account) or a
 * month (kinds, costs by kind, day by day), with back / forward as the server allows, and the
 * web's four buttons: bank deposit / move money, pay a supplier, other cost, receive money.
 */
@Composable
fun ManagerCashBookScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit, onOpen: (ManagerDest) -> Unit) {
    var mode by rememberSaveable { mutableStateOf("day") }
    var date by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var window by remember { mutableStateOf<String?>(null) }
    var shown by remember { mutableStateOf<TradeCashBook?>(null) }
    ManagerFrame(session, stringResource(R.string.mgr_cash_book_a), stringResource(R.string.mgr_cash_book_b), onBack, maxWidth = MgrWidth.Detail) {
        Loadable(
            load = { repo.tradeCashBook(session, ManagerCompany.selected, mode, date) },
            onSignedOut = onSignedOut,
            reloadKey = listOf(ManagerCompany.selected, mode, date, reload),
        ) { book ->
            SideEffect { shown = book }
            CashBookBody(
                book,
                onMode = { mode = it },
                onDate = { date = it },
                onOpenDay = { d -> date = d; mode = "day" },
                onWindow = { window = it },
                onOpen = onOpen,
            )
        }
    }

    val book = shown ?: return
    val toast = rememberToast()
    val done: (String?) -> Unit = { msg -> toast(msg); reload++ }
    when (window) {
        "move" -> MoveMoneyDialog(book.accounts, onSignedOut, onDismiss = { window = null }) { body ->
            repo.tradeMoveMoney(session, book.companyId, body).also { done(it.message) }
        }
        "supplier" -> PaySupplierDialog(book.suppliers, book.accounts, onSignedOut, onDismiss = { window = null }) { body ->
            repo.tradePaySupplier(session, book.companyId, body).also { done(it.message) }
        }
        "cost" -> CostDialog(book.categories, book.accounts, onSignedOut, onDismiss = { window = null }) { body ->
            repo.tradeRecordCost(session, book.companyId, body).also { done(it.message) }
        }
    }
}

@Composable
private fun CashBookBody(
    book: TradeCashBook,
    onMode: (String) -> Unit,
    onDate: (String) -> Unit,
    onOpenDay: (String) -> Unit,
    onWindow: (String) -> Unit,
    onOpen: (ManagerDest) -> Unit,
) {
    val cur = book.currency
    val pickDate = com.zamzamint.ims.platform.rememberDatePicker { onDate(it.toString()) }
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        ManagerCompanyTabs(book.companies, book.companyId) { ManagerCompany.selected = it }

        // The web's header buttons.
        MgrButtonRow {
            StaffActionPill(stringResource(R.string.mgr_move_money), strong = true) { onWindow("move") }
            StaffActionPill(stringResource(R.string.mgr_pay_supplier), Tint.Plain) { onWindow("supplier") }
            StaffActionPill(stringResource(R.string.mgr_other_cost), Tint.Plain) { onWindow("cost") }
            if (book.canReceiveMoney) StaffActionPill(stringResource(R.string.mgr_receive_money), Tint.Mint) { onOpen(ManagerDest.ReceiveMoney) }
        }

        if (!book.hasAccounts) {
            StaffCard {
                Text(stringResource(R.string.mgr_add_accounts_first), style = staffText(14.sp, FontWeight.Medium))
                if (book.canAccounts) {
                    Spacer(Modifier.height(10.dp))
                    StaffActionPill("+ " + stringResource(R.string.mgr_money_accounts), strong = true) { onOpen(ManagerDest.MoneyAccounts) }
                }
            }
            return@Column
        }

        // Day / Month, then the date with back / forward (never past today).
        val chips: @Composable () -> Unit = {
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            StaffChip(stringResource(R.string.mgr_day), book.mode == "day") { onMode("day") }
            StaffChip(stringResource(R.string.mgr_month), book.mode == "month") { onMode("month") }
        }
        }
        val dateNav: @Composable () -> Unit = {
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            CircleButton(Icons.Outlined.ChevronLeft, stringResource(R.string.mgr_earlier), { book.prev?.let(onDate) }, size = 40.dp)
            Spacer(Modifier.width(8.dp))
            Row(
                Modifier.weight(1f).clip(RoundedCornerShape(20.dp)).background(Color.White).clickable {
                    val start = runCatching { LocalDate.parse(book.date) }.getOrDefault(LocalDate.now())
                    pickDate(start, null, com.zamzamint.ims.platform.time.LocalDate.now())
                }.padding(horizontal = 14.dp, vertical = 10.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.Center,
            ) {
                Icon(Icons.Outlined.CalendarMonth, null, tint = Staff.Muted, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(8.dp))
                Text(book.dateText, style = staffText(15.sp, FontWeight.SemiBold))
            }
            Spacer(Modifier.width(8.dp))
            if (book.next != null) CircleButton(Icons.Outlined.ChevronRight, stringResource(R.string.mgr_later), { book.next?.let(onDate) }, size = 40.dp)
            else Spacer(Modifier.size(40.dp))
        }
        }
        val desk = isDesktop()
        if (desk) {
            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) { chips() }
                Box(Modifier.width(440.dp)) { dateNav() }
            }
        } else {
            chips()
            dateNav()
        }

        if (desk) {
            book.day?.let { CashDayDesktop(it, cur) }
            book.month?.let { CashMonthDesktop(it, cur, onOpenDay) }
            return@Column
        }

        book.day?.let { day ->
            StaffCard {
                MoneyRow(stringResource(R.string.mgr_start_of_day), Money.full(day.opening, cur))
                Spacer(Modifier.height(6.dp))
                if (day.lines.isEmpty()) {
                    Text(stringResource(R.string.mgr_nothing_this_day), style = staffText(13.sp, FontWeight.Normal, Staff.Muted), modifier = Modifier.padding(vertical = 6.dp))
                }
                day.lines.forEach { BookLine(it, cur) }
                Spacer(Modifier.height(6.dp))
                MoneyRow(stringResource(R.string.mgr_money_in), Money.full(day.moneyIn, cur))
                MoneyRow(stringResource(R.string.mgr_money_out), Money.full(day.moneyOut, cur))
                MoneyRow(stringResource(R.string.mgr_end_of_day), Money.full(day.closing, cur), strong = true)
            }
            StaffCard {
                CardHeader(Icons.Outlined.AccountBalance, stringResource(R.string.mgr_each_account_end))
                Spacer(Modifier.height(8.dp))
                day.accounts.forEach { MoneyRow(it.name, Money.full(it.balance, cur)) }
            }
        }

        book.month?.let { month ->
            StaffCard {
                MoneyRow(stringResource(R.string.mgr_start_of_month), Money.full(month.opening, cur))
                month.kinds.forEach { k ->
                    Row(Modifier.fillMaxWidth().padding(vertical = 3.dp), verticalAlignment = Alignment.CenterVertically) {
                        Text(k.label, style = staffText(14.sp, FontWeight.Medium), modifier = Modifier.weight(1f))
                        Column(horizontalAlignment = Alignment.End) {
                            if (isPositive(k.moneyIn)) Text("+ " + Money.full(k.moneyIn, cur), style = staffText(14.sp, FontWeight.SemiBold, Tint.Mint.fg))
                            if (isPositive(k.moneyOut)) Text("− " + Money.full(k.moneyOut, cur), style = staffText(14.sp, FontWeight.SemiBold, Staff.Red))
                        }
                    }
                }
                Spacer(Modifier.height(6.dp))
                MoneyRow(stringResource(R.string.mgr_money_in), Money.full(month.moneyIn, cur))
                MoneyRow(stringResource(R.string.mgr_money_out), Money.full(month.moneyOut, cur))
                MoneyRow(stringResource(R.string.mgr_end_of_month), Money.full(month.closing, cur), strong = true)
            }
            if (month.costs.isNotEmpty()) {
                StaffCard {
                    CardHeader(Icons.Outlined.Store, stringResource(R.string.mgr_costs_by_kind))
                    Spacer(Modifier.height(8.dp))
                    month.costs.forEach { MoneyRow(it.name, Money.full(it.amount, cur)) }
                }
            }
            StaffCard {
                CardHeader(Icons.Outlined.CalendarMonth, stringResource(R.string.mgr_day_by_day))
                Spacer(Modifier.height(8.dp))
                if (month.days.isEmpty()) {
                    Text(stringResource(R.string.mgr_nothing_this_month), style = staffText(13.sp, FontWeight.Normal, Staff.Muted))
                }
                month.days.forEach { d ->
                    Row(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).clickable { onOpenDay(d.date) }.padding(vertical = 6.dp, horizontal = 4.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Text(d.dateText, style = staffText(14.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                        Column(horizontalAlignment = Alignment.End) {
                            Text("+ " + Money.full(d.moneyIn, cur), style = staffText(13.sp, FontWeight.SemiBold, Tint.Mint.fg))
                            Text("− " + Money.full(d.moneyOut, cur), style = staffText(13.sp, FontWeight.SemiBold, Staff.Red))
                        }
                    }
                }
            }
        }
    }
}

/** Desktop: the day's four figures as one Bento row, its lines as a table, each account beside it. */
@Composable
private fun CashDayDesktop(day: TradeBookDay, cur: String) {
    CashBento(
        listOf(
            stringResource(R.string.mgr_start_of_day) to Money.full(day.opening, cur),
            stringResource(R.string.mgr_money_in) to Money.full(day.moneyIn, cur),
            stringResource(R.string.mgr_money_out) to Money.full(day.moneyOut, cur),
            stringResource(R.string.mgr_end_of_day) to Money.full(day.closing, cur),
        ),
    )
    MgrSplit(
        side = 360.dp,
        main = {
            StaffCard {
                LedgerHead(stringResource(R.string.mgr_details), listOf(stringResource(R.string.mgr_money_in), stringResource(R.string.mgr_money_out)), column = 150.dp)
                if (day.lines.isEmpty()) {
                    Text(stringResource(R.string.mgr_nothing_this_day), style = staffText(13.sp, FontWeight.Normal, Staff.Muted), modifier = Modifier.padding(12.dp))
                }
                day.lines.forEachIndexed { i, line ->
                    if (i > 0) LedgerRule()
                    val move = line.kind == "move"
                    val inward = line.direction == "in"
                    val amount = Money.full(line.amount, cur)
                    LedgerLine(
                        line.label, line.detail,
                        figures = listOf(
                            LedgerFigure(if (inward) "+ $amount" else null, if (move) Staff.Muted else Tint.Mint.fg),
                            LedgerFigure(if (!inward) "− $amount" else null, if (move) Staff.Muted else Staff.Red),
                        ),
                        column = 150.dp,
                        labelColor = if (move) Staff.Muted else Staff.Ink,
                    )
                }
            }
        },
        aside = {
            StaffCard {
                CardHeader(Icons.Outlined.AccountBalance, stringResource(R.string.mgr_each_account_end))
                Spacer(Modifier.height(8.dp))
                day.accounts.forEach { MoneyRow(it.name, Money.full(it.balance, cur)) }
            }
        },
    )
}

/** Desktop: the month's four figures, its days as a table (a day opens it), the kinds and costs beside it. */
@Composable
private fun CashMonthDesktop(month: TradeBookMonth, cur: String, onOpenDay: (String) -> Unit) {
    CashBento(
        listOf(
            stringResource(R.string.mgr_start_of_month) to Money.full(month.opening, cur),
            stringResource(R.string.mgr_money_in) to Money.full(month.moneyIn, cur),
            stringResource(R.string.mgr_money_out) to Money.full(month.moneyOut, cur),
            stringResource(R.string.mgr_end_of_month) to Money.full(month.closing, cur),
        ),
    )
    MgrSplit(
        side = 400.dp,
        main = {
            StaffCard {
                CardHeader(Icons.Outlined.CalendarMonth, stringResource(R.string.mgr_day_by_day))
                Spacer(Modifier.height(8.dp))
                LedgerHead(stringResource(R.string.mgr_date), listOf(stringResource(R.string.mgr_money_in), stringResource(R.string.mgr_money_out)), column = 150.dp)
                if (month.days.isEmpty()) {
                    Text(stringResource(R.string.mgr_nothing_this_month), style = staffText(13.sp, FontWeight.Normal, Staff.Muted), modifier = Modifier.padding(12.dp))
                }
                month.days.forEachIndexed { i, d ->
                    if (i > 0) LedgerRule()
                    LedgerLine(
                        d.dateText, null,
                        figures = listOf(
                            LedgerFigure("+ " + Money.full(d.moneyIn, cur), Tint.Mint.fg),
                            LedgerFigure("− " + Money.full(d.moneyOut, cur), Staff.Red),
                        ),
                        column = 150.dp,
                        onClick = { onOpenDay(d.date) },
                    )
                }
            }
        },
        aside = {
            StaffCard {
                LedgerHead(stringResource(R.string.mgr_kind), listOf(stringResource(R.string.mgr_money_in), stringResource(R.string.mgr_money_out)), column = 110.dp)
                month.kinds.forEachIndexed { i, k ->
                    if (i > 0) LedgerRule()
                    LedgerLine(
                        k.label, null,
                        figures = listOf(
                            LedgerFigure(if (isPositive(k.moneyIn)) "+ " + Money.full(k.moneyIn, cur) else null, Tint.Mint.fg),
                            LedgerFigure(if (isPositive(k.moneyOut)) "− " + Money.full(k.moneyOut, cur) else null, Staff.Red),
                        ),
                        column = 110.dp,
                    )
                }
            }
            if (month.costs.isNotEmpty()) {
                StaffCard {
                    CardHeader(Icons.Outlined.Store, stringResource(R.string.mgr_costs_by_kind))
                    Spacer(Modifier.height(8.dp))
                    month.costs.forEach { MoneyRow(it.name, Money.full(it.amount, cur)) }
                }
            }
        },
    )
}

/** Desktop: the four figures of a day or month in one Bento row; the last (the end) is the lime one. */
@Composable
private fun CashBento(cells: List<Pair<String, String>>) {
    val icons = listOf(Icons.Outlined.CalendarMonth, Icons.Outlined.Payments, Icons.Outlined.Store, Icons.Outlined.AccountBalance)
    MgrBentoRow(cells.size) { i, m ->
        StatBento(cells[i].first, cells[i].second, icons[i % icons.size], lime = i == cells.lastIndex, valueSize = 24.sp, modifier = m)
    }
}

/** One line of the day: what, for whom and from which account, + in / − out (a move between own accounts is grey). */
@Composable
private fun BookLine(line: TradeBookLine, cur: String) {
    val move = line.kind == "move"
    val inward = line.direction == "in"
    Row(
        Modifier.fillMaxWidth().padding(vertical = 3.dp).clip(RoundedCornerShape(14.dp)).background(Staff.PageSoft).padding(horizontal = 10.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Text(line.label, style = staffText(13.5.sp, FontWeight.SemiBold, if (move) Staff.Muted else Staff.Ink), maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (line.detail.isNotBlank()) Text(line.detail, style = staffText(11.5.sp, FontWeight.Normal, Staff.Muted), maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.width(8.dp))
        Text(
            (if (inward) "+ " else "− ") + Money.full(line.amount, cur),
            style = staffText(14.sp, FontWeight.SemiBold, if (move) Staff.Muted else if (inward) Tint.Mint.fg else Staff.Red),
        )
    }
}

/** "Bank deposit / move money": from, to, amount, date, note (the web window). */
@Composable
private fun MoveMoneyDialog(accounts: List<TradeAccount>, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (TradeMoveMoneyBody) -> Unit) {
    var from by remember { mutableStateOf<Long?>(null) }
    var to by remember { mutableStateOf<Long?>(null) }
    var amount by remember { mutableStateOf("") }
    var date by remember { mutableStateOf(LocalDate.now().toString()) }
    var note by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_move_money),
        saveLabel = stringResource(R.string.mgr_save),
        canSave = from != null && to != null && amount.isNotBlank() && date.isNotBlank(),
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        onSave = { action.run({ save(TradeMoveMoneyBody(from, to, amount.trim(), date, note.trim().ifBlank { null })) }) { onDismiss() } },
    ) {
        AccountChips(stringResource(R.string.mgr_from_account), accounts, from) { from = it }
        AccountChips(stringResource(R.string.mgr_to_account), accounts, to) { to = it }
        MgrField(amount, { amount = it }, stringResource(R.string.mgr_amount), keyboard = KeyboardType.Decimal, required = true)
        MgrDateField(date, { date = it }, stringResource(R.string.mgr_date), required = true)
        MgrField(note, { note = it }, stringResource(R.string.mgr_note), hint = stringResource(R.string.mgr_deposit_slip_hint))
    }
}

/** "Pay a supplier": a supplier who is owed money, amount, date, paid from, note. */
@Composable
private fun PaySupplierDialog(suppliers: List<TradeSupplierPick>, accounts: List<TradeAccount>, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (TradePaySupplierBody) -> Unit) {
    var supplier by remember { mutableStateOf<TradeSupplierPick?>(null) }
    var picking by remember { mutableStateOf(false) }
    var amount by remember { mutableStateOf("") }
    var date by remember { mutableStateOf(LocalDate.now().toString()) }
    var account by remember { mutableStateOf<Long?>(null) }
    var note by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_pay_supplier),
        saveLabel = stringResource(R.string.mgr_save),
        canSave = supplier != null && account != null && amount.isNotBlank() && date.isNotBlank(),
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        onSave = { action.run({ save(TradePaySupplierBody(supplier?.id, amount.trim(), date, account, note.trim().ifBlank { null })) }) { onDismiss() } },
    ) {
        if (suppliers.isEmpty()) {
            Text(stringResource(R.string.mgr_no_supplier_owed), style = staffText(13.sp, FontWeight.Medium, Tint.Amber.fg))
        } else {
            MgrPickField(stringResource(R.string.mgr_supplier), supplier?.label, stringResource(R.string.mgr_pick_supplier), onClear = null) { picking = true }
        }
        MgrField(amount, { amount = it }, stringResource(R.string.mgr_amount), keyboard = KeyboardType.Decimal, required = true)
        MgrDateField(date, { date = it }, stringResource(R.string.mgr_date), required = true)
        AccountChips(stringResource(R.string.mgr_paid_from), accounts, account) { account = it }
        MgrField(note, { note = it }, stringResource(R.string.mgr_note), hint = stringResource(R.string.mgr_note_cheque_hint))
    }
    if (picking) {
        MgrPickerDialog(stringResource(R.string.mgr_pick_supplier), suppliers, labelOf = { it.label }, onPick = { supplier = it; picking = false }, onDismiss = { picking = false })
    }
}

/** "Other cost": what for (a kind in use, or a new name), amount, date, paid from, note. */
@Composable
private fun CostDialog(categories: List<TradeCostKind>, accounts: List<TradeAccount>, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (TradeCostBody) -> Unit) {
    var category by remember { mutableStateOf<TradeCostKind?>(null) }
    var picking by remember { mutableStateOf(false) }
    var newName by remember { mutableStateOf("") }
    var amount by remember { mutableStateOf("") }
    var date by remember { mutableStateOf(LocalDate.now().toString()) }
    var account by remember { mutableStateOf<Long?>(null) }
    var note by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_other_cost),
        saveLabel = stringResource(R.string.mgr_save),
        canSave = (category != null || newName.isNotBlank()) && account != null && amount.isNotBlank() && date.isNotBlank(),
        busy = action.busy,
        error = action.error,
        onDismiss = onDismiss,
        onSave = {
            val body = TradeCostBody(category?.id, if (category == null) newName.trim() else null, amount.trim(), date, account, note.trim().ifBlank { null })
            action.run({ save(body) }) { onDismiss() }
        },
    ) {
        MgrPickField(
            stringResource(R.string.mgr_what_for), category?.name, stringResource(R.string.mgr_pick_cost_kind),
            tip = stringResource(R.string.mgr_tip_what_for), onClear = { category = null },
        ) { picking = true }
        if (category == null) {
            MgrField(newName, { newName = it }, stringResource(R.string.mgr_new_cost_name), hint = stringResource(R.string.mgr_new_cost_hint), required = true)
        }
        MgrField(amount, { amount = it }, stringResource(R.string.mgr_amount), keyboard = KeyboardType.Decimal, required = true)
        MgrDateField(date, { date = it }, stringResource(R.string.mgr_date), required = true)
        AccountChips(stringResource(R.string.mgr_paid_from), accounts, account) { account = it }
        MgrField(note, { note = it }, stringResource(R.string.mgr_note))
    }
    if (picking) {
        MgrPickerDialog(stringResource(R.string.mgr_what_for), categories, labelOf = { it.name }, onPick = { category = it; picking = false }, onDismiss = { picking = false })
    }
}

// ================================================================ Balance sheet

/** Balance sheet: what the business has, what it owes and what is left, today (the web's note in an ⓘ). */
@Composable
fun ManagerBalanceSheetScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit) {
    ManagerFrame(session, stringResource(R.string.mgr_balance_sheet_a), stringResource(R.string.mgr_balance_sheet_b), onBack, maxWidth = MgrWidth.Detail) {
        Loadable(load = { repo.tradeBalanceSheet(session, ManagerCompany.selected) }, onSignedOut = onSignedOut, reloadKey = ManagerCompany.selected ?: 0L) { sheet ->
            val cur = sheet.currency
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                ManagerCompanyTabs(sheet.companies, sheet.companyId) { ManagerCompany.selected = it }
                StaffPill(sheet.dateText, white = true, height = 28.dp)
                if (isDesktop()) {
                    BalanceSheetDesktop(sheet)
                    return@Column
                }
                StaffCard {
                    CardHeader(Icons.Outlined.Savings, stringResource(R.string.mgr_business_has))
                    Spacer(Modifier.height(8.dp))
                    MoneyRow(stringResource(R.string.mgr_cash_in_hand_label), Money.full(sheet.cash, cur))
                    MoneyRow(stringResource(R.string.mgr_in_bank), Money.full(sheet.bank, cur))
                    MoneyRow(stringResource(R.string.mgr_stock_buying), Money.full(sheet.stock, cur))
                    MoneyRow(stringResource(R.string.mgr_buyers_owe), Money.full(sheet.receivable, cur))
                    MoneyRow(stringResource(R.string.mgr_total), Money.full(sheet.assets, cur), strong = true)
                }
                StaffCard {
                    CardHeader(Icons.Outlined.Store, stringResource(R.string.mgr_business_owes))
                    Spacer(Modifier.height(8.dp))
                    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(R.string.mgr_to_suppliers), style = staffText(14.sp, FontWeight.Medium), modifier = Modifier.weight(1f))
                        Text(Money.full(sheet.payable, cur), style = staffText(15.sp, FontWeight.SemiBold, Staff.Red))
                    }
                }
                Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(24.dp)).background(Staff.Lime).padding(16.dp)) {
                    Column {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            TintIcon(Icons.Outlined.Scale, Tint.Plain, size = 36.dp, iconSize = 18.dp)
                            Spacer(Modifier.width(10.dp))
                            Text(stringResource(R.string.mgr_what_is_left), style = staffText(15.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                            if (sheet.note.isNotBlank()) MgrTip(sheet.note)
                        }
                        Spacer(Modifier.height(8.dp))
                        BigNumber(Money.full(sheet.net, cur), size = 32.sp)
                    }
                }
            }
        }
    }
}

/**
 * Desktop balance sheet: what the business has (an aligned table) on the left; what it owes
 * and what is left (the lime card) on the right.
 */
@Composable
private fun BalanceSheetDesktop(sheet: com.zamzamint.ims.data.TradeBalanceSheet) {
    val cur = sheet.currency
    MgrSplit(
        side = 420.dp,
        main = {
            StaffCard {
                CardHeader(Icons.Outlined.Savings, stringResource(R.string.mgr_business_has))
                Spacer(Modifier.height(8.dp))
                val rows = listOf(
                    stringResource(R.string.mgr_cash_in_hand_label) to sheet.cash,
                    stringResource(R.string.mgr_in_bank) to sheet.bank,
                    stringResource(R.string.mgr_stock_buying) to sheet.stock,
                    stringResource(R.string.mgr_buyers_owe) to sheet.receivable,
                )
                rows.forEachIndexed { i, (label, amount) ->
                    if (i > 0) LedgerRule()
                    LedgerLine(label, null, listOf(LedgerFigure(Money.full(amount, cur))), column = 220.dp)
                }
                Spacer(Modifier.height(4.dp))
                LedgerLine(stringResource(R.string.mgr_total), null, listOf(LedgerFigure(Money.full(sheet.assets, cur))), column = 220.dp, strong = true, shaded = true)
            }
        },
        aside = {
            StaffCard {
                CardHeader(Icons.Outlined.Store, stringResource(R.string.mgr_business_owes))
                Spacer(Modifier.height(8.dp))
                LedgerLine(stringResource(R.string.mgr_to_suppliers), null, listOf(LedgerFigure(Money.full(sheet.payable, cur), Staff.Red)), column = 180.dp)
            }
            Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(24.dp)).background(Staff.Lime).padding(16.dp)) {
                Column {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        TintIcon(Icons.Outlined.Scale, Tint.Plain, size = 36.dp, iconSize = 18.dp)
                        Spacer(Modifier.width(10.dp))
                        Text(stringResource(R.string.mgr_what_is_left), style = staffText(15.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                        if (sheet.note.isNotBlank()) MgrTip(sheet.note)
                    }
                    Spacer(Modifier.height(8.dp))
                    BigNumber(Money.full(sheet.net, cur), size = 32.sp)
                }
            }
        },
    )
}
