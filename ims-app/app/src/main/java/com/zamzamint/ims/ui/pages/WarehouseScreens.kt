package com.zamzamint.ims.ui.pages

import android.content.ActivityNotFoundException
import android.content.Intent
import android.webkit.MimeTypeMap
import android.widget.Toast
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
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
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.AccountBalance
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Anchor
import androidx.compose.material.icons.rounded.Calculate
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.DeleteOutline
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.DirectionsBoat
import androidx.compose.material.icons.rounded.Flight
import androidx.compose.material.icons.rounded.Groups
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.KeyboardDoubleArrowRight
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Payments
import androidx.compose.material.icons.rounded.ReceiptLong
import androidx.compose.material.icons.rounded.Store
import androidx.compose.material.icons.rounded.Warehouse
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.FileProvider
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AddLandedCostLineRequest
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.WarehouseContainerRow
import com.zamzamint.ims.data.WarehouseFlowStep
import com.zamzamint.ims.data.WarehouseHome
import com.zamzamint.ims.data.WarehouseImportDetail
import com.zamzamint.ims.data.WarehouseImportList
import com.zamzamint.ims.data.WarehouseImportRow
import com.zamzamint.ims.data.WarehouseLandedCost
import com.zamzamint.ims.data.WarehouseLandedCostLine
import com.zamzamint.ims.data.WarehouseLcDetail
import com.zamzamint.ims.data.WarehouseLcList
import com.zamzamint.ims.data.WarehouseLcRow
import com.zamzamint.ims.data.WarehouseShipmentRow
import com.zamzamint.ims.data.WarehouseShipmentsResponse
import com.zamzamint.ims.data.WarehouseSuppliersResponse
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.Soft
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSearchField
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import java.io.File

/*
 * Warehouse Center & China-to-Bangladesh Import Journey screens (W1–W6,
 * docs/mobile-app/WAREHOUSE-PLAN.md).
 *
 * The Import Detail screen follows the owner-approved executive design
 * (docs/mobile-app/references/warehouse-journey-approved.jpg): botanical
 * lime-to-emerald hero progress card, frosted pill tabs, editorial vertical
 * numbered stage timeline with an embedded minimalist China → Chattogram →
 * Dhaka vector route map, and a floating frosted advance pill bar.
 */

private object WhPalette {
    val Bg = Color(0xFFF4F6F5)
    val BotanicalTop = Color(0xFF9DE02E)
    val BotanicalMid = Color(0xFF399E22)
    val BotanicalDeep = Color(0xFF14691E)
    val BotanicalBright = Color(0xFF56C21A)
    val TrackGlow = Color(0xFFD5FF68)
    val StageGreen = Color(0xFF3FA61D)
    val StageMuted = Color(0xFFB5BCB8)
    val StemGrey = Color(0xFFD8DFDC)
    val MapSea = Color(0xFFE2EAEB)
    val MapLand = Color(0xFFF3F6F5)
    val MapBorder = Color(0xFFDDE5E4)
}

private class WhPdfOpener(
    val open: (key: String, download: suspend () -> File) -> Unit,
    val openingKey: () -> String?,
    val ErrorDialog: @Composable () -> Unit,
)

@Composable
private fun rememberWhPdfOpener(): WhPdfOpener {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var opening by remember { mutableStateOf<String?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val noApp = stringResource(R.string.no_app_to_open)

    return WhPdfOpener(
        open = { key, download ->
            if (opening == null) {
                opening = key
                scope.launch {
                    runCatching { download() }
                        .onSuccess { file ->
                            val uri = FileProvider.getUriForFile(context, context.packageName + ".files", file)
                            val mime = MimeTypeMap.getSingleton().getMimeTypeFromExtension(file.extension.lowercase()) ?: "application/pdf"
                            val intent = Intent(Intent.ACTION_VIEW).setDataAndType(uri, mime).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                            try {
                                context.startActivity(intent)
                            } catch (_: ActivityNotFoundException) {
                                Toast.makeText(context, noApp, Toast.LENGTH_LONG).show()
                            }
                        }
                        .onFailure { error = it }
                    opening = null
                }
            }
        },
        openingKey = { opening },
        ErrorDialog = {
            error?.let { err ->
                AlertDialog(
                    onDismissRequest = { error = null },
                    text = { Text(errorText(err)) },
                    confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(android.R.string.ok)) } },
                )
            }
        },
    )
}

// ================================================================ W1: Warehouse Center

@Composable
fun WarehouseCenterScreen(
    session: Session,
    load: suspend () -> WarehouseHome,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenImports: () -> Unit,
    onOpenImport: (companyId: Long, purchaseId: Long) -> Unit,
    onOpenLcFiles: () -> Unit,
    onOpenShipments: () -> Unit,
    onOpenStock: () -> Unit,
    onOpenSuppliers: () -> Unit,
) {
    PageFrame(stringResource(R.string.wh_center_title), session, onBack) {
        Loadable(load = load, onSignedOut = onSignedOut) { home ->
            LazyColumn(
                Modifier.fillMaxSize().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoSummary(
                        value = home.inTransitCount.toString(),
                        label = stringResource(R.string.wh_in_transit),
                        icon = Icons.Rounded.DirectionsBoat,
                        modifier = Modifier.padding(top = 4.dp),
                        action = if (home.canImports) {
                            { WhitePillButton(stringResource(R.string.wh_tile_imports), onOpenImports) }
                        } else null,
                        stats = listOf(
                            BentoStat(home.atPortCount.toString(), stringResource(R.string.wh_at_port), Icons.Rounded.Anchor, Pastel.Amber, onClick = if (home.canImports) onOpenImports else null),
                            BentoStat(home.openLcCount.toString(), stringResource(R.string.wh_open_lc), Icons.Rounded.AccountBalance, Pastel.Sky, onClick = if (home.canLc) onOpenLcFiles else null),
                            BentoStat(home.stockItemsCount.toString(), stringResource(R.string.wh_stock_items), Icons.Rounded.Warehouse, Pastel.Mint, onClick = if (home.canStock) onOpenStock else null),
                        ),
                    )
                }

                if (home.activeImports.isNotEmpty() && home.canImports) {
                    item { SoftSection(stringResource(R.string.wh_active_journeys)) }
                    items(home.activeImports, key = { "act-${it.companyId}-${it.id}" }) { row ->
                        WarehouseImportPreviewCard(row) { onOpenImport(row.companyId, row.id) }
                    }
                }

                item { SoftSection(stringResource(R.string.wh_modules)) }

                if (home.canImports) {
                    item {
                        SoftListRow(
                            icon = Icons.Rounded.DirectionsBoat,
                            tone = Pastel.Lime,
                            title = stringResource(R.string.wh_tile_imports),
                            subtitle = stringResource(R.string.wh_tile_imports_sub),
                            onClick = onOpenImports,
                            trailing = { StatusPill(home.inTransitCount.toString(), PillTone.Lime, compact = true) },
                        )
                    }
                }
                if (home.canLc) {
                    item {
                        SoftListRow(
                            icon = Icons.Rounded.AccountBalance,
                            tone = Pastel.Sky,
                            title = stringResource(R.string.wh_tile_lc),
                            subtitle = stringResource(R.string.wh_tile_lc_sub),
                            onClick = onOpenLcFiles,
                            trailing = { StatusPill(home.openLcCount.toString(), PillTone.Amber, compact = true) },
                        )
                    }
                }
                if (home.canShipments) {
                    item {
                        SoftListRow(
                            icon = Icons.Rounded.LocalShipping,
                            tone = Pastel.Lavender,
                            title = stringResource(R.string.wh_tile_shipments),
                            subtitle = stringResource(R.string.wh_tile_shipments_sub),
                            onClick = onOpenShipments,
                            trailing = { StatusPill(home.activeShipmentsCount.toString(), PillTone.Neutral, compact = true) },
                        )
                    }
                }
                if (home.canStock) {
                    item {
                        SoftListRow(
                            icon = Icons.Rounded.Inventory2,
                            tone = Pastel.Mint,
                            title = stringResource(R.string.wh_tile_stock),
                            subtitle = stringResource(R.string.wh_tile_stock_sub),
                            onClick = onOpenStock,
                            trailing = { StatusPill(home.stockItemsCount.toString(), if (home.lowStockCount > 0) PillTone.Amber else PillTone.Lime, compact = true) },
                        )
                    }
                }
                if (home.canSuppliers) {
                    item {
                        SoftListRow(
                            icon = Icons.Rounded.Groups,
                            tone = Pastel.Peach,
                            title = stringResource(R.string.wh_tile_suppliers),
                            subtitle = stringResource(R.string.wh_tile_suppliers_sub),
                            onClick = onOpenSuppliers,
                        )
                    }
                }

                item { Spacer(Modifier.height(pageBottom())) }
            }
        }
    }
}

@Composable
private fun WarehouseImportPreviewCard(row: WarehouseImportRow, onClick: () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(
                icon = if (row.atPort) Icons.Rounded.Anchor else Icons.Rounded.DirectionsBoat,
                tone = if (row.atPort) Pastel.Amber else Pastel.Lime,
                size = 42.dp,
            )
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(row.purchaseNumber, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
                    StatusPill(stringResource(R.string.wh_step_of, row.stepIndex, row.totalSteps), if (row.status == "received") PillTone.Lime else PillTone.Amber, compact = true)
                }
                Spacer(Modifier.height(2.dp))
                Text(
                    listOfNotNull(row.supplierName, row.statusLabel.ifBlank { row.status }).joinToString(" · "),
                    style = MaterialTheme.typography.bodyMedium,
                    color = Ims.TextMuted,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                )
            }
        }
        Spacer(Modifier.height(10.dp))
        // Clean slim botanical progress bar
        Box(
            Modifier.fillMaxWidth().height(7.dp).clip(CircleShape).background(Color(0xFFEAEEEB)),
        ) {
            val fraction = (row.progressPercent.coerceIn(0, 100) / 100f).coerceAtLeast(0.06f)
            Box(
                Modifier.fillMaxWidth(fraction).height(7.dp).clip(CircleShape)
                    .background(Brush.horizontalGradient(listOf(WhPalette.BotanicalTop, WhPalette.BotanicalMid))),
            )
        }
        Spacer(Modifier.height(6.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                listOfNotNull(row.portOfLoading?.takeIf { it.isNotBlank() }, row.portOfDischarge?.takeIf { it.isNotBlank() })
                    .joinToString(" → ")
                    .ifBlank { row.companyName },
                style = MaterialTheme.typography.bodySmall,
                color = Ims.TextMuted,
                modifier = Modifier.weight(1f),
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
            )
            Text(Money.full(row.totalAmount, row.currency), style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
        }
    }
}

// ================================================================ W2: Imports List

@Composable
fun WarehouseImportsScreen(
    session: Session,
    load: suspend (filter: String, q: String) -> WarehouseImportList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenImport: (WarehouseImportRow) -> Unit,
) {
    var filter by remember { mutableStateOf("in_transit") }
    var query by remember { mutableStateOf("") }

    PageFrame(stringResource(R.string.wh_imports_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Row(
                Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                SoftChip(stringResource(R.string.wh_filter_in_transit), filter == "in_transit", onClick = { filter = "in_transit" })
                SoftChip(stringResource(R.string.wh_filter_at_port), filter == "at_port", onClick = { filter = "at_port" })
                SoftChip(stringResource(R.string.wh_filter_received), filter == "received", onClick = { filter = "received" })
                SoftChip(stringResource(R.string.wh_filter_all), filter == "all", onClick = { filter = "all" })
            }

            SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))

            Loadable(load = { load(filter, query) }, onSignedOut = onSignedOut, reloadKey = "$filter|$query") { data ->
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item {
                        BentoSummary(
                            value = data.inTransitCount.toString(),
                            label = stringResource(R.string.wh_in_transit),
                            icon = Icons.Rounded.DirectionsBoat,
                            modifier = Modifier.padding(top = 4.dp),
                            stats = listOf(
                                BentoStat(data.atPortCount.toString(), stringResource(R.string.wh_at_port), Icons.Rounded.Anchor, Pastel.Amber) { filter = "at_port" },
                                BentoStat(data.receivedCount.toString(), stringResource(R.string.wh_filter_received), Icons.Rounded.CheckCircle, Pastel.Mint) { filter = "received" },
                                BentoStat(data.totalCount.toString(), stringResource(R.string.wh_filter_all), Icons.Rounded.ReceiptLong, Pastel.Sky) { filter = "all" },
                            ),
                        )
                    }
                    if (data.items.isEmpty()) item { SoftEmpty() }
                    items(data.items, key = { "${it.companyId}-${it.id}" }) { row ->
                        WarehouseImportPreviewCard(row) { onOpenImport(row) }
                    }
                    item { Spacer(Modifier.height(pageBottom())) }
                }
            }
        }
    }
}

// ================================================================ W2: Import Detail (Owner-Approved Executive Journey Map)

@Composable
fun WarehouseImportDetailScreen(
    session: Session,
    load: suspend () -> WarehouseImportDetail,
    onAdvance: suspend (status: String, note: String?) -> WarehouseImportDetail,
    onDownloadDoc: suspend (type: String) -> File,
    onOpenLc: (companyId: Long, lcId: Long) -> Unit,
    onOpenLandedCost: (companyId: Long, lcId: Long) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var selectedTab by remember { mutableIntStateOf(0) } // 0 = Journey, 1 = LC & Docs, 2 = Landed Cost
    var showDetails by remember { mutableStateOf(false) }
    var focusedStep by remember { mutableStateOf<Int?>(null) }
    var confirmAdvance by remember { mutableStateOf<Choice?>(null) }
    var confirmCancel by remember { mutableStateOf(false) }
    val pdfOpener = rememberWhPdfOpener()

    WarehouseJourneyBackground {
        Loadable(load = load, onSignedOut = onSignedOut, reloadKey = reload) { detail ->
            val activeStepNum = (focusedStep ?: detail.stepIndex).coerceIn(1, detail.totalSteps.coerceAtLeast(1))
            val hasFloatingBar = detail.canUpdate && detail.nextStatus != null

            Box(Modifier.fillMaxSize().safeDrawingPadding()) {
                Column(Modifier.fillMaxSize()) {
                    // Header row matching approved reference: circular frosted Back + optional Sample + Docs jump
                    Row(
                        Modifier.fillMaxWidth().padding(horizontal = 18.dp, vertical = 10.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        GlassIconButton(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.back), onBack)
                        Spacer(Modifier.weight(1f))
                        if (session.sample) {
                            SampleBadge(stringResource(R.string.sample_badge))
                            Spacer(Modifier.width(8.dp))
                        }
                        GlassIconButton(Icons.Rounded.Description, stringResource(R.string.wh_tab_lc_docs), onClick = { selectedTab = 1 })
                    }

                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 18.dp),
                        verticalArrangement = Arrangement.spacedBy(14.dp),
                    ) {
                        // 1. Botanical Lime-to-Emerald Hero Progress Card (approved design)
                        item {
                            WarehouseHeroProgressCard(detail)
                        }

                        // 2. Three Frosted Pill Tabs: Journey | LC & Docs | Landed Cost
                        item {
                            Row(
                                Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.spacedBy(10.dp),
                            ) {
                                WhPillTab(stringResource(R.string.wh_tab_journey), selectedTab == 0, Modifier.weight(1f)) { selectedTab = 0 }
                                WhPillTab(stringResource(R.string.wh_tab_lc_docs), selectedTab == 1, Modifier.weight(1f)) { selectedTab = 1 }
                                WhPillTab(stringResource(R.string.wh_tab_landed_cost), selectedTab == 2, Modifier.weight(1f)) { selectedTab = 2 }
                            }
                        }

                        // 3. Tab body
                        when (selectedTab) {
                            0 -> {
                                item {
                                    WarehouseEditorialJourneyStepper(
                                        detail = detail,
                                        activeStepNum = activeStepNum,
                                        showDetails = showDetails,
                                        onSelectStep = { focusedStep = it },
                                        onToggleDetails = { showDetails = !showDetails },
                                    )
                                }
                                if (showDetails) {
                                    item {
                                        WarehouseImportDetailsPanel(
                                            detail = detail,
                                            onCancelClick = if (detail.canCancel) { { confirmCancel = true } } else null,
                                        )
                                    }
                                }
                            }
                            1 -> {
                                item {
                                    WarehouseDocsAndLcPanel(
                                        detail = detail,
                                        pdfOpener = pdfOpener,
                                        onDownloadDoc = onDownloadDoc,
                                        onOpenLc = onOpenLc,
                                    )
                                }
                            }
                            2 -> {
                                item {
                                    WarehouseImportCostsPanel(
                                        detail = detail,
                                        onOpenLandedCost = onOpenLandedCost,
                                    )
                                }
                            }
                        }

                        item { Spacer(Modifier.height(if (hasFloatingBar) 96.dp else 28.dp)) }
                    }
                }

                // 4. Floating Bottom Advance Pill Bar (matching approved design)
                if (hasFloatingBar) {
                    val next = detail.nextStatus!!
                    WarehouseAdvancePillBar(
                        label = stringResource(R.string.wh_advance_to, shortStepLabel(next.key, next.label)),
                        icon = stepIcon(next.key, detail.transportMode),
                        onClick = { confirmAdvance = next },
                        modifier = Modifier.align(Alignment.BottomCenter).padding(horizontal = 18.dp, vertical = 12.dp),
                    )
                }
            }

            // Advance confirmation dialog with optional note
            confirmAdvance?.let { target ->
                AdvanceImportDialog(
                    target = target,
                    isFinalReceive = target.key == "received",
                    onDismiss = { confirmAdvance = null },
                    onConfirm = { note ->
                        onAdvance(target.key, note)
                        confirmAdvance = null
                        focusedStep = null
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            // Cancel purchase confirmation dialog
            if (confirmCancel) {
                CancelImportDialog(
                    onDismiss = { confirmCancel = false },
                    onConfirm = {
                        onAdvance("cancelled", null)
                        confirmCancel = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }
        }
    }
    pdfOpener.ErrorDialog()
}

@Composable
private fun WarehouseJourneyBackground(content: @Composable BoxScope.() -> Unit) {
    Box(
        Modifier
            .fillMaxSize()
            .background(WhPalette.Bg)
            .drawBehind {
                val w = size.width
                // Dreamy soft botanical lime glow in top-right (matching approved reference)
                drawCircle(
                    brush = Brush.radialGradient(
                        listOf(
                            WhPalette.BotanicalTop.copy(alpha = 0.45f),
                            WhPalette.BotanicalBright.copy(alpha = 0.16f),
                            Color.Transparent,
                        ),
                        center = Offset(w * 0.85f, w * 0.06f),
                        radius = w * 0.88f,
                    ),
                    radius = w * 0.88f,
                    center = Offset(w * 0.85f, w * 0.06f),
                )
            },
        content = content,
    )
}

@Composable
private fun WarehouseHeroProgressCard(detail: WarehouseImportDetail) {
    val modeLabel = if (detail.transportMode.equals("air", ignoreCase = true)) {
        stringResource(R.string.wh_air_import)
    } else {
        stringResource(R.string.wh_sea_import)
    }
    val pct = detail.progressPercent.coerceIn(0, 100)
    val fraction = (pct / 100f).coerceIn(0.04f, 1f)
    val shape = RoundedCornerShape(24.dp)

    Box(
        Modifier
            .fillMaxWidth()
            .shadow(14.dp, shape, ambientColor = WhPalette.BotanicalMid.copy(alpha = 0.35f), spotColor = WhPalette.BotanicalDeep.copy(alpha = 0.30f))
            .clip(shape)
            .background(
                Brush.linearGradient(
                    colors = listOf(WhPalette.BotanicalTop, WhPalette.BotanicalMid, WhPalette.BotanicalDeep),
                    start = Offset(0f, 0f),
                    end = Offset(600f, 520f),
                ),
            )
            .drawBehind {
                // Soft wave sheen across the emerald card
                drawCircle(
                    Brush.radialGradient(listOf(Color.White.copy(alpha = 0.24f), Color.Transparent), center = Offset(size.width * 0.18f, 0f), radius = size.width * 0.55f),
                    radius = size.width * 0.55f,
                    center = Offset(size.width * 0.18f, 0f),
                )
            }
            .border(1.dp, Color.White.copy(alpha = 0.35f), shape)
            .padding(horizontal = 20.dp, vertical = 18.dp),
    ) {
        Column(Modifier.fillMaxWidth()) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(
                        "${detail.purchaseNumber} · $modeLabel",
                        color = Color.White.copy(alpha = 0.94f),
                        fontSize = 15.sp,
                        fontWeight = FontWeight.SemiBold,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                    Spacer(Modifier.height(6.dp))
                    Text(
                        "$pct%",
                        color = Color.White,
                        fontSize = 34.sp,
                        fontWeight = FontWeight.ExtraBold,
                    )
                }
                // Translucent frosted glass ship/plane orb on right
                Box(
                    Modifier
                        .size(56.dp)
                        .clip(CircleShape)
                        .background(Color.White.copy(alpha = 0.18f))
                        .border(1.2.dp, Color.White.copy(alpha = 0.45f), CircleShape),
                    contentAlignment = Alignment.Center,
                ) {
                    Icon(
                        imageVector = if (detail.transportMode.equals("air", true)) Icons.Rounded.Flight else Icons.Rounded.DirectionsBoat,
                        contentDescription = null,
                        tint = Color.White,
                        modifier = Modifier.size(28.dp),
                    )
                }
            }

            Spacer(Modifier.height(14.dp))

            // Glowing luminous progress slider bar with white circular handle
            Canvas(Modifier.fillMaxWidth().height(22.dp)) {
                val trackY = size.height / 2f
                val trackH = 8.dp.toPx()
                val knobR = 9.dp.toPx()
                val usableW = size.width - knobR * 2f
                val knobX = knobR + usableW * fraction

                // Trough
                drawRoundRect(
                    color = Color.Black.copy(alpha = 0.22f),
                    topLeft = Offset(0f, trackY - trackH / 2f),
                    size = Size(size.width, trackH),
                    cornerRadius = CornerRadius(trackH, trackH),
                )
                // Glowing lime filled track
                drawRoundRect(
                    brush = Brush.horizontalGradient(listOf(WhPalette.TrackGlow, Color.White.copy(alpha = 0.95f))),
                    topLeft = Offset(0f, trackY - trackH / 2f),
                    size = Size(knobX, trackH),
                    cornerRadius = CornerRadius(trackH, trackH),
                )
                // Soft halo around white slider handle
                drawCircle(Color.White.copy(alpha = 0.35f), radius = knobR * 1.5f, center = Offset(knobX, trackY))
                drawCircle(Color.White, radius = knobR, center = Offset(knobX, trackY))
            }
        }
    }
}

@Composable
private fun WhPillTab(text: String, selected: Boolean, modifier: Modifier = Modifier, onClick: () -> Unit) {
    Box(
        modifier
            .height(42.dp)
            .shadow(
                elevation = if (selected) 8.dp else 3.dp,
                shape = CircleShape,
                ambientColor = if (selected) WhPalette.BotanicalMid.copy(alpha = 0.4f) else Soft.Shadow.copy(alpha = 0.14f),
                spotColor = if (selected) WhPalette.BotanicalDeep.copy(alpha = 0.3f) else Soft.Shadow.copy(alpha = 0.10f),
            )
            .clip(CircleShape)
            .background(
                if (selected) Brush.verticalGradient(listOf(WhPalette.BotanicalBright, WhPalette.BotanicalMid))
                else Brush.verticalGradient(listOf(Color.White, Color(0xFFF6F8F7))),
            )
            .border(1.dp, if (selected) Color.White.copy(alpha = 0.35f) else Color.White, CircleShape)
            .pressable(onClick)
            .padding(horizontal = 8.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(
            text = text,
            color = if (selected) Color.White else Ims.Ink,
            fontSize = 13.5.sp,
            fontWeight = if (selected) FontWeight.Bold else FontWeight.SemiBold,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
    }
}

@Composable
private fun WarehouseEditorialJourneyStepper(
    detail: WarehouseImportDetail,
    activeStepNum: Int,
    showDetails: Boolean,
    onSelectStep: (Int) -> Unit,
    onToggleDetails: () -> Unit,
) {
    val flow = detail.flow
    if (flow.isEmpty()) return

    Column(Modifier.fillMaxWidth().padding(top = 4.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
        flow.forEachIndexed { idx, step ->
            val isExpanded = step.stepNumber == activeStepNum
            val numText = step.stepNumber.toString().padStart(2, '0')
            val shortTitle = shortStepLabel(step.key, step.label)

            if (isExpanded) {
                // Active / Expanded editorial stage block with inline route map
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.Top) {
                    // Left stem column
                    Column(
                        Modifier.width(20.dp).padding(top = 18.dp),
                        horizontalAlignment = Alignment.CenterHorizontally,
                    ) {
                        Box(
                            Modifier
                                .size(9.dp)
                                .clip(CircleShape)
                                .background(WhPalette.StageGreen),
                        )
                        if (idx < flow.lastIndex) {
                            Box(
                                Modifier
                                    .width(1.5.dp)
                                    .height(216.dp)
                                    .background(WhPalette.StemGrey),
                            )
                        }
                    }

                    Column(Modifier.weight(1f)) {
                        Row(
                            Modifier.fillMaxWidth(),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Text(
                                text = numText,
                                color = WhPalette.StageGreen,
                                fontSize = 38.sp,
                                fontWeight = FontWeight.ExtraBold,
                            )
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(
                                    text = shortTitle,
                                    color = Ims.Ink,
                                    fontSize = 19.sp,
                                    fontWeight = FontWeight.Bold,
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis,
                                )
                                Text(
                                    text = stringResource(R.string.wh_step_fraction, detail.totalSteps),
                                    color = Ims.TextMuted,
                                    fontSize = 13.sp,
                                )
                            }
                            Spacer(Modifier.width(8.dp))
                            // Sleek frosted white "View Details >" pill
                            Row(
                                Modifier
                                    .shadow(6.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.18f), spotColor = Soft.Shadow.copy(alpha = 0.14f))
                                    .clip(CircleShape)
                                    .background(Color.White)
                                    .border(1.dp, Color(0xFFEAEEEB), CircleShape)
                                    .pressable(onToggleDetails)
                                    .padding(horizontal = 12.dp, vertical = 8.dp),
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Text(
                                    text = stringResource(if (showDetails) R.string.wh_hide_details else R.string.wh_view_details),
                                    color = Ims.Ink,
                                    fontSize = 12.5.sp,
                                    fontWeight = FontWeight.SemiBold,
                                )
                                Spacer(Modifier.width(2.dp))
                                Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(16.dp))
                            }
                        }

                        Spacer(Modifier.height(10.dp))

                        // Embedded Minimalist Route Map Card (China -> Chattogram -> Dhaka)
                        WarehouseInlineRouteMapCard(detail = detail, step = step)
                        Spacer(Modifier.height(8.dp))
                    }
                }
            } else {
                // Compact muted editorial row (03 China Port, 05 Port Unload, ...)
                Row(
                    Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(14.dp))
                        .pressable { onSelectStep(step.stepNumber) }
                        .padding(vertical = 6.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Box(Modifier.width(20.dp), contentAlignment = Alignment.Center) {
                        Box(
                            Modifier
                                .size(6.dp)
                                .clip(CircleShape)
                                .background(if (step.done) WhPalette.StageGreen.copy(alpha = 0.55f) else WhPalette.StemGrey),
                        )
                    }
                    Text(
                        text = numText,
                        color = if (step.done) WhPalette.StageGreen.copy(alpha = 0.65f) else WhPalette.StageMuted,
                        fontSize = 24.sp,
                        fontWeight = FontWeight.Bold,
                    )
                    Spacer(Modifier.width(12.dp))
                    Text(
                        text = shortTitle,
                        color = if (step.done) Ims.Ink.copy(alpha = 0.72f) else Ims.TextMuted,
                        fontSize = 15.5.sp,
                        fontWeight = if (step.current) FontWeight.Bold else FontWeight.Medium,
                        modifier = Modifier.weight(1f),
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                    if (step.done) {
                        Icon(Icons.Rounded.CheckCircle, contentDescription = null, tint = WhPalette.StageGreen.copy(alpha = 0.75f), modifier = Modifier.size(17.dp))
                    }
                }
            }
        }
    }
}

/**
 * Minimalist executive cartographic route map card embedded directly inside the active
 * journey step (matching docs/mobile-app/references/warehouse-journey-approved.jpg).
 * Adapts origin/destination labels and transit vehicle icon cleanly across all 8 steps.
 */
@Composable
private fun WarehouseInlineRouteMapCard(detail: WarehouseImportDetail, step: WarehouseFlowStep) {
    val isInlandLeg = step.stepNumber >= 6
    val originLabel = when {
        step.stepNumber <= 2 -> stringResource(R.string.wh_map_china_factory)
        isInlandLeg -> stringResource(R.string.wh_map_ctg_port)
        else -> detail.portOfLoading?.takeIf { it.isNotBlank() }?.let { compactPortName(it) } ?: stringResource(R.string.wh_map_china_port)
    }
    val destLabel = when {
        step.stepNumber <= 2 -> detail.portOfLoading?.takeIf { it.isNotBlank() }?.let { compactPortName(it) } ?: stringResource(R.string.wh_map_china_port)
        isInlandLeg -> detail.warehouseName?.takeIf { it.isNotBlank() } ?: stringResource(R.string.wh_map_dhaka_wh)
        else -> detail.portOfDischarge?.takeIf { it.isNotBlank() }?.let { compactPortName(it) } ?: stringResource(R.string.wh_map_ctg_port)
    }
    val legProgress = when (step.stepNumber) {
        1 -> 0.15f
        2 -> 0.65f
        3 -> 0.35f
        4 -> 0.88f
        5 -> 0.96f
        6 -> 0.55f
        7 -> 0.88f
        else -> 1.0f
    }
    val shape = RoundedCornerShape(20.dp)

    Box(
        Modifier
            .fillMaxWidth()
            .height(176.dp)
            .shadow(8.dp, shape, ambientColor = Soft.Shadow.copy(alpha = 0.14f), spotColor = Soft.Shadow.copy(alpha = 0.10f))
            .clip(shape)
            .background(WhPalette.MapSea)
            .border(1.dp, WhPalette.MapBorder, shape),
    ) {
        // Minimalist cartographic landmass silhouettes + dashed curved green route + glowing pins
        Canvas(Modifier.fillMaxSize()) {
            val w = size.width
            val h = size.height

            // Stylized clean landmass silhouettes (China / SE Asia top-right, Bengal landmass left-bottom)
            val eastAsia = Path().apply {
                moveTo(w * 0.48f, 0f)
                lineTo(w, 0f)
                lineTo(w, h * 0.52f)
                cubicTo(w * 0.84f, h * 0.46f, w * 0.72f, h * 0.55f, w * 0.60f, h * 0.40f)
                cubicTo(w * 0.52f, h * 0.30f, w * 0.54f, h * 0.14f, w * 0.48f, 0f)
                close()
            }
            val southAsia = Path().apply {
                moveTo(0f, h * 0.12f)
                cubicTo(w * 0.24f, h * 0.10f, w * 0.42f, h * 0.32f, w * 0.46f, h * 0.58f)
                cubicTo(w * 0.49f, h * 0.78f, w * 0.36f, h * 0.94f, w * 0.20f, h)
                lineTo(0f, h)
                close()
            }
            val islands = Path().apply {
                moveTo(w * 0.64f, h * 0.76f)
                cubicTo(w * 0.76f, h * 0.70f, w * 0.90f, h * 0.78f, w * 0.96f, h * 0.92f)
                lineTo(w * 0.70f, h)
                close()
            }
            drawPath(eastAsia, color = WhPalette.MapLand)
            drawPath(southAsia, color = WhPalette.MapLand)
            drawPath(islands, color = WhPalette.MapLand.copy(alpha = 0.85f))

            // Subtle latitude / grid hairlines for executive map polish
            drawLine(Color.White.copy(alpha = 0.45f), Offset(0f, h * 0.33f), Offset(w, h * 0.33f), strokeWidth = 1.dp.toPx())
            drawLine(Color.White.copy(alpha = 0.45f), Offset(0f, h * 0.66f), Offset(w, h * 0.66f), strokeWidth = 1.dp.toPx())

            val origin = Offset(w * 0.64f, h * 0.20f)
            val dest = Offset(w * 0.30f, h * 0.78f)
            val ctrl1 = Offset(w * 0.80f, h * 0.54f)
            val ctrl2 = Offset(w * 0.44f, h * 0.60f)

            val route = Path().apply {
                moveTo(origin.x, origin.y)
                cubicTo(ctrl1.x, ctrl1.y, ctrl2.x, ctrl2.y, dest.x, dest.y)
            }
            // Soft outer glow behind route
            drawPath(
                path = route,
                color = WhPalette.BotanicalTop.copy(alpha = 0.25f),
                style = Stroke(width = 7.dp.toPx(), cap = StrokeCap.Round),
            )
            // Crisp dashed botanical green route curve
            drawPath(
                path = route,
                color = WhPalette.BotanicalMid,
                style = Stroke(
                    width = 2.6.dp.toPx(),
                    cap = StrokeCap.Round,
                    pathEffect = PathEffect.dashPathEffect(floatArrayOf(12f, 10f), 0f),
                ),
            )

            // Glowing green halos at origin & destination pins
            drawCircle(
                Brush.radialGradient(listOf(WhPalette.BotanicalTop.copy(alpha = 0.55f), Color.Transparent), center = origin, radius = 26.dp.toPx()),
                radius = 26.dp.toPx(),
                center = origin,
            )
            drawCircle(
                Brush.radialGradient(listOf(WhPalette.BotanicalTop.copy(alpha = 0.55f), Color.Transparent), center = dest, radius = 26.dp.toPx()),
                radius = 26.dp.toPx(),
                center = dest,
            )
        }

        // Origin pill (top-right)
        WhMapPinPill(
            label = originLabel,
            modifier = Modifier.align(Alignment.TopEnd).padding(top = 18.dp, end = 24.dp),
        )

        // Live transit icon marker (ship / truck / plane) in center
        Box(
            Modifier
                .align(Alignment.Center)
                .padding(bottom = 14.dp, end = if (legProgress > 0.6f) 24.dp else 0.dp)
                .shadow(6.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.22f))
                .clip(CircleShape)
                .background(Color(0xFF1F2B30))
                .border(2.dp, Color.White, CircleShape)
                .padding(8.dp),
        ) {
            Icon(
                imageVector = stepIcon(step.key, detail.transportMode),
                contentDescription = null,
                tint = WhPalette.TrackGlow,
                modifier = Modifier.size(18.dp),
            )
        }

        // Destination pill (bottom-left)
        WhMapPinPill(
            label = destLabel,
            modifier = Modifier.align(Alignment.BottomStart).padding(bottom = 18.dp, start = 22.dp),
        )
    }
}

@Composable
private fun WhMapPinPill(label: String, modifier: Modifier = Modifier) {
    Row(
        modifier
            .shadow(6.dp, CircleShape, ambientColor = WhPalette.BotanicalMid.copy(alpha = 0.25f))
            .clip(CircleShape)
            .background(Color.White.copy(alpha = 0.94f))
            .border(1.dp, Color.White, CircleShape)
            .padding(start = 7.dp, end = 12.dp, top = 5.dp, bottom = 5.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            Modifier.size(14.dp).clip(CircleShape).background(WhPalette.BotanicalMid),
            contentAlignment = Alignment.Center,
        ) {
            Box(Modifier.size(5.dp).clip(CircleShape).background(Color.White))
        }
        Spacer(Modifier.width(6.dp))
        Text(label, color = Ims.Ink, fontSize = 12.sp, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun WarehouseAdvancePillBar(label: String, icon: ImageVector, onClick: () -> Unit, modifier: Modifier = Modifier) {
    Row(
        modifier
            .fillMaxWidth()
            .navigationBarsPadding()
            .height(64.dp)
            .shadow(16.dp, CircleShape, ambientColor = WhPalette.BotanicalDeep.copy(alpha = 0.22f), spotColor = Soft.Shadow.copy(alpha = 0.22f))
            .clip(CircleShape)
            .background(Brush.verticalGradient(listOf(Color.White, Color(0xFFF6F9F7))))
            .border(1.2.dp, Color.White, CircleShape)
            .pressable(onClick)
            .padding(start = 8.dp, end = 18.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            Modifier
                .size(48.dp)
                .shadow(8.dp, CircleShape, ambientColor = WhPalette.BotanicalMid, spotColor = WhPalette.BotanicalDeep)
                .clip(CircleShape)
                .background(Brush.linearGradient(listOf(WhPalette.BotanicalTop, WhPalette.BotanicalMid))),
            contentAlignment = Alignment.Center,
        ) {
            Icon(icon, contentDescription = null, tint = Color.White, modifier = Modifier.size(24.dp))
        }
        Spacer(Modifier.width(14.dp))
        Text(
            text = label,
            color = Ims.Ink,
            fontSize = 16.sp,
            fontWeight = FontWeight.Bold,
            modifier = Modifier.weight(1f),
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
        Icon(Icons.Rounded.KeyboardDoubleArrowRight, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(24.dp))
    }
}

@Composable
private fun WarehouseImportDetailsPanel(detail: WarehouseImportDetail, onCancelClick: (() -> Unit)?) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        // Supplier & Money summary
        BentoCard(Modifier.fillMaxWidth()) {
            Text(stringResource(R.string.wh_money_section), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            WhKeyValueRow(stringResource(R.string.wh_tile_suppliers), detail.supplierName)
            detail.warehouseName?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_tile_stock), it) }
            WhKeyValueRow(stringResource(R.string.wh_subtotal), Money.full(detail.subtotal, detail.currency))
            WhKeyValueRow(stringResource(R.string.wh_china_bd_costs), Money.full(detail.chinaToBdCosts, detail.currency))
            WhKeyValueRow(stringResource(R.string.wh_total), Money.full(detail.totalAmount, detail.currency), bold = true)
            WhKeyValueRow(stringResource(R.string.wh_paid), Money.full(detail.paidAmount, detail.currency))
            WhKeyValueRow(stringResource(R.string.wh_due), Money.full(detail.dueAmount, detail.currency), bold = true)
        }

        // Items
        if (detail.items.isNotEmpty()) {
            BentoCard(Modifier.fillMaxWidth()) {
                Text(stringResource(R.string.wh_items_section), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                Spacer(Modifier.height(8.dp))
                detail.items.forEachIndexed { idx, item ->
                    if (idx > 0) HorizontalDivider(Modifier.padding(vertical = 6.dp), color = Soft.Rim)
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(item.name, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                            Text(
                                listOfNotNull(item.sku, "× ${item.quantity}").joinToString(" · "),
                                style = MaterialTheme.typography.bodySmall,
                                color = Ims.TextMuted,
                            )
                        }
                        Text(Money.full(item.landedUnitCost, detail.currency), fontWeight = FontWeight.Bold, color = Ims.Ink)
                    }
                }
            }
        }

        // Status history
        BentoCard(Modifier.fillMaxWidth()) {
            Text(stringResource(R.string.wh_history_section), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            if (detail.history.isEmpty()) {
                Text(stringResource(R.string.wh_no_history), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
            } else {
                detail.history.forEachIndexed { idx, h ->
                    if (idx > 0) HorizontalDivider(Modifier.padding(vertical = 6.dp), color = Soft.Rim)
                    Text(
                        listOfNotNull(h.fromLabel, h.toLabel).joinToString(" → "),
                        fontWeight = FontWeight.SemiBold,
                        color = Ims.Ink,
                    )
                    if (!h.note.isNullOrBlank()) {
                        Text(h.note, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                    }
                    Text(
                        listOfNotNull(h.changedBy, h.createdAt).joinToString(" · "),
                        style = MaterialTheme.typography.bodySmall,
                        color = Ims.TextMuted,
                    )
                }
            }
        }

        if (onCancelClick != null) {
            TintPillButton(
                text = stringResource(R.string.wh_cancel_import),
                onClick = onCancelClick,
                tone = Pastel.Rose,
                modifier = Modifier.fillMaxWidth(),
            )
        }
    }
}

@Composable
private fun WarehouseDocsAndLcPanel(
    detail: WarehouseImportDetail,
    pdfOpener: WhPdfOpener,
    onDownloadDoc: suspend (type: String) -> File,
    onOpenLc: (companyId: Long, lcId: Long) -> Unit,
) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        SoftSection(stringResource(R.string.wh_trade_docs))
        detail.documents.forEach { doc ->
            val opening = pdfOpener.openingKey() == "doc-${doc.type}"
            SoftListRow(
                icon = Icons.Rounded.Description,
                tone = if (doc.ready) Pastel.Lime else Pastel.Neutral,
                title = doc.title,
                subtitle = if (doc.ready) (doc.number ?: stringResource(R.string.wh_doc_ready)) else (doc.missingReason ?: ""),
                onClick = { pdfOpener.open("doc-${doc.type}") { onDownloadDoc(doc.type) } },
                trailing = {
                    StatusPill(
                        stringResource(if (opening) R.string.opening_document else R.string.download),
                        if (doc.ready) PillTone.Lime else PillTone.Amber,
                        compact = true,
                    )
                },
            )
        }

        SoftSection(stringResource(R.string.wh_linked_lc))
        val lc = detail.lcFile
        if (lc != null) {
            BentoCard(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    PastelBadge(Icons.Rounded.AccountBalance, Pastel.Sky, 42.dp)
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) {
                        Text(lc.lcNumber?.takeIf { it.isNotBlank() } ?: stringResource(R.string.wh_lc_not_opened), fontWeight = FontWeight.Bold, color = Ims.Ink)
                        Text(listOfNotNull(lc.lcBank, "USD ${lc.lcValueUsd}").joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                    }
                    StatusPill(lc.stageLabel, PillTone.Lime, compact = true)
                }
                Spacer(Modifier.height(10.dp))
                lc.vesselName?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_vessel), it) }
                lc.blNumber?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_bl), it) }
                lc.eta?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_eta), it) }
                Spacer(Modifier.height(10.dp))
                LimeActionButton(
                    text = stringResource(R.string.wh_open_lc_btn),
                    onClick = { onOpenLc(detail.companyId, lc.id) },
                    modifier = Modifier.fillMaxWidth(),
                    compact = true,
                )
            }
        } else {
            BentoCard(Modifier.fillMaxWidth()) {
                Text(stringResource(R.string.wh_no_lc_linked), color = Ims.TextMuted)
            }
        }

        if (detail.shipments.isNotEmpty()) {
            SoftSection(stringResource(R.string.wh_tile_shipments))
            detail.shipments.forEach { s ->
                SoftListRow(
                    icon = Icons.Rounded.LocalShipping,
                    tone = Pastel.Lavender,
                    title = s.trackingNumber,
                    subtitle = listOfNotNull(s.carrier, s.containerNumber, s.estimatedArrival?.let { "ETA $it" }).joinToString(" · "),
                    trailing = { StatusPill(s.statusLabel, PillTone.Amber, compact = true) },
                )
            }
        }
    }
}

@Composable
private fun WarehouseImportCostsPanel(
    detail: WarehouseImportDetail,
    onOpenLandedCost: (companyId: Long, lcId: Long) -> Unit,
) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        val lc = detail.lcFile
        if (lc != null && lc.canLandedCost) {
            BentoCard(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    PastelBadge(Icons.Rounded.Calculate, Pastel.Lime, 44.dp)
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) {
                        Text(stringResource(R.string.wh_landed_title), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                        Text(lc.lcNumber ?: detail.purchaseNumber, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                    }
                }
                Spacer(Modifier.height(12.dp))
                LimeActionButton(
                    text = stringResource(R.string.wh_open_landed_cost_btn),
                    onClick = { onOpenLandedCost(detail.companyId, lc.id) },
                    modifier = Modifier.fillMaxWidth(),
                    compact = true,
                )
            }
        }
        BentoCard(Modifier.fillMaxWidth()) {
            Text(stringResource(R.string.wh_money_section), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            WhKeyValueRow(stringResource(R.string.wh_subtotal), Money.full(detail.subtotal, detail.currency))
            WhKeyValueRow(stringResource(R.string.wh_china_bd_costs), Money.full(detail.chinaToBdCosts, detail.currency))
            WhKeyValueRow(stringResource(R.string.wh_total), Money.full(detail.totalAmount, detail.currency), bold = true)
            WhKeyValueRow(stringResource(R.string.wh_paid), Money.full(detail.paidAmount, detail.currency))
            WhKeyValueRow(stringResource(R.string.wh_due), Money.full(detail.dueAmount, detail.currency), bold = true)
        }
    }
}

@Composable
private fun AdvanceImportDialog(
    target: Choice,
    isFinalReceive: Boolean,
    onDismiss: () -> Unit,
    onConfirm: suspend (note: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_advance_confirm_title, target.label)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(stringResource(if (isFinalReceive) R.string.wh_advance_received_warn else R.string.wh_advance_milestone_note))
                OutlinedTextField(
                    value = note,
                    onValueChange = { note = it },
                    label = { Text(stringResource(R.string.wh_note_optional)) },
                    singleLine = false,
                    maxLines = 3,
                    modifier = Modifier.fillMaxWidth(),
                )
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = {
            TextButton(
                enabled = !busy,
                onClick = {
                    busy = true
                    error = null
                    scope.launch {
                        runCatching { onConfirm(note.trim().takeIf { it.isNotBlank() }) }
                            .onFailure {
                                if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                                else error = it
                            }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.wh_move_step_btn)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

@Composable
private fun CancelImportDialog(
    onDismiss: () -> Unit,
    onConfirm: suspend () -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_cancel_confirm_title)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.wh_cancel_confirm_body))
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = {
            TextButton(
                enabled = !busy,
                onClick = {
                    busy = true
                    error = null
                    scope.launch {
                        runCatching { onConfirm() }
                            .onFailure {
                                if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                                else error = it
                            }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.wh_cancel_import), color = Ims.Red) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.wh_keep_it)) } },
    )
}

// ================================================================ W3: LC Files List & Detail

@Composable
fun WarehouseLcListScreen(
    session: Session,
    load: suspend (stage: String, q: String) -> WarehouseLcList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenLc: (WarehouseLcRow) -> Unit,
) {
    var query by remember { mutableStateOf("") }

    PageFrame(stringResource(R.string.wh_lc_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))
            Loadable(load = { load("", query) }, onSignedOut = onSignedOut, reloadKey = query) { data ->
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item {
                        BentoSummary(
                            value = data.openCount.toString(),
                            label = stringResource(R.string.wh_open_lc),
                            icon = Icons.Rounded.AccountBalance,
                            modifier = Modifier.padding(top = 4.dp),
                            stats = listOf(
                                BentoStat(data.clearedCount.toString(), stringResource(R.string.wh_lc_cleared_count), Icons.Rounded.CheckCircle, Pastel.Mint),
                                BentoStat(data.discrepancyCount.toString(), stringResource(R.string.wh_lc_discrepancy_count), Icons.Rounded.Info, Pastel.Rose),
                            ),
                        )
                    }
                    if (data.items.isEmpty()) item { SoftEmpty() }
                    items(data.items, key = { "${it.companyId}-${it.id}" }) { row ->
                        SoftListRow(
                            icon = Icons.Rounded.AccountBalance,
                            tone = if (row.stage == "cleared") Pastel.Mint else Pastel.Sky,
                            title = row.lcNumber?.takeIf { it.isNotBlank() } ?: stringResource(R.string.wh_lc_not_opened),
                            subtitle = listOfNotNull(row.supplierName, "USD ${row.lcValueUsd}", row.stageLabel).joinToString(" · "),
                            onClick = { onOpenLc(row) },
                            trailing = { StatusPill(row.docStatusLabel, if (row.docStatus == "released") PillTone.Lime else if (row.docStatus == "discrepancy_pending") PillTone.Red else PillTone.Amber, compact = true) },
                        )
                    }
                    item { Spacer(Modifier.height(pageBottom())) }
                }
            }
        }
    }
}

@Composable
fun WarehouseLcDetailScreen(
    session: Session,
    load: suspend () -> WarehouseLcDetail,
    onNextStage: suspend () -> WarehouseLcDetail,
    onDownloadPaper: suspend (document: String) -> File,
    onOpenLandedCost: (companyId: Long, lcId: Long) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var confirmNext by remember { mutableStateOf<Choice?>(null) }
    val pdfOpener = rememberWhPdfOpener()

    PageFrame(stringResource(R.string.wh_lc_title), session, onBack) {
        Loadable(load = load, onSignedOut = onSignedOut, reloadKey = reload) { lc ->
            LazyColumn(
                Modifier.fillMaxSize().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoSummary(
                        value = lc.lcNumber?.takeIf { it.isNotBlank() } ?: stringResource(R.string.wh_lc_not_opened),
                        label = listOfNotNull(lc.supplierName, lc.stageLabel).joinToString(" · "),
                        icon = Icons.Rounded.AccountBalance,
                        modifier = Modifier.padding(top = 4.dp),
                        action = lc.nextStage?.let { next ->
                            { WhitePillButton(stringResource(R.string.wh_lc_next_stage, next.label), { confirmNext = next }) }
                        },
                        stats = listOf(
                            BentoStat("USD ${lc.lcValueUsd}", stringResource(R.string.wh_lc_value), Icons.Rounded.Payments, Pastel.Lime),
                            BentoStat(lc.docStatusLabel, stringResource(R.string.col_status), Icons.Rounded.Description, Pastel.Sky),
                        ),
                    )
                }

                // Web-only creation/editing info note (W3 requirement)
                item {
                    BentoCard(Modifier.fillMaxWidth()) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            PastelBadge(Icons.Rounded.Info, Pastel.Amber, 38.dp)
                            Spacer(Modifier.width(10.dp))
                            Text(stringResource(R.string.wh_lc_web_info), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                        }
                    }
                }

                // 6-stage progress
                item {
                    BentoCard(Modifier.fillMaxWidth()) {
                        lc.stages.forEach { st ->
                            Row(Modifier.padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                                Box(
                                    Modifier.size(10.dp).clip(CircleShape)
                                        .background(if (st.done) WhPalette.StageGreen else WhPalette.StemGrey),
                                )
                                Spacer(Modifier.width(10.dp))
                                Text(
                                    st.label,
                                    color = if (st.current) WhPalette.StageGreen else if (st.done) Ims.Ink else Ims.TextMuted,
                                    fontWeight = if (st.current) FontWeight.ExtraBold else FontWeight.Medium,
                                )
                            }
                        }
                    }
                }

                // Bank & Vessel details
                item {
                    BentoCard(Modifier.fillMaxWidth()) {
                        Text(stringResource(R.string.wh_lc_bank_info), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                        Spacer(Modifier.height(8.dp))
                        lc.lcBank?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_bank), it) }
                        WhKeyValueRow(stringResource(R.string.wh_lc_value), "USD ${lc.lcValueUsd}", bold = true)
                        lc.marginPercent?.let { WhKeyValueRow(stringResource(R.string.wh_lc_margin), "$it%") }
                        lc.vesselName?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_vessel), it) }
                        lc.blNumber?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_bl), it) }
                        lc.containerNumber?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_container), it) }
                        lc.eta?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_eta), it) }
                        if (lc.canLandedCost) {
                            Spacer(Modifier.height(10.dp))
                            LimeActionButton(
                                text = stringResource(R.string.wh_open_landed_cost_btn),
                                onClick = { onOpenLandedCost(lc.companyId, lc.id) },
                                modifier = Modifier.fillMaxWidth(),
                                compact = true,
                            )
                        }
                    }
                }

                // 5 LC PDF Papers
                item { SoftSection(stringResource(R.string.wh_lc_papers)) }
                items(lc.papers, key = { it.key }) { paper ->
                    val opening = pdfOpener.openingKey() == "lc-${paper.key}"
                    SoftListRow(
                        icon = Icons.Rounded.Description,
                        tone = if (paper.ready) Pastel.Lime else Pastel.Amber,
                        title = paper.title,
                        subtitle = if (paper.ready) stringResource(R.string.wh_doc_ready) else stringResource(R.string.wh_lc_missing, paper.missing.joinToString(", ")),
                        subtitleLines = 3,
                        onClick = { pdfOpener.open("lc-${paper.key}") { onDownloadPaper(paper.key) } },
                        trailing = {
                            StatusPill(
                                stringResource(if (opening) R.string.opening_document else R.string.download),
                                if (paper.ready) PillTone.Lime else PillTone.Amber,
                                compact = true,
                            )
                        },
                    )
                }

                item { Spacer(Modifier.height(pageBottom())) }
            }

            confirmNext?.let { next ->
                SimpleConfirmDialog(
                    title = stringResource(R.string.wh_lc_next_stage_confirm, next.label),
                    body = lc.lcNumber ?: lc.purchaseNumber,
                    confirmLabel = stringResource(R.string.wh_move_step_btn),
                    onDismiss = { confirmNext = null },
                    onConfirm = {
                        onNextStage()
                        confirmNext = null
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }
        }
    }
    pdfOpener.ErrorDialog()
}

// ================================================================ W5: Landed Cost Worksheet

@Composable
fun WarehouseLandedCostScreen(
    session: Session,
    load: suspend () -> WarehouseLandedCost,
    onAddLine: suspend (AddLandedCostLineRequest) -> WarehouseLandedCost,
    onDeleteLine: suspend (lineId: Long) -> WarehouseLandedCost,
    onApplyToStock: suspend () -> WarehouseLandedCost,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var showAdd by remember { mutableStateOf(false) }
    var deleteTarget by remember { mutableStateOf<WarehouseLandedCostLine?>(null) }
    var confirmApply by remember { mutableStateOf(false) }

    PageFrame(stringResource(R.string.wh_landed_title), session, onBack) {
        Loadable(load = load, onSignedOut = onSignedOut, reloadKey = reload) { sheet ->
            LazyColumn(
                Modifier.fillMaxSize().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoSummary(
                        value = Money.full(sheet.total, sheet.currency),
                        label = listOfNotNull(sheet.lcNumber ?: sheet.purchaseNumber, sheet.supplierName).joinToString(" · "),
                        icon = Icons.Rounded.Calculate,
                        modifier = Modifier.padding(top = 4.dp),
                        action = { WhitePillButton(stringResource(R.string.wh_landed_add_cost), { showAdd = true }, icon = Icons.Rounded.Add) },
                        stats = listOf(
                            BentoStat(Money.full(sheet.goodsBdt, sheet.currency), stringResource(R.string.wh_landed_goods), Icons.Rounded.Store, Pastel.Sky),
                            BentoStat(Money.full(sheet.costs, sheet.currency), stringResource(R.string.wh_landed_costs), Icons.Rounded.ReceiptLong, Pastel.Amber),
                        ),
                    )
                }

                if (!sheet.appliedAt.isNullOrBlank()) {
                    item {
                        BentoCard(Modifier.fillMaxWidth()) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                PastelBadge(Icons.Rounded.CheckCircle, Pastel.Mint, 36.dp)
                                Spacer(Modifier.width(10.dp))
                                Text(stringResource(R.string.wh_landed_applied_badge, sheet.appliedAt), color = Ims.Ink, fontWeight = FontWeight.SemiBold)
                            }
                        }
                    }
                }

                // Cost lines
                item { SoftSection(stringResource(R.string.wh_landed_cost_lines)) }
                if (sheet.lines.isEmpty()) {
                    item { SoftEmpty() }
                } else {
                    items(sheet.lines, key = { it.id }) { line ->
                        SoftListRow(
                            icon = Icons.Rounded.ReceiptLong,
                            tone = Pastel.Amber,
                            title = line.label,
                            subtitle = listOfNotNull(line.sourceLabel, line.paidOn, line.note).joinToString(" · "),
                            trailing = {
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Text(Money.full(line.amount, sheet.currency), fontWeight = FontWeight.Bold, color = Ims.Ink)
                                    Spacer(Modifier.width(6.dp))
                                    Box(
                                        Modifier.size(34.dp).clip(CircleShape).background(Pastel.Rose.bg).pressable { deleteTarget = line },
                                        contentAlignment = Alignment.Center,
                                    ) {
                                        Icon(Icons.Rounded.DeleteOutline, contentDescription = stringResource(R.string.wh_landed_remove_btn), tint = Pastel.Rose.fg, modifier = Modifier.size(18.dp))
                                    }
                                }
                            },
                        )
                    }
                }

                // Per-item landed unit cost share
                if (sheet.items.isNotEmpty()) {
                    item { SoftSection(stringResource(R.string.wh_landed_items_share)) }
                    items(sheet.items, key = { it.product }) { item ->
                        SoftListRow(
                            icon = Icons.Rounded.Inventory2,
                            tone = Pastel.Lime,
                            title = item.product,
                            subtitle = stringResource(R.string.wh_landed_unit_line, item.quantity, item.share, Money.full(item.landedUnit, sheet.currency)),
                            trailing = { StatusPill(Money.full(item.landedUnit, sheet.currency), PillTone.Lime, compact = true) },
                        )
                    }
                }

                if (sheet.canApply) {
                    item {
                        LimeActionButton(
                            text = stringResource(R.string.wh_landed_apply_btn),
                            onClick = { confirmApply = true },
                            modifier = Modifier.fillMaxWidth().padding(top = 6.dp),
                        )
                    }
                }

                item { Spacer(Modifier.height(pageBottom())) }
            }

            if (showAdd) {
                AddLandedCostDialog(
                    sheet = sheet,
                    onDismiss = { showAdd = false },
                    onSubmit = { req ->
                        onAddLine(req)
                        showAdd = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            deleteTarget?.let { target ->
                SimpleConfirmDialog(
                    title = stringResource(R.string.wh_landed_remove_title),
                    body = "${target.label} · ${Money.full(target.amount, sheet.currency)}",
                    confirmLabel = stringResource(R.string.wh_landed_remove_btn),
                    onDismiss = { deleteTarget = null },
                    onConfirm = {
                        onDeleteLine(target.id)
                        deleteTarget = null
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            if (confirmApply) {
                val summary = sheet.items.joinToString("\n") { "• ${it.product}: ${Money.full(it.landedUnit, sheet.currency)}" }
                SimpleConfirmDialog(
                    title = stringResource(R.string.wh_landed_apply_title),
                    body = stringResource(R.string.wh_landed_apply_body, summary),
                    confirmLabel = stringResource(R.string.wh_landed_apply_btn),
                    onDismiss = { confirmApply = false },
                    onConfirm = {
                        onApplyToStock()
                        confirmApply = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }
        }
    }
}

@Composable
private fun AddLandedCostDialog(
    sheet: WarehouseLandedCost,
    onDismiss: () -> Unit,
    onSubmit: suspend (AddLandedCostLineRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    val firstKind = sheet.kindOptions.firstOrNull()
    var selectedKind by remember { mutableStateOf(firstKind?.key ?: "duty") }
    var selectedSource by remember { mutableStateOf(firstKind?.defaultSource ?: "cnf_agent") }
    var customLabel by remember { mutableStateOf("") }
    var amount by remember { mutableStateOf("") }
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_landed_add_cost)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.wh_landed_kind), fontWeight = FontWeight.Bold, color = Ims.Ink)
                sheet.kindOptions.forEach { opt ->
                    Row(
                        Modifier.fillMaxWidth().pressable {
                            selectedKind = opt.key
                            selectedSource = opt.defaultSource
                        },
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        RadioButton(selected = selectedKind == opt.key, onClick = {
                            selectedKind = opt.key
                            selectedSource = opt.defaultSource
                        })
                        Text(opt.label, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                    }
                }
                if (selectedKind == "other") {
                    OutlinedTextField(
                        value = customLabel,
                        onValueChange = { customLabel = it },
                        label = { Text(stringResource(R.string.wh_landed_custom_label)) },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                OutlinedTextField(
                    value = amount,
                    onValueChange = { amount = it },
                    label = { Text(stringResource(R.string.wh_landed_amount)) },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth(),
                )
                Text(stringResource(R.string.wh_landed_source), fontWeight = FontWeight.Bold, color = Ims.Ink)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    sheet.sourceOptions.forEach { src ->
                        SoftChip(src.label, selectedSource == src.key, onClick = { selectedSource = src.key })
                    }
                }
                OutlinedTextField(
                    value = note,
                    onValueChange = { note = it },
                    label = { Text(stringResource(R.string.wh_note_optional)) },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth(),
                )
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = {
            TextButton(
                enabled = !busy && amount.isNotBlank(),
                onClick = {
                    busy = true
                    error = null
                    scope.launch {
                        runCatching {
                            onSubmit(
                                AddLandedCostLineRequest(
                                    kind = selectedKind,
                                    label = customLabel.trim().takeIf { selectedKind == "other" && it.isNotBlank() },
                                    source = selectedSource,
                                    amount = amount.trim(),
                                    note = note.trim().takeIf { it.isNotBlank() },
                                ),
                            )
                        }.onFailure {
                            if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                            else error = it
                        }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.wh_landed_add_cost)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

// ================================================================ W4: Shipments & Containers

@Composable
fun WarehouseShipmentsScreen(
    session: Session,
    load: suspend (q: String) -> WarehouseShipmentsResponse,
    onUpdateShipment: suspend (companyId: Long, id: Long, status: String) -> Unit,
    onUpdateContainer: suspend (companyId: Long, id: Long, status: String) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var tab by remember { mutableIntStateOf(0) } // 0 = Shipments, 1 = Containers
    var query by remember { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var editShipment by remember { mutableStateOf<WarehouseShipmentRow?>(null) }
    var editContainer by remember { mutableStateOf<WarehouseContainerRow?>(null) }

    PageFrame(stringResource(R.string.wh_shipments_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                SoftChip(stringResource(R.string.wh_shipments_title), tab == 0, onClick = { tab = 0 })
                SoftChip(stringResource(R.string.wh_containers_tab), tab == 1, onClick = { tab = 1 })
            }
            SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))

            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = "$query|$reload") { data ->
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item {
                        BentoSummary(
                            value = data.activeShipmentsCount.toString(),
                            label = stringResource(R.string.wh_active_shipments),
                            icon = Icons.Rounded.LocalShipping,
                            modifier = Modifier.padding(top = 4.dp),
                            stats = listOf(
                                BentoStat(data.activeContainersCount.toString(), stringResource(R.string.wh_active_containers), Icons.Rounded.Inventory2, Pastel.Sky) { tab = 1 },
                            ),
                        )
                    }
                    if (tab == 0) {
                        if (data.shipments.isEmpty()) item { SoftEmpty() }
                        items(data.shipments, key = { "s-${it.companyId}-${it.id}" }) { s ->
                            SoftListRow(
                                icon = if (s.transportMode.equals("air", true)) Icons.Rounded.Flight else Icons.Rounded.DirectionsBoat,
                                tone = if (s.status == "received") Pastel.Mint else Pastel.Lime,
                                title = s.trackingNumber,
                                subtitle = listOfNotNull(s.purchaseNumber, s.carrier, s.estimatedArrival?.let { "ETA $it" }).joinToString(" · "),
                                onClick = if (data.canUpdate) { { editShipment = s } } else null,
                                trailing = { StatusPill(s.statusLabel, if (s.status == "received") PillTone.Lime else PillTone.Amber, compact = true) },
                            )
                        }
                    } else {
                        if (data.containers.isEmpty()) item { SoftEmpty() }
                        items(data.containers, key = { "c-${it.companyId}-${it.id}" }) { c ->
                            SoftListRow(
                                icon = Icons.Rounded.Inventory2,
                                tone = if (c.status == "released") Pastel.Mint else Pastel.Sky,
                                title = c.containerNumber,
                                subtitle = listOfNotNull(c.shippingLine, listOfNotNull(c.origin, c.destination).joinToString(" → ").takeIf { it.isNotBlank() }, c.estimatedArrival?.let { "ETA $it" }).joinToString(" · "),
                                onClick = if (data.canUpdate) { { editContainer = c } } else null,
                                trailing = { StatusPill(c.statusLabel, if (c.status == "released" || c.status == "arrived") PillTone.Lime else PillTone.Amber, compact = true) },
                            )
                        }
                    }
                    item { Spacer(Modifier.height(pageBottom())) }
                }

                editShipment?.let { target ->
                    StatusPickerDialog(
                        title = target.trackingNumber,
                        current = target.status,
                        options = data.shipmentStatuses,
                        onDismiss = { editShipment = null },
                        onSelect = { newStatus ->
                            onUpdateShipment(target.companyId, target.id, newStatus)
                            editShipment = null
                            reload++
                        },
                        onSignedOut = onSignedOut,
                    )
                }

                editContainer?.let { target ->
                    StatusPickerDialog(
                        title = target.containerNumber,
                        current = target.status,
                        options = data.containerStatuses,
                        onDismiss = { editContainer = null },
                        onSelect = { newStatus ->
                            onUpdateContainer(target.companyId, target.id, newStatus)
                            editContainer = null
                            reload++
                        },
                        onSignedOut = onSignedOut,
                    )
                }
            }
        }
    }
}

@Composable
private fun StatusPickerDialog(
    title: String,
    current: String,
    options: List<Choice>,
    onDismiss: () -> Unit,
    onSelect: suspend (String) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var picked by remember { mutableStateOf(current) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text("$title · ${stringResource(R.string.wh_choose_status)}") },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState())) {
                options.forEach { opt ->
                    Row(
                        Modifier.fillMaxWidth().pressable { picked = opt.key },
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        RadioButton(selected = picked == opt.key, onClick = { picked = opt.key })
                        Text(opt.label, color = Ims.Ink)
                    }
                }
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = {
            TextButton(
                enabled = !busy,
                onClick = {
                    busy = true
                    error = null
                    scope.launch {
                        runCatching { onSelect(picked) }
                            .onFailure {
                                if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                                else error = it
                            }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.wh_update_status)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

// ================================================================ W6: Suppliers & Payments (Read-Only)

@Composable
fun WarehouseSuppliersScreen(
    session: Session,
    load: suspend (q: String) -> WarehouseSuppliersResponse,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var tab by remember { mutableIntStateOf(0) } // 0 = Suppliers, 1 = Payments
    var query by remember { mutableStateOf("") }

    PageFrame(stringResource(R.string.wh_suppliers_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                SoftChip(stringResource(R.string.wh_suppliers_title), tab == 0, onClick = { tab = 0 })
                SoftChip(stringResource(R.string.wh_payments_tab), tab == 1, onClick = { tab = 1 })
            }
            SoftSearchField(query, { query = it }, stringResource(R.string.search_hint))

            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = query) { data ->
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item {
                        BentoSummary(
                            value = Money.full(data.totalPayable, data.suppliers.firstOrNull()?.currency ?: "BDT"),
                            label = stringResource(R.string.wh_total_payable),
                            icon = Icons.Rounded.Groups,
                            modifier = Modifier.padding(top = 4.dp),
                            stats = listOf(
                                BentoStat(data.supplierCount.toString(), stringResource(R.string.wh_suppliers_title), Icons.Rounded.Store, Pastel.Peach),
                                BentoStat(data.payments.size.toString(), stringResource(R.string.wh_payments_tab), Icons.Rounded.Payments, Pastel.Mint) { tab = 1 },
                            ),
                        )
                    }
                    item {
                        BentoCard(Modifier.fillMaxWidth()) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                PastelBadge(Icons.Rounded.Info, Pastel.Neutral, 34.dp)
                                Spacer(Modifier.width(10.dp))
                                Text(stringResource(R.string.wh_readonly_note), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                            }
                        }
                    }
                    if (tab == 0) {
                        if (data.suppliers.isEmpty()) item { SoftEmpty() }
                        items(data.suppliers, key = { "sup-${it.companyId}-${it.id}" }) { sup ->
                            val hasDue = (sup.balance.toDoubleOrNull() ?: 0.0) > 0.0
                            SoftListRow(
                                icon = Icons.Rounded.Store,
                                tone = if (hasDue) Pastel.Rose else Pastel.Mint,
                                title = sup.name,
                                subtitle = listOfNotNull(sup.companyLabel, sup.phone).joinToString(" · "),
                                trailing = { StatusPill(Money.full(sup.balance, sup.currency), if (hasDue) PillTone.Red else PillTone.Lime, compact = true) },
                            )
                        }
                    } else {
                        if (data.payments.isEmpty()) item { SoftEmpty() }
                        items(data.payments, key = { "pay-${it.companyId}-${it.id}" }) { p ->
                            SoftListRow(
                                icon = Icons.Rounded.Payments,
                                tone = Pastel.Mint,
                                title = p.supplierName,
                                subtitle = listOfNotNull(p.paymentNumber, p.method, p.paymentDate, p.reference).joinToString(" · "),
                                trailing = { StatusPill(Money.full(p.amount, p.currency), PillTone.Lime, compact = true) },
                            )
                        }
                    }
                    item { Spacer(Modifier.height(pageBottom())) }
                }
            }
        }
    }
}

// ================================================================ Shared Helpers

@Composable
private fun WhKeyValueRow(label: String, value: String, bold: Boolean = false) {
    Row(Modifier.fillMaxWidth().padding(vertical = 3.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, modifier = Modifier.weight(1f))
        Spacer(Modifier.width(8.dp))
        Text(value, style = MaterialTheme.typography.bodyMedium, fontWeight = if (bold) FontWeight.Bold else FontWeight.Medium, color = Ims.Ink)
    }
}

@Composable
private fun SimpleConfirmDialog(
    title: String,
    body: String,
    confirmLabel: String,
    onDismiss: () -> Unit,
    onConfirm: suspend () -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(title) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(body)
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = {
            TextButton(
                enabled = !busy,
                onClick = {
                    busy = true
                    error = null
                    scope.launch {
                        runCatching { onConfirm() }
                            .onFailure {
                                if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                                else error = it
                            }
                        busy = false
                    }
                },
            ) { Text(confirmLabel) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

private fun shortStepLabel(key: String, fallback: String): String = when (key) {
    "china_purchased" -> "China Factory"
    "factory_pickup" -> "Factory Pickup"
    "china_port_shipped" -> "China Port"
    "chittagong_arrived" -> "Chattogram"
    "chittagong_unloaded" -> "Port Unload"
    "in_transit_to_warehouse" -> "To Warehouse"
    "warehouse_unloaded" -> "Warehouse Unload"
    "received" -> "Received"
    else -> fallback.ifBlank { key }
}

private fun compactPortName(raw: String): String =
    raw.trim().split(",").firstOrNull()?.trim()?.take(22).orEmpty().ifBlank { raw.take(22) }

private fun stepIcon(key: String, mode: String): ImageVector = when (key) {
    "china_purchased" -> Icons.Rounded.Store
    "factory_pickup", "in_transit_to_warehouse" -> Icons.Rounded.LocalShipping
    "china_port_shipped", "chittagong_arrived" -> if (mode.equals("air", true)) Icons.Rounded.Flight else Icons.Rounded.DirectionsBoat
    "chittagong_unloaded" -> Icons.Rounded.Anchor
    "warehouse_unloaded" -> Icons.Rounded.Warehouse
    "received" -> Icons.Rounded.CheckCircle
    else -> Icons.Rounded.DirectionsBoat
}
