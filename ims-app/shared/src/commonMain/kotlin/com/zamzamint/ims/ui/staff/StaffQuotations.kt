package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.Sell
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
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
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import com.zamzamint.ims.data.QuoteBody
import com.zamzamint.ims.data.QuoteChoice
import com.zamzamint.ims.data.QuoteCustomer
import com.zamzamint.ims.data.QuoteCustomerBody
import com.zamzamint.ims.data.PortalQuoteDetail
import com.zamzamint.ims.data.QuoteLineBody
import com.zamzamint.ims.data.PortalQuoteList
import com.zamzamint.ims.data.QuoteOptions
import com.zamzamint.ims.data.QuoteProduct
import com.zamzamint.ims.data.PortalQuoteRow
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.desktop.DesktopFormWidth
import com.zamzamint.ims.ui.desktop.MainAndSide
import com.zamzamint.ims.ui.desktop.adaptiveItems
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.isWideDesktop
import com.zamzamint.ims.ui.manager.MgrDateField
import com.zamzamint.ims.ui.manager.MgrField
import com.zamzamint.ims.ui.manager.MgrLabel
import com.zamzamint.ims.ui.manager.MgrPdfError
import com.zamzamint.ims.ui.manager.MgrPickField
import com.zamzamint.ims.ui.manager.MgrPickerDialog
import com.zamzamint.ims.ui.manager.MgrTip
import com.zamzamint.ims.ui.manager.plainAmount
import com.zamzamint.ims.ui.manager.rememberMgrAction
import com.zamzamint.ims.ui.manager.rememberMgrPdf
import com.zamzamint.ims.ui.manager.rememberToast
import com.zamzamint.ims.ui.manager.shownDate
import kotlinx.coroutines.launch

/*
 * Quotations in the Staff portal (Noor Solar, owner 2026-12-26, docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md §5):
 * the list, one quotation (the paper, PDF / share, status) and the form (customer by name + mobile number,
 * reference, retail or wholesale, the items, details). Staff look only. Every amount is the server's:
 * the form sends what was typed and the quotation page shows the server's totals.
 */

/** The quotation company the pages are open on (null = the person's default), kept while the app runs. */
object QuoteCompany {
    var selected by mutableStateOf<Long?>(null)
}

// ================================================================ List

@Composable
fun StaffQuotationsScreen(
    session: Session,
    repo: Repository,
    onBack: () -> Unit,
    onSignedOut: () -> Unit,
    onOpen: (companyId: Long, id: Long) -> Unit,
    onNew: () -> Unit,
) {
    var q by rememberSaveable { mutableStateOf("") }
    var status by rememberSaveable { mutableStateOf("all") }
    var price by rememberSaveable { mutableStateOf("all") }
    var attempt by remember { mutableIntStateOf(0) }
    var list by remember { mutableStateOf<PortalQuoteList?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var loading by remember { mutableStateOf(true) }
    val company = QuoteCompany.selected

    LaunchedEffect(q, status, price, company, attempt) {
        kotlinx.coroutines.delay(250)
        loading = true
        error = null
        runCatching { repo.portalQuotations(session, company, status, price, q) }
            .onSuccess { list = it }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
        loading = false
    }

    val canManage = list?.canManage ?: session.user.canManageQuotations
    val desk = isDesktop()
    val columns = if (desk) desktopColumns(minCell = 380.dp, max = 3) else 1
    StaffPageFrame(
        session, stringResource(R.string.quote_list_a), stringResource(R.string.quote_list_b), onBack,
        actions = { if (canManage) StaffActionPill("+ " + stringResource(R.string.quote_new), strong = true, onClick = onNew) },
    ) {
        LazyColumn(
            Modifier.fillMaxSize(),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    val head = list
                    if (head != null && head.companies.size > 1) {
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            head.companies.forEach { c -> StaffChip(c.name, c.id == head.company.companyId) { QuoteCompany.selected = c.id } }
                        }
                    }
                    // Desktop: the search box at a reading width, not across the whole page.
                    if (desk) Box(Modifier.widthIn(max = 560.dp)) { StaffSearch(q, { q = it }, stringResource(R.string.quote_search)) }
                    else StaffSearch(q, { q = it }, stringResource(R.string.quote_search))
                    val counts = head?.counts.orEmpty()
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        StaffChip(stringResource(R.string.quote_all), status == "all", counts["all"]) { status = "all" }
                        listOf(
                            "draft" to R.string.quote_status_draft, "sent" to R.string.quote_mark_sent,
                            "accepted" to R.string.quote_mark_accepted, "rejected" to R.string.quote_mark_rejected,
                        ).forEach { (key, label) ->
                            StaffChip(stringResource(label), status == key, counts[key]?.takeIf { it > 0 }) { status = key }
                        }
                    }
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        StaffChip(stringResource(R.string.quote_all), price == "all") { price = "all" }
                        StaffChip(stringResource(R.string.quote_retail), price == "retail") { price = "retail" }
                        StaffChip(stringResource(R.string.quote_wholesale), price == "wholesale") { price = "wholesale" }
                    }
                }
            }
            val rows = list?.items.orEmpty()
            // Desktop: the quotations as a grid of cards (1 column = the phone's list, unchanged).
            adaptiveItems(rows, columns, key = { it.id }, gap = 10.dp) { row -> QuoteRowView(row, list?.company?.currency ?: "BDT") { onOpen(list?.company?.companyId ?: 0, row.id) } }
            if (!loading && error == null && list != null && rows.isEmpty()) {
                item {
                    StaffRow(
                        Icons.Outlined.Description, Tint.Plain, stringResource(R.string.quote_none_yet),
                        if (canManage) stringResource(R.string.quote_none_note) else null,
                        onClick = if (canManage) onNew else null, titleMaxLines = 2,
                    )
                }
            }
            item {
                Box(Modifier.fillMaxWidth().padding(vertical = 8.dp), contentAlignment = Alignment.Center) {
                    when {
                        loading -> CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
                        error != null -> Column(horizontalAlignment = Alignment.CenterHorizontally) {
                            Text(errorText(error!!), style = staffText(13.sp, FontWeight.Normal, Staff.Red))
                            Spacer(Modifier.height(6.dp))
                            StaffActionPill(stringResource(R.string.retry), strong = true) { attempt++ }
                        }
                    }
                }
            }
        }
    }
}

internal fun quoteStatusTint(status: String): Tint = when (status) {
    "sent" -> Tint.Sky
    "accepted" -> Tint.Mint
    "rejected" -> Tint.Rose
    "expired" -> Tint.Amber
    else -> Tint.Plain
}

@Composable
private fun QuoteRowView(row: PortalQuoteRow, currency: String, onClick: () -> Unit) {
    val priceLabel = stringResource(if (row.priceType == "wholesale") R.string.quote_wholesale else R.string.quote_retail)
    StaffRow(
        Icons.Outlined.Description,
        if (row.priceType == "wholesale") Tint.Lavender else Tint.Lime,
        title = row.customerName.ifBlank { row.number },
        note = listOfNotNull(row.number, priceLabel, Money.full(row.total, currency), row.referredBy?.takeIf { it.isNotBlank() }).joinToString(" · "),
        onClick = onClick,
        showArrow = false,
    ) {
        Spacer(Modifier.width(8.dp))
        StaffPill(row.statusLabel.ifBlank { row.status }, quoteStatusTint(row.status))
    }
}

// ================================================================ One quotation

@Composable
fun StaffQuotationScreen(
    session: Session,
    repo: Repository,
    companyId: Long,
    id: Long,
    onBack: () -> Unit,
    onSignedOut: () -> Unit,
    onEdit: (companyId: Long, id: Long) -> Unit,
    onOpenOrder: (companyId: Long, orderId: Long) -> Unit = { _, _ -> },
) {
    var shown by remember { mutableStateOf<PortalQuoteDetail?>(null) }
    StaffPageFrame(session, stringResource(R.string.quote_list_a), shown?.number ?: "", onBack) {
        Loadable(load = { repo.portalQuotation(session, companyId, id) }, onSignedOut = onSignedOut) { loaded ->
            LaunchedEffect(loaded) { shown = loaded }
            QuoteBodyView(session, repo, shown ?: loaded, onSignedOut, onEdit, onOpenOrder, onChanged = { shown = it })
        }
    }
}

@Composable
private fun QuoteBodyView(
    session: Session,
    repo: Repository,
    d: PortalQuoteDetail,
    onSignedOut: () -> Unit,
    onEdit: (Long, Long) -> Unit,
    onOpenOrder: (Long, Long) -> Unit,
    onChanged: (PortalQuoteDetail) -> Unit,
) {
    val cur = d.currency
    val pdf = rememberMgrPdf(onSignedOut)
    val action = rememberMgrAction(onSignedOut)
    val toast = rememberToast()
    val doneText = stringResource(R.string.quote_status_done)
    val canManage = session.user.canManageQuotations
    // "Customer said yes: make it a sale" (owner 2026-12-27: one quotation page): the web's Convert to Order.
    var askConvert by remember { mutableStateOf(false) }
    val download: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadPortalQuotationPdf(session, d.companyId, d.id, d.number) }
    val priceLabel = stringResource(if (d.priceType == "wholesale") R.string.quote_wholesale else R.string.quote_retail)

    // The page's parts, drawn once: the phone stacks them as before; a wide desktop window puts the
    // items, customer and details in the main column and the total, buttons and status in a side column.
    val totalsPart: @Composable () -> Unit = {
        QuoteMoneyLine(stringResource(R.string.quote_subtotal), Money.full(d.subtotal, cur))
        if ((d.discount.toBigDecimalOrNull()?.signum() ?: 0) > 0) QuoteMoneyLine(stringResource(R.string.quote_discount), "- " + Money.full(d.discount, cur))
        QuoteMoneyLine(stringResource(R.string.quote_total), Money.full(d.total, cur), strong = true)
        if (d.totalInWords.isNotBlank()) Text(stringResource(R.string.quote_in_words, d.totalInWords), style = staffText(12.sp, FontWeight.Medium, Staff.Muted))
    }
    val heroPart: @Composable () -> Unit = {
        LimeHeroCard(
            icon = Icons.Outlined.Sell,
            title = stringResource(R.string.quote_total),
            note = listOfNotNull(d.createdAt?.let { shownDate(it) }, d.number, d.statusLabel.ifBlank { null }).joinToString(" · "),
            amount = Money.full(d.total, cur),
            tiles = listOf(
                HeroTile(stringResource(R.string.quote_price_kind), priceLabel, Icons.Outlined.Sell),
                HeroTile(stringResource(R.string.quote_items), stringResource(R.string.quote_items_n, d.items.size), Icons.Outlined.Inventory2),
            ),
        )
    }
    val actionsPart: @Composable () -> Unit = {
        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
            StaffActionPill(stringResource(R.string.quote_pdf), strong = true, enabled = !pdf.busy()) { pdf.open(download) }
            StaffActionPill(stringResource(R.string.quote_share), Tint.Sky, enabled = !pdf.busy()) { pdf.share(download) }
            if (canManage && d.isEditable) StaffActionPill(stringResource(R.string.quote_change), Tint.Plain) { onEdit(d.companyId, d.id) }
            if (d.canConvert) StaffActionPill(stringResource(R.string.qs_convert), Tint.Mint, enabled = !action.busy) { askConvert = true }
            d.orderId?.let { orderId -> StaffActionPill(stringResource(R.string.qs_open_sale), Tint.Mint) { onOpenOrder(d.companyId, orderId) } }
            if (pdf.busy() || action.busy) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(22.dp))
        }
        if (canManage && !d.isConverted) {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                listOf("sent" to R.string.quote_mark_sent, "accepted" to R.string.quote_mark_accepted, "rejected" to R.string.quote_mark_rejected).forEach { (key, label) ->
                    StaffChip(stringResource(label), d.status == key) {
                        if (d.status != key) action.run({ repo.setQuotationStatus(session, d.companyId, d.id, key) }) { onChanged(it); toast(doneText) }
                    }
                }
            }
        }
        if (d.isConverted) Text(stringResource(R.string.quote_converted), style = staffText(13.sp, FontWeight.Medium, Tint.Mint.fg))
        action.error?.let { Text(errorText(it), style = staffText(13.sp, FontWeight.Medium, Staff.Red)) }
        if (askConvert) {
            AlertDialog(
                onDismissRequest = { if (!action.busy) askConvert = false },
                title = { Text(stringResource(R.string.qs_convert)) },
                text = { Text(stringResource(R.string.qs_convert_ask, d.number)) },
                confirmButton = {
                    StaffActionPill(stringResource(R.string.qs_convert_yes), strong = true, enabled = !action.busy) {
                        action.run({
                            repo.convertQuotation(session, d.companyId, d.id)
                            repo.portalQuotation(session, d.companyId, d.id)
                        }) { done ->
                            askConvert = false
                            onChanged(done)
                            done.orderId?.let { onOpenOrder(done.companyId, it) }
                        }
                    }
                },
                dismissButton = { StaffActionPill(stringResource(R.string.cancel), Tint.Plain, enabled = !action.busy) { askConvert = false } },
            )
        }
    }
    val billPart: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.Outlined.Person, stringResource(R.string.quote_bill_to))
            Spacer(Modifier.height(8.dp))
            QuoteFact(stringResource(R.string.quote_name), d.customerName)
            d.customerPhone?.let { QuoteFact(stringResource(R.string.quote_mobile), it) }
            d.customerCompany?.let { QuoteFact(stringResource(R.string.quote_company), it) }
            d.customerAddress?.let { QuoteFact(stringResource(R.string.quote_address), it) }
            d.customerEmail?.let { QuoteFact(stringResource(R.string.quote_email), it) }
            d.referredBy?.let { QuoteFact(stringResource(R.string.quote_reference), it) }
            d.customerSourceLabel?.let { QuoteFact(stringResource(R.string.quote_source), it) }
        }
    }
    val factsPart: @Composable () -> Unit = {
        StaffCard {
            CardHeader(Icons.Outlined.Info, stringResource(R.string.quote_facts))
            Spacer(Modifier.height(8.dp))
            d.createdAt?.let { QuoteFact(stringResource(R.string.quote_date), shownDate(it)) }
            d.validUntil?.let { QuoteFact(stringResource(R.string.quote_valid_until), shownDate(it)) }
            d.requiredBy?.let { QuoteFact(stringResource(R.string.quote_needed_by), it) }
            d.paymentTerms?.let { QuoteFact(stringResource(R.string.quote_payment), it) }
            d.deliveryTerms?.let { QuoteFact(stringResource(R.string.quote_delivery), it) }
            d.preparedBy?.let { QuoteFact(stringResource(R.string.quote_prepared_by), it) }
            d.notes?.let { QuoteFact(stringResource(R.string.quote_notes), it) }
        }
    }
    val itemsPart: @Composable (withTotals: Boolean) -> Unit = { withTotals ->
        StaffCard {
            CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.quote_items))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                d.items.forEachIndexed { index, line ->
                    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(12.dp), verticalAlignment = Alignment.Top) {
                        Column(Modifier.weight(1f)) {
                            Text("${index + 1}. ${line.name}", style = staffText(14.sp, FontWeight.SemiBold))
                            line.model?.takeIf { it.isNotBlank() }?.let { Text(it, style = staffText(12.sp, FontWeight.Normal, Staff.Muted)) }
                            Text("${Money.full(line.unitPrice, cur)} × ${line.quantity} ${line.unit}", style = staffText(12.sp, FontWeight.Normal, Staff.Muted))
                            if (line.serialNumbers.isNotEmpty()) Text("QR: " + line.serialNumbers.joinToString(", "), style = staffText(11.sp, FontWeight.Normal, Staff.Muted))
                        }
                        Spacer(Modifier.width(8.dp))
                        Text(Money.full(line.amount, cur), style = staffText(14.sp, FontWeight.SemiBold))
                    }
                }
                if (withTotals) totalsPart()
            }
        }
    }

    if (isDesktop() && isWideDesktop()) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        ) {
            MainAndSide(
                main = {
                    itemsPart(false)
                    Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.Top) {
                        Box(Modifier.weight(1f)) { billPart() }
                        Box(Modifier.weight(1f)) { factsPart() }
                    }
                },
                side = {
                    heroPart()
                    actionsPart()
                    StaffCard { Column(verticalArrangement = Arrangement.spacedBy(8.dp)) { totalsPart() } }
                },
            )
        }
    } else if (isDesktop()) {
        // A medium desktop window: the phone's order, with the customer and details cards side by side.
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            heroPart()
            actionsPart()
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.Top) {
                Box(Modifier.weight(1f)) { billPart() }
                Box(Modifier.weight(1f)) { factsPart() }
            }
            itemsPart(true)
        }
    } else {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp + LocalBarSpace.current),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            heroPart()
            actionsPart()
            billPart()
            factsPart()
            itemsPart(true)
        }
    }

    MgrPdfError(pdf)
}

@Composable
private fun QuoteFact(label: String, value: String) {
    if (value.isBlank()) return
    Column(Modifier.fillMaxWidth().padding(vertical = 4.dp)) {
        Text(label, style = staffText(11.5.sp, FontWeight.Medium, Staff.Muted))
        Text(value, style = staffText(14.sp, FontWeight.Medium))
    }
}

@Composable
private fun QuoteMoneyLine(label: String, amount: String, strong: Boolean = false) {
    Row(Modifier.fillMaxWidth().padding(vertical = 3.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(label, style = staffText(14.sp, if (strong) FontWeight.Bold else FontWeight.Medium), modifier = Modifier.weight(1f))
        Text(amount, style = staffText(15.sp, if (strong) FontWeight.Bold else FontWeight.SemiBold))
    }
}

// ================================================================ Form (new / change)

/** One item of the form. [auto] = the price is the server's suggestion (changes with retail / wholesale and quantity). */
@Stable
private class QuoteLineState {
    var productId by mutableStateOf<Long?>(null)
    var variantId by mutableStateOf<Long?>(null)
    var productLabel by mutableStateOf<String?>(null)
    var name by mutableStateOf("")
    var model by mutableStateOf("")
    var unit by mutableStateOf("pcs")
    var quantity by mutableStateOf("1")
    var price by mutableStateOf("")
    var auto by mutableStateOf(true)
    /** A lithium battery: one QR code slot per unit ("" = not scanned yet); scanning is offered, never forced. */
    var needsSerial by mutableStateOf(false)
    val serials = mutableStateListOf<String>()

    val valid: Boolean get() = (productId != null || name.isNotBlank()) && (quantity.trim().toIntOrNull() ?: 0) > 0
    val scanned: List<String> get() = serials.map { it.trim() }.filter { it.isNotEmpty() }

    /** Keeps one slot per unit (codes past the quantity are dropped, as the server allows no more). */
    fun fitSerials() {
        val n = if (needsSerial && productId != null) (quantity.trim().toIntOrNull() ?: 0).coerceIn(0, 200) else 0
        while (serials.size > n) serials.removeAt(serials.lastIndex)
        while (serials.size < n) serials.add("")
    }

    fun body() = QuoteLineBody(
        productId = productId,
        variantId = variantId,
        name = name.trim().ifBlank { null },
        model = model.trim().ifBlank { null },
        unit = unit,
        quantity = quantity.trim().toIntOrNull() ?: 1,
        unitPrice = price.trim().ifBlank { null },
        serialNumbers = scanned.takeIf { productId != null && it.isNotEmpty() },
    )
}

@Composable
fun StaffQuotationFormScreen(
    session: Session,
    repo: Repository,
    companyId: Long?,
    editId: Long?,
    onBack: () -> Unit,
    onSignedOut: () -> Unit,
    onSaved: (companyId: Long, id: Long) -> Unit,
) {
    StaffPageFrame(
        session,
        stringResource(if (editId == null) R.string.quote_new_a else R.string.quote_edit_a),
        stringResource(R.string.quote_b),
        onBack,
    ) {
        QuoteFormBody(session, repo, companyId, editId, StaffQuoteLook, onSignedOut, onSaved)
    }
}

/**
 * The one quotation form (new / change) without its page frame, in the given [look]: the staff portal
 * uses [StaffQuoteLook], the CEO Command Center the CEO look (owner 2026-12-26). Same fields, checks and
 * calls (QuotationService through repo.saveQuotation) either way.
 */
@Composable
fun QuoteFormBody(
    session: Session,
    repo: Repository,
    companyId: Long?,
    editId: Long?,
    look: QuoteFormLook,
    onSignedOut: () -> Unit,
    onSaved: (companyId: Long, id: Long) -> Unit,
) {
    Loadable(
        load = {
            val company = companyId ?: QuoteCompany.selected
            val options = repo.quotationOptions(session, company)
            val existing = if (editId != null && company != null) repo.portalQuotation(session, company, editId) else null
            options to existing
        },
        onSignedOut = onSignedOut,
    ) { (options, existing) -> QuoteForm(session, repo, options, existing, look, onSignedOut, onSaved) }
}

@Composable
private fun QuoteForm(
    session: Session,
    repo: Repository,
    options: QuoteOptions,
    existing: PortalQuoteDetail?,
    look: QuoteFormLook,
    onSignedOut: () -> Unit,
    onSaved: (Long, Long) -> Unit,
) {
    val companyId = existing?.companyId ?: options.company.companyId
    var customerId by remember { mutableStateOf(existing?.customerId) }
    var customerLabel by remember { mutableStateOf(existing?.customerName?.takeIf { existing.customerId != null }) }
    var name by remember { mutableStateOf(existing?.customerName.orEmpty()) }
    var phone by remember { mutableStateOf(existing?.customerPhone.orEmpty()) }
    var email by remember { mutableStateOf(existing?.customerEmail.orEmpty()) }
    var shop by remember { mutableStateOf(existing?.customerCompany.orEmpty()) }
    var address by remember { mutableStateOf(existing?.customerAddress.orEmpty()) }
    var referredBy by remember { mutableStateOf(existing?.referredBy.orEmpty()) }
    var source by remember { mutableStateOf(existing?.customerSource) }
    var priceType by remember { mutableStateOf(existing?.priceType ?: "retail") }
    var requiredBy by remember { mutableStateOf(existing?.requiredBy.orEmpty()) }
    var payment by remember { mutableStateOf(existing?.paymentTerms.orEmpty()) }
    var delivery by remember { mutableStateOf(existing?.deliveryTerms.orEmpty()) }
    var notes by remember { mutableStateOf(existing?.notes.orEmpty()) }
    var validUntil by remember { mutableStateOf(existing?.validUntil.orEmpty()) }
    var discount by remember { mutableStateOf(existing?.discount?.let { plainAmount(it) }?.takeIf { it != "0" }.orEmpty()) }
    val lines = remember {
        mutableStateListOf<QuoteLineState>().apply {
            existing?.items?.forEach { l ->
                add(
                    QuoteLineState().also {
                        it.productId = l.productId
                        it.variantId = l.variantId
                        it.productLabel = if (l.productId != null) l.name else null
                        it.name = if (l.productId == null) l.name else ""
                        it.model = l.model.orEmpty()
                        it.unit = l.unit
                        it.quantity = l.quantity.toString()
                        it.price = plainAmount(l.unitPrice)
                        it.auto = false
                        it.needsSerial = l.serialNumbers.isNotEmpty() || options.products.any { p -> p.id == l.productId && p.needsSerial }
                        it.serials.addAll(l.serialNumbers)
                        it.fitSerials()
                    },
                )
            }
            if (isEmpty()) add(QuoteLineState())
        }
    }
    var pickCustomer by remember { mutableStateOf(false) }
    var pickProductFor by remember { mutableStateOf<QuoteLineState?>(null) }
    var showErrors by remember { mutableStateOf(false) }
    // The CEO look shows the few fields most quotations need; the rest opens under "More details".
    var more by remember { mutableStateOf(!look.simple || existing != null) }
    val save = rememberMgrAction(onSignedOut)
    val toast = rememberToast()
    val savedText = stringResource(R.string.quote_saved)
    val scope = rememberCoroutineScope()

    // The battery QR scan (owner 2026-12-27, one quotation form since 2026-12-28): the code goes into that unit's slot.
    var scanTarget by remember { mutableStateOf<Pair<QuoteLineState, Int>?>(null) }
    val scanner = rememberQrScanner(
        onCode = { code ->
            val target = scanTarget
            scanTarget = null
            if (code != null && target != null) {
                val clash = lines.any { l -> l.serials.withIndex().any { (i, s) -> s.trim() == code && !(l === target.first && i == target.second) } }
                if (clash) AppToast.error(Strings.get(R.string.qs_code_twice, code))
                else if (target.second < target.first.serials.size) { target.first.serials[target.second] = code; AppToast.show(code) }
            }
        },
        onUnavailable = { scanTarget = null; AppToast.error(Strings.get(R.string.qs_no_camera)) },
    )

    /** The server's suggested price for a catalogue line, put in while the price is still the suggestion. */
    fun suggest(line: QuoteLineState) {
        val product = line.productId ?: return
        if (!line.auto) return
        scope.launch {
            runCatching { repo.quotationPrice(session, companyId, product, line.variantId, line.quantity.trim().toIntOrNull() ?: 1, priceType) }
                .onSuccess { if (line.auto) line.price = plainAmount(it) }
        }
    }

    val customerOk = customerId != null || (name.isNotBlank() && phone.isNotBlank())
    val linesOk = lines.isNotEmpty() && lines.all { it.valid }

    fun body(status: String) = QuoteBody(
        customerId = customerId,
        customer = if (customerId == null) QuoteCustomerBody(name.trim(), phone.trim(), email.trim().ifBlank { null }, shop.trim().ifBlank { null }, address.trim().ifBlank { null }) else null,
        customerSource = source,
        priceType = priceType,
        referredBy = referredBy.trim().ifBlank { null },
        validUntil = validUntil.ifBlank { null },
        requiredBy = requiredBy.trim().ifBlank { null },
        paymentTerms = payment.trim().ifBlank { null },
        deliveryTerms = delivery.trim().ifBlank { null },
        notes = notes.trim().ifBlank { null },
        discount = discount.trim().ifBlank { null },
        status = status,
        items = lines.map { it.body() },
    )

    fun submit(status: String) {
        showErrors = true
        if (!customerOk || !linesOk) return
        save.run({ repo.saveQuotation(session, companyId, existing?.id, body(status)) }) { saved ->
            toast(savedText)
            onSaved(saved.companyId, saved.id)
        }
    }

    // Desktop, staff look only: the form at ~720 dp, centred, with short fields side by side (DESKTOP-WEB-PLAN §4.2).
    val deskForm = isDesktop() && !look.simple
    val formContent: @Composable ColumnScope.() -> Unit = {
        if (options.company.companyName.isNotBlank()) look.CompanyTag(options.company.companyName)
        val tip: (String) -> String? = { if (look.simple) null else it }

        // ---- Customer
        look.Section(QuoteSection.Customer, stringResource(R.string.quote_customer), tip(stringResource(R.string.quote_tip_customer))) {
            look.PickField(
                stringResource(R.string.quote_pick_customer), customerLabel, stringResource(R.string.quote_pick_customer_hint),
                onClear = { customerId = null; customerLabel = null },
            ) { pickCustomer = true }
            if (customerId == null && deskForm) {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    look.Field(name, { name = it }, stringResource(R.string.quote_name), KeyboardType.Text, 1, true, Modifier.weight(1f))
                    look.Field(phone, { phone = it }, stringResource(R.string.quote_mobile), KeyboardType.Phone, 1, true, Modifier.weight(1f))
                }
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    look.Field(shop, { shop = it }, stringResource(R.string.quote_company), KeyboardType.Text, 1, false, Modifier.weight(1f))
                    look.Field(email, { email = it }, stringResource(R.string.quote_email), KeyboardType.Email, 1, false, Modifier.weight(1f))
                }
                look.Field(address, { address = it }, stringResource(R.string.quote_address), KeyboardType.Text, 2, false, Modifier.fillMaxWidth())
            } else if (customerId == null) {
                look.Field(name, { name = it }, stringResource(R.string.quote_name), KeyboardType.Text, 1, true, Modifier.fillMaxWidth())
                look.Field(phone, { phone = it }, stringResource(R.string.quote_mobile), KeyboardType.Phone, 1, true, Modifier.fillMaxWidth())
                if (more) {
                    look.Field(shop, { shop = it }, stringResource(R.string.quote_company), KeyboardType.Text, 1, false, Modifier.fillMaxWidth())
                    look.Field(address, { address = it }, stringResource(R.string.quote_address), KeyboardType.Text, 2, false, Modifier.fillMaxWidth())
                    look.Field(email, { email = it }, stringResource(R.string.quote_email), KeyboardType.Email, 1, false, Modifier.fillMaxWidth())
                }
            }
            if (showErrors && !customerOk) look.ErrorText(stringResource(R.string.quote_need_customer))
            look.Field(referredBy, { referredBy = it }, stringResource(R.string.quote_reference), KeyboardType.Text, 1, false, Modifier.fillMaxWidth())
            if (more) {
                look.Label(stringResource(R.string.quote_source))
                ChoiceChips(look, options.customerSources, source) { source = if (source == it) null else it }
            }
        }

        // ---- Retail or wholesale
        look.Section(QuoteSection.Price, stringResource(R.string.quote_price_kind), tip(stringResource(R.string.quote_tip_price_kind))) {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                look.Chip(stringResource(R.string.quote_retail), priceType == "retail") {
                    if (priceType != "retail") { priceType = "retail"; lines.forEach { suggest(it) } }
                }
                look.Chip(stringResource(R.string.quote_wholesale), priceType == "wholesale") {
                    if (priceType != "wholesale") { priceType = "wholesale"; lines.forEach { suggest(it) } }
                }
            }
        }

        // ---- Items
        look.Section(QuoteSection.Items, stringResource(R.string.quote_items), tip(stringResource(R.string.quote_tip_items))) {
            lines.forEachIndexed { index, line ->
                look.LineBox(stringResource(R.string.quote_line_n, index + 1), if (lines.size > 1) { { lines.remove(line) } } else null) {
                    look.PickField(
                        stringResource(R.string.quote_pick_product), line.productLabel, stringResource(R.string.quote_pick_product_hint),
                        onClear = { line.productId = null; line.variantId = null; line.productLabel = null; line.auto = true; line.needsSerial = false; line.fitSerials() },
                    ) { pickProductFor = line }
                    if (line.productId == null) look.Field(line.name, { line.name = it }, stringResource(R.string.quote_item_name), KeyboardType.Text, 1, true, Modifier.fillMaxWidth())
                    if (more) look.Field(line.model, { line.model = it }, stringResource(R.string.quote_model), KeyboardType.Text, 1, false, Modifier.fillMaxWidth())
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        look.Field(
                            line.quantity, { line.quantity = it.filter { c -> c.isDigit() }; line.fitSerials(); suggest(line) },
                            stringResource(R.string.quote_qty), KeyboardType.Number, 1, true, Modifier.weight(1f),
                        )
                        look.Field(
                            line.price, { line.price = it; line.auto = false },
                            stringResource(R.string.quote_unit_price), KeyboardType.Decimal, 1, false, Modifier.weight(1f),
                        )
                    }
                    if (line.needsSerial && line.serials.isNotEmpty()) {
                        look.Label(stringResource(R.string.qs_battery_codes) + " · " + stringResource(R.string.qs_scanned_of, line.scanned.size, line.serials.size))
                        line.serials.forEachIndexed { i, code ->
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                                look.Field(code, { line.serials[i] = it }, stringResource(R.string.qs_unit_n, i + 1), KeyboardType.Text, 1, false, Modifier.weight(1f))
                                look.Chip(stringResource(R.string.qs_scan), code.isNotBlank()) { scanTarget = line to i; scanner() }
                            }
                        }
                    }
                    if (more) {
                        look.Label(stringResource(R.string.quote_unit))
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            options.units.forEach { u -> look.Chip(u, line.unit == u) { line.unit = u } }
                        }
                    }
                }
            }
            if (showErrors && !linesOk) look.ErrorText(stringResource(R.string.quote_need_item))
            look.AddButton(stringResource(R.string.quote_add_line)) { lines.add(QuoteLineState()) }
        }

        // ---- Details
        if (more) {
            look.Section(QuoteSection.Details, stringResource(R.string.quote_details), null) {
                look.Field(requiredBy, { requiredBy = it }, stringResource(R.string.quote_needed_by), KeyboardType.Text, 1, false, Modifier.fillMaxWidth())
                ChoiceChips(look, options.requiredBy, requiredBy) { requiredBy = it }
                if (deskForm) {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.Top) {
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            look.Field(payment, { payment = it }, stringResource(R.string.quote_payment), KeyboardType.Text, 1, false, Modifier.fillMaxWidth())
                            ChoiceChips(look, options.paymentTerms, payment) { payment = it }
                        }
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            look.Field(delivery, { delivery = it }, stringResource(R.string.quote_delivery), KeyboardType.Text, 1, false, Modifier.fillMaxWidth())
                            ChoiceChips(look, options.deliveryTerms, delivery) { delivery = it }
                        }
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.Top) {
                        Box(Modifier.weight(1f)) { look.DateField(validUntil, { validUntil = it }, stringResource(R.string.quote_valid_until)) }
                        look.Field(discount, { discount = it }, stringResource(R.string.quote_discount), KeyboardType.Decimal, 1, false, Modifier.weight(1f))
                    }
                } else {
                look.Field(payment, { payment = it }, stringResource(R.string.quote_payment), KeyboardType.Text, 1, false, Modifier.fillMaxWidth())
                ChoiceChips(look, options.paymentTerms, payment) { payment = it }
                look.Field(delivery, { delivery = it }, stringResource(R.string.quote_delivery), KeyboardType.Text, 1, false, Modifier.fillMaxWidth())
                ChoiceChips(look, options.deliveryTerms, delivery) { delivery = it }
                look.DateField(validUntil, { validUntil = it }, stringResource(R.string.quote_valid_until))
                look.Field(discount, { discount = it }, stringResource(R.string.quote_discount), KeyboardType.Decimal, 1, false, Modifier.fillMaxWidth())
                }
                look.Field(notes, { notes = it }, stringResource(R.string.quote_notes), KeyboardType.Text, 3, false, Modifier.fillMaxWidth())
            }
        }
        if (look.simple) {
            Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
                look.MoreButton(stringResource(if (more) R.string.quote_fewer_details else R.string.quote_more_details)) { more = !more }
            }
        }

        save.error?.let { look.ErrorText(errorText(it)) }
        look.SaveButtons(save.busy, stringResource(R.string.quote_save_draft), stringResource(R.string.quote_save_sent), { submit("draft") }, { submit("sent") })
        if (look.simple) Spacer(Modifier.height(LocalBarSpace.current))
    }

    if (deskForm) {
        Box(Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()), contentAlignment = Alignment.TopCenter) {
            Column(
                Modifier.widthIn(max = DesktopFormWidth).fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
                content = formContent,
            )
        }
    } else {
        Column(
            Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
            content = formContent,
        )
    }

    if (pickCustomer) {
        QuoteCustomerPicker(
            look,
            search = { q -> repo.quotationCustomers(session, companyId, q) },
            onPick = { c ->
                customerId = c.id
                customerLabel = listOfNotNull(c.name, c.phone).joinToString(" · ")
                name = c.name
                phone = c.phone.orEmpty()
                address = c.address.orEmpty()
                email = c.email.orEmpty()
                if (source == null) source = c.customerSource
                pickCustomer = false
            },
            onSignedOut = onSignedOut,
            onDismiss = { pickCustomer = false },
        )
    }
    pickProductFor?.let { line ->
        val choices = options.products.flatMap { p ->
            if (p.variants.isEmpty()) listOf(ProductChoice(p, null, p.name))
            else p.variants.map { v -> ProductChoice(p, v.id, "${p.name} (${v.label})") }
        }
        var q by remember { mutableStateOf("") }
        val noteOf = { c: ProductChoice -> listOfNotNull(c.product.model, Money.full(c.product.retailPrice, options.company.currency)).joinToString(" · ") }
        val shown = choices.filter { q.isBlank() || it.label.contains(q.trim(), ignoreCase = true) || noteOf(it).contains(q.trim(), ignoreCase = true) }
        look.Picker(
            stringResource(R.string.quote_pick_product), q, { q = it }, stringResource(R.string.quote_search),
            loading = false, error = null, onDismiss = { pickProductFor = null },
        ) {
            items(shown, key = { "${it.product.id}-${it.variantId}" }) { c ->
                look.PickerRow(c.label, noteOf(c)) {
                    line.productId = c.product.id
                    line.variantId = c.variantId
                    line.productLabel = c.label
                    if (line.model.isBlank()) line.model = c.product.model.orEmpty()
                    line.unit = c.product.unit.takeIf { it in options.units } ?: line.unit
                    line.needsSerial = c.product.needsSerial
                    line.fitSerials()
                    line.auto = true
                    pickProductFor = null
                    suggest(line)
                }
            }
        }
    }
}

private data class ProductChoice(val product: QuoteProduct, val variantId: Long?, val label: String)

/** The server's choices as chips; tapping one puts its value in (stored in English, shown in the app's language). */
@Composable
private fun ChoiceChips(look: QuoteFormLook, choices: List<QuoteChoice>, current: String?, onPick: (String) -> Unit) {
    if (choices.isEmpty()) return
    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
        choices.forEach { c -> look.Chip(c.label, c.value == current) { onPick(c.value) } }
    }
}

/** Old customers, searched on the server by name or phone. */
@Composable
private fun QuoteCustomerPicker(
    look: QuoteFormLook,
    search: suspend (String) -> List<QuoteCustomer>,
    onPick: (QuoteCustomer) -> Unit,
    onSignedOut: () -> Unit,
    onDismiss: () -> Unit,
) {
    var q by remember { mutableStateOf("") }
    var found by remember { mutableStateOf<List<QuoteCustomer>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    LaunchedEffect(q) {
        kotlinx.coroutines.delay(300)
        loading = true
        error = null
        runCatching { search(q) }
            .onSuccess { found = it }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
        loading = false
    }
    look.Picker(
        stringResource(R.string.quote_customer), q, { q = it }, stringResource(R.string.quote_search),
        loading = loading && found.isEmpty(), error = error?.let { errorText(it) }, onDismiss = onDismiss,
    ) {
        items(found, key = { it.id }) { c ->
            look.PickerRow(c.name, listOfNotNull(c.phone, c.address).joinToString(" · ").takeIf { it.isNotBlank() }) { onPick(c) }
        }
    }
}
