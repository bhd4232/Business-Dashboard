package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AccountPage
import com.zamzamint.ims.data.AccountsCard
import com.zamzamint.ims.data.AccountsCenter
import com.zamzamint.ims.data.AccountsCompany
import com.zamzamint.ims.data.AccountsOptions
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CashLine
import com.zamzamint.ims.data.DocFile
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.MoneyAccountRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TradeCostBody
import com.zamzamint.ims.data.TradeCostKind
import com.zamzamint.ims.data.TradeDone
import com.zamzamint.ims.data.TradeMoveMoneyBody
import com.zamzamint.ims.data.TradePaySupplierBody
import com.zamzamint.ims.data.TradeSupplierPick
import com.zamzamint.ims.platform.Prefs
import com.zamzamint.ims.platform.rangeOf
import com.zamzamint.ims.platform.rangeText
import com.zamzamint.ims.platform.rememberDateRangePicker
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.CompanyLogo
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.ImsAlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.ui.components.MetricTile
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PickDateField
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.desktop.CeoReadingWidth
import com.zamzamint.ims.ui.desktop.DeskSplit
import com.zamzamint.ims.ui.desktop.DesktopMaxWidth
import com.zamzamint.ims.ui.desktop.WhGrid
import com.zamzamint.ims.ui.desktop.deskCentre
import com.zamzamint.ims.ui.desktop.deskSplitFits
import com.zamzamint.ims.ui.desktop.whRowColumns
import com.zamzamint.ims.ui.desktop.whSplitRowColumns
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch

// ================================================================ CEO Accounts Center (owner 2026-12-26)
//
// docs/mobile-app/ACCOUNTS-PLAN.md: one company's money from the ERP's own sums. Banks, cash and
// bKash are the company's own accounts, picked from a list (no bank integration). The three money
// actions are the web Cash Book's, with its checks; each shows only to someone allowed to do it.

/** Where the Accounts pages go and what they ask the server. Kept together so each page takes one value. */
class AccountsActions(
    val loadOptions: suspend (companyId: Long) -> AccountsOptions,
    val move: suspend (companyId: Long, body: TradeMoveMoneyBody) -> TradeDone,
    val paySupplier: suspend (companyId: Long, body: TradePaySupplierBody) -> TradeDone,
    val cost: suspend (companyId: Long, body: TradeCostBody) -> TradeDone,
    /** The ERP's report file: type expenses / ledger / customer-dues / supplier-dues / profit, format pdf / xlsx. */
    val downloadReport: suspend (companyId: Long, type: String, period: String, format: String) -> DocFile,
    val openAccount: (companyId: Long, accountId: Long) -> Unit,
    /** Accounts phase 3: the waiting vouchers (AccountsVoucherScreens.kt); null = the row only shows. */
    val openVouchers: ((companyId: Long) -> Unit)? = null,
    /** Accounts → Import money; null hides the row (no purchasing view). */
    val openImports: (() -> Unit)? = null,
    /** "Money came in" (ERP audit A3, AccountsMoneyInScreen.kt); null hides the row. */
    val moneyIn: MoneyInActions? = null,
    /** "Record a cost" read from a receipt photo (ERP audit A4); shown only when the options say can_scan. */
    val costScan: CostScanActions? = null,
)

/** The website's Smart Scan: hand over the photo, ask until the AI is done, save through the web's Publish. */
class CostScanActions(
    val read: suspend (companyId: Long, photo: com.zamzamint.ims.data.Photo) -> com.zamzamint.ims.data.CostScan,
    val check: suspend (companyId: Long, scanId: Long) -> com.zamzamint.ims.data.CostScan,
    val save: suspend (companyId: Long, scanId: Long, body: com.zamzamint.ims.data.CostScanSave) -> TradeDone,
)

private enum class MoneyForm { Move, Supplier, Cost, MoneyIn }

/** The wide Accounts card on the CEO home, under the four tiles: money now, and today's in and out. */
@Composable
fun AccountsHomeCard(card: AccountsCard, currency: String, onOpen: () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), onOpen, padding = PaddingValues(horizontal = 16.dp, vertical = 14.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.AccountBalance, Pastel.Lime, 48.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.acc_title), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 18.sp)
                Text(stringResource(R.string.acc_home_sub), color = Ims.TextMuted, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Spacer(Modifier.width(8.dp))
            Text(Money.short(card.total, currency), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 20.sp, maxLines = 1)
            Icon(CeoIcons.ChevronRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
        }
        Spacer(Modifier.height(10.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            StatusPill(Money.digits(stringResource(R.string.acc_home_in, Money.short(card.inToday, currency))), PillTone.Lime, compact = true)
            StatusPill(Money.digits(stringResource(R.string.acc_home_out, Money.short(card.outToday, currency))), PillTone.Neutral, compact = true)
        }
    }
}

/**
 * Accounts Center: one company at a time (as Warehouse), the money in its banks / cash / bKash,
 * what needs a look, money in and out for the days picked, and the three money actions.
 */
@Composable
fun AccountsCenterScreen(
    session: Session,
    load: suspend (companyId: Long?, period: String) -> AccountsCenter,
    actions: AccountsActions,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var chosenCompanyId by rememberSaveable { mutableStateOf<Long?>(null) }
    var period by rememberSaveable { mutableStateOf("today") }
    var reload by remember { mutableIntStateOf(0) }

    PageFrame(stringResource(R.string.acc_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Loadable(
                load = {
                    // Until a company is picked, the last one picked on this phone opens, else the server's choice.
                    val remembered = chosenCompanyId ?: Prefs.getLong("accounts", "company", 0L).takeIf { it > 0L }
                    runCatching { load(remembered, period) }.getOrElse { e ->
                        if (chosenCompanyId == null && remembered != null && (e as? AppException)?.error !is AppError.SignedOut) load(null, period) else throw e
                    }
                },
                onSignedOut = onSignedOut,
                reloadKey = "${chosenCompanyId ?: 0L}|$period|$reload",
            ) { data ->
                AccountsBody(
                    data, period, actions, onSignedOut,
                    onPeriod = { period = it },
                    onCompany = { id -> Prefs.putLong("accounts", "company", id); chosenCompanyId = id },
                    onSaved = { reload++ },
                )
            }
        }
    }
}

@Composable
private fun AccountsBody(
    data: AccountsCenter,
    period: String,
    actions: AccountsActions,
    onSignedOut: () -> Unit,
    onPeriod: (String) -> Unit,
    onCompany: (Long) -> Unit,
    onSaved: () -> Unit,
) {
    val cur = data.currency
    val company = data.companyId
    var form by remember { mutableStateOf<MoneyForm?>(null) }

    // Desktop (DESKTOP-WEB-PLAN.md): two columns when the window is wide enough; the phone keeps one
    // column in the same order as before.
    val split = deskSplitFits()
    val moneyPart: @Composable () -> Unit = {
            // The money: every account now; in and out for the days picked.
            BentoSummary(
                value = Money.short(data.money.total, cur),
                label = stringResource(R.string.acc_home_sub),
                icon = CeoIcons.AccountBalance,
                statsInside = true,
                stats = listOf(
                    BentoStat(Money.short(data.money.moneyIn, cur), stringResource(R.string.acc_in), CeoIcons.Savings, Pastel.Mint),
                    BentoStat(Money.short(data.money.moneyOut, cur), stringResource(R.string.acc_out), CeoIcons.Payments, Pastel.Peach),
                    BentoStat(Money.short(data.money.cash, cur), stringResource(R.string.acc_cash), CeoIcons.AccountBalanceWallet, Pastel.Sky),
                ),
            )
    }
    val recordPart: @Composable () -> Unit = {
            // Money came or went: pick the account from the list (owner: no bank integration, a dropdown).
            val moneyIn = data.can.moneyIn && actions.moneyIn != null
            if (data.can.move || data.can.paySupplier || data.can.cost || moneyIn) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    SoftSection(stringResource(R.string.acc_record), Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.acc_record_info), stringResource(R.string.acc_record))
                }
                if (moneyIn) {
                    SoftListRow(CeoIcons.Savings, Pastel.Mint, stringResource(R.string.acc_money_in), subtitle = stringResource(R.string.acc_money_in_sub), onClick = { form = MoneyForm.MoneyIn })
                }
                if (data.can.move) {
                    SoftListRow(CeoIcons.SwapHoriz, Pastel.Sky, stringResource(R.string.acc_move), subtitle = stringResource(R.string.acc_move_sub), onClick = { form = MoneyForm.Move })
                }
                if (data.can.paySupplier) {
                    SoftListRow(CeoIcons.LocalShipping, Pastel.Peach, stringResource(R.string.acc_pay_supplier), subtitle = stringResource(R.string.acc_pay_supplier_sub), onClick = { form = MoneyForm.Supplier })
                }
                if (data.can.cost) {
                    SoftListRow(CeoIcons.Receipt, Pastel.Rose, stringResource(R.string.acc_cost), subtitle = stringResource(R.string.acc_cost_sub), onClick = { form = MoneyForm.Cost })
                }
            }
    }
    val attentionPart: @Composable () -> Unit = {
            // What wants the boss's eye.
            val att = data.attention
            if (att.belowZero.isNotEmpty() || att.vouchers.count > 0 || att.suppliers.count > 0 || att.customers.count > 0) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    SoftSection(stringResource(R.string.acc_attention), Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.acc_attention_info), stringResource(R.string.acc_attention))
                }
                att.belowZero.forEach { a ->
                    SoftListRow(
                        CeoIcons.WarningAmber, Pastel.Rose, a.name,
                        subtitle = a.typeLabel + " · " + stringResource(R.string.acc_below_zero),
                        onClick = { actions.openAccount(company, a.id) },
                        trailing = { StatusPill(Money.short(a.balance, cur), PillTone.Red, compact = true) },
                    )
                }
                if (att.vouchers.count > 0) {
                    SoftListRow(
                        CeoIcons.HourglassTop, Pastel.Amber, stringResource(R.string.acc_vouchers_waiting),
                        subtitle = Money.digits(stringResource(R.string.acc_vouchers_line, att.vouchers.count, att.vouchers.oldestDays ?: 0)),
                    onClick = actions.openVouchers?.let { open -> { open(company) } },
                        trailing = { StatusPill(Money.short(att.vouchers.amount, cur), PillTone.Amber, compact = true) },
                    )
                }
                if (att.suppliers.count > 0) {
                    SoftListRow(
                        CeoIcons.LocalShipping, Pastel.Peach, stringResource(R.string.acc_suppliers_owed),
                        subtitle = Money.digits(stringResource(R.string.acc_suppliers_line, att.suppliers.count)),
                        onClick = if (data.can.paySupplier) { { form = MoneyForm.Supplier } } else null,
                        trailing = { StatusPill(Money.short(att.suppliers.amount, cur), PillTone.Amber, compact = true) },
                    )
                }
                if (att.customers.count > 0) {
                    SoftListRow(
                        CeoIcons.Groups, Pastel.Sky, stringResource(R.string.acc_customers_owe),
                        subtitle = Money.digits(stringResource(R.string.acc_customers_line, att.customers.count)),
                        trailing = { StatusPill(Money.short(att.customers.amount, cur), PillTone.Neutral, compact = true) },
                    )
                }
            }
    }
    val accountsPart: @Composable () -> Unit = {
            // Each bank / cash / bKash account: tap for its lines.
            SoftSection(stringResource(R.string.acc_accounts))
            if (data.accounts.isEmpty()) {
                EmptyBento(stringResource(R.string.acc_no_accounts), compact = true)
            }
            // Phone: one under the other, as before; desktop: side by side.
            WhGrid(data.accounts, if (split) whSplitRowColumns() else whRowColumns(), spacing = 12.dp) { a ->
                SoftListRow(
                    accountIcon(a.type), accountTone(a.type), a.name,
                    subtitle = a.typeLabel,
                    onClick = { actions.openAccount(company, a.id) },
                    trailing = {
                        val below = (a.balance.toDoubleOrNull() ?: 0.0) < 0
                        Text(Money.short(a.balance, cur), color = if (below) Ims.Red else Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 16.sp, maxLines = 1)
                    },
                )
            }
    }
    val positionPart: @Composable () -> Unit = {
            // What the company has and owes today.
            Row(verticalAlignment = Alignment.CenterVertically) {
                SoftSection(stringResource(R.string.acc_position), Modifier.weight(1f))
                InfoTipButton(stringResource(R.string.acc_position_info), stringResource(R.string.acc_position))
            }
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    MetricTile(Money.short(data.position.receivable, cur), stringResource(R.string.acc_receivable), CeoIcons.Groups, Pastel.Sky, Modifier.weight(1f))
                    MetricTile(Money.short(data.position.payable, cur), stringResource(R.string.acc_payable), CeoIcons.LocalShipping, Pastel.Peach, Modifier.weight(1f))
                }
                // Stock value and net worth come from cost prices: only for someone who may see them.
                if (data.can.costPrice) Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    MetricTile(Money.short(data.position.stock, cur), stringResource(R.string.acc_stock), CeoIcons.Inventory2, Pastel.Lavender, Modifier.weight(1f))
                    MetricTile(Money.short(data.position.net, cur), stringResource(R.string.acc_net), CeoIcons.TrendingUp, if ((data.position.net.toDoubleOrNull() ?: 0.0) < 0) Pastel.Rose else Pastel.Lime, Modifier.weight(1f))
                }
            }
    }
    val kindsPart: @Composable () -> Unit = {
            // Profit on sales for the days picked, then in and out by kind.
            Row(verticalAlignment = Alignment.CenterVertically) {
                SoftSection(stringResource(R.string.acc_by_kind), Modifier.weight(1f))
                InfoTipButton(stringResource(R.string.acc_by_kind_info), stringResource(R.string.acc_by_kind))
            }
            if (data.can.costPrice) Row(verticalAlignment = Alignment.CenterVertically) {
                MetricTile(
                    Money.short(data.profit, cur), stringResource(R.string.acc_profit), CeoIcons.ShowChart,
                    if ((data.profit.toDoubleOrNull() ?: 0.0) < 0) Pastel.Rose else Pastel.Lime, Modifier.weight(1f),
                )
                InfoTipButton(stringResource(R.string.acc_profit_info), stringResource(R.string.acc_profit))
            }
            if (data.kinds.isEmpty()) {
                EmptyBento(stringResource(R.string.acc_no_lines), compact = true)
            }
            data.kinds.forEach { k -> KindRow(k.key, k.label, k.moneyIn, k.moneyOut, cur) }
    }
    val costsPart: @Composable () -> Unit = {
            if (data.costs.isNotEmpty()) {
                SoftSection(stringResource(R.string.acc_costs))
                data.costs.forEach { c -> CostRow(c.label, Money.short(c.amount, cur), c.sharePercent) }
            }
    }
    // Import money (phase 2): every import's invoice, what was paid and what is still due.
    val importsPart: @Composable () -> Unit = {
        actions.openImports?.let { open ->
            SoftListRow(CeoIcons.DirectionsBoat, Pastel.Sky, stringResource(R.string.aim_title), subtitle = stringResource(R.string.aim_entry_note), onClick = open)
        }
    }
    val reportsPart: @Composable () -> Unit = {
            // The ERP's own report files.
            if (data.can.export) {
                SoftSection(stringResource(R.string.acc_reports))
                val forDays = R.string.acc_report_sub
                val asOfToday = R.string.acc_report_now_sub
                ReportRow(R.string.acc_report_expenses, forDays, CeoIcons.Receipt, Pastel.Rose, onSignedOut) { f -> actions.downloadReport(company, "expenses", period, f) }
                ReportRow(R.string.acc_report_ledger, forDays, CeoIcons.ReceiptLong, Pastel.Sky, onSignedOut) { f -> actions.downloadReport(company, "ledger", period, f) }
                if (data.can.costPrice) ReportRow(R.string.acc_report_profit, forDays, CeoIcons.TrendingUp, Pastel.Lime, onSignedOut) { f -> actions.downloadReport(company, "profit", period, f) }
                ReportRow(R.string.acc_report_customer_dues, asOfToday, CeoIcons.Groups, Pastel.Peach, onSignedOut) { f -> actions.downloadReport(company, "customer-dues", period, f) }
                ReportRow(R.string.acc_report_supplier_dues, asOfToday, CeoIcons.LocalShipping, Pastel.Amber, onSignedOut) { f -> actions.downloadReport(company, "supplier-dues", period, f) }
            }
    }

    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).deskCentre(DesktopMaxWidth).padding(start = 16.dp, end = 16.dp, top = 4.dp, bottom = pageBottom()),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        if (data.companies.isNotEmpty()) {
            AccountsCompanySwitcher(data.companies, company, onCompany)
        }
        PeriodChips(period, onPeriod)

        if (split) {
            DeskSplit(
                main = { moneyPart(); attentionPart(); accountsPart(); kindsPart(); costsPart() },
                side = { recordPart(); positionPart(); importsPart(); reportsPart() },
            )
        } else {
            moneyPart()
            recordPart()
            attentionPart()
            accountsPart()
            positionPart()
            kindsPart()
            costsPart()
            importsPart()
            reportsPart()
        }
    }

    form?.let { which ->
        val mi = actions.moneyIn
        if (which == MoneyForm.MoneyIn) {
            if (mi != null) MoneyInDialog(company, cur, actions.loadOptions, mi, onSignedOut, onDismiss = { form = null }, onSaved = { form = null; onSaved() })
        } else {
            MoneyFormDialog(which, company, cur, actions, onSignedOut, onDismiss = { form = null }, onSaved = { form = null; onSaved() })
        }
    }
}

/** One account for the days picked: the money at the start and the end, and each line newest first. */
@Composable
fun AccountPageScreen(
    session: Session,
    load: suspend (period: String) -> AccountPage,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var period by rememberSaveable { mutableStateOf("today") }
    PageFrame(stringResource(R.string.acc_title), session, onBack) {
        Loadable(load = { load(period) }, onSignedOut = onSignedOut, reloadKey = period) { page ->
            val cur = page.currency
            // Desktop: one account's lines at reading width, centred (the phone is unchanged).
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).deskCentre(CeoReadingWidth).padding(start = 16.dp, end = 16.dp, top = 4.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                PeriodChips(period) { period = it }
                BentoSummary(
                    value = Money.short(page.closing, cur),
                    label = page.account.name + " · " + stringResource(R.string.acc_closing),
                    icon = accountIcon(page.account.type),
                    statsInside = true,
                    stats = listOf(
                        BentoStat(Money.short(page.opening, cur), stringResource(R.string.acc_opening), CeoIcons.CalendarMonth, Pastel.Neutral),
                        BentoStat(Money.short(page.moneyIn, cur), stringResource(R.string.acc_in), CeoIcons.Savings, Pastel.Mint),
                        BentoStat(Money.short(page.moneyOut, cur), stringResource(R.string.acc_out), CeoIcons.Payments, Pastel.Peach),
                    ),
                )
                SoftSection(stringResource(R.string.acc_lines))
                if (page.lines.isEmpty()) {
                    EmptyBento(stringResource(R.string.acc_no_lines), compact = true)
                }
                page.lines.forEach { line -> LineRow(line, cur) }
                if (page.more > 0) {
                    Text(Money.digits(stringResource(R.string.acc_more_lines, page.more)), color = Ims.TextMuted, fontSize = 13.sp, modifier = Modifier.padding(horizontal = 4.dp))
                }
            }
        }
    }
}

// ---------------------------------------------------------------- parts

/** The days: Today / 7 days / This month / any days on the calendar (as on Reports). */
@Composable
private fun PeriodChips(period: String, onChange: (String) -> Unit) {
    val chipScroll = rememberScrollState()
    LaunchedEffect(period) { if (period.startsWith("range:")) chipScroll.animateScrollTo(chipScroll.maxValue) }
    Row(Modifier.fillMaxWidth().horizontalScroll(chipScroll).padding(vertical = 2.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        SoftChip(stringResource(R.string.report_today), period == "today", { onChange("today") })
        SoftChip(stringResource(R.string.report_week), period == "week", { onChange("week") })
        SoftChip(stringResource(R.string.report_month), period == "month", { onChange("month") })
        val range = rangeOf(period)
        val pickRange = rememberDateRangePicker { from, to -> onChange("range:$from:$to") }
        SoftChip(range?.let { (f, t) -> rangeText(f, t) } ?: stringResource(R.string.cal_pick_dates), range != null, { pickRange(range?.first, range?.second) })
    }
}

/** The company now open; tap to pick another (one company at a time: their money cannot be added up). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun AccountsCompanySwitcher(companies: List<AccountsCompany>, selected: Long, onSelect: (Long) -> Unit) {
    val current = companies.firstOrNull { it.id == selected } ?: companies.first()
    val canSwitch = companies.size > 1
    var open by remember { mutableStateOf(false) }
    val shape = RoundedCornerShape(26.dp)
    Row(
        Modifier.fillMaxWidth().clip(shape).background(Color.White).border(1.dp, Color(0xFFEDEFEA), shape)
            .then(if (canSwitch) Modifier.pressable { open = true } else Modifier)
            .padding(10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        CompanyLogo(current.name, current.logoUrl, 44.dp)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(stringResource(R.string.wh_company_label), fontSize = 12.sp, color = Ims.TextMuted, fontWeight = FontWeight.SemiBold)
            Text(current.name, fontSize = 17.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        if (canSwitch) {
            Row(
                Modifier.clip(CircleShape).background(Color(0xFFF3F4F0)).padding(start = 13.dp, end = 9.dp, top = 9.dp, bottom = 9.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(stringResource(R.string.wh_company_change), fontSize = 14.sp, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1)
                Spacer(Modifier.width(3.dp))
                Icon(CeoIcons.UnfoldMore, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(17.dp))
            }
        }
    }
    if (open) {
        ModalBottomSheet(onDismissRequest = { open = false }, containerColor = Color.White, shape = com.zamzamint.ims.ui.components.ImsSheetShape, dragHandle = { com.zamzamint.ims.ui.components.ImsSheetHandle() }) {
            Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(start = 18.dp, end = 18.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(stringResource(R.string.wh_company_pick_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                companies.forEach { c ->
                    val isOn = c.id == current.id
                    val rowShape = RoundedCornerShape(22.dp)
                    Row(
                        Modifier.fillMaxWidth().clip(rowShape).background(Color.White)
                            .border(if (isOn) 1.5.dp else 1.dp, if (isOn) Ims.Lime else Color(0xFFECEFE9), rowShape)
                            .pressable { open = false; if (!isOn) onSelect(c.id) }
                            .padding(12.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        CompanyLogo(c.name, c.logoUrl, 40.dp)
                        Spacer(Modifier.width(12.dp))
                        Text(c.name, fontSize = 15.sp, fontWeight = if (isOn) FontWeight.ExtraBold else FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                    }
                }
            }
        }
    }
}

@Composable
private fun accountIcon(type: String): ImageVector = when (type) {
    "bank" -> CeoIcons.AccountBalance
    "mobile_banking" -> CeoIcons.PhoneAndroid
    else -> CeoIcons.AccountBalanceWallet
}

private fun accountTone(type: String): Pastel = when (type) {
    "bank" -> Pastel.Sky
    "mobile_banking" -> Pastel.Rose
    else -> Pastel.Mint
}

@Composable
private fun kindIcon(kind: String): ImageVector = when (kind) {
    "sale" -> CeoIcons.PointOfSale
    "old_due" -> CeoIcons.Savings
    "supplier" -> CeoIcons.LocalShipping
    "cost" -> CeoIcons.Receipt
    "move" -> CeoIcons.SwapHoriz
    else -> CeoIcons.Payments
}

/** Money in and out of one kind (sales, old dues, suppliers, costs, other). */
@Composable
private fun KindRow(kind: String, label: String, moneyIn: String, moneyOut: String, cur: String) {
    val hasIn = (moneyIn.toDoubleOrNull() ?: 0.0) != 0.0
    val hasOut = (moneyOut.toDoubleOrNull() ?: 0.0) != 0.0
    SoftListRow(
        kindIcon(kind), if (hasIn && !hasOut) Pastel.Mint else if (hasOut && !hasIn) Pastel.Peach else Pastel.Neutral, label,
        trailing = {
            Column(horizontalAlignment = Alignment.End) {
                if (hasIn || !hasOut) Text("+ " + Money.short(moneyIn, cur), color = Ims.Green, fontWeight = FontWeight.ExtraBold, fontSize = 15.sp, maxLines = 1)
                if (hasOut) Text("− " + Money.short(moneyOut, cur), color = Ims.Red, fontWeight = FontWeight.ExtraBold, fontSize = 15.sp, maxLines = 1)
            }
        },
    )
}

/** A cost head with its share of all costs. */
@Composable
private fun CostRow(label: String, value: String, sharePercent: Double) {
    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(label, color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 15.sp, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
            Spacer(Modifier.width(8.dp))
            Text(value, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 15.sp, maxLines = 1)
            Spacer(Modifier.width(8.dp))
            Text(Money.digits(percentText(sharePercent)), color = Pastel.Rose.fg, fontWeight = FontWeight.Bold, fontSize = 13.sp)
        }
        Spacer(Modifier.height(8.dp))
        Box(Modifier.fillMaxWidth().height(6.dp).clip(CircleShape).background(Pastel.Neutral.bg)) {
            Box(Modifier.fillMaxWidth((sharePercent / 100.0).toFloat().coerceIn(0.02f, 1f)).height(6.dp).clip(CircleShape).background(Pastel.Rose.fg.copy(alpha = 0.7f)))
        }
    }
}

private fun percentText(p: Double): String {
    val r = kotlin.math.round(p * 10) / 10.0
    return (if (r == kotlin.math.floor(r)) r.toLong().toString() else r.toString()) + "%"
}

/** One cash-book line: what it was, who, the day, and + or − the amount. */
@Composable
private fun LineRow(line: CashLine, cur: String) {
    val inward = line.direction == "in"
    val day = runCatching { LocalDate.parse(line.date.take(10)) }.getOrNull()?.let { com.zamzamint.ims.platform.dayText(it) } ?: line.date
    SoftListRow(
        kindIcon(line.kind), if (line.kind == "move") Pastel.Neutral else if (inward) Pastel.Mint else Pastel.Peach, line.label,
        subtitle = listOfNotNull(line.detail?.takeIf { it.isNotBlank() }, day).joinToString(" · "),
        trailing = {
            Text(
                (if (inward) "+ " else "− ") + Money.short(line.amount, cur),
                color = if (line.kind == "move") Ims.TextMuted else if (inward) Ims.Green else Ims.Red,
                fontWeight = FontWeight.ExtraBold, fontSize = 15.sp, maxLines = 1,
            )
        },
    )
}

/** One report file: tap, choose PDF or Excel, and the phone's share sheet opens with it. */
@Composable
private fun ReportRow(
    title: org.jetbrains.compose.resources.StringResource,
    sub: org.jetbrains.compose.resources.StringResource,
    icon: ImageVector,
    tone: Pastel,
    onSignedOut: () -> Unit,
    download: suspend (format: String) -> DocFile,
) {
    var asking by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val name = stringResource(title)
    val busyText = stringResource(R.string.acc_report_busy)
    fun fetch(format: String) {
        asking = false
        if (busy) return
        busy = true
        AppToast.info(busyText)
        scope.launch {
            runCatching { download(format) }
                .onSuccess { file -> com.zamzamint.ims.platform.shareFile(file.bytes, file.name, file.mime, name) }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e)) }
            busy = false
        }
    }
    SoftListRow(icon = icon, tone = tone, title = name, subtitle = stringResource(sub), onClick = { if (!busy) asking = true })
    if (asking) {
        ImsAlertDialog(
            onDismissRequest = { asking = false },
            title = { Text(name) },
            text = { Text(stringResource(R.string.acc_report_pick)) },
            confirmButton = { ImsTextButton(onClick = { fetch("pdf") }) { Text(stringResource(R.string.acc_report_pdf)) } },
            dismissButton = { ImsTextButton(onClick = { fetch("xlsx") }) { Text(stringResource(R.string.acc_report_excel)) } },
        )
    }
}

// ---------------------------------------------------------------- money forms

/**
 * Move money / Pay a supplier / Record a cost: the account (and the supplier or cost head) picked
 * from a dropdown, the amount, the day on the calendar (never after today) and a note. The lists
 * come from the server each time the form opens, so a new account or supplier shows at once.
 */
@Composable
private fun MoneyFormDialog(
    which: MoneyForm,
    companyId: Long,
    cur: String,
    actions: AccountsActions,
    onSignedOut: () -> Unit,
    onDismiss: () -> Unit,
    onSaved: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var options by remember { mutableStateOf<AccountsOptions?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }

    var from by remember { mutableStateOf<MoneyAccountRow?>(null) }
    var to by remember { mutableStateOf<MoneyAccountRow?>(null) }
    var supplier by remember { mutableStateOf<TradeSupplierPick?>(null) }
    var category by remember { mutableStateOf<TradeCostKind?>(null) }
    var newCategory by remember { mutableStateOf("") }
    var amount by remember { mutableStateOf("") }
    var date by remember { mutableStateOf(LocalDate.now().toString()) }
    var note by remember { mutableStateOf("") }
    // Receipt photo (ERP audit A4): what the AI read; several lines are saved together from one account.
    var scan by remember { mutableStateOf<com.zamzamint.ims.data.CostScan?>(null) }
    var scanning by remember { mutableStateOf(false) }
    val many = scan?.ready == true && scan!!.lines.size > 1

    fun fillFrom(read: com.zamzamint.ims.data.CostScan) {
        scan = read
        val line = read.lines.singleOrNull() ?: return
        line.amount?.let { amount = it }
        line.date?.takeIf { it <= LocalDate.now().toString() }?.let { date = it }
        category = options?.costCategories?.firstOrNull { it.id == line.categoryId }
        if (category == null) newCategory = line.newCategory.orEmpty()
        note = listOfNotNull(line.description, line.reference).filter { it.isNotBlank() }.joinToString(" · ").take(255)
    }

    fun readPhoto(file: com.zamzamint.ims.platform.PlatformFile) {
        val scanActions = actions.costScan ?: return
        scanning = true
        error = null
        scan = null
        scope.launch {
            runCatching {
                val photo = readPhoto(file, side = 2000) ?: throw IllegalStateException(Strings.get(R.string.acc_scan_bad_photo))
                var read = scanActions.read(companyId, photo)
                // The AI answers in a few seconds; ask again every 3 s for up to 90 s.
                var tries = 0
                while (read.reading && tries < 30) {
                    kotlinx.coroutines.delay(3000)
                    read = scanActions.check(companyId, read.id)
                    tries++
                }
                read
            }.onSuccess { read ->
                when {
                    read.ready -> fillFrom(read)
                    read.reading -> error = Strings.get(R.string.acc_scan_slow)
                    else -> error = read.error ?: Strings.get(R.string.acc_scan_nothing)
                }
            }.onFailure { e ->
                if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut()
                else error = (e as? IllegalStateException)?.message ?: com.zamzamint.ims.ui.auth.errorMessage(e)
            }
            scanning = false
        }
    }

    LaunchedEffect(companyId) {
        runCatching { actions.loadOptions(companyId) }
            .onSuccess { options = it; if (it.today.isNotBlank()) date = it.today }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = com.zamzamint.ims.ui.auth.errorMessage(e) }
    }

    val positive = (amount.trim().toDoubleOrNull() ?: 0.0) > 0.0
    val canSave = !busy && !scanning && options != null && (many && from != null || positive && date.isNotBlank() && when (which) {
        MoneyForm.Move -> from != null && to != null && from?.id != to?.id
        MoneyForm.Supplier -> supplier != null && from != null
        MoneyForm.Cost -> (category != null || newCategory.isNotBlank()) && from != null
        MoneyForm.MoneyIn -> false
    })

    fun save() {
        if (!canSave) return
        busy = true
        error = null
        val n = note.trim().ifBlank { null }
        scope.launch {
            runCatching {
                when (which) {
                    MoneyForm.Move -> actions.move(companyId, TradeMoveMoneyBody(from?.id, to?.id, amount.trim(), date, n))
                    MoneyForm.Supplier -> actions.paySupplier(companyId, TradePaySupplierBody(supplier?.id, amount.trim(), date, from?.id, n))
                    MoneyForm.Cost -> {
                        val read = scan?.takeIf { it.ready }
                        val saveScan = actions.costScan?.save
                        if (read != null && saveScan != null) {
                            // The web's Publish: one expense per line read (a one-line scan with the form's own fields).
                            saveScan(companyId, read.id, if (many) com.zamzamint.ims.data.CostScanSave(from?.id) else com.zamzamint.ims.data.CostScanSave(from?.id, amount.trim(), date, category?.id, if (category == null) newCategory.trim() else null, n))
                        } else {
                            actions.cost(companyId, TradeCostBody(category?.id, if (category == null) newCategory.trim() else null, amount.trim(), date, from?.id, n))
                        }
                    }
                    MoneyForm.MoneyIn -> TradeDone()
                }
            }.onSuccess { done ->
                AppToast.show(done.message)
                onSaved()
            }.onFailure { e ->
                if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = com.zamzamint.ims.ui.auth.errorMessage(e)
            }
            busy = false
        }
    }

    val title = stringResource(
        when (which) {
            MoneyForm.Move -> R.string.acc_move
            MoneyForm.Supplier -> R.string.acc_pay_supplier
            MoneyForm.Cost, MoneyForm.MoneyIn -> R.string.acc_cost
        },
    )
    ImsAlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(title) },
        text = {
            Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                val opts = options
                val accounts = opts?.accounts.orEmpty()
                if (opts != null && accounts.isEmpty()) {
                    Text(stringResource(R.string.acc_no_accounts), color = Ims.Amber, fontSize = 13.sp)
                }
                when (which) {
                    MoneyForm.Move -> {
                        DropField(stringResource(R.string.acc_from), stringResource(R.string.acc_pick_account), accounts, from, { it.name }, { accountNote(it, cur) }) { from = it }
                        DropField(stringResource(R.string.acc_to), stringResource(R.string.acc_pick_account), accounts.filter { it.id != from?.id }, to, { it.name }, { accountNote(it, cur) }) { to = it }
                    }
                    MoneyForm.Supplier -> {
                        if (opts != null && opts.suppliers.isEmpty()) {
                            Text(stringResource(R.string.acc_no_supplier_owed), color = Ims.Amber, fontSize = 13.sp)
                        } else {
                            DropField(stringResource(R.string.acc_supplier), stringResource(R.string.acc_pick_supplier), opts?.suppliers.orEmpty(), supplier, { Money.digits(it.label) }) { supplier = it }
                        }
                        DropField(stringResource(R.string.acc_paid_from), stringResource(R.string.acc_pick_account), accounts, from, { it.name }, { accountNote(it, cur) }) { from = it }
                    }
                    MoneyForm.MoneyIn -> Unit
                    MoneyForm.Cost -> {
                        if (opts?.canScan == true && actions.costScan != null) {
                            CostScanRow(scanning, scan, cur, onPhoto = ::readPhoto)
                        }
                        if (!many) {
                            DropField(stringResource(R.string.acc_what_for), stringResource(R.string.acc_pick_cost), opts?.costCategories.orEmpty(), category, { it.name }, clearable = true, onClear = { category = null }) { category = it }
                            if (category == null) {
                                OutlinedTextField(newCategory, { newCategory = it }, label = { Text(stringResource(R.string.acc_new_cost)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                            }
                        }
                        DropField(stringResource(R.string.acc_paid_from), stringResource(R.string.acc_pick_account), accounts, from, { it.name }, { accountNote(it, cur) }) { from = it }
                    }
                }
                if (!many) OutlinedTextField(
                    amount, { v -> amount = v.filter { it.isDigit() || it == '.' } },
                    label = { Text(stringResource(R.string.acc_amount)) },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true, modifier = Modifier.fillMaxWidth(),
                )
                if (!many) {
                    PickDateField(date, { date = it }, label = stringResource(R.string.acc_date), max = LocalDate.now())
                    OutlinedTextField(note, { note = it.take(255) }, label = { Text(stringResource(R.string.acc_note)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                }
                error?.let { Text(it, color = Ims.Red, fontSize = 13.sp) }
            }
        },
        confirmButton = { ImsTextButton(onClick = { save() }, enabled = canSave) { Text(stringResource(R.string.acc_save)) } },
        dismissButton = { ImsTextButton(onClick = { if (!busy) onDismiss() }) { Text(stringResource(R.string.acc_cancel)) } },
    )
}

/**
 * "Read it from a receipt photo" at the top of "Record a cost" (ERP audit A4): camera or gallery, then what the AI
 * read — one line fills the form below, several are listed and saved together.
 */
@Composable
private fun CostScanRow(scanning: Boolean, scan: com.zamzamint.ims.data.CostScan?, cur: String, onPhoto: (com.zamzamint.ims.platform.PlatformFile) -> Unit) {
    val camera = com.zamzamint.ims.platform.rememberCamera { file -> if (file != null) onPhoto(file) }
    val gallery = com.zamzamint.ims.platform.rememberImagePicker { file -> onPhoto(file) }
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(Ims.LimeSoft).padding(12.dp),
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Icon(CeoIcons.Receipt, contentDescription = null, tint = Ims.LimeDeep, modifier = Modifier.size(20.dp))
            Text(stringResource(R.string.acc_scan_title), color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 14.sp, modifier = Modifier.weight(1f))
            InfoTipButton(stringResource(R.string.acc_scan_info))
        }
        when {
            scanning -> Text(stringResource(R.string.acc_scan_reading), color = Ims.TextMuted, fontSize = 13.sp)
            scan?.ready == true && scan.lines.size > 1 -> {
                Text(Money.digits(stringResource(R.string.acc_scan_many, scan.lines.size)), color = Ims.Ink, fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
                scan.lines.forEach { line ->
                    Row(Modifier.fillMaxWidth()) {
                        Text(line.description?.takeIf { it.isNotBlank() } ?: line.newCategory.orEmpty(), color = Ims.Ink, fontSize = 13.sp, modifier = Modifier.weight(1f), maxLines = 1)
                        Text(line.amount?.let { Money.full(it, cur) } ?: "—", color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 13.sp)
                    }
                }
            }
            scan?.ready == true -> Text(stringResource(R.string.acc_scan_filled), color = Ims.LimeDeep, fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
        }
        if (!scanning) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                TintPillButton(stringResource(R.string.wh_lc_upload_camera), onClick = camera, tone = Pastel.Lime, strong = true, modifier = Modifier.weight(1f))
                TintPillButton(stringResource(R.string.acc_scan_gallery), onClick = gallery, tone = Pastel.Sky, modifier = Modifier.weight(1f))
            }
        }
    }
}

@Composable
private fun accountNote(a: MoneyAccountRow, cur: String): String =
    a.typeLabel + " · " + Money.digits(stringResource(R.string.acc_balance, Money.full(a.balance, cur)))

/** A box that opens a dropdown list (owner 2026-12-26: "dropdown দিয়ে দিলাম"). */
@Composable
internal fun <T> DropField(
    label: String,
    hint: String,
    items: List<T>,
    selected: T?,
    text: (T) -> String,
    note: @Composable (T) -> String? = { null },
    clearable: Boolean = false,
    onClear: () -> Unit = {},
    onPick: (T) -> Unit,
) {
    var open by remember { mutableStateOf(false) }
    Box(Modifier.fillMaxWidth()) {
        OutlinedTextField(
            value = selected?.let(text).orEmpty(),
            onValueChange = {},
            readOnly = true,
            singleLine = true,
            label = { Text(label) },
            placeholder = { Text(hint) },
            trailingIcon = { Icon(CeoIcons.UnfoldMore, contentDescription = null, tint = Ims.LimeDeep, modifier = Modifier.size(22.dp)) },
            modifier = Modifier.fillMaxWidth(),
        )
        Box(Modifier.matchParentSize().clickable(enabled = items.isNotEmpty()) { open = true })
        DropdownMenu(open, { open = false }, containerColor = Color.White, modifier = Modifier.heightIn(max = 360.dp)) {
            if (clearable && selected != null) {
                DropdownMenuItem({ Text("—", color = Ims.TextMuted) }, { onClear(); open = false })
            }
            items.forEach { item ->
                val sub = note(item)
                DropdownMenuItem(
                    text = {
                        Column {
                            Text(text(item), color = Ims.Ink, fontWeight = if (item == selected) FontWeight.ExtraBold else FontWeight.SemiBold, fontSize = 15.sp)
                            if (sub != null) Text(sub, color = Ims.TextMuted, fontSize = 12.sp)
                        }
                    },
                    onClick = { onPick(item); open = false },
                )
            }
        }
    }
}
