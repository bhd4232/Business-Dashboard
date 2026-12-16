package com.zamzamint.ims.ui.investor

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.Crossfade
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.automirrored.outlined.TrendingUp
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.ArrowDropDown
import androidx.compose.material.icons.outlined.ArrowDropUp
import androidx.compose.material.icons.outlined.Badge
import androidx.compose.material.icons.outlined.Business
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.DynamicFeed
import androidx.compose.material.icons.outlined.FactCheck
import androidx.compose.material.icons.outlined.Forum
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Language
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.MoreVert
import androidx.compose.material.icons.outlined.NorthEast
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Savings
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.SouthWest
import androidx.compose.material.icons.outlined.SupportAgent
import androidx.compose.material.icons.outlined.Tune
import androidx.compose.material.icons.outlined.VerifiedUser
import androidx.compose.material.icons.outlined.Visibility
import androidx.compose.material.icons.outlined.VisibilityOff
import androidx.compose.material.icons.outlined.Work
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.zIndex
import com.zamzamint.ims.R
import com.zamzamint.ims.data.DocumentRow
import com.zamzamint.ims.data.InvestorHome
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.MyProject
import com.zamzamint.ims.data.MyProjectDetail
import com.zamzamint.ims.data.NotificationRow
import com.zamzamint.ims.data.PayoutRow
import com.zamzamint.ims.data.ProfileInfo
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.StatementLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.Urbanist
import kotlinx.coroutines.launch
import java.io.File
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale

/*
 * The investor side, drawn after the owner's image (2026-12-10,
 * docs/mobile-app/references/investor-glass-reference.png; DESIGN.md §10): Home, Analytics,
 * Projects (the image's Cards page), Activity and Settings in the bottom bar, and the inner
 * pages in the same look. Only the words and the ideas changed (our name, no currency
 * flags or card numbers); colours, icons, layout and motion follow the image.
 * Every figure is the ERP's; the app adds nothing up.
 */

/** Where a button on the investor side leads. */
enum class InvestorDest {
    Home, Analytics, Projects, Payouts, Statement, Documents, Notifications, More, Profile,
    Feed, Requests, NewRequest, AskQuestion, Agreements, Kyc, Support, Businesses, Account,
}

/** Home's data: the summary, the newest statement lines, the unread count and the account checks (INV-011). */
data class InvestorDashboard(val home: InvestorHome, val recent: List<StatementLine>, val unread: Int, val safety: InvestorSafety? = null)

/**
 * What the person must have in order for money to move: ID checked (KYC), agreements signed and a payout
 * account the office approved. Each comes from its own page's data; null when it could not be read.
 */
data class InvestorSafety(val kyc: String?, val agreementsWaiting: Int, val payoutAccountApproved: Boolean?)

/** Analytics' data: the summary, every payout and every statement line, as the server sent them. */
data class InvestorAnalytics(val home: InvestorHome, val payouts: List<PayoutRow>, val statement: List<StatementLine>)

@Composable
private fun <T> FinLoadable(load: suspend () -> T, onSignedOut: () -> Unit, reloadKey: Any = Unit, content: @Composable (T) -> Unit) =
    Loadable(load, onSignedOut, reloadKey, content = content) // "Try again" is drawn by InkButton, which follows LocalFinLook

// ---------------------------------------------------------------- dates and small helpers

private fun parseDay(raw: String?): LocalDate? = raw?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() }

/** "1 Sep 2026" in the app's language; anything that is not a date is shown as it came. */
private fun prettyDate(raw: String?): String? =
    parseDay(raw)?.format(DateTimeFormatter.ofPattern("d MMM yyyy", Locale.getDefault()))?.let(::localDigits) ?: raw?.takeIf { it.isNotBlank() }

/** "Sep 1, 26" — the short date of a row, as in the image. */
private fun shortDate(raw: String?): String? =
    parseDay(raw)?.format(DateTimeFormatter.ofPattern("d MMM yy", Locale.getDefault()))?.let(::localDigits) ?: raw?.takeIf { it.isNotBlank() }

private fun month(raw: String?): String? = parseDay(raw)?.format(DateTimeFormatter.ofPattern("MMM", Locale.getDefault()))

@Composable
private fun dayLabel(raw: String?): String {
    val day = parseDay(raw) ?: return raw?.takeIf { it.isNotBlank() } ?: stringResource(R.string.fin_not_paid_yet)
    val today = LocalDate.now()
    return when (day) {
        today -> stringResource(R.string.fin_today)
        today.minusDays(1) -> stringResource(R.string.fin_yesterday)
        else -> prettyDate(raw).orEmpty()
    }
}

/** 60.0 → "60%", 33.33 → "33.33%". */
private fun pct(v: Double): String = java.math.BigDecimal(v).setScale(2, java.math.RoundingMode.HALF_UP).stripTrailingZeros().toPlainString() + "%"

private fun dates(start: String?, end: String?) = listOfNotNull(prettyDate(start), prettyDate(end)).joinToString(" – ")

private fun isMoneyOut(amount: String) = amount.trim().startsWith("-")

/** A figure as a number for a chart's height only (never added up). */
private fun num(amount: String?): Double = amount?.trim()?.removePrefix("-")?.toDoubleOrNull() ?: 0.0

@Composable
private fun projectPill(status: String) = when (status) {
    "open" -> FinPill(stringResource(R.string.proj_open), Tone.Amber)
    "running" -> FinPill(stringResource(R.string.proj_running), Tone.Green)
    "closed" -> FinPill(stringResource(R.string.proj_closed), Tone.Neutral)
    "settled" -> FinPill(stringResource(R.string.proj_settled), Tone.Neutral)
    else -> FinPill(status, Tone.Neutral)
}

@Composable
private fun EmptyNote(text: String = stringResource(R.string.empty_list)) {
    Text(text, color = Fin.Muted, fontFamily = Urbanist, fontSize = 15.sp, textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth().padding(vertical = 36.dp))
}

/** Rows grouped by day under a small grey heading ("Yesterday"), inside a white sheet. */
@Composable
private fun <T> ColumnScope.DayGroups(rows: List<T>, day: (T) -> String?, row: @Composable (T) -> Unit) {
    rows.groupBy { day(it)?.take(10) }.forEach { (key, group) ->
        DateHeading(dayLabel(key))
        group.forEach { row(it) }
    }
}

private val sidePad = Modifier.padding(horizontal = 20.dp)

/*
 * A statement line in the person's own words (INV-004/009). The server signs amounts from the
 * investment account's side (money paid to the person is "-"), which read as a loss; here money
 * put in, profit earned and money sent to the person each get their own word, and only a real loss is red.
 */
private enum class LineKind { Invested, Profit, PaidToYou, Loss, Other }

private fun kindOf(l: StatementLine) = when (l.type) {
    "deposit" -> LineKind.Invested
    "profit" -> LineKind.Profit
    "payout", "capital_return", "withdrawal" -> LineKind.PaidToYou
    "loss" -> LineKind.Loss
    else -> LineKind.Other
}

/** The filter chips: All, Invested, Profit, Paid to you. */
private fun matchesKind(l: StatementLine, filter: Int) = when (filter) {
    1 -> kindOf(l) == LineKind.Invested
    2 -> kindOf(l) == LineKind.Profit
    3 -> kindOf(l) == LineKind.PaidToYou
    else -> true
}

@Composable
private fun kindFilters() = listOf(
    stringResource(R.string.fin_all), stringResource(R.string.fin_tx_invested_short),
    stringResource(R.string.fin_profit_short), stringResource(R.string.fin_tx_paid_short),
)

@Composable
private fun lineTitle(l: StatementLine) = when (l.type) {
    "deposit" -> stringResource(R.string.fin_tx_invested)
    "profit" -> stringResource(R.string.fin_tx_profit)
    "payout" -> stringResource(R.string.fin_tx_paid_to_you)
    "capital_return", "withdrawal" -> stringResource(R.string.fin_tx_capital_back)
    "loss" -> stringResource(R.string.fin_tx_loss)
    else -> l.label
}

private fun lineAmount(l: StatementLine) = (if (kindOf(l) == LineKind.Profit) "+" else "") + Money.full(l.amount.trim().removePrefix("-"), l.currency)

@Composable
private fun StatementRow(l: StatementLine, hidden: Boolean = false, onClick: (() -> Unit)? = null) {
    val kind = kindOf(l)
    MoneyRow(
        icon = when (kind) {
            LineKind.Invested -> FinIcons.Wallet
            LineKind.Profit -> FinIcons.TrendUp
            LineKind.PaidToYou -> FinIcons.ArrowDownLeft
            else -> FinIcons.ArrowUpRight
        },
        title = lineTitle(l),
        sub = l.project ?: l.company,
        date = null, // the day is already the group's heading
        amount = if (hidden) HIDDEN else lineAmount(l),
        note = when (kind) {
            LineKind.Invested -> stringResource(R.string.fin_note_put_in)
            LineKind.Profit -> stringResource(R.string.fin_note_earned)
            LineKind.PaidToYou -> stringResource(R.string.fin_note_sent_to_you)
            LineKind.Loss -> stringResource(R.string.fin_note_loss)
            LineKind.Other -> null
        },
        noteColor = when (kind) {
            LineKind.Profit, LineKind.PaidToYou -> Fin.Income
            LineKind.Loss -> Fin.Transfer
            else -> Fin.Muted
        },
        onClick = onClick,
    )
}

private const val HIDDEN = "৳ ••••"

/** One statement line as a receipt (INV-013). */
@Composable
private fun StatementReceipt(l: StatementLine, onDismiss: () -> Unit) {
    ReceiptDialog(
        title = lineTitle(l),
        amount = lineAmount(l),
        lines = listOfNotNull(
            l.project?.let { stringResource(R.string.fin_r_project) to it },
            stringResource(R.string.fin_r_company) to l.company,
            stringResource(R.string.fin_r_date) to prettyDate(l.date).orEmpty(),
        ),
        explain = when (kindOf(l)) {
            LineKind.Invested -> stringResource(R.string.fin_r_invested_explain)
            LineKind.Profit -> stringResource(R.string.fin_r_profit_explain)
            LineKind.PaidToYou -> stringResource(R.string.fin_r_paid_explain)
            else -> null
        },
        onDismiss = onDismiss,
    )
}

/** A plain receipt: what, how much, the facts; Share sends it as text to any app. */
@Composable
private fun ReceiptDialog(title: String, amount: String, lines: List<Pair<String, String>>, explain: String? = null, onDismiss: () -> Unit) {
    val context = LocalContext.current
    val shareLabel = stringResource(R.string.fin_share)
    val brand = stringResource(R.string.inv_brand)
    AlertDialog(
        onDismissRequest = onDismiss,
        containerColor = Fin.White,
        shape = androidx.compose.foundation.shape.RoundedCornerShape(26.dp),
        title = { Text(title, color = Fin.Ink, fontFamily = Urbanist, fontSize = 20.sp, fontWeight = FontWeight.SemiBold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                AmountText(amount, 30.sp)
                lines.filter { it.second.isNotBlank() }.forEach { (k, v) ->
                    Row(verticalAlignment = Alignment.Top) {
                        Text(k, color = Fin.Muted, fontFamily = Urbanist, fontSize = 14.sp, modifier = Modifier.weight(0.42f))
                        Text(v, color = Fin.Ink, fontFamily = Urbanist, fontSize = 14.sp, fontWeight = FontWeight.Medium, textAlign = TextAlign.End, modifier = Modifier.weight(0.58f))
                    }
                }
                explain?.let { Text(it, color = Fin.Text, fontFamily = Urbanist, fontSize = 13.sp, lineHeight = 18.sp) }
            }
        },
        confirmButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.fin_ok), fontWeight = FontWeight.SemiBold) } },
        dismissButton = {
            TextButton(onClick = {
                val text = (listOf(brand, title, amount) + lines.filter { it.second.isNotBlank() }.map { "${it.first}: ${it.second}" } + listOfNotNull(explain)).joinToString("\n")
                val send = android.content.Intent(android.content.Intent.ACTION_SEND).setType("text/plain").putExtra(android.content.Intent.EXTRA_TEXT, text)
                context.startActivity(android.content.Intent.createChooser(send, shareLabel))
            }) { Text(shareLabel) }
        },
    )
}

// ================================================================ Home

@Composable
fun InvestorDashboardScreen(session: Session, load: suspend () -> InvestorDashboard, unread: Int, onSignedOut: () -> Unit, onOpen: (InvestorDest) -> Unit) {
    SkyBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            FinLoadable(load, onSignedOut) { d -> HomeBody(session, d, unread, onOpen) }
        }
    }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
private fun HomeBody(session: Session, d: InvestorDashboard, unread: Int, onOpen: (InvestorDest) -> Unit) {
    val h = d.home
    var hidden by rememberSaveable { mutableStateOf(false) }
    var filter by rememberSaveable { mutableIntStateOf(0) }
    var filtering by rememberSaveable { mutableStateOf(false) }
    var receipt by remember { mutableStateOf<StatementLine?>(null) }
    receipt?.let { StatementReceipt(it) { receipt = null } }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
        // Brand, bell and avatar.
        Row(sidePad.fillMaxWidth().padding(top = 10.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.weight(1f)) { BrandMark() }
            Spacer(Modifier.width(8.dp))
            if (session.sample) { SampleTag(); Spacer(Modifier.width(8.dp)) }
            BellAndAvatar(h.name.ifBlank { session.user.name }, maxOf(unread, d.unread), { onOpen(InvestorDest.Notifications) }, { onOpen(InvestorDest.Profile) })
        }
        Spacer(Modifier.height(26.dp))
        Text(stringResource(R.string.inv_overview), color = Fin.Text, fontFamily = Urbanist, fontSize = 16.sp, modifier = sidePad)
        Spacer(Modifier.height(4.dp))
        Text(stringResource(R.string.inv_welcome), color = Fin.Ink, fontFamily = Urbanist, fontSize = 30.sp, lineHeight = 36.sp, fontWeight = FontWeight.Medium, modifier = sidePad)
        Spacer(Modifier.height(20.dp))

        // The glass cards, swiped sideways; the next one peeks in from the right as in the image.
        val pager = rememberPagerState { 2 }
        HorizontalPager(pager, contentPadding = PaddingValues(start = 20.dp, end = 52.dp), pageSpacing = 12.dp) { page ->
            val scale by animateFloatAsState(if (pager.currentPage == page) 1f else 0.94f, spring(), label = "card")
            PetalCard(Modifier.fillMaxWidth().height(206.dp).graphicsLayer { scaleY = scale }) {
                if (page == 0) {
                    BalanceCard(
                        icon = FinIcons.Wallet, title = stringResource(R.string.inv_my_investment),
                        label = stringResource(R.string.capital_at_work), amount = Money.full(h.capitalAtWork, h.currency), hidden = hidden, onEye = { hidden = !hidden },
                        leftLabel = stringResource(R.string.inv_active_projects), leftValue = stringResource(R.string.inv_active_of, h.activeProjects, maxOf(h.projects, h.activeProjects)),
                        rightLabel = stringResource(R.string.total_invested), rightValue = if (hidden) "••••" else Money.full(h.totalInvested, h.currency),
                    )
                } else {
                    BalanceCard(
                        icon = FinIcons.TrendUp, title = stringResource(R.string.inv_my_profit),
                        label = stringResource(R.string.profit_received), amount = Money.full(h.profitReceived, h.currency), hidden = hidden, onEye = { hidden = !hidden },
                        leftLabel = stringResource(R.string.profit_pending), leftValue = if (hidden) "••••" else Money.full(h.profitPending, h.currency),
                        // When the next profit can come, instead of a second "paid" figure (INV-005).
                        rightLabel = stringResource(R.string.inv_next_profit_after), rightValue = prettyDate(h.nextSettlement?.endDate) ?: "—",
                    )
                }
            }
        }
        Spacer(Modifier.height(14.dp))
        NextProfitStrip(h, d.safety, hidden, onOpen)
        Spacer(Modifier.height(14.dp))

        // Quick actions: two outline pills, the round "⋮" (scrollable on narrow screens) and the pinned black "+".
        Row(sidePad.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(
                Modifier.weight(1f).horizontalScroll(rememberScrollState()),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                OutlinePill(stringResource(R.string.projects_title), { onOpen(InvestorDest.Projects) }, FinIcons.ArrowUpRight)
                OutlinePill(stringResource(R.string.fin_profit_short), { onOpen(InvestorDest.Payouts) }, FinIcons.ArrowDownLeft)
                OutlineCircle(FinIcons.More, stringResource(R.string.nav_more), { onOpen(InvestorDest.More) })
            }
            BlackCircle(FinIcons.Plus, stringResource(R.string.request_new), { onOpen(InvestorDest.NewRequest) })
        }
        Spacer(Modifier.height(16.dp))

        // The menu (owner 2026-12-15): the investor's pages as one grid on Home.
        HomeMenu(onOpen)
        Spacer(Modifier.height(18.dp))

        // The white Transactions sheet.
        WhiteSheet(Modifier.heightIn(min = 420.dp)) {
            SheetHeader(
                stringResource(R.string.fin_transactions),
                left = FinIcons.Filter, onLeft = { filtering = !filtering }, leftOn = filtering || filter != 0,
                right = FinIcons.Search, onRight = { onOpen(InvestorDest.Statement) },
            )
            AnimatedVisibility(filtering) {
                Row(Modifier.padding(bottom = 6.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    kindFilters().forEachIndexed { i, s -> SheetChip(s, filter == i) { filter = i } }
                }
            }
            val rows = d.recent.filter { matchesKind(it, filter) }
            if (rows.isEmpty()) EmptyNote() else DayGroups(rows, { it.date }) { l -> StatementRow(l, hidden) { receipt = l } }
            Text(
                stringResource(R.string.fin_view_all), color = Fin.Muted, fontFamily = Urbanist, fontSize = 14.sp,
                modifier = Modifier.align(Alignment.CenterHorizontally).clip(CircleShape).pressable { onOpen(InvestorDest.Statement) }.padding(horizontal = 16.dp, vertical = 12.dp),
            )
            Spacer(Modifier.height(12.dp))
        }
    }
}

/** Home's menu (owner 2026-12-15): the pages an investor uses most, four to a row. */
private val homeMenu = listOf(
    Triple(InvestorDest.Payouts, R.string.tile_profit_history, FinIcons.Money),
    Triple(InvestorDest.Documents, R.string.tile_documents, FinIcons.Document),
    Triple(InvestorDest.Feed, R.string.feed_title, FinIcons.Feed),
    Triple(InvestorDest.Support, R.string.my_support_title, FinIcons.Chat),
    Triple(InvestorDest.Statement, R.string.fin_transactions, FinIcons.Receipt),
    Triple(InvestorDest.Requests, R.string.my_requests_title, FinIcons.Task),
    Triple(InvestorDest.Agreements, R.string.home_tile_agreements, FinIcons.Briefcase),
    Triple(InvestorDest.Kyc, R.string.inv_menu_kyc, FinIcons.Shield),
)

@Composable
private fun HomeMenu(onOpen: (InvestorDest) -> Unit) {
    GlassCard(sidePad.fillMaxWidth(), padding = 14.dp, strong = true) {
        Text(stringResource(R.string.inv_menu_title), color = Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = FontWeight.SemiBold)
        Spacer(Modifier.height(12.dp))
        homeMenu.chunked(4).forEachIndexed { row, cells ->
            if (row > 0) Spacer(Modifier.height(12.dp))
            Row(Modifier.fillMaxWidth()) {
                cells.forEach { (dest, label, icon) ->
                    Column(
                        Modifier.weight(1f).clip(androidx.compose.foundation.shape.RoundedCornerShape(16.dp)).pressable { onOpen(dest) }.padding(vertical = 4.dp),
                        horizontalAlignment = Alignment.CenterHorizontally,
                    ) {
                        IconDisc(icon, 52.dp, fill = Fin.White)
                        Spacer(Modifier.height(7.dp))
                        Text(
                            stringResource(label), color = Fin.Text, fontFamily = Urbanist, fontSize = 12.sp, lineHeight = 15.sp,
                            textAlign = TextAlign.Center, maxLines = 2, overflow = TextOverflow.Ellipsis,
                        )
                    }
                }
                repeat(4 - cells.size) { Spacer(Modifier.weight(1f)) }
            }
        }
    }
}

@Composable
private fun SheetChip(text: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        Modifier.height(34.dp).clip(CircleShape).background(if (selected) Fin.Ink else Fin.Field).pressable(onClick).padding(horizontal = 14.dp),
        contentAlignment = Alignment.Center,
    ) { Text(text, color = if (selected) Fin.White else Fin.Ink, fontFamily = Urbanist, fontSize = 13.sp, fontWeight = FontWeight.Medium) }
}

/**
 * "When is my next profit, and is everything in order?" in five seconds (INV-005/011): the profit
 * approved and waiting to be sent, when the next one can come, and the three account checks.
 */
@Composable
private fun NextProfitStrip(h: InvestorHome, safety: InvestorSafety?, hidden: Boolean, onOpen: (InvestorDest) -> Unit) {
    val pending = h.profitPending.toBigDecimalOrNull()?.signum() == 1
    GlassCard(sidePad.fillMaxWidth(), padding = 14.dp, strong = true, onClick = { onOpen(InvestorDest.Payouts) }) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconDisc(FinIcons.Calendar, 40.dp, fill = Fin.White)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                if (pending) {
                    Text(
                        localDigits(stringResource(R.string.inv_profit_on_the_way, if (hidden) HIDDEN else Money.full(h.profitPending, h.currency))),
                        color = Fin.Ink, fontFamily = Urbanist, fontSize = 15.sp, fontWeight = FontWeight.SemiBold,
                    )
                }
                val next = h.nextSettlement
                Text(
                    if (next != null) stringResource(R.string.inv_next_profit_line, next.project, prettyDate(next.endDate).orEmpty())
                    else stringResource(R.string.inv_no_next_profit),
                    color = if (pending) Fin.Muted else Fin.Ink, fontFamily = Urbanist, fontSize = if (pending) 13.sp else 15.sp, lineHeight = 18.sp,
                )
            }
            Icon(FinIcons.ChevronRight, contentDescription = null, tint = Fin.Faint)
        }
        if (safety != null) {
            Spacer(Modifier.height(10.dp))
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                when (safety.kyc) {
                    null -> Unit
                    "verified", "approved" -> CheckPill(stringResource(R.string.inv_check_kyc_ok), Tone.Green) { onOpen(InvestorDest.Kyc) }
                    "pending", "submitted" -> CheckPill(stringResource(R.string.inv_check_kyc_waiting), Tone.Amber) { onOpen(InvestorDest.Kyc) }
                    else -> CheckPill(stringResource(R.string.inv_check_kyc_needed), Tone.Red) { onOpen(InvestorDest.Kyc) }
                }
                if (safety.agreementsWaiting > 0) CheckPill(stringResource(R.string.inv_check_agreements, safety.agreementsWaiting), Tone.Amber) { onOpen(InvestorDest.Agreements) }
                else CheckPill(stringResource(R.string.inv_check_agreements_ok), Tone.Green) { onOpen(InvestorDest.Agreements) }
                when (safety.payoutAccountApproved) {
                    null -> Unit
                    true -> CheckPill(stringResource(R.string.inv_check_bank_ok), Tone.Green) { onOpen(InvestorDest.Account) }
                    false -> CheckPill(stringResource(R.string.inv_check_bank_needed), Tone.Amber) { onOpen(InvestorDest.Account) }
                }
            }
        }
    }
}

@Composable
private fun CheckPill(text: String, tone: Tone, onClick: () -> Unit) {
    Box(Modifier.clip(CircleShape).pressable(onClick)) { FinPill(text, tone) }
}

/** One glass card of Home: title row, the big figure with the eye, two small figures at the bottom. */
@Composable
private fun BalanceCard(
    icon: ImageVector, title: String, label: String, amount: String, hidden: Boolean, onEye: () -> Unit,
    leftLabel: String, leftValue: String, rightLabel: String, rightValue: String,
) {
    Column(Modifier.fillMaxSize()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(34.dp).clip(CircleShape).background(Fin.White), contentAlignment = Alignment.Center) {
                Icon(icon, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(18.dp))
            }
            Spacer(Modifier.width(10.dp))
            Text(title, color = Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = FontWeight.SemiBold)
        }
        Spacer(Modifier.weight(1f))
        Text(label, color = Fin.Text, fontFamily = Urbanist, fontSize = 15.sp)
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.weight(1f, fill = false)) {
                Crossfade(hidden, label = "amount") { h -> AmountText(if (h) "৳ ••••••" else amount, 30.sp) }
            }
            Spacer(Modifier.width(10.dp))
            Icon(
                if (hidden) FinIcons.EyeSlash else FinIcons.Eye,
                contentDescription = stringResource(if (hidden) R.string.inv_show_amounts else R.string.inv_hide_amounts),
                tint = Fin.Ink, modifier = Modifier.size(22.dp).clip(CircleShape).pressable(onEye),
            )
        }
        Spacer(Modifier.weight(1f))
        Row(horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.Bottom) {
            Column(Modifier.weight(1f)) {
                Text(leftLabel, color = Fin.Muted, fontFamily = Urbanist, fontSize = 12.sp, lineHeight = 15.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(localDigits(leftValue), color = Fin.Text, fontFamily = Urbanist, fontSize = 16.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Column(Modifier.weight(1f), horizontalAlignment = Alignment.End) {
                Text(rightLabel, color = Fin.Muted, fontFamily = Urbanist, fontSize = 12.sp, lineHeight = 15.sp, textAlign = TextAlign.End, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(localDigits(rightValue), color = Fin.Text, fontFamily = Urbanist, fontSize = 16.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

// ================================================================ Analytics

@Composable
fun InvestorAnalyticsScreen(session: Session, load: suspend () -> InvestorAnalytics, unread: Int, onSignedOut: () -> Unit, onOpen: (InvestorDest) -> Unit) {
    SkyBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            TabHeader(stringResource(R.string.inv_analytics), session.user.name, session.sample, unread, { onOpen(InvestorDest.Notifications) }, { onOpen(InvestorDest.Profile) })
            FinLoadable(load, onSignedOut) { a -> AnalyticsBody(a, onOpen) }
        }
    }
}

@Composable
private fun AnalyticsBody(a: InvestorAnalytics, onOpen: (InvestorDest) -> Unit) {
    val h = a.home
    var latest by rememberSaveable { mutableStateOf(true) }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp)) {
        // ---- profit (the image's "My Income")
        Spacer(Modifier.height(14.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(stringResource(R.string.profit_received), color = Fin.Text, fontFamily = Urbanist, fontSize = 19.sp, modifier = Modifier.weight(1f))
            RangePill(latest) { latest = it }
        }
        Spacer(Modifier.height(10.dp))
        AmountText(Money.full(h.profitReceived, h.currency), 34.sp)
        Spacer(Modifier.height(6.dp))
        TrendLine(up = true, figure = Money.full(h.profitPending, h.currency), words = stringResource(R.string.inv_due_to_you))
        Spacer(Modifier.height(8.dp))
        // one column per payout, oldest first; payouts not paid yet come last
        val payouts = a.payouts.sortedWith(compareBy<PayoutRow> { it.paidAt == null }.thenBy { it.paidAt }).let { if (latest) it.takeLast(7) else it }
        if (payouts.isEmpty()) EmptyNote()
        else LineBarChart(
            payouts.map { p -> ChartPoint(month(p.paidAt) ?: stringResource(R.string.inv_due_short), num(p.profitShare), Money.full(p.profitShare, p.currency)) },
        )
        Box(Modifier.fillMaxWidth().padding(vertical = 22.dp).height(1.dp).background(Fin.Line))

        // ---- money put in (the image's "My Expenses")
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(stringResource(R.string.inv_money_invested), color = Fin.Text, fontFamily = Urbanist, fontSize = 19.sp, modifier = Modifier.weight(1f))
            RangePill(latest) { latest = it }
        }
        Spacer(Modifier.height(10.dp))
        AmountText(Money.full(h.totalInvested, h.currency), 34.sp)
        Spacer(Modifier.height(6.dp))
        TrendLine(up = false, figure = Money.full(h.paidOut, h.currency), words = stringResource(R.string.inv_paid_out_to_you))
        Spacer(Modifier.height(8.dp))
        val lines = a.statement.sortedBy { it.date }.let { if (latest) it.takeLast(12) else it }
        val ins = lines.filter { kindOf(it) == LineKind.Invested }
        val profits = lines.filter { kindOf(it) == LineKind.Profit }
        val outs = lines.filter { kindOf(it) == LineKind.PaidToYou }
        val main = ins.ifEmpty { lines }
        if (main.isEmpty()) EmptyNote()
        else {
            val months = lines.mapNotNull { month(it.date) }.distinct()
            val labels = if (months.size <= 7) months else List(7) { months[it * (months.size - 1) / 6] }
            WaveChart(
                series = listOf(main.map { num(it.amount) }, profits.map { num(it.amount) }, outs.map { num(it.amount) }),
                labels = labels,
                tooltips = main.map { Money.full(it.amount.removePrefix("-"), it.currency) },
            )
            // What the three lines are (INV-008); each line has its own scale, the tooltip gives the amount.
            Spacer(Modifier.height(10.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                LegendDot(Fin.Ink, stringResource(R.string.fin_tx_invested_short))
                LegendDot(Fin.Income, stringResource(R.string.fin_profit_short))
                LegendDot(Fin.Muted, stringResource(R.string.fin_tx_paid_short))
            }
        }
        Spacer(Modifier.height(18.dp))

        // ---- the figures card (the image's "Food / Healthcare / Electricity")
        FinCard(Modifier.fillMaxWidth(), padding = 14.dp) {
            FigureLine(FinIcons.Wallet, stringResource(R.string.capital_at_work), Money.full(h.capitalAtWork, h.currency)) { onOpen(InvestorDest.Projects) }
            FigureLine(FinIcons.Wallet, stringResource(R.string.profit_pending), Money.full(h.profitPending, h.currency)) { onOpen(InvestorDest.Payouts) }
            FigureLine(FinIcons.Money, stringResource(R.string.fin_paid_out), Money.full(h.paidOut, h.currency)) { onOpen(InvestorDest.Payouts) }
        }
        Spacer(Modifier.height(24.dp))
    }
}

@Composable
private fun LegendDot(color: androidx.compose.ui.graphics.Color, text: String) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(10.dp).clip(CircleShape).background(color))
        Spacer(Modifier.width(6.dp))
        Text(text, color = Fin.Text, fontFamily = Urbanist, fontSize = 13.sp)
    }
}

@Composable
private fun RangePill(latest: Boolean, onPick: (Boolean) -> Unit) {
    var open by remember { mutableStateOf(false) }
    Box {
        DropPill(stringResource(if (latest) R.string.inv_latest else R.string.inv_all_time)) { open = true }
        DropdownMenu(open, { open = false }, containerColor = Fin.White) {
            DropdownMenuItem({ Text(stringResource(R.string.inv_latest), fontFamily = Urbanist) }, { onPick(true); open = false })
            DropdownMenuItem({ Text(stringResource(R.string.inv_all_time), fontFamily = Urbanist) }, { onPick(false); open = false })
        }
    }
}

/** "▲ ৳80,000 due to you" under a big figure (the image's "▲ 6.9% Form last week"). */
@Composable
private fun TrendLine(up: Boolean, figure: String, words: String) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Icon(if (up) Icons.Outlined.ArrowDropUp else Icons.Outlined.ArrowDropDown, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(22.dp))
        Text(localDigits(figure), color = Fin.Ink, fontFamily = Urbanist, fontSize = 14.sp, fontWeight = FontWeight.Medium)
        Spacer(Modifier.width(6.dp))
        Text(words, color = Fin.Muted, fontFamily = Urbanist, fontSize = 14.sp)
    }
}

@Composable
private fun FigureLine(icon: ImageVector, label: String, value: String, onClick: () -> Unit) {
    Row(Modifier.fillMaxWidth().clip(CircleShape).pressable(onClick).padding(horizontal = 6.dp, vertical = 11.dp), verticalAlignment = Alignment.CenterVertically) {
        IconDisc(icon, 38.dp)
        Spacer(Modifier.width(14.dp))
        Text(label, color = Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
        AmountText(value, 16.sp)
    }
}

// ================================================================ Projects (the image's Cards page)

@Composable
fun InvestorProjectsScreen(session: Session, load: suspend () -> List<MyProject>, onSignedOut: () -> Unit, onDest: (InvestorDest) -> Unit = {}, onAsk: (MyProject) -> Unit = { onDest(InvestorDest.AskQuestion) }, onOpen: (MyProject) -> Unit) {
    SkyBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            Row(Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, top = 10.dp, bottom = 6.dp).heightIn(min = 52.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.projects_title), style = MaterialTheme.typography.headlineMedium, color = Fin.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                if (session.sample) SampleTag()
                SmallWhitePill(stringResource(R.string.request_new)) { onDest(InvestorDest.NewRequest) }
            }
            FinLoadable(load, onSignedOut) { projects ->
                if (projects.isEmpty()) {
                    EmptyNote()
                    return@FinLoadable
                }
                var front by rememberSaveable { mutableIntStateOf(0) }
                val p = projects[front.coerceIn(0, projects.lastIndex)]
                Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp)) {
                    Spacer(Modifier.height(8.dp))
                    CardStack(projects, front) { front = it }
                    Spacer(Modifier.height(26.dp))
                    // Every button acts on the project in front (INV-001).
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceEvenly) {
                        CircleAction(FinIcons.Chat, stringResource(R.string.inv_ask_short), { onAsk(p) }, Modifier.weight(1f))
                        CircleAction(FinIcons.Money, stringResource(R.string.fin_profit_short), { onDest(InvestorDest.Payouts) }, Modifier.weight(1f))
                        CircleAction(FinIcons.Document, stringResource(R.string.tile_documents), { onDest(InvestorDest.Documents) }, Modifier.weight(1f))
                    }
                    Spacer(Modifier.height(26.dp))
                    BlackPill(stringResource(R.string.inv_open_project_named, p.code.ifBlank { p.name }), { onOpen(p) }, Modifier.fillMaxWidth(), leading = FinIcons.Briefcase)
                    Spacer(Modifier.height(120.dp))
                }
            }
        }
    }
}

/** The stacked glass cards: the chosen project in front, up to three more peeking above it. Tap one to bring it forward. */
@Composable
private fun CardStack(projects: List<MyProject>, front: Int, onPick: (Int) -> Unit) {
    val n = projects.size
    val behind = minOf(n - 1, 3)
    val step = 42.dp
    Box(Modifier.fillMaxWidth().height(206.dp + step * behind)) {
        projects.forEachIndexed { i, p ->
            val pos = (i - front + n) % n
            if (pos > 3) return@forEachIndexed
            val y by animateFloatAsState((behind - pos) * step.value, spring(dampingRatio = 0.8f, stiffness = 300f), label = "y")
            val scale by animateFloatAsState(1f - 0.06f * pos, spring(stiffness = 300f), label = "s")
            val alpha by animateFloatAsState(if (pos == 0) 1f else 0.96f - 0.04f * pos, label = "a")
            PetalCard(
                Modifier
                    .zIndex(-pos.toFloat())
                    .graphicsLayer { translationY = y.dp.toPx(); scaleX = scale; scaleY = scale; this.alpha = alpha; transformOrigin = androidx.compose.ui.graphics.TransformOrigin(0.5f, 0f) }
                    .fillMaxWidth().height(206.dp)
                    .then(if (pos == 0) Modifier else Modifier.pressable { onPick(i) }),
                padding = 16.dp,
                solid = true,
            ) { ProjectCardFace(p, peek = pos != 0) }
        }
    }
}

@Composable
private fun ProjectCardFace(p: MyProject, peek: Boolean = false) {
    Column(Modifier.fillMaxSize().graphicsLayer { alpha = if (peek) 0.55f else 1f }) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(26.dp).clip(androidx.compose.foundation.shape.RoundedCornerShape(8.dp)).background(Fin.White), contentAlignment = Alignment.Center) {
                Text("Z", color = Fin.Ink, fontFamily = Urbanist, fontWeight = FontWeight.Bold, fontSize = 15.sp)
            }
            Spacer(Modifier.width(8.dp))
            Text(p.company.ifBlank { stringResource(R.string.inv_brand) }, color = Fin.Ink, fontFamily = Urbanist, fontSize = 20.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
            Spacer(Modifier.width(8.dp))
            projectPill(p.status)
        }
        // A card behind the front one shows only its top line, as in the image.
        if (peek) return@Column
        Spacer(Modifier.weight(1f))
        // The person's own money in this project (INV-008).
        p.myCapital?.let { cap ->
            Text(stringResource(R.string.inv_your_money), color = Fin.Text.copy(alpha = 0.75f), fontFamily = Urbanist, fontSize = 13.sp)
            Row(verticalAlignment = Alignment.Bottom) {
                AmountText(Money.full(cap, p.currency), 24.sp)
                p.myProfit?.takeIf { it.toBigDecimalOrNull()?.signum() == 1 }?.let { pr ->
                    Spacer(Modifier.width(10.dp))
                    Text(localDigits(stringResource(R.string.inv_profit_plus, Money.full(pr, p.currency))), color = Fin.Income, fontFamily = Urbanist, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, modifier = Modifier.padding(bottom = 3.dp))
                }
            }
        }
        Spacer(Modifier.weight(1f))
        Text(dates(p.startDate, p.endDate).ifBlank { stringResource(R.string.projects_title) }, color = Fin.Text.copy(alpha = 0.75f), fontFamily = Urbanist, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Row(verticalAlignment = Alignment.Bottom) {
            Text(p.name, color = Fin.Ink, fontFamily = Urbanist, fontSize = 22.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
            Spacer(Modifier.width(10.dp))
            Text(p.code, color = Fin.Ink.copy(alpha = 0.72f), fontFamily = Urbanist, fontSize = 22.sp, fontWeight = FontWeight.Bold, maxLines = 1)
        }
    }
}

// ================================================================ Project detail

@Composable
fun InvestorProjectDetailScreen(session: Session, currency: String, load: suspend () -> MyProjectDetail, onSignedOut: () -> Unit, onBack: () -> Unit) {
    FinFrame(stringResource(R.string.tile_my_projects), session.sample, onBack) {
        FinLoadable(load, onSignedOut) { d ->
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                Spacer(Modifier.height(2.dp))
                PetalCard(Modifier.fillMaxWidth().height(206.dp)) {
                    Column(Modifier.fillMaxSize()) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(d.plan.code.ifBlank { d.plan.name }, color = Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
                            projectPill(d.plan.status)
                        }
                        Spacer(Modifier.weight(1f))
                        d.figures?.let { f ->
                            Text(stringResource(R.string.my_capital), color = Fin.Text, fontFamily = Urbanist, fontSize = 15.sp)
                            AmountText(Money.full(f.myCapital, currency), 30.sp)
                        }
                        Spacer(Modifier.weight(1f))
                        Text(d.plan.name, color = Fin.Ink, fontFamily = Urbanist, fontSize = 18.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        dates(d.plan.startDate, d.plan.endDate).takeIf { it.isNotBlank() }?.let {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Icon(FinIcons.Calendar, contentDescription = null, tint = Fin.Muted, modifier = Modifier.size(14.dp))
                                Spacer(Modifier.width(6.dp))
                                Text(it, color = Fin.Muted, fontFamily = Urbanist, fontSize = 13.sp)
                            }
                        }
                    }
                }
                d.figures?.let { f ->
                    FinCard(Modifier.fillMaxWidth(), padding = 14.dp) {
                        if (f.estimated) Row(Modifier.padding(start = 6.dp, bottom = 4.dp)) { FinPill(stringResource(R.string.estimated), Tone.Amber) }
                        FigureLine(FinIcons.Money, stringResource(R.string.my_share), Money.full(f.myShare, currency)) {}
                        FigureLine(FinIcons.TrendUp, stringResource(R.string.net_profit), Money.full(f.netProfit, currency)) {}
                        FigureLine(FinIcons.Wallet, stringResource(R.string.revenue), Money.full(f.revenue, currency)) {}
                        // How the share was worked out, in plain words (INV-005).
                        val pool = f.investorPool
                        if (pool != null && (f.netProfit.toBigDecimalOrNull()?.signum() ?: 0) == 1) {
                            Text(
                                localDigits(
                                    stringResource(
                                        R.string.fin_share_explain,
                                        Money.full(f.netProfit, currency), pct(f.investorSharePercent), Money.full(pool, currency),
                                        Money.full(f.myCapital, currency), pct(f.myCapitalPercent), Money.full(f.myShare, currency),
                                    ),
                                ),
                                color = Fin.Text, fontFamily = Urbanist, fontSize = 13.sp, lineHeight = 19.sp,
                                modifier = Modifier.padding(horizontal = 6.dp, vertical = 8.dp),
                            )
                            if (f.estimated) Text(stringResource(R.string.fin_share_estimate_note), color = Fin.Muted, fontFamily = Urbanist, fontSize = 12.sp, modifier = Modifier.padding(horizontal = 6.dp))
                        }
                    }
                }
                d.plan.description?.takeIf { it.isNotBlank() }?.let { text ->
                    GlassCard(Modifier.fillMaxWidth()) { Text(text, color = Fin.Text, fontFamily = Urbanist, fontSize = 15.sp, lineHeight = 21.sp) }
                }
                if (d.milestones.isNotEmpty()) {
                    FinCard(Modifier.fillMaxWidth()) {
                        Text(stringResource(R.string.milestones_title), style = MaterialTheme.typography.titleLarge, color = Fin.Ink)
                        Spacer(Modifier.height(6.dp))
                        d.milestones.forEach { m ->
                            Row(Modifier.padding(vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                                Box(
                                    Modifier.size(24.dp).clip(CircleShape).background(if (m.done) Fin.Ink else Fin.White).border(1.5.dp, if (m.done) Fin.Ink else Fin.Line, CircleShape),
                                    contentAlignment = Alignment.Center,
                                ) { if (m.done) Icon(FinIcons.Check, contentDescription = null, tint = Fin.White, modifier = Modifier.size(15.dp)) }
                                Spacer(Modifier.width(12.dp))
                                Text(m.title, color = Fin.Ink, fontFamily = Urbanist, fontSize = 15.sp, modifier = Modifier.weight(1f))
                                Text(prettyDate(m.doneOn ?: m.dueOn).orEmpty(), color = Fin.Muted, fontFamily = Urbanist, fontSize = 12.sp)
                            }
                        }
                    }
                }
                if (d.updates.isNotEmpty()) {
                    SectionHeader(stringResource(R.string.updates_title))
                    d.updates.forEach { u ->
                        GlassCard(Modifier.fillMaxWidth(), strong = true) {
                            Text(u.title, color = Fin.Ink, fontFamily = Urbanist, fontSize = 17.sp, fontWeight = FontWeight.SemiBold)
                            u.publishedAt?.let { Text(dayLabel(it), color = Fin.Muted, fontFamily = Urbanist, fontSize = 13.sp) }
                            u.body?.takeIf { it.isNotBlank() }?.let {
                                Spacer(Modifier.height(6.dp))
                                Text(it, color = Fin.Text, fontFamily = Urbanist, fontSize = 15.sp, lineHeight = 21.sp)
                            }
                        }
                    }
                }
                Spacer(Modifier.height(20.dp))
            }
        }
    }
}

// ================================================================ Profit history

@Composable
fun InvestorPayoutsScreen(session: Session, load: suspend () -> List<PayoutRow>, onSignedOut: () -> Unit, onBack: () -> Unit) {
    var filter by rememberSaveable { mutableIntStateOf(0) }
    var open by remember { mutableStateOf<PayoutRow?>(null) }
    open?.let { PayoutReceipt(it) { open = null } }
    FinFrame(stringResource(R.string.tile_profit_history), session.sample, onBack) {
        ChipRow(listOf(stringResource(R.string.fin_all), stringResource(R.string.payout_paid), stringResource(R.string.payout_pending)), filter) { filter = it }
        Spacer(Modifier.height(10.dp))
        FinLoadable(load, onSignedOut) { all ->
            val rows = all.filter { filter == 0 || (filter == 1) == (it.paymentStatus == "paid") }
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
                WhiteSheet(Modifier.heightIn(min = 560.dp)) {
                    Spacer(Modifier.height(8.dp))
                    if (rows.isEmpty()) EmptyNote()
                    DayGroups(rows, { it.paidAt }) { p ->
                        val paid = p.paymentStatus == "paid"
                        MoneyRow(
                            icon = FinIcons.Money,
                            title = p.project ?: "—",
                            sub = localDigits(stringResource(R.string.profit_share) + " " + Money.full(p.profitShare, p.currency)),
                            date = null,
                            amount = "+" + Money.full(p.totalPayout, p.currency),
                            note = stringResource(if (paid) R.string.payout_paid else R.string.fin_payout_on_the_way),
                            noteColor = if (paid) Fin.Income else Fin.Amber,
                            onClick = { open = p },
                        )
                    }
                    Spacer(Modifier.height(20.dp))
                }
            }
        }
    }
}

/** A payout as a receipt: the money, the reference, and how it is made up (INV-005/013). */
@Composable
private fun PayoutReceipt(p: PayoutRow, onDismiss: () -> Unit) {
    val paid = p.paymentStatus == "paid"
    val none = stringResource(R.string.fin_r_none)
    ReceiptDialog(
        title = p.project ?: stringResource(R.string.tile_profit_history),
        amount = Money.full(p.totalPayout, p.currency),
        lines = listOf(
            stringResource(R.string.fin_r_status) to stringResource(if (paid) R.string.payout_paid else R.string.fin_payout_on_the_way),
            stringResource(R.string.fin_r_paid_on) to (prettyDate(p.paidAt) ?: none),
            stringResource(R.string.fin_r_your_money) to Money.full(p.investmentAmount, p.currency),
            stringResource(R.string.profit_share) to Money.full(p.profitShare, p.currency),
            stringResource(R.string.fin_r_capital_back) to Money.full(p.principalReturned, p.currency),
            stringResource(R.string.fin_r_reference) to (p.paymentReference ?: none),
            stringResource(R.string.fin_r_company) to p.company,
        ).map { (k, v) -> k to localDigits(v) },
        explain = stringResource(if (paid) R.string.fin_r_payout_paid_explain else R.string.fin_r_payout_pending_explain),
        onDismiss = onDismiss,
    )
}

// ================================================================ Activity (all transactions)

@Composable
fun InvestorStatementScreen(
    session: Session,
    load: suspend () -> List<StatementLine>,
    onSignedOut: () -> Unit,
    onBack: (() -> Unit)?,
    unread: Int = 0,
    onOpen: (InvestorDest) -> Unit = {},
    loadSummary: suspend () -> InvestorHome? = { null },
) {
    var filter by rememberSaveable { mutableIntStateOf(0) }
    var query by rememberSaveable { mutableStateOf("") }
    var period by rememberSaveable { mutableIntStateOf(0) }
    var project by rememberSaveable { mutableStateOf<String?>(null) }
    var receipt by remember { mutableStateOf<StatementLine?>(null) }
    receipt?.let { StatementReceipt(it) { receipt = null } }
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val pdfText = statementPdfText()
    SkyBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            TabHeader(stringResource(R.string.inv_activity), session.user.name, session.sample, unread, { onOpen(InvestorDest.Notifications) }, { onOpen(InvestorDest.Profile) }, onBack = onBack)
            OutlinedTextField(
                value = query,
                onValueChange = { query = it },
                placeholder = { Text(stringResource(R.string.fin_search_statement), fontFamily = Urbanist, color = Fin.Muted) },
                leadingIcon = { Icon(FinIcons.Search, contentDescription = null, tint = Fin.Ink) },
                trailingIcon = if (query.isNotEmpty()) ({ Icon(FinIcons.Close, contentDescription = null, tint = Fin.Muted, modifier = Modifier.clip(CircleShape).pressable { query = "" }.padding(6.dp)) }) else null,
                singleLine = true,
                shape = CircleShape,
                colors = OutlinedTextFieldDefaults.colors(
                    focusedBorderColor = Fin.GlassRim, unfocusedBorderColor = Fin.GlassRim,
                    focusedContainerColor = Fin.GlassStrong, unfocusedContainerColor = Fin.Glass, cursorColor = Fin.Ink,
                ),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 6.dp),
            )
            ChipRow(kindFilters(), filter) { filter = it }
            FinLoadable(load, onSignedOut) { all ->
                val q = query.trim()
                val titles = all.associateWith { lineTitle(it) }
                val since = when (period) {
                    1 -> LocalDate.now().minusMonths(3)
                    2 -> LocalDate.now().withDayOfYear(1)
                    3 -> LocalDate.now().minusYears(1).withDayOfYear(1)
                    else -> null
                }
                val until = if (period == 3) LocalDate.now().withDayOfYear(1).minusDays(1) else null
                val projects = all.mapNotNull { l -> l.project?.let { (l.projectKey ?: it) to it } }.distinct()
                val rows = all.filter { l ->
                    val day = parseDay(l.date)
                    matchesKind(l, filter) &&
                        (since == null || (day != null && !day.isBefore(since))) &&
                        (until == null || (day != null && !day.isAfter(until))) &&
                        (project == null || (l.projectKey ?: l.project) == project) &&
                        (q.isEmpty() || titles[l].orEmpty().contains(q, true) || l.project.orEmpty().contains(q, true) || l.company.contains(q, true))
                }
                // Date range and project (INV-006); the PDF holds exactly the rows on screen.
                Row(Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                    PeriodPill(period) { period = it }
                    ProjectPill(projects, project) { project = it }
                }
                Spacer(Modifier.height(10.dp))
                Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
                    WhiteSheet(Modifier.heightIn(min = 560.dp)) {
                        SheetHeader(stringResource(R.string.fin_transactions), null, {}, null, {})
                        val shown = listOf(
                            projects.firstOrNull { it.first == project }?.second ?: stringResource(R.string.fin_all_projects),
                            stringResource(listOf(R.string.fin_period_all, R.string.fin_period_3m, R.string.fin_period_this_year, R.string.fin_period_last_year)[period]),
                        ).joinToString(" · ")
                        Box(Modifier.align(Alignment.End).padding(bottom = 6.dp)) {
                            SmallWhitePill(stringResource(R.string.fin_pdf_button)) {
                                scope.launch {
                                    val summary = runCatching { loadSummary() }.getOrNull()
                                    val file = writeStatementPdf(context, pdfText, rows.map { l -> listOf(prettyDate(l.date).orEmpty(), titles[l].orEmpty(), l.project ?: l.company, lineAmount(l)) }, summary, shown)
                                    sharePdf(context, file, pdfText.share)
                                }
                            }
                        }
                        if (rows.isEmpty()) EmptyNote(if (q.isNotEmpty()) stringResource(R.string.fin_no_match) else stringResource(R.string.empty_list))
                        DayGroups(rows, { it.date }) { l -> StatementRow(l) { receipt = l } }
                        Spacer(Modifier.height(120.dp))
                    }
                }
            }
        }
    }
}

@Composable
private fun PeriodPill(period: Int, onPick: (Int) -> Unit) {
    var open by remember { mutableStateOf(false) }
    val names = listOf(R.string.fin_period_all, R.string.fin_period_3m, R.string.fin_period_this_year, R.string.fin_period_last_year)
    Box {
        DropPill(stringResource(names[period])) { open = true }
        DropdownMenu(open, { open = false }, containerColor = Fin.White) {
            names.forEachIndexed { i, n -> DropdownMenuItem({ Text(stringResource(n), fontFamily = Urbanist) }, { onPick(i); open = false }) }
        }
    }
}

@Composable
private fun ProjectPill(projects: List<Pair<String, String>>, chosen: String?, onPick: (String?) -> Unit) {
    if (projects.isEmpty()) return
    var open by remember { mutableStateOf(false) }
    Box {
        DropPill(projects.firstOrNull { it.first == chosen }?.second?.substringBefore(" — ") ?: stringResource(R.string.fin_all_projects)) { open = true }
        DropdownMenu(open, { open = false }, containerColor = Fin.White) {
            DropdownMenuItem({ Text(stringResource(R.string.fin_all_projects), fontFamily = Urbanist) }, { onPick(null); open = false })
            projects.forEach { (key, label) -> DropdownMenuItem({ Text(label, fontFamily = Urbanist) }, { onPick(key); open = false }) }
        }
    }
}

// ================================================================ Documents

@Composable
fun InvestorDocumentsScreen(session: Session, load: suspend () -> List<DocumentRow>, download: suspend (DocumentRow) -> File, onSignedOut: () -> Unit, onBack: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var opening by remember { mutableStateOf<Long?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val noApp = stringResource(R.string.no_app_to_open)

    var query by rememberSaveable { mutableStateOf("") }
    FinFrame(stringResource(R.string.tile_documents), session.sample, onBack) {
        FinLoadable(load, onSignedOut) { all ->
            val q = query.trim()
            val rows = all.filter { q.isEmpty() || it.label.contains(q, true) || it.about.contains(q, true) || it.company.contains(q, true) }
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
                // Search (INV-006): by paper or project.
                OutlinedTextField(
                    value = query,
                    onValueChange = { query = it },
                    placeholder = { Text(stringResource(R.string.fin_search_documents), fontFamily = Urbanist, color = Fin.Muted) },
                    leadingIcon = { Icon(FinIcons.Search, contentDescription = null, tint = Fin.Ink) },
                    singleLine = true,
                    shape = CircleShape,
                    colors = OutlinedTextFieldDefaults.colors(
                        focusedBorderColor = Fin.GlassRim, unfocusedBorderColor = Fin.GlassRim,
                        focusedContainerColor = Fin.GlassStrong, unfocusedContainerColor = Fin.Glass, cursorColor = Fin.Ink,
                    ),
                    modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 6.dp),
                )
                Spacer(Modifier.height(6.dp))
                WhiteSheet(Modifier.heightIn(min = 600.dp)) {
                    Spacer(Modifier.height(8.dp))
                    if (rows.isEmpty()) EmptyNote(if (q.isNotEmpty()) stringResource(R.string.fin_no_match) else stringResource(R.string.empty_list))
                    DayGroups(rows, { it.createdAt }) { doc ->
                        MoneyRow(
                            icon = FinIcons.Document,
                            title = doc.label,
                            sub = doc.about.ifBlank { doc.company },
                            date = null,
                            amount = null,
                            trailing = {
                                Box(
                                    Modifier.height(34.dp).clip(CircleShape).border(1.dp, Fin.Line, CircleShape).padding(horizontal = 14.dp),
                                    contentAlignment = Alignment.Center,
                                ) { Text(stringResource(if (opening == doc.id) R.string.opening_document else R.string.download), color = Fin.Ink, fontFamily = Urbanist, fontSize = 13.sp, fontWeight = FontWeight.Medium) }
                            },
                            onClick = {
                                if (opening == null) {
                                    opening = doc.id
                                    scope.launch {
                                        runCatching { download(doc) }.onSuccess { openFile(context, it, noApp) }.onFailure { error = it }
                                        opening = null
                                    }
                                }
                            },
                        )
                    }
                    Spacer(Modifier.height(20.dp))
                }
            }
        }
    }

    error?.let { e ->
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
            onDismissRequest = { error = null },
            text = { Text(if (session.sample) stringResource(R.string.fin_sample_no_file) else errorText(e), color = Fin.Ink, fontFamily = Urbanist) },
            confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(R.string.fin_ok), fontWeight = FontWeight.SemiBold) } },
            containerColor = Fin.White,
        )
    }
}

// ================================================================ Notifications

@Composable
fun InvestorNotificationsScreen(session: Session, load: suspend () -> List<NotificationRow>, onSignedOut: () -> Unit, onBack: (() -> Unit)? = null) {
    FinFrame(stringResource(R.string.notifications_title), session.sample, onBack) {
        FinLoadable(load, onSignedOut) { rows ->
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
                Spacer(Modifier.height(10.dp))
                WhiteSheet(Modifier.heightIn(min = 600.dp)) {
                    Spacer(Modifier.height(8.dp))
                    if (rows.isEmpty()) EmptyNote()
                    DayGroups(rows, { it.createdAt }) { n ->
                        Row(Modifier.fillMaxWidth().padding(vertical = 10.dp), verticalAlignment = Alignment.Top) {
                            Box {
                                IconDisc(FinIcons.Bell, 46.dp)
                                if (!n.read) Box(Modifier.align(Alignment.TopEnd).size(10.dp).clip(CircleShape).background(Fin.Transfer).border(2.dp, Fin.White, CircleShape))
                            }
                            Spacer(Modifier.width(14.dp))
                            Column(Modifier.weight(1f)) {
                                Text(n.title.ifBlank { n.body }, color = Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = if (n.read) FontWeight.Normal else FontWeight.SemiBold)
                                if (n.title.isNotBlank() && n.body.isNotBlank()) Text(n.body, color = Fin.Muted, fontFamily = Urbanist, fontSize = 13.sp, lineHeight = 18.sp)
                            }
                            shortDate(n.createdAt)?.let { Text(it, color = Fin.Faint, fontFamily = Urbanist, fontSize = 12.sp) }
                        }
                    }
                    Spacer(Modifier.height(20.dp))
                }
            }
        }
    }
}

// ================================================================ Settings (More)

/** The investor pages reached from Settings, besides the bottom bar. */
private val investorServices = listOf(
    Triple(InvestorDest.Feed, R.string.feed_title, FinIcons.Feed),
    Triple(InvestorDest.Requests, R.string.my_requests_title, FinIcons.Chat),
    Triple(InvestorDest.Agreements, R.string.home_tile_agreements, FinIcons.Task),
    Triple(InvestorDest.Kyc, R.string.home_tile_kyc, FinIcons.Shield),
    Triple(InvestorDest.Support, R.string.my_support_title, FinIcons.Chat),
    Triple(InvestorDest.Businesses, R.string.my_businesses_title, FinIcons.Building),
    Triple(InvestorDest.Account, R.string.my_account_title, FinIcons.User),
)

@Composable
fun InvestorMoreScreen(session: Session, onOpen: (InvestorDest) -> Unit, onSignOut: () -> Unit, unread: Int = 0) {
    val context = LocalContext.current
    SkyBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            TabHeader(stringResource(R.string.nav_more), session.user.name, session.sample, unread, { onOpen(InvestorDest.Notifications) }, { onOpen(InvestorDest.Profile) })
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp, vertical = 8.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                GlassCard(Modifier.fillMaxWidth()) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        IconDisc(FinIcons.Global, 42.dp, fill = Fin.White)
                        Spacer(Modifier.width(14.dp))
                        Text(stringResource(R.string.language), color = Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = FontWeight.Medium, modifier = Modifier.weight(1f))
                    }
                    Spacer(Modifier.height(12.dp))
                    val current = appLanguage(context)
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        FilterChip(stringResource(R.string.language_bangla), current == "bn") { setAppLanguage(context, "bn") }
                        FilterChip(stringResource(R.string.language_english), current != "bn") { setAppLanguage(context, "en") }
                    }
                }
                GlassCard(Modifier.fillMaxWidth(), onClick = { onOpen(InvestorDest.Profile) }) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Avatar(session.user.name, 56.dp)
                        Spacer(Modifier.width(14.dp))
                        Column(Modifier.weight(1f)) {
                            Text(session.user.name, color = Fin.Ink, fontFamily = Urbanist, fontSize = 19.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Text(stringResource(R.string.profile_and_password), color = Fin.Muted, fontFamily = Urbanist, fontSize = 13.sp)
                        }
                    }
                }
                FinCard(Modifier.fillMaxWidth(), padding = 10.dp) {
                    MenuLine(FinIcons.Money, stringResource(R.string.tile_profit_history)) { onOpen(InvestorDest.Payouts) }
                    MenuLine(FinIcons.Receipt, stringResource(R.string.fin_transactions)) { onOpen(InvestorDest.Statement) }
                    MenuLine(FinIcons.Document, stringResource(R.string.tile_documents)) { onOpen(InvestorDest.Documents) }
                    MenuLine(FinIcons.Bell, stringResource(R.string.notifications_title)) { onOpen(InvestorDest.Notifications) }
                }
                FinCard(Modifier.fillMaxWidth(), padding = 10.dp) {
                    investorServices.forEach { (dest, label, icon) -> MenuLine(icon, stringResource(label)) { onOpen(dest) } }
                }
                FinCard(Modifier.fillMaxWidth(), padding = 10.dp) {
                    MenuLine(FinIcons.Lock, stringResource(R.string.change_password)) { onOpen(InvestorDest.Profile) }
                    MenuLine(FinIcons.Logout, stringResource(R.string.sign_out), danger = true, onClick = onSignOut)
                }
                Spacer(Modifier.height(120.dp)) // clear of the floating bottom bar (INV-010)
            }
        }
    }
}

// ================================================================ Profile

@Composable
fun InvestorProfileScreen(
    session: Session,
    load: suspend () -> ProfileInfo,
    changePassword: suspend (current: String, new: String, confirm: String) -> Session,
    onPasswordChanged: (Session) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    FinFrame(stringResource(R.string.profile), session.sample, onBack) {
        FinLoadable(load, onSignedOut) { p ->
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                Column(Modifier.fillMaxWidth().padding(vertical = 8.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                    Avatar(p.name, 92.dp)
                    Spacer(Modifier.height(12.dp))
                    Text(p.name, color = Fin.Ink, fontFamily = Urbanist, fontSize = 26.sp, fontWeight = FontWeight.Medium, textAlign = TextAlign.Center)
                    Spacer(Modifier.height(6.dp))
                    FinPill(stringResource(R.string.side_investor), Tone.Neutral)
                }
                GlassCard(Modifier.fillMaxWidth(), strong = true) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(R.string.fin_your_details), style = MaterialTheme.typography.titleLarge, color = Fin.Ink, modifier = Modifier.weight(1f))
                        InfoTip(stringResource(R.string.profile_change_note))
                    }
                    p.phone?.let { Detail(stringResource(R.string.field_phone), it) }
                    p.email?.let { Detail(stringResource(R.string.field_email), it) }
                }
                FinCard(Modifier.fillMaxWidth()) {
                    FinPasswordForm(
                        session, changePassword, onPasswordChanged, onSignedOut,
                        title = {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(stringResource(R.string.change_password), style = MaterialTheme.typography.titleLarge, color = Fin.Ink, modifier = Modifier.weight(1f))
                                InfoTip(stringResource(R.string.password_rule))
                            }
                        },
                    )
                }
                Spacer(Modifier.height(16.dp))
            }
        }
    }
}

@Composable
private fun Detail(label: String, value: String) {
    Column(Modifier.padding(top = 10.dp)) {
        Text(label, color = Fin.Muted, fontFamily = Urbanist, fontSize = 13.sp)
        Text(value, color = Fin.Ink, fontFamily = Urbanist, fontSize = 17.sp, fontWeight = FontWeight.Medium)
    }
}
