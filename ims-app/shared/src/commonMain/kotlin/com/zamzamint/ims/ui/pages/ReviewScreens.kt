package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import com.zamzamint.ims.ui.desktop.deskCentre
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.shape.RoundedCornerShape
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.RadioButton
import androidx.compose.material3.RadioButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.layout.ContentScale
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import androidx.compose.ui.graphics.Color
import androidx.compose.foundation.border
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.data.DraftRow
import com.zamzamint.ims.data.KycDetail
import com.zamzamint.ims.data.KycPicture
import com.zamzamint.ims.data.KycRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.ProposalList
import com.zamzamint.ims.data.ProposalRow
import com.zamzamint.ims.data.SupportMessageRow
import com.zamzamint.ims.data.ThreadDetail
import com.zamzamint.ims.data.ThreadRow
import com.zamzamint.ims.data.RequestRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftPanel
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * Phase 2 office pages (docs/mobile-app/ARCHITECTURE.md O9, O14, O15): KYC
 * review, investor requests and new applications. The ERP decides everything
 * (same permissions and services as the web); the app shows the buttons the
 * server says this person may use, and what needs the web's money form or
 * editing says so instead of copying that form.
 */

// ---------------------------------------------------------------- shared

/** Runs one action at a time; shows the ERP's own message (or "Done") and the ERP's reason when it says no. */
internal class Actions {
    var busy by mutableStateOf(false)
    var error by mutableStateOf<Throwable?>(null)
}

@Composable
internal fun rememberActions() = remember { Actions() }

@Composable
internal fun ActionErrorDialog(actions: Actions) {
    actions.error?.let { e ->
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
            onDismissRequest = { actions.error = null },
            text = { Text(errorText(e)) },
            confirmButton = { TextButton(onClick = { actions.error = null }) { Text(stringResource(R.string.back)) } },
            containerColor = Ims.Surface,
        )
    }
}

@Composable
internal fun runner(actions: Actions, onDone: () -> Unit): (suspend () -> String?) -> Unit {
    val scope = rememberCoroutineScope()
    val doneText = stringResource(R.string.done_ok)
    return { block ->
        if (!actions.busy) {
            actions.busy = true
            scope.launch {
                runCatching { block() }
                    .onSuccess { message ->
                        com.zamzamint.ims.ui.components.AppToast.show(message?.takeIf { it.isNotBlank() } ?: doneText)
                        onDone()
                    }
                    .onFailure { actions.error = it }
                actions.busy = false
            }
        }
    }
}

@Composable
internal fun ConfirmDialog(title: String, text: String, confirmText: String, busy: Boolean, onDismiss: () -> Unit, onConfirm: () -> Unit) {
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(title) },
        text = { Text(text) },
        confirmButton = { TextButton(onClick = onConfirm, enabled = !busy) { Text(confirmText) } },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

/** A dialog with one text box; [minLength] 0 means the text may stay empty. */
@Composable
internal fun TextDialog(
    title: String,
    label: String,
    confirmText: String,
    busy: Boolean,
    minLength: Int,
    danger: Boolean,
    onDismiss: () -> Unit,
    tooShortText: org.jetbrains.compose.resources.StringResource = R.string.remove_reason_short,
    onConfirm: (String) -> Unit,
) {
    var text by remember { mutableStateOf("") }
    val tooShort = text.trim().length < minLength
    AlertDialog(
        tone = if (danger) com.zamzamint.ims.ui.components.DialogTone.Danger else com.zamzamint.ims.ui.components.DialogTone.Plain,
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(title) },
        text = {
            Column {
                OutlinedTextField(value = text, onValueChange = { text = it }, label = { Text(label) }, minLines = 2, modifier = Modifier.fillMaxWidth())
                if (text.isNotEmpty() && tooShort && minLength > 1) {
                    Text(stringResource(tooShortText), color = Ims.Red, style = MaterialTheme.typography.labelMedium)
                }
            }
        },
        confirmButton = {
            TextButton(onClick = { onConfirm(text) }, enabled = !busy && !tooShort, danger = danger) { Text(confirmText) }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

@Composable
internal fun DangerTextButton(text: String, enabled: Boolean, onClick: () -> Unit) {
    TextButton(onClick = onClick, enabled = enabled) { Text(text, color = Ims.Red, style = MaterialTheme.typography.labelLarge) }
}

@Composable
internal fun Buttons(content: @Composable () -> Unit) {
    Row(Modifier.padding(top = 6.dp), horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.CenterVertically) { content() }
}

internal fun day(iso: String?) = iso?.take(10).orEmpty()

// ================================================================ O9 KYC review

/** O9 The KYC waiting for review, newest first. */
@Composable
fun KycListScreen(session: Session, load: suspend () -> List<KycRow>, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (KycRow) -> Unit) {
    PageFrame(stringResource(R.string.kyc_title), session, onBack, art = "ill_approvals", info = stringResource(R.string.term_kyc)) {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows, emptyArt = "ill_approvals") { r ->
                RowCard(onClick = { onOpen(r) }) {
                    Title(r.name)
                    Muted(listOfNotNull(r.phone, r.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                    r.sentAt?.let { Muted(stringResource(R.string.sent_on, day(it))) }
                    Pills { kycPill(r.kycStatus) }
                }
            }
        }
    }
}

/** O9 One investor's KYC: the pictures, the checklist, and approve / turn down (the web's KycService). */
@Composable
fun KycDetailScreen(
    session: Session,
    load: suspend () -> KycDetail,
    picture: suspend (Long) -> ByteArray,
    approve: suspend () -> String?,
    reject: suspend (String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var approving by remember { mutableStateOf(false) }
    var rejecting by remember { mutableStateOf(false) }
    val run = runner(actions) { approving = false; rejecting = false; reload++ }

    PageFrame(stringResource(R.string.kyc_title), session, onBack, art = "ill_approvals", info = stringResource(R.string.term_kyc)) {
        Loadable(load, onSignedOut, reloadKey = reload) { d ->
            CardList(d.pictures, header = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Text(d.name, fontSize = 24.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Muted(listOfNotNull(d.phone, d.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                            Pills { kycPill(d.kycStatus) }
                            Line(stringResource(R.string.kyc_dob), d.dateOfBirth ?: "—")
                            Line(stringResource(R.string.kyc_nid), d.nid ?: "—")
                            d.sentAt?.let { Line(stringResource(R.string.sent_on_label), day(it)) }
                            d.note?.takeIf { it.isNotBlank() }?.let {
                                Text(stringResource(R.string.reason_given, it), color = Ims.Red, style = MaterialTheme.typography.bodyMedium)
                            }
                            if (d.canReview) {
                                Buttons {
                                    InkButton(stringResource(R.string.kyc_approve), onClick = { approving = true }, enabled = !actions.busy)
                                    DangerTextButton(stringResource(R.string.kyc_turn_down), enabled = !actions.busy) { rejecting = true }
                                }
                            } else {
                                Muted(stringResource(R.string.review_view_only))
                            }
                        }
                    }
                    Section(stringResource(R.string.kyc_checklist))
                    SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            d.checks.forEach { c ->
                                Row(verticalAlignment = Alignment.Top) {
                                    val (mark, color) = when (c.ok) {
                                        true -> "✓" to Ims.LimeDeep
                                        false -> "✕" to Ims.Red
                                        null -> "?" to Ims.Amber
                                    }
                                    Box(Modifier.size(26.dp).clip(CircleShape).background(Ims.SurfaceDim), contentAlignment = Alignment.Center) {
                                        Text(mark, color = color, fontWeight = FontWeight.ExtraBold)
                                    }
                                    Spacer(Modifier.width(10.dp))
                                    Text(c.label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
                                }
                            }
                        }
                    }
                    Section(stringResource(R.string.kyc_pictures))
                }
            }) { p ->
                KycPictureCard(p, session.sample) { id -> picture(id) }
            }
        }
    }

    if (approving) {
        ConfirmDialog(
            stringResource(R.string.kyc_approve), stringResource(R.string.kyc_approve_q), stringResource(R.string.kyc_approve),
            actions.busy, onDismiss = { approving = false },
        ) { run { approve() } }
    }
    if (rejecting) {
        TextDialog(
            stringResource(R.string.kyc_turn_down), stringResource(R.string.kyc_reason_label), stringResource(R.string.kyc_turn_down),
            actions.busy, minLength = 5, danger = true, onDismiss = { rejecting = false },
        ) { reason -> run { reject(reason) } }
    }
    ActionErrorDialog(actions)
}

/** One KYC picture, fetched with the sign-in token and kept in memory only. */
@Composable
private fun KycPictureCard(p: KycPicture, sample: Boolean, load: suspend (Long) -> ByteArray) {
    SoftPanel(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Title(p.label)
            val id = p.id
            if (sample) {
                // Sample data has no pictures; never suggest that one is missing.
                Muted(stringResource(R.string.kyc_sample_picture))
            } else if (id == null) {
                Text(stringResource(R.string.kyc_missing), color = Ims.Red, style = MaterialTheme.typography.bodyLarge)
            } else {
                val image by produceState<Result<ImageBitmap>?>(null, id) {
                    value = runCatching {
                        val bytes = load(id)
                        withContext(Dispatchers.Default) {
                            bytes.toImageBitmap() ?: error("not an image")
                        }
                    }
                }
                val r = image
                when {
                    r == null -> Box(Modifier.fillMaxWidth().height(180.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = Ims.Ink) }
                    r.isSuccess -> Image(
                        r.getOrThrow(), contentDescription = p.label, contentScale = ContentScale.Fit,
                        modifier = Modifier.fillMaxWidth().heightIn(max = 320.dp).clip(RoundedCornerShape(16.dp)),
                    )
                    else -> Text(errorText(r.exceptionOrNull()!!), color = Ims.TextMuted, style = MaterialTheme.typography.bodyMedium)
                }
            }
        }
    }
}

// ================================================================ O14 Investor requests

/** O14 Requests from investors: answer / approve what needs only a note; the rest is on the website. */
@Composable
fun RequestsScreen(
    session: Session,
    load: suspend () -> List<RequestRow>,
    approve: suspend (RequestRow, String) -> String?,
    reject: suspend (RequestRow, String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var approving by remember { mutableStateOf<RequestRow?>(null) }
    var rejecting by remember { mutableStateOf<RequestRow?>(null) }
    val run = runner(actions) { approving = null; rejecting = null; reload++ }

    PageFrame(stringResource(R.string.requests_title), session, onBack, art = "ill_approvals") {
        Loadable(load, onSignedOut, reloadKey = reload) { rows ->
            CardList(rows, emptyArt = "ill_approvals") { r ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills { StatusPill(r.typeLabel, PillTone.Amber) }
                        Title(r.investor)
                        Muted(listOfNotNull(r.phone, r.company.takeIf { it.isNotBlank() }, day(r.sentAt).ifBlank { null }).joinToString(" · "))
                        r.amount?.let { Amount(Money.full(it, r.currency), big = true) }
                        r.details.takeIf { it.isNotBlank() && it != "-" }?.let { Text(it, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink) }
                        r.message?.takeIf { it.isNotBlank() }?.let { Muted(stringResource(R.string.investor_note, it)) }
                        when {
                            r.appCanApprove -> Buttons {
                                InkButton(stringResource(if (r.noteRequired) R.string.request_answer else R.string.request_approve), onClick = { approving = r }, enabled = !actions.busy)
                                DangerTextButton(stringResource(R.string.request_reject), enabled = !actions.busy) { rejecting = r }
                            }
                            r.canDecide -> {
                                Muted(stringResource(R.string.request_on_website))
                                Buttons { DangerTextButton(stringResource(R.string.request_reject), enabled = !actions.busy) { rejecting = r } }
                            }
                            else -> Muted(stringResource(R.string.review_view_only))
                        }
                    }
                }
            }
        }
    }

    approving?.let { r ->
        val title = stringResource(if (r.noteRequired) R.string.request_answer else R.string.request_approve)
        TextDialog(title, stringResource(R.string.request_note), title, actions.busy, minLength = if (r.noteRequired) 1 else 0, danger = false, onDismiss = { approving = null }) { note ->
            run { approve(r, note) }
        }
    }
    rejecting?.let { r ->
        TextDialog(
            stringResource(R.string.request_reject), stringResource(R.string.request_reason), stringResource(R.string.request_reject),
            actions.busy, minLength = 1, danger = true, onDismiss = { rejecting = null },
        ) { note -> run { reject(r, note) } }
    }
    ActionErrorDialog(actions)
}

// ================================================================ O15 New applications

/** O15 New applications and imported investors waiting for review (the web's Investor Drafts). */
@Composable
fun DraftsScreen(
    session: Session,
    load: suspend () -> List<DraftRow>,
    confirm: suspend (DraftRow) -> String?,
    reject: suspend (DraftRow, String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var confirming by remember { mutableStateOf<DraftRow?>(null) }
    var rejecting by remember { mutableStateOf<DraftRow?>(null) }
    val run = runner(actions) { confirming = null; rejecting = null; reload++ }

    PageFrame(stringResource(R.string.drafts_title), session, onBack, art = "ill_investors_people", info = stringResource(R.string.term_drafts)) {
        Loadable(load, onSignedOut, reloadKey = reload) { rows ->
            CardList(rows) { d ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills {
                            if (d.ready) StatusPill(stringResource(R.string.draft_ready), PillTone.Lime)
                            else StatusPill(stringResource(R.string.draft_needs_fixing), PillTone.Red)
                            StatusPill(d.existingInvestor ?: stringResource(R.string.draft_new_investor), PillTone.Neutral)
                        }
                        Title(d.name ?: stringResource(R.string.draft_missing_name))
                        Muted(listOfNotNull(d.phone, d.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                        Muted(listOf(d.sourceLabel, day(d.createdAt)).filter { it.isNotBlank() }.joinToString(" · "))
                        if (d.target != null || d.amount != null) {
                            Line(d.target ?: "—", d.amount?.let { Money.full(it, d.currency) } ?: "—")
                        }
                        d.issues.forEach { Text("• $it", color = Ims.Red, style = MaterialTheme.typography.bodyMedium) }
                        d.notes.forEach { Text("• $it", color = Ims.TextMuted, style = MaterialTheme.typography.bodyMedium) }
                        if (!d.ready) Muted(stringResource(R.string.draft_fix_on_web))
                        Buttons {
                            if (d.ready) InkButton(stringResource(R.string.confirm), onClick = { confirming = d }, enabled = !actions.busy)
                            if (d.isApplication) DangerTextButton(stringResource(R.string.draft_reject), enabled = !actions.busy) { rejecting = d }
                        }
                    }
                }
            }
        }
    }

    confirming?.let { d ->
        ConfirmDialog(
            stringResource(R.string.confirm), stringResource(R.string.draft_confirm_q), stringResource(R.string.confirm),
            actions.busy, onDismiss = { confirming = null },
        ) { run { confirm(d) } }
    }
    rejecting?.let { d ->
        TextDialog(
            stringResource(R.string.draft_reject), stringResource(R.string.draft_reason), stringResource(R.string.draft_reject),
            actions.busy, minLength = 1, danger = true, onDismiss = { rejecting = null },
        ) { reason -> run { reject(d, reason) } }
    }
    ActionErrorDialog(actions)
}

// ================================================================ O10 Profit proposals

/** O10 The profit the system worked out when a cycle ended: accept, enter by hand, or dismiss (the web's ProposalService). */
@Composable
fun ProposalsScreen(
    session: Session,
    load: suspend () -> ProposalList,
    accept: suspend (ProposalRow, String?, String?) -> String?,
    byHand: suspend (ProposalRow, String) -> String?,
    dismiss: suspend (ProposalRow, String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onSettle: (() -> Unit)? = null,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var accepting by remember { mutableStateOf<ProposalRow?>(null) }
    var enteringByHand by remember { mutableStateOf<ProposalRow?>(null) }
    var dismissing by remember { mutableStateOf<ProposalRow?>(null) }
    var outcomes by remember { mutableStateOf<List<com.zamzamint.ims.data.Choice>>(emptyList()) }
    val run = runner(actions) { accepting = null; enteringByHand = null; dismissing = null; reload++ }

    PageFrame(stringResource(R.string.proposals_title), session, onBack, art = "ill_approvals", info = stringResource(R.string.term_proposal)) {
        Loadable(load, onSignedOut, reloadKey = reload) { list ->
            outcomes = list.outcomes
            CardList(list.items, header = onSettle?.let { open -> { SettleLinkRow(open) } }, emptyArt = "ill_approvals") { p ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills {
                            if (p.isLoss) StatusPill(stringResource(R.string.proposal_loss), PillTone.Red)
                            else StatusPill(stringResource(R.string.proposal_profit), PillTone.Lime)
                        }
                        Title(p.project)
                        Muted(Money.digits(listOf(p.company, listOfNotNull(p.periodStart, p.periodEnd).joinToString(" → ")).filter { it.isNotBlank() }.joinToString(" · ")))
                        Figures(
                            stringResource(R.string.revenue) to Money.full(p.revenue, p.currency),
                            stringResource(R.string.proposal_costs) to Money.full(p.costs, p.currency),
                        )
                        Spacer(Modifier.height(2.dp))
                        Text(stringResource(R.string.net_profit), style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
                        Text(
                            Money.full(p.netProfit, p.currency), fontSize = 28.sp, fontWeight = FontWeight.ExtraBold,
                            color = if (p.isLoss) Ims.Red else Ims.Ink,
                        )
                        if (p.sharedProducts > 0) {
                            Text(stringResource(R.string.proposal_shared_products, p.sharedProducts), color = Ims.Amber, style = MaterialTheme.typography.bodyMedium)
                        }
                        if (p.canDecide) {
                            // The draft note sits behind an ⓘ next to the main button (DESIGN.md §1), not as grey text.
                            Row(Modifier.padding(top = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                                InkButton(stringResource(R.string.proposal_accept), onClick = { accepting = p }, enabled = !actions.busy, compact = true)
                                Spacer(Modifier.width(8.dp))
                                com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.proposal_draft_note), stringResource(R.string.proposal_accept), 36.dp)
                            }
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                                TintPillButton(stringResource(R.string.proposal_by_hand), onClick = { enteringByHand = p }, tone = Pastel.Neutral, enabled = !actions.busy)
                                TintPillButton(stringResource(R.string.proposal_dismiss), onClick = { dismissing = p }, tone = Pastel.Rose, enabled = !actions.busy)
                            }
                        } else {
                            Muted(stringResource(R.string.review_view_only))
                        }
                    }
                }
            }
        }
    }

    accepting?.let { p ->
        if (p.isLoss) {
            LossDialog(outcomes, actions.busy, onDismiss = { accepting = null }) { outcome, reason -> run { accept(p, outcome, reason) } }
        } else {
            ConfirmDialog(
                stringResource(R.string.proposal_accept), stringResource(R.string.proposal_accept_q), stringResource(R.string.proposal_accept),
                actions.busy, onDismiss = { accepting = null },
            ) { run { accept(p, null, null) } }
        }
    }
    enteringByHand?.let { p ->
        ByHandDialog(p.currency, actions.busy, onDismiss = { enteringByHand = null }) { amount -> run { byHand(p, amount) } }
    }
    dismissing?.let { p ->
        TextDialog(
            stringResource(R.string.proposal_dismiss), stringResource(R.string.proposal_dismiss_reason), stringResource(R.string.proposal_dismiss),
            actions.busy, minLength = 5, danger = true, onDismiss = { dismissing = null },
        ) { reason -> run { dismiss(p, reason) } }
    }
    ActionErrorDialog(actions)
}

/** A loss: who bears it and why, the two answers the web's accept form asks for. */
@Composable
private fun LossDialog(outcomes: List<com.zamzamint.ims.data.Choice>, busy: Boolean, onDismiss: () -> Unit, onConfirm: (String, String) -> Unit) {
    var outcome by remember { mutableStateOf<String?>(null) }
    var reason by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.proposal_accept)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(stringResource(R.string.proposal_who_bears), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                outcomes.forEach { c ->
                    Row(Modifier.fillMaxWidth().clickable { outcome = c.key }, verticalAlignment = Alignment.CenterVertically) {
                        RadioButton(selected = outcome == c.key, onClick = { outcome = c.key }, colors = RadioButtonDefaults.colors(selectedColor = Ims.Ink))
                        Text(c.label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                    }
                }
                OutlinedTextField(value = reason, onValueChange = { reason = it }, label = { Text(stringResource(R.string.proposal_loss_reason)) }, minLines = 2, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = {
            TextButton(onClick = { onConfirm(outcome.orEmpty(), reason) }, enabled = !busy && outcome != null && reason.isNotBlank()) {
                Text(stringResource(R.string.proposal_accept))
            }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

/** The net profit to share, entered by hand (a number, 0 or more, as on the web). */
@Composable
private fun ByHandDialog(currency: String, busy: Boolean, onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
    var amount by remember { mutableStateOf("") }
    val value = amount.trim().toBigDecimalOrNull()
    val ok = value != null && value.signum() >= 0
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.proposal_by_hand)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                OutlinedTextField(
                    value = amount, onValueChange = { amount = it.filter { ch -> ch.isDigit() || ch == '.' } },
                    label = { Text(stringResource(R.string.proposal_net_to_share, currency)) },
                    singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.fillMaxWidth(),
                )
                if (ok) Muted(Money.full(amount.trim(), currency))
                Text(stringResource(R.string.proposal_draft_note), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
            }
        },
        confirmButton = { TextButton(onClick = { onConfirm(amount) }, enabled = !busy && ok) { Text(stringResource(R.string.confirm)) } },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

// ================================================================ O16 Support messages

/** O16 Open questions from investors: unread first, then the latest message. */
@Composable
fun SupportListScreen(session: Session, load: suspend () -> List<ThreadRow>, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (ThreadRow) -> Unit) {
    PageFrame(stringResource(R.string.support_title), session, onBack, art = "ill_approvals") {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows, emptyArt = "ill_approvals") { t ->
                RowCard(onClick = { onOpen(t) }) {
                    if (t.unread) Pills { StatusPill(stringResource(R.string.unread), PillTone.Lime) }
                    Title(t.subject)
                    Muted(listOfNotNull(t.investor.takeIf { it.isNotBlank() }, t.phone).joinToString(" · "))
                    Muted(listOfNotNull(t.project, t.company.takeIf { it.isNotBlank() }, day(t.lastMessageAt).ifBlank { null }).joinToString(" · "))
                }
            }
        }
    }
}

/** O16 One conversation: the messages, an answer box and "close" (the web's SupportService). */
@Composable
fun SupportThreadScreen(
    session: Session,
    load: suspend () -> ThreadDetail,
    reply: suspend (String, Boolean) -> String?,
    close: suspend () -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    investorSide: Boolean = false,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var body by remember { mutableStateOf("") }
    var closeAfter by remember { mutableStateOf(false) }
    var closing by remember { mutableStateOf(false) }
    val run = runner(actions) { body = ""; closeAfter = false; closing = false; reload++ }

    PageFrame(stringResource(R.string.support_title), session, onBack, art = "ill_approvals") {
        Loadable(load, onSignedOut, reloadKey = reload) { t ->
            LazyColumn(
                // Desktop: the conversation at a readable width, centred.
                Modifier.fillMaxSize().deskCentre(com.zamzamint.ims.ui.desktop.CeoReadingWidth),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 32.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                item {
                    SoftPanel(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Pills {
                                if (t.status == "open") StatusPill(stringResource(R.string.support_open), PillTone.Lime)
                                else StatusPill(stringResource(R.string.support_closed), PillTone.Neutral)
                            }
                            Text(t.subject, fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Muted(listOfNotNull(t.investor.takeIf { it.isNotBlank() }, t.phone).joinToString(" · "))
                            Muted(listOfNotNull(t.project, t.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                            if (t.canClose) DangerTextButton(stringResource(R.string.support_close), enabled = !actions.busy) { closing = true }
                        }
                    }
                }
                items(t.messages) { m -> MessageBubble(m, mine = if (investorSide) !m.fromStaff else m.fromStaff) }
                item {
                    if (t.canReply) {
                        SoftPanel(Modifier.fillMaxWidth()) {
                            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                OutlinedTextField(
                                    value = body, onValueChange = { if (it.length <= 3000) body = it },
                                    label = { Text(stringResource(if (investorSide) R.string.support_your_message else R.string.support_your_answer)) }, minLines = 3, modifier = Modifier.fillMaxWidth(),
                                )
                                if (!investorSide) {
                                    Row(Modifier.fillMaxWidth().clickable { closeAfter = !closeAfter }, verticalAlignment = Alignment.CenterVertically) {
                                        Checkbox(checked = closeAfter, onCheckedChange = { closeAfter = it }, colors = CheckboxDefaults.colors(checkedColor = Ims.Ink, checkmarkColor = Ims.Lime))
                                        Text(stringResource(R.string.support_close_after), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                                    }
                                }
                                LimeActionButton(stringResource(if (investorSide) R.string.support_send_message else R.string.support_send), onClick = { run { reply(body, closeAfter) } }, enabled = !actions.busy && body.isNotBlank())
                            }
                        }
                    } else {
                        Muted(stringResource(R.string.review_view_only))
                    }
                }
            }
        }
    }

    if (closing) {
        ConfirmDialog(
            stringResource(R.string.support_close), stringResource(R.string.support_close_q), stringResource(R.string.support_close),
            actions.busy, onDismiss = { closing = false },
        ) { run { close() } }
    }
    ActionErrorDialog(actions)
}

/** The reader's own messages on the right in soft lime; the other side's on the left in white (DESIGN.md §9: no dark slabs). */
@Composable
private fun MessageBubble(m: SupportMessageRow, mine: Boolean) {
    Box(Modifier.fillMaxWidth(), contentAlignment = if (mine) Alignment.CenterEnd else Alignment.CenterStart) {
        Column(
            Modifier.fillMaxWidth(0.85f)
                .clip(RoundedCornerShape(20.dp))
                .background(if (mine) Pastel.Lime.bg else Ims.Surface)
                .border(1.dp, Color(0xFFEDEFE8), RoundedCornerShape(20.dp))
                .padding(horizontal = 14.dp, vertical = 10.dp),
        ) {
            Text(
                listOf(m.by, day(m.sentAt)).filter { it.isNotBlank() }.joinToString(" · "),
                style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted,
            )
            Spacer(Modifier.height(4.dp))
            Text(m.body, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
        }
    }
}