package com.zamzamint.ims.ui.manager

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Info
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CompanyRef
import com.zamzamint.ims.data.TradeAccount
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.staff.CircleButton
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffActionPill
import com.zamzamint.ims.ui.staff.StaffChip
import com.zamzamint.ims.ui.staff.StaffSearch
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.staffText
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.launch
import com.zamzamint.ims.data.DocFile
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.time.DateTimeFormatter
import com.zamzamint.ims.platform.time.Locale
import com.zamzamint.ims.platform.nowMillis
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * Shared pieces of the Manager portal pages (M2 on): the company the pages are open on,
 * a paged list, form fields and the ⓘ, all in the Staff look. Business rules stay on the
 * server: these only collect what the person types and show what the server sends.
 */

/** The Trade Portal company the Manager pages are open on (null = the person's default), kept while the app runs. */
object ManagerCompany {
    var selected by mutableStateOf<Long?>(null)
}

/** Home's "New item" quick job opens the Stock tab with the new-item window already open. */
object ManagerIntent {
    var newItem by mutableStateOf(false)
}

/** Company tabs, only when the person has more than one Trade Portal company. */
@Composable
internal fun ManagerCompanyTabs(companies: List<CompanyRef>, current: Long, onPick: (Long) -> Unit) {
    if (companies.size < 2) return
    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        companies.forEach { c -> StaffChip(c.name, c.id == current) { if (c.id != current) onPick(c.id) } }
    }
}

/** A list the server sends in pages: the first page, the rows so far, "load more", errors. */
@Stable
internal class PagedState<P, R>(private val scope: CoroutineScope, private val fetch: suspend (Int) -> P, private val rowsOf: (P) -> List<R>, private val moreOf: (P) -> Boolean, private val onSignedOut: () -> Unit) {
    var head by mutableStateOf<P?>(null)
    var rows by mutableStateOf<List<R>>(emptyList())
    var hasMore by mutableStateOf(false)
    var loading by mutableStateOf(false)
    var error by mutableStateOf<Throwable?>(null)
    private var page = 1

    suspend fun loadFirst() {
        loading = true
        error = null
        runCatching { fetch(1) }
            .onSuccess { p -> head = p; rows = rowsOf(p); hasMore = moreOf(p); page = 1 }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
        loading = false
    }

    /** "Try again" after an error: page 1 when nothing is shown yet, else the next page. */
    fun retry() {
        error = null
        if (rows.isEmpty()) scope.launch { loadFirst() } else more()
    }

    fun more() {
        if (loading || !hasMore) return
        scope.launch {
            loading = true
            runCatching { fetch(page + 1) }
                .onSuccess { p -> rows = rows + rowsOf(p); hasMore = moreOf(p); page += 1 }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
            loading = false
        }
    }
}

/** Loads page 1 again whenever [key] changes (filters, search, company) or [reload] goes up. */
@Composable
internal fun <P, R> rememberPaged(key: Any, reload: Int, fetch: suspend (Int) -> P, rowsOf: (P) -> List<R>, moreOf: (P) -> Boolean, onSignedOut: () -> Unit): PagedState<P, R> {
    val scope = rememberCoroutineScope()
    val state = remember { PagedState(scope, fetch, rowsOf, moreOf, onSignedOut) }
    LaunchedEffect(key, reload) {
        // A short pause so typing in the search box asks the server once.
        kotlinx.coroutines.delay(250)
        state.loadFirst()
    }
    return state
}

/** The bottom of a paged list: a spinner, an error with "Try again", or "Load more". */
@Composable
internal fun PagedFooter(state: PagedState<*, *>) {
    Box(Modifier.fillMaxWidth().padding(vertical = 8.dp), contentAlignment = Alignment.Center) {
        when {
            state.loading -> CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
            state.error != null -> Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Text(errorText(state.error!!), style = staffText(13.sp, FontWeight.Normal, Staff.Red))
                Spacer(Modifier.padding(4.dp))
                StaffActionPill(stringResource(R.string.retry), strong = true) { state.retry() }
            }
            state.hasMore -> StaffActionPill(stringResource(R.string.mgr_load_more), Tint.Plain) { state.more() }
        }
    }
}

/** ⓘ: help text opens from this icon, never printed as grey text (CLAUDE.md, DESIGN.md §1). */
@Composable
internal fun MgrTip(text: String) {
    var open by remember { mutableStateOf(false) }
    CircleButton(Icons.Outlined.Info, stringResource(R.string.info_tip_title), { open = true }, size = 32.dp)
    if (open) {
        AlertDialog(
            onDismissRequest = { open = false },
            containerColor = Color.White,
            shape = RoundedCornerShape(28.dp),
            title = { Text(stringResource(R.string.info_tip_title), style = staffText(17.sp, FontWeight.SemiBold)) },
            text = { Text(text, style = staffText(14.sp)) },
            confirmButton = { TextButton(onClick = { open = false }) { Text(stringResource(R.string.ok)) } },
        )
    }
}

/** A labelled form row: the label (and its ⓘ) above the field. */
@Composable
internal fun MgrLabel(label: String, tip: String? = null, required: Boolean = false) {
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.heightIn(min = 32.dp)) {
        Text(label + if (required) " *" else "", style = staffText(12.5.sp, FontWeight.SemiBold, Staff.Muted), modifier = Modifier.weight(1f, fill = false))
        if (tip != null) {
            Spacer(Modifier.width(6.dp))
            MgrTip(tip)
        }
    }
}

@Composable
internal fun MgrField(
    value: String,
    onChange: (String) -> Unit,
    label: String,
    hint: String? = null,
    keyboard: KeyboardType = KeyboardType.Text,
    minLines: Int = 1,
    tip: String? = null,
    required: Boolean = false,
    modifier: Modifier = Modifier.fillMaxWidth(),
) {
    Column(modifier) {
        MgrLabel(label, tip, required)
        OutlinedTextField(
            value = value,
            onValueChange = onChange,
            placeholder = hint?.let { { Text(it, color = Staff.Faint) } },
            singleLine = minLines == 1,
            minLines = minLines,
            keyboardOptions = KeyboardOptions(keyboardType = keyboard),
            textStyle = staffText(14.5.sp, FontWeight.Medium),
            shape = RoundedCornerShape(18.dp),
            colors = mgrFieldColors(),
            modifier = Modifier.fillMaxWidth(),
        )
    }
}

@Composable
internal fun mgrFieldColors() = OutlinedTextFieldDefaults.colors(
    focusedBorderColor = Staff.Ink,
    unfocusedBorderColor = Staff.Bar.copy(alpha = 0.6f),
    focusedContainerColor = Color.White,
    unfocusedContainerColor = Color.White,
    cursorColor = Staff.Ink,
)

/** "10 Dec 2026" from "2026-12-10" (blank stays blank). */
internal fun shownDate(iso: String): String =
    runCatching { LocalDate.parse(iso).format(DateTimeFormatter.ofPattern("d MMM yyyy", Locale.getDefault())) }.getOrDefault(iso)

/**
 * A day from the calendar, not after today (the web's maxDate(now())) unless [allowFuture]
 * (an ETA, an ETD); [optional] fields can be cleared.
 */
@Composable
internal fun MgrDateField(value: String, onChange: (String) -> Unit, label: String, optional: Boolean = false, required: Boolean = false, allowFuture: Boolean = false, modifier: Modifier = Modifier.fillMaxWidth()) {
    val pickDate = com.zamzamint.ims.platform.rememberDatePicker { onChange(it.toString()) }
    val day = runCatching { LocalDate.parse(value) }.getOrNull()
    Column(modifier) {
        MgrLabel(label, required = required)
        Box(Modifier.fillMaxWidth()) {
            OutlinedTextField(
                value = day?.let { shownDate(value) } ?: "",
                onValueChange = {},
                readOnly = true,
                singleLine = true,
                textStyle = staffText(14.5.sp, FontWeight.Medium),
                trailingIcon = { Icon(Icons.Outlined.CalendarMonth, null, tint = Staff.Muted) },
                shape = RoundedCornerShape(18.dp),
                colors = mgrFieldColors(),
                modifier = Modifier.fillMaxWidth(),
            )
            Box(
                Modifier.matchParentSize().clickable {
                    val start = day ?: LocalDate.now()
                    pickDate(start, null, if (allowFuture) null else com.zamzamint.ims.platform.time.LocalDate.now())
                },
            )
        }
        if (optional && day != null) {
            Text(
                stringResource(R.string.mgr_clear_date),
                style = staffText(12.sp, FontWeight.SemiBold, Staff.Muted),
                modifier = Modifier.padding(top = 4.dp, start = 4.dp).clickable { onChange("") },
            )
        }
    }
}

/** "Where the money went": the cash and bank accounts as chips; the web's callout when there is none. */
@Composable
internal fun MgrAccountPicker(accounts: List<TradeAccount>, selected: Long?, onPick: (Long) -> Unit, tip: String? = null, required: Boolean = true) {
    Column {
        MgrLabel(stringResource(R.string.mgr_where_money_went), tip, required)
        if (accounts.isEmpty()) {
            Text(stringResource(R.string.mgr_no_account_yet), style = staffText(13.sp, FontWeight.Medium, Tint.Amber.fg))
        } else {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                accounts.forEach { a -> StaffChip(a.name, a.id == selected) { onPick(a.id) } }
            }
        }
    }
}

/** A field that opens a searchable list (buyer from the list, item from stock). */
@Composable
internal fun MgrPickField(label: String, shown: String?, hint: String, tip: String? = null, onClear: (() -> Unit)?, onOpen: () -> Unit) {
    Column(Modifier.fillMaxWidth()) {
        MgrLabel(label, tip)
        Box(Modifier.fillMaxWidth()) {
            OutlinedTextField(
                value = shown ?: "",
                onValueChange = {},
                readOnly = true,
                singleLine = true,
                placeholder = { Text(hint, color = Staff.Faint) },
                textStyle = staffText(14.5.sp, FontWeight.Medium),
                shape = RoundedCornerShape(18.dp),
                colors = mgrFieldColors(),
                modifier = Modifier.fillMaxWidth(),
            )
            Box(Modifier.matchParentSize().clickable(onClick = onOpen))
        }
        if (shown != null && onClear != null) {
            Text(
                stringResource(R.string.mgr_clear_choice),
                style = staffText(12.sp, FontWeight.SemiBold, Staff.Muted),
                modifier = Modifier.padding(top = 4.dp, start = 4.dp).clickable(onClick = onClear),
            )
        }
    }
}

/** The searchable list behind [MgrPickField]. */
@Composable
internal fun <T> MgrPickerDialog(title: String, options: List<T>, labelOf: (T) -> String, noteOf: (T) -> String? = { null }, onPick: (T) -> Unit, onDismiss: () -> Unit) {
    var q by remember { mutableStateOf("") }
    val shown = options.filter { q.isBlank() || labelOf(it).contains(q.trim(), ignoreCase = true) || (noteOf(it) ?: "").contains(q.trim(), ignoreCase = true) }
    AlertDialog(
        onDismissRequest = onDismiss,
        containerColor = Color.White,
        shape = RoundedCornerShape(28.dp),
        title = { Text(title, style = staffText(18.sp, FontWeight.SemiBold)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                StaffSearch(q, { q = it }, stringResource(R.string.mgr_search))
                LazyColumn(Modifier.heightIn(max = 380.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    items(shown) { o ->
                        Column(
                            Modifier.fillMaxWidth().background(Staff.PageSoft, RoundedCornerShape(16.dp)).clickable { onPick(o) }.padding(horizontal = 12.dp, vertical = 10.dp),
                        ) {
                            Text(labelOf(o), style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                            noteOf(o)?.takeIf { it.isNotBlank() }?.let { Text(it, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis) }
                        }
                    }
                }
            }
        },
        confirmButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.mgr_close)) } },
    )
}

/** A dialog of the Manager pages: white, rounded, a black save pill and a quiet cancel. */
@Composable
internal fun MgrDialog(
    title: String,
    saveLabel: String,
    canSave: Boolean,
    busy: Boolean,
    error: Throwable?,
    onDismiss: () -> Unit,
    onSave: () -> Unit,
    danger: Boolean = false,
    content: @Composable () -> Unit,
) {
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        containerColor = Color.White,
        shape = RoundedCornerShape(28.dp),
        showClose = false,
        tone = if (danger) com.zamzamint.ims.ui.components.DialogTone.Danger else com.zamzamint.ims.ui.components.DialogTone.Plain,
        title = {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(title, style = staffText(18.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                IconButton(onClick = { if (!busy) onDismiss() }) { Icon(Icons.Outlined.Close, stringResource(R.string.mgr_close), tint = Staff.Muted) }
            }
        },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                content()
                if (error != null) Text(errorText(error), style = staffText(13.sp, FontWeight.Medium, Staff.Red))
            }
        },
        confirmButton = {
            if (busy) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
            else StaffActionPill(saveLabel, if (danger) Tint.Rose else Tint.Lime, strong = !danger, enabled = canSave, onClick = onSave)
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.mgr_close)) } },
    )
}

/**
 * Runs a server action from a dialog: busy while it runs, the server's refusal shown in the
 * dialog, sign-in again when the token is gone. [then] gets the result on success.
 */
@Stable
internal class MgrAction(private val scope: CoroutineScope, private val onSignedOut: () -> Unit) {
    var busy by mutableStateOf(false)
    var error by mutableStateOf<Throwable?>(null)

    fun <T> run(work: suspend () -> T, then: (T) -> Unit) {
        if (busy) return
        busy = true
        error = null
        scope.launch {
            runCatching { work() }
                .onSuccess(then)
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
            busy = false
        }
    }

    fun reset() {
        error = null
    }
}

@Composable
internal fun rememberMgrAction(onSignedOut: () -> Unit): MgrAction {
    val scope = rememberCoroutineScope()
    return remember { MgrAction(scope, onSignedOut) }
}

/** A short toast with the server's message ("Money received", "Challan cancelled"…). */
@Composable
internal fun rememberToast(): (String?) -> Unit {
    return remember { { text: String? -> if (!text.isNullOrBlank()) com.zamzamint.ims.ui.components.AppToast.show(text) } }
}

/** Opens a PDF the server made, or hands it to the Android share sheet (WhatsApp, e-mail…). */
@Stable
internal class MgrPdf(
    val open: (download: suspend () -> DocFile) -> Unit,
    val share: (download: suspend () -> DocFile) -> Unit,
    val busy: () -> Boolean,
    val error: () -> Throwable?,
    val clearError: () -> Unit,
)

@Composable
internal fun rememberMgrPdf(onSignedOut: () -> Unit): MgrPdf {
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val noApp = stringResource(R.string.no_app_to_open)
    val shareTitle = stringResource(R.string.wh_share_with)

    fun go(download: suspend () -> DocFile, use: suspend (DocFile) -> Unit) {
        if (busy) return
        busy = true
        error = null
        scope.launch {
            runCatching { download() }
                .onSuccess { file -> use(file) }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
            busy = false
        }
    }

    return MgrPdf(
        open = { d -> go(d) { file -> com.zamzamint.ims.ui.components.openDoc(file, noApp) } },
        share = { d -> go(d) { file -> com.zamzamint.ims.ui.components.shareDoc(file, shareTitle, noApp) } },
        busy = { busy },
        error = { error },
        clearError = { error = null },
    )
}

@Composable
internal fun MgrPdfError(pdf: MgrPdf) {
    pdf.error()?.let { err ->
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
            onDismissRequest = pdf.clearError,
            containerColor = Color.White,
            text = { Text(errorText(err), style = staffText(14.sp)) },
            confirmButton = { TextButton(onClick = pdf.clearError) { Text(stringResource(R.string.ok)) } },
        )
    }
}

/** "12.00" → "12", "7.50" → "7.5": an amount to put back in a field. */
internal fun plainAmount(amount: String): String =
    amount.toBigDecimalOrNull()?.stripTrailingZeros()?.let { if (it.signum() == 0) "0" else it.toPlainString() } ?: amount

/** True when the server's decimal is above zero. */
internal fun isPositive(amount: String): Boolean = (amount.toBigDecimalOrNull()?.signum() ?: 0) > 0
