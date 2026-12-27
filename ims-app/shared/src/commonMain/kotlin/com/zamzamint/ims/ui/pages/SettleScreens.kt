package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.layout.Arrangement
import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Calculate
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.DoneAll
import androidx.compose.material.icons.rounded.EditNote
import androidx.compose.material.icons.rounded.Payments
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshots.SnapshotStateList
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.foundation.text.KeyboardOptions
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.FinishedProjectRow
import com.zamzamint.ims.data.FinishedProjects
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.ProfitReportDetail
import com.zamzamint.ims.data.ProfitReportInput
import com.zamzamint.ims.data.ReportFigures
import com.zamzamint.ims.data.ReportItem
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.delay
import com.zamzamint.ims.platform.format
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * Settling a finished project from the phone (owner, 2026-12-11): the web's
 * three settlement steps — the profit share report, "Share profit with
 * investors" and "Settle finished projects" — on the ERP's own services
 * (ProfitShareReportService, ProjectProfitShareService,
 * GroupPendingSettlementService). The app adds nothing up: the figures on the
 * report page come from the server, also while the report is being typed.
 */

private fun projectTitle(code: String, name: String) = listOf(code, name).filter { it.isNotBlank() }.joinToString(" — ")

private fun percent(value: Double) = if (value % 1.0 == 0.0) value.toLong().toString() + "%" else String.format(com.zamzamint.ims.platform.time.Locale.US, "%.2f%%", value)

/** The way into settling from Proposals and Settlements. */
@Composable
internal fun SettleLinkRow(onClick: () -> Unit) {
    com.zamzamint.ims.ui.components.SoftListRow(CeoIcons.Calculate, Pastel.Lime, stringResource(R.string.settle_title), subtitle = stringResource(R.string.settle_hub_note), onClick = onClick)
}

// ================================================================ Finished projects

/** Every project whose period is over and that is not settled yet: write its report, share its profit, or settle many at once. */
@Composable
fun FinishedProjectsScreen(
    session: Session,
    load: suspend () -> FinishedProjects,
    /** Opens the confirm page (the report with live figures) of this project (owner 2026-12-13). */
    onShare: (FinishedProjectRow) -> Unit,
    /** Opens the two-step account form of this project (owner 2026-12-15). */
    onAccount: (FinishedProjectRow) -> Unit = onShare,
    settleMany: suspend (List<FinishedProjectRow>, Boolean) -> String?,
    onOpenReport: (FinishedProjectRow) -> Unit,
    onOpenSettlement: (Long, Long) -> Unit,
    onProposals: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    val picked = remember { mutableStateListOf<Long>() }
    var settling by remember { mutableStateOf<List<FinishedProjectRow>?>(null) }
    val run = runner(actions) { settling = null; picked.clear(); reload++ }

    PageFrame(stringResource(R.string.settle_title), session, onBack, art = "ill_profit_coins", info = stringResource(R.string.settle_info)) {
        Loadable(load, onSignedOut, reloadKey = reload) { data ->
            val rows = data.items
            val waiting = rows.count { !it.hasReport }
            val ready = rows.count { it.canShare }
            val chosen = rows.filter { it.id in picked && it.canSettleMany }
            CardList(rows, header = {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    BentoSummary(
                        value = rows.size.toString(),
                        label = stringResource(R.string.settle_summary),
                        icon = CeoIcons.Calculate,
                        art = "ill_profit_coins",
                        action = { WhitePillButton(stringResource(R.string.settle_open_proposals), onClick = onProposals) },
                        stats = listOf(
                            BentoStat(waiting.toString(), stringResource(R.string.settle_need_report), CeoIcons.EditNote, Pastel.Amber),
                            BentoStat(ready.toString(), stringResource(R.string.settle_ready), CeoIcons.Payments, Pastel.Mint),
                        ),
                    )
                    NoteBento(stringResource(R.string.settle_steps_note))
                    if (data.canSettle && rows.any { it.canSettleMany }) {
                        SettleManyBar(chosen.size, enabled = chosen.isNotEmpty() && !actions.busy) { settling = chosen }
                    }
                }
            }, emptyArt = "ill_profit_coins") { r ->
                FinishedCard(
                    r,
                    picked = r.id in picked,
                    busy = actions.busy,
                    onPick = { on -> if (on) picked.add(r.id) else picked.remove(r.id) },
                    onReport = { onOpenReport(r) },
                    onShare = { onShare(r) },
                    onAccount = { onAccount(r) },
                )
            }
        }
    }

    settling?.let { list ->
        SettleManyDialog(list, actions.busy, onDismiss = { settling = null }) { confirm -> run { settleMany(list, confirm) } }
    }
    ActionErrorDialog(actions)
}

@Composable
private fun SettleManyBar(count: Int, enabled: Boolean, onClick: () -> Unit) {
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.DoneAll, Pastel.Lime, 40.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.settle_many_title), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                Muted(if (count == 0) stringResource(R.string.settle_many_pick) else stringResource(R.string.settle_many_picked, count))
            }
            Spacer(Modifier.width(8.dp))
            InkButton(stringResource(R.string.settle_many_button), onClick = onClick, enabled = enabled, compact = true)
        }
    }
}

@Composable
private fun FinishedCard(
    r: FinishedProjectRow,
    picked: Boolean,
    busy: Boolean,
    onPick: (Boolean) -> Unit,
    onReport: () -> Unit,
    onShare: () -> Unit,
    onAccount: () -> Unit,
) {
    BentoCard(Modifier.fillMaxWidth(), onClick = onReport) {
        Row(verticalAlignment = Alignment.Top) {
            Column(Modifier.weight(1f)) {
                Pills {
                    if (r.hasReport) StatusPill(stringResource(R.string.settle_report_ready), PillTone.Lime)
                    else StatusPill(stringResource(R.string.settle_report_needed), PillTone.Amber)
                    if (r.status == "running") StatusPill(stringResource(R.string.settle_period_over), PillTone.Neutral)
                }
                Spacer(Modifier.height(4.dp))
                Title(projectTitle(r.code, r.name))
                Muted(listOfNotNull(r.group, r.company.takeIf { it.isNotBlank() }).joinToString(" · "))
            }
            if (r.canSettleMany) {
                Checkbox(
                    checked = picked, onCheckedChange = onPick, enabled = !busy,
                    colors = CheckboxDefaults.colors(checkedColor = Ims.Ink, checkmarkColor = Ims.Lime),
                )
            }
        }
        Spacer(Modifier.height(6.dp))
        Line(stringResource(R.string.settle_period), dates(r.startDate, r.endDate).ifBlank { "—" })
        Line(stringResource(R.string.settle_invested), Money.full(r.invested, r.currency))
        if (r.hasReport) {
            val net = r.reportNet.orEmpty()
            val loss = (net.toBigDecimalOrNull()?.signum() ?: 0) < 0
            Line(stringResource(R.string.net_profit), Money.full(net, r.currency))
            if (loss) Text(stringResource(R.string.settle_loss_note), color = Ims.Red, style = MaterialTheme.typography.bodyMedium)
            r.ratePerLac?.let { Line(stringResource(R.string.settle_rate_per_lakh), Money.full(it.toString(), r.currency)) }
        }
        Buttons {
            if (r.canReport) {
                TextButton(onClick = onReport, enabled = !busy) {
                    Text(stringResource(if (r.hasReport) R.string.settle_edit_report else R.string.settle_write_report), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
                }
            }
            // The account form (owner 2026-12-15) replaces "Share profit"; an older server still offers Share.
            if (r.canAccount) InkButton(stringResource(R.string.acct_make), onClick = onAccount, enabled = !busy, compact = true)
            else if (r.canShare) InkButton(stringResource(R.string.settle_share), onClick = onShare, enabled = !busy, compact = true)
        }
    }
}

/** "Settle finished projects": each is settled from its report on the day its period ended; confirm now or keep as drafts. */
@Composable
private fun SettleManyDialog(rows: List<FinishedProjectRow>, busy: Boolean, onDismiss: () -> Unit, onConfirm: (Boolean) -> Unit) {
    var confirmNow by remember { mutableStateOf(true) }
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.settle_many_title)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.settle_many_note), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                rows.forEach { r ->
                    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                        Text(projectTitle(r.code, r.name), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                        Text(Money.full(r.reportNet.orEmpty(), r.currency), style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
                    }
                }
                Row(Modifier.fillMaxWidth().padding(top = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(stringResource(R.string.settle_confirm_now), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                        Text(
                            stringResource(if (confirmNow) R.string.settle_confirm_now_on else R.string.settle_confirm_now_off),
                            style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted,
                        )
                    }
                    Switch(checked = confirmNow, onCheckedChange = { confirmNow = it }, enabled = !busy, colors = SwitchDefaults.colors(checkedThumbColor = Ims.Ink, checkedTrackColor = Ims.Lime))
                }
            }
        },
        confirmButton = { TextButton(onClick = { onConfirm(confirmNow) }, enabled = !busy && rows.isNotEmpty()) { Text(stringResource(R.string.settle_many_button)) } },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

// ================================================================ Profit share report

/** One editable line of a report list. */
private class EditLine(label: String, amount: String) {
    var label by mutableStateOf(label)
    var amount by mutableStateOf(amount)
}

private fun List<ReportItem>.toEdit() = map { EditLine(it.label, it.amount.removeSuffix(".00")) }

private fun SnapshotStateList<EditLine>.toItems() = filter { it.label.isNotBlank() }.map { ReportItem(it.label.trim(), it.amount.trim()) }

/**
 * The project's profit share report (the web project page's form): what the investors' money
 * bought, the selling amount and the local costs. The server works out the figures as it is typed.
 */
@Composable
fun ProfitReportScreen(
    session: Session,
    load: suspend () -> ProfitReportDetail,
    preview: suspend (ProfitReportInput) -> ReportFigures,
    save: suspend (ProfitReportInput) -> String?,
    /** Opens the confirm page, where the saved report can still be corrected before sharing (owner 2026-12-13). */
    onShare: () -> Unit,
    /** Opens the two-step account form (owner 2026-12-15). */
    onAccount: () -> Unit = onShare,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    val run = runner(actions) { reload++ }

    PageFrame(stringResource(R.string.pshare_title), session, onBack, art = "ill_profit_coins", info = stringResource(R.string.pshare_info)) {
        Loadable(load, onSignedOut, reloadKey = reload) { d ->
            ReportBody(d, actions.busy, preview, onSave = { input -> run { save(input) } }, onShare = if (d.canAccount) onAccount else onShare)
        }
    }
    ActionErrorDialog(actions)
}

@Composable
private fun ReportBody(
    d: ProfitReportDetail,
    busy: Boolean,
    preview: suspend (ProfitReportInput) -> ReportFigures,
    onSave: (ProfitReportInput) -> Unit,
    onShare: () -> Unit,
) {
    // The account form (owner 2026-12-15) takes the place of "Share profit" when the server offers it.
    val canGoOn = d.canAccount || d.canShare
    val goOnLabel = stringResource(if (d.canAccount) R.string.acct_make else R.string.settle_share)
    val purchase = remember(d) { mutableStateListOf<EditLine>().apply { addAll(d.report?.purchaseItems?.toEdit().orEmpty().ifEmpty { listOf(EditLine("", "")) }) } }
    val local = remember(d) { mutableStateListOf<EditLine>().apply { addAll(d.report?.localItems?.toEdit().orEmpty()) } }
    var machine by remember(d) { mutableStateOf(d.report?.machineName.orEmpty()) }
    var selling by remember(d) { mutableStateOf(d.report?.sellingAmount?.removeSuffix(".00").orEmpty()) }
    var figures by remember(d) { mutableStateOf(d.figures) }
    var working by remember { mutableStateOf(false) }

    fun input() = ProfitReportInput(machine.trim().ifBlank { null }, purchase.toItems(), selling.trim(), local.toItems())
    // What was loaded, in the same shape as what is typed, so "changed" means a real change.
    val loaded = remember(d) { input() }
    val typed = input()
    val changed = typed != loaded
    val sellingOk = selling.trim().toBigDecimalOrNull()?.let { it.signum() >= 0 } == true

    // Figures from the server, a moment after the typing stops (the app adds nothing up itself).
    LaunchedEffect(typed) {
        if (!changed) figures = d.figures
        if (!d.canEdit || !sellingOk || !changed) return@LaunchedEffect
        delay(600)
        working = true
        runCatching { preview(typed) }.onSuccess { figures = it }
        working = false
    }

    val deskRHead: @Composable () -> Unit = {
        BentoCard(Modifier.fillMaxWidth()) {
            Pills {
                when {
                    d.settled -> StatusPill(stringResource(R.string.pshare_settled), PillTone.Neutral)
                    d.report == null -> StatusPill(stringResource(R.string.settle_report_needed), PillTone.Amber)
                    else -> StatusPill(stringResource(R.string.settle_report_ready), PillTone.Lime)
                }
            }
            Text(projectTitle(d.code, d.name), fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
            Muted(listOfNotNull(d.group, d.company.takeIf { it.isNotBlank() }).joinToString(" · "))
            Line(stringResource(R.string.settle_period), dates(d.startDate, d.endDate).ifBlank { "—" })
            Line(stringResource(R.string.settle_invested), Money.full(d.invested, d.currency))
            Line(stringResource(R.string.pshare_investor_share), percent(d.investorSharePercent))
        }
    }
    val deskRFigures: @Composable () -> Unit = {
        FiguresCard(figures, d.currency, working)
    }
    val deskREdit: @Composable () -> Unit = {
        if (d.canEdit) {
            SoftSection(stringResource(R.string.pshare_machine))
            PlainField(machine, { if (it.length <= 255) machine = it }, hint = stringResource(R.string.pshare_machine_hint))
            LinesEditor(stringResource(R.string.pshare_purchase), stringResource(R.string.pshare_purchase_note), purchase, busy)
            SoftSection(stringResource(R.string.pshare_selling))
            MoneyField(selling) { selling = it }
            LinesEditor(stringResource(R.string.pshare_local), stringResource(R.string.pshare_local_note), local, busy)
            Buttons {
                InkButton(stringResource(R.string.pshare_save), onClick = { onSave(input()) }, enabled = !busy && sellingOk)
                if (canGoOn && !changed) {
                    TextButton(onClick = onShare, enabled = !busy) { Text(goOnLabel, color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
                }
            }
            if (canGoOn && changed) Muted(stringResource(R.string.pshare_save_first), maxLines = 3)
        } else if (d.report != null) {
            ReadOnlyLines(stringResource(R.string.pshare_purchase), d.report.purchaseItems, d.currency)
            ReadOnlyLines(stringResource(R.string.pshare_local), d.report.localItems, d.currency)
        } else {
            NoteBento(stringResource(R.string.pshare_no_permission))
        }
    }
    val deskRChange: @Composable () -> Unit = {
        // A made account nobody has been paid from can still be changed (owner 2026-12-15).
        if (!d.canEdit && d.canAccount) {
            Buttons { InkButton(stringResource(R.string.acct_change), onClick = onShare, enabled = !busy) }
        }
    }
    val deskRLines: @Composable () -> Unit = {
        if (d.lines.isNotEmpty()) {
            SoftSection(stringResource(R.string.pshare_lines))
            d.lines.forEach { line ->
                BentoCard(Modifier.fillMaxWidth()) {
                    Title(line.name)
                    Line(stringResource(R.string.settle_invested), Money.full(line.amount, d.currency))
                    Line(stringResource(R.string.pshare_lakhs), String.format(com.zamzamint.ims.platform.time.Locale.US, "%.2f", line.lakhs))
                    Line(stringResource(R.string.pshare_line_profit), Money.full(line.profit, d.currency))
                }
            }
        }
    }
    // Desktop (DESKTOP-WEB-PLAN.md): the record on the left, its figures and actions on the right.
    if (com.zamzamint.ims.ui.desktop.deskSplitFits()) {
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp)) {
            com.zamzamint.ims.ui.desktop.DeskSplit(
                sideWidth = 400.dp,
                main = {
                    deskRHead()
                    deskREdit()
                    deskRChange()
                    deskRLines()
                },
                side = {
                    deskRFigures()
                },
            )
            Spacer(Modifier.height(pageBottom()))
        }
    } else {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            deskRHead()
            deskRFigures()
            deskREdit()
            deskRChange()
            deskRLines()
            Spacer(Modifier.height(pageBottom()))
        }
    }
}

/** The worked-out figures, the rate per lakh first (what each investor's line is built from). */
@Composable
private fun FiguresCard(f: ReportFigures?, currency: String, working: Boolean) {
    if (f == null) {
        NoteBento(stringResource(R.string.pshare_figures_empty))
        return
    }
    BentoSummary(
        value = Money.full(f.ratePerLac.toString(), currency),
        label = stringResource(R.string.pshare_rate_label, percent(f.investorPercent)),
        icon = CeoIcons.Payments,
        stats = listOf(
            BentoStat(Money.short(f.net, currency), stringResource(R.string.net_profit), CeoIcons.Calculate, if ((f.net.toBigDecimalOrNull()?.signum() ?: 0) < 0) Pastel.Rose else Pastel.Mint),
            BentoStat(Money.short(f.pool, currency), stringResource(R.string.pshare_pool), CeoIcons.Payments, Pastel.Lime),
            BentoStat(percent(f.yearlyPercent), stringResource(R.string.pshare_yearly), CeoIcons.Description, Pastel.Sky),
        ),
    )
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(stringResource(R.string.pshare_figures), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, modifier = Modifier.weight(1f))
            if (working) CircularProgressIndicator(Modifier.width(18.dp).height(18.dp), color = Ims.Ink, strokeWidth = 2.dp)
        }
        Line(stringResource(R.string.pshare_purchase_total), Money.full(f.purchaseTotal, currency))
        Line(stringResource(R.string.pshare_selling), Money.full(f.selling, currency))
        Line(stringResource(R.string.pshare_gross, percent(f.grossPercent)), Money.full(f.gross, currency))
        Line(stringResource(R.string.pshare_local_total), Money.full(f.localTotal, currency))
        Line(stringResource(R.string.pshare_net, percent(f.netPercent)), Money.full(f.net, currency))
        Line(stringResource(R.string.pshare_pool_line, percent(f.investorPercent)), Money.full(f.pool, currency))
        Line(stringResource(R.string.pshare_cycle_days), f.cycleDays.toString())
        if ((f.loss.toBigDecimalOrNull()?.signum() ?: 0) > 0) {
            Text(stringResource(R.string.pshare_loss, Money.full(f.loss, currency)), color = Ims.Red, style = MaterialTheme.typography.bodyMedium)
        }
    }
}

@Composable
private fun LinesEditor(title: String, note: String, lines: SnapshotStateList<EditLine>, busy: Boolean) {
    SoftSection(title)
    Muted(note, maxLines = 3)
    lines.forEachIndexed { index, line ->
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            OutlinedTextField(
                value = line.label, onValueChange = { if (it.length <= 255) line.label = it },
                placeholder = { Text(stringResource(R.string.pshare_line_details)) },
                singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.weight(1.4f),
            )
            OutlinedTextField(
                value = line.amount, onValueChange = { line.amount = it.filter { ch -> ch.isDigit() || ch == '.' }.take(14) },
                prefix = { Text("৳") }, placeholder = { Text("0") },
                singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                shape = MaterialTheme.shapes.large, modifier = Modifier.weight(1f),
            )
            IconButton(onClick = { lines.removeAt(index) }, enabled = !busy) {
                Icon(CeoIcons.Close, contentDescription = stringResource(R.string.pshare_remove_line), tint = Ims.TextMuted)
            }
        }
    }
    if (lines.size < 50) {
        TextButton(onClick = { lines.add(EditLine("", "")) }, enabled = !busy) {
            Icon(CeoIcons.Add, contentDescription = null, tint = Ims.Ink)
            Spacer(Modifier.width(6.dp))
            Text(stringResource(R.string.pshare_add_line), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
        }
    }
}

@Composable
private fun ReadOnlyLines(title: String, items: List<ReportItem>, currency: String) {
    if (items.isEmpty()) return
    SoftSection(title)
    BentoCard(Modifier.fillMaxWidth()) {
        items.forEach { Line(it.label, Money.full(it.amount, currency)) }
    }
}
