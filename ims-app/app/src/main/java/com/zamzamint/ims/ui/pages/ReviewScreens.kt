package com.zamzamint.ims.ui.pages

import android.graphics.BitmapFactory
import android.widget.Toast
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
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
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.DraftRow
import com.zamzamint.ims.data.KycDetail
import com.zamzamint.ims.data.KycPicture
import com.zamzamint.ims.data.KycRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.RequestRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftCard
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

/*
 * Phase 2 office pages (docs/mobile-app/ARCHITECTURE.md O9, O14, O15): KYC
 * review, investor requests and new applications. The ERP decides everything
 * (same permissions and services as the web); the app shows the buttons the
 * server says this person may use, and what needs the web's money form or
 * editing says so instead of copying that form.
 */

// ---------------------------------------------------------------- shared

/** Runs one action at a time; shows the ERP's own message (or "Done") and the ERP's reason when it says no. */
private class Actions {
    var busy by mutableStateOf(false)
    var error by mutableStateOf<Throwable?>(null)
}

@Composable
private fun rememberActions() = remember { Actions() }

@Composable
private fun ActionErrorDialog(actions: Actions) {
    actions.error?.let { e ->
        AlertDialog(
            onDismissRequest = { actions.error = null },
            text = { Text(errorText(e)) },
            confirmButton = { TextButton(onClick = { actions.error = null }) { Text(stringResource(R.string.back), color = Ims.Ink) } },
            containerColor = Ims.Surface,
        )
    }
}

@Composable
private fun runner(actions: Actions, onDone: () -> Unit): (suspend () -> String?) -> Unit {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val doneText = stringResource(R.string.done_ok)
    return { block ->
        if (!actions.busy) {
            actions.busy = true
            scope.launch {
                runCatching { block() }
                    .onSuccess { message ->
                        Toast.makeText(context, message?.takeIf { it.isNotBlank() } ?: doneText, Toast.LENGTH_SHORT).show()
                        onDone()
                    }
                    .onFailure { actions.error = it }
                actions.busy = false
            }
        }
    }
}

@Composable
private fun ConfirmDialog(title: String, text: String, confirmText: String, busy: Boolean, onDismiss: () -> Unit, onConfirm: () -> Unit) {
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(title) },
        text = { Text(text) },
        confirmButton = { TextButton(onClick = onConfirm, enabled = !busy) { Text(confirmText, color = Ims.Ink) } },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel), color = Ims.TextMuted) } },
        containerColor = Ims.Surface,
    )
}

/** A dialog with one text box; [minLength] 0 means the text may stay empty. */
@Composable
private fun TextDialog(
    title: String,
    label: String,
    confirmText: String,
    busy: Boolean,
    minLength: Int,
    danger: Boolean,
    onDismiss: () -> Unit,
    onConfirm: (String) -> Unit,
) {
    var text by remember { mutableStateOf("") }
    val tooShort = text.trim().length < minLength
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(title) },
        text = {
            Column {
                OutlinedTextField(value = text, onValueChange = { text = it }, label = { Text(label) }, minLines = 2, modifier = Modifier.fillMaxWidth())
                if (text.isNotEmpty() && tooShort && minLength > 1) {
                    Text(stringResource(R.string.remove_reason_short), color = Ims.Red, style = MaterialTheme.typography.labelMedium)
                }
            }
        },
        confirmButton = {
            TextButton(onClick = { onConfirm(text) }, enabled = !busy && !tooShort) { Text(confirmText, color = if (danger) Ims.Red else Ims.Ink) }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel), color = Ims.TextMuted) } },
        containerColor = Ims.Surface,
    )
}

@Composable
private fun DangerTextButton(text: String, enabled: Boolean, onClick: () -> Unit) {
    TextButton(onClick = onClick, enabled = enabled) { Text(text, color = Ims.Red, style = MaterialTheme.typography.labelLarge) }
}

@Composable
private fun Buttons(content: @Composable () -> Unit) {
    Row(Modifier.padding(top = 6.dp), horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.CenterVertically) { content() }
}

private fun day(iso: String?) = iso?.take(10).orEmpty()

// ================================================================ O9 KYC review

/** O9 The KYC waiting for review, newest first. */
@Composable
fun KycListScreen(session: Session, load: suspend () -> List<KycRow>, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (KycRow) -> Unit) {
    PageFrame(stringResource(R.string.kyc_title), session, onBack, art = "ill_approvals") {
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

    PageFrame(stringResource(R.string.kyc_title), session, onBack, art = "ill_approvals") {
        Loadable(load, onSignedOut, reloadKey = reload) { d ->
            CardList(d.pictures, header = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    SoftCard(Modifier.fillMaxWidth()) {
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
                    SoftCard(Modifier.fillMaxWidth()) {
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
    SoftCard(Modifier.fillMaxWidth()) {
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
                            BitmapFactory.decodeByteArray(bytes, 0, bytes.size)?.asImageBitmap() ?: error("not an image")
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
                SoftCard(Modifier.fillMaxWidth()) {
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

    PageFrame(stringResource(R.string.drafts_title), session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut, reloadKey = reload) { rows ->
            CardList(rows) { d ->
                SoftCard(Modifier.fillMaxWidth()) {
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
