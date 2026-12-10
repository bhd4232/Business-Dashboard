package com.zamzamint.ims.ui.home

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxHeight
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
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.rounded.ShowChart
import androidx.compose.material.icons.automirrored.rounded.TrendingUp
import androidx.compose.material.icons.rounded.*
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
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CeoHome
import com.zamzamint.ims.data.CompanyFilter
import com.zamzamint.ims.data.CompanyOption
import com.zamzamint.ims.data.InvestmentCenter
import com.zamzamint.ims.data.InvestorHome
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.CommandHub
import com.zamzamint.ims.ui.components.CommandTile
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.HealthBars
import com.zamzamint.ims.ui.components.HubConnectors
import com.zamzamint.ims.ui.components.IllustrationPuck
import com.zamzamint.ims.ui.components.ImsBackground
import com.zamzamint.ims.ui.components.LimeAvatar
import com.zamzamint.ims.ui.components.LimeHighlightCard
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.GlassChip
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.ScreenHeader
import com.zamzamint.ims.ui.components.SoftBackground
import com.zamzamint.ims.ui.components.SoftCard
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.SwitchPill
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.components.illustrationId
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
    photo: androidx.compose.ui.graphics.ImageBitmap? = null,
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
                photo = photo,
            )
            if (session.sample) Box(Modifier.padding(start = 20.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            body()
        }
    }
}

// ---------------------------------------------------------------- CEO / Office

enum class CeoArea {
    Investment, Warehouse, Website, Office, Dashboard, Settings, Profile,
    // The office's work, laid out on the home under the hub (owner, 2026-12-08).
    Inbox, Drafts, Proposals, Settlements, Capital, Batches, Support, Updates, Feed, Invites, Companies,
}

@Composable
fun CeoHomeScreen(session: Session, load: suspend () -> CeoHome, onSignedOut: () -> Unit, photo: androidx.compose.ui.graphics.ImageBitmap? = null, onOpen: (CeoArea) -> Unit) {
    PageColumn(session, stringResource(R.string.ceo_title), stringResource(R.string.ceo_subtitle), { onOpen(CeoArea.Profile) }, { onOpen(CeoArea.Settings) }, photo) {
        Loadable(load, onSignedOut) { home ->
            // No company chips on the Command Center home (owner 2026-12-10): every tile is for all companies.
            Column {
                CeoBody(home, onOpen)
            }
        }
    }
}

/** C11: "All" and one chip per company; shown only when the person can open more than one company. */
@Composable
fun CompanyPicker(options: List<CompanyOption>, selected: Long?) {
    if (options.size < 2) return
    Row(
        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        GlassChip(stringResource(R.string.filter_all), selected == null, { CompanyFilter.selected = null })
        options.forEach { option ->
            GlassChip(option.name, selected == option.id, { CompanyFilter.selected = option.id })
        }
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
                            // Late or stuck imports turn the second pill red with a count (CEO-007).
                            val problems = home.health?.alerts.orEmpty().filter { it.key == "port_overdue" || it.key == "imports_late" }.sumOf { it.count }
                            val inTransit: @Composable () -> Unit = {
                                if (problems > 0) StatusPill(stringResource(R.string.late_pill, problems), PillTone.Red, dot = true, compact = narrow)
                                else StatusPill(stringResource(R.string.in_transit), if (home.warehouseInTransit == true) PillTone.Amber else PillTone.Neutral, dot = true, compact = narrow)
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
                        // A plain status pill, not a switch: the Website page only reads (CEO-019).
                        else StatusPill(stringResource(if (online) R.string.online else R.string.offline), if (online) PillTone.Lime else PillTone.Red, dot = true, compact = narrow)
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
        // Business health first: is everything fine, or what is the one thing to handle (CEO-025).
        if (home.health != null) {
            com.zamzamint.ims.ui.pages.HealthCard(home) { onOpen(CeoArea.Dashboard) }
            Spacer(Modifier.height(14.dp))
        }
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
                TextButton(onClick = { onOpen(CeoArea.Office) }) {
                    Text(stringResource(R.string.review_next), color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1)
                }
            }
        }
        // The office's work, between "Today's work" and "Go to Dashboard" (owner, 2026-12-08).
        Spacer(Modifier.height(18.dp))
        Text(stringResource(R.string.more_office_work), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
        Spacer(Modifier.height(8.dp))
        OfficeToolGrid(onOpen)
        Spacer(Modifier.height(16.dp))
        // The hub and this button open the all-business health page, not the Investment Center (CEO-006).
        InkButton(stringResource(R.string.go_to_dashboard), onClick = { onOpen(CeoArea.Dashboard) }, modifier = Modifier.fillMaxWidth())
        if (home.todo.isNotEmpty()) {
            Spacer(Modifier.height(18.dp))
            Text(stringResource(R.string.to_do_title), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            SoftCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    home.todo.forEach { item ->
                        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.pressable { onOpen(CeoArea.Office) }) {
                            Column(Modifier.weight(1f)) {
                                Text(com.zamzamint.ims.ui.pages.todoLabel(item), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                                com.zamzamint.ims.ui.pages.WaitingPill(item.oldestAt, home.health?.approvalSlaDays ?: 2)
                            }
                            StatusPill(item.count.toString(), if (item.tone == "danger") PillTone.Red else PillTone.Lime)
                        }
                    }
                }
            }
        }
        Spacer(Modifier.height(24.dp))
    }
}

/** The office's tools as a 3-column Bento grid of small soft tiles. */
@Composable
private fun OfficeToolGrid(onOpen: (CeoArea) -> Unit) {
    val tools = listOf(
        Triple(CeoArea.Drafts, R.string.drafts_title, Icons.Rounded.NoteAdd to Pastel.Sky),
        Triple(CeoArea.Proposals, R.string.proposals_title, Icons.Rounded.Lightbulb to Pastel.Lavender),
        Triple(CeoArea.Settlements, R.string.settlements_title, Icons.Rounded.AccountBalance to Pastel.Lime),
        Triple(CeoArea.Capital, R.string.capital_title, Icons.Rounded.Savings to Pastel.Amber),
        Triple(CeoArea.Batches, R.string.batches_title, Icons.Rounded.Layers to Pastel.Mint),
        Triple(CeoArea.Support, R.string.support_title, Icons.Rounded.SupportAgent to Pastel.Sky),
        Triple(CeoArea.Updates, R.string.project_updates_title, Icons.Rounded.PhotoCamera to Pastel.Peach),
        Triple(CeoArea.Feed, R.string.feed_title, Icons.Rounded.DynamicFeed to Pastel.Lavender),
        Triple(CeoArea.Invites, R.string.invites_title, Icons.Rounded.PersonAdd to Pastel.Mint),
    )
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        // The e-mail inbox is the first piece of "More work" (owner, 2026-12-08).
        com.zamzamint.ims.ui.components.SoftListRow(
            Icons.Rounded.Email, Pastel.Sky, stringResource(R.string.inbox_title),
            subtitle = stringResource(R.string.inbox_tile_note), onClick = { onOpen(CeoArea.Inbox) },
        )
        tools.chunked(3).forEach { row ->
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                row.forEach { (area, title, look) ->
                    BentoCard(Modifier.weight(1f), onClick = { onOpen(area) }, padding = androidx.compose.foundation.layout.PaddingValues(horizontal = 8.dp, vertical = 12.dp)) {
                        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                            PastelBadge(look.first, look.second, 40.dp)
                            Spacer(Modifier.height(6.dp))
                            Text(
                                stringResource(title), style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.SemiBold,
                                minLines = 2, maxLines = 2, overflow = TextOverflow.Ellipsis, textAlign = androidx.compose.ui.text.style.TextAlign.Center,
                            )
                        }
                    }
                }
            }
        }
    }
}

enum class InvestmentArea { Groups, Investors, Projects, Profit, Documents, Settings, Profile, RunningGroups, RunningProjects, Companies }

@Composable
fun InvestmentCenterScreen(session: Session, load: suspend () -> InvestmentCenter, onSignedOut: () -> Unit, onBack: () -> Unit, photo: androidx.compose.ui.graphics.ImageBitmap? = null, onOpen: (InvestmentArea) -> Unit) {
    PageColumn(session, stringResource(R.string.investment_center_title), stringResource(R.string.investment_center_subtitle), { onOpen(InvestmentArea.Profile) }, { onOpen(InvestmentArea.Settings) }, photo) {
        Loadable(load, onSignedOut) { data ->
            Column {
                InvestmentBody(data, onBack, onOpen)
            }
        }
    }
}

@Composable
private fun InvestmentBody(data: InvestmentCenter, onBack: () -> Unit, onOpen: (InvestmentArea) -> Unit) {
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, bottom = LocalBarSpace.current)) {
        // Documents & agreements are a small icon now (owner, 2026-12-08): groups and investors come first.
        Row(Modifier.fillMaxWidth().padding(top = 6.dp, bottom = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            // Back at the top as on every inner page (CEO-024).
            GlassIconButton(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.back), onBack, size = 40.dp)
            Spacer(Modifier.width(10.dp))
            Text(stringResource(R.string.investment_money_title), style = MaterialTheme.typography.titleMedium, color = Ims.TextMuted, modifier = Modifier.weight(1f))
            Text(stringResource(R.string.tile_documents), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
            Spacer(Modifier.width(8.dp))
            GlassIconButton(Icons.Rounded.Description, stringResource(R.string.tile_documents_agreements), { onOpen(InvestmentArea.Documents) }, size = 40.dp)
        }
        data.totals.forEach { t ->
            SoftCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            // What each total means (CEO-001): the same figure as the Home tile, explained.
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(stringResource(R.string.capital_at_work), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                                Spacer(Modifier.width(6.dp))
                                com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.investment_totals_info), size = 28.dp)
                            }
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
            MiniTile(stringResource(R.string.groups_title), Icons.Rounded.Workspaces, Modifier.weight(1f), { onOpen(InvestmentArea.Groups) }, "ill_my_projects") {}
            MiniTile(stringResource(R.string.tile_investors), Icons.Rounded.Groups, Modifier.weight(1f), { onOpen(InvestmentArea.Investors) }, "ill_investors_people") {}
        }
        Spacer(Modifier.height(12.dp))
        // What runs now: tap to see only the running ones (owner 2026-12-10).
        Row(Modifier.height(androidx.compose.foundation.layout.IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            RunningTile(data.runningGroups, stringResource(R.string.running_groups), Icons.Rounded.Workspaces, Modifier.weight(1f).fillMaxHeight()) { onOpen(InvestmentArea.RunningGroups) }
            RunningTile(data.runningProjects, stringResource(R.string.running_projects), Icons.Rounded.Work, Modifier.weight(1f).fillMaxHeight()) { onOpen(InvestmentArea.RunningProjects) }
        }
        Spacer(Modifier.height(12.dp))
        com.zamzamint.ims.ui.components.SoftListRow(
            Icons.Rounded.Payments, Pastel.Lime, stringResource(R.string.tile_profit_distribution),
            subtitle = stringResource(R.string.investment_profit_note), onClick = { onOpen(InvestmentArea.Profit) },
        )
        Spacer(Modifier.height(10.dp))
        com.zamzamint.ims.ui.components.SoftListRow(
            Icons.Rounded.Work, Pastel.Sky, stringResource(R.string.projects_all),
            subtitle = stringResource(R.string.projects_all_note), onClick = { onOpen(InvestmentArea.Projects) },
        )
        if (data.companies.size > 1) {
            Spacer(Modifier.height(18.dp))
            Text(stringResource(R.string.companies_title), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            SoftCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    data.companies.forEach { c ->
                        // A company opens its own board with what is waiting (CEO-016).
                        Row(Modifier.fillMaxWidth().pressable { onOpen(InvestmentArea.Companies) }, verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Rounded.Business, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(22.dp))
                            Spacer(Modifier.width(10.dp))
                            Column(Modifier.weight(1f)) {
                                Text(c.name, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                Text(Money.full(c.capitalAtWork, c.currency), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                            }
                            if (c.waiting > 0) StatusPill(stringResource(R.string.waiting_count, c.waiting), PillTone.Amber)
                            Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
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
private fun RunningTile(count: Int, label: String, icon: ImageVector, modifier: Modifier, onClick: () -> Unit) {
    com.zamzamint.ims.ui.components.BentoCard(modifier, onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(38.dp).clip(CircleShape).background(Ims.LimeSoft), contentAlignment = Alignment.Center) {
                Icon(icon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
            }
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Text(count.toString(), fontSize = 24.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1)
                Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 2)
            }
        }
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

enum class InvestorArea { Projects, ProfitHistory, Documents, Statement, Settings, Profile, Requests, Businesses, Support, Account, Feed, Kyc, Agreements }

/**
 * Investor Home in the approved Soft Minimalist + Bento Grid + Subtle Liquid
 * Glass style (docs/mobile-app/DESIGN.md §9): pastel-lime mist top wash,
 * highlight Bento summary card with white pill CTA, 2-column profit KPIs, and
 * a calm 2-column Bento grid for every investor portal area.
 */
@Composable
fun InvestorHomeScreen(session: Session, load: suspend () -> InvestorHome, onSignedOut: () -> Unit, photo: androidx.compose.ui.graphics.ImageBitmap? = null, onOpen: (InvestorArea) -> Unit) {
    SoftBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            Row(
                Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(Modifier.pressable { onOpen(InvestorArea.Profile) }) {
                    LimeAvatar(session.user.name, size = 46.dp, photo = photo)
                }
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(
                        stringResource(R.string.investor_title),
                        style = MaterialTheme.typography.headlineSmall,
                        fontWeight = FontWeight.ExtraBold,
                        color = Ims.Ink,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                    Text(
                        session.user.name.ifBlank { stringResource(R.string.investor_subtitle) },
                        style = MaterialTheme.typography.bodyMedium,
                        color = Ims.TextMuted,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                }
                GlassIconButton(Icons.Rounded.Settings, stringResource(R.string.settings), { onOpen(InvestorArea.Settings) })
            }
            if (session.sample) {
                Box(Modifier.padding(start = 16.dp, bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            }
            Loadable(load, onSignedOut) { home -> InvestorBody(home, onOpen) }
        }
    }
}

private data class InvestorGridTile(
    val area: InvestorArea,
    val titleRes: Int,
    val icon: ImageVector,
    val tone: Pastel,
    val badge: String? = null,
    val badgeTone: PillTone = PillTone.Neutral,
)

@Composable
private fun InvestorBody(home: InvestorHome, onOpen: (InvestorArea) -> Unit) {
    val tiles = listOf(
        InvestorGridTile(InvestorArea.Projects, R.string.tile_my_projects, Icons.Rounded.Work, Pastel.Lime, stringResource(R.string.active_count, home.activeProjects), PillTone.Lime),
        InvestorGridTile(InvestorArea.ProfitHistory, R.string.tile_profit_history, Icons.AutoMirrored.Rounded.TrendingUp, Pastel.Mint, stringResource(R.string.last_paid), PillTone.Amber),
        InvestorGridTile(InvestorArea.Feed, R.string.feed_title, Icons.Rounded.DynamicFeed, Pastel.Peach),
        InvestorGridTile(InvestorArea.Requests, R.string.my_requests_title, Icons.Rounded.Forum, Pastel.Sky, stringResource(R.string.request_new), PillTone.Lime),
        InvestorGridTile(InvestorArea.Documents, R.string.tile_documents, Icons.Rounded.Description, Pastel.Lavender, stringResource(R.string.download), PillTone.Neutral),
        InvestorGridTile(InvestorArea.Agreements, R.string.home_tile_agreements, Icons.Rounded.FactCheck, Pastel.Amber),
        InvestorGridTile(InvestorArea.Kyc, R.string.home_tile_kyc, Icons.Rounded.VerifiedUser, Pastel.Mint),
        InvestorGridTile(InvestorArea.Support, R.string.my_support_title, Icons.Rounded.SupportAgent, Pastel.Sky),
        InvestorGridTile(InvestorArea.Businesses, R.string.my_businesses_title, Icons.Rounded.Business, Pastel.Lavender),
        InvestorGridTile(InvestorArea.Account, R.string.my_account_title, Icons.Rounded.Badge, Pastel.Neutral),
    )

    Column(
        Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp + LocalBarSpace.current),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        // Hero pastel-lime Bento summary card (capital at work + status + statement CTA)
        LimeHighlightCard(Modifier.fillMaxWidth(), padding = PaddingValues(18.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    StatusPill(
                        stringResource(if (home.active) R.string.status_active else R.string.offline),
                        if (home.active) PillTone.Lime else PillTone.Neutral,
                        dot = true,
                    )
                    Spacer(Modifier.height(2.dp))
                    Text(
                        stringResource(R.string.invested_amount),
                        style = MaterialTheme.typography.bodyMedium,
                        fontWeight = FontWeight.SemiBold,
                        color = Ims.Ink.copy(alpha = 0.78f),
                    )
                    Text(
                        Money.full(home.capitalAtWork, home.currency),
                        fontSize = 28.sp,
                        fontWeight = FontWeight.ExtraBold,
                        color = Ims.Ink,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                    Spacer(Modifier.height(6.dp))
                    WhitePillButton(
                        stringResource(R.string.view_full_statement),
                        onClick = { onOpen(InvestorArea.Statement) },
                    )
                }
                val artId = illustrationId("ill_investor_vault")
                if (artId != 0) {
                    Spacer(Modifier.width(8.dp))
                    Image(painterResource(artId), contentDescription = null, modifier = Modifier.size(88.dp))
                }
            }
        }

        // Profit Bento row: received & pending (only real fields from InvestorHome)
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            InvestorMoneyTile(
                label = stringResource(R.string.profit_received),
                value = "+" + Money.full(home.profitReceived, home.currency),
                valueColor = Ims.LimeDeep,
                icon = Icons.AutoMirrored.Rounded.ShowChart,
                tone = Pastel.Mint,
                onClick = { onOpen(InvestorArea.ProfitHistory) },
                modifier = Modifier.weight(1f),
            )
            InvestorMoneyTile(
                label = stringResource(R.string.profit_pending),
                value = Money.full(home.profitPending, home.currency),
                valueColor = Ims.Ink,
                icon = Icons.Rounded.AccountBalanceWallet,
                tone = Pastel.Amber,
                onClick = { onOpen(InvestorArea.ProfitHistory) },
                modifier = Modifier.weight(1f),
            )
        }

        // 2-column Soft Bento Grid for all portal areas
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            tiles.chunked(2).forEach { pair ->
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    pair.forEach { tile ->
                        InvestorBentoTile(
                            tile = tile,
                            onClick = { onOpen(tile.area) },
                            modifier = Modifier.weight(1f),
                        )
                    }
                    if (pair.size == 1) Spacer(Modifier.weight(1f))
                }
            }
        }
    }
}

@Composable
private fun InvestorMoneyTile(
    label: String,
    value: String,
    valueColor: androidx.compose.ui.graphics.Color,
    icon: ImageVector,
    tone: Pastel,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    BentoCard(modifier, onClick = onClick, padding = PaddingValues(14.dp)) {
        PastelBadge(icon, tone, 40.dp)
        Spacer(Modifier.height(10.dp))
        Text(label, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Spacer(Modifier.height(2.dp))
        Text(value, fontSize = 18.sp, fontWeight = FontWeight.ExtraBold, color = valueColor, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun InvestorBentoTile(tile: InvestorGridTile, onClick: () -> Unit, modifier: Modifier = Modifier) {
    BentoCard(modifier, onClick = onClick, padding = PaddingValues(14.dp)) {
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
            PastelBadge(tile.icon, tile.tone, 42.dp)
            Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
        }
        Spacer(Modifier.height(12.dp))
        Text(
            stringResource(tile.titleRes),
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold,
            color = Ims.Ink,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
        if (tile.badge != null) {
            Spacer(Modifier.height(6.dp))
            StatusPill(tile.badge, tile.badgeTone, compact = true)
        }
    }
}

@Composable
private fun MiniTile(title: String, icon: ImageVector, modifier: Modifier, onClick: () -> Unit, art: String? = null, pill: @Composable () -> Unit) {
    SoftCard(modifier.pressable(onClick)) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
            IllustrationPuck(icon, size = 52.dp, art = art)
            Text(title, style = MaterialTheme.typography.labelMedium, color = Ims.Ink, minLines = 2, maxLines = 2, textAlign = androidx.compose.ui.text.style.TextAlign.Center)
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
