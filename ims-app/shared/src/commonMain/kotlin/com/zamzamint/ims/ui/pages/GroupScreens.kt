package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ceoSized
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import com.zamzamint.ims.ui.desktop.handCursor
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.wrapContentHeight
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.GroupDetail
import com.zamzamint.ims.data.GroupProjectLine
import com.zamzamint.ims.data.GroupRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.platform.BigDecimal
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.time.YearMonth
import com.zamzamint.ims.platform.time.ChronoUnit
import com.zamzamint.ims.platform.DecimalZero
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * O22 Investor groups (owner, 2026-12-08): Groups (list or timeline, pinned on top) →
 * one group (summary, projects, members, the office note) → one project (3D money ring).
 * Read only; every figure is the ERP's. Pins are kept on this phone, per person.
 */

// ================================================================ pins

/** The groups this person pinned on this phone (not shared with anyone). */
internal class GroupPins(userId: Long) {
    private val file = "ims_group_pins"
    private val key = "pins_$userId"

    fun all(): Set<String> = Prefs.getStrings(file, key)

    fun toggle(id: String): Set<String> {
        val now = all().toMutableSet().apply { if (!add(id)) remove(id) }
        Prefs.putStrings(file, key, now)
        return now
    }
}

private fun pinKey(companyId: Long, id: Long) = "$companyId-$id"

// ================================================================ helpers

private fun amount(value: String?): BigDecimal = value?.toBigDecimalOrNull() ?: DecimalZero

/** Days from today to [end] (0 once it has passed); null without a date. */
internal fun daysLeft(end: String?): Long? = end?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() }
    ?.let { maxOf(0L, ChronoUnit.DAYS.between(LocalDate.now(), it)) }

@Composable
internal fun groupPill(status: String) = when (status) {
    "running" -> StatusPill(stringResource(R.string.group_running), PillTone.Lime)
    "open" -> StatusPill(stringResource(R.string.group_open), PillTone.Amber)
    else -> StatusPill(stringResource(R.string.group_closed), PillTone.Neutral)
}

private fun projectTone(status: String): Color = when (status) {
    "running" -> Ims.Lime
    "open" -> Pastel.Amber.bg
    else -> Color(0xFFE3E8DA)
}

/** Investor money (lime) beside the company's top-up (peach), as one soft bar. */
@Composable
private fun SplitBar(investors: BigDecimal, company: BigDecimal, modifier: Modifier = Modifier) {
    val total = investors + company
    Row(modifier.fillMaxWidth().height(8.dp).clip(CircleShape).background(Pastel.Neutral.bg)) {
        if (total.signum() > 0) {
            val share = investors.toFloat() / total.toFloat()
            if (share > 0f) Box(Modifier.weight(share.coerceAtLeast(0.001f)).fillMaxHeight().background(Ims.Lime))
            if (share < 1f) Box(Modifier.weight((1f - share).coerceAtLeast(0.001f)).fillMaxHeight().background(RingPeach))
        }
    }
}

private val RingPeach = Color(0xFFFFB46E)

// ================================================================ O22 Groups

/** O22 Groups: pinned on top; a list of cards or a timeline of every group's projects. */
@Composable
fun GroupsScreen(session: Session, load: suspend () -> List<GroupRow>, onSignedOut: () -> Unit, onBack: () -> Unit, initialStatus: String? = null, onOpen: (GroupRow) -> Unit) {
    val pins = remember(session.user.id) { GroupPins(session.user.id) }
    var pinned by remember { mutableStateOf(pins.all()) }
    var timeline by rememberSaveable { mutableStateOf(false) }
    // Tapping Running / Open / Closed shows only those groups (owner 2026-12-10); tap again for all.
    var status by rememberSaveable { mutableStateOf(initialStatus) }
    fun pick(s: String) { status = if (status == s) null else s }

    PageFrame(stringResource(R.string.groups_title), session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut) { all ->
            val everyGroup = all.sortedByDescending { pinKey(it.companyId, it.id) in pinned }
            val rows = everyGroup.filter { status == null || it.status == status }
            val currency = rows.firstOrNull()?.currency ?: "BDT"
            val summary: @Composable () -> Unit = {
                BentoSummary(
                    value = Money.short(everyGroup.filter { it.status != "closed" }.fold(DecimalZero) { a, g -> a + amount(g.activeDeposits) }.toPlainString(), currency),
                    label = stringResource(R.string.groups_money_label),
                    icon = CeoIcons.Groups,
                    stats = listOf(
                        BentoStat(everyGroup.count { it.status == "running" }.toString(), stringResource(R.string.group_running), CeoIcons.PlayCircle, Pastel.Lime) { pick("running") },
                        BentoStat(everyGroup.count { it.status == "open" }.toString(), stringResource(R.string.group_open), CeoIcons.Savings, Pastel.Amber) { pick("open") },
                        BentoStat(everyGroup.count { it.status == "closed" }.toString(), stringResource(R.string.group_closed), CeoIcons.Lock, Pastel.Neutral) { pick("closed") },
                    ),
                )
            }
            val chips: @Composable () -> Unit = {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    SoftChip(stringResource(R.string.groups_view_list), !timeline, onClick = { timeline = false })
                    SoftChip(stringResource(R.string.groups_view_timeline), timeline, onClick = { timeline = true })
                }
                Spacer(Modifier.height(8.dp))
                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    SoftChip(stringResource(R.string.filter_all), status == null, onClick = { status = null })
                    SoftChip(stringResource(R.string.group_running), status == "running", onClick = { pick("running") })
                    SoftChip(stringResource(R.string.group_open), status == "open", onClick = { pick("open") })
                    SoftChip(stringResource(R.string.group_closed), status == "closed", onClick = { pick("closed") })
                }
            }
            // Desktop (DESKTOP-WEB-PLAN.md): the group cards in columns; the summary, chips and timeline span the row.
            val columns = com.zamzamint.ims.ui.desktop.desktopColumns()
            if (columns > 1) {
                androidx.compose.foundation.lazy.grid.LazyVerticalGrid(
                    androidx.compose.foundation.lazy.grid.GridCells.Fixed(columns),
                    Modifier.fillMaxSize(),
                    contentPadding = androidx.compose.foundation.layout.PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = pageBottom()),
                    verticalArrangement = Arrangement.spacedBy(14.dp),
                    horizontalArrangement = Arrangement.spacedBy(14.dp),
                ) {
                    val full: (androidx.compose.foundation.lazy.grid.LazyGridItemSpanScope) -> androidx.compose.foundation.lazy.grid.GridItemSpan = { androidx.compose.foundation.lazy.grid.GridItemSpan(it.maxLineSpan) }
                    item(span = full) { summary() }
                    item(span = full) { Column { chips() } }
                    if (rows.isEmpty()) item(span = full) { SoftEmpty("ill_investors_people") }
                    if (timeline && rows.isNotEmpty()) {
                        item(span = full) { GroupTimeline(rows, onOpen) }
                    } else {
                        items(rows.size, key = { pinKey(rows[it].companyId, rows[it].id) }) { i ->
                            val g = rows[i]
                            Box(Modifier.handCursor()) { GroupCard(g, pinKey(g.companyId, g.id) in pinned, onPin = { pinned = pins.toggle(pinKey(g.companyId, g.id)) }, onOpen = { onOpen(g) }) }
                        }
                    }
                }
                return@Loadable
            }
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = androidx.compose.foundation.layout.PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item { summary() }
                item { chips() }
                if (rows.isEmpty()) item { SoftEmpty("ill_investors_people") }
                if (timeline && rows.isNotEmpty()) {
                    item { GroupTimeline(rows, onOpen) }
                } else {
                    items(rows, key = { pinKey(it.companyId, it.id) }) { g ->
                        GroupCard(g, pinKey(g.companyId, g.id) in pinned, onPin = { pinned = pins.toggle(pinKey(g.companyId, g.id)) }, onOpen = { onOpen(g) })
                    }
                }
            }
        }
    }
}

@Composable
private fun GroupCard(g: GroupRow, pinned: Boolean, onPin: () -> Unit, onOpen: () -> Unit) {
    val current = g.currentProject
    BentoCard(Modifier.fillMaxWidth(), onClick = onOpen) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(
                    listOf(g.code, g.name).filter { it.isNotBlank() }.distinct().joinToString(" — "),
                    style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 2, overflow = TextOverflow.Ellipsis,
                )
                if (g.company.isNotBlank()) Muted(g.company, maxLines = 1)
            }
            Box(
                Modifier.size(38.dp).clip(CircleShape).background(if (pinned) Pastel.Lime.bg else Pastel.Neutral.bg).pressable(onPin),
                contentAlignment = Alignment.Center,
            ) {
                Icon(
                    if (pinned) CeoIcons.PushPin else CeoIcons.PushPin, stringResource(if (pinned) R.string.group_unpin else R.string.group_pin),
                    tint = if (pinned) Pastel.Lime.fg else Ims.TextMuted.copy(alpha = 0.55f), modifier = Modifier.size(19.dp),
                )
            }
        }
        Spacer(Modifier.height(8.dp))
        Text(Money.full(g.activeDeposits, g.currency), fontSize = 20.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1)
        val facts = buildList {
            current?.sequence?.let { add(stringResource(R.string.group_project_now, it)) }
            daysLeft(current?.endDate)?.let { add(stringResource(R.string.days_left, it.toInt())) }
            add(stringResource(R.string.group_members_count, g.activeMembers))
        }
        Muted(facts.joinToString(" · "))
        if (current != null) {
            Spacer(Modifier.height(8.dp))
            SplitBar(amount(current.invested), amount(current.companyContribution))
        }
        Row(Modifier.padding(top = 8.dp), horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
            groupPill(g.status)
            if (g.pendingMembers > 0) StatusPill(stringResource(R.string.group_waiting_money, g.pendingMembers), PillTone.Amber)
        }
    }
}

/** Every group side by side: one row per group, its projects as bars on the months. */
@Composable
private fun GroupTimeline(rows: List<GroupRow>, onOpen: (GroupRow) -> Unit) {
    val dated = rows.flatMap { it.timeline }.mapNotNull { p -> p.startDate?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() } }
    val today = YearMonth.now()
    // Six months, ending two months ahead of today, so "now" sits on the right side.
    val last = today.plusMonths(2)
    val first = last.minusMonths(5)
    val months = (0..5).map { first.plusMonths(it.toLong()) }
    val labelWidth = 64.dp

    BentoCard(Modifier.fillMaxWidth(), padding = androidx.compose.foundation.layout.PaddingValues(12.dp)) {
        Row {
            Spacer(Modifier.width(labelWidth))
            months.forEach { m ->
                Text(
                    m.month.getDisplayName(com.zamzamint.ims.platform.time.TextStyle.SHORT, com.zamzamint.ims.platform.time.Locale.getDefault()),
                    style = MaterialTheme.typography.labelSmall, color = if (m == today) Ims.Ink else Ims.TextMuted,
                    fontWeight = if (m == today) FontWeight.Bold else FontWeight.Normal, textAlign = TextAlign.Center, modifier = Modifier.weight(1f), maxLines = 1,
                )
            }
        }
        Spacer(Modifier.height(8.dp))
        val start = first.atDay(1)
        val end = last.atEndOfMonth()
        val span = ChronoUnit.DAYS.between(start, end).toFloat() + 1f
        rows.forEach { g ->
            Row(Modifier.fillMaxWidth().padding(vertical = 4.dp).pressable { onOpen(g) }, verticalAlignment = Alignment.CenterVertically) {
                Text(g.code.ifBlank { g.name }, style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.width(labelWidth))
                Box(Modifier.weight(1f).height(26.dp).clip(RoundedCornerShape(8.dp)).background(Pastel.Neutral.bg.copy(alpha = 0.5f))) {
                    androidx.compose.foundation.layout.BoxWithConstraints(Modifier.fillMaxSize()) {
                        val w = maxWidth
                        // A row with nothing in these six months says why, instead of an empty grey bar (CEO-024).
                        val inWindow = g.timeline.any { p ->
                            val ps = p.startDate?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() } ?: return@any false
                            val pe = p.endDate?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() } ?: ps.plusMonths(g.cycleMonths.toLong()).minusDays(1)
                            !(pe.isBefore(start) || ps.isAfter(end))
                        }
                        if (!inWindow) {
                            val lastEnd = g.timeline.mapNotNull { it.endDate?.take(10) }.maxOrNull()
                            Text(
                                if (lastEnd == null) stringResource(R.string.timeline_no_project) else stringResource(R.string.timeline_last_ended, lastEnd),
                                style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                                modifier = Modifier.align(Alignment.CenterStart).padding(horizontal = 8.dp),
                            )
                        }
                        g.timeline.forEach { p ->
                            val s = p.startDate?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() } ?: return@forEach
                            val e = p.endDate?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() } ?: s.plusMonths(g.cycleMonths.toLong()).minusDays(1)
                            if (e.isBefore(start) || s.isAfter(end)) return@forEach
                            val from = ChronoUnit.DAYS.between(start, maxOf(s, start)).toFloat() / span
                            val to = (ChronoUnit.DAYS.between(start, minOf(e, end)).toFloat() + 1f) / span
                            Box(
                                Modifier.padding(start = w * from).width((w * (to - from) - 2.dp).coerceAtLeast(6.dp)).fillMaxHeight()
                                    .clip(RoundedCornerShape(7.dp)).background(projectTone(p.status)),
                                contentAlignment = Alignment.Center,
                            ) {
                                Text("P${p.sequence ?: ""}", fontSize = 10.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1)
                            }
                        }
                    }
                }
            }
        }
        if (dated.isEmpty()) Muted(stringResource(R.string.groups_timeline_empty))
        Spacer(Modifier.height(8.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
            LegendDot(Ims.Lime, stringResource(R.string.proj_running))
            LegendDot(Pastel.Amber.bg, stringResource(R.string.proj_open))
            LegendDot(Color(0xFFE3E8DA), stringResource(R.string.proj_finished))
        }
    }
}

@Composable
private fun LegendDot(color: Color, label: String) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(10.dp).clip(RoundedCornerShape(3.dp)).background(color))
        Spacer(Modifier.width(4.dp))
        Text(label, style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted)
    }
}

// ================================================================ O22 One group

/** O22 One group: summary, the late-cycle note, projects (current first), members table, office note. */
@Composable
fun GroupDetailScreen(
    session: Session,
    load: suspend () -> GroupDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenProject: (companyId: Long, projectId: Long) -> Unit,
    onOpenInvestor: (companyId: Long, investorId: Long) -> Unit,
) {
    val pins = remember(session.user.id) { GroupPins(session.user.id) }
    var pinned by remember { mutableStateOf(pins.all()) }
    var title by remember { mutableStateOf("") }

    PageFrame(title.ifBlank { stringResource(R.string.groups_title) }, session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut) { g ->
            title = g.code.ifBlank { g.name }
            val key = pinKey(g.companyId, g.id)
            val summary: @Composable () -> Unit = {
            BentoSummary(
                value = Money.short(g.activeDeposits, g.currency),
                label = listOf(g.name, stringResource(R.string.group_cycle_line, g.cycleMonths)).filter { it.isNotBlank() }.joinToString(" · "),
                icon = CeoIcons.Groups,
                action = {
                    com.zamzamint.ims.ui.components.WhitePillButton(
                        stringResource(if (key in pinned) R.string.group_unpin else R.string.group_pin),
                        { pinned = pins.toggle(key) }, icon = CeoIcons.PushPin,
                    )
                },
                stats = listOf(
                    BentoStat(g.activeMembers.toString(), stringResource(R.string.group_members_label), CeoIcons.Groups, Pastel.Mint),
                    BentoStat(Money.short(g.currentProject?.companyContribution ?: "0", g.currency), stringResource(R.string.group_company_gave), CeoIcons.Business, Pastel.Peach),
                    BentoStat(daysLeft(g.currentProject?.endDate)?.toString() ?: "—", stringResource(R.string.days_left_label), CeoIcons.HourglassTop, Pastel.Sky),
                ),
            )
            }
            val facts: @Composable () -> Unit = {
            BentoCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        groupPill(g.status)
                        StatusPill(stringResource(if (g.autoCycle) R.string.group_auto_on else R.string.group_auto_off), PillTone.Neutral)
                    }
                    g.runningSince?.let { Line(stringResource(R.string.group_running_since), day(it)) }
                    Line(stringResource(R.string.group_split), "${trimPercent(g.investorSharePercent)} / ${trimPercent(g.partnerSharePercent)} / ${trimPercent(g.companySharePercent)} %")
                    if (g.company.isNotBlank()) Line(stringResource(R.string.company_label), g.company)
                    g.closeReason?.takeIf { g.status == "closed" }?.let { Muted(it, maxLines = 3) }
                }
            }
            }
            val projectsAndMembers: @Composable () -> Unit = {
            SoftSection(stringResource(R.string.projects_title))
            if (g.projects.isEmpty()) Muted(stringResource(R.string.group_no_projects))
            g.projects.forEach { p -> GroupProjectCard(p, g.currency, current = p.id == g.currentProject?.id) { onOpenProject(g.companyId, p.id) } }

            SoftSection(stringResource(R.string.group_members_label))
            MemberTable(
                g.members.map { m -> MemberCells(m.investorId, m.name, g.code, m.amount, m.status, m.kycStatus, m.leavesAfterSequence) },
                g.currency,
            ) { onOpenInvestor(g.companyId, it) }
            }
            val officeNote: @Composable () -> Unit = {
            BentoCard(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.Top) {
                    PastelBadge(CeoIcons.Lock, Pastel.Amber, 36.dp)
                    Spacer(Modifier.width(10.dp))
                    Column(Modifier.weight(1f)) {
                        Text(stringResource(R.string.group_office_note), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                        Text(stringResource(R.string.group_office_note_hidden), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                        Spacer(Modifier.height(4.dp))
                        Text(g.notes?.takeIf { it.isNotBlank() } ?: stringResource(R.string.group_no_note), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                    }
                }
            }
            }
            // Desktop (DESKTOP-WEB-PLAN.md): projects and members on the left, the group's figures and notes on the right.
            if (com.zamzamint.ims.ui.desktop.deskSplitFits()) {
                Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp)) {
                    com.zamzamint.ims.ui.desktop.DeskSplit(
                        sideWidth = 400.dp,
                        main = { Column(verticalArrangement = Arrangement.spacedBy(12.dp)) { projectsAndMembers() } },
                        side = {
                            summary()
                            g.cycleNote?.let { NoteBento(it) }
                            facts()
                            officeNote()
                        },
                    )
                    Spacer(Modifier.height(pageBottom()))
                }
                return@Loadable
            }
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                summary()
                g.cycleNote?.let { NoteBento(it) }
                facts()
                projectsAndMembers()
                officeNote()
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
}

private fun trimPercent(v: Double) = if (v % 1.0 == 0.0) v.toLong().toString() else v.toString()

@Composable
private fun GroupProjectCard(p: GroupProjectLine, currency: String, current: Boolean, onOpen: () -> Unit) {
    BentoCard(
        Modifier.fillMaxWidth().then(if (current) Modifier.background(Color.Transparent) else Modifier),
        onClick = onOpen,
        padding = androidx.compose.foundation.layout.PaddingValues(horizontal = 14.dp, vertical = 12.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(
                Modifier.size(44.dp).clip(CircleShape).background(if (current) Ims.Lime else Pastel.Neutral.bg),
                contentAlignment = Alignment.Center,
            ) { Text("P${p.sequence ?: ""}", fontWeight = FontWeight.ExtraBold, color = Ims.Ink, fontSize = 14.sp) }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(listOf(p.code, dates(p.startDate?.take(10), p.endDate?.take(10))).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.titleSmall, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
                val company = amount(p.companyContribution)
                Text(
                    Money.short(p.invested, currency) + if (company.signum() > 0) " + " + stringResource(R.string.group_company_short, Money.short(p.companyContribution, currency)) else "",
                    style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
                if (current) {
                    Spacer(Modifier.height(6.dp))
                    SplitBar(amount(p.invested), company)
                }
            }
            Spacer(Modifier.width(8.dp))
            Column(horizontalAlignment = Alignment.End) {
                projectPill(p.status)
                if (p.settlementStatus != null) {
                    Spacer(Modifier.height(4.dp))
                    StatusPill(stringResource(if (p.settlementStatus == "draft") R.string.group_settle_check else R.string.group_settled), if (p.settlementStatus == "draft") PillTone.Amber else PillTone.Lime, compact = true)
                }
            }
        }
    }
}

// ================================================================ members table

/** One row of the 5-column members table (name, group, money, status, KYC). */
internal data class MemberCells(
    val investorId: Long,
    val name: String,
    val group: String,
    val amount: String,
    val status: String?,
    val kycStatus: String,
    val leavesAfter: Int? = null,
)

/** The investors as a short 5-column table, not long cards (owner, 2026-12-08). Tap a row to open the investor. */
@Composable
internal fun MemberTable(rows: List<MemberCells>, currency: String, onOpen: (Long) -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), padding = androidx.compose.foundation.layout.PaddingValues(horizontal = 12.dp, vertical = 10.dp)) {
        Row(Modifier.fillMaxWidth().padding(bottom = 6.dp)) {
            HeadCell(stringResource(R.string.col_name), 1.9f)
            HeadCell(stringResource(R.string.col_group), 0.8f)
            HeadCell(stringResource(R.string.col_money), 1.3f, TextAlign.End)
            HeadCell(stringResource(R.string.col_status), 1.8f, TextAlign.Center)
            HeadCell(stringResource(R.string.col_kyc), 0.7f, TextAlign.Center)
        }
        if (rows.isEmpty()) Muted(stringResource(R.string.empty_list))
        rows.forEachIndexed { i, r ->
            if (i > 0) Box(Modifier.fillMaxWidth().height(1.dp).background(Pastel.Neutral.bg))
            Row(Modifier.fillMaxWidth().pressable { onOpen(r.investorId) }.padding(vertical = 9.dp), verticalAlignment = Alignment.CenterVertically) {
                Text(r.name, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, fontWeight = FontWeight.SemiBold, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1.9f))
                Text(r.group.ifBlank { "—" }, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(0.8f))
                Text(Money.short(r.amount, currency), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, fontWeight = FontWeight.Bold, textAlign = TextAlign.End, maxLines = 1, modifier = Modifier.weight(1.3f))
                // A wider status column so "Money awaited" fits on one line (CEO-022).
                Box(Modifier.weight(1.8f), contentAlignment = Alignment.Center) { MemberStatusDot(r.status, r.leavesAfter) }
                Box(Modifier.weight(0.7f), contentAlignment = Alignment.Center) { KycMark(r.kycStatus) }
            }
        }
    }
}

@Composable
private fun androidx.compose.foundation.layout.RowScope.HeadCell(text: String, weight: Float, align: TextAlign = TextAlign.Start) {
    Text(text, style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted, textAlign = align, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(weight))
}

@Composable
private fun MemberStatusDot(status: String?, leavesAfter: Int?) {
    val (label, tone) = when {
        status == "withdrawn" -> stringResource(R.string.st_withdrawn) to Pastel.Neutral
        leavesAfter != null -> stringResource(R.string.member_leaving, leavesAfter) to Pastel.Rose
        status == "pending" -> stringResource(R.string.member_waiting) to Pastel.Amber
        status == "active" -> stringResource(R.string.status_active) to Pastel.Lime
        status == "closed" -> stringResource(R.string.proj_closed) to Pastel.Neutral
        // No money in yet: a dash, so the narrow column stays tidy.
        else -> {
            Text("—", style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
            return
        }
    }
    Text(
        label, fontSize = 11.sp, fontWeight = FontWeight.Bold, color = tone.fg, maxLines = 2, textAlign = TextAlign.Center, overflow = TextOverflow.Ellipsis,
        modifier = Modifier.clip(RoundedCornerShape(10.dp)).background(tone.bg).padding(horizontal = 6.dp, vertical = 3.dp),
    )
}

@Composable
private fun KycMark(status: String) {
    val (icon, tone) = when (status) {
        "verified" -> CeoIcons.CheckCircle to Pastel.Mint
        "pending" -> CeoIcons.HourglassTop to Pastel.Amber
        "rejected" -> CeoIcons.Cancel to Pastel.Rose
        else -> CeoIcons.RemoveCircleOutline to Pastel.Neutral
    }
    Icon(icon, contentDescription = status, tint = tone.fg, modifier = Modifier.size(20.dp))
}

// ================================================================ 3D money ring

/**
 * The project's money as a soft 3D ring (owner, 2026-12-08): lime = the investors' money,
 * peach = the company's top-up. A darker copy drawn lower gives the ring its depth.
 */
@Composable
internal fun MoneyRing(investors: String, company: String, centre: String, under: String?, modifier: Modifier = Modifier, size: Dp = 190.dp) {
    val inv = amount(investors).toFloat().coerceAtLeast(0f)
    val com = amount(company).toFloat().coerceAtLeast(0f)
    val total = inv + com
    val invSweep = if (total > 0f) 360f * inv / total else 360f
    Box(modifier.size(size), contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize()) {
            val stroke = this.size.minDimension * 0.17f
            val depth = stroke * 0.32f
            val d = this.size.minDimension - stroke - depth
            val topLeft = Offset((this.size.width - d) / 2f, stroke / 2f)
            val arc = Size(d, d)
            // Soft floor shadow.
            drawOval(
                Brush.radialGradient(listOf(Color(0x33405020), Color.Transparent), center = Offset(this.size.width / 2f, this.size.height - depth), radius = d * 0.55f),
                topLeft = Offset(topLeft.x, this.size.height - depth * 2.6f), size = Size(d, depth * 3.2f),
            )
            // The side of the ring (darker, lower), then the top face.
            for (layer in listOf(depth, 0f)) {
                val shade = layer > 0f
                val o = Offset(topLeft.x, topLeft.y + layer)
                drawArc(if (shade) Color(0xFF8FB51E) else Ims.Lime, -90f, invSweep, false, o, arc, style = Stroke(stroke, cap = StrokeCap.Butt))
                if (invSweep < 360f) drawArc(if (shade) Color(0xFFD9883F) else RingPeach, -90f + invSweep, 360f - invSweep, false, o, arc, style = Stroke(stroke, cap = StrokeCap.Butt))
            }
            // A white highlight on the top face, like light on glass.
            drawArc(
                Brush.sweepGradient(listOf(Color.White.copy(alpha = 0f), Color.White.copy(alpha = 0.55f), Color.White.copy(alpha = 0f)), center = Offset(topLeft.x + d / 2, topLeft.y + d / 2)),
                200f, 110f, false, Offset(topLeft.x + stroke * 0.25f, topLeft.y + stroke * 0.25f), Size(d - stroke * 0.5f, d - stroke * 0.5f), style = Stroke(stroke * 0.18f, cap = StrokeCap.Round),
            )
        }
        Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.padding(bottom = 10.dp)) {
            Text(centre, fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1)
            if (under != null) Text(under, style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted, maxLines = 1)
        }
    }
}

/** The ring's legend: investors' money and the company's money. */
@Composable
internal fun RingLegend(investors: String, company: String, currency: String) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(14.dp, Alignment.CenterHorizontally)) {
        LegendDot(Ims.Lime, stringResource(R.string.ring_investors, Money.short(investors, currency)))
        if (amount(company).signum() > 0) LegendDot(RingPeach, stringResource(R.string.ring_company, Money.short(company, currency)))
    }
}

// ================================================================ group chips

/** A scrolling row of group chips ("All" first). [selected] null = all. */
@Composable
internal fun GroupChips(groups: List<Pair<Long, String>>, selected: Long?, onPick: (Long?) -> Unit) {
    Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        SoftChip(stringResource(R.string.groups_all), selected == null, onClick = { onPick(null) })
        groups.forEach { (id, label) -> SoftChip(label, selected == id, onClick = { onPick(id) }) }
    }
}

// ================================================================ Investment Center Overview

private fun ovDay(value: String?): LocalDate? = value?.take(10)?.let { runCatching { LocalDate.parse(it) }.getOrNull() }

/** A project's start and end; a project without an end date runs one cycle of its group. */
private fun projectSpan(g: GroupRow, p: GroupProjectLine): Pair<LocalDate, LocalDate>? {
    val s = ovDay(p.startDate) ?: return null
    return s to (ovDay(p.endDate) ?: s.plusMonths(g.cycleMonths.toLong()).minusDays(1))
}

/**
 * Overview (owner 2026-12-11): the first thing on the Investment Center, with no heading above it.
 * Overview = every group's projects on the months; List = the same groups as short rows.
 * Filters count the groups; the arrows move the six months; tapping a bar shows that project
 * underneath (open the project or its group from there); tapping a group's name opens the group.
 * Every figure is the ERP's own (the Groups list); nothing is added up across currencies.
 */
@OptIn(androidx.compose.foundation.layout.ExperimentalLayoutApi::class)
@Composable
internal fun InvestmentOverview(
    groups: List<GroupRow>,
    onOpenGroup: (GroupRow) -> Unit,
    onOpenProject: (GroupRow, GroupProjectLine) -> Unit,
    onOpenAll: () -> Unit,
) {
    var asList by rememberSaveable { mutableStateOf(false) }
    var status by rememberSaveable { mutableStateOf<String?>(null) }
    var shift by rememberSaveable { mutableStateOf(0) }
    var picked by rememberSaveable { mutableStateOf<String?>(null) }
    val rows = groups.filter { status == null || it.status == status }

    val today = LocalDate.now()
    val last = YearMonth.now().plusMonths(2L + shift)
    val first = last.minusMonths(5)
    val months = (0..5).map { first.plusMonths(it.toLong()) }
    val start = first.atDay(1)
    val end = last.atEndOfMonth()
    val span = ChronoUnit.DAYS.between(start, end).toFloat() + 1f

    // Without a tap, the first running project in view is shown underneath.
    val shown: Pair<GroupRow, GroupProjectLine>? = rows.flatMap { g -> g.timeline.map { g to it } }.let { all ->
        all.firstOrNull { (g, p) -> "${g.companyId}-${p.id}" == picked }
            ?: all.firstOrNull { (g, p) -> p.status == "running" && projectSpan(g, p)?.let { (s, e) -> !(e.isBefore(start) || s.isAfter(end)) } == true }
    }

    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
            SoftChip(stringResource(R.string.overview_title), !asList, onClick = { asList = false })
            SoftChip(stringResource(R.string.groups_view_list), asList, onClick = { asList = true })
            Spacer(Modifier.weight(1f))
            Text(
                stringResource(R.string.overview_all_groups), style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.Bold,
                modifier = Modifier.clip(CircleShape).pressable(onOpenAll).padding(horizontal = 6.dp, vertical = 6.dp),
            )
        }
        // Status tabs with an icon and the count in words, e.g. "5 groups running" (owner 2026-12-13);
        // they replace the separate Running groups / Running projects tiles.
        // CEO-033: the tabs wrap onto a second line instead of running off the right edge ("Clos…").
        androidx.compose.foundation.layout.FlowRow(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            OverviewStatusChip(CeoIcons.Apps, stringResource(R.string.overview_chip_all, groups.size), Pastel.Neutral, status == null) { status = null }
            listOf(
                Triple("running", R.string.overview_chip_running, CeoIcons.PlayCircle to Pastel.Lime),
                Triple("open", R.string.overview_chip_open, CeoIcons.Savings to Pastel.Amber),
                Triple("closed", R.string.overview_chip_closed, CeoIcons.Lock to Pastel.Rose),
            ).forEach { (s, label, look) ->
                OverviewStatusChip(look.first, stringResource(label, groups.count { it.status == s }), look.second, status == s) { status = if (status == s) null else s }
            }
        }
        BentoCard(Modifier.fillMaxWidth(), padding = androidx.compose.foundation.layout.PaddingValues(12.dp)) {
            if (rows.isEmpty()) {
                Muted(stringResource(R.string.overview_none))
            } else if (asList) {
                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    rows.forEach { g -> OverviewListRow(g) { onOpenGroup(g) } }
                }
            } else {
                OverviewTimeline(rows, months, start, end, span, today, shown, shift,
                    onShift = { shift += it; picked = null }, onToday = { shift = 0; picked = null },
                    onPick = { g, p -> picked = "${g.companyId}-${p.id}" }, onOpenGroup = onOpenGroup)
            }
        }
        if (!asList && shown != null) OverviewProjectPanel(shown.first, shown.second, today, onOpenGroup, onOpenProject)
        else if (!asList && rows.any { it.timeline.isNotEmpty() }) Muted(stringResource(R.string.overview_tap_bar))
    }
}

/** One status tab of the Overview: a small round icon in its colour, then the count in words. */
@Composable
private fun OverviewStatusChip(icon: androidx.compose.ui.graphics.vector.ImageVector, text: String, tone: Pastel, selected: Boolean, onClick: () -> Unit) {
    Row(
        Modifier
            .heightIn(min = 40.dp)
            .clip(CircleShape)
            .background(if (selected) Ims.Lime else Color.White)
            .border(1.dp, if (selected) Ims.Lime else Pastel.Neutral.bg, CircleShape)
            .pressable(onClick)
            .padding(start = 5.dp, end = 14.dp, top = 5.dp, bottom = 5.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(28.dp).clip(CircleShape).background(if (selected) Color.White else tone.bg), contentAlignment = Alignment.Center) {
            Icon(icon.ceoSized(16.dp), contentDescription = null, tint = if (selected) Ims.Ink else tone.fg, modifier = Modifier.size(16.dp))
        }
        Spacer(Modifier.width(8.dp))
        Text(Money.digits(text), style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold, maxLines = 1)
    }
}

@Composable
private fun OverviewTimeline(
    rows: List<GroupRow>,
    months: List<YearMonth>,
    start: LocalDate,
    end: LocalDate,
    span: Float,
    today: LocalDate,
    shown: Pair<GroupRow, GroupProjectLine>?,
    shift: Int,
    onShift: (Int) -> Unit,
    onToday: () -> Unit,
    onPick: (GroupRow, GroupProjectLine) -> Unit,
    onOpenGroup: (GroupRow) -> Unit,
) {
    val labelWidth = 64.dp
    val monthName = com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("MMM yyyy", com.zamzamint.ims.platform.time.Locale.getDefault())
    // The months shown, with arrows to go back or ahead and a "Today" button once moved.
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(32.dp).clip(CircleShape).background(Pastel.Neutral.bg.copy(alpha = 0.6f)).pressable { onShift(-3) }, contentAlignment = Alignment.Center) {
            Icon(CeoIcons.ChevronLeft, stringResource(R.string.overview_earlier), tint = Ims.Ink, modifier = Modifier.size(20.dp))
        }
        Text(
            // CEO-034: dates in the phone's digits.
            Money.digits("${months.first().format(monthName)} – ${months.last().format(monthName)}"),
            style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center,
            modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis,
        )
        if (shift != 0) {
            Text(
                stringResource(R.string.overview_today), style = MaterialTheme.typography.labelMedium, color = Ims.Ink, fontWeight = FontWeight.Bold,
                modifier = Modifier.clip(CircleShape).background(Ims.LimeSoft).pressable(onToday).padding(horizontal = 10.dp, vertical = 5.dp),
            )
            Spacer(Modifier.width(6.dp))
        }
        Box(Modifier.size(32.dp).clip(CircleShape).background(Pastel.Neutral.bg.copy(alpha = 0.6f)).pressable { onShift(3) }, contentAlignment = Alignment.Center) {
            Icon(CeoIcons.ChevronRight, stringResource(R.string.overview_later), tint = Ims.Ink, modifier = Modifier.size(20.dp))
        }
    }
    Spacer(Modifier.height(10.dp))
    val thisMonth = YearMonth.from(today)
    Row {
        Spacer(Modifier.width(labelWidth))
        months.forEach { m ->
            Text(
                m.month.getDisplayName(com.zamzamint.ims.platform.time.TextStyle.SHORT, com.zamzamint.ims.platform.time.Locale.getDefault()),
                style = MaterialTheme.typography.labelSmall, color = if (m == thisMonth) Ims.Ink else Ims.TextMuted,
                fontWeight = if (m == thisMonth) FontWeight.Bold else FontWeight.Normal, textAlign = TextAlign.Center, modifier = Modifier.weight(1f), maxLines = 1,
            )
        }
    }
    Spacer(Modifier.height(6.dp))
    val todayAt = if (today.isBefore(start) || today.isAfter(end)) null else ChronoUnit.DAYS.between(start, today).toFloat() / span
    rows.forEach { g ->
        Row(Modifier.fillMaxWidth().padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
            // The group's name opens the group.
            Column(Modifier.width(labelWidth).clip(RoundedCornerShape(8.dp)).pressable { onOpenGroup(g) }.padding(end = 4.dp)) {
                Text(g.code.ifBlank { g.name }, style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(stringResource(R.string.group_members_count, g.activeMembers), fontSize = 10.sp, color = Ims.TextMuted, maxLines = 1)
            }
            Box(Modifier.weight(1f).height(30.dp).clip(RoundedCornerShape(9.dp)).background(Pastel.Neutral.bg.copy(alpha = 0.5f))) {
                androidx.compose.foundation.layout.BoxWithConstraints(Modifier.fillMaxSize()) {
                    val w = maxWidth
                    val inWindow = g.timeline.mapNotNull { projectSpan(g, it) }.any { (s, e) -> !(e.isBefore(start) || s.isAfter(end)) }
                    if (!inWindow) {
                        // A row with nothing in these months says why; tapping it opens the group.
                        val lastEnd = g.timeline.mapNotNull { it.endDate?.take(10) }.maxOrNull()
                        val why = when {
                            g.status == "open" -> stringResource(R.string.overview_taking_money, Money.short(g.activeDeposits, g.currency))
                            lastEnd == null -> stringResource(R.string.timeline_no_project)
                            else -> stringResource(R.string.timeline_last_ended, lastEnd)
                        }
                        Text(
                            why, style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                            modifier = Modifier.fillMaxSize().pressable { onOpenGroup(g) }.padding(horizontal = 8.dp).wrapContentHeight(Alignment.CenterVertically),
                        )
                    }
                    g.timeline.forEach { p ->
                        val (s, e) = projectSpan(g, p) ?: return@forEach
                        if (e.isBefore(start) || s.isAfter(end)) return@forEach
                        val from = ChronoUnit.DAYS.between(start, maxOf(s, start)).toFloat() / span
                        val to = (ChronoUnit.DAYS.between(start, minOf(e, end)).toFloat() + 1f) / span
                        val isShown = shown != null && shown.first.companyId == g.companyId && shown.second.id == p.id
                        Box(
                            Modifier.padding(start = w * from).width((w * (to - from) - 2.dp).coerceAtLeast(10.dp)).fillMaxHeight()
                                .clip(RoundedCornerShape(8.dp)).background(projectTone(p.status))
                                .then(if (isShown) Modifier.border(2.dp, Ims.Ink, RoundedCornerShape(8.dp)) else Modifier)
                                .pressable { onPick(g, p) },
                            contentAlignment = Alignment.Center,
                        ) {
                            Text("P${p.sequence ?: ""}", fontSize = 10.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1)
                        }
                    }
                    // Today, as a thin line through every row.
                    if (todayAt != null && inWindow) Box(Modifier.padding(start = w * todayAt).width(2.dp).fillMaxHeight().background(Ims.Ink.copy(alpha = 0.55f)))
                }
            }
        }
    }
    if (rows.none { g -> g.timeline.any { ovDay(it.startDate) != null } }) Muted(stringResource(R.string.groups_timeline_empty))
    Spacer(Modifier.height(8.dp))
    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
        LegendDot(Ims.Lime, stringResource(R.string.proj_running))
        LegendDot(Pastel.Amber.bg, stringResource(R.string.proj_open))
        LegendDot(Color(0xFFE3E8DA), stringResource(R.string.proj_finished))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.width(2.dp).height(12.dp).background(Ims.Ink.copy(alpha = 0.55f)))
            Spacer(Modifier.width(4.dp))
            Text(stringResource(R.string.overview_today), style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted)
        }
    }
}

/** The tapped project: dates, days left, the money in it, and buttons to the project and its group. */
@Composable
private fun OverviewProjectPanel(g: GroupRow, p: GroupProjectLine, today: LocalDate, onOpenGroup: (GroupRow) -> Unit, onOpenProject: (GroupRow, GroupProjectLine) -> Unit) {
    val dateText = com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d MMM yyyy", com.zamzamint.ims.platform.time.Locale.getDefault())
    val (s, e) = projectSpan(g, p) ?: (null to null)
    BentoCard(Modifier.fillMaxWidth(), onClick = { onOpenProject(g, p) }) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(
                    listOf("${g.code.ifBlank { g.name }} · P${p.sequence ?: ""}", p.code).filter { it.isNotBlank() }.distinct().joinToString(" — "),
                    style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
                if (g.name.isNotBlank() && g.name != g.code) Muted(g.name, maxLines = 1)
            }
            projectPill(p.status)
        }
        Spacer(Modifier.height(8.dp))
        if (s != null && e != null) {
            val left = if (p.status == "running" || p.status == "open") maxOf(0L, ChronoUnit.DAYS.between(today, e)) else null
            Muted(Money.digits(listOfNotNull("${s.format(dateText)} → ${e.format(dateText)}", left?.let { stringResource(R.string.days_left, it.toInt()) }).joinToString(" · ")), maxLines = 1)
            Spacer(Modifier.height(8.dp))
        }
        Text(Money.full((amount(p.invested) + amount(p.companyContribution)).toPlainString(), g.currency), fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1)
        Spacer(Modifier.height(6.dp))
        SplitBar(amount(p.invested), amount(p.companyContribution))
        Spacer(Modifier.height(6.dp))
        RingLegend(p.invested, p.companyContribution, g.currency)
        p.target?.takeIf { amount(it).signum() > 0 }?.let { Muted(stringResource(R.string.overview_target, Money.full(it, g.currency)), maxLines = 1) }
        Spacer(Modifier.height(10.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            OverviewButton(stringResource(R.string.overview_open_project), true, Modifier.weight(1f)) { onOpenProject(g, p) }
            OverviewButton(stringResource(R.string.overview_open_group), false, Modifier.weight(1f)) { onOpenGroup(g) }
        }
    }
}

@Composable
private fun OverviewButton(text: String, main: Boolean, modifier: Modifier, onClick: () -> Unit) {
    Box(
        modifier.height(40.dp).clip(CircleShape).background(if (main) Ims.Lime else Color.White)
            .border(1.dp, if (main) Ims.Lime else Pastel.Neutral.bg, CircleShape).pressable(onClick),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1)
    }
}

/** One group in the Overview's List view. */
@Composable
private fun OverviewListRow(g: GroupRow, onOpen: () -> Unit) {
    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).pressable(onOpen).padding(vertical = 8.dp, horizontal = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(38.dp).clip(CircleShape).background(projectTone(g.status).copy(alpha = 0.6f)), contentAlignment = Alignment.Center) {
            Text(g.code.ifBlank { g.name }.take(3), fontSize = 11.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1)
        }
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            Text(g.name.ifBlank { g.code }, style = MaterialTheme.typography.titleSmall, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis)
            val facts = buildList {
                g.currentProject?.sequence?.let { add(stringResource(R.string.group_project_now, it)) }
                daysLeft(g.currentProject?.endDate)?.let { add(stringResource(R.string.days_left, it.toInt())) }
                add(stringResource(R.string.group_members_count, g.activeMembers))
            }
            Text(facts.joinToString(" · "), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Column(horizontalAlignment = Alignment.End) {
            Text(Money.short(g.activeDeposits, g.currency), style = MaterialTheme.typography.titleSmall, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, maxLines = 1)
            groupPill(g.status)
        }
    }
}
