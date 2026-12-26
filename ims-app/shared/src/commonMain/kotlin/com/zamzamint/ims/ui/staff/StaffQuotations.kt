package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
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
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import com.zamzamint.ims.data.QuoteBody
import com.zamzamint.ims.data.QuoteChoice
import com.zamzamint.ims.data.QuoteCustomer
import com.zamzamint.ims.data.QuoteCustomerBody
import com.zamzamint.ims.data.QuoteDetail
import com.zamzamint.ims.data.QuoteLineBody
import com.zamzamint.ims.data.QuoteList
import com.zamzamint.ims.data.QuoteOptions
import com.zamzamint.ims.data.QuoteProduct
import com.zamzamint.ims.data.QuoteRow
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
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
    var list by remember { mutableStateOf<QuoteList?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var loading by remember { mutableStateOf(true) }
    val company = QuoteCompany.selected

    LaunchedEffect(q, status, price, company, attempt) {
        kotlinx.coroutines.delay(250)
        loading = true
        error = null
        runCatching { repo.quotations(session, company, status, price, q) }
            .onSuccess { list = it }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
        loading = false
    }

    val canManage = list?.canManage ?: session.user.hasPermission("quotations.manage")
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
                    StaffSearch(q, { q = it }, stringResource(R.string.quote_search))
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
            items(rows, key = { it.id }) { row -> QuoteRowView(row, list?.company?.currency ?: "BDT") { onOpen(list?.company?.companyId ?: 0, row.id) } }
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
private fun QuoteRowView(row: QuoteRow, currency: String, onClick: () -> Unit) {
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
) {
    var shown by remember { mutableStateOf<QuoteDetail?>(null) }
    StaffPageFrame(session, stringResource(R.string.quote_list_a), shown?.number ?: "", onBack) {
        Loadable(load = { repo.quotation(session, companyId, id) }, onSignedOut = onSignedOut) { loaded ->
            LaunchedEffect(loaded) { shown = loaded }
            QuoteBodyView(session, repo, shown ?: loaded, onSignedOut, onEdit, onChanged = { shown = it })
        }
    }
}

@Composable
private fun QuoteBodyView(
    session: Session,
    repo: Repository,
    d: QuoteDetail,
    onSignedOut: () -> Unit,
    onEdit: (Long, Long) -> Unit,
    onChanged: (QuoteDetail) -> Unit,
) {
    val cur = d.currency
    val pdf = rememberMgrPdf(onSignedOut)
    val action = rememberMgrAction(onSignedOut)
    val toast = rememberToast()
    val doneText = stringResource(R.string.quote_status_done)
    val canManage = session.user.hasPermission("quotations.manage")
    val download: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadQuotationPdf(session, d.companyId, d.id, d.number) }
    val priceLabel = stringResource(if (d.priceType == "wholesale") R.string.quote_wholesale else R.string.quote_retail)

    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp + LocalBarSpace.current),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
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

        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
            StaffActionPill(stringResource(R.string.quote_pdf), strong = true, enabled = !pdf.busy()) { pdf.open(download) }
            StaffActionPill(stringResource(R.string.quote_share), Tint.Sky, enabled = !pdf.busy()) { pdf.share(download) }
            if (canManage && d.isEditable) StaffActionPill(stringResource(R.string.quote_change), Tint.Plain) { onEdit(d.companyId, d.id) }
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
                        }
                        Spacer(Modifier.width(8.dp))
                        Text(Money.full(line.amount, cur), style = staffText(14.sp, FontWeight.SemiBold))
                    }
                }
                QuoteMoneyLine(stringResource(R.string.quote_subtotal), Money.full(d.subtotal, cur))
                if ((d.discount.toBigDecimalOrNull()?.signum() ?: 0) > 0) QuoteMoneyLine(stringResource(R.string.quote_discount), "- " + Money.full(d.discount, cur))
                QuoteMoneyLine(stringResource(R.string.quote_total), Money.full(d.total, cur), strong = true)
                if (d.totalInWords.isNotBlank()) Text(stringResource(R.string.quote_in_words, d.totalInWords), style = staffText(12.sp, FontWeight.Medium, Staff.Muted))
            }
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

    val valid: Boolean get() = (productId != null || name.isNotBlank()) && (quantity.trim().toIntOrNull() ?: 0) > 0

    fun body() = QuoteLineBody(
        productId = productId,
        variantId = variantId,
        name = name.trim().ifBlank { null },
        model = model.trim().ifBlank { null },
        unit = unit,
        quantity = quantity.trim().toIntOrNull() ?: 1,
        unitPrice = price.trim().ifBlank { null },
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
        Loadable(
            load = {
                val company = companyId ?: QuoteCompany.selected
                val options = repo.quotationOptions(session, company)
                val existing = if (editId != null && company != null) repo.quotation(session, company, editId) else null
                options to existing
            },
            onSignedOut = onSignedOut,
        ) { (options, existing) -> QuoteForm(session, repo, options, existing, onSignedOut, onSaved) }
    }
}

@Composable
private fun QuoteForm(
    session: Session,
    repo: Repository,
    options: QuoteOptions,
    existing: QuoteDetail?,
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
                    },
                )
            }
            if (isEmpty()) add(QuoteLineState())
        }
    }
    var pickCustomer by remember { mutableStateOf(false) }
    var pickProductFor by remember { mutableStateOf<QuoteLineState?>(null) }
    var showErrors by remember { mutableStateOf(false) }
    val save = rememberMgrAction(onSignedOut)
    val toast = rememberToast()
    val savedText = stringResource(R.string.quote_saved)
    val scope = rememberCoroutineScope()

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

    Column(
        Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        if (options.company.companyName.isNotBlank()) StaffPill(options.company.companyName, white = true, height = 28.dp)

        // ---- Customer
        StaffCard {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) { CardHeader(Icons.Outlined.Person, stringResource(R.string.quote_customer)) }
                MgrTip(stringResource(R.string.quote_tip_customer))
            }
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                MgrPickField(
                    stringResource(R.string.quote_pick_customer), customerLabel, stringResource(R.string.quote_pick_customer_hint),
                    onClear = { customerId = null; customerLabel = null },
                ) { pickCustomer = true }
                if (customerId == null) {
                    MgrField(name, { name = it }, stringResource(R.string.quote_name), required = true)
                    MgrField(phone, { phone = it }, stringResource(R.string.quote_mobile), keyboard = KeyboardType.Phone, required = true)
                    MgrField(shop, { shop = it }, stringResource(R.string.quote_company))
                    MgrField(address, { address = it }, stringResource(R.string.quote_address), minLines = 2)
                    MgrField(email, { email = it }, stringResource(R.string.quote_email), keyboard = KeyboardType.Email)
                }
                if (showErrors && !customerOk) Text(stringResource(R.string.quote_need_customer), style = staffText(13.sp, FontWeight.Medium, Staff.Red))
                MgrField(referredBy, { referredBy = it }, stringResource(R.string.quote_reference))
                MgrLabel(stringResource(R.string.quote_source))
                ChoiceChips(options.customerSources, source) { source = if (source == it) null else it }
            }
        }

        // ---- Retail or wholesale
        StaffCard {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) { CardHeader(Icons.Outlined.Sell, stringResource(R.string.quote_price_kind)) }
                MgrTip(stringResource(R.string.quote_tip_price_kind))
            }
            Spacer(Modifier.height(8.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StaffChip(stringResource(R.string.quote_retail), priceType == "retail") {
                    if (priceType != "retail") { priceType = "retail"; lines.forEach { suggest(it) } }
                }
                StaffChip(stringResource(R.string.quote_wholesale), priceType == "wholesale") {
                    if (priceType != "wholesale") { priceType = "wholesale"; lines.forEach { suggest(it) } }
                }
            }
        }

        // ---- Items
        StaffCard {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) { CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.quote_items)) }
                MgrTip(stringResource(R.string.quote_tip_items))
            }
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                lines.forEachIndexed { index, line ->
                    Column(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(Staff.PageSoft).padding(12.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(stringResource(R.string.quote_line_n, index + 1), style = staffText(13.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                            if (lines.size > 1) {
                                Icon(Icons.Outlined.Delete, stringResource(R.string.quote_remove_line), tint = Staff.Muted, modifier = Modifier.size(22.dp).clickable { lines.remove(line) })
                            }
                        }
                        MgrPickField(
                            stringResource(R.string.quote_pick_product), line.productLabel, stringResource(R.string.quote_pick_product_hint),
                            onClear = { line.productId = null; line.variantId = null; line.productLabel = null; line.auto = true },
                        ) { pickProductFor = line }
                        if (line.productId == null) MgrField(line.name, { line.name = it }, stringResource(R.string.quote_item_name), required = true)
                        MgrField(line.model, { line.model = it }, stringResource(R.string.quote_model))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MgrField(
                                line.quantity,
                                { line.quantity = it.filter { c -> c.isDigit() }; suggest(line) },
                                stringResource(R.string.quote_qty), keyboard = KeyboardType.Number, required = true, modifier = Modifier.weight(1f),
                            )
                            MgrField(
                                line.price,
                                { line.price = it; line.auto = false },
                                stringResource(R.string.quote_unit_price), keyboard = KeyboardType.Decimal, modifier = Modifier.weight(1f),
                            )
                        }
                        MgrLabel(stringResource(R.string.quote_unit))
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            options.units.forEach { u -> StaffChip(u, line.unit == u) { line.unit = u } }
                        }
                    }
                }
                if (showErrors && !linesOk) Text(stringResource(R.string.quote_need_item), style = staffText(13.sp, FontWeight.Medium, Staff.Red))
                StaffActionPill("+ " + stringResource(R.string.quote_add_line), Tint.Sky) { lines.add(QuoteLineState()) }
            }
        }

        // ---- Details
        StaffCard {
            CardHeader(Icons.Outlined.Info, stringResource(R.string.quote_details))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                MgrField(requiredBy, { requiredBy = it }, stringResource(R.string.quote_needed_by))
                ChoiceChips(options.requiredBy, requiredBy) { requiredBy = it }
                MgrField(payment, { payment = it }, stringResource(R.string.quote_payment))
                ChoiceChips(options.paymentTerms, payment) { payment = it }
                MgrField(delivery, { delivery = it }, stringResource(R.string.quote_delivery))
                ChoiceChips(options.deliveryTerms, delivery) { delivery = it }
                MgrDateField(validUntil, { validUntil = it }, stringResource(R.string.quote_valid_until), optional = true, allowFuture = true)
                MgrField(discount, { discount = it }, stringResource(R.string.quote_discount), keyboard = KeyboardType.Decimal)
                MgrField(notes, { notes = it }, stringResource(R.string.quote_notes), minLines = 3)
            }
        }

        save.error?.let { Text(errorText(it), style = staffText(14.sp, FontWeight.Medium, Staff.Red)) }
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            if (save.busy) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
            else Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StaffActionPill(stringResource(R.string.quote_save_draft), Tint.Plain) { submit("draft") }
                StaffActionPill(stringResource(R.string.quote_save_sent), strong = true) { submit("sent") }
            }
        }
    }

    if (pickCustomer) {
        QuoteCustomerPicker(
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
        MgrPickerDialog(
            stringResource(R.string.quote_pick_product), choices,
            labelOf = { it.label },
            noteOf = { listOfNotNull(it.product.model, Money.full(it.product.retailPrice, options.company.currency)).joinToString(" · ") },
            onPick = { c ->
                line.productId = c.product.id
                line.variantId = c.variantId
                line.productLabel = c.label
                if (line.model.isBlank()) line.model = c.product.model.orEmpty()
                line.unit = c.product.unit.takeIf { it in options.units } ?: line.unit
                line.auto = true
                pickProductFor = null
                suggest(line)
            },
            onDismiss = { pickProductFor = null },
        )
    }
}

private data class ProductChoice(val product: QuoteProduct, val variantId: Long?, val label: String)

/** The server's choices as chips; tapping one puts its value in (stored in English, shown in the app's language). */
@Composable
private fun ChoiceChips(choices: List<QuoteChoice>, current: String?, onPick: (String) -> Unit) {
    if (choices.isEmpty()) return
    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
        choices.forEach { c -> StaffChip(c.label, c.value == current) { onPick(c.value) } }
    }
}

/** Old customers, searched on the server by name or phone. */
@Composable
private fun QuoteCustomerPicker(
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
    AlertDialog(
        onDismissRequest = onDismiss,
        containerColor = Color.White,
        shape = RoundedCornerShape(28.dp),
        title = { Text(stringResource(R.string.quote_customer), style = staffText(18.sp, FontWeight.SemiBold)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                StaffSearch(q, { q = it }, stringResource(R.string.quote_search))
                when {
                    loading && found.isEmpty() -> Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
                        CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
                    }
                    error != null -> Text(errorText(error!!), style = staffText(13.sp, FontWeight.Medium, Staff.Red))
                }
                LazyColumn(Modifier.heightIn(max = 380.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    items(found, key = { it.id }) { c ->
                        Column(Modifier.fillMaxWidth().background(Staff.PageSoft, RoundedCornerShape(16.dp)).clickable { onPick(c) }.padding(horizontal = 12.dp, vertical = 10.dp)) {
                            Text(c.name, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                            listOfNotNull(c.phone, c.address).joinToString(" · ").takeIf { it.isNotBlank() }?.let {
                                Text(it, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
                            }
                        }
                    }
                }
            }
        },
        confirmButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.mgr_close)) } },
    )
}
