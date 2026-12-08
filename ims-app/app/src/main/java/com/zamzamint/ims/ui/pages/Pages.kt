package com.zamzamint.ims.ui.pages

import android.content.ActivityNotFoundException
import android.content.Intent
import android.webkit.MimeTypeMap
import android.widget.Toast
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
import androidx.compose.foundation.layout.height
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
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.Search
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
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.FileProvider
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppException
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
import com.zamzamint.ims.ui.components.ImsBackground
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.SoftCard
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.illustrationId
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import java.io.File

/*
 * The list and detail pages of phase 1 (docs/mobile-app/ARCHITECTURE.md O3–O8,
 * I2–I6, C8). One look for all of them: a back arrow and a big title, then
 * soft white cards. Every figure is the ERP's; the app only shows it.
 */

// ---------------------------------------------------------------- frame

@Composable
fun PageFrame(title: String, session: Session, onBack: (() -> Unit)?, art: String? = null, content: @Composable () -> Unit) {
    val artId = illustrationId(art)
    ImsBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            // Same header as the home screens: a round white back button, a big black
            // title, and the page's 3D illustration on the right (final-ceo-home-lime.webp).
            Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 12.dp, top = 10.dp, bottom = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                // A tab of the bottom bar has no back arrow (onBack = null).
                if (onBack != null) {
                    Box(
                        Modifier
                            .size(46.dp)
                            .shadow(8.dp, CircleShape, ambientColor = Ims.Shadow, spotColor = Ims.Shadow)
                            .clip(CircleShape)
                            .background(Ims.Surface)
                            .border(1.dp, Ims.Outline, CircleShape)
                            .pressable(onBack),
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(Icons.AutoMirrored.Rounded.ArrowBack, contentDescription = stringResource(R.string.back), tint = Ims.Ink)
                    }
                    Spacer(Modifier.width(14.dp))
                } else {
                    Box(Modifier.size(width = 6.dp, height = 46.dp).clip(CircleShape).background(Ims.Lime))
                    Spacer(Modifier.width(12.dp))
                }
                Text(
                    title, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, fontWeight = FontWeight.ExtraBold,
                    maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
                )
                if (artId != 0) Image(painterResource(artId), contentDescription = null, modifier = Modifier.size(64.dp))
            }
            if (session.sample) Box(Modifier.padding(start = 20.dp, bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            content()
        }
    }
}

@Composable
internal fun <T> CardList(rows: List<T>, header: (@Composable () -> Unit)? = null, emptyArt: String = "ill_empty_box", row: @Composable (T) -> Unit) {
    LazyColumn(
        Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 32.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        if (header != null) item { header() }
        if (rows.isEmpty()) {
            item { Empty(emptyArt) }
        } else {
            items(rows) { row(it) }
        }
    }
}

/** "Nothing here yet", with the empty-state illustration once its file is in the app. */
@Composable
internal fun Empty(art: String) {
    val id = illustrationId(art)
    Column(Modifier.fillMaxWidth().padding(vertical = 48.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        if (id != 0) {
            Image(painterResource(id), contentDescription = null, modifier = Modifier.size(140.dp))
            Spacer(Modifier.height(8.dp))
        }
        Text(stringResource(R.string.empty_list), style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
    }
}

@Composable
internal fun RowCard(onClick: (() -> Unit)? = null, content: @Composable () -> Unit) {
    SoftCard(Modifier.fillMaxWidth().let { if (onClick != null) it.pressable(onClick) else it }) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) { content() }
            if (onClick != null) {
                Spacer(Modifier.width(8.dp))
                Box(Modifier.size(34.dp).clip(CircleShape).background(Ims.Lime), contentAlignment = Alignment.Center) {
                    Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Ims.Ink)
                }
            }
        }
    }
}

@Composable
internal fun Title(text: String) = Text(text, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)

@Composable
internal fun Muted(text: String) = Text(text, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis)

@Composable
internal fun Amount(text: String, big: Boolean = false) =
    Text(text, fontSize = if (big) 28.sp else 18.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)

@Composable
internal fun Line(label: String, value: String) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted, modifier = Modifier.weight(1f))
        Text(value, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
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

private fun dates(start: String?, end: String?) = listOfNotNull(start, end).joinToString(" – ")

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
    load: suspend () -> List<TodoItem>,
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
    val context = LocalContext.current
    val webOnly = stringResource(R.string.web_for_now)
    PageFrame(stringResource(R.string.office_work_title), session, onBack, art = "ill_approvals") {
        Loadable(load, onSignedOut) { items ->
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 32.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                if (items.isEmpty()) item { Empty("ill_approvals") }
                items(items) { item ->
                    RowCard(onClick = {
                        when (item.key) {
                            "pending_money" -> onMoney()
                            "kyc" -> onKyc()
                            "requests" -> onRequests()
                            "proposals" -> onProposals()
                            "support" -> onSupport()
                            "payouts" -> onSettlements()
                            "capital_returns" -> onCapital()
                            else -> Toast.makeText(context, webOnly, Toast.LENGTH_LONG).show()
                        }
                    }) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(item.label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
                            StatusPill(item.count.toString(), if (item.tone == "danger") PillTone.Red else PillTone.Lime, big = true)
                        }
                    }
                }
                item { Section(stringResource(R.string.more_office_work)) }
                val more = listOf(
                    R.string.drafts_title to onDrafts,
                    R.string.proposals_title to onProposals,
                    R.string.settlements_title to onSettlements,
                    R.string.capital_title to onCapital,
                    R.string.batches_title to onBatches,
                    R.string.support_title to onSupport,
                    R.string.project_updates_title to onUpdates,
                    R.string.feed_title to onFeed,
                    R.string.invites_title to onInvites,
                    R.string.all_companies_title to onCompanies,
                )
                items(more) { (title, open) ->
                    RowCard(onClick = open) {
                        Text(stringResource(title), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                    }
                }
            }
        }
    }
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
            leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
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
                    SoftCard(Modifier.fillMaxWidth()) {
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
fun ProjectsScreen(session: Session, load: suspend () -> List<ProjectRow>, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (ProjectRow) -> Unit) {
    PageFrame(stringResource(R.string.projects_title), session, onBack, art = "ill_my_projects") {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows) { p ->
                RowCard(onClick = { onOpen(p) }) {
                    Title(listOf(p.code, p.name).filter { it.isNotBlank() }.joinToString(" — "))
                    Muted(listOfNotNull(p.group, dates(p.startDate, p.endDate).ifBlank { null }).joinToString(" · "))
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
                    SoftCard(Modifier.fillMaxWidth()) {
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
    val context = LocalContext.current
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
                .onSuccess { confirming = null; removing = null; reload++; Toast.makeText(context, doneText, Toast.LENGTH_SHORT).show() }
                .onFailure { error = it }
            busy = false
        }
    }

    PageFrame(stringResource(R.string.money_title), session, onBack, art = "ill_investment_safe") {
        Loadable(load, onSignedOut, reloadKey = reload) { rows ->
            CardList(rows) { m ->
                SoftCard(Modifier.fillMaxWidth()) {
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
            confirmButton = { TextButton(onClick = { act { confirm(m) } }, enabled = !busy) { Text(stringResource(R.string.confirm), color = Ims.Ink) } },
            dismissButton = { TextButton(onClick = { confirming = null }, enabled = !busy) { Text(stringResource(R.string.cancel), color = Ims.TextMuted) } },
            containerColor = Ims.Surface,
        )
    }

    removing?.let { m ->
        var reason by remember(m) { mutableStateOf("") }
        val tooShort = reason.trim().length < 5
        AlertDialog(
            onDismissRequest = { if (!busy) removing = null },
            title = { Text(stringResource(R.string.remove)) },
            text = {
                Column {
                    OutlinedTextField(value = reason, onValueChange = { reason = it }, label = { Text(stringResource(R.string.remove_reason)) }, modifier = Modifier.fillMaxWidth())
                    if (reason.isNotEmpty() && tooShort) Text(stringResource(R.string.remove_reason_short), color = Ims.Red, style = MaterialTheme.typography.labelMedium)
                }
            },
            confirmButton = { TextButton(onClick = { act { remove(m, reason) } }, enabled = !busy && !tooShort) { Text(stringResource(R.string.remove), color = Ims.Red) } },
            dismissButton = { TextButton(onClick = { removing = null }, enabled = !busy) { Text(stringResource(R.string.cancel), color = Ims.TextMuted) } },
            containerColor = Ims.Surface,
        )
    }

    error?.let { e ->
        AlertDialog(
            onDismissRequest = { error = null },
            text = { Text(errorText(e)) },
            confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(R.string.back), color = Ims.Ink) } },
            containerColor = Ims.Surface,
        )
    }
}

// ================================================================ Both sides

/** C8 Notifications (list only; push comes in phase 2). */
@Composable
fun NotificationsScreen(session: Session, load: suspend () -> List<NotificationRow>, onSignedOut: () -> Unit, onBack: (() -> Unit)?) {
    PageFrame(stringResource(R.string.notifications_title), session, onBack, art = "ill_notifications") {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows, emptyArt = "ill_notifications") { n ->
                RowCard {
                    Row(verticalAlignment = Alignment.Top) {
                        Badge(Icons.Rounded.Notifications)
                        Spacer(Modifier.width(10.dp))
                        Column(Modifier.weight(1f)) {
                            Title(n.title.ifBlank { n.body })
                            if (n.title.isNotBlank() && n.body.isNotBlank()) Muted(n.body)
                            n.createdAt?.let { Muted(it.take(10)) }
                        }
                        if (!n.read) StatusPill(stringResource(R.string.unread), PillTone.Lime)
                    }
                }
            }
        }
    }
}

@Composable
private fun Badge(icon: ImageVector) {
    Box(Modifier.size(36.dp).clip(CircleShape).background(Ims.LimeSoft), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(19.dp))
    }
}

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
                    SoftCard(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Text(listOf(d.plan.code, d.plan.name).filter { it.isNotBlank() }.joinToString(" — "), fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Muted(dates(d.plan.startDate, d.plan.endDate))
                            Pills { projectPill(d.plan.status) }
                            d.plan.description?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink) }
                        }
                    }
                    d.figures?.let { f ->
                        SoftCard(Modifier.fillMaxWidth()) {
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
                        SoftCard(Modifier.fillMaxWidth()) {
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
                    Line(stringResource(R.string.profit_share), Money.full(p.profitShare, p.currency))
                    Line(stringResource(R.string.total_payout), Money.full(p.totalPayout, p.currency))
                    Pills {
                        if (p.paymentStatus == "paid") StatusPill(stringResource(R.string.payout_paid), PillTone.Lime)
                        else StatusPill(stringResource(R.string.payout_pending), PillTone.Amber)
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

/** I6 Documents: tap to download into the app's private cache and open. */
@Composable
fun DocumentsScreen(session: Session, load: suspend () -> List<DocumentRow>, download: suspend (DocumentRow) -> File, onSignedOut: () -> Unit, onBack: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var opening by remember { mutableStateOf<Long?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val noApp = stringResource(R.string.no_app_to_open)

    PageFrame(stringResource(R.string.tile_documents), session, onBack, art = "ill_documents") {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows) { d ->
                RowCard(onClick = {
                    if (opening == null) {
                        opening = d.id
                        scope.launch {
                            runCatching { download(d) }
                                .onSuccess { file ->
                                    val uri = FileProvider.getUriForFile(context, context.packageName + ".files", file)
                                    val type = MimeTypeMap.getSingleton().getMimeTypeFromExtension(file.extension.lowercase()) ?: "application/octet-stream"
                                    val intent = Intent(Intent.ACTION_VIEW).setDataAndType(uri, type).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                                    try { context.startActivity(intent) } catch (_: ActivityNotFoundException) { Toast.makeText(context, noApp, Toast.LENGTH_LONG).show() }
                                }
                                .onFailure { error = it }
                            opening = null
                        }
                    }
                }) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Badge(Icons.Rounded.Description)
                        Spacer(Modifier.width(10.dp))
                        Column(Modifier.weight(1f)) {
                            Title(d.label)
                            Muted(listOfNotNull(d.about.takeIf { it.isNotBlank() }, d.createdAt).joinToString(" · "))
                        }
                        StatusPill(stringResource(if (opening == d.id) R.string.opening_document else R.string.download), PillTone.Lime)
                    }
                }
            }
        }
    }

    error?.let { e ->
        AlertDialog(
            onDismissRequest = { error = null },
            text = { Text(if (e is AppException) errorText(e) else errorText(e)) },
            confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(R.string.back), color = Ims.Ink) } },
            containerColor = Ims.Surface,
        )
    }
}
