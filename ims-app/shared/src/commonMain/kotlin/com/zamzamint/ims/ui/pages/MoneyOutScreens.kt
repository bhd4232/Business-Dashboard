package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.platform.readBytes
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.RadioButton
import androidx.compose.material3.RadioButtonDefaults
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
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
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.BatchDetail
import com.zamzamint.ims.data.BatchItemRow
import com.zamzamint.ims.data.BatchRow
import com.zamzamint.ims.data.CapitalDueRow
import com.zamzamint.ims.data.CapitalPaidRow
import com.zamzamint.ims.data.CapitalReturns
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.MoneyAccount
import com.zamzamint.ims.data.PayBack
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.SettlementDetail
import com.zamzamint.ims.data.SettlementPayoutRow
import com.zamzamint.ims.data.SettlementRow
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftPanel
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.IoDispatcher
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * Phase 2 office pages for money going out (docs/mobile-app/ARCHITECTURE.md
 * O11, O12, O13): settlements, capital paid back and payout batches. The ERP's
 * own services decide (SettlementService, PayoutCompletionService,
 * CapitalReturnService, PayoutBatchService); the app shows only the buttons
 * the server says this person may use. Settling a finished project is in
 * SettleScreens.kt (owner 2026-12-11); making a batch and its CSV stay on the website.
 */

@Composable
private fun settlementPill(status: String, label: String) = StatusPill(
    label.ifBlank { status },
    when (status) {
        "draft" -> PillTone.Amber
        "confirmed" -> PillTone.Lime
        "voided" -> PillTone.Red
        else -> PillTone.Neutral
    },
)

@Composable
private fun batchPill(status: String, label: String) = StatusPill(
    label.ifBlank { status },
    when (status) {
        "draft" -> PillTone.Amber
        "approved", "exported" -> PillTone.Lime
        "cancelled" -> PillTone.Red
        else -> PillTone.Neutral
    },
)

@Composable
private fun BigFigure(label: String, value: String, red: Boolean = false) {
    Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
    Text(value, fontSize = 28.sp, fontWeight = FontWeight.ExtraBold, color = if (red) Ims.Red else Ims.Ink, maxLines = 1)
}

// ================================================================ O11 Settlements

/** O11 Settlements: drafts to confirm first, then confirmed ones with payouts still to send. */
@Composable
fun SettlementsScreen(session: Session, load: suspend () -> List<SettlementRow>, onSignedOut: () -> Unit, onBack: () -> Unit, onSettle: (() -> Unit)? = null, onOpen: (SettlementRow) -> Unit) {
    PageFrame(stringResource(R.string.settlements_title), session, onBack, art = "ill_approvals", info = stringResource(R.string.term_settlement)) {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows, header = { if (onSettle != null) SettleLinkRow(onSettle) else Muted(stringResource(R.string.settlement_web_note)) }, emptyArt = "ill_approvals") { r ->
                RowCard(onClick = { onOpen(r) }) {
                    Pills {
                        settlementPill(r.status, r.statusLabel)
                        if (r.isLoss) StatusPill(stringResource(R.string.proposal_loss), PillTone.Red)
                    }
                    Title(listOfNotNull(r.projectCode, r.project.takeIf { it.isNotBlank() }).joinToString(" — "))
                    Text(Money.full(r.netProfit, r.currency), fontSize = 18.sp, fontWeight = FontWeight.ExtraBold, color = if (r.isLoss) Ims.Red else Ims.Ink, maxLines = 1)
                    Muted(listOfNotNull(r.company.takeIf { it.isNotBlank() }, r.outcomeLabel.takeIf { it.isNotBlank() }).joinToString(" · "))
                    if (r.pendingPayouts > 0) Muted(stringResource(R.string.settlement_pending_payouts, r.pendingPayouts))
                }
            }
        }
    }
}

/**
 * O11 One settlement (the project's account): the figures, "Show to the investors" for a draft,
 * "Change the account" until someone is paid (owner 2026-12-15), and each investor's payout with
 * "Keep in the group" (the web's Keep Profit in the Group).
 */
@Composable
fun SettlementDetailScreen(
    session: Session,
    load: suspend () -> SettlementDetail,
    confirm: suspend () -> String?,
    markPaid: suspend (Long) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** Keeps a payout's profit in the group: all of it (null) or the amount typed. */
    keepProfit: (suspend (Long, String?) -> String?)? = null,
    /** Opens the project's account form again (owner 2026-12-15). */
    onChangeAccount: ((SettlementDetail) -> Unit)? = null,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var confirming by remember { mutableStateOf(false) }
    var paying by remember { mutableStateOf<SettlementPayoutRow?>(null) }
    var keeping by remember { mutableStateOf<SettlementPayoutRow?>(null) }
    val run = runner(actions) { confirming = false; paying = null; keeping = null; reload++ }
    var currency by remember { mutableStateOf("BDT") }

    PageFrame(stringResource(R.string.settlement_title), session, onBack, art = "ill_approvals") {
        Loadable(load, onSignedOut, reloadKey = reload) { d ->
            currency = d.currency
            CardList(d.payouts, header = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Pills {
                                settlementPill(d.status, d.statusLabel)
                                if (d.byHand) StatusPill(stringResource(R.string.settlement_by_hand), PillTone.Neutral)
                            }
                            Text(listOfNotNull(d.projectCode, d.project.takeIf { it.isNotBlank() }).joinToString(" — "), fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Muted(listOf(d.company, d.outcomeLabel).filter { it.isNotBlank() }.joinToString(" · "))
                            BigFigure(stringResource(R.string.net_profit), Money.full(d.netProfit, d.currency), red = d.isLoss)
                            Line(stringResource(R.string.revenue), Money.full(d.totalRevenue, d.currency))
                            Line(stringResource(R.string.proposal_costs), Money.full(d.totalCost, d.currency))
                            if ((d.channelPartnerAmount.toBigDecimalOrNull()?.signum() ?: 0) != 0) {
                                Line(stringResource(R.string.settlement_partner), Money.full(d.channelPartnerAmount, d.currency))
                            }
                            Line(stringResource(R.string.settlement_investor_pool), Money.full(d.investorPool, d.currency))
                            Line(stringResource(R.string.settlement_company_net), Money.full(d.companyNet, d.currency))
                            d.settledAt?.let { Line(stringResource(R.string.settlement_settled_on), day(it)) }
                            d.lossReason?.takeIf { it.isNotBlank() }?.let { Text(stringResource(R.string.reason_given, it), color = Ims.Red, style = MaterialTheme.typography.bodyMedium) }
                            // Owner 2026-12-15, as on the web: a draft is shown to the investors with one question;
                            // the figures are corrected with "Change the account" until someone is paid.
                            val canChange = onChangeAccount != null && d.canChangeAccount && d.projectId > 0
                            if (d.canConfirm) Muted(stringResource(R.string.acct_draft_note))
                            else if (canChange) Muted(stringResource(R.string.acct_change_note))
                            if (d.canConfirm || canChange) {
                                Buttons {
                                    if (d.canConfirm) InkButton(stringResource(R.string.acct_show), onClick = { confirming = true }, enabled = !actions.busy)
                                    if (canChange) {
                                        TextButton(onClick = { onChangeAccount?.invoke(d) }, enabled = !actions.busy) {
                                            Text(stringResource(R.string.acct_change), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
                                        }
                                    }
                                }
                            }
                        }
                    }
                    Section(stringResource(R.string.settlement_payouts))
                }
            }) { p ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills {
                            if (p.status == "paid") StatusPill(stringResource(R.string.payout_paid), PillTone.Lime)
                            else StatusPill(stringResource(R.string.payout_not_paid), PillTone.Amber)
                            p.inBatch?.let { StatusPill(stringResource(R.string.payout_in_batch, it), PillTone.Neutral) }
                            p.electionLabel?.let { StatusPill(stringResource(R.string.keep_choice, it), PillTone.Neutral) }
                        }
                        Title(p.investor)
                        val kept = (p.keptInGroup.toBigDecimalOrNull()?.signum() ?: 0) > 0
                        Amount(Money.full(p.payable ?: p.totalPayout, d.currency))
                        Line(stringResource(R.string.payout_invested), Money.full(p.investmentAmount, d.currency))
                        Line(stringResource(R.string.payout_profit_share), Money.full(p.profitShare, d.currency))
                        if ((p.capitalLoss.toBigDecimalOrNull()?.signum() ?: 0) != 0) {
                            Line(stringResource(R.string.payout_capital_loss), Money.full(p.capitalLoss, d.currency))
                        }
                        if (kept) {
                            Line(stringResource(R.string.keep_kept), Money.full(p.keptInGroup, d.currency))
                            Line(stringResource(R.string.keep_payable), Money.full(p.payable ?: p.totalPayout, d.currency))
                        }
                        p.paidAt?.let { Muted(stringResource(R.string.payout_paid_on, day(it))) }
                        val canKeep = keepProfit != null && p.canKeep
                        if (p.canMarkPaid || canKeep) {
                            Buttons {
                                if (p.canMarkPaid) InkButton(stringResource(R.string.payout_mark_paid), onClick = { paying = p }, enabled = !actions.busy)
                                if (canKeep) {
                                    TextButton(onClick = { keeping = p }, enabled = !actions.busy) {
                                        Text(stringResource(R.string.keep_button), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    if (confirming) {
        ConfirmDialog(
            stringResource(R.string.acct_show), stringResource(R.string.acct_show_q), stringResource(R.string.acct_show),
            actions.busy, onDismiss = { confirming = false },
        ) { run { confirm() } }
    }
    keeping?.let { p ->
        KeepProfitDialog(p, currency, actions.busy, onDismiss = { keeping = null }) { amount -> run { keepProfit?.invoke(p.id, amount) } }
    }
    paying?.let { p ->
        ConfirmDialog(
            stringResource(R.string.payout_mark_paid), stringResource(R.string.payout_mark_paid_q, p.investor, Money.full(p.payable ?: p.totalPayout, currency)),
            stringResource(R.string.payout_mark_paid), actions.busy, onDismiss = { paying = null },
        ) { run { markPaid(p.id) } }
    }
    ActionErrorDialog(actions)
}

/**
 * "Keep the profit in the group" (owner 2026-12-15, the web's Record Election with Keep Profit in
 * the Group): all of the profit, or part of it; the kept profit joins the investor's capital in
 * the group and the rest is paid as usual. The server checks the amount and the group.
 */
@Composable
private fun KeepProfitDialog(p: SettlementPayoutRow, currency: String, busy: Boolean, onDismiss: () -> Unit, onConfirm: (String?) -> Unit) {
    var full by remember { mutableStateOf(true) }
    var amount by remember { mutableStateOf("") }
    val profit = p.profitShare.toBigDecimalOrNull()
    val typed = amount.trim().toBigDecimalOrNull()
    val amountOk = typed != null && typed.signum() > 0 && (profit == null || typed <= profit)
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.keep_title)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(p.investor, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                Muted(stringResource(R.string.keep_info, p.investor, Money.full(p.profitShare, currency)), maxLines = 6)
                Choose(stringResource(R.string.keep_full), full) { full = true }
                Choose(stringResource(R.string.keep_partial), !full) { full = false }
                if (!full) {
                    OutlinedTextField(
                        value = amount, onValueChange = { amount = it.filter { ch -> ch.isDigit() || ch == '.' }.take(14) },
                        label = { Text(stringResource(R.string.keep_amount)) }, prefix = { Text("৳") }, singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.fillMaxWidth(),
                    )
                    if (amount.isNotBlank() && !amountOk) Text(stringResource(R.string.keep_amount_wrong), color = Ims.Red, style = MaterialTheme.typography.bodyMedium)
                }
            }
        },
        confirmButton = {
            TextButton(onClick = { onConfirm(if (full) null else amount.trim()) }, enabled = !busy && (full || amountOk)) { Text(stringResource(R.string.keep_button)) }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

// ================================================================ O12 Capital returns

private data class Heading(val text: org.jetbrains.compose.resources.StringResource)
private data class Note(val text: org.jetbrains.compose.resources.StringResource)

/** O12 Capital to pay back (due within 30 days) and what was already paid back. */
@Composable
fun CapitalReturnsScreen(
    session: Session,
    load: suspend () -> CapitalReturns,
    pay: suspend (CapitalDueRow, PayBack) -> String?,
    void: suspend (CapitalPaidRow, String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var paying by remember { mutableStateOf<CapitalDueRow?>(null) }
    var voiding by remember { mutableStateOf<CapitalPaidRow?>(null) }
    var data by remember { mutableStateOf<CapitalReturns?>(null) }
    val run = runner(actions) { paying = null; voiding = null; reload++ }

    PageFrame(stringResource(R.string.capital_title), session, onBack, art = "ill_approvals", info = stringResource(R.string.term_capital_return)) {
        Loadable(load, onSignedOut, reloadKey = reload) { c ->
            data = c
            val rows: List<Any> = buildList {
                add(Heading(R.string.capital_due))
                if (c.due.isEmpty()) add(Note(R.string.capital_none_due))
                addAll(c.due)
                add(Heading(R.string.capital_paid))
                if (c.paid.isEmpty()) add(Note(R.string.empty_list))
                addAll(c.paid)
            }
            CardList(rows) { row ->
                when (row) {
                    is CapitalDueRow -> SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Pills {
                                if (row.overdue) StatusPill(stringResource(R.string.capital_overdue), PillTone.Red)
                                else StatusPill(Money.digits(stringResource(R.string.capital_due_on, row.maturityDate)), PillTone.Amber)
                            }
                            Title(row.investor)
                            Muted(listOfNotNull(row.place, row.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                            Amount(Money.full(row.outstanding, row.currency), big = true)
                            if (row.overdue) Muted(Money.digits(stringResource(R.string.capital_due_on, row.maturityDate)))
                            if (c.canPay) Buttons { InkButton(stringResource(R.string.capital_pay_back), onClick = { paying = row }, enabled = !actions.busy) }
                        }
                    }
                    is CapitalPaidRow -> SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Pills {
                                if (row.status == "voided") StatusPill(stringResource(R.string.capital_voided), PillTone.Red)
                                else StatusPill(stringResource(R.string.payout_paid), PillTone.Lime)
                                if (row.hasProof) StatusPill(stringResource(R.string.capital_has_proof), PillTone.Neutral)
                            }
                            Title(row.investor)
                            Amount(Money.full(row.amount, row.currency))
                            Muted(listOfNotNull(row.returnedOn, row.method, row.reference?.takeIf { it.isNotBlank() }).joinToString(" · "))
                            row.voidReason?.takeIf { it.isNotBlank() }?.let { Text(stringResource(R.string.reason_given, it), color = Ims.Red, style = MaterialTheme.typography.bodyMedium) }
                            if (row.canVoid) DangerTextButton(stringResource(R.string.capital_void), enabled = !actions.busy) { voiding = row }
                        }
                    }
                    is Heading -> Section(stringResource(row.text))
                    // An empty part still looks finished: the small soft empty card, not a grey line (DESIGN.md §9 rule 5).
                    is Note -> com.zamzamint.ims.ui.components.EmptyBento(stringResource(row.text), "ill_approvals", compact = true)
                    else -> Unit
                }
            }
        }
    }

    paying?.let { due ->
        val c = data
        PayBackDialog(
            due,
            accounts = c?.accounts.orEmpty().filter { it.companyId == due.companyId },
            methods = c?.methods.orEmpty(),
            busy = actions.busy,
            onDismiss = { paying = null },
        ) { form -> run { pay(due, form) } }
    }
    voiding?.let { r ->
        TextDialog(
            stringResource(R.string.capital_void), stringResource(R.string.capital_void_reason), stringResource(R.string.capital_void),
            actions.busy, minLength = 10, danger = true, onDismiss = { voiding = null }, tooShortText = R.string.capital_void_short,
        ) { reason -> run { void(r, reason) } }
    }
    ActionErrorDialog(actions)
}

/** The web's "Pay back capital" form: amount, day, money account, method, reference, note and an optional proof. */
@Composable
private fun PayBackDialog(
    due: CapitalDueRow,
    accounts: List<MoneyAccount>,
    methods: List<Choice>,
    busy: Boolean,
    onDismiss: () -> Unit,
    onConfirm: (PayBack) -> Unit,
) {
    var amount by remember { mutableStateOf(due.outstanding) }
    var date by remember { mutableStateOf(LocalDate.now().toString()) }
    var account by remember { mutableStateOf(accounts.singleOrNull()?.id) }
    var method by remember { mutableStateOf<String?>(null) }
    var reference by remember { mutableStateOf("") }
    var note by remember { mutableStateOf("") }
    var proof by remember { mutableStateOf<com.zamzamint.ims.platform.PlatformFile?>(null) }
    var reading by remember { mutableStateOf(false) }
    val pick = com.zamzamint.ims.platform.rememberGalleryPicker("*/*") { files -> files.firstOrNull()?.let { proof = it } }
    val value = amount.trim().toBigDecimalOrNull()
    val ok = value != null && value.signum() > 0 && Regex("""\d{4}-\d{2}-\d{2}""").matches(date.trim()) && account != null && method != null
    var sending by remember { mutableStateOf<PayBack?>(null) }

    // The proof's bytes are read only when the form is sent, and kept in memory only.
    sending?.let { form ->
        androidx.compose.runtime.LaunchedEffect(form) {
            val uri = proof
            val withProof = if (uri == null) form else withContext(IoDispatcher) {
                runCatching {
                    form.copy(proof = uri.readBytes(), proofType = uri.mime)
                }.getOrDefault(form)
            }
            reading = false
            sending = null
            onConfirm(withProof)
        }
    }

    AlertDialog(
        onDismissRequest = { if (!busy && !reading) onDismiss() },
        title = { Text(stringResource(R.string.capital_pay_back)) },
        text = {
            Column(Modifier.heightIn(max = 520.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(due.investor, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                Muted(stringResource(R.string.capital_left_to_pay, Money.full(due.outstanding, due.currency)))
                OutlinedTextField(
                    value = amount, onValueChange = { amount = it.filter { ch -> ch.isDigit() || ch == '.' } },
                    label = { Text(stringResource(R.string.capital_amount, due.currency)) }, singleLine = true,
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.fillMaxWidth(),
                )
                com.zamzamint.ims.ui.components.PickDateField(date, { date = it }, label = stringResource(R.string.capital_paid_on), max = LocalDate.now())
                Text(stringResource(R.string.capital_account), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                if (accounts.isEmpty()) Text(stringResource(R.string.capital_no_account), color = Ims.Red, style = MaterialTheme.typography.bodyMedium)
                accounts.forEach { a -> Choose(a.name, account == a.id) { account = a.id } }
                Text(stringResource(R.string.capital_method), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                methods.forEach { m -> Choose(m.label, method == m.key) { method = m.key } }
                OutlinedTextField(value = reference, onValueChange = { if (it.length <= 255) reference = it }, label = { Text(stringResource(R.string.capital_reference)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text(stringResource(R.string.capital_note)) }, minLines = 2, modifier = Modifier.fillMaxWidth())
                Row(verticalAlignment = Alignment.CenterVertically) {
                    TextButton(onClick = { pick() }, enabled = !busy) {
                        Text(stringResource(if (proof == null) R.string.capital_add_proof else R.string.capital_change_proof), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
                    }
                    if (proof != null) {
                        Spacer(Modifier.weight(1f))
                        DangerTextButton(stringResource(R.string.capital_remove_proof), enabled = !busy) { proof = null }
                    }
                }
                Muted(stringResource(R.string.capital_proof_hint))
            }
        },
        confirmButton = {
            TextButton(
                onClick = {
                    reading = true
                    sending = PayBack(due.target, amount, date, account ?: 0, method.orEmpty(), reference, note)
                },
                enabled = !busy && !reading && ok,
            ) { Text(stringResource(R.string.capital_pay_back)) }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy && !reading) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

@Composable
internal fun Choose(label: String, selected: Boolean, onClick: () -> Unit) {
    Row(Modifier.fillMaxWidth().clickable(onClick = onClick), verticalAlignment = Alignment.CenterVertically) {
        RadioButton(selected = selected, onClick = onClick, colors = RadioButtonDefaults.colors(selectedColor = Ims.Ink))
        Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
    }
}

// ================================================================ O13 Payout batches

/** O13 Payout batches: the live ones first. Making a batch and its bank list stay on the website. */
@Composable
fun BatchesScreen(session: Session, load: suspend () -> List<BatchRow>, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (BatchRow) -> Unit) {
    // The "done on the website" note joins the page's ⓘ instead of a grey line above the list.
    val info = stringResource(R.string.term_payout_batch) + "\n\n" + stringResource(R.string.batch_web_note)
    PageFrame(stringResource(R.string.batches_title), session, onBack, art = "ill_approvals", info = info) {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows, emptyArt = "ill_approvals") { b ->
                RowCard(onClick = { onOpen(b) }) {
                    Pills { batchPill(b.status, b.statusLabel) }
                    Title(b.label)
                    Amount(Money.full(b.total, b.currency))
                    Muted(Money.digits(listOfNotNull(stringResource(R.string.batch_items, b.itemCount), b.payoutDate, b.company.takeIf { it.isNotBlank() }).joinToString(" · ")))
                }
            }
        }
    }
}

/** O13 One batch: approve (a different person from the maker), record as paid, cancel, and mark one payment failed. */
@Composable
fun BatchDetailScreen(
    session: Session,
    load: suspend () -> BatchDetail,
    approve: suspend () -> String?,
    complete: suspend (String, String) -> String?,
    cancel: suspend (String) -> String?,
    itemFailed: suspend (Long, String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var approving by remember { mutableStateOf(false) }
    var completing by remember { mutableStateOf(false) }
    var cancelling by remember { mutableStateOf(false) }
    var failing by remember { mutableStateOf<BatchItemRow?>(null) }
    val run = runner(actions) { approving = false; completing = false; cancelling = false; failing = null; reload++ }

    PageFrame(stringResource(R.string.batch_title), session, onBack, art = "ill_approvals") {
        Loadable(load, onSignedOut, reloadKey = reload) { b ->
            CardList(b.items, header = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Pills { batchPill(b.status, b.statusLabel) }
                            Text(b.label, fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Muted(b.company)
                            BigFigure(stringResource(R.string.batch_total), Money.full(b.total, b.currency))
                            Line(stringResource(R.string.batch_items_label), b.itemCount.toString())
                            b.payoutDate?.let { Line(stringResource(R.string.batch_pay_day), it) }
                            b.madeBy?.let { Line(stringResource(R.string.batch_made_by), it) }
                            b.approvedBy?.let { Line(stringResource(R.string.batch_approved_by), it) }
                            b.notes?.takeIf { it.isNotBlank() }?.let { Muted(it) }
                            if (b.status == "draft" && b.madeByYou) Muted(stringResource(R.string.batch_other_person))
                            if (b.canApprove || b.canComplete) {
                                Buttons {
                                    if (b.canApprove) InkButton(stringResource(R.string.batch_approve), onClick = { approving = true }, enabled = !actions.busy)
                                    if (b.canComplete) InkButton(stringResource(R.string.batch_record_paid), onClick = { completing = true }, enabled = !actions.busy)
                                }
                            }
                            if (b.canCancel) DangerTextButton(stringResource(R.string.batch_cancel), enabled = !actions.busy) { cancelling = true }
                            if (!b.canApprove && !b.canComplete && !b.canCancel && b.live) Muted(stringResource(R.string.review_view_only))
                        }
                    }
                    Section(stringResource(R.string.batch_payments))
                }
            }) { item ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills {
                            StatusPill(
                                item.statusLabel.ifBlank { item.status },
                                when (item.status) { "paid" -> PillTone.Lime; "failed" -> PillTone.Red; else -> PillTone.Amber },
                            )
                            if (item.kind.isNotBlank()) StatusPill(item.kind, PillTone.Neutral)
                        }
                        Title(item.payee)
                        Amount(Money.full(item.amount, b.currency))
                        Muted(listOfNotNull(item.account.takeIf { it.isNotBlank() }, item.project).joinToString(" · "))
                        item.failureReason?.takeIf { it.isNotBlank() }?.let { Text(stringResource(R.string.reason_given, it), color = Ims.Red, style = MaterialTheme.typography.bodyMedium) }
                        if (item.canMarkFailed) DangerTextButton(stringResource(R.string.batch_mark_failed), enabled = !actions.busy) { failing = item }
                    }
                }
            }
        }
    }

    if (approving) {
        ConfirmDialog(
            stringResource(R.string.batch_approve), stringResource(R.string.batch_approve_q), stringResource(R.string.batch_approve),
            actions.busy, onDismiss = { approving = false },
        ) { run { approve() } }
    }
    if (completing) {
        CompleteDialog(actions.busy, onDismiss = { completing = false }) { reference, paidOn -> run { complete(reference, paidOn) } }
    }
    if (cancelling) {
        TextDialog(
            stringResource(R.string.batch_cancel), stringResource(R.string.batch_cancel_reason), stringResource(R.string.batch_cancel),
            actions.busy, minLength = 1, danger = true, onDismiss = { cancelling = false },
        ) { reason -> run { cancel(reason) } }
    }
    failing?.let { item ->
        TextDialog(
            stringResource(R.string.batch_mark_failed), stringResource(R.string.batch_failed_reason), stringResource(R.string.batch_mark_failed),
            actions.busy, minLength = 1, danger = true, onDismiss = { failing = null },
        ) { reason -> run { itemFailed(item.id, reason) } }
    }
    ActionErrorDialog(actions)
}

/** "Record as paid": the bank's reference and the day the money went out (the web's complete form). */
@Composable
private fun CompleteDialog(busy: Boolean, onDismiss: () -> Unit, onConfirm: (String, String) -> Unit) {
    var reference by remember { mutableStateOf("") }
    var date by remember { mutableStateOf(LocalDate.now().toString()) }
    val ok = Regex("""\d{4}-\d{2}-\d{2}""").matches(date.trim())
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.batch_record_paid)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                OutlinedTextField(value = reference, onValueChange = { if (it.length <= 255) reference = it }, label = { Text(stringResource(R.string.batch_bank_reference)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                com.zamzamint.ims.ui.components.PickDateField(date, { date = it }, label = stringResource(R.string.capital_paid_on), max = LocalDate.now())
                Muted(stringResource(R.string.batch_record_note))
            }
        },
        confirmButton = { TextButton(onClick = { onConfirm(reference, date) }, enabled = !busy && ok) { Text(stringResource(R.string.batch_record_paid)) } },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}
