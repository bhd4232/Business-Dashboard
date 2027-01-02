package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.*
import com.zamzamint.ims.Res as R
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.QrCodeScanner
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.ScanParcelRow
import com.zamzamint.ims.data.ScanParcelsFind
import com.zamzamint.ims.data.ScanParcelsMove
import com.zamzamint.ims.data.ScanParcelsMoved
import com.zamzamint.ims.data.ScanStage
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.platform.rememberQrScanner
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.AppToast
import kotlinx.coroutines.launch

/** The website's Scan parcels, for the Staff Orders page (ERP audit A5). */
class ScanParcelsActions(
    val find: suspend (companyId: Long, code: String?) -> ScanParcelsFind,
    val move: suspend (companyId: Long, body: ScanParcelsMove) -> ScanParcelsMoved,
    // The Returned tab (the website's Scan returns, ERP audit A5 part 2).
    val findReturn: suspend (companyId: Long, code: String) -> com.zamzamint.ims.data.ReturnScan,
    val markReturned: suspend (companyId: Long, orderId: Long, reason: String) -> com.zamzamint.ims.data.ReturnScan,
    val countReturned: suspend (companyId: Long, orderId: Long, body: com.zamzamint.ims.data.ReturnScanCount) -> com.zamzamint.ims.data.ReturnScan,
    val parcelReceived: suspend (companyId: Long, orderId: Long) -> com.zamzamint.ims.data.ReturnScan,
)

/**
 * Scan parcels (ERP audit A5): the camera or a USB scanner (it types the number and presses Enter) reads the invoice,
 * the parcel slip or a lot sticker; each order joins the list; one press moves the whole list to the stage picked.
 * Every order goes through the website's own stage rules; one that cannot move stays in the list with the reason.
 */
@Composable
internal fun ScanParcelsDialog(session: Session, actions: ScanParcelsActions, onSignedOut: () -> Unit, onDismiss: () -> Unit, onMoved: () -> Unit) {
    val scope = rememberCoroutineScope()
    val companies = session.user.companies
    var companyId by remember { mutableStateOf(companies.firstOrNull()?.id ?: 0L) }
    var stages by remember { mutableStateOf<List<ScanStage>>(emptyList()) }
    var stage by remember { mutableStateOf<String?>(null) }
    var code by remember { mutableStateOf("") }
    val list = remember { mutableStateListOf<ScanParcelRow>() }
    var skipped by remember { mutableStateOf<List<String>>(emptyList()) }
    var busy by remember { mutableStateOf(false) }
    // 0 = move forward (Scan parcels), 1 = came back (Scan returns).
    var mode by remember { mutableStateOf(0) }
    var back by remember { mutableStateOf<com.zamzamint.ims.data.ReturnScan?>(null) }
    val good = remember { androidx.compose.runtime.mutableStateMapOf<Long, String>() }
    val damaged = remember { androidx.compose.runtime.mutableStateMapOf<Long, String>() }
    var reason by remember { mutableStateOf("") }

    fun show(read: com.zamzamint.ims.data.ReturnScan) {
        back = read
        reason = ""
        good.clear(); damaged.clear()
        // The whole of what is left is the likely answer; staff change it to what they actually count (as the website).
        read.lines.forEach { good[it.itemId] = it.remaining.toString(); damaged[it.itemId] = "0" }
        read.message?.let { AppToast.show(it) }
    }

    fun returnsWork(work: suspend () -> com.zamzamint.ims.data.ReturnScan) {
        if (busy) return
        busy = true
        scope.launch {
            runCatching { work() }.onSuccess(::show).onFailure { e ->
                if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e))
            }
            busy = false
        }
    }

    fun failed(e: Throwable) {
        if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else AppToast.error(com.zamzamint.ims.ui.auth.errorMessage(e))
    }

    LaunchedEffect(companyId) {
        list.clear(); skipped = emptyList(); back = null
        runCatching { actions.find(companyId, null) }
            .onSuccess { found -> stages = found.stages; if (stage !in found.stages.map { it.key }) stage = found.stages.firstOrNull { it.key == "shipping" }?.key }
            .onFailure(::failed)
    }

    fun look(raw: String) {
        val typed = raw.trim()
        code = ""
        if (typed.isEmpty() || busy) return
        if (mode == 1) {
            returnsWork { actions.findReturn(companyId, typed) }
            return
        }
        busy = true
        scope.launch {
            runCatching { actions.find(companyId, typed) }
                .onSuccess { found ->
                    val order = found.order ?: return@onSuccess
                    if (list.any { it.id == order.id }) AppToast.info(Strings.get(R.string.scan_parcel_twice, order.orderNumber))
                    else { list.add(0, order); skipped = emptyList(); AppToast.show(order.orderNumber) }
                }
                .onFailure(::failed)
            busy = false
        }
    }

    val camera = rememberQrScanner(onCode = { read -> if (read != null) look(read) }, onUnavailable = { AppToast.error(Strings.get(R.string.qs_no_camera)) })

    fun moveAll() {
        val to = stage ?: return
        if (list.isEmpty() || busy) return
        busy = true
        scope.launch {
            runCatching { actions.move(companyId, ScanParcelsMove(list.map { it.id }, to)) }
                .onSuccess { done ->
                    list.removeAll { it.id in done.moved }
                    skipped = done.skipped
                    if (done.moved.isEmpty()) AppToast.error(done.message) else AppToast.show(done.message)
                    if (done.moved.isNotEmpty()) onMoved()
                }
                .onFailure(::failed)
            busy = false
        }
    }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        containerColor = Color.White,
        shape = RoundedCornerShape(28.dp),
        title = {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(stringResource(R.string.scan_parcel_title), style = staffText(18.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.scan_parcel_info))
            }
        },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    StaffChip(stringResource(R.string.scan_parcel_forward), mode == 0) { if (!busy) mode = 0 }
                    StaffChip(stringResource(R.string.scan_return_tab), mode == 1) { if (!busy) mode = 1 }
                }
                if (companies.size > 1) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        companies.forEach { c -> StaffChip(c.name, companyId == c.id) { if (!busy) companyId = c.id } }
                    }
                }
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(
                        code, { code = it.take(120) },
                        label = { Text(stringResource(R.string.scan_parcel_code)) },
                        singleLine = true,
                        shape = RoundedCornerShape(18.dp),
                        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Done),
                        keyboardActions = KeyboardActions(onDone = { look(code) }),
                        modifier = Modifier.weight(1f),
                    )
                    CircleButton(Icons.Outlined.QrCodeScanner, stringResource(R.string.scan_parcel_camera), { if (!busy) camera() })
                }
                if (mode == 1) {
                    ReturnScanPart(back, good, damaged, reason, { reason = it.take(500) })
                } else if (list.isEmpty()) {
                    Text(stringResource(R.string.scan_parcel_empty), style = staffText(13.sp, color = Staff.Muted))
                } else {
                    Text(Money.digits(stringResource(R.string.scan_parcel_count, list.size)), style = staffText(14.sp, FontWeight.SemiBold))
                    Column(Modifier.heightIn(max = 280.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        list.forEach { row ->
                            Row(
                                Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(start = 12.dp),
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Column(Modifier.weight(1f).padding(vertical = 8.dp)) {
                                    Text(row.orderNumber, style = staffText(14.sp, FontWeight.SemiBold))
                                    Text(listOf(row.customerName, row.stageLabel).filter { it.isNotBlank() }.joinToString(" · "), style = staffText(12.sp, color = Staff.Muted), maxLines = 1)
                                }
                                IconButton(onClick = { if (!busy) list.remove(row) }) {
                                    Icon(Icons.Outlined.Close, contentDescription = stringResource(R.string.scan_parcel_remove), tint = Staff.Muted, modifier = Modifier.size(18.dp))
                                }
                            }
                        }
                    }
                }
                if (mode == 0 && stages.isNotEmpty()) {
                    Text(stringResource(R.string.scan_parcel_move_to), style = staffText(13.sp, color = Staff.Muted))
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        stages.forEach { s -> StaffChip(s.label, stage == s.key) { stage = s.key } }
                    }
                }
                if (mode == 0) skipped.forEach { line -> Text(line, style = staffText(12.sp, color = Color(0xFFB42318))) }
            }
        },
        confirmButton = {
            val read = back
            when {
                mode == 0 -> StaffActionPill(stringResource(R.string.scan_parcel_move), strong = true, enabled = !busy && list.isNotEmpty() && stage != null) { moveAll() }
                read == null -> Unit
                read.state == "check" -> StaffActionPill(stringResource(R.string.scan_return_save), strong = true, enabled = !busy && read.canStock) {
                    val counted = read.lines.map { l -> com.zamzamint.ims.data.ReturnScanCounted(l.itemId, good[l.itemId]?.toIntOrNull() ?: -1, damaged[l.itemId]?.toIntOrNull() ?: -1) }
                    if (counted.any { it.good < 0 || it.damaged < 0 }) AppToast.error(Strings.get(R.string.scan_return_whole))
                    else returnsWork { actions.countReturned(companyId, read.order.id, com.zamzamint.ims.data.ReturnScanCount(counted)) }
                }
                read.state == "mark" -> StaffActionPill(stringResource(R.string.scan_return_mark), strong = true, enabled = !busy && reason.isNotBlank()) {
                    returnsWork { actions.markReturned(companyId, read.order.id, reason) }
                }
                read.state in setOf("checked", "cancelled") && read.expectedParcels > 0 -> StaffActionPill(stringResource(R.string.scan_return_parcel), strong = true, enabled = !busy) {
                    returnsWork { actions.parcelReceived(companyId, read.order.id) }
                }
            }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

/** The Returned tab: the scanned order and what it is waiting for, as the website's Scan returns shows it. */
@Composable
private fun ReturnScanPart(
    read: com.zamzamint.ims.data.ReturnScan?,
    good: MutableMap<Long, String>,
    damaged: MutableMap<Long, String>,
    reason: String,
    onReason: (String) -> Unit,
) {
    if (read == null) {
        Text(stringResource(R.string.scan_parcel_empty), style = staffText(13.sp, color = Staff.Muted))
        return
    }
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(12.dp),
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        Text(read.order.orderNumber, style = staffText(15.sp, FontWeight.SemiBold))
        Text(listOf(read.order.customerName, read.order.stageLabel).filter { it.isNotBlank() }.joinToString(" · "), style = staffText(12.sp, color = Staff.Muted))
        val note = when (read.state) {
            "check" -> if (read.canStock) R.string.scan_return_check else R.string.scan_return_no_stock
            "mark" -> R.string.scan_return_mark_note
            "checked" -> R.string.scan_return_checked
            "cancelled" -> R.string.scan_return_cancelled
            else -> R.string.scan_return_closed
        }
        Text(stringResource(note), style = staffText(13.sp, FontWeight.Medium))
        if (read.state == "check") {
            read.lines.forEach { line ->
                Text(line.label, style = staffText(14.sp, FontWeight.SemiBold))
                Text(Money.digits(stringResource(R.string.scan_return_line, line.sold, line.back, line.remaining)), style = staffText(12.sp, color = Staff.Muted))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(
                        good[line.itemId].orEmpty(), { v -> good[line.itemId] = v.filter { it.isDigit() }.take(6) },
                        label = { Text(stringResource(R.string.scan_return_good)) }, singleLine = true, shape = RoundedCornerShape(14.dp),
                        keyboardOptions = KeyboardOptions(keyboardType = androidx.compose.ui.text.input.KeyboardType.Number), modifier = Modifier.weight(1f),
                    )
                    OutlinedTextField(
                        damaged[line.itemId].orEmpty(), { v -> damaged[line.itemId] = v.filter { it.isDigit() }.take(6) },
                        label = { Text(stringResource(R.string.scan_return_damaged)) }, singleLine = true, shape = RoundedCornerShape(14.dp),
                        keyboardOptions = KeyboardOptions(keyboardType = androidx.compose.ui.text.input.KeyboardType.Number), modifier = Modifier.weight(1f),
                    )
                }
            }
        }
        if (read.state == "mark") {
            OutlinedTextField(reason, onReason, label = { Text(stringResource(R.string.scan_return_reason)) }, shape = RoundedCornerShape(14.dp), modifier = Modifier.fillMaxWidth())
        }
        if (read.expectedParcels > 0 && read.state != "check") {
            Text(Money.digits(stringResource(R.string.scan_return_parcels, read.expectedParcels)), style = staffText(12.sp, color = Staff.Muted))
        }
    }
}
