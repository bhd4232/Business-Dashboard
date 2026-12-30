package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*
import com.zamzamint.ims.ui.desktop.desktopReading

import com.zamzamint.ims.ui.investor.FinLookFrame
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ceoIconSet
import com.zamzamint.ims.ui.investor.LocalFinLook
import androidx.compose.foundation.Image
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
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.AccountBalance
import androidx.compose.material.icons.rounded.Apartment
import androidx.compose.material.icons.rounded.Checklist
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.Groups
import androidx.compose.material.icons.rounded.DynamicFeed
import androidx.compose.material.icons.rounded.Forum
import androidx.compose.material.icons.rounded.Inbox
import androidx.compose.material.icons.rounded.Layers
import androidx.compose.material.icons.rounded.Lightbulb
import androidx.compose.material.icons.rounded.NoteAdd
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.NotificationsActive
import androidx.compose.material.icons.rounded.Payments
import androidx.compose.material.icons.rounded.PersonAdd
import androidx.compose.material.icons.rounded.PhotoCamera
import androidx.compose.material.icons.rounded.Savings
import androidx.compose.material.icons.rounded.SupportAgent
import androidx.compose.material.icons.rounded.VerifiedUser
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Add
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftSearchField
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.material.icons.rounded.TaskAlt
import androidx.compose.material.icons.rounded.PlayCircle
import androidx.compose.material.icons.rounded.Work
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import org.jetbrains.compose.resources.painterResource
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CeoHome
import com.zamzamint.ims.data.DocumentRow
import com.zamzamint.ims.data.InvestorDetail
import com.zamzamint.ims.data.InvestorRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.MoneyRow
import com.zamzamint.ims.data.MyProject
import com.zamzamint.ims.data.MyProjectDetail
import com.zamzamint.ims.data.NotificationRow
import com.zamzamint.ims.data.PayoutRow
import com.zamzamint.ims.data.ProjectDetail
import com.zamzamint.ims.data.ProjectRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.StatementLine
import com.zamzamint.ims.data.TodoItem
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.CountBubble
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.GlassChip
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.LimeHighlightCard
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.MetricTile
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.SoftBackground
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.SoftPanel
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.illustrationId
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import com.zamzamint.ims.ui.staff.StaffLookFrame
import com.zamzamint.ims.ui.components.LocalStaffLook

/*
 * The list and detail pages of phase 1 (docs/mobile-app/ARCHITECTURE.md O3–O8,
 * I2–I6, C8). One look for all of them: a back arrow and a big title, then
 * soft white cards. Every figure is the ERP's; the app only shows it.
 */

// ---------------------------------------------------------------- frame

@Composable
fun PageFrame(
    title: String,
    session: Session,
    onBack: (() -> Unit)?,
    art: String? = null,
    action: (@Composable () -> Unit)? = null,
    /** A plain-words explanation of the page's trade or money term, behind an ⓘ in the header (CEO-010/027). */
    info: String? = null,
    content: @Composable () -> Unit,
) {
    val pageAction: (@Composable () -> Unit)? = if (info == null) action else {
        {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                com.zamzamint.ims.ui.components.InfoTipButton(info, title, 40.dp)
                action?.invoke()
            }
        }
    }
    @Suppress("NAME_SHADOWING") val action = pageAction
    if (LocalFinLook.current) return FinLookFrame(title, session, onBack, action, content)
    if (LocalStaffLook.current) return StaffLookFrame(title, session, onBack, action, content)
    val artId = illustrationId(art)
    SoftBackground {
        // Desktop (DESKTOP-WEB-PLAN.md): the page body is centred and no wider than DesktopMaxWidth.
        com.zamzamint.ims.ui.desktop.DesktopBody(modifier = Modifier.safeDrawingPadding()) {
            // Desktop (DESKTOP-WEB-PLAN.md): the title on the left as in a desktop app, the sample tag beside it.
            if (com.zamzamint.ims.ui.desktop.isDesktop()) {
                Row(
                    Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 18.dp, bottom = 10.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    if (onBack != null) {
                        GlassIconButton(CeoIcons.ArrowBack, stringResource(R.string.back), onBack)
                        Spacer(Modifier.width(14.dp))
                    }
                    Text(
                        title, style = MaterialTheme.typography.headlineMedium, color = Ims.Ink, fontWeight = FontWeight.ExtraBold,
                        maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.widthIn(max = 760.dp),
                    )
                    if (session.sample) { Spacer(Modifier.width(12.dp)); SampleBadge(stringResource(R.string.sample_badge)) }
                    Spacer(Modifier.weight(1f).widthIn(min = 12.dp))
                    when {
                        action != null -> action()
                        artId != null -> Image(painterResource(artId), contentDescription = null, modifier = Modifier.size(52.dp))
                    }
                }
                content()
                return@DesktopBody
            }
            // Soft Minimalist header (DESIGN.md §9): a frosted round back button, the title in
            // the middle, and the page's action or its small 3D illustration on the right.
            Row(
                Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 10.dp, bottom = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(Modifier.size(48.dp), contentAlignment = Alignment.CenterStart) {
                    // A tab of the bottom bar has no back arrow (onBack = null).
                    if (onBack != null) GlassIconButton(CeoIcons.ArrowBack, stringResource(R.string.back), onBack)
                }
                Text(
                    title, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, fontWeight = FontWeight.ExtraBold,
                    maxLines = 2, overflow = TextOverflow.Ellipsis, textAlign = TextAlign.Center, modifier = Modifier.weight(1f).padding(horizontal = 6.dp),
                )
                // At least 48 dp, wider when a page has two buttons, so none is pushed off the screen (CEO-022).
                Box(Modifier.heightIn(min = 48.dp).widthIn(min = 48.dp), contentAlignment = Alignment.CenterEnd) {
                    when {
                        action != null -> action()
                        artId != null -> Image(painterResource(artId), contentDescription = null, modifier = Modifier.size(48.dp))
                    }
                }
            }
            if (session.sample) Box(Modifier.align(Alignment.CenterHorizontally).padding(bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            content()
        }
    }
}

/** Bottom padding for a scrolling page: room for the floating glass bar when it is shown. */
@Composable
internal fun pageBottom() = 48.dp + LocalBarSpace.current

@Composable
internal fun <T> CardList(rows: List<T>, header: (@Composable () -> Unit)? = null, emptyArt: String = "ill_empty_box", bottomExtra: androidx.compose.ui.unit.Dp = 0.dp, row: @Composable (T) -> Unit) {
    // Desktop (DESKTOP-WEB-PLAN.md): the cards sit in columns; the header and the empty card span the row.
    val columns = com.zamzamint.ims.ui.desktop.desktopColumns()
    if (columns > 1) {
        androidx.compose.foundation.lazy.grid.LazyVerticalGrid(
            androidx.compose.foundation.lazy.grid.GridCells.Fixed(columns),
            Modifier.fillMaxSize(),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom() + bottomExtra),
            verticalArrangement = Arrangement.spacedBy(14.dp),
            horizontalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            if (header != null) item(span = { androidx.compose.foundation.lazy.grid.GridItemSpan(maxLineSpan) }) { header() }
            if (rows.isEmpty()) {
                item(span = { androidx.compose.foundation.lazy.grid.GridItemSpan(maxLineSpan) }) { Empty(emptyArt) }
            } else {
                items(rows.size) { i -> row(rows[i]) }
            }
        }
        return
    }
    LazyColumn(
        Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom() + bottomExtra),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        if (header != null) item { header() }
        if (rows.isEmpty()) {
            item { Empty(emptyArt) }
        } else {
            items(rows) { row(it) }
        }
    }
}

/** "Nothing here yet" as a complete soft Bento card with the page's illustration. */
@Composable
internal fun Empty(art: String) {
    EmptyBento(stringResource(R.string.empty_list), art)
}

@Composable
internal fun RowCard(onClick: (() -> Unit)? = null, content: @Composable () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) { content() }
            if (onClick != null) {
                Spacer(Modifier.width(8.dp))
                Box(Modifier.size(34.dp).clip(CircleShape).background(Pastel.Lime.bg), contentAlignment = Alignment.Center) {
                    Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.Ink)
                }
            }
        }
    }
}

@Composable
internal fun Title(text: String) = Text(text, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)

@Composable
internal fun Muted(text: String, maxLines: Int = 2) = Text(text, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = maxLines, overflow = TextOverflow.Ellipsis)

@Composable
internal fun Amount(text: String, big: Boolean = false) =
    Text(text, fontSize = if (big) 28.sp else 18.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)

@Composable
internal fun Line(label: String, value: String) {
    // A long value (an address, a company name) goes under its label instead of squeezing the label
    // into a one-letter column that overlaps the value (owner's screenshot, 2026-12-13).
    if (value.length > 26 || value.contains('\n')) {
        Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
            Text(value, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
        }
        return
    }
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted, modifier = Modifier.weight(1f).padding(end = 12.dp))
        Text(value, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, textAlign = androidx.compose.ui.text.style.TextAlign.End, modifier = Modifier.weight(1f, fill = false))
    }
}

/**
 * Two or three figures side by side as small soft tiles (label above, bold value below) instead
 * of "label ........ value" lines, which read like an old receipt. Values are shown as given.
 */
@Composable
internal fun Figures(vararg figures: Pair<String, String>) {
    Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        figures.forEach { (label, value) ->
            Column(
                Modifier.weight(1f).fillMaxHeight().clip(RoundedCornerShape(16.dp)).background(Pastel.Neutral.bg.copy(alpha = 0.55f)).padding(horizontal = 12.dp, vertical = 10.dp),
            ) {
                Text(label, fontSize = 12.5.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Spacer(Modifier.height(2.dp))
                Text(value, fontSize = 16.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

@Composable
internal fun Section(text: String) {
    Text(text, style = MaterialTheme.typography.titleLarge, color = Ims.Ink, modifier = Modifier.padding(top = 10.dp, bottom = 2.dp))
}

@Composable
internal fun Pills(content: @Composable () -> Unit) {
    Row(Modifier.padding(top = 6.dp), horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) { content() }
}

internal fun dates(start: String?, end: String?) = listOfNotNull(start, end).joinToString(" – ")

// ---------------------------------------------------------------- labels (the ERP's statuses in plain words)

@Composable
fun kycPill(status: String) = when (status) {
    "verified" -> StatusPill(stringResource(R.string.kyc_label) + ": " + stringResource(R.string.kyc_verified), PillTone.Lime)
    "pending" -> StatusPill(stringResource(R.string.kyc_label) + ": " + stringResource(R.string.kyc_pending), PillTone.Amber)
    "rejected" -> StatusPill(stringResource(R.string.kyc_label) + ": " + stringResource(R.string.kyc_rejected), PillTone.Red)
    else -> StatusPill(stringResource(R.string.kyc_label) + ": " + stringResource(R.string.kyc_none), PillTone.Neutral)
}

@Composable
fun moneyStatusPill(status: String?) = when (status) {
    "active" -> StatusPill(stringResource(R.string.status_active), PillTone.Lime)
    "pending" -> StatusPill(stringResource(R.string.st_pending), PillTone.Amber)
    "withdrawn" -> StatusPill(stringResource(R.string.st_withdrawn), PillTone.Neutral)
    else -> StatusPill(stringResource(R.string.st_none), PillTone.Neutral)
}

@Composable
fun projectPill(status: String) = when (status) {
    "open" -> StatusPill(stringResource(R.string.proj_open), PillTone.Amber)
    "running" -> StatusPill(stringResource(R.string.proj_running), PillTone.Lime)
    "closed" -> StatusPill(stringResource(R.string.proj_closed), PillTone.Neutral)
    "settled" -> StatusPill(stringResource(R.string.proj_settled), PillTone.Neutral)
    else -> StatusPill(status, PillTone.Neutral)
}

// ================================================================ CEO / Office

/**
 * O7 Office work: the to-do lines. Money, KYC and investor requests open their
 * pages in the app; the rest is on the web for now. New applications (drafts)
 * are not a to-do line on the web, so they have their own row at the end.
 */
@Composable
fun OfficeWorkScreen(
    session: Session,
    load: suspend () -> CeoHome,
    onSignedOut: () -> Unit,
    onBack: (() -> Unit)?,
    onMoney: () -> Unit,
    onKyc: () -> Unit,
    onRequests: () -> Unit,
    onDrafts: () -> Unit,
    onProposals: () -> Unit,
    onSupport: () -> Unit,
    onSettlements: () -> Unit,
    onCapital: () -> Unit,
    onBatches: () -> Unit,
    onUpdates: () -> Unit,
    onFeed: () -> Unit,
    onInvites: () -> Unit,
    onCompanies: () -> Unit,
) {
    val webOnly = stringResource(R.string.web_for_now)
    // Opens the page of a to-do line; lines the app does not cover yet stay on the website.
    // None of these pages has a company filter yet, so a company tab's row opens the same page.
    fun open(key: String) = when (key) {
        "pending_money" -> onMoney()
        "kyc" -> onKyc()
        "requests" -> onRequests()
        "proposals" -> onProposals()
        "support" -> onSupport()
        "payouts" -> onSettlements()
        "capital_returns" -> onCapital()
        else -> com.zamzamint.ims.ui.components.AppToast.info(webOnly)
    }
    // Which company tab is open; null = "All" (owner 2026-12-10).
    var tab by rememberSaveable { mutableStateOf<Long?>(null) }
    PageFrame(stringResource(R.string.nav_approvals), session, onBack) {
        Loadable(load, onSignedOut) { home ->
            // One tab per company that has something waiting; with one company (or none) only "All" — no tab row.
            val companies = home.todoByCompany.filter { c -> c.items.any { it.count > 0 } }
            val showTabs = companies.size > 1
            val selected = tab?.takeIf { id -> showTabs && companies.any { it.companyId == id } }
            val items = (if (selected == null) home.todo else companies.first { it.companyId == selected }.items).filter { it.count > 0 }
            val total = items.sumOf { it.count }
            val sla = home.health?.approvalSlaDays ?: 2
            val ic = ceoIconSet // icons for the side on screen (lists below are not @Composable)
            // Desktop (DESKTOP-WEB-PLAN.md): the waiting lines on the left, "More work" in a column on the right.
            if (com.zamzamint.ims.ui.desktop.isDesktop()) {
                val moreTools = listOf(
                    OfficeTool(R.string.drafts_title, R.string.office_hint_drafts, ic.NoteAdd, Pastel.Sky, onDrafts),
                    OfficeTool(R.string.proposals_title, R.string.office_hint_proposals, ic.Lightbulb, Pastel.Lavender, onProposals),
                    OfficeTool(R.string.settlements_title, R.string.office_hint_settlements, ic.AccountBalance, Pastel.Lime, onSettlements),
                    OfficeTool(R.string.capital_title, R.string.office_hint_capital, ic.Savings, Pastel.Amber, onCapital),
                    OfficeTool(R.string.batches_title, R.string.office_hint_batches, ic.Layers, Pastel.Mint, onBatches),
                    OfficeTool(R.string.support_title, R.string.office_hint_support, ic.SupportAgent, Pastel.Sky, onSupport),
                    OfficeTool(R.string.project_updates_title, R.string.office_hint_updates, ic.PhotoCamera, Pastel.Peach, onUpdates),
                    OfficeTool(R.string.feed_title, R.string.office_hint_feed, ic.DynamicFeed, Pastel.Lavender, onFeed),
                    OfficeTool(R.string.invites_title, R.string.office_hint_invites, ic.PersonAdd, Pastel.Mint, onInvites),
                    OfficeTool(R.string.all_companies_title, R.string.office_hint_companies, ic.Apartment, Pastel.Neutral, onCompanies),
                )
                Row(Modifier.fillMaxSize().padding(horizontal = 16.dp), horizontalArrangement = Arrangement.spacedBy(20.dp)) {
                    LazyColumn(
                        Modifier.weight(1.45f).fillMaxHeight(),
                        contentPadding = PaddingValues(top = 4.dp, bottom = pageBottom()),
                        verticalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        if (showTabs) item {
                            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(vertical = 2.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                GlassChip(stringResource(R.string.filter_all), selected == null, { tab = null })
                                companies.forEach { c -> GlassChip(c.companyName, selected == c.companyId, { tab = c.companyId }) }
                            }
                        }
                        item {
                            Text(
                                if (total > 0) stringResource(R.string.approvals_waiting_line, total) else stringResource(R.string.approvals_all_clear),
                                fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis,
                                modifier = Modifier.padding(start = 4.dp, top = 6.dp, bottom = 2.dp),
                            )
                        }
                        if (items.isEmpty()) item { EmptyBento(stringResource(R.string.approvals_all_clear), "ill_approvals") }
                        items(items.sortedByDescending { waitingDays(it.oldestAt) ?: -1L }, key = { "${it.companyId ?: 0}-${it.key}" }) { item ->
                            ApprovalRow(item, sla) { open(item.key) }
                        }
                    }
                    LazyColumn(
                        Modifier.weight(1f).fillMaxHeight(),
                        contentPadding = PaddingValues(top = 4.dp, bottom = pageBottom()),
                        verticalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        item { SoftSection(stringResource(R.string.more_office_work)) }
                        items(moreTools) { t ->
                            SoftListRow(t.icon, t.tone, stringResource(t.title), subtitle = stringResource(t.hint), subtitleLines = 1, onClick = t.open)
                        }
                    }
                }
                return@Loadable
            }
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                if (showTabs) item {
                    Row(
                        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(vertical = 2.dp),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        GlassChip(stringResource(R.string.filter_all), selected == null, { tab = null })
                        companies.forEach { c -> GlassChip(c.companyName, selected == c.companyId, { tab = c.companyId }) }
                    }
                }
                // One clean "N waiting" line instead of the hero card and the small tile grid.
                item {
                    Row(Modifier.fillMaxWidth().padding(start = 4.dp, top = 6.dp, bottom = 2.dp), verticalAlignment = Alignment.CenterVertically) {
                        Text(
                            if (total > 0) stringResource(R.string.approvals_waiting_line, total) else stringResource(R.string.approvals_all_clear),
                            fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f),
                            maxLines = 1, overflow = TextOverflow.Ellipsis,
                        )
                    }
                }
                if (items.isEmpty()) item { EmptyBento(stringResource(R.string.approvals_all_clear), "ill_approvals") }
                // Oldest first, with how long it has waited; red past the approval target (CEO-017, approval_sla_days).
                items(items.sortedByDescending { waitingDays(it.oldestAt) ?: -1L }, key = { "${it.companyId ?: 0}-${it.key}" }) { item ->
                    ApprovalRow(item, sla) { open(item.key) }
                }
                item { SoftSection(stringResource(R.string.more_office_work)) }
                val more = listOf(
                    OfficeTool(R.string.drafts_title, R.string.office_hint_drafts, ic.NoteAdd, Pastel.Sky, onDrafts),
                    OfficeTool(R.string.proposals_title, R.string.office_hint_proposals, ic.Lightbulb, Pastel.Lavender, onProposals),
                    OfficeTool(R.string.settlements_title, R.string.office_hint_settlements, ic.AccountBalance, Pastel.Lime, onSettlements),
                    OfficeTool(R.string.capital_title, R.string.office_hint_capital, ic.Savings, Pastel.Amber, onCapital),
                    OfficeTool(R.string.batches_title, R.string.office_hint_batches, ic.Layers, Pastel.Mint, onBatches),
                    OfficeTool(R.string.support_title, R.string.office_hint_support, ic.SupportAgent, Pastel.Sky, onSupport),
                    OfficeTool(R.string.project_updates_title, R.string.office_hint_updates, ic.PhotoCamera, Pastel.Peach, onUpdates),
                    OfficeTool(R.string.feed_title, R.string.office_hint_feed, ic.DynamicFeed, Pastel.Lavender, onFeed),
                    OfficeTool(R.string.invites_title, R.string.office_hint_invites, ic.PersonAdd, Pastel.Mint, onInvites),
                    OfficeTool(R.string.all_companies_title, R.string.office_hint_companies, ic.Apartment, Pastel.Neutral, onCompanies),
                )
                // The office tools left the CEO home (owner 2026-12-10); every one of them stays reachable here.
                // One list (owner 2026-12-10: no tile grid here), each row with a one-line hint so ten rows do not look the same.
                items(more) { t ->
                    SoftListRow(t.icon, t.tone, stringResource(t.title), subtitle = stringResource(t.hint), subtitleLines = 1, onClick = t.open)
                }
            }
        }
    }
}

/** One office tool under "More work" on the Approvals tab. */
private class OfficeTool(val title: org.jetbrains.compose.resources.StringResource, val hint: org.jetbrains.compose.resources.StringResource, val icon: androidx.compose.ui.graphics.vector.ImageVector, val tone: Pastel, val open: () -> Unit)

/**
 * One waiting line of the Approvals list, sharper than a plain list row: bold label, how long it
 * waited, a strong count bubble, and a red edge + red bubble once it is past the approval target.
 */
@Composable
private fun ApprovalRow(item: TodoItem, slaDays: Int, onClick: () -> Unit) {
    val (icon, tone) = todoLook(item.key)
    val days = waitingDays(item.oldestAt)
    val overdue = item.tone == "danger" || (days ?: 0) > slaDays
    val waited = days?.let {
        when (it) {
            0L -> stringResource(R.string.waiting_today)
            1L -> stringResource(R.string.waiting_one_day)
            else -> stringResource(R.string.waiting_days, it.toInt())
        }
    }
    val edge = if (overdue) Modifier.border(1.5.dp, Ims.Red.copy(alpha = 0.55f), RoundedCornerShape(24.dp)) else Modifier
    BentoCard(Modifier.fillMaxWidth().then(edge), onClick = onClick, padding = PaddingValues(horizontal = 14.dp, vertical = 14.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(icon, if (overdue) Pastel.Rose else tone, 46.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(todoLabel(item), fontSize = 16.sp, fontWeight = FontWeight.Bold, color = Ims.Ink, lineHeight = 20.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                if (waited != null) {
                    Spacer(Modifier.height(3.dp))
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        if (overdue) {
                            Box(Modifier.size(7.dp).clip(CircleShape).background(Ims.Red))
                            Spacer(Modifier.width(6.dp))
                        }
                        Text(
                            if (overdue) waited + " · " + stringResource(R.string.waiting_overdue) else waited,
                            fontSize = 13.sp, fontWeight = if (overdue) FontWeight.Bold else FontWeight.Medium,
                            color = if (overdue) Ims.Red else Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis, lineHeight = 17.sp,
                        )
                    }
                }
            }
            Spacer(Modifier.width(10.dp))
            // Strong count bubble: lime when in time, solid red when overdue.
            Box(
                Modifier.size(width = 44.dp, height = 36.dp).clip(CircleShape).background(if (overdue) Ims.Red else Ims.Lime),
                contentAlignment = Alignment.Center,
            ) {
                Text(Money.digits(if (item.count > 99) "99+" else item.count.toString()), color = if (overdue) Color.White else Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 17.sp)
            }
            Spacer(Modifier.width(4.dp))
            Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
        }
    }
}

/**
 * The to-do line's words in the app's own language (CEO-011): the known keys come from the
 * app's strings, any other line keeps the server's text.
 */
@Composable
fun todoLabel(item: TodoItem): String = when (item.key) {
    "pending_money" -> stringResource(R.string.todo_pending_money)
    "kyc" -> stringResource(R.string.todo_kyc)
    "proposals" -> stringResource(R.string.todo_proposals)
    "payouts" -> stringResource(R.string.todo_payouts)
    "capital_returns" -> stringResource(R.string.todo_capital_returns)
    "bank_accounts" -> stringResource(R.string.todo_bank_accounts)
    "requests" -> stringResource(R.string.todo_requests)
    "support" -> stringResource(R.string.todo_support)
    else -> item.label
}

/** Icon and pastel for each Office-work line (the web's to-do keys). */
@Composable
private fun todoLook(key: String): Pair<ImageVector, Pastel> = when (key) {
    "pending_money" -> CeoIcons.Payments to Pastel.Lime
    "kyc" -> CeoIcons.VerifiedUser to Pastel.Mint
    "proposals" -> CeoIcons.Lightbulb to Pastel.Lavender
    "support" -> CeoIcons.SupportAgent to Pastel.Sky
    "requests" -> CeoIcons.Forum to Pastel.Peach
    "payouts" -> CeoIcons.AccountBalance to Pastel.Lime
    "capital_returns" -> CeoIcons.Savings to Pastel.Amber
    else -> CeoIcons.Checklist to Pastel.Neutral
}

/** O3 Investors, with search by name or phone. */
@Composable
fun InvestorsScreen(session: Session, load: suspend (String) -> List<InvestorRow>, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (InvestorRow) -> Unit) {
    var query by remember { mutableStateOf("") }
    var submitted by remember { mutableStateOf("") }
    PageFrame(stringResource(R.string.investors_title), session, onBack, art = "ill_investors_people") {
        OutlinedTextField(
            value = query,
            onValueChange = { query = it; if (it.isBlank() || it.length >= 2) submitted = it },
            placeholder = { Text(stringResource(R.string.search_hint)) },
            leadingIcon = { Icon(CeoIcons.Search, contentDescription = null) },
            singleLine = true,
            shape = RoundedCornerShape(22.dp),
            colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = Ims.Ink, unfocusedContainerColor = Ims.Surface, focusedContainerColor = Ims.Surface),
            modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp),
        )
        Loadable({ load(submitted) }, onSignedOut, reloadKey = submitted) { rows ->
            CardList(rows) { r ->
                RowCard(onClick = { onOpen(r) }) {
                    Title(r.name)
                    Muted(listOfNotNull(r.phone, r.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                    Spacer(Modifier.height(4.dp))
                    Amount(Money.full(r.lifetimeInvested, r.currency))
                    Pills { moneyStatusPill(r.status); kycPill(r.kycStatus) }
                }
            }
        }
    }
}

/** O4 One investor (view only in phase 1). */
@Composable
fun InvestorDetailScreen(session: Session, load: suspend () -> InvestorDetail, onSignedOut: () -> Unit, onBack: () -> Unit) {
    PageFrame(stringResource(R.string.investors_title), session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut) { d ->
            CardList(d.investments, header = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Text(d.name, fontSize = 24.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Muted(listOfNotNull(d.phone, d.email, d.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                            Pills { moneyStatusPill(d.status); kycPill(d.kycStatus) }
                            Line(stringResource(R.string.lifetime_invested), Money.full(d.lifetimeInvested, d.currency))
                            Line(stringResource(R.string.profit_received), Money.full(d.profitReceived, d.currency))
                        }
                    }
                    Section(stringResource(R.string.investments_title))
                }
            }) { inv ->
                RowCard {
                    Title(inv.project ?: "—")
                    Muted(inv.investedAt.orEmpty())
                    Amount(Money.full(inv.amount, d.currency))
                    Pills { moneyStatusPill(inv.status) }
                }
            }
        }
    }
}

/** O5 Projects: running first, then open, closed, settled. */
@Composable
fun ProjectsScreen(session: Session, load: suspend () -> List<ProjectRow>, onSignedOut: () -> Unit, onBack: () -> Unit, onAdd: (() -> Unit)? = null, initialStatus: String? = null, onOpen: (ProjectRow) -> Unit) {
    // Running / Open / Finished: tap a tile or a chip to see only those (owner 2026-12-10); tap again for all.
    var status by androidx.compose.runtime.saveable.rememberSaveable { mutableStateOf(initialStatus) }
    fun pick(s: String) { status = if (status == s) null else s }
    fun matches(p: ProjectRow) = when (status) {
        null -> true
        "finished" -> p.status == "closed" || p.status == "settled"
        else -> p.status == status
    }
    // A new project needs `investments.manage`, as on the web (InvestmentProjectResource::canCreate).
    val add = onAdd?.takeIf { session.user.hasPermission("investments.manage") }
    PageFrame(
        stringResource(R.string.projects_title), session, onBack, art = if (add == null) "ill_my_projects" else null,
        action = add?.let { { com.zamzamint.ims.ui.components.GlassIconButton(CeoIcons.Add, stringResource(R.string.project_add), it) } },
    ) {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows.filter(::matches), header = {
              Column {
                BentoSummary(
                    value = rows.size.toString(),
                    label = stringResource(R.string.projects_title),
                    icon = CeoIcons.Work,
                    action = add?.let { { com.zamzamint.ims.ui.components.WhitePillButton(stringResource(R.string.project_add), it, icon = CeoIcons.Add) } },
                    stats = listOf(
                        BentoStat(rows.count { it.status == "running" }.toString(), stringResource(R.string.proj_running), CeoIcons.PlayCircle, Pastel.Lime) { pick("running") },
                        BentoStat(rows.count { it.status == "open" }.toString(), stringResource(R.string.proj_open), CeoIcons.Savings, Pastel.Amber) { pick("open") },
                        BentoStat(rows.count { it.status == "closed" || it.status == "settled" }.toString(), stringResource(R.string.proj_finished), CeoIcons.TaskAlt, Pastel.Neutral) { pick("finished") },
                    ),
                )
                Spacer(Modifier.height(10.dp))
                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    com.zamzamint.ims.ui.components.SoftChip(stringResource(R.string.filter_all), status == null, onClick = { status = null })
                    com.zamzamint.ims.ui.components.SoftChip(stringResource(R.string.proj_running), status == "running", onClick = { pick("running") })
                    com.zamzamint.ims.ui.components.SoftChip(stringResource(R.string.proj_open), status == "open", onClick = { pick("open") })
                    com.zamzamint.ims.ui.components.SoftChip(stringResource(R.string.proj_finished), status == "finished", onClick = { pick("finished") })
                }
              }
            }) { p ->
                RowCard(onClick = { onOpen(p) }) {
                    Title(listOf(p.code, p.name).filter { it.isNotBlank() }.joinToString(" — "))
                    Muted(listOfNotNull(p.group ?: stringResource(R.string.project_no_group_short), dates(p.startDate, p.endDate).ifBlank { null }).joinToString(" · "))
                    Spacer(Modifier.height(4.dp))
                    Amount(Money.full(p.invested, p.currency) + (p.target?.let { " / " + Money.short(it, p.currency) } ?: ""))
                    Pills { projectPill(p.status) }
                }
            }
        }
    }
}

/** O6 One project and who has money in it. */
@Composable
fun ProjectDetailScreen(session: Session, load: suspend () -> ProjectDetail, onSignedOut: () -> Unit, onBack: () -> Unit) {
    PageFrame(stringResource(R.string.projects_title), session, onBack, art = "ill_my_projects") {
        Loadable(load, onSignedOut) { p ->
            CardList(p.investors, header = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Text(listOf(p.code, p.name).filter { it.isNotBlank() }.joinToString(" — "), fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Muted(listOfNotNull(p.company.takeIf { it.isNotBlank() }, p.group, dates(p.startDate, p.endDate).ifBlank { null }).joinToString(" · "))
                            Pills { projectPill(p.status) }
                            Line(stringResource(R.string.invested), Money.full(p.invested, p.currency))
                            p.target?.let { Line(stringResource(R.string.target), Money.full(it, p.currency)) }
                        }
                    }
                    Section(stringResource(R.string.investors_title))
                }
            }) { inv ->
                RowCard {
                    Title(inv.name)
                    Amount(Money.full(inv.amount, p.currency))
                    Pills { moneyStatusPill(inv.status) }
                }
            }
        }
    }
}

/** O8 Money to confirm: "Money received" or "Remove" (with a reason), by the web's own rules. */
@Composable
fun MoneyScreen(
    session: Session,
    load: suspend () -> List<MoneyRow>,
    confirm: suspend (MoneyRow) -> Unit,
    remove: suspend (MoneyRow, String) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var reload by remember { mutableIntStateOf(0) }
    var confirming by remember { mutableStateOf<MoneyRow?>(null) }
    var removing by remember { mutableStateOf<MoneyRow?>(null) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val doneText = stringResource(R.string.done_ok)

    fun act(block: suspend () -> Unit) {
        busy = true
        scope.launch {
            runCatching { block() }
                .onSuccess { confirming = null; removing = null; reload++; com.zamzamint.ims.ui.components.AppToast.show(doneText) }
                .onFailure { error = it }
            busy = false
        }
    }

    PageFrame(stringResource(R.string.money_title), session, onBack, art = "ill_investment_safe") {
        Loadable(load, onSignedOut, reloadKey = reload) { rows ->
            CardList(rows) { m ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Title(m.investor)
                        Muted(listOfNotNull(m.into, m.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                        Amount(Money.full(m.amount, m.currency), big = true)
                        val how = listOfNotNull(m.paidBy?.let { stringResource(R.string.paid_by, it) }, m.reference?.let { stringResource(R.string.reference, it) })
                        if (how.isNotEmpty()) Muted(how.joinToString(" · "))
                        Pills { kycPill(m.kycStatus) }
                        if (m.canConfirm) {
                            Row(Modifier.padding(top = 6.dp), horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.CenterVertically) {
                                InkButton(stringResource(R.string.money_received), onClick = { confirming = m }, enabled = !busy)
                                TextButton(onClick = { removing = m }, enabled = !busy) {
                                    Text(stringResource(R.string.remove), color = Ims.Red, style = MaterialTheme.typography.labelLarge)
                                }
                            }
                        } else {
                            Muted(stringResource(R.string.view_only))
                        }
                    }
                }
            }
        }
    }

    confirming?.let { m ->
        AlertDialog(
            onDismissRequest = { if (!busy) confirming = null },
            title = { Text(stringResource(R.string.money_received)) },
            text = { Text(stringResource(R.string.confirm_money_q, Money.full(m.amount, m.currency), m.investor)) },
            confirmButton = { TextButton(onClick = { act { confirm(m) } }, enabled = !busy) { Text(stringResource(R.string.confirm)) } },
            dismissButton = { TextButton(onClick = { confirming = null }, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }

    removing?.let { m ->
        var reason by remember(m) { mutableStateOf("") }
        val tooShort = reason.trim().length < 5
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Danger,
            onDismissRequest = { if (!busy) removing = null },
            title = { Text(stringResource(R.string.remove)) },
            text = {
                Column {
                    // Says plainly that this cannot be undone (CEO-017).
                    Text(stringResource(R.string.remove_money_warning), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(value = reason, onValueChange = { reason = it }, label = { Text(stringResource(R.string.remove_reason)) }, modifier = Modifier.fillMaxWidth())
                    if (reason.isNotEmpty() && tooShort) Text(stringResource(R.string.remove_reason_short), color = Ims.Red, style = MaterialTheme.typography.labelMedium)
                }
            },
            confirmButton = { TextButton(danger = true, onClick = { act { remove(m, reason) } }, enabled = !busy && !tooShort) { Text(stringResource(R.string.remove)) } },
            dismissButton = { TextButton(onClick = { removing = null }, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }

    error?.let { e ->
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
            onDismissRequest = { error = null },
            text = { Text(errorText(e)) },
            confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(R.string.back)) } },
            containerColor = Ims.Surface,
        )
    }
}

// ================================================================ Both sides

/**
 * C8 Notifications. All / New is a filter on this phone only. Every card opens the full message
 * and marks it read; one with a target also offers its page (CEO-008, CEO-030).
 */
@Composable
fun NotificationsScreen(
    session: Session,
    load: suspend () -> List<NotificationRow>,
    onSignedOut: () -> Unit,
    onBack: (() -> Unit)?,
    markRead: suspend (String) -> Unit = {},
    markAllRead: suspend () -> Unit = {},
    onUnreadChanged: (Int) -> Unit = {},
    onOpen: ((NotificationRow) -> Unit)? = null,
) {
    var onlyNew by remember { mutableStateOf(false) }
    PageFrame(stringResource(R.string.notifications_title), session, onBack) {
        Loadable(load, onSignedOut) { loaded ->
            val reads = rememberNotificationReads(loaded, markRead, markAllRead, onUnreadChanged)
            val all = reads.rows
            val unread = all.count { !it.read }
            val rows = if (onlyNew) all.filter { !it.read } else all
            LazyColumn(
                Modifier.fillMaxSize().desktopReading(900.dp),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                // Only two tabs, the count written in the tab itself (owner 2026-12-10); no cards above the list.
                item {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        GlassChip(Money.digits(stringResource(R.string.notif_tab_all, all.size)), !onlyNew, { onlyNew = false })
                        GlassChip(Money.digits(stringResource(R.string.notif_tab_new, unread)), onlyNew, { onlyNew = true })
                        if (unread > 0) GlassChip(stringResource(R.string.notif_mark_all_read), false, { reads.readAll() })
                    }
                }
                if (rows.isEmpty()) item { EmptyBento(stringResource(R.string.empty_list), "ill_notifications") }
                // Grouped by day (Today · Yesterday · Earlier), in the order the server sends them.
                var lastGroup: Int? = null
                rows.forEach { n ->
                    val group = notificationDayGroup(n)
                    if (group != null && group != lastGroup) {
                        lastGroup = group
                        item(key = "group-$group-${n.id}") {
                            SoftSection(stringResource(when (group) { 0 -> R.string.notif_group_today; 1 -> R.string.notif_group_yesterday; else -> R.string.notif_group_earlier }))
                        }
                    }
                    item(key = n.id) { NotificationCard(n, onOpen != null && n.target != null) { reads.open(n) } }
                }
            }
            reads.opened?.let { n ->
                NotificationDialog(n, onOpen?.takeIf { n.target != null }?.let { open -> { reads.close(); open(n) } }) { reads.close() }
            }
        }
    }
}

/** The phone's read state of a loaded notification list: taps and "Mark all read" show at once and are sent to the server. */
class NotificationReads internal constructor(
    val rows: List<NotificationRow>,
    val opened: NotificationRow?,
    val open: (NotificationRow) -> Unit,
    val close: () -> Unit,
    val readAll: () -> Unit,
)

@Composable
fun rememberNotificationReads(
    loaded: List<NotificationRow>,
    markRead: suspend (String) -> Unit,
    markAllRead: suspend () -> Unit,
    onUnreadChanged: (Int) -> Unit,
): NotificationReads {
    val scope = rememberCoroutineScope()
    var readNow by remember(loaded) { mutableStateOf(setOf<String>()) }
    var allRead by remember(loaded) { mutableStateOf(false) }
    var opened by remember(loaded) { mutableStateOf<NotificationRow?>(null) }
    val rows = loaded.map { if (!it.read && (allRead || it.id in readNow)) it.copy(read = true) else it }
    val unread = rows.count { !it.read }
    LaunchedEffect(unread) { onUnreadChanged(unread) }
    return NotificationReads(
        rows = rows,
        opened = opened,
        open = { n ->
            opened = n
            if (!n.read) {
                readNow = readNow + n.id
                // Optimistic: the dot goes at once. If the server did not take it, the dot comes back
                // quietly (no message: nothing else is lost).
                scope.launch { if (runCatching { markRead(n.id) }.isFailure) readNow = readNow - n.id }
            }
        },
        close = { opened = null },
        readAll = {
            allRead = true
            scope.launch { if (runCatching { markAllRead() }.isFailure) allRead = false }
        },
    )
}

/** The whole message of a notification, with a button to its page when it has one (CEO-030). */
@Composable
fun NotificationDialog(n: NotificationRow, onOpenPage: (() -> Unit)?, onDismiss: () -> Unit) {
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(n.title.ifBlank { stringResource(R.string.notifications_title) }) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState())) {
                if (n.body.isNotBlank()) Text(n.body, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                notificationTime(n)?.let { Text(it, fontSize = 12.sp, color = Ims.TextMuted, modifier = Modifier.padding(top = 8.dp)) }
            }
        },
        confirmButton = {
            if (onOpenPage != null) TextButton(onClick = onOpenPage) { Text(stringResource(R.string.notif_open_page), fontWeight = FontWeight.Bold) }
            else TextButton(onClick = onDismiss) { Text(stringResource(R.string.close)) }
        },
        dismissButton = if (onOpenPage != null) ({ TextButton(onClick = onDismiss) { Text(stringResource(R.string.close)) } }) else null,
        containerColor = Ims.Surface,
    )
}

/** When the notification came, on the phone's clock; null when the server's time cannot be read. */
private fun notificationInstant(n: NotificationRow): com.zamzamint.ims.platform.time.ZonedDateTime? {
    val raw = n.createdAt?.trim()?.takeIf { it.isNotEmpty() } ?: return null
    val zone = com.zamzamint.ims.platform.time.ZoneId.systemDefault()
    return runCatching { com.zamzamint.ims.platform.time.OffsetDateTime.parse(raw).atZoneSameInstant(zone) }.getOrNull()
        ?: runCatching { com.zamzamint.ims.platform.time.LocalDateTime.parse(raw.take(19).replace(' ', 'T')).atZone(zone) }.getOrNull()
}

/** 0 = today, 1 = yesterday, 2 = earlier; null when the time is unknown. */
internal fun notificationDayGroup(n: NotificationRow): Int? {
    val at = notificationInstant(n)?.toLocalDate() ?: return null
    val today = com.zamzamint.ims.platform.time.LocalDate.now()
    return when {
        !at.isBefore(today) -> 0
        at == today.minusDays(1) -> 1
        else -> 2
    }
}

/** "Just now" · "5 min ago" · "2 h ago" · "Yesterday, 09:30" · else the date, in the phone's digits. */
@Composable
internal fun notificationWhen(n: NotificationRow): String? {
    val at = notificationInstant(n) ?: return null
    val now = com.zamzamint.ims.platform.time.ZonedDateTime.now(at.zone)
    val minutes = com.zamzamint.ims.platform.time.Duration.between(at, now).toMinutes()
    val clock = at.toLocalTime().toString().take(5)
    return Money.digits(
        when {
            minutes < 0 -> at.toLocalDate().toString() + " " + clock
            minutes < 1 -> stringResource(R.string.notif_just_now)
            minutes < 60 -> stringResource(R.string.notif_minutes_ago, minutes.toInt())
            at.toLocalDate() == now.toLocalDate() -> stringResource(R.string.notif_hours_ago, (minutes / 60).toInt())
            at.toLocalDate() == now.toLocalDate().minusDays(1) -> stringResource(R.string.notif_yesterday_at, clock)
            else -> at.toLocalDate().toString() + " " + clock
        },
    )
}

/** "2026-12-13 09:30" in the phone's digits. */
fun notificationTime(n: NotificationRow): String? = n.createdAt?.let { Money.digits(it.take(16).replace('T', ' ')) }

private val notificationTones = listOf(Pastel.Lime, Pastel.Sky, Pastel.Lavender, Pastel.Peach, Pastel.Mint)

@Composable
private fun NotificationCard(n: NotificationRow, hasPage: Boolean, onClick: () -> Unit) {
    // A gentle colour per message, so the list does not read as one grey block.
    val tone = if (n.read) Pastel.Neutral else notificationTones[(n.id.hashCode()).mod(notificationTones.size)]
    BentoCard(Modifier.fillMaxWidth(), onClick = onClick, padding = PaddingValues(horizontal = 14.dp, vertical = 14.dp)) {
        Row(verticalAlignment = Alignment.Top) {
            PastelBadge(if (n.read) CeoIcons.Notifications else CeoIcons.NotificationsActive, tone, 46.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(n.title.ifBlank { n.body }, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
                // Two lines here; the whole message opens on a tap.
                if (n.title.isNotBlank() && n.body.isNotBlank()) {
                    Text(n.body, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis)
                }
                (notificationWhen(n) ?: notificationTime(n))?.let { Text(it, fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = Ims.TextMuted.copy(alpha = 0.85f), modifier = Modifier.padding(top = 4.dp)) }
            }
            if (!n.read) Box(Modifier.padding(start = 8.dp, top = 4.dp).size(10.dp).clip(CircleShape).background(Ims.Green))
            if (hasPage) Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.padding(start = 4.dp))
        }
    }
}

@Composable
private fun Badge(icon: ImageVector) = PastelBadge(icon, Pastel.Lime, 40.dp)

// ================================================================ Investor

/** I2 My projects. */
@Composable
fun MyProjectsScreen(session: Session, load: suspend () -> List<MyProject>, onSignedOut: () -> Unit, onBack: (() -> Unit)?, onOpen: (MyProject) -> Unit) {
    PageFrame(stringResource(R.string.tile_my_projects), session, onBack, art = "ill_my_projects") {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows) { p ->
                RowCard(onClick = { onOpen(p) }) {
                    Title(listOf(p.code, p.name).filter { it.isNotBlank() }.joinToString(" — "))
                    Muted(listOfNotNull(p.company.takeIf { it.isNotBlank() }, dates(p.startDate, p.endDate).ifBlank { null }).joinToString(" · "))
                    Pills { projectPill(p.status) }
                }
            }
        }
    }
}

/** I3 One of my projects: my money, my share, the steps and the updates. */
@Composable
fun MyProjectDetailScreen(session: Session, currency: String, load: suspend () -> MyProjectDetail, onSignedOut: () -> Unit, onBack: () -> Unit) {
    PageFrame(stringResource(R.string.tile_my_projects), session, onBack, art = "ill_my_projects") {
        Loadable(load, onSignedOut) { d ->
            CardList(d.updates, header = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Text(listOf(d.plan.code, d.plan.name).filter { it.isNotBlank() }.joinToString(" — "), fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Muted(dates(d.plan.startDate, d.plan.endDate))
                            Pills { projectPill(d.plan.status) }
                            d.plan.description?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink) }
                        }
                    }
                    d.figures?.let { f ->
                        SoftPanel(Modifier.fillMaxWidth()) {
                            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                                if (f.estimated) StatusPill(stringResource(R.string.estimated), PillTone.Amber)
                                Line(stringResource(R.string.my_capital), Money.full(f.myCapital, currency))
                                Line(stringResource(R.string.my_share), Money.full(f.myShare, currency))
                                Line(stringResource(R.string.revenue), Money.full(f.revenue, currency))
                                Line(stringResource(R.string.net_profit), Money.full(f.netProfit, currency))
                            }
                        }
                    }
                    if (d.milestones.isNotEmpty()) {
                        Section(stringResource(R.string.milestones_title))
                        SoftPanel(Modifier.fillMaxWidth()) {
                            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                d.milestones.forEach { m ->
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Text(if (m.done) "✓" else "○", color = if (m.done) Ims.LimeDeep else Ims.TextMuted, fontWeight = FontWeight.ExtraBold)
                                        Spacer(Modifier.width(10.dp))
                                        Text(m.title, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
                                        Muted((m.doneOn ?: m.dueOn).orEmpty())
                                    }
                                }
                            }
                        }
                    }
                    if (d.updates.isNotEmpty()) Section(stringResource(R.string.updates_title))
                }
            }) { u ->
                RowCard {
                    Title(u.title)
                    u.publishedAt?.let { Muted(it) }
                    u.body?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink) }
                }
            }
        }
    }
}

/** I4 Profit history (payouts). */
@Composable
fun PayoutsScreen(session: Session, load: suspend () -> List<PayoutRow>, onSignedOut: () -> Unit, onBack: () -> Unit) {
    PageFrame(stringResource(R.string.tile_profit_history), session, onBack, art = "ill_profit_coins") {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows) { p ->
                RowCard {
                    Title(p.project ?: "—")
                    Muted(listOfNotNull(p.paidAt, p.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                    Spacer(Modifier.height(4.dp))
                    Line(stringResource(R.string.payout_capital_returned), if (p.staysInvested) stringResource(R.string.payout_stays_invested) else Money.full(p.principalReturned, p.currency))
                    Line(stringResource(R.string.profit_share), Money.full(p.profitShare, p.currency))
                    Line(stringResource(R.string.total_payout), Money.full(p.totalPayout, p.currency))
                    p.paymentReference?.takeIf { it.isNotBlank() }?.let { Muted(stringResource(R.string.reference, it)) }
                    Pills {
                        if (p.paymentStatus == "paid") StatusPill(stringResource(R.string.payout_paid), PillTone.Lime)
                        else StatusPill(stringResource(R.string.payout_pending), PillTone.Amber)
                        when (p.election) {
                            "withdraw" -> StatusPill(stringResource(R.string.payout_choice_withdraw), PillTone.Neutral)
                            "reinvest" -> StatusPill(stringResource(R.string.payout_choice_reinvest), PillTone.Neutral)
                            "partial_reinvest" -> StatusPill(stringResource(R.string.payout_choice_partial), PillTone.Neutral)
                            "keep" -> StatusPill(stringResource(R.string.payout_choice_keep), PillTone.Neutral)
                            "partial_keep" -> StatusPill(stringResource(R.string.payout_choice_partial_keep), PillTone.Neutral)
                        }
                    }
                }
            }
        }
    }
}

/** I5 Statement: money in is plus, money out or lost is minus. */
@Composable
fun StatementScreen(session: Session, load: suspend () -> List<StatementLine>, onSignedOut: () -> Unit, onBack: () -> Unit) {
    PageFrame(stringResource(R.string.statement_title), session, onBack, art = "ill_statement") {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows) { l ->
                RowCard {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Title(l.label)
                            Muted(listOfNotNull(l.date, l.project).joinToString(" · "))
                        }
                        val negative = l.amount.trim().startsWith("-")
                        Text(
                            (if (negative) "" else "+") + Money.full(l.amount, l.currency),
                            fontSize = 17.sp, fontWeight = FontWeight.ExtraBold,
                            color = if (negative) Ims.Red else Ims.LimeDeep,
                        )
                    }
                }
            }
        }
    }
}

/** The paper-type chips ("All" + each kind) when there is more than one kind. */
@Composable
private fun DocumentKindChips(all: List<DocumentRow>, kind: String?, onPick: (String?) -> Unit) {
    val kinds = all.map { it.label }.distinct().sorted()
    if (kinds.size > 1) {
        Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            SoftChip(stringResource(R.string.filter_all), kind == null, onClick = { onPick(null) })
            kinds.forEach { k -> SoftChip(k, kind == k, onClick = { onPick(k) }) }
        }
    }
}

/** I6 Documents: tap to download into the app's private cache and open. */
@Composable
fun DocumentsScreen(session: Session, load: suspend () -> List<DocumentRow>, download: suspend (DocumentRow) -> com.zamzamint.ims.data.DocFile, onSignedOut: () -> Unit, onBack: () -> Unit, searchable: Boolean = false) {
    val open = rememberDocumentOpener(download)
    // The office's list can be long: search by person, project or paper, and pick a paper type (CEO-023).
    var query by rememberSaveable { mutableStateOf("") }
    var kind by rememberSaveable { mutableStateOf<String?>(null) }
    // Whose papers (owner 2026-12-13): each investor's papers together, then projects, then the company's own.
    var owner by rememberSaveable { mutableStateOf("investor") }
    PageFrame(stringResource(R.string.tile_documents), session, onBack, art = "ill_documents") {
        Loadable(load, onSignedOut) { all ->
            val rows = all.filter { d ->
                (kind == null || d.label == kind) &&
                    (query.isBlank() || d.label.contains(query, true) || d.about.contains(query, true) || d.company.contains(query, true))
            }
            val grouped = searchable && all.any { it.ownerType != null }
            if (!grouped) {
                CardList(rows, header = {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        BentoSummary(value = rows.size.toString(), label = stringResource(R.string.tile_documents), icon = CeoIcons.Description)
                        if (searchable) {
                            SoftSearchField(query, { query = it }, stringResource(R.string.documents_search))
                            DocumentKindChips(all, kind) { kind = it }
                        }
                    }
                }) { d -> DocumentLine(d, open) }
                return@Loadable
            }
            val byType = rows.groupBy { it.ownerType ?: "company" }
            val tabs = listOf("investor" to R.string.docs_tab_investors, "project" to R.string.docs_tab_projects, "company" to R.string.docs_tab_company)
                .filter { (t, _) -> all.any { (it.ownerType ?: "company") == t } }
            val tab = if (tabs.any { it.first == owner }) owner else tabs.firstOrNull()?.first ?: "investor"
            val shown = byType[tab].orEmpty()
            // One card per investor / project, most papers first; the company's own papers one by one.
            val groups = if (tab == "company") emptyList() else shown.groupBy { "${it.companyId}-${it.ownerId ?: it.about}" }.values.sortedWith(compareByDescending<List<DocumentRow>> { it.size }.thenBy { it.first().about })
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        BentoSummary(
                            value = rows.size.toString(), label = stringResource(R.string.tile_documents), icon = CeoIcons.Description, statsInside = true,
                            stats = listOf(
                                BentoStat(rows.filter { it.ownerType == "investor" }.distinctBy { "${it.companyId}-${it.ownerId ?: it.about}" }.size.toString(), stringResource(R.string.tile_investors), CeoIcons.Groups, Pastel.Lavender),
                                BentoStat(rows.count { it.ownerType == "project" }.toString(), stringResource(R.string.projects_title), CeoIcons.Work, Pastel.Sky),
                            ),
                        )
                        SoftSearchField(query, { query = it }, stringResource(R.string.documents_search))
                        if (tabs.size > 1) {
                            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                tabs.forEach { (t, label) -> SoftChip(stringResource(label, byType[t].orEmpty().size), tab == t, onClick = { owner = t }) }
                            }
                        }
                        DocumentKindChips(all, kind) { kind = it }
                    }
                }
                if (shown.isEmpty()) item { Empty("ill_documents") }
                if (tab == "company") items(shown, key = { "d-${it.companyId}-${it.id}" }) { d -> PaperCard(d, open) }
                else items(groups, key = { g -> "g-${g.first().companyId}-${g.first().ownerId ?: g.first().about}" }) { g -> PaperOwnerCard(g.first().about, g, open) }
            }
        }
    }
    open.ErrorDialog()
}
