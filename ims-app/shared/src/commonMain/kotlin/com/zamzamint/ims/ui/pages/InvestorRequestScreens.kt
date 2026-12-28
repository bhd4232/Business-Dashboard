package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.ui.desktop.InvestorButtonWidth
import com.zamzamint.ims.ui.desktop.InvestorGridRow
import com.zamzamint.ims.ui.desktop.investorMaxWidth
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import androidx.compose.foundation.layout.widthIn
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.material.icons.rounded.CalendarMonth
import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.clickable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.BusinessRow
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.MyRequestRow
import com.zamzamint.ims.data.NewInvestorRequest
import com.zamzamint.ims.data.RequestOptions
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.NewPill
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.platform.nowMillis

/*
 * Investor Portal phase 2 (docs/mobile-app/ARCHITECTURE.md I12, I7): My
 * businesses and Requests. The ERP decides everything — which kinds of
 * request this person may send, every choice, and whether it is accepted —
 * with the same InvestorRequestService as the web portal. Money is shown per
 * company in its own currency, never added across companies here.
 */

// ---------------------------------------------------------------- I12 My businesses

@Composable
fun MyBusinessesScreen(session: Session, load: suspend () -> List<BusinessRow>, onSignedOut: () -> Unit, onBack: () -> Unit) {
    PageFrame(stringResource(R.string.my_businesses_title), session, onBack) {
        Loadable(load, onSignedOut) { rows ->
            val cols = desktopColumns()
            LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item {
                    BentoSummary(
                        value = rows.size.toString(),
                        label = stringResource(R.string.my_businesses_title),
                        icon = CeoIcons.Business,
                        modifier = Modifier.padding(top = 4.dp),
                        stats = listOf(
                            BentoStat(rows.count { it.investor }.toString(), stringResource(R.string.business_as_investor), CeoIcons.Savings, Pastel.Mint),
                            BentoStat(rows.count { it.partner }.toString(), stringResource(R.string.business_as_partner), CeoIcons.Handshake, Pastel.Lavender),
                        ),
                    )
                }
                if (rows.isEmpty()) item { SoftEmpty() }
                // Desktop: the businesses as a grid of cards (DESKTOP-WEB-PLAN.md §4).
                if (cols > 1) items(rows.chunked(cols)) { row -> InvestorGridRow(row, cols, 12.dp) { b -> BusinessCard(b) } }
                else items(rows, key = { it.companyId }) { b -> BusinessCard(b) }
                item { Spacer(Modifier.height(pageBottom())) }
            }
        }
    }
}

@Composable
private fun BusinessCard(b: BusinessRow) {
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.Business, if (b.current) Pastel.Lime else Pastel.Sky, 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(b.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                Text(b.currency, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
            }
        }
        Spacer(Modifier.height(10.dp))
        if (b.investor) {
            Line(stringResource(R.string.capital_at_work), Money.full(b.capitalAtWork, b.currency))
            Line(stringResource(R.string.business_total_invested), Money.full(b.totalInvested, b.currency))
            Line(stringResource(R.string.profit_received), Money.full(b.profitReceived, b.currency))
            Line(stringResource(R.string.profit_pending), Money.full(b.profitPending, b.currency))
        }
        if (b.partner) Line(stringResource(R.string.business_commission_due), Money.full(b.commissionDue, b.currency))
    }
}

// ---------------------------------------------------------------- I7 Requests

@Composable
fun MyRequestsScreen(
    session: Session,
    load: suspend () -> List<MyRequestRow>,
    onCancel: suspend (company: Long, id: Long) -> String?,
    onNew: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var cancelling by remember { mutableStateOf<MyRequestRow?>(null) }
    val actions = rememberActions()
    val run = runner(actions) { cancelling = null; reload++ }

    PageFrame(stringResource(R.string.my_requests_title), session, onBack, action = { NewPill(stringResource(R.string.request_new), onNew) }) {
        Loadable(load, onSignedOut, reloadKey = reload) { rows ->
            val cols = desktopColumns()
            LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item {
                    BentoSummary(
                        value = rows.size.toString(),
                        label = stringResource(R.string.my_requests_title),
                        icon = CeoIcons.Forum,
                        modifier = Modifier.padding(top = 4.dp),
                        stats = listOf(
                            BentoStat(rows.count { it.status == "pending" }.toString(), stringResource(R.string.stat_waiting), CeoIcons.HourglassTop, Pastel.Amber),
                            BentoStat(rows.count { it.status == "approved" }.toString(), stringResource(R.string.request_approved), CeoIcons.CheckCircle, Pastel.Mint),
                            BentoStat(rows.count { it.status == "rejected" }.toString(), stringResource(R.string.request_rejected), CeoIcons.Cancel, Pastel.Rose),
                        ),
                    )
                }
                if (rows.isEmpty()) item { SoftEmpty() }
                if (cols > 1) {
                    items(rows.chunked(cols)) { row -> InvestorGridRow(row, cols, 12.dp) { r -> RequestCard(r, busy = actions.busy) { cancelling = r } } }
                } else {
                    items(rows, key = { "${it.companyId}-${it.id}" }) { r ->
                        RequestCard(r, busy = actions.busy) { cancelling = r }
                    }
                }
                item { Spacer(Modifier.height(pageBottom())) }
            }
        }
    }

    cancelling?.let { r ->
        ConfirmDialog(
            title = stringResource(R.string.request_cancel_title),
            text = r.typeLabel,
            confirmText = stringResource(R.string.request_cancel),
            busy = actions.busy,
            onDismiss = { cancelling = null },
        ) { run { onCancel(r.companyId, r.id) } }
    }
    ActionErrorDialog(actions)
}

@Composable
private fun RequestCard(r: MyRequestRow, busy: Boolean, onCancel: () -> Unit) {
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.Top) {
            Column(Modifier.weight(1f)) {
                Text(r.typeLabel.ifBlank { r.type }, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                Text(
                    listOfNotNull(r.about.takeIf { it.isNotBlank() }, r.company.takeIf { it.isNotBlank() }, r.createdAt).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall,
                    color = Ims.TextMuted,
                )
            }
            StatusPill(
                r.statusLabel.ifBlank { r.status },
                when (r.status) { "approved" -> PillTone.Lime; "rejected" -> PillTone.Red; "cancelled" -> PillTone.Neutral; else -> PillTone.Amber },
            )
        }
        r.amount?.let {
            Spacer(Modifier.height(8.dp))
            Line(stringResource(R.string.request_amount), Money.full(it, r.currency))
        }
        r.answer?.takeIf { it.isNotBlank() }?.let {
            Spacer(Modifier.height(8.dp))
            Text(stringResource(R.string.my_request_answer) + ": " + it, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
        }
        if (r.canCancel) {
            Spacer(Modifier.height(10.dp))
            TintPillButton(stringResource(R.string.request_cancel), onClick = onCancel, tone = Pastel.Rose, enabled = !busy)
        }
    }
}

// ---------------------------------------------------------------- I7 New request

@Composable
fun NewRequestScreen(
    session: Session,
    loadOptions: suspend () -> RequestOptions,
    onSend: suspend (NewInvestorRequest) -> String?,
    onSent: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    val run = runner(actions, onSent)

    PageFrame(stringResource(R.string.request_new), session, onBack) {
        Loadable(loadOptions, onSignedOut) { opts ->
            var type by remember { mutableStateOf(opts.types.firstOrNull()?.key.orEmpty()) }
            var target by remember { mutableStateOf("") }
            var amount by remember { mutableStateOf("") }
            var method by remember { mutableStateOf("") }
            var reference by remember { mutableStateOf("") }
            // The day the money was sent: today unless changed with the calendar (INV-007).
            var sentOn by remember { mutableStateOf(com.zamzamint.ims.platform.time.LocalDate.now().toString()) }
            var payout by remember { mutableStateOf("") }
            var election by remember { mutableStateOf("") }
            var nextTarget by remember { mutableStateOf("") }
            var message by remember { mutableStateOf("") }

            val isTopUp = type == "top_up"
            val isWithdrawal = type == "withdrawal" || type == "emergency_withdrawal"
            val isReinvest = type == "reinvest"
            val needsNext = isReinvest && (election == "reinvest" || election == "partial_reinvest")
            // Keeping part of the profit in the group also asks how much (owner 2026-12-15).
            val needsAmount = isTopUp || (isReinvest && (election == "partial_reinvest" || election == "partial_keep"))
            val keeps = isReinvest && (election == "keep" || election == "partial_keep")
            // Reinvested money stays in the payout's own company (same rule as the web form).
            val payoutCompany = payout.substringBefore(':', "")
            val nextChoices = opts.targets.filter { it.key.substringBefore(':') == payoutCompany }

            // With only one choice it is already chosen, so Send is not greyed out for no clear reason (INV-007).
            LaunchedEffect(type) {
                when {
                    isTopUp && opts.targets.size == 1 -> target = opts.targets.first().key
                    isWithdrawal && opts.withdrawalTargets.size == 1 -> target = opts.withdrawalTargets.first().key
                    isReinvest && opts.payouts.size == 1 -> payout = opts.payouts.first().key
                }
            }

            val ready = type.isNotBlank() && when {
                isTopUp -> target.isNotBlank() && amount.isNotBlank() && method.isNotBlank()
                isWithdrawal -> target.isNotBlank()
                isReinvest -> payout.isNotBlank() && election.isNotBlank() && (!needsNext || nextTarget.isNotBlank()) && (!needsAmount || amount.isNotBlank())
                else -> message.isNotBlank()
            }

            val desk = isDesktop()
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).investorMaxWidth(desk).padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                if (opts.types.isEmpty()) {
                    SoftEmpty()
                    return@Column
                }
                FormSection(stringResource(R.string.request_what_about)) {
                    PickList(opts.types, type) { type = it; target = ""; payout = ""; election = ""; nextTarget = ""; amount = "" }
                }
                if (isTopUp) {
                    FormSection(stringResource(R.string.request_group)) { PickList(opts.targets, target) { target = it } }
                    FormSection(stringResource(R.string.request_amount)) { MoneyField(amount) { amount = it } }
                    FormSection(stringResource(R.string.request_how_sent)) { ChipPick(opts.paymentMethods, method) { method = it } }
                    FormSection(stringResource(R.string.request_reference)) { PlainField(reference, { reference = it.take(100) }) }
                    FormSection(stringResource(R.string.request_sent_on)) { DateField(sentOn) { sentOn = it } }
                    NoteBento(stringResource(R.string.request_topup_note))
                }
                if (isWithdrawal) {
                    FormSection(stringResource(R.string.request_group)) { PickList(opts.withdrawalTargets, target) { target = it } }
                    NoteBento(stringResource(if (type == "withdrawal") R.string.request_withdrawal_note else R.string.request_emergency_note))
                }
                if (isReinvest) {
                    FormSection(stringResource(R.string.request_payout)) { PickList(opts.payouts, payout) { payout = it; nextTarget = "" } }
                    FormSection(stringResource(R.string.request_your_choice)) { ChipPick(opts.elections, election) { election = it } }
                    if (needsNext) FormSection(stringResource(R.string.request_reinvest_into)) { PickList(nextChoices, nextTarget) { nextTarget = it } }
                    if (needsAmount) FormSection(stringResource(R.string.request_amount)) { MoneyField(amount) { amount = it } }
                    if (keeps) NoteBento(stringResource(R.string.request_keep_note))
                }
                FormSection(stringResource(if (type == "support") R.string.request_your_question else R.string.my_request_note)) {
                    PlainField(message, { message = it.take(2000) }, minLines = 3)
                }
                LimeActionButton(
                    stringResource(R.string.request_send),
                    onClick = {
                        run {
                            onSend(
                                NewInvestorRequest(
                                    type = type,
                                    target = target.ifBlank { null },
                                    amount = amount.trim().ifBlank { null }.takeIf { needsAmount },
                                    paymentMethod = method.ifBlank { null }.takeIf { isTopUp },
                                    paymentReference = reference.trim().ifBlank { null }.takeIf { isTopUp },
                                    sentOn = sentOn.trim().ifBlank { null }.takeIf { isTopUp },
                                    settlementPayoutId = payout.ifBlank { null }.takeIf { isReinvest },
                                    election = election.ifBlank { null }.takeIf { isReinvest },
                                    nextTarget = nextTarget.ifBlank { null }.takeIf { needsNext },
                                    message = message.trim().ifBlank { null },
                                ),
                            )
                        }
                    },
                    modifier = if (desk) Modifier.align(Alignment.End).widthIn(max = InvestorButtonWidth).fillMaxWidth() else Modifier.fillMaxWidth(),
                    enabled = ready && !actions.busy,
                )
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    ActionErrorDialog(actions)
}

@Composable
internal fun FormSection(title: String, content: @Composable () -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Text(title, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink)
        content()
    }
}

/** A vertical list of choices (labels can be long); the chosen one has a lime tick. */
@Composable
internal fun PickList(choices: List<Choice>, selected: String, onPick: (String) -> Unit) {
    if (choices.isEmpty()) {
        Text(stringResource(R.string.request_no_choices), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        return
    }
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        choices.forEach { c ->
            val on = c.key == selected
            BentoCard(Modifier.fillMaxWidth(), onClick = { onPick(c.key) }) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(c.label, style = MaterialTheme.typography.bodyLarge, fontWeight = if (on) FontWeight.Bold else FontWeight.Normal, color = Ims.Ink, modifier = Modifier.weight(1f))
                    Icon(
                        if (on) CeoIcons.CheckCircle else CeoIcons.RadioButtonUnchecked,
                        contentDescription = null,
                        tint = if (on) Ims.LimeDeep else Ims.TextMuted,
                        modifier = Modifier.size(22.dp),
                    )
                }
            }
        }
    }
}

@Composable
internal fun ChipPick(choices: List<Choice>, selected: String, onPick: (String) -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        choices.forEach { c -> SoftChip(c.label, c.key == selected, onClick = { onPick(c.key) }) }
    }
}

@Composable
internal fun MoneyField(value: String, onChange: (String) -> Unit) {
    // "৳" in front and an example, so it is clear the amount is in taka (INV-007).
    OutlinedTextField(
        value = value,
        onValueChange = { onChange(it.filter { ch -> ch.isDigit() || ch == '.' }.take(14)) },
        prefix = { Text("৳ ") },
        placeholder = { Text("50000") },
        singleLine = true,
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
        shape = MaterialTheme.shapes.large,
        modifier = Modifier.fillMaxWidth(),
    )
}

/** A day picked from the calendar; shown as "10 Dec 2026", sent as 2026-12-10. */
@Composable
internal fun DateField(value: String, onChange: (String) -> Unit) {
    val pickDate = com.zamzamint.ims.platform.rememberDatePicker { onChange(it.toString()) }
    val day = runCatching { com.zamzamint.ims.platform.time.LocalDate.parse(value) }.getOrNull() ?: com.zamzamint.ims.platform.time.LocalDate.now()
    val shown = day.format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d MMM yyyy", com.zamzamint.ims.platform.time.Locale.getDefault()))
    Box(Modifier.fillMaxWidth()) {
        OutlinedTextField(
            value = shown, onValueChange = {}, readOnly = true, singleLine = true,
            trailingIcon = { Icon(CeoIcons.CalendarMonth, contentDescription = null) },
            shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth(),
        )
        // A clear layer on top takes the tap (a read-only field would swallow it).
        Box(
            Modifier.matchParentSize().clickable {
                pickDate(day, null, com.zamzamint.ims.platform.time.LocalDate.now())
            },
        )
    }
}

@Composable
internal fun PlainField(value: String, onChange: (String) -> Unit, hint: String? = null, minLines: Int = 1, keyboard: KeyboardType = KeyboardType.Text) {
    OutlinedTextField(
        value = value,
        onValueChange = onChange,
        placeholder = hint?.let { { Text(it) } },
        minLines = minLines,
        keyboardOptions = KeyboardOptions(keyboardType = keyboard),
        shape = MaterialTheme.shapes.large,
        modifier = Modifier.fillMaxWidth(),
    )
}

@Composable
internal fun NoteBento(text: String) {
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.Top) {
            PastelBadge(CeoIcons.Info, Pastel.Sky, 36.dp)
            Spacer(Modifier.width(10.dp))
            Text(text, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, modifier = Modifier.weight(1f))
        }
    }
}
