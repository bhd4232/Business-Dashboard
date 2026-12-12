package com.zamzamint.ims.ui.pages

import android.content.Context
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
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
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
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
import java.math.BigDecimal
import java.time.LocalDate
import java.time.YearMonth
import java.time.temporal.ChronoUnit

/*
 * O22 Investor groups (owner, 2026-12-08): Groups (list or timeline, pinned on top) →
 * one group (summary, projects, members, the office note) → one project (3D money ring).
 * Read only; every figure is the ERP's. Pins are kept on this phone, per person.
 */

// ================================================================ pins

/** The groups this person pinned on this phone (not shared with anyone). */
internal class GroupPins(context: Context, userId: Long) {
    private val prefs = context.getSharedPreferences("ims_group_pins", Context.MODE_PRIVATE)
    private val key = "pins_$userId"

    fun all(): Set<String> = prefs.getStringSet(key, emptySet()).orEmpty()

    fun toggle(id: String): Set<String> {
        val now = all().toMutableSet().apply { if (!add(id)) remove(id) }
        prefs.edit().putStringSet(key, now).apply()
        return now
    }
}

private fun pinKey(companyId: Long, id: Long) = "$companyId-$id"

// ================================================================ helpers

private fun amount(value: String?): BigDecimal = value?.toBigDecimalOrNull() ?: BigDecimal.ZERO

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
    val context = LocalContext.current
    val pins = remember(session.user.id) { GroupPins(context, session.user.id) }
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
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = androidx.compose.foundation.layout.PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoSummary(
                        value = Money.short(everyGroup.filter { it.status != "closed" }.fold(BigDecimal.ZERO) { a, g -> a + amount(g.activeDeposits) }.toPlainString(), currency),
                        label = stringResource(R.string.groups_money_label),
                        icon = Icons.Rounded.Groups,
                        stats = listOf(
                            BentoStat(everyGroup.count { it.status == "running" }.toString(), stringResource(R.string.group_running), Icons.Rounded.PlayCircle, Pastel.Lime) { pick("running") },
                            BentoStat(everyGroup.count { it.status == "open" }.toString(), stringResource(R.string.group_open), Icons.Rounded.Savings, Pastel.Amber) { pick("open") },
                            BentoStat(everyGroup.count { it.status == "closed" }.toString(), stringResource(R.string.group_closed), Icons.Rounded.Lock, Pastel.Neutral) { pick("closed") },
                        ),
                    )
                }
                item {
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
                    if (pinned) Icons.Rounded.PushPin else Icons.Rounded.PushPin, stringResource(if (pinned) R.string.group_unpin else R.string.group_pin),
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
                    m.month.getDisplayName(java.time.format.TextStyle.SHORT, java.util.Locale.getDefault()),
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
    val context = LocalContext.current
    val pins = remember(session.user.id) { GroupPins(context, session.user.id) }
    var pinned by remember { mutableStateOf(pins.all()) }
    var title by remember { mutableStateOf("") }

    PageFrame(title.ifBlank { stringResource(R.string.groups_title) }, session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut) { g ->
            title = g.code.ifBlank { g.name }
            val key = pinKey(g.companyId, g.id)
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                BentoSummary(
                    value = Money.short(g.activeDeposits, g.currency),
                    label = listOf(g.name, stringResource(R.string.group_cycle_line, g.cycleMonths)).filter { it.isNotBlank() }.joinToString(" · "),
                    icon = Icons.Rounded.Groups,
                    action = {
                        com.zamzamint.ims.ui.components.WhitePillButton(
                            stringResource(if (key in pinned) R.string.group_unpin else R.string.group_pin),
                            { pinned = pins.toggle(key) }, icon = Icons.Rounded.PushPin,
                        )
                    },
                    stats = listOf(
                        BentoStat(g.activeMembers.toString(), stringResource(R.string.group_members_label), Icons.Rounded.Groups, Pastel.Mint),
                        BentoStat(Money.short(g.currentProject?.companyContribution ?: "0", g.currency), stringResource(R.string.group_company_gave), Icons.Rounded.Business, Pastel.Peach),
                        BentoStat(daysLeft(g.currentProject?.endDate)?.toString() ?: "—", stringResource(R.string.days_left_label), Icons.Rounded.HourglassTop, Pastel.Sky),
                    ),
                )
                g.cycleNote?.let { NoteBento(it) }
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

                SoftSection(stringResource(R.string.projects_title))
                if (g.projects.isEmpty()) Muted(stringResource(R.string.group_no_projects))
                g.projects.forEach { p -> GroupProjectCard(p, g.currency, current = p.id == g.currentProject?.id) { onOpenProject(g.companyId, p.id) } }

                SoftSection(stringResource(R.string.group_members_label))
                MemberTable(
                    g.members.map { m -> MemberCells(m.investorId, m.name, g.code, m.amount, m.status, m.kycStatus, m.leavesAfterSequence) },
                    g.currency,
                ) { onOpenInvestor(g.companyId, it) }

                BentoCard(Modifier.fillMaxWidth()) {
                    Row(verticalAlignment = Alignment.Top) {
                        PastelBadge(Icons.Rounded.Lock, Pastel.Amber, 36.dp)
                        Spacer(Modifier.width(10.dp))
                        Column(Modifier.weight(1f)) {
                            Text(stringResource(R.string.group_office_note), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                            Text(stringResource(R.string.group_office_note_hidden), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                            Spacer(Modifier.height(4.dp))
                            Text(g.notes?.takeIf { it.isNotBlank() } ?: stringResource(R.string.group_no_note), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                        }
                    }
                }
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
        "verified" -> Icons.Rounded.CheckCircle to Pastel.Mint
        "pending" -> Icons.Rounded.HourglassTop to Pastel.Amber
        "rejected" -> Icons.Rounded.Cancel to Pastel.Rose
        else -> Icons.Rounded.RemoveCircleOutline to Pastel.Neutral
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
