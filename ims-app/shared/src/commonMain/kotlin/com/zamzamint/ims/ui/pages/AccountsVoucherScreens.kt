package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.horizontalScroll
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
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.WaitingVoucher
import com.zamzamint.ims.data.WaitingVouchers
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import com.zamzamint.ims.ui.desktop.CeoReadingWidth
import com.zamzamint.ims.ui.desktop.DeskGrid
import com.zamzamint.ims.ui.desktop.deskCentre
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.home.Loadable
import kotlinx.coroutines.launch

/*
 * Accounts Center phase 3 (docs/mobile-app/ACCOUNTS-PLAN.md "ধাপ ৩: Voucher"): the vouchers waiting for a
 * decision, opened from "Needs a look" on the Accounts page. Check / Approve / Reject are the web Voucher
 * list's own actions through VoucherService; a button shows only when the server's `can` allows it.
 * CEO look; on a desktop the vouchers sit in a grid (DESKTOP-WEB-PLAN §4.2), on the phone one under another.
 */

private enum class VoucherAction { Verify, Approve, Reject }

@Composable
fun AccountsVouchersScreen(
    session: Session,
    repo: Repository,
    companyId: Long,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    PageFrame(stringResource(R.string.accv_title), session, onBack) {
        Loadable(load = { repo.accountsVouchers(session, companyId) }, onSignedOut = onSignedOut, reloadKey = reload) { data ->
            VouchersBody(session, repo, data, onSignedOut, onChanged = { reload++ })
        }
    }
}

@Composable
private fun VouchersBody(session: Session, repo: Repository, data: WaitingVouchers, onSignedOut: () -> Unit, onChanged: () -> Unit) {
    val cur = data.currency
    var asking by remember { mutableStateOf<Pair<WaitingVoucher, VoucherAction>?>(null) }
    val desk = isDesktop()
    val columns = if (desk) desktopColumns(minCell = 420.dp, max = 2) else 1

    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 4.dp, bottom = pageBottom()),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Row(Modifier.deskCentre(CeoReadingWidth), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.weight(1f)) {
                BentoSummary(
                    value = Money.short(data.amount, cur),
                    label = stringResource(R.string.accv_total) + " · " + Money.digits(stringResource(R.string.accv_count, data.count)),
                    icon = CeoIcons.HourglassTop,
                )
            }
            Spacer(Modifier.width(8.dp))
            InfoTipButton(stringResource(R.string.accv_info), stringResource(R.string.accv_title))
        }

        if (data.items.isEmpty()) {
            Box(Modifier.deskCentre(CeoReadingWidth)) { EmptyBento(stringResource(R.string.accv_none), compact = true) }
        } else if (columns > 1) {
            DeskGrid(data.items, columns) { v -> VoucherCard(v, cur) { action -> asking = v to action } }
        } else {
            data.items.forEach { v -> VoucherCard(v, cur) { action -> asking = v to action } }
        }
    }

    asking?.let { (voucher, action) ->
        DecideDialog(
            voucher, action, cur,
            onDismiss = { asking = null },
            run = { reason ->
                val done = repo.decideVoucher(
                    session, data.companyId, voucher.id,
                    when (action) { VoucherAction.Verify -> "verify"; VoucherAction.Approve -> "approve"; VoucherAction.Reject -> "reject" },
                    reason,
                )
                AppToast.show(done.message.orEmpty())
                asking = null
                onChanged()
            },
            onSignedOut = onSignedOut,
        )
    }
}

@Composable
private fun VoucherCard(v: WaitingVoucher, cur: String, onAction: (VoucherAction) -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(horizontal = 14.dp, vertical = 14.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(if (v.isCredit) CeoIcons.Savings else CeoIcons.Payments, if (v.isCredit) Pastel.Mint else Pastel.Peach, 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    v.transactionTypeLabel ?: v.typeLabel, style = MaterialTheme.typography.titleMedium, color = Ims.Ink,
                    maxLines = 2, overflow = TextOverflow.Ellipsis,
                )
                Text(
                    listOfNotNull(v.number.ifBlank { null }, v.typeLabel.ifBlank { null }, v.createdAt?.let { Money.digits(it) }).joinToString(" · "),
                    style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis,
                )
            }
            Spacer(Modifier.width(8.dp))
            Column(horizontalAlignment = Alignment.End) {
                Text(Money.full(v.amount, cur), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                Spacer(Modifier.height(4.dp))
                StatusPill(v.statusLabel.ifBlank { v.status }, if (v.status == "verified") PillTone.Lime else PillTone.Amber, compact = true)
            }
        }
        Spacer(Modifier.height(10.dp))
        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Fact(stringResource(R.string.accv_account), v.account)
            Fact(stringResource(R.string.accv_party), v.party)
            Fact(stringResource(R.string.accv_category), v.expenseCategory)
            Fact(stringResource(R.string.accv_purpose), v.purpose)
            Fact(stringResource(R.string.accv_remarks), v.remarks)
            Fact(stringResource(R.string.accv_paid_by), v.paymentMethod)
            Fact(stringResource(R.string.accv_txn), v.transactionId)
            val who = listOfNotNull(
                v.submittedBy?.let { stringResource(R.string.accv_written_by, it) },
                v.verifiedBy?.let { stringResource(R.string.accv_checked_by, it) },
            )
            if (who.isNotEmpty()) Text(who.joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
            if (v.attachments > 0) Text(Money.digits(stringResource(R.string.accv_files, v.attachments)), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
            if (v.resellerPayout) Text(stringResource(R.string.accv_payout_note), style = MaterialTheme.typography.bodySmall, color = Pastel.Amber.fg)
            if (v.isCredit && v.status == "pending" && v.can.verify) {
                Text(stringResource(R.string.accv_credit_first), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
            }
        }
        if (v.can.verify || v.can.approve || v.can.reject) {
            Spacer(Modifier.height(12.dp))
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                if (v.can.approve) TintPillButton(stringResource(R.string.accv_approve), { onAction(VoucherAction.Approve) }, tone = Pastel.Lime, strong = true)
                if (v.can.verify) TintPillButton(stringResource(R.string.accv_verify), { onAction(VoucherAction.Verify) }, tone = Pastel.Sky)
                if (v.can.reject) TintPillButton(stringResource(R.string.accv_reject), { onAction(VoucherAction.Reject) }, tone = Pastel.Rose)
            }
        }
    }
}

@Composable
private fun Fact(label: String, value: String?) {
    if (value.isNullOrBlank()) return
    Row {
        Text("$label: ", style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        Text(value, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, maxLines = 3, overflow = TextOverflow.Ellipsis)
    }
}

/** The web's confirmation before each action; Reject asks for the reason (required, as on the web). */
@Composable
private fun DecideDialog(
    v: WaitingVoucher,
    action: VoucherAction,
    cur: String,
    onDismiss: () -> Unit,
    run: suspend (reason: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var reason by remember { mutableStateOf("") }
    val canGo = !busy && (action != VoucherAction.Reject || reason.isNotBlank())

    fun go() {
        if (!canGo) return
        busy = true
        error = null
        scope.launch {
            runCatching { run(reason.takeIf { action == VoucherAction.Reject }) }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
            busy = false
        }
    }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        containerColor = Color.White,
        shape = RoundedCornerShape(28.dp),
        title = {
            Text(
                stringResource(
                    when (action) {
                        VoucherAction.Verify -> R.string.accv_verify_q
                        VoucherAction.Approve -> R.string.accv_approve_q
                        VoucherAction.Reject -> R.string.accv_reject_q
                    },
                ),
                style = MaterialTheme.typography.titleMedium,
            )
        },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(
                    listOfNotNull(v.number.ifBlank { null }, v.transactionTypeLabel ?: v.typeLabel, Money.full(v.amount, cur)).joinToString(" · "),
                    style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted,
                )
                if (action == VoucherAction.Reject) {
                    OutlinedTextField(
                        value = reason,
                        onValueChange = { reason = it },
                        label = { Text(stringResource(R.string.accv_reason)) },
                        minLines = 2,
                        shape = RoundedCornerShape(16.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                error?.let { Text(errorText(it), color = Pastel.Rose.fg, fontSize = 13.sp) }
            }
        },
        confirmButton = {
            if (busy) CircularProgressIndicator(strokeWidth = 3.dp)
            else TextButton(onClick = ::go, enabled = canGo) {
                Text(
                    stringResource(
                        when (action) {
                            VoucherAction.Verify -> R.string.accv_verify
                            VoucherAction.Approve -> R.string.accv_approve
                            VoucherAction.Reject -> R.string.accv_reject
                        },
                    ),
                )
            }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.mgr_close)) } },
    )
}
