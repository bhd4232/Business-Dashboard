package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.BentoStat
import androidx.compose.material.icons.rounded.Search
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Surface
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.NewProductForm
import com.zamzamint.ims.data.Photo
import com.zamzamint.ims.data.ProductCategoriesResponse
import com.zamzamint.ims.data.ProductDetail
import com.zamzamint.ims.data.ProductList
import com.zamzamint.ims.data.ProductRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.StockCard
import com.zamzamint.ims.data.StockCardMove
import com.zamzamint.ims.data.UpdateProductRequest
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.NewPill
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.SoftSearchField
import com.zamzamint.ims.ui.components.SoftSurface
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.desktop.WhNarrow
import com.zamzamint.ims.ui.desktop.WhPair
import com.zamzamint.ims.ui.desktop.WhSplit
import com.zamzamint.ims.ui.desktop.whGridItems
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.whRowColumns
import kotlinx.coroutines.launch

/*
 * ERP Products list, quick edit, photo upload, and add product screens
 * (docs/mobile-app/PRODUCTS-API-PLAN.md). Reuses PhotoPicker / readPhotos from
 * OutreachScreens.kt (1600 px upright JPEG).
 */

/** Keeps one category's rows (by id, or by name from a server that sends no id); the server filters too. */
private fun ProductList.byCategory(c: com.zamzamint.ims.data.CategoryOption?): ProductList =
    if (c == null) this else copy(items = items.filter { r -> r.companyId == c.companyId && (r.categoryId == c.id || (r.categoryId == null && r.categoryName == c.name)) })

@Composable
fun ProductsScreen(
    session: Session,
    load: suspend (q: String, status: String?, lowOnly: Boolean, category: Long?) -> ProductList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onNewProduct: () -> Unit,
    onOpenProduct: (ProductRow) -> Unit,
    /** The categories to pick from (owner 2026-12-13): opened from the Website page, only that website's. */
    loadCategories: suspend () -> List<com.zamzamint.ims.data.CategoryOption> = { emptyList() },
) {
    var query by remember { mutableStateOf("") }
    var filter by remember { mutableStateOf("all") } // all | low | coming_soon
    var category by remember { mutableStateOf<com.zamzamint.ims.data.CategoryOption?>(null) }
    val categories by androidx.compose.runtime.produceState(emptyList<com.zamzamint.ims.data.CategoryOption>()) {
        value = runCatching { loadCategories() }.getOrDefault(emptyList())
    }
    // Every product of the page (no filter, no search): the summary card and the category counts come from it.
    val everything by androidx.compose.runtime.produceState<ProductList?>(null) {
        value = runCatching { load("", null, false, null) }.getOrNull()
    }
    val totals = everything?.byCategory(category)

    PageFrame(stringResource(R.string.products_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            // Owner 2026-12-13: the products card (total, low stock, active) is the first thing on the page.
            totals?.let { t ->
                val all = t.items
                BentoSummary(
                    value = Money.digits(all.size.toString()),
                    label = category?.name ?: stringResource(R.string.products_title),
                    icon = CeoIcons.Inventory2,
                    modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp),
                    statsInside = true,
                    stats = listOf(
                        BentoStat(Money.digits(all.count { it.isLowStock }.toString()), stringResource(R.string.stat_low_stock), CeoIcons.WarningAmber, Pastel.Rose) { filter = "low" },
                        BentoStat(Money.digits(all.count { it.isActive }.toString()), stringResource(R.string.stat_active), CeoIcons.CheckCircle, Pastel.Mint) { filter = "all" },
                    ),
                )
            }
            Row(
                Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Row(
                    Modifier.weight(1f).horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    ProdChip(stringResource(R.string.product_filter_all), filter == "all") { filter = "all" }
                    ProdChip(stringResource(R.string.product_filter_low), filter == "low") { filter = "low" }
                    ProdChip(stringResource(R.string.product_filter_coming_soon), filter == "coming_soon") { filter = "coming_soon" }
                }
                if (session.user.hasPermission("inventory.create")) {
                    NewPill(stringResource(R.string.product_new), onNewProduct)
                }
            }

            SoftSearchField(query, { query = it }, stringResource(R.string.order_search_product))

            // Category picker: "All" + every category that has products, each with its count.
            val counted = everything?.let { e -> categories.map { c -> c to (e.byCategory(c).items.size) }.filter { it.second > 0 } }.orEmpty()
            if (counted.isNotEmpty()) {
                val many = counted.map { it.first.companyId }.distinct().size > 1
                Row(
                    Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    androidx.compose.material3.Icon(CeoIcons.Category, null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
                    com.zamzamint.ims.ui.components.SoftChip(stringResource(R.string.categories_title) + " · " + stringResource(R.string.web_filter_all), category == null, { category = null })
                    counted.forEach { (c, n) ->
                        val company = if (many) session.user.companies.firstOrNull { it.id == c.companyId }?.name else null
                        val label = listOfNotNull(c.name, company).joinToString(" · ") + "  " + Money.digits(n.toString())
                        com.zamzamint.ims.ui.components.SoftChip(label, category == c, { category = c })
                    }
                }
            }

            Loadable(
                load = {
                    load(
                        query,
                        if (filter == "coming_soon") "coming_soon" else null,
                        filter == "low",
                        category?.id,
                    ).byCategory(category)
                },
                onSignedOut = onSignedOut,
                reloadKey = "$query|$filter|${category?.companyId}-${category?.id}",
            ) { data ->
                run {
                    val columns = whRowColumns()
                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        if (data.items.isEmpty()) item { SoftEmpty() }
                        // Desktop: the product cards in a grid (DESKTOP-WEB-PLAN.md §4).
                        whGridItems(data.items, columns, key = { "${it.companyId}-${it.id}" }) { row ->
                            SoftSurface(modifier = Modifier.fillMaxWidth().pressable { onOpenProduct(row) }) {
                                Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Text(row.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                                        StatusPill(
                                            stringResource(R.string.order_stock_left, row.stock),
                                            if (row.isLowStock) PillTone.Red else PillTone.Lime,
                                        )
                                    }
                                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                                        Text(
                                            listOfNotNull(row.sku, row.categoryName, if (!row.isActive) stringResource(R.string.product_inactive) else null).joinToString(" · "),
                                            style = MaterialTheme.typography.bodySmall,
                                            color = Ims.TextMuted,
                                            maxLines = 1,
                                            overflow = TextOverflow.Ellipsis,
                                            modifier = Modifier.weight(1f),
                                        )
                                        Text(Money.full(row.salePrice, row.currency), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink)
                                    }
                                }
                            }
                        }
                        item { Spacer(Modifier.height(pageBottom())) }
                    }
                }
            }
        }
    }
}

@Composable
fun ProductDetailScreen(
    session: Session,
    load: suspend () -> ProductDetail,
    onUpdate: suspend (UpdateProductRequest) -> ProductDetail,
    onUploadPhoto: suspend (Photo) -> ProductDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenWebsite: (() -> Unit)? = null,
    /** The stock card (pieces per warehouse + every in / out); null hides it (sample pages without one). */
    loadStockCard: (suspend (warehouseId: Long?) -> StockCard)? = null,
) {
    var reload by remember { mutableIntStateOf(0) }
    var live by remember { mutableStateOf<ProductDetail?>(null) }
    var showEdit by remember { mutableStateOf(false) }
    var showPhoto by remember { mutableStateOf(false) }

    PageFrame(live?.name ?: stringResource(R.string.products_title), session, onBack) {
        Loadable(load = { load().also { live = it } }, onSignedOut = onSignedOut, reloadKey = reload) { fetched ->
            val p = live ?: fetched
            // The cards of the page, shared by the phone column and the desktop columns.
            val headCard: @Composable () -> Unit = {
            ProdCard {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(p.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
                        p.nameBn?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted) }
                        Text(listOfNotNull(p.sku, p.categoryName, p.companyName.ifBlank { null }).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                    }
                    StatusPill(
                        if (p.isActive) p.statusLabel.ifBlank { p.status } else stringResource(R.string.product_inactive),
                        if (p.isActive) PillTone.Lime else PillTone.Neutral,
                    )
                }
                p.description?.takeIf { it.isNotBlank() }?.let {
                    Text(it, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                }
            }
            }
            val pricesCard: @Composable () -> Unit = {
            ProdCard {
                ProdLine(stringResource(R.string.product_sale_price), Money.full(p.salePrice, p.currency), bold = true)
                p.costPrice?.let { ProdLine(stringResource(R.string.product_cost_price), Money.full(it, p.currency)) }
                HorizontalDivider(color = Ims.Outline)
                ProdLine(stringResource(R.string.order_stock_left, p.stock), "${p.stock} ${p.unit}", bold = true)
                ProdLine(stringResource(R.string.product_reorder_level), "${p.reorderLevel}")
            }
            }
            val variantsCard: @Composable () -> Unit = {
            if (p.variants.isNotEmpty()) {
                ProdCard {
                    Text(stringResource(R.string.product_variants_title), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                    p.variants.forEachIndexed { idx, v ->
                        if (idx > 0) HorizontalDivider(color = Ims.Outline)
                        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(v.name, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
                                v.sku?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted) }
                            }
                            Text("${Money.full(v.price, p.currency)} · ${stringResource(R.string.order_stock_left, v.stock)}", style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                        }
                    }
                }
            }
            }
            val actionButtons: @Composable () -> Unit = {
            if (p.canUpdate) {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    LimeActionButton(stringResource(R.string.product_edit_btn), { showEdit = true }, Modifier.weight(1f))
                    LimeActionButton(stringResource(R.string.product_photo_btn), { showPhoto = true }, Modifier.weight(1f))
                }
            }
            // The website part (specs, gallery, availability, show price, SEO) on its own page.
            onOpenWebsite?.let { open ->
                LimeActionButton(stringResource(R.string.webp_open), open, Modifier.fillMaxWidth())
            }
            }
            if (isDesktop()) {
                // Desktop (DESKTOP-WEB-PLAN.md §4): name, text and variants on the left; prices,
                // stock and the buttons in a side column.
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
                ) {
                    WhSplit(
                        main = {
                            headCard()
                            variantsCard()
                            loadStockCard?.let { StockCardSection(it, reload, onSignedOut) }
                        },
                        side = {
                            pricesCard()
                            actionButtons()
                        },
                    )
                    Spacer(Modifier.height(16.dp))
                }
            } else
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                headCard()

                pricesCard()

                variantsCard()

                loadStockCard?.let { StockCardSection(it, reload, onSignedOut) }

                actionButtons()
                Spacer(Modifier.height(16.dp))
            }

            if (showEdit) {
                EditProductDialog(
                    product = p,
                    onDismiss = { showEdit = false },
                    onConfirm = { body ->
                        live = onUpdate(body)
                        showEdit = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            if (showPhoto) {
                UploadProductPhotoDialog(
                    onDismiss = { showPhoto = false },
                    onConfirm = { photo ->
                        live = onUploadPhoto(photo)
                        showPhoto = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }
        }
    }
}

@Composable
fun CreateProductScreen(
    session: Session,
    loadOptions: suspend () -> ProductCategoriesResponse,
    onCreate: suspend (companyId: Long, form: NewProductForm) -> ProductDetail,
    onCreated: (ProductDetail) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** Set when opened from one website's product list: the product is that company's, no company chips. */
    fixedCompany: Long? = null,
) {
    var selectedCompanyId by remember { mutableStateOf(fixedCompany) }
    var name by remember { mutableStateOf("") }
    var nameBn by remember { mutableStateOf("") }
    var sku by remember { mutableStateOf("") }
    var categoryId by remember { mutableStateOf<Long?>(null) }
    var costPrice by remember { mutableStateOf("") }
    var salePrice by remember { mutableStateOf("") }
    var openingStock by remember { mutableStateOf("") }
    var reorderLevel by remember { mutableStateOf("5") }
    var status by remember { mutableStateOf("available") }
    val photos = remember { mutableStateListOf<com.zamzamint.ims.platform.PlatformFile>() }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var localError by remember { mutableStateOf<org.jetbrains.compose.resources.StringResource?>(null) }
    val unreadable = stringResource(R.string.photo_unreadable)
    val scope = rememberCoroutineScope()

    PageFrame(stringResource(R.string.product_new_title), session, onBack) {
        Loadable(load = loadOptions, onSignedOut = onSignedOut) { opts ->
            val activeCompanyId = selectedCompanyId ?: opts.companies.firstOrNull()?.id ?: 0L
            val companyCats = opts.categories.filter { it.companyId == activeCompanyId }

            // Desktop: the form keeps a comfortable width in the middle (DESKTOP-WEB-PLAN.md §4).
            WhNarrow {
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (opts.companies.size > 1 && fixedCompany == null) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        opts.companies.forEach { co ->
                            ProdChip(co.name, activeCompanyId == co.id) { selectedCompanyId = co.id; categoryId = null }
                        }
                    }
                }

                ProdCard {
                    PhotoPicker(photos = photos, max = 1, enabled = !busy)
                }

                ProdCard {
                    // Desktop: the English and বাংলা names side by side.
                    WhPair(
                        { OutlinedTextField(name, { name = it }, label = { Text(stringResource(R.string.product_name_en)) }, singleLine = true, modifier = Modifier.fillMaxWidth()) },
                        { OutlinedTextField(nameBn, { nameBn = it }, label = { Text(stringResource(R.string.product_name_bn)) }, singleLine = true, modifier = Modifier.fillMaxWidth()) },
                    )
                    OutlinedTextField(sku, { sku = it }, label = { Text(stringResource(R.string.product_sku)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    if (companyCats.isNotEmpty()) {
                        Text(stringResource(R.string.product_category), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            companyCats.forEach { cat ->
                                ProdChip(cat.name, categoryId == cat.id) { categoryId = if (categoryId == cat.id) null else cat.id }
                            }
                        }
                    }
                }

                ProdCard {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        if (opts.canSeeCostPrice) OutlinedTextField(costPrice, { costPrice = it }, label = { Text(stringResource(R.string.product_cost_price)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                        OutlinedTextField(salePrice, { salePrice = it }, label = { Text(stringResource(R.string.product_sale_price)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(openingStock, { openingStock = it }, label = { Text(stringResource(R.string.product_opening_stock)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.weight(1f))
                        OutlinedTextField(reorderLevel, { reorderLevel = it }, label = { Text(stringResource(R.string.product_reorder_level)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.weight(1f))
                    }
                    Text(stringResource(R.string.product_status_label), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        opts.statuses.forEach { st -> ProdChip(st.label, status == st.key) { status = st.key } }
                    }
                }

                ErrorLine(localError?.let { stringResource(it) } ?: error?.let { errorText(it) })

                LimeActionButton(stringResource(R.string.product_create_submit), onClick = {
                    if (busy) return@LimeActionButton
                    if (name.isBlank() || (opts.canSeeCostPrice && costPrice.isBlank()) || salePrice.isBlank() || activeCompanyId == 0L) {
                        localError = R.string.error_fill_all
                        return@LimeActionButton
                    }
                    localError = null; error = null; busy = true
                    scope.launch {
                        val read = if (photos.isEmpty()) emptyList() else readPhotos(photos.toList())
                        if (read == null) {
                            com.zamzamint.ims.ui.components.AppToast.info(unreadable)
                            busy = false
                            return@launch
                        }
                        runCatching {
                            onCreate(
                                activeCompanyId,
                                NewProductForm(
                                    name = name,
                                    nameBn = nameBn,
                                    sku = sku,
                                    categoryId = categoryId,
                                    costPrice = costPrice,
                                    salePrice = salePrice,
                                    openingStock = openingStock,
                                    reorderLevel = reorderLevel,
                                    status = status,
                                    photo = read.firstOrNull(),
                                ),
                            )
                        }.onSuccess(onCreated)
                            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                        busy = false
                    }
                }, modifier = Modifier.fillMaxWidth())

                Spacer(Modifier.height(20.dp))
            }
            }
        }
    }
}

@Composable
private fun EditProductDialog(
    product: ProductDetail,
    onDismiss: () -> Unit,
    onConfirm: suspend (UpdateProductRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    var name by remember { mutableStateOf(product.name) }
    var nameBn by remember { mutableStateOf(product.nameBn.orEmpty()) }
    // Null when this person may not see the buying price: the field is hidden and nothing is sent.
    val canSeeCost = product.costPrice != null
    var costPrice by remember { mutableStateOf(product.costPrice.orEmpty()) }
    var salePrice by remember { mutableStateOf(product.salePrice) }
    var reorder by remember { mutableStateOf(product.reorderLevel.toString()) }
    var active by remember { mutableStateOf(product.isActive) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.product_edit_btn)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(name, { name = it }, label = { Text(stringResource(R.string.product_name_en)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(nameBn, { nameBn = it }, label = { Text(stringResource(R.string.product_name_bn)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (canSeeCost) OutlinedTextField(costPrice, { costPrice = it }, label = { Text(stringResource(R.string.product_cost_price)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                    OutlinedTextField(salePrice, { salePrice = it }, label = { Text(stringResource(R.string.product_sale_price)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                }
                OutlinedTextField(reorder, { reorder = it }, label = { Text(stringResource(R.string.product_reorder_level)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.product_active_label), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
                    Switch(checked = active, onCheckedChange = { active = it }, colors = SwitchDefaults.colors(checkedThumbColor = Ims.Ink, checkedTrackColor = Ims.Lime))
                }
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && name.isNotBlank(), onClick = {
                busy = true; error = null
                scope.launch {
                    runCatching {
                        onConfirm(
                            UpdateProductRequest(
                                name = name.trim(),
                                nameBn = nameBn.trim(),
                                costPrice = if (canSeeCost) costPrice.trim() else null,
                                salePrice = salePrice.trim(),
                                reorderLevel = reorder.toIntOrNull(),
                                isActive = active,
                            ),
                        )
                    }.onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

@Composable
private fun UploadProductPhotoDialog(
    onDismiss: () -> Unit,
    onConfirm: suspend (Photo) -> Unit,
    onSignedOut: () -> Unit,
) {
    val photos = remember { mutableStateListOf<com.zamzamint.ims.platform.PlatformFile>() }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val unreadable = stringResource(R.string.photo_unreadable)
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.product_photo_btn)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                PhotoPicker(photos = photos, max = 1, enabled = !busy)
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && photos.isNotEmpty(), onClick = {
                busy = true; error = null
                scope.launch {
                    val read = readPhotos(photos.toList())?.firstOrNull()
                    if (read == null) {
                        com.zamzamint.ims.ui.components.AppToast.info(unreadable)
                        busy = false
                        return@launch
                    }
                    runCatching { onConfirm(read) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.order_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.order_cancel_action)) } },
    )
}

/**
 * The stock card, as an ERP's item ledger: how many pieces sit in each godown, then every stock movement
 * (newest first) with what came in or went out and what it left on the shelf. All figures are the server's.
 */
@Composable
private fun StockCardSection(load: suspend (Long?) -> StockCard, reloadKey: Int, onSignedOut: () -> Unit) {
    var warehouse by remember { mutableStateOf<Long?>(null) }
    var card by remember { mutableStateOf<StockCard?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    LaunchedEffect(warehouse, reloadKey) {
        error = null
        runCatching { load(warehouse) }
            .onSuccess { card = it }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
    }
    val c = card
    ProdCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(stringResource(R.string.stock_card_title), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted, modifier = Modifier.weight(1f))
            InfoTipButton(stringResource(R.string.stock_card_info), size = 28.dp)
        }
        if (c == null) {
            ErrorLine(error?.let { errorText(it) })
            if (error == null) Text("…", style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
            return@ProdCard
        }
        // Godown chips: "All" and each godown with its pieces; a tap keeps the list to that godown.
        if (c.warehouses.size > 1) {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                ProdChip(stringResource(R.string.filter_all) + "  " + Money.digits(c.product.stock.toString()), warehouse == null) { warehouse = null }
                c.warehouses.forEach { w ->
                    ProdChip(w.name + "  " + Money.digits(w.stock.toString()), warehouse == w.id) { warehouse = w.id }
                }
            }
        } else if (c.warehouses.size == 1) {
            ProdLine(c.warehouses.first().name, "${Money.digits(c.warehouses.first().stock.toString())} ${c.product.unit}", bold = true)
        }
        ErrorLine(error?.let { errorText(it) })
        if (c.movements.isEmpty()) {
            Text(stringResource(R.string.stock_card_empty), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        }
        c.movements.forEachIndexed { idx, m ->
            if (idx > 0) HorizontalDivider(color = Ims.Outline)
            StockMoveRow(m, c.product.unit, showWarehouse = warehouse == null && c.warehouses.size > 1)
        }
        if (c.more > 0) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(stringResource(R.string.stock_card_more, Money.digits(c.more.toString())), style = MaterialTheme.typography.bodySmall, color = Ims.Ink, modifier = Modifier.weight(1f))
                InfoTipButton(stringResource(R.string.stock_card_more_info), size = 28.dp)
            }
        }
    }
}

@Composable
private fun StockMoveRow(m: StockCardMove, unit: String, showWarehouse: Boolean) {
    val day = runCatching { com.zamzamint.ims.platform.time.LocalDate.parse(m.date.take(10)) }.getOrNull()
        ?.let { com.zamzamint.ims.platform.dayText(it) } ?: m.date
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            Text(
                listOfNotNull(m.typeLabel, m.variant).joinToString(" · "),
                style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold, color = Ims.Ink,
                maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            Text(
                listOfNotNull(day, if (showWarehouse) m.warehouse else null, m.reference).joinToString(" · "),
                style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            listOfNotNull(m.reason, m.damageSource, m.note?.takeIf { it != m.reason }).joinToString(" · ").takeIf { it.isNotBlank() }?.let {
                Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
            }
        }
        Spacer(Modifier.width(12.dp))
        Column(horizontalAlignment = Alignment.End) {
            val sign = if (m.quantity > 0) "+" else if (m.quantity < 0) "−" else ""
            Text(
                sign + Money.digits(kotlin.math.abs(m.quantity).toString()),
                style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold,
                color = if (m.quantity < 0) Ims.Red else if (m.quantity > 0) Ims.LimeDeep else Ims.Ink,
            )
            m.balanceAfter?.let {
                Text(stringResource(R.string.stock_card_left, Money.digits(it.toString()), unit), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
            }
        }
    }
}

@Composable
private fun ProdCard(content: @Composable () -> Unit) {
    SoftSurface(modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { content() }
    }
}

@Composable
private fun ProdChip(text: String, selected: Boolean, onClick: () -> Unit) = SoftChip(text, selected, onClick)

@Composable
private fun ProdLine(label: String, value: String, bold: Boolean = false) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        Text(value, style = if (bold) MaterialTheme.typography.titleMedium else MaterialTheme.typography.bodyMedium, fontWeight = if (bold) FontWeight.Bold else FontWeight.Normal, color = Ims.Ink)
    }
}
