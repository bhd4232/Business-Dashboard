package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.animation.AnimatedVisibility
import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.animation.Crossfade
import androidx.compose.animation.animateContentSize
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.animation.expandVertically
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.shrinkVertically
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.widthIn
import com.zamzamint.ims.ui.desktop.deskCentre
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Calculate
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Event
import androidx.compose.material.icons.rounded.Groups
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Sell
import androidx.compose.material.icons.automirrored.rounded.TrendingUp
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableDoubleStateOf
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshots.SnapshotStateList
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.FiguresReply
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.ProfitReportDetail
import com.zamzamint.ims.data.ProfitReportInput
import com.zamzamint.ims.data.ReportFigures
import com.zamzamint.ims.data.ReportItem
import com.zamzamint.ims.data.ReportLine
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.ShareReply
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.LimeAvatar
import com.zamzamint.ims.ui.components.LimeHighlightCard
import com.zamzamint.ims.ui.components.MetricTile
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.delay
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.time.Locale
import com.zamzamint.ims.platform.DecimalZero
import com.zamzamint.ims.platform.format
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * The settlement confirm page (owner, 2026-12-13): pressing "Share profit" on a finished
 * project, or "Confirm" on a draft settlement, first opens the project's profit share report
 * so every cost (machine price, unit price, freight, local expenses …) and the selling amount
 * can still be corrected. Gross and net profit, the investors' share, the rate per lakh and
 * each investor's profit are the server's (ProfitShareReportService), worked out again a
 * moment after the typing stops; the app adds nothing up. One lime button confirms: the
 * server saves the report and settles from it in one step.
 */

/** Which confirm this page is for. */
sealed interface ConfirmMode {
    /** "Share profit with investors" of a finished project: settled on the chosen day. */
    data object Share : ConfirmMode

    /** "Confirm" of a draft settlement: worked out again from the report on the draft's own day. */
    data object Draft : ConfirmMode
}

private class ConfirmLine(label: String, amount: String) {
    var label by mutableStateOf(label)
    var amount by mutableStateOf(amount)
}

private fun List<ReportItem>.toConfirmLines() = map { ConfirmLine(it.label, it.amount.removeSuffix(".00")) }

private fun SnapshotStateList<ConfirmLine>.toItems() = filter { it.label.isNotBlank() }.map { ReportItem(it.label.trim(), it.amount.trim()) }

/** The typed total of a list, only to show beside its heading (the server's total is in the figures). */
private fun SnapshotStateList<ConfirmLine>.typedTotal() = toItems().sumOfDecimal { it.amount.toBigDecimalOrNull() ?: com.zamzamint.ims.platform.DecimalZero }.toPlainString()

private fun isNegative(amount: String?) = (amount?.toBigDecimalOrNull()?.signum() ?: 0) < 0

private fun pct(value: Double) = if (value % 1.0 == 0.0) value.toLong().toString() + "%" else String.format(Locale.US, "%.2f%%", value)

/**
 * A number that glides to its new value (0.45 s) instead of jumping, so a changed cost is
 * felt in every figure below it. Works on doubles, so lakh and crore amounts stay exact.
 */
@Composable
private fun glide(amount: String?): String {
    val target = amount?.toDoubleOrNull() ?: 0.0
    var from by remember { mutableDoubleStateOf(target) }
    var to by remember { mutableDoubleStateOf(target) }
    val progress = remember { Animatable(1f) }
    LaunchedEffect(target) {
        if (target == to) return@LaunchedEffect
        from += (to - from) * progress.value
        to = target
        progress.snapTo(0f)
        progress.animateTo(1f, tween(450, easing = FastOutSlowInEasing))
    }
    val now = if (progress.value >= 1f) to else from + (to - from) * progress.value
    return String.format(Locale.US, "%.2f", now)
}

@Composable
fun SettleConfirmScreen(
    session: Session,
    mode: ConfirmMode,
    load: suspend () -> ProfitReportDetail,
    preview: suspend (ProfitReportInput) -> FiguresReply,
    submit: suspend (ProfitReportInput, String) -> ShareReply,
    onDone: (Long?) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var asking by remember { mutableStateOf(false) }
    var done by remember { mutableStateOf<Long?>(null) }
    var finished by remember { mutableStateOf(false) }
    val run = runner(actions) { asking = false; finished = true }
    LaunchedEffect(finished) { if (finished) onDone(done) }

    val title = stringResource(if (mode == ConfirmMode.Share) R.string.sconf_title_share else R.string.sconf_title_draft)
    PageFrame(title, session, onBack, info = stringResource(R.string.sconf_info)) {
        Loadable(load, onSignedOut) { d ->
            ConfirmBody(d, mode, actions.busy, preview, asking, onAsk = { asking = it }) { input, day ->
                run { submit(input, day).also { done = it.settlementId }.message }
            }
        }
    }
    ActionErrorDialog(actions)
}

@Composable
private fun ConfirmBody(
    d: ProfitReportDetail,
    mode: ConfirmMode,
    busy: Boolean,
    preview: suspend (ProfitReportInput) -> FiguresReply,
    asking: Boolean,
    onAsk: (Boolean) -> Unit,
    onSubmit: (ProfitReportInput, String) -> Unit,
) {
    val purchase = remember(d) { mutableStateListOf<ConfirmLine>().apply { addAll(d.report?.purchaseItems?.toConfirmLines().orEmpty().ifEmpty { listOf(ConfirmLine("", "")) }) } }
    val local = remember(d) { mutableStateListOf<ConfirmLine>().apply { addAll(d.report?.localItems?.toConfirmLines().orEmpty()) } }
    var machine by remember(d) { mutableStateOf(d.report?.machineName.orEmpty()) }
    var selling by remember(d) { mutableStateOf(d.report?.sellingAmount?.removeSuffix(".00").orEmpty()) }
    var figures by remember(d) { mutableStateOf(d.figures) }
    var lines by remember(d) { mutableStateOf(d.lines) }
    var working by remember { mutableStateOf(false) }
    var day by remember { mutableStateOf(LocalDate.now().toString()) }

    fun input() = ProfitReportInput(machine.trim().ifBlank { null }, purchase.toItems(), selling.trim(), local.toItems())
    val typed = input()
    val sellingOk = selling.trim().toBigDecimalOrNull()?.let { it.signum() >= 0 } == true
    val amountsOk = (purchase + local).all { it.amount.isBlank() || it.amount.trim().toBigDecimalOrNull() != null }
    val ready = sellingOk && amountsOk && figures != null && !working && !busy

    // The server's figures and lines, a moment after the typing stops.
    LaunchedEffect(typed) {
        if (!sellingOk || !amountsOk) return@LaunchedEffect
        if (typed == d.report && d.figures != null) {
            figures = d.figures; lines = d.lines; return@LaunchedEffect
        }
        delay(450)
        working = true
        runCatching { preview(typed) }.onSuccess { figures = it.figures; lines = it.lines }
        working = false
    }

    Box(Modifier.fillMaxSize()) {
        val deskCHeader: @Composable () -> Unit = {
            ProjectHeader(d, mode)
        }
        val deskCHero: @Composable () -> Unit = {
            HeroFigures(figures, d.currency, working)
        }
        val deskCCosts: @Composable () -> Unit = {
            CostCard(
                title = stringResource(R.string.sconf_costs), icon = CeoIcons.Inventory2, tone = Pastel.Peach,
                total = purchase.typedTotal(), currency = d.currency, lines = purchase, busy = busy,
                hint = stringResource(R.string.sconf_cost_hint),
            ) {
                OutlinedTextField(
                    value = machine, onValueChange = { if (it.length <= 255) machine = it },
                    label = { Text(stringResource(R.string.pshare_machine)) }, singleLine = true,
                    shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth(),
                )
            }
        }
        val deskCSelling: @Composable () -> Unit = {
            BentoCard(Modifier.fillMaxWidth()) {
                CardHeading(stringResource(R.string.pshare_selling), CeoIcons.Sell, Pastel.Mint, value = null)
                Spacer(Modifier.height(10.dp))
                MoneyField(selling) { selling = it }
                AnimatedVisibility(selling.isNotBlank() && !sellingOk) {
                    Text(stringResource(R.string.sconf_selling_wrong), color = Ims.Red, style = MaterialTheme.typography.bodyMedium, modifier = Modifier.padding(top = 6.dp))
                }
            }
        }
        val deskCLocal: @Composable () -> Unit = {
            CostCard(
                title = stringResource(R.string.pshare_local), icon = CeoIcons.LocalShipping, tone = Pastel.Sky,
                total = local.typedTotal(), currency = d.currency, lines = local, busy = busy,
                hint = stringResource(R.string.sconf_local_hint),
            )
        }
        val deskCInvestors: @Composable () -> Unit = {
            InvestorsCard(lines, d.currency, figures)
        }
        val deskCDay: @Composable () -> Unit = {
            if (mode == ConfirmMode.Share) {
                BentoCard(Modifier.fillMaxWidth()) {
                    CardHeading(stringResource(R.string.settle_day), CeoIcons.Event, Pastel.Lavender, value = null)
                    Spacer(Modifier.height(10.dp))
                    DateField(day) { day = it }
                }
            }
        }
        // Desktop (DESKTOP-WEB-PLAN.md): the record on the left, its figures and actions on the right.
        if (com.zamzamint.ims.ui.desktop.deskSplitFits()) {
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().padding(horizontal = 16.dp, vertical = 6.dp)) {
                com.zamzamint.ims.ui.desktop.DeskSplit(
                    sideWidth = 420.dp,
                    main = {
                        deskCHeader()
                        deskCCosts()
                        deskCSelling()
                        deskCLocal()
                        deskCDay()
                    },
                    side = {
                        deskCHero()
                        deskCInvestors()
                    },
                )
                Spacer(Modifier.height(150.dp + pageBottom()))
            }
        } else {
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                deskCHeader()
                deskCHero()
                deskCCosts()
                deskCSelling()
                deskCLocal()
                deskCInvestors()
                deskCDay()
                Spacer(Modifier.height(150.dp + pageBottom()))
            }
        }

        ConfirmBar(
            figures, d.currency, mode, enabled = ready,
            // Desktop: the bar sits under the figures column on the right.
            modifier = if (com.zamzamint.ims.ui.desktop.deskSplitFits()) Modifier.align(Alignment.BottomEnd).widthIn(max = 444.dp) else Modifier.align(Alignment.BottomCenter),
        ) { onAsk(true) }
    }

    if (asking) {
        val f = figures
        ConfirmDialog(
            stringResource(if (mode == ConfirmMode.Share) R.string.sconf_title_share else R.string.sconf_title_draft),
            stringResource(
                if (mode == ConfirmMode.Share) R.string.sconf_question_share else R.string.sconf_question_draft,
                Money.full(f?.net ?: "0", d.currency), Money.full(f?.pool ?: "0", d.currency), lines.size,
            ),
            stringResource(R.string.confirm), busy, onDismiss = { onAsk(false) },
        ) { onSubmit(input(), day) }
    }
}

@Composable
private fun ProjectHeader(d: ProfitReportDetail, mode: ConfirmMode) {
    BentoCard(Modifier.fillMaxWidth()) {
        Pills {
            if (mode == ConfirmMode.Draft) StatusPill(stringResource(R.string.sconf_draft_pill), PillTone.Amber)
            else StatusPill(stringResource(R.string.sconf_share_pill), PillTone.Lime)
            StatusPill(stringResource(R.string.sconf_investor_percent, pct(d.investorSharePercent)), PillTone.Neutral)
        }
        Spacer(Modifier.height(6.dp))
        Text(listOf(d.code, d.name).filter { it.isNotBlank() }.joinToString(" — "), fontSize = 21.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
        Muted(listOfNotNull(d.group, d.company.takeIf { it.isNotBlank() }).joinToString(" · "))
        Spacer(Modifier.height(4.dp))
        Line(stringResource(R.string.settle_period), dates(d.startDate, d.endDate).ifBlank { "—" })
        Line(stringResource(R.string.settle_invested), Money.full(d.invested, d.currency))
    }
}

/** The lime hero (what the investors get) and three small tiles, every number gliding to its new value. */
@Composable
private fun HeroFigures(f: ReportFigures?, currency: String, working: Boolean) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        LimeHighlightCard(Modifier.fillMaxWidth(), padding = PaddingValues(horizontal = 18.dp, vertical = 18.dp)) {
            Column(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        stringResource(R.string.sconf_investors_get, pct(f?.investorPercent ?: 0.0)),
                        fontSize = 15.sp, fontWeight = FontWeight.Bold, color = Ims.Ink.copy(alpha = 0.8f), modifier = Modifier.weight(1f),
                    )
                    Crossfade(working, label = "working") { busy ->
                        if (busy) CircularProgressIndicator(Modifier.size(20.dp), color = Ims.Ink, strokeWidth = 2.dp)
                        else PastelBadge(CeoIcons.Calculate, Pastel.Lime, 32.dp)
                    }
                }
                Spacer(Modifier.height(4.dp))
                val pool = Money.full(glide(f?.pool), currency)
                Text(pool, fontSize = if (pool.length > 13) 30.sp else 36.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Spacer(Modifier.height(10.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    WhiteFact(stringResource(R.string.net_profit), Money.full(glide(f?.net), currency), red = isNegative(f?.net), modifier = Modifier.weight(1f))
                    WhiteFact(stringResource(R.string.settle_rate_per_lakh), Money.full(glide(f?.ratePerLac?.toString()), currency), modifier = Modifier.weight(1f))
                }
            }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            MetricTile(Money.short(glide(f?.gross), currency), stringResource(R.string.sconf_gross, pct(f?.grossPercent ?: 0.0)), CeoIcons.TrendingUp, Pastel.Mint, Modifier.weight(1f), inline = false)
            MetricTile(Money.short(glide(f?.localTotal), currency), stringResource(R.string.sconf_local_short), CeoIcons.LocalShipping, Pastel.Sky, Modifier.weight(1f), inline = false)
            MetricTile(Money.short(glide(f?.net), currency), stringResource(R.string.sconf_net, pct(f?.netPercent ?: 0.0)), CeoIcons.Calculate, if (isNegative(f?.net)) Pastel.Rose else Pastel.Lime, Modifier.weight(1f), inline = false)
        }
        AnimatedVisibility(isNegative(f?.net), enter = fadeIn() + expandVertically(), exit = fadeOut() + shrinkVertically()) {
            NoteBento(stringResource(R.string.pshare_loss, Money.full(f?.loss ?: "0", currency)))
        }
    }
}

/** A small frosted white fact inside the lime hero. */
@Composable
private fun WhiteFact(label: String, value: String, modifier: Modifier = Modifier, red: Boolean = false) {
    Column(
        modifier
            .background(Color.White.copy(alpha = 0.72f), RoundedCornerShape(18.dp))
            .border(1.dp, Color.White, RoundedCornerShape(18.dp))
            .padding(horizontal = 12.dp, vertical = 10.dp),
    ) {
        Text(label, fontSize = 12.5.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Text(value, fontSize = 16.sp, fontWeight = FontWeight.ExtraBold, color = if (red) Ims.Red else Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun CardHeading(title: String, icon: androidx.compose.ui.graphics.vector.ImageVector, tone: Pastel, value: String?) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        PastelBadge(icon, tone, 38.dp)
        Spacer(Modifier.width(10.dp))
        Text(title, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (value != null) Text(value, fontWeight = FontWeight.ExtraBold, fontSize = 15.sp, color = Ims.Ink)
    }
}

/** One editable list (purchase or local costs) as a soft card: heading with its typed total, a row per line, "+ Add a line". */
@Composable
private fun CostCard(
    title: String,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    tone: Pastel,
    total: String,
    currency: String,
    lines: SnapshotStateList<ConfirmLine>,
    busy: Boolean,
    hint: String,
    top: (@Composable () -> Unit)? = null,
) {
    BentoCard(Modifier.fillMaxWidth().animateContentSize(spring(stiffness = Spring.StiffnessMediumLow))) {
        CardHeading(title, icon, tone, Money.full(glide(total), currency))
        Spacer(Modifier.height(10.dp))
        if (top != null) {
            top()
            Spacer(Modifier.height(8.dp))
        }
        lines.forEachIndexed { index, line ->
            Row(Modifier.padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(
                    value = line.label, onValueChange = { if (it.length <= 255) line.label = it },
                    placeholder = { Text(if (index == 0) hint else stringResource(R.string.pshare_line_details), maxLines = 1, overflow = TextOverflow.Ellipsis) },
                    singleLine = true, shape = MaterialTheme.shapes.large, modifier = Modifier.weight(1.35f),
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
            Spacer(Modifier.height(6.dp))
            TintPillButton("+ " + stringResource(R.string.pshare_add_line), onClick = { lines.add(ConfirmLine("", "")) }, tone = tone, enabled = !busy)
        }
    }
}

/** Each investor's profit at the worked-out rate, updating with the figures. */
@Composable
private fun InvestorsCard(lines: List<ReportLine>, currency: String, f: ReportFigures?) {
    BentoCard(Modifier.fillMaxWidth().animateContentSize()) {
        CardHeading(stringResource(R.string.sconf_investors), CeoIcons.Groups, Pastel.Lavender, value = lines.size.toString())
        if (lines.isEmpty()) {
            Spacer(Modifier.height(8.dp))
            Muted(stringResource(if (f == null) R.string.sconf_investors_wait else R.string.sconf_investors_none), maxLines = 3)
        }
        lines.forEach { line ->
            Spacer(Modifier.height(10.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                LimeAvatar(line.name, 40.dp)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(line.name, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(
                        stringResource(R.string.sconf_investor_line, Money.full(line.amount, currency), String.format(Locale.US, "%.2f", line.lakhs)),
                        style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                    )
                }
                Spacer(Modifier.width(8.dp))
                Text(Money.full(glide(line.profit), currency), fontWeight = FontWeight.ExtraBold, fontSize = 16.sp, color = Ims.LimeDeep)
            }
        }
    }
}

/** The pinned frosted bar: what the investors get, and the one lime confirm button. */
@Composable
private fun ConfirmBar(f: ReportFigures?, currency: String, mode: ConfirmMode, enabled: Boolean, modifier: Modifier = Modifier, onClick: () -> Unit) {
    Box(
        modifier
            .fillMaxWidth()
            .padding(start = 12.dp, end = 12.dp, bottom = 12.dp)
            .navigationBarsPadding()
            .padding(bottom = pageBottom() - 48.dp),
    ) {
        Row(
            Modifier
                .fillMaxWidth()
                .shadow(18.dp, RoundedCornerShape(28.dp), ambientColor = Color.Black.copy(alpha = 0.12f), spotColor = Color.Black.copy(alpha = 0.12f))
                .background(Color.White.copy(alpha = 0.96f), RoundedCornerShape(28.dp))
                .border(1.dp, Color.White, RoundedCornerShape(28.dp))
                .padding(horizontal = 16.dp, vertical = 12.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.sconf_bar_label), fontSize = 12.5.sp, color = Ims.TextMuted, maxLines = 1)
                Text(Money.full(glide(f?.pool), currency), fontSize = 18.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Spacer(Modifier.width(10.dp))
            LimeActionButton(
                stringResource(if (mode == ConfirmMode.Share) R.string.sconf_button_share else R.string.sconf_button_draft),
                onClick = onClick, enabled = enabled, compact = true,
            )
        }
    }
}

// ================================================================ The account form (owner 2026-12-15)

/*
 * The web project page's "Make the account" / "Change the account" on the phone: one form in
 * two steps. Step 1 is the gross profit (cost up to arrival in Bangladesh and the selling
 * amount), step 2 the net profit (expenses in Bangladesh and the account date), with the
 * investors' share and each investor's profit. Every figure is the server's, worked out a moment
 * after the typing stops. "Save the account" makes it as a draft to check ("Show to the
 * investors" is on the settlement page); until someone is paid the same form changes it, and an
 * account the investors already see stays shown.
 */
@Composable
fun AccountFormScreen(
    session: Session,
    load: suspend () -> ProfitReportDetail,
    preview: suspend (ProfitReportInput) -> FiguresReply,
    submit: suspend (ProfitReportInput, String) -> com.zamzamint.ims.data.AccountReply,
    onDone: (Long?) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var asking by remember { mutableStateOf(false) }
    var done by remember { mutableStateOf<Long?>(null) }
    var finished by remember { mutableStateOf(false) }
    val run = runner(actions) { asking = false; finished = true }
    LaunchedEffect(finished) { if (finished) onDone(done) }

    PageFrame(stringResource(R.string.acct_title), session, onBack, info = stringResource(R.string.acct_info)) {
        Loadable(load, onSignedOut) { d ->
            AccountBody(d, actions.busy, preview, asking, onAsk = { asking = it }) { input, day ->
                run { submit(input, day).also { done = it.settlementId }.message }
            }
        }
    }
    ActionErrorDialog(actions)
}

@Composable
private fun AccountBody(
    d: ProfitReportDetail,
    busy: Boolean,
    preview: suspend (ProfitReportInput) -> FiguresReply,
    asking: Boolean,
    onAsk: (Boolean) -> Unit,
    onSave: (ProfitReportInput, String) -> Unit,
) {
    val purchase = remember(d) { mutableStateListOf<ConfirmLine>().apply { addAll(d.report?.purchaseItems?.toConfirmLines().orEmpty().ifEmpty { listOf(ConfirmLine("", "")) }) } }
    val local = remember(d) { mutableStateListOf<ConfirmLine>().apply { addAll(d.report?.localItems?.toConfirmLines().orEmpty()) } }
    var machine by remember(d) { mutableStateOf(d.report?.machineName.orEmpty()) }
    var selling by remember(d) { mutableStateOf(d.report?.sellingAmount?.removeSuffix(".00").orEmpty()) }
    var figures by remember(d) { mutableStateOf(d.figures) }
    var lines by remember(d) { mutableStateOf(d.lines) }
    var working by remember { mutableStateOf(false) }
    var day by remember(d) { mutableStateOf(d.accountDay ?: LocalDate.now().toString()) }
    var step by remember { mutableIntStateOf(1) }
    val scroll = rememberScrollState()

    fun input() = ProfitReportInput(machine.trim().ifBlank { null }, purchase.toItems(), selling.trim(), local.toItems())
    val typed = input()
    val sellingOk = selling.trim().toBigDecimalOrNull()?.let { it.signum() >= 0 } == true
    val grossAmountsOk = purchase.all { it.amount.isBlank() || it.amount.trim().toBigDecimalOrNull() != null }
    val amountsOk = grossAmountsOk && local.all { it.amount.isBlank() || it.amount.trim().toBigDecimalOrNull() != null }
    val grossReady = sellingOk && grossAmountsOk
    val ready = sellingOk && amountsOk && figures != null && !working && !busy
    val shown = d.account?.status == "confirmed"

    // The server's figures and lines, a moment after the typing stops (the app adds nothing up).
    LaunchedEffect(typed) {
        if (!sellingOk || !amountsOk) return@LaunchedEffect
        if (typed == d.report && d.figures != null) {
            figures = d.figures; lines = d.lines; return@LaunchedEffect
        }
        delay(450)
        working = true
        runCatching { preview(typed) }.onSuccess { figures = it.figures; lines = it.lines }
        working = false
    }
    // A new step starts at its top; Back on the phone goes from step 2 to step 1.
    LaunchedEffect(step) { scroll.animateScrollTo(0) }
    com.zamzamint.ims.platform.PlatformBackHandler(enabled = step == 2) { step = 1 }

    Box(Modifier.fillMaxSize()) {
        Column(
            Modifier.fillMaxSize().verticalScroll(scroll).imePadding().deskCentre(com.zamzamint.ims.ui.desktop.CeoReadingWidth).padding(horizontal = 16.dp, vertical = 6.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            AccountHeader(d)
            AccountSteps(step, canGoNet = grossReady && !busy) { step = it }
            Crossfade(step, label = "account-step") { current ->
                Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
                    if (current == 1) {
                        CostCard(
                            title = stringResource(R.string.acct_costs), icon = CeoIcons.Inventory2, tone = Pastel.Peach,
                            total = purchase.typedTotal(), currency = d.currency, lines = purchase, busy = busy,
                            hint = stringResource(R.string.sconf_cost_hint),
                        ) {
                            OutlinedTextField(
                                value = machine, onValueChange = { if (it.length <= 255) machine = it },
                                label = { Text(stringResource(R.string.pshare_machine)) }, singleLine = true,
                                shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth(),
                            )
                        }
                        BentoCard(Modifier.fillMaxWidth()) {
                            CardHeading(stringResource(R.string.acct_selling), CeoIcons.Sell, Pastel.Mint, value = null)
                            Spacer(Modifier.height(10.dp))
                            MoneyField(selling) { selling = it }
                            AnimatedVisibility(selling.isNotBlank() && !sellingOk) {
                                Text(stringResource(R.string.sconf_selling_wrong), color = Ims.Red, style = MaterialTheme.typography.bodyMedium, modifier = Modifier.padding(top = 6.dp))
                            }
                        }
                        GrossFigures(figures, d.currency)
                    } else {
                        CostCard(
                            title = stringResource(R.string.acct_local), icon = CeoIcons.LocalShipping, tone = Pastel.Sky,
                            total = local.typedTotal(), currency = d.currency, lines = local, busy = busy,
                            hint = stringResource(R.string.acct_local_hint),
                        )
                        BentoCard(Modifier.fillMaxWidth()) {
                            CardHeading(stringResource(R.string.acct_date), CeoIcons.Event, Pastel.Lavender, value = null)
                            Spacer(Modifier.height(10.dp))
                            DateField(day) { day = it }
                        }
                        HeroFigures(figures, d.currency, working)
                        InvestorsCard(lines, d.currency, figures)
                    }
                }
            }
            Spacer(Modifier.height(150.dp + pageBottom()))
        }

        AccountBar(
            figures, d.currency, step,
            enabled = if (step == 1) grossReady && !busy else ready,
            modifier = Modifier.align(Alignment.BottomCenter).deskBarWidth(),
        ) {
            when {
                step == 1 -> step = 2
                shown -> onAsk(true)
                else -> onSave(input(), day)
            }
        }
    }

    // Changing an account the investors already see is asked first; a new or draft one is only saved.
    if (asking) {
        val f = figures
        ConfirmDialog(
            stringResource(R.string.acct_change),
            stringResource(R.string.acct_change_shown_q, Money.full(f?.net ?: "0", d.currency), Money.full(f?.pool ?: "0", d.currency)),
            stringResource(R.string.acct_save), busy, onDismiss = { onAsk(false) },
        ) { onSave(input(), day) }
    }
}

/** The project and where its account stands: new, a draft not shown yet, or shown to the investors. */
@Composable
private fun AccountHeader(d: ProfitReportDetail) {
    BentoCard(Modifier.fillMaxWidth()) {
        Pills {
            when (d.account?.status) {
                null -> StatusPill(stringResource(R.string.acct_new_pill), PillTone.Lime)
                "confirmed" -> StatusPill(stringResource(R.string.acct_shown_pill), PillTone.Lime)
                else -> StatusPill(stringResource(R.string.acct_draft_pill), PillTone.Amber)
            }
            StatusPill(stringResource(R.string.sconf_investor_percent, pct(d.investorSharePercent)), PillTone.Neutral)
        }
        Spacer(Modifier.height(6.dp))
        Text(listOf(d.code, d.name).filter { it.isNotBlank() }.joinToString(" — "), fontSize = 21.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
        Muted(listOfNotNull(d.group, d.company.takeIf { it.isNotBlank() }).joinToString(" · "))
        Spacer(Modifier.height(4.dp))
        Line(stringResource(R.string.settle_period), dates(d.startDate, d.endDate).ifBlank { "—" })
        Line(stringResource(R.string.settle_invested), Money.full(d.invested, d.currency))
    }
}

/** The two steps as soft tabs, like the web's wizard: a lime tick on a finished step; step 2 opens once step 1 is filled. */
@Composable
private fun AccountSteps(step: Int, canGoNet: Boolean, onStep: (Int) -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(horizontal = 10.dp, vertical = 10.dp)) {
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
            StepChip(1, stringResource(R.string.acct_step_gross), active = step == 1, done = step > 1, enabled = true, modifier = Modifier.weight(1f)) { onStep(1) }
            StepChip(2, stringResource(R.string.acct_step_net), active = step == 2, done = false, enabled = canGoNet, modifier = Modifier.weight(1f)) { onStep(2) }
        }
    }
}

@Composable
private fun StepChip(number: Int, label: String, active: Boolean, done: Boolean, enabled: Boolean, modifier: Modifier = Modifier, onClick: () -> Unit) {
    val shape = RoundedCornerShape(18.dp)
    Row(
        modifier
            .background(if (active) Ims.Lime.copy(alpha = 0.22f) else Color.Transparent, shape)
            .border(1.dp, if (active) Ims.LimeDeep.copy(alpha = 0.35f) else Color.Transparent, shape)
            .clickable(enabled = enabled && !active, onClick = onClick)
            .padding(horizontal = 8.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            Modifier
                .size(30.dp)
                .background(if (done) Ims.LimeDeep else Color.White, CircleShape)
                .border(1.5.dp, if (active || done) Ims.LimeDeep else Ims.TextMuted.copy(alpha = 0.4f), CircleShape),
            contentAlignment = Alignment.Center,
        ) {
            if (done) Icon(CeoIcons.Check, contentDescription = null, tint = Color.White, modifier = Modifier.size(18.dp))
            else Text(Money.digits("0$number"), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = if (active) Ims.LimeDeep else Ims.TextMuted)
        }
        Spacer(Modifier.width(8.dp))
        Text(
            label, fontSize = 12.5.sp, lineHeight = 15.sp, maxLines = 3, overflow = TextOverflow.Ellipsis,
            fontWeight = if (active) FontWeight.Bold else FontWeight.Medium,
            color = if (active) Ims.Ink else if (enabled) Ims.Ink.copy(alpha = 0.7f) else Ims.TextMuted,
        )
    }
}

/** Step 1's figures: the cost up to arrival, the selling amount and the gross profit, each gliding to its new value. */
@Composable
private fun GrossFigures(f: ReportFigures?, currency: String) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        LimeHighlightCard(Modifier.fillMaxWidth(), padding = PaddingValues(horizontal = 18.dp, vertical = 18.dp)) {
            Column(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.acct_gross), fontSize = 15.sp, fontWeight = FontWeight.Bold, color = Ims.Ink.copy(alpha = 0.8f), modifier = Modifier.weight(1f))
                    PastelBadge(CeoIcons.TrendingUp, Pastel.Lime, 32.dp)
                }
                Spacer(Modifier.height(4.dp))
                val gross = Money.full(glide(f?.gross), currency)
                Text(gross, fontSize = if (gross.length > 13) 30.sp else 36.sp, fontWeight = FontWeight.ExtraBold, color = if (isNegative(f?.gross)) Ims.Red else Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Spacer(Modifier.height(10.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    WhiteFact(stringResource(R.string.acct_costs), Money.full(glide(f?.purchaseTotal), currency), modifier = Modifier.weight(1f))
                    WhiteFact(stringResource(R.string.acct_selling), Money.full(glide(f?.selling), currency), modifier = Modifier.weight(1f))
                }
            }
        }
    }
}

/** The pinned frosted bar: step 1 shows the gross profit and "Next", step 2 what the investors get and "Save the account". */
@Composable
private fun AccountBar(f: ReportFigures?, currency: String, step: Int, enabled: Boolean, modifier: Modifier = Modifier, onClick: () -> Unit) {
    Box(
        modifier
            .fillMaxWidth()
            .padding(start = 12.dp, end = 12.dp, bottom = 12.dp)
            .navigationBarsPadding()
            .padding(bottom = pageBottom() - 48.dp),
    ) {
        Row(
            Modifier
                .fillMaxWidth()
                .shadow(18.dp, RoundedCornerShape(28.dp), ambientColor = Color.Black.copy(alpha = 0.12f), spotColor = Color.Black.copy(alpha = 0.12f))
                .background(Color.White.copy(alpha = 0.96f), RoundedCornerShape(28.dp))
                .border(1.dp, Color.White, RoundedCornerShape(28.dp))
                .padding(horizontal = 16.dp, vertical = 12.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Column(Modifier.weight(1f)) {
                Text(stringResource(if (step == 1) R.string.acct_gross else R.string.sconf_bar_label), fontSize = 12.5.sp, color = Ims.TextMuted, maxLines = 1)
                Text(Money.full(glide(if (step == 1) f?.gross else f?.pool), currency), fontSize = 18.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Spacer(Modifier.width(10.dp))
            LimeActionButton(stringResource(if (step == 1) R.string.acct_next else R.string.acct_save), onClick = onClick, enabled = enabled, compact = true)
        }
    }
}

/** On a desktop the pinned bar is no wider than the page it belongs to. */
@Composable
private fun Modifier.deskBarWidth(): Modifier =
    if (com.zamzamint.ims.ui.desktop.isDesktop()) this.widthIn(max = com.zamzamint.ims.ui.desktop.CeoReadingWidth) else this
