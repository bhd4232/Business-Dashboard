package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.*
import com.zamzamint.ims.platform.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.BatteryChargingFull
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.ExpandMore
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Link
import androidx.compose.material.icons.outlined.OpenInNew
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.PictureAsPdf
import androidx.compose.material.icons.outlined.QrCodeScanner
import androidx.compose.material.icons.outlined.Receipt
import androidx.compose.material.icons.outlined.Remove
import androidx.compose.material.icons.outlined.Save
import androidx.compose.material.icons.outlined.ShoppingCart
import androidx.compose.material.icons.outlined.Storefront
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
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
import com.zamzamint.ims.data.CreateOrderItemRequest
import com.zamzamint.ims.data.CreateOrderRequest
import com.zamzamint.ims.data.DocFile
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.OrderCustomerOption
import com.zamzamint.ims.data.OrderDetail
import com.zamzamint.ims.data.ProductVariantOption
import com.zamzamint.ims.data.QuoteBrand
import com.zamzamint.ims.data.QuoteCreateOptions
import com.zamzamint.ims.data.QuoteDetail
import com.zamzamint.ims.data.QuoteItemRequest
import com.zamzamint.ims.data.QuoteList
import com.zamzamint.ims.data.QuoteProductOption
import com.zamzamint.ims.data.QuoteRequest
import com.zamzamint.ims.data.QuoteRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.time.DateTimeFormatter
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.CompanyLogo
import com.zamzamint.ims.ui.components.ImsAlertDialog
import com.zamzamint.ims.ui.components.ImsSheetHandle
import com.zamzamint.ims.ui.components.ImsSheetShape
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/*
 * Quick sale & quotation (owner 2026-12-27, first for Noor Solar Energy): the "+" at the top right of the Staff
 * home opens one easy page where a quotation or a sale is made with a few picks — company (its letterhead is what
 * the PDF carries), customer, products from a list — and every unit of a lithium battery gets a scan button that
 * reads the QR code on the battery into that line (rememberQrScanner). A quotation then opens as a branded PDF to
 * share (WhatsApp …), print or save; a sale opens the order page. Server: OfficeQuotationsController (quotation) and
 * OfficeOrdersController::store (sale). Nothing is added up here that the server does not check again.
 */

enum class QuickMode { Quote, Sale }

/** What the "+" on the Staff home can open. */
enum class QuickAction { NewQuote, NewSale, Quotes }

private data class QsLine(
    val key: Long,
    val productId: Long,
    val name: String,
    val needsSerial: Boolean,
    val variants: List<ProductVariantOption>,
    val variantId: Long? = null,
    val price: String,
    val quantity: Int = 1,
    /** One slot per unit; "" = not scanned yet. */
    val serials: List<String> = List(1) { "" },
) {
    val unitPrice: Double get() = price.trim().toDoubleOrNull() ?: 0.0
    val total: Double get() = unitPrice * quantity
    val scanned: List<String> get() = serials.map { it.trim() }.filter { it.isNotEmpty() }

    fun withQuantity(n: Int): QsLine {
        val q = n.coerceIn(1, 9999)
        val slots = if (!needsSerial) serials else List(q) { i -> serials.getOrElse(i) { "" } }
        return copy(quantity = q, serials = slots)
    }
}

private fun amount(value: Double): String {
    val cents = kotlin.math.round(value * 100).toLong()
    val whole = cents / 100
    val frac = kotlin.math.abs(cents % 100)
    return "$whole.${frac.toString().padStart(2, '0')}"
}

private fun parseDay(text: String?): LocalDate? = runCatching { LocalDate.parse(text!!.trim()) }.getOrNull()

// ================================================================ the "+" menu

/** The sheet the Staff home's "+" opens: New quotation, New sale, Quotations (each only when permitted). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun QuickActionSheet(session: Session, onDismiss: () -> Unit, onPick: (QuickAction) -> Unit) {
    val user = session.user
    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
        Column(Modifier.fillMaxWidth().padding(start = 18.dp, end = 18.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(stringResource(R.string.qs_menu_title), style = staffText(20.sp, FontWeight.SemiBold))
            if (user.hasPermission("crm.manage")) {
                StaffRow(Icons.Outlined.Description, Tint.Lime, stringResource(R.string.qs_new_quote), stringResource(R.string.qs_new_quote_note), onClick = { onPick(QuickAction.NewQuote) })
            }
            if (user.hasPermission("sales.create")) {
                StaffRow(Icons.Outlined.ShoppingCart, Tint.Mint, stringResource(R.string.qs_new_sale), stringResource(R.string.qs_new_sale_note), onClick = { onPick(QuickAction.NewSale) })
            }
            if (user.hasPermission("crm.view")) {
                StaffRow(Icons.Outlined.Receipt, Tint.Sky, stringResource(R.string.qs_quotes), stringResource(R.string.qs_quotes_note), onClick = { onPick(QuickAction.Quotes) })
            }
        }
    }
}

/** Whether the person may use any part of the "+" (it is hidden otherwise). */
fun com.zamzamint.ims.data.AppUser.canQuickSell(): Boolean =
    hasPermission("crm.manage") || hasPermission("sales.create") || hasPermission("crm.view")

// ================================================================ the form

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun QuickSaleScreen(
    session: Session,
    initialMode: QuickMode,
    loadOptions: suspend (companyId: Long?, q: String) -> QuoteCreateOptions,
    onCreateQuote: suspend (companyId: Long, body: QuoteRequest) -> QuoteDetail,
    onCreateSale: suspend (companyId: Long, body: CreateOrderRequest) -> OrderDetail,
    onQuoteCreated: (QuoteDetail) -> Unit,
    onSaleCreated: (OrderDetail) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var mode by rememberSaveable { mutableStateOf(initialMode) }
    var companyId by rememberSaveable { mutableStateOf<Long?>(null) }
    var attempt by remember { mutableIntStateOf(0) }
    var options by remember { mutableStateOf<QuoteCreateOptions?>(null) }
    var loadError by remember { mutableStateOf<Throwable?>(null) }

    var savedCustomer by remember { mutableStateOf<OrderCustomerOption?>(null) }
    var customerName by rememberSaveable { mutableStateOf("") }
    var customerPhone by rememberSaveable { mutableStateOf("") }
    var customerAddress by rememberSaveable { mutableStateOf("") }
    var lines by remember { mutableStateOf<List<QsLine>>(emptyList()) }
    var nextKey by remember { mutableStateOf(1L) }
    var discount by rememberSaveable { mutableStateOf("") }
    var validUntil by rememberSaveable { mutableStateOf("") }
    var note by rememberSaveable { mutableStateOf("") }
    var deliveryMethod by rememberSaveable { mutableStateOf("pickup") }
    var shippingFee by rememberSaveable { mutableStateOf("") }
    var advance by rememberSaveable { mutableStateOf("") }
    var advanceMethod by rememberSaveable { mutableStateOf("cash") }

    var pickProduct by remember { mutableStateOf(false) }
    var pickCustomer by remember { mutableStateOf(false) }
    var pickCompany by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var fillMissing by remember { mutableStateOf(false) }
    var scanTarget by remember { mutableStateOf<Pair<Long, Int>?>(null) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(companyId, attempt) {
        loadError = null
        runCatching { loadOptions(companyId, "") }
            .onSuccess { o ->
                options = o
                if (validUntil.isBlank()) validUntil = o.defaultValidUntil.orEmpty()
                if (mode == QuickMode.Quote && !o.canQuote && o.canSell) mode = QuickMode.Sale
                if (mode == QuickMode.Sale && !o.canSell && o.canQuote) mode = QuickMode.Quote
                if (o.deliveryMethods.none { it.key == deliveryMethod }) o.deliveryMethods.firstOrNull()?.let { deliveryMethod = it.key }
            }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else loadError = e }
    }

    val scanner = rememberQrScanner(
        onCode = { code ->
            val target = scanTarget
            scanTarget = null
            if (code != null && target != null) {
                val clash = lines.any { l -> l.serials.withIndex().any { (i, s) -> s.trim() == code && !(l.key == target.first && i == target.second) } }
                if (clash) {
                    AppToast.error(Strings.get(R.string.qs_code_twice, code))
                } else {
                    lines = lines.map { l ->
                        if (l.key != target.first) l else l.copy(serials = l.serials.mapIndexed { i, s -> if (i == target.second) code else s })
                    }
                    AppToast.show(code)
                }
            }
        },
        onUnavailable = { scanTarget = null; AppToast.error(Strings.get(R.string.qs_no_camera)) },
    )
    fun scan(line: QsLine, unit: Int) {
        scanTarget = line.key to unit
        scanner()
    }

    val pickDay = rememberDatePicker { day -> validUntil = day.toString() }

    val titleB = stringResource(if (mode == QuickMode.Quote) R.string.qs_title_quote else R.string.qs_title_sale)
    StaffPageFrame(session, stringResource(R.string.qs_title_new), titleB, onBack) {
        val o = options
        when {
            o == null && loadError != null -> Column(Modifier.padding(16.dp)) {
                StaffRow(Icons.Outlined.Close, Tint.Rose, errorText(loadError!!), stringResource(R.string.retry), onClick = { attempt++ })
            }
            o == null -> Box(Modifier.fillMaxWidth().height(220.dp), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.5.dp, modifier = Modifier.size(28.dp))
            }
            else -> {
                val activeCompany = companyId ?: o.companyId
                val subtotal = lines.sumOf { it.total }
                val disc = discount.trim().toDoubleOrNull() ?: 0.0
                val ship = if (mode == QuickMode.Sale) shippingFee.trim().toDoubleOrNull() ?: 0.0 else 0.0
                val total = (subtotal + ship - disc).coerceAtLeast(0.0)

                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding()
                        .padding(start = 16.dp, end = 16.dp, top = 10.dp, bottom = 24.dp + LocalBarSpace.current),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    // ---- quotation or sale
                    if (o.canQuote && o.canSell) {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            StaffChip(stringResource(R.string.qs_mode_quote), mode == QuickMode.Quote) { mode = QuickMode.Quote }
                            StaffChip(stringResource(R.string.qs_mode_sale), mode == QuickMode.Sale) { mode = QuickMode.Sale }
                        }
                    }

                    // ---- company + its letterhead
                    BrandCard(o.brand, canChange = o.companies.size > 1, onChange = { pickCompany = true })

                    // ---- customer
                    StaffCard {
                        CardHeader(Icons.Outlined.Person, stringResource(R.string.qs_customer), stringResource(R.string.qs_customer_note))
                        Spacer(Modifier.height(10.dp))
                        PickerField(
                            label = stringResource(R.string.qs_saved_customer),
                            value = savedCustomer?.let { listOfNotNull(it.name, it.phone).joinToString(" · ") } ?: stringResource(R.string.qs_new_customer),
                            onClick = { pickCustomer = true },
                        )
                        if (savedCustomer == null) {
                            Spacer(Modifier.height(8.dp))
                            OutlinedTextField(customerName, { customerName = it }, label = { Text(stringResource(R.string.order_customer_name)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                            OutlinedTextField(customerPhone, { customerPhone = it }, label = { Text(stringResource(R.string.order_customer_phone)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), singleLine = true, modifier = Modifier.fillMaxWidth())
                            OutlinedTextField(customerAddress, { customerAddress = it }, label = { Text(stringResource(R.string.order_customer_address)) }, modifier = Modifier.fillMaxWidth())
                        }
                    }

                    // ---- products
                    StaffCard {
                        CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.qs_products), stringResource(R.string.qs_products_n, lines.size)) {
                            InfoTipButton(stringResource(R.string.qs_scan_info))
                        }
                        Spacer(Modifier.height(10.dp))
                        lines.forEach { line ->
                            LineEditor(
                                line = line,
                                currency = o.currency,
                                onChange = { changed -> lines = lines.map { if (it.key == line.key) changed else it } },
                                onRemove = { lines = lines.filterNot { it.key == line.key } },
                                onScan = { unit -> scan(line, unit) },
                            )
                            Spacer(Modifier.height(10.dp))
                        }
                        PickerField(
                            label = stringResource(R.string.qs_add_product),
                            value = stringResource(R.string.qs_choose_product),
                            leading = Icons.Outlined.Add,
                            onClick = { pickProduct = true },
                        )
                    }

                    // ---- money and terms
                    StaffCard {
                        CardHeader(Icons.Outlined.Receipt, stringResource(if (mode == QuickMode.Quote) R.string.qs_terms else R.string.qs_delivery_payment))
                        Spacer(Modifier.height(10.dp))
                        OutlinedTextField(discount, { discount = it }, label = { Text(stringResource(R.string.order_discount_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                        if (mode == QuickMode.Quote) {
                            Spacer(Modifier.height(8.dp))
                            val day = parseDay(validUntil)
                            PickerField(
                                label = stringResource(R.string.qs_valid_until),
                                value = day?.format(DateTimeFormatter.ofPattern("d MMM yyyy")) ?: stringResource(R.string.wh_pick_date),
                                leading = Icons.Outlined.CalendarMonth,
                                onClick = { val today = LocalDate.now(); pickDay(day ?: today.plusDays(7), today, null) },
                            )
                            OutlinedTextField(note, { note = it }, label = { Text(stringResource(R.string.qs_note)) }, minLines = 2, modifier = Modifier.fillMaxWidth())
                        } else {
                            Spacer(Modifier.height(8.dp))
                            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                o.deliveryMethods.forEach { m -> StaffChip(m.label, deliveryMethod == m.key) { deliveryMethod = m.key } }
                            }
                            Spacer(Modifier.height(4.dp))
                            OutlinedTextField(shippingFee, { shippingFee = it }, label = { Text(stringResource(R.string.order_shipping_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                            OutlinedTextField(advance, { advance = it }, label = { Text(stringResource(R.string.order_advance_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                            if ((advance.trim().toDoubleOrNull() ?: 0.0) > 0.0) {
                                Spacer(Modifier.height(6.dp))
                                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    o.paymentMethods.forEach { m -> StaffChip(m.label, advanceMethod == m.key) { advanceMethod = m.key } }
                                }
                            }
                            OutlinedTextField(note, { note = it }, label = { Text(stringResource(R.string.order_payment_note)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                        }
                    }

                    // ---- the one lime card: total + the button
                    val scannedAll = lines.filter { it.needsSerial }.sumOf { it.scanned.size }
                    val unitsToScan = lines.filter { it.needsSerial }.sumOf { it.quantity }
                    Column(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(28.dp)).background(Staff.Lime).padding(18.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        Text(stringResource(R.string.order_total_label), style = staffText(13.sp, FontWeight.Medium, Staff.Ink.copy(alpha = 0.65f)))
                        BigNumber(Money.full(amount(total), o.currency), size = 34.sp, tailColor = Staff.Ink.copy(alpha = 0.45f))
                        if (unitsToScan > 0) {
                            StaffPill(stringResource(R.string.qs_scanned_of, scannedAll, unitsToScan), if (scannedAll == unitsToScan) Tint.Mint else Tint.Amber, white = false)
                        }
                        ErrorLine(if (fillMissing) stringResource(R.string.error_fill_all) else error?.let { errorText(it) })
                        Box(
                            Modifier.fillMaxWidth().height(54.dp).clip(CircleShape).background(Staff.Ink)
                                .pressable {
                                    if (busy) return@pressable
                                    val picked = savedCustomer
                                    if ((picked == null && customerName.isBlank()) || lines.isEmpty()) {
                                        error = null
                                        fillMissing = true
                                        return@pressable
                                    }
                                    fillMissing = false
                                    error = null
                                    busy = true
                                    scope.launch {
                                        runCatching {
                                            if (mode == QuickMode.Quote) {
                                                onQuoteCreated(
                                                    onCreateQuote(
                                                        activeCompany,
                                                        QuoteRequest(
                                                            customerId = picked?.id,
                                                            customerName = if (picked == null) customerName.trim() else null,
                                                            customerPhone = if (picked == null) customerPhone.trim().ifBlank { null } else null,
                                                            customerAddress = if (picked == null) customerAddress.trim().ifBlank { null } else null,
                                                            discount = discount.trim().ifBlank { null },
                                                            validUntil = validUntil.trim().ifBlank { null },
                                                            note = note.trim().ifBlank { null },
                                                            items = lines.map { QuoteItemRequest(it.productId, it.variantId, it.quantity, amount(it.unitPrice), it.scanned.ifEmpty { null }) },
                                                        ),
                                                    ),
                                                )
                                            } else {
                                                onSaleCreated(
                                                    onCreateSale(
                                                        activeCompany,
                                                        CreateOrderRequest(
                                                            customerId = picked?.id,
                                                            customerName = if (picked == null) customerName.trim() else null,
                                                            customerPhone = if (picked == null) customerPhone.trim().ifBlank { null } else null,
                                                            customerAddress = if (picked == null) customerAddress.trim().ifBlank { null } else null,
                                                            deliveryMethod = deliveryMethod,
                                                            shippingFee = shippingFee.trim().ifBlank { null },
                                                            discount = discount.trim().ifBlank { null },
                                                            advanceAmount = advance.trim().ifBlank { null },
                                                            advanceMethod = if ((advance.trim().toDoubleOrNull() ?: 0.0) > 0.0) advanceMethod else null,
                                                            note = note.trim().ifBlank { null },
                                                            items = lines.map { CreateOrderItemRequest(it.productId, it.variantId, it.quantity, amount(it.unitPrice), it.scanned.ifEmpty { null }) },
                                                        ),
                                                    ),
                                                )
                                            }
                                        }.onFailure { e ->
                                            if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e
                                        }
                                        busy = false
                                    }
                                },
                            contentAlignment = Alignment.Center,
                        ) {
                            if (busy) {
                                CircularProgressIndicator(color = Staff.Lime, strokeWidth = 2.5.dp, modifier = Modifier.size(22.dp))
                            } else {
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Icon(if (mode == QuickMode.Quote) Icons.Outlined.PictureAsPdf else Icons.Outlined.CheckCircle, null, tint = Staff.Lime, modifier = Modifier.size(20.dp))
                                    Spacer(Modifier.width(8.dp))
                                    Text(
                                        stringResource(if (mode == QuickMode.Quote) R.string.qs_make_quote else R.string.qs_save_sale),
                                        style = staffText(15.sp, FontWeight.SemiBold, Staff.Lime),
                                    )
                                }
                            }
                        }
                    }
                }

                if (pickProduct) {
                    ProductPickerSheet(
                        currency = o.currency,
                        initial = o.products,
                        search = { q -> loadOptions(activeCompany, q).products },
                        onDismiss = { pickProduct = false },
                        onPick = { p ->
                            pickProduct = false
                            val same = lines.indexOfFirst { it.productId == p.id && it.variantId == null && p.variants.isEmpty() }
                            lines = if (same >= 0) {
                                lines.mapIndexed { i, l -> if (i == same) l.withQuantity(l.quantity + 1) else l }
                            } else {
                                val key = nextKey
                                nextKey += 1
                                lines + QsLine(
                                    key = key, productId = p.id, name = p.name, needsSerial = p.needsSerial, variants = p.variants,
                                    variantId = p.variants.firstOrNull()?.id, price = p.variants.firstOrNull()?.price ?: p.price,
                                    serials = if (p.needsSerial) listOf("") else emptyList(),
                                )
                            }
                        },
                    )
                }
                if (pickCustomer) {
                    ChoiceSheet(
                        title = stringResource(R.string.qs_customer),
                        rows = listOf(null) + o.customers,
                        label = { c -> c?.let { listOfNotNull(it.name, it.phone).joinToString(" · ") } ?: stringResource(R.string.qs_new_customer) },
                        note = { c -> c?.address },
                        selected = { c -> c?.id == savedCustomer?.id },
                        onDismiss = { pickCustomer = false },
                        onPick = { c -> savedCustomer = c; pickCustomer = false },
                    )
                }
                if (pickCompany) {
                    ChoiceSheet(
                        title = stringResource(R.string.qs_company),
                        rows = o.companies,
                        label = { it.name },
                        note = { null },
                        selected = { it.id == activeCompany },
                        onDismiss = { pickCompany = false },
                        onPick = { c ->
                            pickCompany = false
                            if (c.id != activeCompany) {
                                companyId = c.id
                                options = null
                                lines = emptyList()
                                savedCustomer = null
                            }
                        },
                    )
                }
            }
        }
    }
}

/** The company the document is for, with the letterhead lines its PDF will carry. */
@Composable
private fun BrandCard(brand: QuoteBrand, canChange: Boolean, onChange: () -> Unit) {
    StaffCard(onClick = if (canChange) onChange else null) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            CompanyLogo(brand.name, brand.logoUrl, 52.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(brand.name, style = staffText(16.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis)
                listOfNotNull(brand.phone, brand.email, brand.website).takeIf { it.isNotEmpty() }?.let {
                    Text(it.joinToString(" · "), style = staffText(11.5.sp, FontWeight.Normal, Staff.Muted), maxLines = 2, overflow = TextOverflow.Ellipsis)
                }
            }
            if (canChange) {
                Spacer(Modifier.width(8.dp))
                StaffActionPill(stringResource(R.string.qs_change), Tint.Plain, onClick = onChange)
            }
        }
    }
}

/** A field that looks like a drop-down: label, the chosen value and a chevron; a tap opens the list. */
@Composable
private fun PickerField(label: String, value: String, onClick: () -> Unit, leading: androidx.compose.ui.graphics.vector.ImageVector? = null) {
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(Staff.PageSoft)
            .border(1.dp, Staff.Line, RoundedCornerShape(18.dp)).pressable(onClick).padding(horizontal = 14.dp, vertical = 10.dp),
    ) {
        Text(label, style = staffText(11.sp, FontWeight.Medium, Staff.Muted))
        Row(verticalAlignment = Alignment.CenterVertically) {
            if (leading != null) {
                Icon(leading, null, tint = Staff.Ink, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(6.dp))
            }
            Text(value, style = staffText(14.5.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
            Icon(Icons.Outlined.ExpandMore, null, tint = Staff.Muted, modifier = Modifier.size(20.dp))
        }
    }
}

/** One product line: variant, quantity, price, and for a lithium battery one scan slot per unit. */
@Composable
private fun LineEditor(line: QsLine, currency: String, onChange: (QsLine) -> Unit, onRemove: () -> Unit, onScan: (unit: Int) -> Unit) {
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(22.dp)).background(Staff.PageSoft).padding(12.dp),
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            TintIcon(if (line.needsSerial) Icons.Outlined.BatteryChargingFull else Icons.Outlined.Inventory2, if (line.needsSerial) Tint.Lime else Tint.Plain, size = 36.dp, iconSize = 18.dp)
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Text(line.name, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(Money.full(amount(line.total), currency), style = staffText(12.sp, FontWeight.Medium, Staff.Muted))
            }
            Box(Modifier.size(32.dp).clip(CircleShape).background(Color.White).pressable(onRemove), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Close, stringResource(R.string.qs_remove), tint = Staff.Muted, modifier = Modifier.size(16.dp))
            }
        }
        if (line.variants.isNotEmpty()) {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                line.variants.forEach { v ->
                    StaffActionPill(v.label, if (v.id == line.variantId) Tint.Lime else Tint.Plain, strong = v.id == line.variantId) {
                        onChange(line.copy(variantId = v.id, price = v.price))
                    }
                }
            }
        }
        Row(verticalAlignment = Alignment.CenterVertically) {
            Stepper(line.quantity, onMinus = { onChange(line.withQuantity(line.quantity - 1)) }, onPlus = { onChange(line.withQuantity(line.quantity + 1)) })
            Spacer(Modifier.width(10.dp))
            OutlinedTextField(
                line.price, { onChange(line.copy(price = it)) },
                label = { Text(stringResource(R.string.qs_unit_price)) },
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f),
            )
        }
        if (line.needsSerial) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(stringResource(R.string.qs_battery_codes), style = staffText(12.5.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                StaffPill(stringResource(R.string.qs_scanned_of, line.scanned.size, line.quantity), if (line.scanned.size == line.quantity) Tint.Mint else Tint.Amber)
            }
            line.serials.forEachIndexed { i, code ->
                Row(verticalAlignment = Alignment.CenterVertically) {
                    OutlinedTextField(
                        code, { typed -> onChange(line.copy(serials = line.serials.mapIndexed { j, s -> if (j == i) typed else s })) },
                        label = { Text(stringResource(R.string.qs_unit_n, i + 1)) },
                        singleLine = true, modifier = Modifier.weight(1f),
                    )
                    Spacer(Modifier.width(8.dp))
                    Box(
                        Modifier.size(50.dp).clip(CircleShape).background(if (code.isBlank()) Staff.Ink else Tint.Mint.bg).pressable { onScan(i) },
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(
                            if (code.isBlank()) Icons.Outlined.QrCodeScanner else Icons.Outlined.CheckCircle,
                            stringResource(R.string.qs_scan),
                            tint = if (code.isBlank()) Staff.Lime else Tint.Mint.fg, modifier = Modifier.size(22.dp),
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun Stepper(value: Int, onMinus: () -> Unit, onPlus: () -> Unit) {
    Row(
        Modifier.height(48.dp).clip(CircleShape).background(Color.White).border(1.dp, Staff.Line, CircleShape).padding(horizontal = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(40.dp).clip(CircleShape).pressable(onMinus), contentAlignment = Alignment.Center) { Icon(Icons.Outlined.Remove, null, tint = Staff.Ink, modifier = Modifier.size(18.dp)) }
        Text(Money.digits(value.toString()), style = staffText(16.sp, FontWeight.SemiBold), modifier = Modifier.padding(horizontal = 6.dp))
        Box(Modifier.size(40.dp).clip(CircleShape).pressable(onPlus), contentAlignment = Alignment.Center) { Icon(Icons.Outlined.Add, null, tint = Staff.Ink, modifier = Modifier.size(18.dp)) }
    }
}

/** The product drop-down: a search box and the company's products; lithium batteries carry a "QR" mark. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun ProductPickerSheet(
    currency: String,
    initial: List<QuoteProductOption>,
    search: suspend (String) -> List<QuoteProductOption>,
    onDismiss: () -> Unit,
    onPick: (QuoteProductOption) -> Unit,
) {
    var query by remember { mutableStateOf("") }
    var found by remember { mutableStateOf(initial) }
    var loading by remember { mutableStateOf(false) }
    LaunchedEffect(query) {
        if (query.isBlank()) { found = initial; return@LaunchedEffect }
        delay(300)
        loading = true
        runCatching { search(query.trim()) }.onSuccess { found = it }
        loading = false
    }
    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
        Column(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, bottom = 24.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(stringResource(R.string.qs_choose_product), style = staffText(19.sp, FontWeight.SemiBold))
            StaffSearch(query, { query = it }, stringResource(R.string.order_search_product)) {
                if (loading) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(18.dp).padding(end = 4.dp))
            }
            LazyColumn(Modifier.fillMaxWidth().heightIn(max = 460.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (found.isEmpty()) item { StaffEmpty() }
                items(found, key = { it.id }) { p ->
                    StaffRow(
                        if (p.needsSerial) Icons.Outlined.BatteryChargingFull else Icons.Outlined.Inventory2,
                        if (p.needsSerial) Tint.Lime else Tint.Plain,
                        title = p.name,
                        note = listOfNotNull(Money.full(p.price, currency), stringResource(R.string.order_stock_left, p.stock), p.category).joinToString(" · "),
                        onClick = { onPick(p) },
                        showArrow = false,
                        titleMaxLines = 2,
                    ) {
                        if (p.needsSerial) StaffPill("QR", Tint.Lime)
                    }
                }
            }
        }
    }
}

/** A simple drop-down list in a sheet (customer, company). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun <T> ChoiceSheet(
    title: String,
    rows: List<T>,
    label: @Composable (T) -> String,
    note: (T) -> String?,
    selected: (T) -> Boolean,
    onDismiss: () -> Unit,
    onPick: (T) -> Unit,
) {
    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
        Column(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, bottom = 24.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(title, style = staffText(19.sp, FontWeight.SemiBold))
            LazyColumn(Modifier.fillMaxWidth().heightIn(max = 480.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(rows) { row ->
                    val on = selected(row)
                    Row(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp))
                            .background(if (on) Staff.LimeSoft else Staff.PageSoft)
                            .clickable { onPick(row) }.padding(14.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(Modifier.weight(1f)) {
                            Text(label(row), style = staffText(14.5.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis)
                            note(row)?.takeIf { it.isNotBlank() }?.let { Text(it, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis) }
                        }
                        if (on) Icon(Icons.Outlined.CheckCircle, null, tint = Staff.Ink, modifier = Modifier.size(20.dp))
                    }
                }
            }
        }
    }
}

// ================================================================ the quotation page

@Composable
fun QuoteDetailScreen(
    session: Session,
    load: suspend () -> QuoteDetail,
    onDownloadPdf: suspend (QuoteDetail) -> DocFile,
    onConvert: suspend (QuoteDetail) -> QuoteDetail,
    onOpenOrder: (companyId: Long, orderId: Long) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var attempt by remember { mutableIntStateOf(0) }
    var pdfBusy by remember { mutableStateOf(false) }
    var askConvert by remember { mutableStateOf(false) }
    var converting by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var pdf by remember { mutableStateOf<DocFile?>(null) }
    val scope = rememberCoroutineScope()
    val saveAs = rememberSaveAs("application/pdf") { saved -> if (saved == true) AppToast.show(pdf?.name) }
    val noAppText = stringResource(R.string.qs_no_app)

    StaffPageFrame(session, stringResource(R.string.qs_quote_a), stringResource(R.string.qs_quote_b), onBack) {
        Loadable(load = load, onSignedOut = onSignedOut, reloadKey = attempt) { q ->
            // One PDF per page visit: made once, then shared, printed or saved without asking the server again.
            suspend fun file(): DocFile = pdf ?: onDownloadPdf(q).also { pdf = it }
            fun withPdf(action: suspend (DocFile) -> Boolean) {
                if (pdfBusy) return
                pdfBusy = true
                error = null
                scope.launch {
                    runCatching { action(file()) }
                        .onSuccess { ok -> if (!ok) AppToast.error(noAppText) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    pdfBusy = false
                }
            }
            val shareText = stringResource(R.string.qs_share_text, q.brand.name.ifBlank { q.companyName }, q.number, Money.full(q.total, q.currency))

            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState())
                    .padding(start = 16.dp, end = 16.dp, top = 10.dp, bottom = 24.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                // ---- the lime card: number, total, the PDF buttons
                Column(
                    Modifier.fillMaxWidth().clip(RoundedCornerShape(28.dp)).background(Staff.Lime).padding(18.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        CompanyLogo(q.brand.name.ifBlank { q.companyName }, q.brand.logoUrl, 40.dp)
                        Spacer(Modifier.width(10.dp))
                        Column(Modifier.weight(1f)) {
                            Text(q.number, style = staffText(15.sp, FontWeight.SemiBold), maxLines = 1)
                            Text(q.companyName, style = staffText(12.sp, FontWeight.Medium, Staff.Ink.copy(alpha = 0.6f)), maxLines = 1)
                        }
                        StaffPill(q.statusLabel.ifBlank { q.status }, white = true)
                    }
                    BigNumber(Money.full(q.total, q.currency), size = 34.sp, tailColor = Staff.Ink.copy(alpha = 0.45f))
                    Text(
                        listOfNotNull(q.createdOn.takeIf { it.isNotBlank() }, q.validUntil.takeIf { it.isNotBlank() }?.let { stringResource(R.string.qs_valid_to, it) }).joinToString(" · "),
                        style = staffText(12.sp, FontWeight.Medium, Staff.Ink.copy(alpha = 0.65f)),
                    )
                    Spacer(Modifier.height(4.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        BigAction(Icons.Outlined.PictureAsPdf, stringResource(R.string.qs_share_pdf), dark = true, busy = pdfBusy, modifier = Modifier.weight(1f)) {
                            withPdf { f -> shareFileTo(ShareTarget.Any, f.bytes, f.name, f.mime, subject = q.number, text = shareText) }
                        }
                        BigAction(null, "WhatsApp", dark = false, modifier = Modifier.weight(1f)) {
                            withPdf { f -> shareFileTo(ShareTarget.WhatsApp, f.bytes, f.name, f.mime, subject = q.number, text = shareText) }
                        }
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        BigAction(Icons.Outlined.OpenInNew, stringResource(R.string.qs_open_print), dark = false, modifier = Modifier.weight(1f)) {
                            withPdf { f -> openFile(f.bytes, f.name, f.mime) }
                        }
                        BigAction(Icons.Outlined.Save, stringResource(R.string.qs_save_pdf), dark = false, modifier = Modifier.weight(1f)) {
                            withPdf { f -> saveAs(f.name, f.bytes); true }
                        }
                    }
                    ErrorLine(error?.let { errorText(it) })
                }

                // ---- customer
                StaffCard {
                    CardHeader(Icons.Outlined.Person, q.customerName.ifBlank { "—" }, listOfNotNull(q.customerPhone, q.customerAddress).joinToString(" · ").ifBlank { null })
                }

                // ---- lines
                StaffCard {
                    CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.qs_products), stringResource(R.string.qs_products_n, q.items.size))
                    q.items.forEach { item ->
                        Spacer(Modifier.height(10.dp))
                        Row(verticalAlignment = Alignment.Top) {
                            Column(Modifier.weight(1f)) {
                                Text(item.name + (item.variant?.let { " ($it)" } ?: ""), style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                                Text("${Money.digits(item.quantity.toString())} × ${Money.full(item.unitPrice, q.currency)}", style = staffText(12.sp, FontWeight.Normal, Staff.Muted))
                                item.serialNumbers.forEach { code ->
                                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(top = 3.dp)) {
                                        Icon(Icons.Outlined.QrCodeScanner, null, tint = Tint.Mint.fg, modifier = Modifier.size(13.dp))
                                        Spacer(Modifier.width(4.dp))
                                        Text(code, style = staffText(11.5.sp, FontWeight.Medium, Tint.Mint.fg))
                                    }
                                }
                            }
                            Text(Money.full(item.subtotal, q.currency), style = staffText(14.sp, FontWeight.SemiBold))
                        }
                    }
                    Spacer(Modifier.height(12.dp))
                    Box(Modifier.fillMaxWidth().height(1.dp).background(Staff.Line))
                    Spacer(Modifier.height(8.dp))
                    TotalRow(stringResource(R.string.qs_subtotal), Money.full(q.subtotal, q.currency))
                    if ((q.discount.toDoubleOrNull() ?: 0.0) > 0.0) TotalRow(stringResource(R.string.order_discount_label), "− " + Money.full(q.discount, q.currency))
                    TotalRow(stringResource(R.string.order_total_label), Money.full(q.total, q.currency), bold = true)
                    q.note?.takeIf { it.isNotBlank() }?.let {
                        Spacer(Modifier.height(8.dp))
                        Text(it, style = staffText(12.5.sp, FontWeight.Normal, Staff.Muted))
                    }
                }

                // ---- the customer's own link
                q.shareUrl?.let { link ->
                    StaffRow(Icons.Outlined.Link, Tint.Sky, stringResource(R.string.qs_share_link), stringResource(R.string.qs_share_link_note), onClick = {
                        shareText(shareText + "\n" + link, subject = q.number)
                    })
                }

                // ---- yes from the customer: becomes a sale
                when {
                    q.convertedOrderId != null -> StaffRow(
                        Icons.Outlined.ShoppingCart, Tint.Mint,
                        stringResource(R.string.qs_is_sale, q.convertedOrderNumber ?: "#${q.convertedOrderId}"),
                        stringResource(R.string.qs_open_sale),
                        onClick = { onOpenOrder(q.companyId, q.convertedOrderId) },
                    )
                    q.canConvert -> StaffRow(
                        Icons.Outlined.Storefront, Tint.Lime,
                        stringResource(R.string.qs_convert), stringResource(R.string.qs_convert_note),
                        onClick = { askConvert = true },
                    )
                }
            }

            if (askConvert) {
                ImsAlertDialog(
                    onDismissRequest = { if (!converting) askConvert = false },
                    title = { Text(stringResource(R.string.qs_convert)) },
                    text = { Text(stringResource(R.string.qs_convert_ask, q.number)) },
                    confirmButton = {
                        StaffActionPill(stringResource(R.string.qs_convert_yes), strong = true, enabled = !converting) {
                            converting = true
                            scope.launch {
                                runCatching { onConvert(q) }
                                    .onSuccess { done ->
                                        askConvert = false
                                        val orderId = done.orderId ?: done.convertedOrderId
                                        if (orderId != null) onOpenOrder(done.companyId, orderId) else attempt++
                                    }
                                    .onFailure { e ->
                                        askConvert = false
                                        if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e
                                    }
                                converting = false
                            }
                        }
                    },
                    dismissButton = { StaffActionPill(stringResource(R.string.cancel), Tint.Plain, enabled = !converting) { askConvert = false } },
                )
            }
        }
    }
}

@Composable
private fun TotalRow(label: String, value: String, bold: Boolean = false) {
    Row(Modifier.fillMaxWidth().padding(vertical = 2.dp)) {
        Text(label, style = staffText(13.sp, if (bold) FontWeight.SemiBold else FontWeight.Normal, if (bold) Staff.Ink else Staff.Muted), modifier = Modifier.weight(1f))
        Text(value, style = staffText(if (bold) 16.sp else 13.sp, FontWeight.SemiBold))
    }
}

@Composable
private fun BigAction(icon: androidx.compose.ui.graphics.vector.ImageVector?, text: String, dark: Boolean, modifier: Modifier = Modifier, busy: Boolean = false, onClick: () -> Unit) {
    Row(
        modifier.height(48.dp).clip(CircleShape).background(if (dark) Staff.Ink else Color.White).pressable(onClick).padding(horizontal = 14.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        if (busy) {
            CircularProgressIndicator(color = if (dark) Staff.Lime else Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(18.dp))
        } else {
            if (icon != null) {
                Icon(icon, null, tint = if (dark) Staff.Lime else Staff.Ink, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(6.dp))
            }
            Text(text, style = staffText(13.5.sp, FontWeight.SemiBold, if (dark) Staff.Lime else Staff.Ink), maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
    }
}

// ================================================================ the quotations list

@Composable
fun QuotesScreen(
    session: Session,
    load: suspend (q: String) -> QuoteList,
    onOpen: (QuoteRow) -> Unit,
    onNew: (() -> Unit)?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var query by rememberSaveable { mutableStateOf("") }
    Box(Modifier.fillMaxSize()) {
        StaffPageFrame(session, stringResource(R.string.qs_list_a), stringResource(R.string.qs_list_b), onBack) {
            Box(Modifier.padding(horizontal = 16.dp, vertical = 10.dp)) {
                StaffSearch(query, { query = it }, stringResource(R.string.qs_search_hint))
            }
            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = query) { data ->
                LazyColumn(Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (data.items.isEmpty()) {
                        item { Box(Modifier.padding(horizontal = 16.dp)) { StaffEmpty() } }
                    }
                    items(data.items, key = { "${it.companyId}-${it.id}" }) { row ->
                        Box(Modifier.padding(horizontal = 16.dp)) {
                            StaffRow(
                                Icons.Outlined.Description,
                                when (row.status) { "accepted" -> Tint.Mint; "sent" -> Tint.Lime; "rejected", "expired" -> Tint.Rose; else -> Tint.Plain },
                                title = listOf(row.customerName.ifBlank { "—" }, Money.full(row.total, row.currency)).joinToString(" · "),
                                note = listOf(row.number, row.createdOn, row.companyName).filter { it.isNotBlank() }.joinToString(" · "),
                                onClick = { onOpen(row) },
                            ) {
                                StaffPill(if (row.convertedOrderId != null) stringResource(R.string.qs_sold) else row.statusLabel.ifBlank { row.status })
                            }
                        }
                    }
                    item { Spacer(Modifier.height(96.dp + LocalBarSpace.current)) }
                }
            }
        }
        if (onNew != null) {
            InkFab(
                Icons.Outlined.Add, stringResource(R.string.qs_new_quote), onNew,
                Modifier.align(Alignment.BottomEnd).navigationBarsPadding().padding(end = 18.dp, bottom = 18.dp + LocalBarSpace.current),
            )
        }
    }
}
