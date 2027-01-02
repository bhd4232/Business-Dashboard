package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AccountsOptions
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.MoneyAccountRow
import com.zamzamint.ims.data.MoneyInBody
import com.zamzamint.ims.data.MoneyInCustomer
import com.zamzamint.ims.data.MoneyInInvoice
import com.zamzamint.ims.data.MoneyInInvoices
import com.zamzamint.ims.data.MoneyInCustomers
import com.zamzamint.ims.data.MoneyInSource
import com.zamzamint.ims.data.VoucherDone
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ImsAlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

// ================================================================ "Money came in" (ERP audit A3, 2027-01-02)
//
// docs/mobile-app/ERP-AUDIT-2027-01.md A3 and ACCOUNTS-PLAN.md ধাপ ৩: the web's credit voucher
// (Vouchers → New → Credit Voucher), written from the Accounts Center. The server sends it through
// VoucherService::submit() with the web's own checks, so it waits like every credit voucher: the money
// reaches the account only once someone verifies it and then approves it (Accounts → waiting vouchers).

/** What "Money came in" asks the server. Kept apart from [AccountsActions] so older callers need no change. */
class MoneyInActions(
    val customers: suspend (companyId: Long, q: String) -> MoneyInCustomers,
    val invoices: suspend (companyId: Long, customerId: Long) -> MoneyInInvoices,
    val save: suspend (companyId: Long, body: MoneyInBody) -> VoucherDone,
)

/**
 * The form: which account the money came into, how much, from which customer and for which of their
 * orders (both optional, as on the web), how the news came (WhatsApp, SMS …), the bank or bKash
 * transaction ID, and a note.
 */
@Composable
internal fun MoneyInDialog(
    companyId: Long,
    cur: String,
    loadOptions: suspend (Long) -> AccountsOptions,
    actions: MoneyInActions,
    onSignedOut: () -> Unit,
    onDismiss: () -> Unit,
    onSaved: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var options by remember { mutableStateOf<AccountsOptions?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }

    var account by remember { mutableStateOf<MoneyAccountRow?>(null) }
    var amount by remember { mutableStateOf("") }
    var query by remember { mutableStateOf("") }
    var found by remember { mutableStateOf<List<MoneyInCustomer>>(emptyList()) }
    var customer by remember { mutableStateOf<MoneyInCustomer?>(null) }
    var invoices by remember { mutableStateOf<List<MoneyInInvoice>?>(null) }
    val picked = remember { mutableStateListOf<Long>() }
    var source by remember { mutableStateOf<MoneyInSource?>(null) }
    var txn by remember { mutableStateOf("") }
    var note by remember { mutableStateOf("") }

    fun failed(e: Throwable) {
        if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = com.zamzamint.ims.ui.auth.errorMessage(e)
    }

    LaunchedEffect(companyId) {
        runCatching { loadOptions(companyId) }.onSuccess { options = it }.onFailure(::failed)
    }
    // The customer search waits for a short pause in typing, then asks the server (name or phone).
    LaunchedEffect(query, customer) {
        if (customer != null || query.trim().length < 2) { found = emptyList(); return@LaunchedEffect }
        delay(350)
        runCatching { actions.customers(companyId, query.trim()) }.onSuccess { found = it.items }.onFailure(::failed)
    }
    LaunchedEffect(customer) {
        picked.clear()
        invoices = null
        val c = customer ?: return@LaunchedEffect
        runCatching { actions.invoices(companyId, c.id) }.onSuccess { invoices = it.items }.onFailure(::failed)
    }

    val canSave = !busy && options != null && account != null && (amount.trim().toDoubleOrNull() ?: 0.0) > 0.0

    fun save() {
        val a = account ?: return
        if (!canSave) return
        busy = true
        error = null
        scope.launch {
            runCatching {
                actions.save(
                    companyId,
                    MoneyInBody(
                        accountId = a.id,
                        amount = amount.trim(),
                        customerId = customer?.id,
                        orderIds = picked.toList(),
                        confirmationSource = source?.key,
                        transactionId = txn.trim().ifBlank { null },
                        purpose = note.trim().ifBlank { null },
                    ),
                )
            }.onSuccess { done ->
                AppToast.show(done.message)
                onSaved()
            }.onFailure(::failed)
            busy = false
        }
    }

    val title = stringResource(R.string.acc_money_in)
    ImsAlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(title, modifier = Modifier.weight(1f))
                InfoTipButton(stringResource(R.string.acc_money_in_info), title)
            }
        },
        text = {
            Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                val opts = options
                val accounts = opts?.accounts.orEmpty()
                if (opts != null && accounts.isEmpty()) {
                    Text(stringResource(R.string.acc_no_accounts), color = Ims.Amber, fontSize = 13.sp)
                }
                DropField(stringResource(R.string.acc_money_in_to), stringResource(R.string.acc_pick_account), accounts, account, { it.name }, { it.typeLabel }) { account = it }
                OutlinedTextField(
                    amount, { v -> amount = v.filter { it.isDigit() || it == '.' } },
                    label = { Text(stringResource(R.string.acc_amount)) },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true, modifier = Modifier.fillMaxWidth(),
                )

                // Who paid (optional): search by name or phone, then tick their orders (optional too).
                val c = customer
                if (c == null) {
                    OutlinedTextField(
                        query, { query = it.take(60) },
                        label = { Text(stringResource(R.string.acc_money_in_customer)) },
                        placeholder = { Text(stringResource(R.string.acc_money_in_customer_hint)) },
                        leadingIcon = { Icon(CeoIcons.Search, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp)) },
                        singleLine = true, modifier = Modifier.fillMaxWidth(),
                    )
                    found.forEach { f ->
                        PickRow(f.name, f.phone, selected = false) { customer = f; query = "" }
                    }
                    if (query.trim().length >= 2 && found.isEmpty()) {
                        Text(stringResource(R.string.acc_money_in_no_customer), color = Ims.TextMuted, fontSize = 13.sp)
                    }
                } else {
                    PickRow(c.name, c.phone, selected = true, trailing = stringResource(R.string.acc_money_in_change)) { customer = null }
                    val list = invoices
                    if (list != null && list.isNotEmpty()) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(stringResource(R.string.acc_money_in_invoices), color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 14.sp, modifier = Modifier.weight(1f))
                            InfoTipButton(stringResource(R.string.acc_money_in_invoices_info), stringResource(R.string.acc_money_in_invoices))
                        }
                        list.forEach { inv ->
                            val on = inv.id in picked
                            Row(
                                Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).pressable { if (on) picked.remove(inv.id) else picked.add(inv.id) }.padding(vertical = 2.dp),
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Checkbox(checked = on, onCheckedChange = { if (it) picked.add(inv.id) else picked.remove(inv.id) }, colors = CheckboxDefaults.colors(checkedColor = Ims.Ink, checkmarkColor = Ims.Lime))
                                Column(Modifier.weight(1f)) {
                                    Text(inv.number, color = Ims.Ink, fontWeight = FontWeight.SemiBold, fontSize = 14.sp, maxLines = 1)
                                    val due = (inv.due.toDoubleOrNull() ?: 0.0) > 0.0
                                    Text(
                                        if (due) Money.digits(stringResource(R.string.acc_money_in_due, Money.full(inv.due, cur))) else stringResource(R.string.acc_money_in_paid),
                                        color = if (due) Ims.Amber else Ims.TextMuted, fontSize = 12.sp,
                                    )
                                }
                            }
                        }
                    } else if (list != null) {
                        Text(stringResource(R.string.acc_money_in_no_invoices), color = Ims.TextMuted, fontSize = 13.sp)
                    }
                }

                if (opts != null && opts.confirmationSources.isNotEmpty()) {
                    DropField(
                        stringResource(R.string.acc_money_in_how), stringResource(R.string.acc_money_in_how_hint), opts.confirmationSources, source, { it.label },
                        clearable = true, onClear = { source = null },
                    ) { source = it }
                }
                OutlinedTextField(txn, { txn = it.take(120) }, label = { Text(stringResource(R.string.acc_money_in_txn)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(note, { note = it.take(255) }, label = { Text(stringResource(R.string.acc_note)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                error?.let { Text(it, color = Ims.Red, fontSize = 13.sp) }
            }
        },
        confirmButton = { ImsTextButton(onClick = { save() }, enabled = canSave) { Text(stringResource(R.string.acc_save)) } },
        dismissButton = { ImsTextButton(onClick = { if (!busy) onDismiss() }) { Text(stringResource(R.string.acc_cancel)) } },
    )
}

/** One customer in the search list, or the one picked (with "Change"). */
@Composable
private fun PickRow(name: String, phone: String?, selected: Boolean, trailing: String? = null, onClick: () -> Unit) {
    val shape = RoundedCornerShape(16.dp)
    Row(
        Modifier.fillMaxWidth().clip(shape).background(Color.White)
            .border(if (selected) 1.5.dp else 1.dp, if (selected) Ims.Lime else Color(0xFFECEFE9), shape)
            .pressable(onClick = onClick)
            .padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(CeoIcons.Person, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            Text(name, color = Ims.Ink, fontWeight = FontWeight.SemiBold, fontSize = 14.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            if (!phone.isNullOrBlank()) Text(phone, color = Ims.TextMuted, fontSize = 12.sp, maxLines = 1)
        }
        if (trailing != null) Text(trailing, color = Ims.LimeDeep, fontWeight = FontWeight.Bold, fontSize = 13.sp)
    }
}
