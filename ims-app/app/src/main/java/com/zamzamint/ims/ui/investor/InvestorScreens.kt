package com.zamzamint.ims.ui.investor

import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.automirrored.rounded.ReceiptLong
import androidx.compose.material.icons.automirrored.rounded.TrendingUp
import androidx.compose.material.icons.rounded.AccountBalanceWallet
import androidx.compose.material.icons.rounded.CalendarMonth
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.SupportAgent
import androidx.compose.material.icons.rounded.VerifiedUser
import androidx.compose.material.icons.rounded.FactCheck
import androidx.compose.material.icons.rounded.Forum
import androidx.compose.material.icons.rounded.DynamicFeed
import androidx.compose.material.icons.rounded.Language
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.Payments
import androidx.compose.material.icons.rounded.Savings
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Work
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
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
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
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
import kotlinx.coroutines.launch
import java.io.File
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale

/*
 * The investor side of the app in its own fintech look (owner, 2026-12-09;
 * docs/mobile-app/DESIGN.md "Investor side"). The pages and their data are the
 * same as before (ARCHITECTURE.md I1–I6, C8–C10); only the look changed. Every
 * figure is the ERP's; the app adds nothing up.
 */

/** Where a button on the investor side leads. */
enum class InvestorDest { Projects, Payouts, Statement, Documents, Notifications, More, Profile, Feed, Requests, Agreements, Kyc, Support, Businesses, Account }

/** Home's data: the summary, the newest statement lines and the unread count. */
data class InvestorDashboard(val home: InvestorHome, val recent: List<StatementLine>, val unread: Int)

@Composable
private fun <T> FinLoadable(load: suspend () -> T, onSignedOut: () -> Unit, reloadKey: Any = Unit, content: @Composable (T) -> Unit) =
    Loadable(load, onSignedOut, reloadKey, content = content) // its "Try again" is drawn by InkButton, which follows LocalFinLook

// ---------------------------------------------------------------- dates

private fun parseDay(raw: String?): LocalDate? = raw?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() }

/** "1 Sep 2026" (in the app's language); anything that is not a date is shown as it came. */
private fun prettyDate(raw: String?): String? =
    parseDay(raw)?.format(DateTimeFormatter.ofPattern("d MMM yyyy", Locale.getDefault())) ?: raw?.takeIf { it.isNotBlank() }

/** A list's day heading: Today, Yesterday or the date. */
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

private fun dates(start: String?, end: String?) = listOfNotNull(prettyDate(start), prettyDate(end)).joinToString(" – ")

private fun isMoneyOut(amount: String) = amount.trim().startsWith("-")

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
    Text(text, color = Fin.Muted, style = MaterialTheme.typography.bodyLarge, textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth().padding(vertical = 40.dp))
}

/** Rows grouped by day, each day in one white card under a "TODAY ——" heading. */
private fun <T> LazyListScope.dayGroups(rows: List<T>, day: (T) -> String?, row: @Composable (T) -> Unit) {
    rows.groupBy { day(it)?.take(10) }.forEach { (key, group) ->
        item(key = "h-$key") { DateHeading(dayLabel(key)) }
        item(key = "g-$key") {
            FinCard(Modifier.fillMaxWidth(), padding = 14.dp) { group.forEach { row(it) } }
        }
    }
}

private val listPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 4.dp, bottom = 28.dp)

// ================================================================ I1 Home (dashboard)

@Composable
fun InvestorDashboardScreen(session: Session, load: suspend () -> InvestorDashboard, unread: Int, onSignedOut: () -> Unit, onOpen: (InvestorDest) -> Unit) {
    FinBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            FinLoadable(load, onSignedOut) { d -> DashboardBody(session, d, unread, onOpen) }
        }
    }
}

@Composable
private fun DashboardBody(session: Session, d: InvestorDashboard, unread: Int, onOpen: (InvestorDest) -> Unit) {
    val h = d.home
    val name = h.name.ifBlank { session.user.name }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp)) {
        // Header: "Dashboard / Welcome back, name" and the bell (reference image 1).
        Row(Modifier.fillMaxWidth().padding(top = 8.dp, bottom = 14.dp), verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.fin_dashboard), style = MaterialTheme.typography.headlineSmall, color = Fin.Ink)
                Text(stringResource(R.string.fin_welcome, name), color = Fin.Muted, fontSize = 14.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            if (session.sample) { SampleTag(); Spacer(Modifier.width(8.dp)) }
            CircleIconButton(Icons.Rounded.Notifications, stringResource(R.string.nav_notifications), { onOpen(InvestorDest.Notifications) }, badge = maxOf(unread, d.unread))
        }

        // Hero: the big balance with a soft green glow (reference image 2 "Your Balance").
        FinCard(Modifier.fillMaxWidth(), padding = 0.dp) {
            Column(
                Modifier
                    .fillMaxWidth()
                    .drawBehind {
                        drawCircle(
                            Brush.radialGradient(listOf(Fin.Green.copy(alpha = 0.30f), Color.Transparent), center = Offset(size.width, 0f), radius = size.width * 0.7f),
                            radius = size.width * 0.7f, center = Offset(size.width, 0f),
                        )
                    }
                    .padding(horizontal = 18.dp, vertical = 22.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Text(stringResource(R.string.capital_at_work), color = Fin.Muted, fontSize = 15.sp)
                Spacer(Modifier.height(4.dp))
                HeroAmount(Money.full(h.capitalAtWork, h.currency), size = 38)
                Spacer(Modifier.height(10.dp))
                NotePill(stringResource(R.string.fin_profit_received_pill, Money.full(h.profitReceived, h.currency)), Icons.AutoMirrored.Rounded.TrendingUp)
                Spacer(Modifier.height(22.dp))
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    QuickAction(Icons.Rounded.Work, stringResource(R.string.projects_title), true) { onOpen(InvestorDest.Projects) }
                    QuickAction(Icons.Rounded.Payments, stringResource(R.string.fin_profit_short), false) { onOpen(InvestorDest.Payouts) }
                    QuickAction(Icons.AutoMirrored.Rounded.ReceiptLong, stringResource(R.string.fin_transactions), false) { onOpen(InvestorDest.Statement) }
                    QuickAction(Icons.Rounded.Description, stringResource(R.string.tile_documents), false) { onOpen(InvestorDest.Documents) }
                }
            }
        }

        // Bento figures (reference image 1 "This Week Cost" cards).
        Spacer(Modifier.height(14.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            StatCard(Icons.Rounded.Savings, stringResource(R.string.total_invested), Money.full(h.totalInvested, h.currency), Modifier.weight(1f)) { onOpen(InvestorDest.Statement) }
            StatCard(Icons.AutoMirrored.Rounded.TrendingUp, stringResource(R.string.profit_received), "+" + Money.full(h.profitReceived, h.currency), Modifier.weight(1f), Fin.GreenText) { onOpen(InvestorDest.Payouts) }
        }
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            StatCard(Icons.Rounded.AccountBalanceWallet, stringResource(R.string.profit_pending), Money.full(h.profitPending, h.currency), Modifier.weight(1f)) { onOpen(InvestorDest.Payouts) }
            StatCard(Icons.Rounded.Payments, stringResource(R.string.fin_paid_out), Money.full(h.paidOut, h.currency), Modifier.weight(1f)) { onOpen(InvestorDest.Payouts) }
        }

        // Black card with the projects ring (reference image 1, dark cards).
        Spacer(Modifier.height(14.dp))
        FinCard(Modifier.fillMaxWidth().pressable { onOpen(InvestorDest.Projects) }, dark = true) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                ProgressRing(h.activeProjects, maxOf(h.projects, h.activeProjects), Modifier.size(96.dp)) {
                    Text("${h.activeProjects}", color = Fin.White, fontSize = 28.sp, fontWeight = FontWeight.ExtraBold)
                }
                Spacer(Modifier.width(16.dp))
                Column(Modifier.weight(1f)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(Modifier.size(8.dp).clip(CircleShape).background(if (h.active) Fin.Green else Fin.Muted))
                        Spacer(Modifier.width(6.dp))
                        Text(stringResource(if (h.active) R.string.status_active else R.string.fin_not_active), color = Fin.White.copy(alpha = 0.75f), fontSize = 13.sp)
                    }
                    Spacer(Modifier.height(4.dp))
                    Text(
                        stringResource(R.string.fin_active_of, h.activeProjects, maxOf(h.projects, h.activeProjects)),
                        color = Fin.White, fontSize = 18.sp, fontWeight = FontWeight.Bold, lineHeight = 23.sp,
                    )
                    Spacer(Modifier.height(10.dp))
                    FinPill(stringResource(R.string.fin_view_projects), Tone.Green)
                }
            }
        }

        // Every other investor page, one tap from Home (the portal's own pages: feed, requests, papers …).
        SectionHeader(stringResource(R.string.fin_services))
        FinCard(Modifier.fillMaxWidth(), padding = 12.dp) {
            investorServices.chunked(4).forEachIndexed { i, row ->
                if (i > 0) Spacer(Modifier.height(6.dp))
                Row(Modifier.fillMaxWidth()) {
                    row.forEach { (dest, label, icon) -> ServiceTile(icon, stringResource(label), Modifier.weight(1f)) { onOpen(dest) } }
                }
            }
        }

        // Newest statement lines (reference image 2 "Transaction History").
        SectionHeader(stringResource(R.string.fin_recent), stringResource(R.string.fin_view_all)) { onOpen(InvestorDest.Statement) }
        FinCard(Modifier.fillMaxWidth(), padding = 14.dp) {
            if (d.recent.isEmpty()) {
                EmptyNote()
            } else {
                var lastDay: String? = null
                d.recent.forEach { l ->
                    val day = l.date.take(10)
                    if (day != lastDay) { DateHeading(dayLabel(day)); lastDay = day }
                    StatementRow(l)
                }
            }
        }
        Spacer(Modifier.height(24.dp))
    }
}

/** The investor pages reached from Home's "Services" card and from More. */
private val investorServices = listOf(
    Triple(InvestorDest.Feed, R.string.feed_title, Icons.Rounded.DynamicFeed),
    Triple(InvestorDest.Requests, R.string.my_requests_title, Icons.Rounded.Forum),
    Triple(InvestorDest.Agreements, R.string.home_tile_agreements, Icons.Rounded.FactCheck),
    Triple(InvestorDest.Kyc, R.string.home_tile_kyc, Icons.Rounded.VerifiedUser),
    Triple(InvestorDest.Support, R.string.my_support_title, Icons.Rounded.SupportAgent),
    Triple(InvestorDest.Businesses, R.string.my_businesses_title, Icons.Rounded.Business),
    Triple(InvestorDest.Account, R.string.my_account_title, Icons.Rounded.Badge),
    Triple(InvestorDest.Documents, R.string.tile_documents, Icons.Rounded.Description),
)

@Composable
private fun ServiceTile(icon: ImageVector, label: String, modifier: Modifier, onClick: () -> Unit) {
    Column(
        modifier.clip(RoundedCornerShape(18.dp)).pressable(onClick).padding(vertical = 8.dp, horizontal = 2.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        IconDisc(icon, size = 50.dp, fill = Fin.Field)
        Spacer(Modifier.height(6.dp))
        Text(label, color = Fin.Ink, fontSize = 12.sp, fontWeight = FontWeight.SemiBold, textAlign = TextAlign.Center, maxLines = 2, lineHeight = 15.sp, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun StatCard(icon: ImageVector, label: String, value: String, modifier: Modifier, valueColor: Color = Fin.Ink, onClick: () -> Unit) {
    FinCard(modifier.pressable(onClick), padding = 16.dp) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(34.dp).clip(RoundedCornerShape(11.dp)).background(Fin.Field), contentAlignment = Alignment.Center) {
                Icon(icon, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(19.dp))
            }
            Spacer(Modifier.weight(1f))
            Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Fin.Muted, modifier = Modifier.size(18.dp))
        }
        Spacer(Modifier.height(12.dp))
        Text(label, color = Fin.Muted, fontSize = 13.sp, maxLines = 2, lineHeight = 17.sp)
        Spacer(Modifier.height(2.dp))
        Text(value, color = valueColor, fontSize = 20.sp, fontWeight = FontWeight.ExtraBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun StatementRow(l: StatementLine) {
    val out = isMoneyOut(l.amount)
    MoneyLine(
        lead = { Initials(l.label, positive = !out) },
        title = l.label,
        sub = listOfNotNull(l.project, l.company.takeIf { it.isNotBlank() }).joinToString(" · "),
        amount = (if (out) "" else "+") + Money.full(l.amount, l.currency),
        amountColor = if (out) Fin.Ink else Fin.GreenText,
        note = stringResource(if (out) R.string.fin_money_out else R.string.fin_money_in),
    )
}

// ================================================================ I2 My projects

@Composable
fun InvestorProjectsScreen(session: Session, load: suspend () -> List<MyProject>, onSignedOut: () -> Unit, onOpen: (MyProject) -> Unit) {
    FinFrame(stringResource(R.string.tile_my_projects), session.sample, onBack = null) {
        FinLoadable(load, onSignedOut) { rows ->
            LazyColumn(Modifier.fillMaxSize(), contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(12.dp)) {
                if (rows.isEmpty()) item { EmptyNote() }
                items(rows, key = { "${it.companyId}-${it.id}" }) { p ->
                    FinCard(Modifier.fillMaxWidth().pressable { onOpen(p) }) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Initials(p.name, size = 46.dp)
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(p.name, color = Fin.Ink, fontSize = 17.sp, fontWeight = FontWeight.Bold, maxLines = 2, overflow = TextOverflow.Ellipsis)
                                Text(listOf(p.code, p.company).filter { it.isNotBlank() }.joinToString(" · "), color = Fin.Muted, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            }
                            projectPill(p.status)
                        }
                        val when_ = dates(p.startDate, p.endDate)
                        Spacer(Modifier.height(12.dp))
                        Box(Modifier.fillMaxWidth().height(1.dp).background(Fin.Line))
                        Spacer(Modifier.height(10.dp))
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Rounded.CalendarMonth, contentDescription = null, tint = Fin.Muted, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text(when_.ifBlank { "—" }, color = Fin.Muted, fontSize = 13.sp, modifier = Modifier.weight(1f))
                            Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(20.dp))
                        }
                    }
                }
            }
        }
    }
}

// ================================================================ I3 One project

@Composable
fun InvestorProjectDetailScreen(session: Session, currency: String, load: suspend () -> MyProjectDetail, onSignedOut: () -> Unit, onBack: () -> Unit) {
    FinFrame(stringResource(R.string.tile_my_projects), session.sample, onBack) {
        FinLoadable(load, onSignedOut) { d ->
            LazyColumn(Modifier.fillMaxSize(), contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item {
                    // Centred hero (reference image 1, "Total Cost").
                    FinCard(Modifier.fillMaxWidth(), padding = 22.dp) {
                        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                            Text(d.plan.name, color = Fin.Ink, fontSize = 20.sp, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center)
                            if (d.plan.code.isNotBlank()) Text(d.plan.code, color = Fin.Muted, fontSize = 13.sp)
                            d.figures?.let { f ->
                                Spacer(Modifier.height(14.dp))
                                Text(stringResource(R.string.my_capital), color = Fin.Muted, fontSize = 14.sp)
                                HeroAmount(Money.full(f.myCapital, currency), size = 36)
                            }
                            Spacer(Modifier.height(12.dp))
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                                projectPill(d.plan.status)
                                if (d.figures?.estimated == true) FinPill(stringResource(R.string.estimated), Tone.Amber)
                            }
                            val when_ = dates(d.plan.startDate, d.plan.endDate)
                            if (when_.isNotBlank()) {
                                Spacer(Modifier.height(12.dp))
                                Row(
                                    Modifier.clip(CircleShape).background(Fin.Field).padding(horizontal = 14.dp, vertical = 7.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    Icon(Icons.Rounded.CalendarMonth, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(16.dp))
                                    Spacer(Modifier.width(6.dp))
                                    Text(when_, color = Fin.Ink, fontSize = 13.sp)
                                }
                            }
                        }
                    }
                }
                d.figures?.let { f ->
                    item {
                        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                            SmallFigure(stringResource(R.string.my_share), Money.full(f.myShare, currency), Icons.Rounded.Payments, Modifier.weight(1f), Fin.GreenText)
                            SmallFigure(stringResource(R.string.net_profit), Money.full(f.netProfit, currency), Icons.AutoMirrored.Rounded.TrendingUp, Modifier.weight(1f))
                        }
                    }
                    item {
                        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                            SmallFigure(stringResource(R.string.revenue), Money.full(f.revenue, currency), Icons.Rounded.Savings, Modifier.weight(1f))
                            val done = d.milestones.count { it.done }
                            SmallFigure(stringResource(R.string.milestones_title), "$done/${d.milestones.size}", Icons.Rounded.Check, Modifier.weight(1f))
                        }
                    }
                }
                d.plan.description?.takeIf { it.isNotBlank() }?.let { text ->
                    item { FinCard(Modifier.fillMaxWidth()) { Text(text, style = MaterialTheme.typography.bodyLarge, color = Fin.Ink) } }
                }
                if (d.milestones.isNotEmpty()) {
                    item {
                        FinCard(Modifier.fillMaxWidth()) {
                            Text(stringResource(R.string.milestones_title), style = MaterialTheme.typography.titleLarge, color = Fin.Ink)
                            Spacer(Modifier.height(8.dp))
                            d.milestones.forEach { m ->
                                Row(Modifier.padding(vertical = 7.dp), verticalAlignment = Alignment.CenterVertically) {
                                    Box(
                                        Modifier.size(24.dp).clip(CircleShape)
                                            .background(if (m.done) Fin.Green else Fin.White)
                                            .border(1.5.dp, if (m.done) Fin.Green else Fin.Line, CircleShape),
                                        contentAlignment = Alignment.Center,
                                    ) {
                                        if (m.done) Icon(Icons.Rounded.Check, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(16.dp))
                                    }
                                    Spacer(Modifier.width(12.dp))
                                    Text(m.title, color = Fin.Ink, fontSize = 15.sp, modifier = Modifier.weight(1f))
                                    Text(prettyDate(m.doneOn ?: m.dueOn).orEmpty(), color = Fin.Muted, fontSize = 12.sp)
                                }
                            }
                        }
                    }
                }
                if (d.updates.isNotEmpty()) {
                    item { SectionHeader(stringResource(R.string.updates_title)) }
                    items(d.updates, key = { "u-${it.id}" }) { u ->
                        FinCard(Modifier.fillMaxWidth()) {
                            Text(u.title, color = Fin.Ink, fontSize = 17.sp, fontWeight = FontWeight.Bold)
                            u.publishedAt?.let { Text(dayLabel(it), color = Fin.Muted, fontSize = 13.sp) }
                            u.body?.takeIf { it.isNotBlank() }?.let {
                                Spacer(Modifier.height(6.dp))
                                Text(it, style = MaterialTheme.typography.bodyLarge, color = Fin.Ink)
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun SmallFigure(label: String, value: String, icon: ImageVector, modifier: Modifier, valueColor: Color = Fin.Ink) {
    FinCard(modifier, padding = 16.dp) {
        Row(verticalAlignment = Alignment.Top) {
            Text(label, color = Fin.Ink, fontSize = 14.sp, fontWeight = FontWeight.Medium, modifier = Modifier.weight(1f), maxLines = 2)
            IconDisc(icon, size = 32.dp, fill = Fin.Field)
        }
        Spacer(Modifier.height(6.dp))
        Text(value, color = valueColor, fontSize = 21.sp, fontWeight = FontWeight.ExtraBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

// ================================================================ I4 Profit history

@Composable
fun InvestorPayoutsScreen(session: Session, load: suspend () -> List<PayoutRow>, onSignedOut: () -> Unit, onBack: () -> Unit) {
    var filter by rememberSaveable { mutableIntStateOf(0) }
    FinFrame(stringResource(R.string.tile_profit_history), session.sample, onBack) {
        ChipRow(listOf(stringResource(R.string.fin_all), stringResource(R.string.payout_paid), stringResource(R.string.payout_pending)), filter) { filter = it }
        FinLoadable(load, onSignedOut) { all ->
            val rows = all.filter { filter == 0 || (filter == 1) == (it.paymentStatus == "paid") }
            LazyColumn(Modifier.fillMaxSize(), contentPadding = listPadding) {
                if (rows.isEmpty()) item { EmptyNote() }
                dayGroups(rows, { it.paidAt }) { p ->
                    val paid = p.paymentStatus == "paid"
                    MoneyLine(
                        lead = { Initials(p.project ?: "—", positive = paid) },
                        title = p.project ?: "—",
                        sub = stringResource(R.string.profit_share) + " " + Money.full(p.profitShare, p.currency),
                        amount = "+" + Money.full(p.totalPayout, p.currency),
                        amountColor = if (paid) Fin.GreenText else Fin.Ink,
                        note = stringResource(if (paid) R.string.payout_paid else R.string.payout_pending),
                        noteColor = if (paid) Fin.GreenText else Fin.Amber,
                    )
                }
            }
        }
    }
}

// ================================================================ I5 Statement

@Composable
fun InvestorStatementScreen(session: Session, load: suspend () -> List<StatementLine>, onSignedOut: () -> Unit, onBack: (() -> Unit)?) {
    var filter by rememberSaveable { mutableIntStateOf(0) }
    var searching by rememberSaveable { mutableStateOf(false) }
    var query by rememberSaveable { mutableStateOf("") }
    FinFrame(
        stringResource(R.string.fin_transactions),
        session.sample,
        onBack,
        action = {
            CircleIconButton(if (searching) Icons.Rounded.Close else Icons.Rounded.Search, stringResource(R.string.fin_search), {
                searching = !searching
                if (!searching) query = ""
            })
        },
    ) {
        if (searching) {
            OutlinedTextField(
                value = query,
                onValueChange = { query = it },
                placeholder = { Text(stringResource(R.string.fin_search_statement)) },
                leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
                singleLine = true,
                shape = CircleShape,
                colors = OutlinedTextFieldDefaults.colors(
                    focusedBorderColor = Fin.Ink, unfocusedBorderColor = Fin.Line,
                    focusedContainerColor = Fin.White, unfocusedContainerColor = Fin.White, cursorColor = Fin.Ink,
                ),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
            )
        }
        ChipRow(listOf(stringResource(R.string.fin_all), stringResource(R.string.fin_money_in), stringResource(R.string.fin_money_out)), filter) { filter = it }
        FinLoadable(load, onSignedOut) { all ->
            val q = query.trim()
            val rows = all.filter { l ->
                (filter == 0 || (filter == 2) == isMoneyOut(l.amount)) &&
                    (q.isEmpty() || l.label.contains(q, true) || l.project.orEmpty().contains(q, true) || l.company.contains(q, true))
            }
            LazyColumn(Modifier.fillMaxSize(), contentPadding = listPadding) {
                if (rows.isEmpty()) item { EmptyNote(if (q.isNotEmpty()) stringResource(R.string.fin_no_match) else stringResource(R.string.empty_list)) }
                dayGroups(rows, { it.date }) { StatementRow(it) }
            }
        }
    }
}

// ================================================================ I6 Documents

@Composable
fun InvestorDocumentsScreen(session: Session, load: suspend () -> List<DocumentRow>, download: suspend (DocumentRow) -> File, onSignedOut: () -> Unit, onBack: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var opening by remember { mutableStateOf<Long?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val noApp = stringResource(R.string.no_app_to_open)

    FinFrame(stringResource(R.string.tile_documents), session.sample, onBack) {
        FinLoadable(load, onSignedOut) { rows ->
            LazyColumn(Modifier.fillMaxSize(), contentPadding = listPadding) {
                if (rows.isEmpty()) item { EmptyNote() }
                dayGroups(rows, { it.createdAt }) { doc ->
                    MoneyLine(
                        lead = { IconDisc(Icons.Rounded.Description) },
                        title = doc.label,
                        sub = listOf(doc.about, doc.company).filter { it.isNotBlank() }.joinToString(" · "),
                        amount = null,
                        trailing = { FinPill(stringResource(if (opening == doc.id) R.string.opening_document else R.string.download), Tone.Green) },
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
            }
        }
    }

    error?.let { e ->
        AlertDialog(
            onDismissRequest = { error = null },
            text = { Text(errorText(e), color = Fin.Ink) },
            confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(R.string.back), color = Fin.Ink, fontWeight = FontWeight.Bold) } },
            containerColor = Fin.White,
        )
    }
}

// ================================================================ C8 Notifications

@Composable
fun InvestorNotificationsScreen(session: Session, load: suspend () -> List<NotificationRow>, onSignedOut: () -> Unit) {
    FinFrame(stringResource(R.string.notifications_title), session.sample, onBack = null) {
        FinLoadable(load, onSignedOut) { rows ->
            LazyColumn(Modifier.fillMaxSize(), contentPadding = listPadding) {
                if (rows.isEmpty()) item { EmptyNote() }
                dayGroups(rows, { it.createdAt }) { n ->
                    Row(Modifier.fillMaxWidth().padding(vertical = 10.dp), verticalAlignment = Alignment.Top) {
                        IconDisc(Icons.Rounded.Notifications, fill = if (n.read) Fin.Field else Fin.Green)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(n.title.ifBlank { n.body }, color = Fin.Ink, fontSize = 16.sp, fontWeight = if (n.read) FontWeight.Medium else FontWeight.Bold)
                            if (n.title.isNotBlank() && n.body.isNotBlank()) Text(n.body, color = Fin.Muted, fontSize = 14.sp, lineHeight = 19.sp)
                        }
                        if (!n.read) {
                            Spacer(Modifier.width(8.dp))
                            Box(Modifier.padding(top = 6.dp).size(10.dp).clip(CircleShape).background(Fin.Green))
                        }
                    }
                }
            }
        }
    }
}

// ================================================================ C9 More

@Composable
fun InvestorMoreScreen(session: Session, onOpen: (InvestorDest) -> Unit, onSignOut: () -> Unit) {
    val context = LocalContext.current
    FinFrame(stringResource(R.string.more_title), session.sample, onBack = null) {
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
            FinCard(Modifier.fillMaxWidth().pressable { onOpen(InvestorDest.Profile) }) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Initials(session.user.name, size = 56.dp)
                    Spacer(Modifier.width(14.dp))
                    Column(Modifier.weight(1f)) {
                        Text(session.user.name, color = Fin.Ink, fontSize = 19.sp, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Text(stringResource(R.string.profile_and_password), color = Fin.Muted, fontSize = 13.sp)
                    }
                    Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Fin.Ink)
                }
            }
            FinCard(Modifier.fillMaxWidth(), padding = 8.dp) {
                MenuRow(Icons.Rounded.Payments, stringResource(R.string.tile_profit_history)) { onOpen(InvestorDest.Payouts) }
                MenuRow(Icons.AutoMirrored.Rounded.ReceiptLong, stringResource(R.string.fin_transactions)) { onOpen(InvestorDest.Statement) }
                MenuRow(Icons.Rounded.Description, stringResource(R.string.tile_documents)) { onOpen(InvestorDest.Documents) }
                MenuRow(Icons.Rounded.Lock, stringResource(R.string.change_password)) { onOpen(InvestorDest.Profile) }
            }
            FinCard(Modifier.fillMaxWidth(), padding = 8.dp) {
                investorServices.filter { it.first != InvestorDest.Documents }.forEach { (dest, label, icon) ->
                    MenuRow(icon, stringResource(label)) { onOpen(dest) }
                }
            }
            FinCard(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    IconDisc(Icons.Rounded.Language, size = 40.dp, fill = Fin.Field)
                    Spacer(Modifier.width(12.dp))
                    Text(stringResource(R.string.language), color = Fin.Ink, fontSize = 16.sp, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
                }
                Spacer(Modifier.height(12.dp))
                val current = appLanguage(context)
                if (current != null) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        FilterChip(stringResource(R.string.language_bangla), current == "bn") { setAppLanguage(context, "bn") }
                        FilterChip(stringResource(R.string.language_english), current != "bn") { setAppLanguage(context, "en") }
                    }
                } else {
                    Text(stringResource(R.string.language_follows_phone), color = Fin.Muted, fontSize = 14.sp)
                }
            }
            FinCard(Modifier.fillMaxWidth(), padding = 8.dp) {
                MenuRow(Icons.AutoMirrored.Rounded.Logout, stringResource(R.string.sign_out), danger = true, onClick = onSignOut)
            }
            Spacer(Modifier.height(16.dp))
        }
    }
}

@Composable
private fun MenuRow(icon: ImageVector, title: String, danger: Boolean = false, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).pressable(onClick).padding(horizontal = 10.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        IconDisc(icon, size = 40.dp, fill = if (danger) Fin.RedSoft else Fin.Field, tint = if (danger) Fin.Red else Fin.Ink)
        Spacer(Modifier.width(12.dp))
        Text(title, color = if (danger) Fin.Red else Fin.Ink, fontSize = 16.sp, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
        if (!danger) Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Fin.Muted)
    }
}

// ================================================================ C10 Profile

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
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                Column(Modifier.fillMaxWidth().padding(vertical = 6.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                    Initials(p.name, size = 84.dp)
                    Spacer(Modifier.height(10.dp))
                    Text(p.name, style = MaterialTheme.typography.headlineSmall, color = Fin.Ink, textAlign = TextAlign.Center)
                    Spacer(Modifier.height(6.dp))
                    FinPill(stringResource(R.string.side_investor), Tone.Dark)
                }
                FinCard(Modifier.fillMaxWidth()) {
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
        Text(label, color = Fin.Muted, fontSize = 13.sp)
        Text(value, color = Fin.Ink, fontSize = 17.sp, fontWeight = FontWeight.SemiBold)
    }
}
