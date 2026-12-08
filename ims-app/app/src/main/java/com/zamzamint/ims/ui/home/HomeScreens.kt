package com.zamzamint.ims.ui.home

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Forum
import androidx.compose.material.icons.rounded.SupportAgent
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.automirrored.rounded.ShowChart
import androidx.compose.material.icons.automirrored.rounded.TrendingUp
import androidx.compose.material.icons.rounded.AccountBalanceWallet
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.Checklist
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.Groups
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.MeetingRoom
import androidx.compose.material.icons.rounded.Payments
import androidx.compose.material.icons.rounded.Savings
import androidx.compose.material.icons.rounded.Storefront
import androidx.compose.material.icons.rounded.VerifiedUser
import androidx.compose.material.icons.rounded.Warehouse
import androidx.compose.material.icons.rounded.Work
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CeoHome
import com.zamzamint.ims.data.InvestmentCenter
import com.zamzamint.ims.data.InvestorHome
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.CommandHub
import com.zamzamint.ims.ui.components.CommandTile
import com.zamzamint.ims.ui.components.HealthBars
import com.zamzamint.ims.ui.components.HubConnectors
import com.zamzamint.ims.ui.components.IllustrationPuck
import com.zamzamint.ims.ui.components.ImsBackground
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.ScreenHeader
import com.zamzamint.ims.ui.components.SoftCard
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.SwitchPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Ims

/**
 * Loads [load] and shows a spinner, an error with "Try again", or [content].
 * A token the server no longer accepts calls [onSignedOut] (back to the sign-in screen).
 */
@Composable
fun <T> Loadable(load: suspend () -> T, onSignedOut: () -> Unit, reloadKey: Any = Unit, content: @Composable (T) -> Unit) {
    var attempt by remember { mutableIntStateOf(0) }
    val state by produceState<Result<T>?>(null, attempt, reloadKey) { value = null; value = runCatching { load() } }
    val r = state
    val signedOut = r?.exceptionOrNull()?.let { (it as? AppException)?.error == AppError.SignedOut } == true
    LaunchedEffect(signedOut) { if (signedOut) onSignedOut() }
    when {
        r == null -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
            CircularProgressIndicator(color = Ims.Ink, strokeWidth = 3.dp)
        }
        r.isSuccess -> content(r.getOrThrow())
        else -> Column(Modifier.fillMaxSize().padding(32.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
            Text(errorText(r.exceptionOrNull()!!), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
            Spacer(Modifier.height(16.dp))
            InkButton(stringResource(R.string.retry), onClick = { attempt++ })
        }
    }
}

@Composable
private fun PageColumn(
    session: Session,
    title: String,
    subtitle: String,
    onProfile: () -> Unit,
    onSettings: () -> Unit,
    body: @Composable () -> Unit,
) {
    ImsBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            ScreenHeader(
                title = title,
                subtitle = subtitle,
                onAvatar = onProfile,
                onSettings = onSettings,
                settingsLabel = stringResource(R.string.settings),
                profileLabel = stringResource(R.string.profile),
            )
            if (session.sample) Box(Modifier.padding(start = 20.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            body()
        }
    }
}

// ---------------------------------------------------------------- CEO / Office

enum class CeoArea { Investment, Warehouse, Website, Office, Dashboard, Settings, Profile }

@Composable
fun CeoHomeScreen(session: Session, load: suspend () -> CeoHome, onSignedOut: () -> Unit, onOpen: (CeoArea) -> Unit) {
    PageColumn(session, stringResource(R.string.ceo_title), stringResource(R.string.ceo_subtitle), { onOpen(CeoArea.Profile) }, { onOpen(CeoArea.Settings) }) {
        Loadable(load, onSignedOut) { home -> CeoBody(home, onOpen) }
    }
}

@Composable
private fun CeoBody(home: CeoHome, onOpen: (CeoArea) -> Unit) {
    val soon = stringResource(R.string.soon)
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, bottom = LocalBarSpace.current)) {
        Spacer(Modifier.height(14.dp))
        // On a narrow phone (Nokia G10: 360 dp) the hub is smaller, each tile's title and
        // status sit on the side away from the hub, and the two warehouse pills stack.
        BoxWithConstraints(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            val narrow = maxWidth < 400.dp
            // Everything follows the tile width, so the proportions match the reference image
            // on any phone: the hub nests in the tiles' deep inner corners.
            val tileWidth = (maxWidth - 14.dp) / 2
            val hub = tileWidth * 0.82f
            val hubCut = tileWidth * 0.33f
            val ratio = if (narrow) 0.78f else 0.85f
            val art = if (narrow) 0.56f else 0.6f
            HubConnectors(Modifier.matchParentSize(), hubSize = hub)
            Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                    CommandTile(
                        stringResource(R.string.tile_investment), Icons.AutoMirrored.Rounded.TrendingUp, Icons.Rounded.Lock,
                        onClick = { onOpen(CeoArea.Investment) }, modifier = Modifier.weight(1f).aspectRatio(ratio), art = "ill_investment_safe",
                        awayFromHub = Alignment.Start, artShare = art, hubCut = hubCut, hubCorner = 2,
                    ) { StatusPill(stringResource(R.string.pool_amount, Money.short(home.investmentPool, home.currency)), PillTone.Lime, big = !narrow) }
                    CommandTile(
                        stringResource(R.string.tile_warehouse), Icons.Rounded.Warehouse, Icons.Rounded.Warehouse,
                        onClick = { onOpen(CeoArea.Warehouse) }, modifier = Modifier.weight(1f).aspectRatio(ratio), art = "ill_warehouse",
                        awayFromHub = Alignment.End, artShare = art, hubCut = hubCut, hubCorner = 3,
                    ) {
                        if (home.warehouseInStock == null) {
                            StatusPill(soon, PillTone.Neutral)
                        } else {
                            val inStock: @Composable () -> Unit = {
                                StatusPill(stringResource(R.string.in_stock), if (home.warehouseInStock) PillTone.Lime else PillTone.Neutral, dot = true, compact = narrow)
                            }
                            val inTransit: @Composable () -> Unit = {
                                StatusPill(stringResource(R.string.in_transit), if (home.warehouseInTransit == true) PillTone.Amber else PillTone.Neutral, dot = true, compact = narrow)
                            }
                            if (narrow) {
                                Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(4.dp)) { inStock(); inTransit() }
                            } else {
                                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { inStock(); inTransit() }
                            }
                        }
                    }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                    CommandTile(
                        stringResource(R.string.tile_website), Icons.Rounded.Storefront, Icons.Rounded.Storefront,
                        onClick = { onOpen(CeoArea.Website) }, modifier = Modifier.weight(1f).aspectRatio(ratio), art = "ill_website_store",
                        awayFromHub = Alignment.Start, artShare = art, hubCut = hubCut, hubCorner = 1,
                    ) {
                        val online = home.websiteOnline
                        if (online == null) StatusPill(soon, PillTone.Neutral)
                        else SwitchPill(stringResource(if (online) R.string.online else R.string.offline), online)
                    }
                    CommandTile(
                        stringResource(R.string.tile_office), Icons.Rounded.Checklist, Icons.Rounded.MeetingRoom,
                        onClick = { onOpen(CeoArea.Office) }, modifier = Modifier.weight(1f).aspectRatio(ratio), art = "ill_office_room",
                        awayFromHub = Alignment.End, artShare = art, hubCut = hubCut, hubCorner = 0,
                    ) {
                        StatusPill(
                            if (home.officePending > 0) stringResource(R.string.pending_count, home.officePending) else stringResource(R.string.all_done),
                            if (home.officePending > 0) PillTone.Lime else PillTone.Neutral, big = !narrow,
                        )
                    }
                }
            }
            CommandHub(stringResource(R.string.hub_line1), stringResource(R.string.hub_line2), size = hub, onClick = { onOpen(CeoArea.Dashboard) })
        }
        Spacer(Modifier.height(22.dp))
        SoftCard(Modifier.fillMaxWidth()) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                HealthBars(Modifier.size(width = 40.dp, height = 40.dp))
                Box(Modifier.padding(horizontal = 10.dp).width(1.5.dp).height(40.dp).background(Ims.Outline))
                Column(Modifier.weight(1f)) {
                    Text(stringResource(R.string.today_work), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(
                        if (home.officePending > 0) stringResource(R.string.pending_count, home.officePending) else stringResource(R.string.all_done),
                        fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1,
                    )
                }
                InkButton(stringResource(R.string.go_to_dashboard), onClick = { onOpen(CeoArea.Investment) }, compact = true)
            }
        }
        if (home.todo.isNotEmpty()) {
            Spacer(Modifier.height(18.dp))
            Text(stringResource(R.string.to_do_title), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            SoftCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    home.todo.forEach { item ->
                        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.pressable { onOpen(CeoArea.Office) }) {
                            Text(item.label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
                            StatusPill(item.count.toString(), if (item.tone == "danger") PillTone.Red else PillTone.Lime)
                        }
                    }
                }
            }
        }
        Spacer(Modifier.height(24.dp))
    }
}

enum class InvestmentArea { Investors, Projects, Profit, Documents, Settings, Profile }

@Composable
fun InvestmentCenterScreen(session: Session, load: suspend () -> InvestmentCenter, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (InvestmentArea) -> Unit) {
    PageColumn(session, stringResource(R.string.investment_center_title), stringResource(R.string.investment_center_subtitle), { onOpen(InvestmentArea.Profile) }, { onOpen(InvestmentArea.Settings) }) {
        Loadable(load, onSignedOut) { data -> InvestmentBody(data, onBack, onOpen) }
    }
}

@Composable
private fun InvestmentBody(data: InvestmentCenter, onBack: () -> Unit, onOpen: (InvestmentArea) -> Unit) {
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, bottom = LocalBarSpace.current)) {
        Spacer(Modifier.height(14.dp))
        data.totals.forEach { t ->
            SoftCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(stringResource(R.string.capital_at_work), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                            Text(Money.full(t.capitalAtWork, t.currency), fontSize = 30.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        }
                        IllustrationPuck(Icons.Rounded.Lock, size = 72.dp, art = "ill_investment_safe")
                    }
                    FigureRow(Icons.Rounded.Savings, stringResource(R.string.total_invested), Money.full(t.invested, t.currency))
                    FigureRow(Icons.Rounded.AccountBalanceWallet, stringResource(R.string.received_this_month), Money.full(t.receivedThisMonth, t.currency))
                    FigureRow(Icons.Rounded.Payments, stringResource(R.string.profit_paid_this_month), Money.full(t.profitPaidThisMonth, t.currency))
                    FigureRow(Icons.Rounded.Checklist, stringResource(R.string.payouts_due), Money.full(t.payoutsDue, t.currency), stringResource(R.string.payouts_due_count, t.payoutsDueCount))
                }
            }
            Spacer(Modifier.height(14.dp))
        }
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            MiniTile(stringResource(R.string.tile_investors), Icons.Rounded.Groups, Modifier.weight(1f), { onOpen(InvestmentArea.Investors) }, "ill_investors_people") {}
            MiniTile(stringResource(R.string.projects_title), Icons.Rounded.Work, Modifier.weight(1f), { onOpen(InvestmentArea.Projects) }, "ill_my_projects") {}
        }
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            MiniTile(stringResource(R.string.tile_profit_distribution), Icons.Rounded.Payments, Modifier.weight(1f), { onOpen(InvestmentArea.Profit) }, "ill_profit_coins") {}
            MiniTile(stringResource(R.string.tile_documents_agreements), Icons.Rounded.Description, Modifier.weight(1f), { onOpen(InvestmentArea.Documents) }, "ill_documents") {}
        }
        if (data.companies.size > 1) {
            Spacer(Modifier.height(18.dp))
            Text(stringResource(R.string.companies_title), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            SoftCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    data.companies.forEach { c ->
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Rounded.Business, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(22.dp))
                            Spacer(Modifier.width(10.dp))
                            Column(Modifier.weight(1f)) {
                                Text(c.name, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                Text(Money.full(c.capitalAtWork, c.currency), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                            }
                            if (c.waiting > 0) StatusPill(stringResource(R.string.waiting_count, c.waiting), PillTone.Amber)
                        }
                    }
                }
            }
        }
        Spacer(Modifier.height(20.dp))
        TextButton(onClick = onBack, modifier = Modifier.align(Alignment.CenterHorizontally)) {
            Text(stringResource(R.string.back), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
        }
        Spacer(Modifier.height(24.dp))
    }
}

@Composable
private fun FigureRow(icon: ImageVector, label: String, value: String, note: String? = null) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(36.dp).clip(CircleShape).background(Ims.LimeSoft), contentAlignment = Alignment.Center) {
            Icon(icon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(19.dp))
        }
        Spacer(Modifier.width(10.dp))
        Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted, modifier = Modifier.weight(1f))
        Column(horizontalAlignment = Alignment.End) {
            Text(value, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
            if (note != null) Text(note, style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
        }
    }
}

// ---------------------------------------------------------------- Investor

enum class InvestorArea { Projects, ProfitHistory, Documents, Statement, Settings, Profile, Requests, Businesses, Support, Account }

@Composable
fun InvestorHomeScreen(session: Session, load: suspend () -> InvestorHome, onSignedOut: () -> Unit, onOpen: (InvestorArea) -> Unit) {
    PageColumn(session, stringResource(R.string.investor_title), stringResource(R.string.investor_subtitle), { onOpen(InvestorArea.Profile) }, { onOpen(InvestorArea.Settings) }) {
        Loadable(load, onSignedOut) { home -> InvestorBody(home, onOpen) }
    }
}

@Composable
private fun InvestorBody(home: InvestorHome, onOpen: (InvestorArea) -> Unit) {
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, bottom = LocalBarSpace.current)) {
        Spacer(Modifier.height(14.dp))
        SoftCard(Modifier.fillMaxWidth()) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                    Figure(Icons.Rounded.Payments, stringResource(R.string.invested_amount)) {
                        Text(Money.full(home.capitalAtWork, home.currency), fontSize = 24.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                    }
                    Figure(Icons.AutoMirrored.Rounded.ShowChart, stringResource(R.string.profit_received)) {
                        Text("+" + Money.full(home.profitReceived, home.currency), fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.LimeDeep)
                    }
                    Figure(Icons.Rounded.VerifiedUser, stringResource(R.string.status)) {
                        StatusPill(stringResource(if (home.active) R.string.status_active else R.string.offline), if (home.active) PillTone.Lime else PillTone.Neutral)
                    }
                }
                IllustrationPuck(Icons.Rounded.Lock, size = 90.dp, art = "ill_investor_vault")
            }
        }
        Spacer(Modifier.height(16.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            MiniTile(stringResource(R.string.tile_my_projects), Icons.Rounded.Work, Modifier.weight(1f), { onOpen(InvestorArea.Projects) }, "ill_my_projects") {
                StatusPill(stringResource(R.string.active_count, home.activeProjects), PillTone.Lime)
            }
            MiniTile(stringResource(R.string.tile_profit_history), Icons.AutoMirrored.Rounded.TrendingUp, Modifier.weight(1f), { onOpen(InvestorArea.ProfitHistory) }, "ill_profit_coins") {
                StatusPill(stringResource(R.string.last_paid), PillTone.Amber)
            }
            MiniTile(stringResource(R.string.tile_documents), Icons.Rounded.Description, Modifier.weight(1f), { onOpen(InvestorArea.Documents) }, "ill_documents") {
                StatusPill(stringResource(R.string.download), PillTone.Lime)
            }
        }
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            MiniTile(stringResource(R.string.my_requests_title), Icons.Rounded.Forum, Modifier.weight(1f), { onOpen(InvestorArea.Requests) }) {
                StatusPill(stringResource(R.string.request_new), PillTone.Lime)
            }
            MiniTile(stringResource(R.string.my_businesses_title), Icons.Rounded.Business, Modifier.weight(1f), { onOpen(InvestorArea.Businesses) }) {
                StatusPill(stringResource(R.string.tile_open), PillTone.Neutral)
            }
        }
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            MiniTile(stringResource(R.string.my_support_title), Icons.Rounded.SupportAgent, Modifier.weight(1f), { onOpen(InvestorArea.Support) }) {
                StatusPill(stringResource(R.string.support_new_question), PillTone.Lime)
            }
            MiniTile(stringResource(R.string.my_account_title), Icons.Rounded.Badge, Modifier.weight(1f), { onOpen(InvestorArea.Account) }) {
                StatusPill(stringResource(R.string.tile_open), PillTone.Neutral)
            }
        }
        Spacer(Modifier.height(20.dp))
        Text(stringResource(R.string.profit_pending), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
        Spacer(Modifier.height(10.dp))
        SoftCard(Modifier.fillMaxWidth()) {
            Text(Money.full(home.profitPending, home.currency), fontSize = 30.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
        }
        Spacer(Modifier.height(20.dp))
        SoftCard(Modifier.fillMaxWidth().pressable { onOpen(InvestorArea.Statement) }) {
            Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    IllustrationPuck(Icons.Rounded.Description, size = 64.dp, art = "ill_statement")
                    Spacer(Modifier.width(12.dp))
                    Text(stringResource(R.string.statement_title), style = MaterialTheme.typography.titleLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
                }
                InkButton(stringResource(R.string.view_full_statement), onClick = { onOpen(InvestorArea.Statement) }, modifier = Modifier.fillMaxWidth())
            }
        }
        Spacer(Modifier.height(24.dp))
    }
}

@Composable
private fun Figure(icon: ImageVector, label: String, value: @Composable () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(38.dp).clip(CircleShape).background(Ims.LimeSoft), contentAlignment = Alignment.Center) {
            Icon(icon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
        }
        Spacer(Modifier.width(10.dp))
        Column {
            Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
            value()
        }
    }
}

@Composable
private fun MiniTile(title: String, icon: ImageVector, modifier: Modifier, onClick: () -> Unit, art: String? = null, pill: @Composable () -> Unit) {
    SoftCard(modifier.pressable(onClick)) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
            IllustrationPuck(icon, size = 52.dp, art = art)
            Text(title, style = MaterialTheme.typography.labelMedium, color = Ims.Ink, maxLines = 2)
            pill()
        }
    }
}

@Composable
fun ComingSoonScreen(title: String, onBack: () -> Unit) {
    ImsBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
            CommandHub(stringResource(R.string.hub_line1), stringResource(R.string.hub_line2))
            Spacer(Modifier.height(20.dp))
            Text(title, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink)
            Spacer(Modifier.height(6.dp))
            Text(stringResource(R.string.coming_soon), style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
            Spacer(Modifier.height(24.dp))
            TextButton(onClick = onBack) { Text(stringResource(R.string.back), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
        }
    }
}
