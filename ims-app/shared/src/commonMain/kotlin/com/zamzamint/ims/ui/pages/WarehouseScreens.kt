package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ceoSized
import com.zamzamint.ims.platform.readPicked
import com.zamzamint.ims.platform.rememberFilePicker
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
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
import androidx.compose.material.icons.rounded.CalendarMonth
import androidx.compose.material.icons.rounded.Email
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Anchor
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.Calculate
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.CloudUpload
import androidx.compose.material.icons.rounded.DeleteOutline
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.DirectionsBoat
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material.icons.rounded.Flight
import androidx.compose.material.icons.rounded.Groups
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.KeyboardDoubleArrowRight
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Payments
import androidx.compose.material.icons.rounded.PhotoCamera
import androidx.compose.material.icons.rounded.ReceiptLong
import androidx.compose.material.icons.rounded.Share
import androidx.compose.material.icons.rounded.Store
import androidx.compose.material.icons.rounded.UploadFile
import androidx.compose.material.icons.rounded.Warehouse
import androidx.compose.material.icons.rounded.UnfoldMore
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ModalBottomSheet
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.Checkbox
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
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
import androidx.compose.ui.draw.alpha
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
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AddLandedCostLineRequest
import com.zamzamint.ims.data.BankLetterInfo
import com.zamzamint.ims.data.BankLetterRequest
import com.zamzamint.ims.data.EmailDraft
import com.zamzamint.ims.data.PiDetailsItem
import com.zamzamint.ims.data.PiDetailsRequest
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.CreateQuickProductRequest
import com.zamzamint.ims.data.CreateQuickSupplierRequest
import com.zamzamint.ims.data.CreateWarehouseLcRequest
import com.zamzamint.ims.data.CreateWarehousePurchaseItemRequest
import com.zamzamint.ims.data.CreateWarehousePurchaseRequest
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.UpdateImportLogisticsRequest
import com.zamzamint.ims.data.UpdateWarehouseLcRequest
import com.zamzamint.ims.data.WarehouseCompanySummary
import com.zamzamint.ims.data.WarehouseContainerRow
import com.zamzamint.ims.data.WarehouseFlowStep
import com.zamzamint.ims.data.WarehouseHome
import com.zamzamint.ims.data.WarehouseImportDetail
import com.zamzamint.ims.data.WarehouseImportList
import com.zamzamint.ims.data.WarehouseImportPaper
import com.zamzamint.ims.data.WarehouseImportRow
import com.zamzamint.ims.data.WarehouseLandedCost
import com.zamzamint.ims.data.WarehouseLandedCostLine
import com.zamzamint.ims.data.WarehouseLcAttachment
import com.zamzamint.ims.data.WarehouseLcPaper
import com.zamzamint.ims.data.WarehouseLcCreateOptions
import com.zamzamint.ims.data.WarehouseLcDetail
import com.zamzamint.ims.data.WarehouseLcList
import com.zamzamint.ims.data.WarehouseLcPurchaseOption
import com.zamzamint.ims.data.WarehouseLcRow
import com.zamzamint.ims.data.WarehouseProductOption
import com.zamzamint.ims.data.WarehousePurchaseCreateOptions
import com.zamzamint.ims.data.WarehouseShipmentRow
import com.zamzamint.ims.data.WarehouseShipmentsResponse
import com.zamzamint.ims.data.WarehouseSupplierOption
import com.zamzamint.ims.data.WarehouseSuppliersResponse
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.CompanyLogo
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.LocalBarSpace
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
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import com.zamzamint.ims.platform.IoDispatcher
import com.zamzamint.ims.platform.format
import com.zamzamint.ims.platform.nowMillis
import com.zamzamint.ims.ui.desktop.WhGrid
import com.zamzamint.ims.ui.desktop.WhNarrow
import com.zamzamint.ims.ui.desktop.WhSplit
import com.zamzamint.ims.ui.desktop.whGridItems
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.whRowColumns
import com.zamzamint.ims.ui.desktop.whSplitRowColumns
import com.zamzamint.ims.ui.desktop.DesktopBody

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

internal class WhPdfOpener(
    val open: (key: String, download: suspend () -> com.zamzamint.ims.data.DocFile) -> Unit,
    /** Android share sheet (WhatsApp, e-mail…) for the PI / PL (owner 2026-12-10). */
    val share: (key: String, download: suspend () -> com.zamzamint.ims.data.DocFile) -> Unit,
    /**
     * The phone's own mail app with the paper attached and the text written (owner 2026-12-13);
     * the person picks the account (Gmail, Outlook, work mail …) and the address there.
     */
    val email: (key: String, draft: EmailDraft?, download: suspend () -> com.zamzamint.ims.data.DocFile) -> Unit,
    val openingKey: () -> String?,
    val ErrorDialog: @Composable () -> Unit,
)

@Composable
internal fun rememberWhPdfOpener(): WhPdfOpener {
    val scope = rememberCoroutineScope()
    var opening by remember { mutableStateOf<String?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val noApp = stringResource(R.string.no_app_to_open)
    val shareTitle = stringResource(R.string.wh_share_with)
    val emailTitle = stringResource(R.string.wh_email_with)

    return WhPdfOpener(
        email = { key, draft, download ->
            if (opening == null) {
                opening = key
                scope.launch {
                    runCatching { download() }
                        .onSuccess { file ->
                            // Only mail apps (the person picks the account); else every app.
                            com.zamzamint.ims.ui.components.shareDoc(
                                file, emailTitle, noApp, com.zamzamint.ims.platform.ShareTarget.Email,
                                subject = draft?.subject.orEmpty(), text = draft?.body.orEmpty(),
                            )
                        }
                        .onFailure { error = it }
                    opening = null
                }
            }
        },
        share = { key, download ->
            if (opening == null) {
                opening = key
                scope.launch {
                    runCatching { download() }
                        .onSuccess { file -> com.zamzamint.ims.ui.components.shareDoc(file, shareTitle, noApp) }
                        .onFailure { error = it }
                    opening = null
                }
            }
        },
        open = { key, download ->
            if (opening == null) {
                opening = key
                scope.launch {
                    runCatching { download() }
                        .onSuccess { file -> com.zamzamint.ims.ui.components.openDoc(file, noApp) }
                        .onFailure { error = it }
                    opening = null
                }
            }
        },
        openingKey = { opening },
        ErrorDialog = {
            error?.let { err ->
                AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
                    onDismissRequest = { error = null },
                    text = { Text(errorText(err)) },
                    confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(R.string.ok)) } },
                )
            }
        },
    )
}

/**
 * A date is picked on a calendar, never typed (owner 2026-12-13: the CEO has no time for typing
 * dates). Shows the date as "13 Dec 2026"; the value stays YYYY-MM-DD for the server.
 */
@Composable
private fun WhDateField(label: String, value: String, onChange: (String) -> Unit, modifier: Modifier = Modifier, optional: Boolean = true) {
    val pickDate = com.zamzamint.ims.platform.rememberDatePicker { onChange(it.toString()) }
    val day = runCatching { com.zamzamint.ims.platform.time.LocalDate.parse(value.trim()) }.getOrNull()
    val shown = day?.format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d MMM yyyy")) ?: ""
    Column(modifier) {
        Box {
            OutlinedTextField(
                value = shown,
                onValueChange = {},
                readOnly = true,
                label = { Text(label) },
                placeholder = { Text(stringResource(R.string.wh_pick_date)) },
                trailingIcon = { Icon(CeoIcons.CalendarMonth, contentDescription = null, tint = WhPalette.BotanicalDeep) },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
            )
            Box(
                Modifier.matchParentSize().clip(RoundedCornerShape(8.dp)).clickable {
                    val start = day ?: com.zamzamint.ims.platform.time.LocalDate.now()
                    pickDate(start, null, null)
                },
            )
        }
        if (optional && day != null) {
            Text(
                stringResource(R.string.wh_clear_date),
                style = MaterialTheme.typography.labelMedium,
                color = Ims.TextMuted,
                modifier = Modifier.padding(top = 4.dp, start = 4.dp).clickable { onChange("") },
            )
        }
    }
}

@Composable
private fun WhInfoTip(text: String) {
    var open by remember { mutableStateOf(false) }
    GlassIconButton(CeoIcons.Info, stringResource(R.string.wh_info_title), onClick = { open = true }, size = 40.dp)
    if (open) {
        AlertDialog(
            onDismissRequest = { open = false },
            title = { Text(stringResource(R.string.wh_info_title)) },
            text = { Text(text) },
            confirmButton = { TextButton(onClick = { open = false }) { Text(stringResource(R.string.ok)) } },
        )
    }
}

/**
 * Company tabs (owner 2026-12-10: "make them stand out"): one frosted tab bar, "All" plus one tab
 * per company. The open tab is filled lime with a green edge, its name bold and its count in a
 * green bubble; the others stay calm but readable. Companies with nothing running are faded.
 */
@Composable
private fun WarehouseCompanyStrip(
    companies: List<WarehouseCompanySummary>,
    selectedCompanyId: Long?,
    onSelect: (Long?) -> Unit,
    forLc: Boolean = false,
) {
    if (companies.isEmpty()) return
    // CEO-031: the chips count imports on the way, the same number as the "on the way" card and the
    // Imports list below. Drafts are not running yet; counting them made "All 6" sit over "1 on the way".
    val totalRunning = companies.sumOf { if (forLc) it.openLcCount else it.inTransitCount }

    Row(
        Modifier
            .fillMaxWidth()
            .shadow(10.dp, RoundedCornerShape(26.dp), ambientColor = Color(0x1A1E3A12), spotColor = Color(0x1A1E3A12))
            .clip(RoundedCornerShape(26.dp))
            .background(Color.White.copy(alpha = 0.92f))
            .border(1.dp, Color(0xFFE3EAE4), RoundedCornerShape(26.dp))
            .horizontalScroll(rememberScrollState())
            .padding(5.dp),
        horizontalArrangement = Arrangement.spacedBy(4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        WhCompanyTab(
            name = stringResource(R.string.wh_all_companies),
            count = totalRunning,
            selected = selectedCompanyId == null,
            faded = false,
            leading = CeoIcons.Business,
        ) { onSelect(null) }
        companies.forEach { company ->
            val count = if (forLc) company.openLcCount else company.inTransitCount
            val selected = selectedCompanyId == company.id
            WhCompanyTab(
                name = company.name,
                count = count,
                selected = selected,
                faded = !selected && count == 0 && company.openLcCount == 0,
            ) { onSelect(company.id) }
        }
    }
}

@Composable
private fun WhCompanyTab(
    name: String,
    count: Int,
    selected: Boolean,
    faded: Boolean,
    leading: ImageVector? = null,
    onClick: () -> Unit,
) {
    val idle = stringResource(R.string.wh_company_idle)
    val countText = stringResource(R.string.wh_company_running_count, count)
    Row(
        Modifier
            .alpha(if (faded) 0.5f else 1f)
            .clip(RoundedCornerShape(21.dp))
            .background(if (selected) Color(0xFFDDF7A8) else Color.Transparent)
            .border(if (selected) 1.5.dp else 0.dp, if (selected) WhPalette.BotanicalMid else Color.Transparent, RoundedCornerShape(21.dp))
            .pressable(onClick)
            .padding(start = 14.dp, end = 8.dp, top = 9.dp, bottom = 9.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(7.dp),
    ) {
        if (leading != null) {
            Icon(leading.ceoSized(16.dp), contentDescription = null, tint = if (selected) WhPalette.BotanicalDeep else Ims.TextMuted, modifier = Modifier.size(16.dp))
        }
        Text(
            name,
            style = MaterialTheme.typography.titleSmall,
            fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold,
            color = if (selected) Ims.Ink else Ims.Ink.copy(alpha = 0.72f),
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier.widthIn(max = 150.dp),
        )
        // The count in a bubble; read out as "N running" / "No active" for TalkBack.
        Box(
            Modifier
                .semantics { contentDescription = if (count > 0) countText else idle }
                .heightIn(min = 22.dp)
                .widthIn(min = 22.dp)
                .clip(CircleShape)
                .background(
                    when {
                        selected && count > 0 -> WhPalette.BotanicalMid
                        count > 0 -> Pastel.Lime.bg
                        else -> Color(0xFFEFF2F0)
                    },
                )
                .padding(horizontal = 7.dp),
            contentAlignment = Alignment.Center,
        ) {
            Text(
                Money.digits(count.toString()),
                style = MaterialTheme.typography.labelSmall,
                fontWeight = FontWeight.Bold,
                color = when {
                    selected && count > 0 -> Color.White
                    count > 0 -> WhPalette.BotanicalDeep
                    else -> Ims.TextMuted
                },
            )
        }
    }
}

/**
 * The Warehouse's company button (owner 2026-12-13; with each company's logo like the Website
 * switch, owner 2026-12-15): one white card with the chosen company's logo, name and running
 * imports, and a soft "Change" pill; tapping it opens a white sheet with every company (logo, name,
 * what is running) to pick another one. The logo is the company's own from the ERP (Companies →
 * "Branding and Contact"), the same one the Website page shows; no logo → the initials.
 * Everything below (Stock, Purchasing and the pages inside them) belongs to this one company.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun WarehouseCompanySwitcher(
    companies: List<WarehouseCompanySummary>,
    selectedCompanyId: Long?,
    onSelect: (Long) -> Unit,
) {
    val current = companies.firstOrNull { it.id == selectedCompanyId } ?: companies.first()
    val canSwitch = companies.size > 1
    var open by remember { mutableStateOf(false) }
    val shape = RoundedCornerShape(26.dp)
    val changeText = stringResource(R.string.wh_company_change)
    Row(
        Modifier
            .fillMaxWidth()
            .shadow(10.dp, shape, ambientColor = Color(0x33202A18), spotColor = Color(0x26202A18))
            .clip(shape)
            .background(Color.White)
            .border(1.dp, Color(0xFFEDEFEA), shape)
            .then(if (canSwitch) Modifier.pressable { open = true } else Modifier)
            .semantics { contentDescription = current.name + if (canSwitch) ", $changeText" else "" }
            .padding(10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        CompanyLogo(current.name, current.logoUrl, 52.dp)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(stringResource(R.string.wh_company_label), fontSize = 12.sp, color = Ims.TextMuted, fontWeight = FontWeight.SemiBold)
            Text(current.name, fontSize = 17.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Row(verticalAlignment = Alignment.CenterVertically) {
                RunningDot(current)
                Spacer(Modifier.width(5.dp))
                Text(companyLine(current), fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        if (canSwitch) {
            Spacer(Modifier.width(8.dp))
            Row(
                Modifier.clip(CircleShape).background(Color(0xFFF3F4F0)).border(1.dp, Color(0xFFE8EBE5), CircleShape).padding(start = 13.dp, end = 9.dp, top = 9.dp, bottom = 9.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(changeText, fontSize = 14.sp, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1)
                Spacer(Modifier.width(3.dp))
                Icon(CeoIcons.UnfoldMore.ceoSized(17.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(17.dp))
            }
        }
    }

    if (open) {
        ModalBottomSheet(onDismissRequest = { open = false }, containerColor = Color.White, shape = com.zamzamint.ims.ui.components.ImsSheetShape, dragHandle = { com.zamzamint.ims.ui.components.ImsSheetHandle() }) {
            Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(start = 18.dp, end = 18.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.wh_company_pick_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.website_logo_info))
                }
                Spacer(Modifier.height(2.dp))
                companies.forEach { c ->
                    val selected = c.id == current.id
                    val rowShape = RoundedCornerShape(22.dp)
                    Row(
                        Modifier
                            .fillMaxWidth()
                            .clip(rowShape)
                            .background(Color.White)
                            .border(if (selected) 1.5.dp else 1.dp, if (selected) Ims.Lime else Color(0xFFECEFE9), rowShape)
                            .pressable { open = false; if (!selected) onSelect(c.id) }
                            .padding(12.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        CompanyLogo(c.name, c.logoUrl, 46.dp)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(c.name, fontSize = 15.sp, fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                RunningDot(c)
                                Spacer(Modifier.width(6.dp))
                                Text(companyLine(c), fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            }
                        }
                        if (selected) {
                            Box(Modifier.size(26.dp).clip(CircleShape).background(Ims.Lime), contentAlignment = Alignment.Center) {
                                Icon(CeoIcons.Check.ceoSized(17.dp), contentDescription = stringResource(R.string.website_selected), tint = Ims.Ink, modifier = Modifier.size(17.dp))
                            }
                        } else {
                            Box(Modifier.size(26.dp).clip(CircleShape).border(1.5.dp, Color(0xFFDDE1DA), CircleShape))
                        }
                    }
                }
            }
        }
    }
}

/** Green when the company has imports running, grey when nothing is running. */
@Composable
private fun RunningDot(c: WarehouseCompanySummary) {
    Box(Modifier.size(7.dp).clip(CircleShape).background(if (c.runningCount > 0 || c.openLcCount > 0) Color(0xFF3CC46B) else Color(0xFFB4B9B0)))
}

/** "2 running · 1 open LC" (or "No active") under a company's name. */
@Composable
private fun companyLine(c: WarehouseCompanySummary): String = listOfNotNull(
    if (c.runningCount > 0) stringResource(R.string.wh_company_running_count, c.runningCount) else stringResource(R.string.wh_company_idle),
    if (c.openLcCount > 0) stringResource(R.string.wh_company_open_lc, c.openLcCount) else null,
).joinToString(" · ")

/**
 * The "+" for a new purchase (owner 2026-12-10): bottom-right, above the floating bottom bar.
 * It stands in its own strip in the page colour (CEO-033): the list scrolls behind the strip
 * instead of under the button, so no row's count is ever covered. The lists end with enough
 * room to scroll their last row above it.
 */
@Composable
private fun BoxScope.WhAddFab(description: String, onClick: () -> Unit) {
    Box(
        Modifier
            .align(Alignment.BottomCenter)
            .fillMaxWidth()
            .height(LocalBarSpace.current + 94.dp)
            .background(Brush.verticalGradient(0f to Ims.PageBottom.copy(alpha = 0f), 0.2f to Ims.PageBottom, 1f to Ims.PageBottom)),
    )
    Box(
        Modifier
            .align(Alignment.BottomEnd)
            .padding(end = 20.dp, bottom = LocalBarSpace.current + 18.dp)
            .size(58.dp)
            .shadow(16.dp, CircleShape, ambientColor = Color(0x66399E22), spotColor = Color(0x66399E22))
            .clip(CircleShape)
            .background(Brush.linearGradient(listOf(WhPalette.BotanicalTop, WhPalette.BotanicalMid)))
            .border(1.dp, Color.White.copy(alpha = 0.6f), CircleShape)
            .pressable(onClick)
            .semantics { contentDescription = description },
        contentAlignment = Alignment.Center,
    ) {
        Icon(CeoIcons.Add, contentDescription = null, tint = Color.White, modifier = Modifier.size(28.dp))
    }
}

// ================================================================ W1: Warehouse Center

/**
 * Warehouse Center (owner 2026-12-11): two big doors — Stock (what is in the warehouse now)
 * and Purchasing (imports, LC, shipments, suppliers, new purchase). Kept simple for people who
 * are not used to apps: a big picture, a big name, one short line, two numbers and "Open".
 */
@Composable
fun WarehouseCenterScreen(
    session: Session,
    load: suspend (companyId: Long?) -> WarehouseHome,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenStock: (companyId: Long?) -> Unit,
    onOpenPurchasing: (companyId: Long?) -> Unit,
    onOpenSelling: (companyId: Long?) -> Unit = {},
) {
    // One company at a time (owner 2026-12-13: "All" is gone, the companies' figures cannot be added up).
    // Until a company is picked, the last one picked on this phone opens, else the first one.
    var chosenCompanyId by rememberSaveable { mutableStateOf<Long?>(null) }
    PageFrame(title = stringResource(R.string.wh_center_title), session = session, onBack = onBack) {
        Loadable(
            load = {
                val first = load(chosenCompanyId)
                if (chosenCompanyId == null && first.selectedCompanyId == null && first.companies.isNotEmpty()) {
                    val remembered = Prefs.getLong("warehouse", "company", 0L)
                    load((first.companies.firstOrNull { it.id == remembered } ?: first.companies.first()).id)
                } else first
            },
            onSignedOut = onSignedOut,
            reloadKey = chosenCompanyId ?: 0L,
        ) { home ->
            val selectedCompanyId = home.selectedCompanyId
            val canPurchasing = home.canImports || home.canLc || home.canShipments || home.canSuppliers || home.canCreatePurchase
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 4.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(16.dp),
            ) {
                if (home.companies.isNotEmpty()) {
                    WarehouseCompanySwitcher(companies = home.companies, selectedCompanyId = selectedCompanyId) { id ->
                        Prefs.putLong("warehouse", "company", id)
                        chosenCompanyId = id
                    }
                }
                // Desktop: the two doors side by side (DESKTOP-WEB-PLAN.md §4); the phone keeps one under the other.
                val doors = mutableListOf<@Composable () -> Unit>()
                if (home.canStock) doors += {
                    WarehouseDoorCard(
                        title = stringResource(R.string.wh_door_stock),
                        line = stringResource(R.string.wh_door_stock_sub),
                        art = listOf("ill_stock", "ill_warehouse"),
                        icon = CeoIcons.Inventory2,
                        glow = listOf(Color(0xFFEAF9F0), Color(0xFFF7FCF9)),
                        pills = {
                            StatusPill(stringResource(R.string.wh_door_items, home.stockItemsCount), PillTone.Lime, compact = true)
                            // CEO-031: "out of stock" apart from "running low", so neither looks bigger than what is in stock.
                            val out = home.outOfStockCount
                            val low = home.runningLowCount
                            if (out != null && low != null) {
                                if (out > 0) StatusPill(stringResource(R.string.wh_door_out, out), PillTone.Red, dot = true, compact = true)
                                if (low > 0) StatusPill(stringResource(R.string.wh_door_low, low), PillTone.Amber, dot = true, compact = true)
                            } else if (home.lowStockCount > 0) {
                                StatusPill(stringResource(R.string.wh_door_low, home.lowStockCount), PillTone.Red, dot = true, compact = true)
                            }
                        },
                        onOpen = { onOpenStock(selectedCompanyId) },
                    )
                }
                if (canPurchasing) doors += {
                    WarehouseDoorCard(
                        title = stringResource(R.string.wh_door_purchasing),
                        line = stringResource(R.string.wh_door_purchasing_sub),
                        art = listOf("ill_purchasing", "ill_documents"),
                        icon = CeoIcons.DirectionsBoat,
                        glow = listOf(Color(0xFFEAF2FF), Color(0xFFF8FBFF)),
                        pills = {
                            StatusPill(stringResource(R.string.wh_door_on_way, home.inTransitCount), PillTone.Lime, compact = true)
                            val late = home.lateCount + home.portOverdueCount
                            if (late > 0) StatusPill(stringResource(R.string.wh_door_late, late), PillTone.Amber, dot = true, compact = true)
                            else if (home.atPortCount > 0) StatusPill(stringResource(R.string.wh_door_at_port, home.atPortCount), PillTone.Neutral, compact = true)
                        },
                        onOpen = { onOpenPurchasing(selectedCompanyId) },
                    )
                }
                // Third door (owner 2026-12-24): what was sold and where from, for the same company.
                if (home.canSelling) doors += {
                    val door = home.selling
                    WarehouseDoorCard(
                        title = stringResource(R.string.wh_door_selling),
                        line = stringResource(R.string.wh_door_selling_sub),
                        art = listOf("ill_selling", "ill_website_store"),
                        icon = CeoIcons.Sell,
                        glow = listOf(Color(0xFFFFF4E8), Color(0xFFFFFBF6)),
                        pills = {
                            if (door != null) {
                                StatusPill(stringResource(R.string.wh_door_sold_today, Money.short(door.salesToday, door.currency)), PillTone.Lime, compact = true)
                                if (door.ordersToday > 0) StatusPill(stringResource(R.string.wh_door_orders_today, door.ordersToday), PillTone.Neutral, compact = true)
                                if (home.canOrders && door.waiting > 0) StatusPill(stringResource(R.string.wh_door_waiting, door.waiting), PillTone.Amber, dot = true, compact = true)
                            }
                        },
                        onOpen = { onOpenSelling(selectedCompanyId) },
                    )
                }
                // Desktop: the doors side by side (two or three); the phone keeps one under the other.
                WhGrid(doors, desktopColumns(minCell = 420.dp, max = 3), spacing = 18.dp) { it() }
                if (!home.canStock && !canPurchasing && !home.canSelling) {
                    com.zamzamint.ims.ui.components.EmptyBento(stringResource(R.string.error_no_permission))
                }
            }
        }
    }
}

/**
 * One big door: the 3D picture on the right (the dedicated one once its file is in the app,
 * else the nearest existing picture, else a soft icon), the name, one short line, the numbers
 * and a white "Open" pill. The whole card opens it.
 */
@Composable
private fun WarehouseDoorCard(
    title: String,
    line: String,
    art: List<String>,
    icon: ImageVector,
    glow: List<Color>,
    pills: @Composable () -> Unit,
    onOpen: () -> Unit,
) {
    val shape = RoundedCornerShape(30.dp)
    val artId = art.map { com.zamzamint.ims.ui.components.illustrationId(it) }.firstOrNull { it != null }
    Box(
        // Desktop: both doors stand side by side at the same height.
        Modifier.fillMaxWidth().heightIn(min = if (isDesktop()) 236.dp else 208.dp)
            .shadow(14.dp, shape, ambientColor = Color(0x2E3B5200), spotColor = Color(0x223B5200))
            .clip(shape)
            .background(Brush.linearGradient(glow))
            .border(1.dp, Color.White, shape)
            .pressable(onOpen)
            .semantics { contentDescription = title },
    ) {
        // Soft lime light behind the picture.
        Box(
            Modifier.align(Alignment.CenterEnd).padding(end = 6.dp).size(170.dp)
                .drawBehind { drawCircle(Brush.radialGradient(listOf(Ims.Lime.copy(alpha = 0.34f), Color.Transparent))) },
        )
        if (artId != null) {
            androidx.compose.foundation.Image(
                org.jetbrains.compose.resources.painterResource(artId), contentDescription = null,
                modifier = Modifier.align(Alignment.CenterEnd).padding(end = 10.dp).size(150.dp),
            )
        } else {
            Box(Modifier.align(Alignment.CenterEnd).padding(end = 30.dp)) { PastelBadge(icon, Pastel.Lime, 96.dp) }
        }
        Column(Modifier.fillMaxWidth(0.58f).padding(start = 20.dp, top = 20.dp, bottom = 18.dp)) {
            Text(title, fontSize = 28.sp, lineHeight = 32.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Spacer(Modifier.height(4.dp))
            Text(line, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis)
            Spacer(Modifier.height(12.dp))
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) { pills() }
            Spacer(Modifier.height(14.dp))
            WhitePillButton(stringResource(R.string.wh_door_open), onOpen)
        }
    }
}

// ================================================================ W1b: Purchasing (owner 2026-12-11)

/**
 * Everything about buying that used to sit on the Warehouse Center: imports in transit,
 * money in imports, active journeys, LC files, shipments, suppliers and the "+" for a new
 * purchase. Opened from the Purchasing door of the Warehouse Center.
 */

@Composable
fun WarehousePurchasingScreen(
    session: Session,
    load: suspend (companyId: Long?) -> WarehouseHome,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onCreatePurchase: (companyId: Long?) -> Unit,
    onOpenImports: (companyId: Long?) -> Unit,
    onOpenImport: (companyId: Long, purchaseId: Long) -> Unit,
    onOpenLcFiles: (companyId: Long?) -> Unit,
    onOpenShipments: (companyId: Long?) -> Unit,
    onOpenSuppliers: (companyId: Long?) -> Unit,
    initialCompanyId: Long? = null,
    /** "ক্রয় সামারি" (owner 2027-01-02): one more module row; null for someone who may not see buying prices. */
    onOpenPurchaseSummary: ((companyId: Long?) -> Unit)? = null,
) {
    var selectedCompanyId by rememberSaveable { mutableStateOf(initialCompanyId) }
    var canCreatePurchase by remember { mutableStateOf(false) }

    PageFrame(
        title = stringResource(R.string.wh_door_purchasing),
        session = session,
        onBack = onBack,
    ) {
      Box(Modifier.fillMaxSize()) {
        Loadable(load = { load(selectedCompanyId).also { canCreatePurchase = it.canCreatePurchase } }, onSignedOut = onSignedOut, reloadKey = selectedCompanyId ?: 0L) { home ->
            if (isDesktop()) {
                PurchasingDesktop(
                    home = home,
                    onCreatePurchase = if (home.canCreatePurchase) { { onCreatePurchase(selectedCompanyId) } } else null,
                    onOpenImports = { onOpenImports(selectedCompanyId) },
                    onOpenImport = onOpenImport,
                    onOpenLcFiles = { onOpenLcFiles(selectedCompanyId) },
                    onOpenShipments = { onOpenShipments(selectedCompanyId) },
                    onOpenSuppliers = { onOpenSuppliers(selectedCompanyId) },
                    onOpenPurchaseSummary = onOpenPurchaseSummary?.let { open -> { open(selectedCompanyId) } },
                )
                return@Loadable
            }
            LazyColumn(
                Modifier.fillMaxSize().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                // No company tabs here (owner 2026-12-13): the company was chosen once on the Warehouse Center.
                // The in-transit card is smaller and holds the at-port / open-LC / shipment figures inside it.
                item {
                    BentoSummary(
                        value = home.inTransitCount.toString(),
                        label = stringResource(R.string.wh_in_transit),
                        icon = CeoIcons.DirectionsBoat,
                        modifier = Modifier.padding(top = 2.dp),
                        statsInside = true,
                        action = if (home.canImports) {
                            { WhitePillButton(stringResource(R.string.wh_tile_imports), { onOpenImports(selectedCompanyId) }) }
                        } else null,
                        stats = listOf(
                            BentoStat(home.atPortCount.toString(), stringResource(R.string.wh_at_port), CeoIcons.Anchor, Pastel.Amber, onClick = if (home.canImports) { { onOpenImports(selectedCompanyId) } } else null),
                            BentoStat(home.openLcCount.toString(), stringResource(R.string.wh_open_lc), CeoIcons.AccountBalance, Pastel.Sky, onClick = if (home.canLc) { { onOpenLcFiles(selectedCompanyId) } } else null),
                            BentoStat(home.activeShipmentsCount.toString(), stringResource(R.string.wh_tile_shipments), CeoIcons.LocalShipping, Pastel.Lavender, onClick = if (home.canShipments) { { onOpenShipments(selectedCompanyId) } } else null),
                        ),
                    )
                }

                // Money tied up in imports right now, and the late / stuck ones (CEO-007/027).
                if (home.canImports && home.moneyInImports.isNotEmpty()) {
                    item { ImportMoneyCard(home) { onOpenImports(selectedCompanyId) } }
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
                            icon = CeoIcons.DirectionsBoat,
                            tone = Pastel.Lime,
                            title = stringResource(R.string.wh_tile_imports),
                            subtitle = stringResource(R.string.wh_tile_imports_sub),
                            onClick = { onOpenImports(selectedCompanyId) },
                            trailing = { StatusPill(home.inTransitCount.toString(), PillTone.Lime, compact = true) },
                        )
                    }
                }
                if (home.canLc) {
                    item {
                        SoftListRow(
                            icon = CeoIcons.AccountBalance,
                            tone = Pastel.Sky,
                            title = stringResource(R.string.wh_tile_lc),
                            subtitle = stringResource(R.string.wh_tile_lc_sub),
                            onClick = { onOpenLcFiles(selectedCompanyId) },
                            trailing = { StatusPill(home.openLcCount.toString(), PillTone.Amber, compact = true) },
                        )
                    }
                }
                if (home.canShipments) {
                    item {
                        SoftListRow(
                            icon = CeoIcons.LocalShipping,
                            tone = Pastel.Lavender,
                            title = stringResource(R.string.wh_tile_shipments),
                            subtitle = stringResource(R.string.wh_tile_shipments_sub),
                            onClick = { onOpenShipments(selectedCompanyId) },
                            trailing = { StatusPill(home.activeShipmentsCount.toString(), PillTone.Neutral, compact = true) },
                        )
                    }
                }
                if (home.canSuppliers) {
                    item {
                        SoftListRow(
                            icon = CeoIcons.Groups,
                            tone = Pastel.Peach,
                            title = stringResource(R.string.wh_tile_suppliers),
                            subtitle = stringResource(R.string.wh_tile_suppliers_sub),
                            onClick = { onOpenSuppliers(selectedCompanyId) },
                        )
                    }
                }
                onOpenPurchaseSummary?.let { open ->
                    item { PurchaseSummaryRow { open(selectedCompanyId) } }
                }

                item { Spacer(Modifier.height(pageBottom() + 64.dp)) }
            }
        }
        // Desktop: "New purchase" is a button in the side column, not a floating "+".
        if (canCreatePurchase && !isDesktop()) {
            WhAddFab(stringResource(R.string.wh_new_purchase)) { onCreatePurchase(selectedCompanyId) }
        }
      }
    }
}

/**
 * Purchasing on a desktop (DESKTOP-WEB-PLAN.md §4): the in-transit summary across the top, the
 * active journeys as a grid of cards on the left, and the money, the modules and "New purchase"
 * in a side column on the right. Same cards as the phone, only arranged for the width.
 */
@Composable
private fun PurchasingDesktop(
    home: WarehouseHome,
    onCreatePurchase: (() -> Unit)?,
    onOpenImports: () -> Unit,
    onOpenImport: (companyId: Long, purchaseId: Long) -> Unit,
    onOpenLcFiles: () -> Unit,
    onOpenShipments: () -> Unit,
    onOpenSuppliers: () -> Unit,
    onOpenPurchaseSummary: (() -> Unit)? = null,
) {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 2.dp, bottom = pageBottom()),
        verticalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        BentoSummary(
            value = home.inTransitCount.toString(),
            label = stringResource(R.string.wh_in_transit),
            icon = CeoIcons.DirectionsBoat,
            action = if (home.canImports) {
                { WhitePillButton(stringResource(R.string.wh_tile_imports), onOpenImports) }
            } else null,
            stats = listOf(
                BentoStat(home.atPortCount.toString(), stringResource(R.string.wh_at_port), CeoIcons.Anchor, Pastel.Amber, onClick = if (home.canImports) onOpenImports else null),
                BentoStat(home.openLcCount.toString(), stringResource(R.string.wh_open_lc), CeoIcons.AccountBalance, Pastel.Sky, onClick = if (home.canLc) onOpenLcFiles else null),
                BentoStat(home.activeShipmentsCount.toString(), stringResource(R.string.wh_tile_shipments), CeoIcons.LocalShipping, Pastel.Lavender, onClick = if (home.canShipments) onOpenShipments else null),
            ),
        )
        WhSplit(
            main = {
                SoftSection(stringResource(R.string.wh_active_journeys))
                if (home.activeImports.isNotEmpty() && home.canImports) {
                    WhGrid(home.activeImports, desktopColumns(minCell = 320.dp, max = 2)) { row ->
                        WarehouseImportPreviewCard(row) { onOpenImport(row.companyId, row.id) }
                    }
                } else {
                    SoftEmpty("ill_purchasing")
                }
            },
            side = {
                if (onCreatePurchase != null) {
                    LimeActionButton(stringResource(R.string.wh_new_purchase), onCreatePurchase, Modifier.widthIn(max = 420.dp).fillMaxWidth())
                }
                if (home.canImports && home.moneyInImports.isNotEmpty()) ImportMoneyCard(home, onOpenImports)
                SoftSection(stringResource(R.string.wh_modules))
                if (home.canImports) {
                    SoftListRow(
                        icon = CeoIcons.DirectionsBoat, tone = Pastel.Lime,
                        title = stringResource(R.string.wh_tile_imports), subtitle = stringResource(R.string.wh_tile_imports_sub),
                        onClick = onOpenImports,
                        trailing = { StatusPill(home.inTransitCount.toString(), PillTone.Lime, compact = true) },
                    )
                }
                if (home.canLc) {
                    SoftListRow(
                        icon = CeoIcons.AccountBalance, tone = Pastel.Sky,
                        title = stringResource(R.string.wh_tile_lc), subtitle = stringResource(R.string.wh_tile_lc_sub),
                        onClick = onOpenLcFiles,
                        trailing = { StatusPill(home.openLcCount.toString(), PillTone.Amber, compact = true) },
                    )
                }
                if (home.canShipments) {
                    SoftListRow(
                        icon = CeoIcons.LocalShipping, tone = Pastel.Lavender,
                        title = stringResource(R.string.wh_tile_shipments), subtitle = stringResource(R.string.wh_tile_shipments_sub),
                        onClick = onOpenShipments,
                        trailing = { StatusPill(home.activeShipmentsCount.toString(), PillTone.Neutral, compact = true) },
                    )
                }
                if (home.canSuppliers) {
                    SoftListRow(
                        icon = CeoIcons.Groups, tone = Pastel.Peach,
                        title = stringResource(R.string.wh_tile_suppliers), subtitle = stringResource(R.string.wh_tile_suppliers_sub),
                        onClick = onOpenSuppliers,
                    )
                }
                onOpenPurchaseSummary?.let { PurchaseSummaryRow(it) }
            },
        )
    }
}

/** The Purchase summary as one of Purchasing's modules, the same row as Imports, LC, Shipments and Suppliers. */
@Composable
private fun PurchaseSummaryRow(onOpen: () -> Unit) {
    SoftListRow(
        icon = CeoIcons.ShoppingBag, tone = Pastel.Lime,
        title = stringResource(R.string.ps_title), subtitle = stringResource(R.string.ps_entry_sub),
        onClick = onOpen,
    )
}

@Composable
private fun ImportMoneyCard(home: WarehouseHome, onOpen: () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), onClick = onOpen) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.Payments, Pastel.Lime, 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.wh_money_in_imports), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                home.moneyInImports.forEach { m ->
                    Text(Money.full(m.amount, m.currency), style = MaterialTheme.typography.titleLarge, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, maxLines = 1)
                }
            }
            com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.wh_alerts_info, home.portFreeDays), stringResource(R.string.wh_money_in_imports))
        }
        Spacer(Modifier.height(10.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            StatusPill(stringResource(R.string.wh_late_count, home.lateCount), if (home.lateCount > 0) PillTone.Amber else PillTone.Lime, dot = true, compact = true)
            StatusPill(stringResource(R.string.wh_port_overdue_count, home.portOverdueCount), if (home.portOverdueCount > 0) PillTone.Red else PillTone.Lime, dot = true, compact = true)
        }
    }
}

/** "7 days at the port" (red past the free days) or "5 days late" on an import card (CEO-007). */
@Composable
private fun ImportAlertPill(portOverdue: Boolean, daysAtPort: Int, late: Boolean, daysLate: Int) {
    when {
        portOverdue -> StatusPill(stringResource(R.string.import_days_at_port, daysAtPort), PillTone.Red, dot = true, compact = true)
        late -> StatusPill(stringResource(R.string.import_days_late, daysLate), if (daysLate >= 7) PillTone.Red else PillTone.Amber, dot = true, compact = true)
    }
}

@Composable
private fun WarehouseImportPreviewCard(row: WarehouseImportRow, onClick: () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(
                icon = if (row.atPort) CeoIcons.Anchor else CeoIcons.DirectionsBoat,
                tone = if (row.atPort) Pastel.Amber else Pastel.Lime,
                size = 42.dp,
            )
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(row.purchaseNumber, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
                    StatusPill(stringResource(R.string.wh_step_of, row.stepIndex, row.totalSteps), if (row.status == "received") PillTone.Lime else PillTone.Amber, compact = true)
                }
                if (row.portOverdue || row.late) {
                    Spacer(Modifier.height(4.dp))
                    ImportAlertPill(row.portOverdue, row.daysAtPort, row.late, row.daysLate)
                }
                Spacer(Modifier.height(2.dp))
                Text(
                    listOfNotNull(row.supplierName, row.statusLabel.ifBlank { row.status }).joinToString(" · "),
                    style = MaterialTheme.typography.bodyMedium,
                    color = Ims.TextMuted,
                    maxLines = 2,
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
                // Short port names ("NINGBO → CHATTOGRAM") so the route fits on a small phone (CEO-022).
                listOfNotNull(row.portOfLoading?.takeIf { it.isNotBlank() }?.let(::compactPortName), row.portOfDischarge?.takeIf { it.isNotBlank() }?.let { compactPortName(it).substringBefore(" SEAPORT").substringBefore(" PORT") })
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

// ================================================================ W2: Imports List & New Purchase

@Composable
fun WarehouseImportsScreen(
    session: Session,
    initialCompanyId: Long? = null,
    load: suspend (filter: String, q: String, companyId: Long?) -> WarehouseImportList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onCreatePurchase: (companyId: Long?) -> Unit,
    onOpenImport: (WarehouseImportRow) -> Unit,
) {
    var filter by rememberSaveable { mutableStateOf("in_transit") }
    var query by rememberSaveable { mutableStateOf("") }
    var companyId by rememberSaveable { mutableStateOf(initialCompanyId) }
    var canCreate by remember { mutableStateOf(false) }

    PageFrame(
        title = stringResource(R.string.wh_imports_title),
        session = session,
        onBack = onBack,
    ) {
      Box(Modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize()) {
            Row(
                Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                SoftChip(stringResource(R.string.wh_filter_in_transit), filter == "in_transit", onClick = { filter = "in_transit" })
                SoftChip(stringResource(R.string.wh_filter_at_port), filter == "at_port", onClick = { filter = "at_port" })
                SoftChip(stringResource(R.string.wh_filter_draft), filter == "draft", onClick = { filter = "draft" })
                SoftChip(stringResource(R.string.wh_filter_received), filter == "received", onClick = { filter = "received" })
                SoftChip(stringResource(R.string.wh_filter_all), filter == "all", onClick = { filter = "all" })
            }

            SoftSearchField(query, { query = it }, stringResource(R.string.wh_search_imports))

            Loadable(load = { load(filter, query, companyId).also { canCreate = it.canCreate } }, onSignedOut = onSignedOut, reloadKey = "$filter|$query|${companyId ?: 0L}") { data ->
                val columns = desktopColumns(minCell = 380.dp)
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    // The company was chosen once on the Warehouse Center (owner 2026-12-13): no second picker here.
                    if (data.companies.size > 1 && initialCompanyId == null) {
                        item {
                            WarehouseCompanyStrip(
                                companies = data.companies,
                                selectedCompanyId = companyId,
                                onSelect = { companyId = it },
                            )
                        }
                    }
                    item {
                        BentoSummary(
                            value = data.inTransitCount.toString(),
                            label = stringResource(R.string.wh_in_transit),
                            icon = CeoIcons.DirectionsBoat,
                            modifier = Modifier.padding(top = 4.dp),
                            // Desktop: "New purchase" sits in the summary instead of a floating "+".
                            action = if (data.canCreate && columns > 1) {
                                { WhitePillButton(stringResource(R.string.wh_new_purchase), { onCreatePurchase(companyId) }, icon = CeoIcons.Add) }
                            } else null,
                            stats = listOf(
                                BentoStat(data.atPortCount.toString(), stringResource(R.string.wh_at_port), CeoIcons.Anchor, Pastel.Amber) { filter = "at_port" },
                                BentoStat(data.receivedCount.toString(), stringResource(R.string.wh_filter_received), CeoIcons.CheckCircle, Pastel.Mint) { filter = "received" },
                                BentoStat(data.totalCount.toString(), stringResource(R.string.wh_filter_all), CeoIcons.ReceiptLong, Pastel.Sky) { filter = "all" },
                            ),
                        )
                    }
                    if (data.items.isEmpty()) item { SoftEmpty() }
                    // Desktop: the import cards in a grid (DESKTOP-WEB-PLAN.md §4).
                    whGridItems(data.items, columns, key = { "${it.companyId}-${it.id}" }) { row ->
                        WarehouseImportPreviewCard(row) { onOpenImport(row) }
                    }
                    item { Spacer(Modifier.height(pageBottom() + 64.dp)) }
                }
            }
        }
        if (canCreate && !isDesktop()) {
            WhAddFab(stringResource(R.string.wh_new_purchase)) { onCreatePurchase(companyId) }
        }
      }
    }
}

private data class DraftPurchaseLine(
    val product: WarehouseProductOption,
    val quantity: String = "1",
    val unitCost: String = product.costPrice,
    /** The factory's price in USD: the PI and the bank letter are made from it (owner 2026-12-13). */
    val usdPrice: String = "",
    val hsCode: String = "",
)

@Composable
fun WarehouseCreatePurchaseScreen(
    session: Session,
    initialCompanyId: Long? = null,
    loadOptions: suspend (companyId: Long?) -> WarehousePurchaseCreateOptions,
    onCreate: suspend (companyId: Long, req: CreateWarehousePurchaseRequest) -> WarehouseImportDetail,
    onCreated: (companyId: Long, purchaseId: Long) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** "+ New supplier" / "+ New item" (owner 2026-12-10): saved by the same code as the web's purchase form. */
    onCreateSupplier: (suspend (companyId: Long, req: CreateQuickSupplierRequest) -> WarehouseSupplierOption)? = null,
    onCreateProduct: (suspend (companyId: Long, req: CreateQuickProductRequest) -> WarehouseProductOption)? = null,
) {
    val scope = rememberCoroutineScope()
    var pickedCompanyId by rememberSaveable { mutableStateOf(initialCompanyId) }

    PageFrame(stringResource(R.string.wh_new_purchase), session, onBack) {
        Loadable(load = { loadOptions(pickedCompanyId) }, onSignedOut = onSignedOut, reloadKey = pickedCompanyId ?: 0L) { opts ->
            var supplier by remember(opts.companyId) { mutableStateOf<WarehouseSupplierOption?>(opts.suppliers.firstOrNull()) }
            var warehouseId by remember(opts.companyId) { mutableStateOf(opts.defaultWarehouseId ?: opts.warehouses.firstOrNull()?.id) }
            var purchaseDate by remember(opts.companyId) { mutableStateOf(opts.defaultPurchaseDate.ifBlank { com.zamzamint.ims.platform.time.LocalDate.now().toString() }) }
            var status by remember(opts.companyId) { mutableStateOf(opts.statuses.firstOrNull { it.key == "china_purchased" }?.key ?: opts.statuses.firstOrNull()?.key ?: "china_purchased") }
            var lines by remember(opts.companyId) { mutableStateOf<List<DraftPurchaseLine>>(emptyList()) }
            var showOptional by remember { mutableStateOf(false) }
            var portLoading by remember(opts.companyId) { mutableStateOf("") }
            var portDischarge by remember(opts.companyId) { mutableStateOf("") }
            var deliveryTerms by remember(opts.companyId) { mutableStateOf("") }
            var lcNumber by remember(opts.companyId) { mutableStateOf("") }
            var piNumber by remember(opts.companyId) { mutableStateOf("") }
            var freightUsd by remember(opts.companyId) { mutableStateOf("") }
            var countryOfOrigin by remember(opts.companyId) { mutableStateOf("China") }
            var discount by remember(opts.companyId) { mutableStateOf("") }
            var vat by remember(opts.companyId) { mutableStateOf("") }
            var paidAmount by remember(opts.companyId) { mutableStateOf("") }
            var note by remember(opts.companyId) { mutableStateOf("") }
            var transportMode by remember(opts.companyId) { mutableStateOf("sea") }
            // Suppliers / items added here are shown at once, before the options are loaded again.
            var addedSuppliers by remember(opts.companyId) { mutableStateOf<List<WarehouseSupplierOption>>(emptyList()) }
            var addedProducts by remember(opts.companyId) { mutableStateOf<List<WarehouseProductOption>>(emptyList()) }
            val allSuppliers = addedSuppliers + opts.suppliers.filter { o -> addedSuppliers.none { it.id == o.id } }
            val allProducts = addedProducts + opts.products.filter { o -> addedProducts.none { it.id == o.id } }
            var newSupplierOpen by remember { mutableStateOf(false) }
            var newProductOpen by remember { mutableStateOf(false) }

            var pickSupplierOpen by remember { mutableStateOf(false) }
            var pickProductOpen by remember { mutableStateOf(false) }
            var busy by remember { mutableStateOf(false) }
            var error by remember { mutableStateOf<Throwable?>(null) }

            // Desktop: the form keeps a comfortable width in the middle (DESKTOP-WEB-PLAN.md §4).
            WhNarrow {
            LazyColumn(
                Modifier.fillMaxSize().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (opts.companies.size > 1 && initialCompanyId == null) {
                    item {
                        BentoCard(Modifier.fillMaxWidth()) {
                            Text(stringResource(R.string.wh_purchase_company), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink)
                            Spacer(Modifier.height(8.dp))
                            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                opts.companies.forEach { c ->
                                    SoftChip(c.name, c.id == opts.companyId, onClick = { pickedCompanyId = c.id })
                                }
                            }
                        }
                    }
                }

                // Supplier, warehouse, date, initial status
                item {
                    BentoCard(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(stringResource(R.string.wh_purchase_supplier), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                if (onCreateSupplier != null) {
                                    TintPillButton(text = stringResource(R.string.wh_new_supplier_btn), onClick = { newSupplierOpen = true }, tone = Pastel.Peach)
                                }
                            }
                            SoftListRow(
                                icon = CeoIcons.Store,
                                tone = Pastel.Peach,
                                title = supplier?.name ?: stringResource(R.string.wh_pick_supplier),
                                subtitle = listOfNotNull(supplier?.companyName, supplier?.phone).joinToString(" · "),
                                onClick = { pickSupplierOpen = true },
                            )

                            if (opts.warehouses.isNotEmpty()) {
                                Text(stringResource(R.string.wh_purchase_warehouse), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink)
                                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    opts.warehouses.forEach { wh ->
                                        SoftChip(wh.name, warehouseId == wh.id, onClick = { warehouseId = wh.id })
                                    }
                                }
                            }

                            WhDateField(stringResource(R.string.wh_purchase_date), purchaseDate, { purchaseDate = it }, Modifier.fillMaxWidth(), optional = false)
                            // The factory's PI number (as written on their PI); its date is the purchase date.
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(stringResource(R.string.wh_pi_section), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                WhInfoTip(stringResource(R.string.wh_pi_section_info))
                            }
                            OutlinedTextField(value = piNumber, onValueChange = { piNumber = it }, label = { Text(stringResource(R.string.wh_pi_number)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                OutlinedTextField(value = freightUsd, onValueChange = { freightUsd = it.filter { ch -> ch.isDigit() || ch == '.' } }, label = { Text(stringResource(R.string.wh_freight_usd)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                                OutlinedTextField(value = countryOfOrigin, onValueChange = { countryOfOrigin = it }, label = { Text(stringResource(R.string.wh_country_of_origin)) }, singleLine = true, modifier = Modifier.weight(1f))
                            }

                            Text(stringResource(R.string.wh_purchase_status), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink)
                            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                opts.statuses.forEach { st ->
                                    SoftChip(st.label, status == st.key, onClick = { status = st.key })
                                }
                            }

                            // Sea or air (owner 2026-12-10): picks the journey's steps.
                            if (opts.transportModes.isNotEmpty()) {
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Text(stringResource(R.string.wh_shipped_by), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                    WhInfoTip(stringResource(R.string.wh_shipped_by_info))
                                }
                                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    opts.transportModes.forEach { m ->
                                        SoftChip(m.label, transportMode == m.key, onClick = { transportMode = m.key })
                                    }
                                }
                            }
                        }
                    }
                }

                // Items (product, qty, unit cost)
                item {
                    BentoCard(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(stringResource(R.string.wh_purchase_items), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                TintPillButton(
                                    text = stringResource(R.string.wh_add_product),
                                    onClick = { pickProductOpen = true },
                                    tone = Pastel.Lime,
                                )
                            }
                            if (onCreateProduct != null) {
                                TintPillButton(text = stringResource(R.string.wh_new_item_btn), onClick = { newProductOpen = true }, tone = Pastel.Sky)
                            }
                            val wideLines = isDesktop()
                            if (lines.isEmpty()) {
                                Text(stringResource(R.string.wh_pick_product), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                            } else {
                                lines.forEachIndexed { idx, line ->
                                    if (idx > 0) HorizontalDivider(color = Soft.Rim)
                                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                        Row(verticalAlignment = Alignment.CenterVertically) {
                                            Column(Modifier.weight(1f)) {
                                                Text(line.product.name, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                                                line.product.sku?.takeIf { it.isNotBlank() }?.let {
                                                    Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                                }
                                            }
                                            Box(
                                                Modifier.size(34.dp).clip(CircleShape).background(Pastel.Rose.bg).pressable {
                                                    lines = lines.filterIndexed { i, _ -> i != idx }
                                                },
                                                contentAlignment = Alignment.Center,
                                            ) {
                                                Icon(CeoIcons.DeleteOutline, contentDescription = stringResource(R.string.wh_landed_remove_btn), tint = Pastel.Rose.fg, modifier = Modifier.size(18.dp))
                                            }
                                        }
                                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                            OutlinedTextField(
                                                value = line.quantity,
                                                onValueChange = { v -> lines = lines.mapIndexed { i, l -> if (i == idx) l.copy(quantity = v.filter { ch -> ch.isDigit() }) else l } },
                                                label = { Text(stringResource(R.string.wh_item_qty)) },
                                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                                                singleLine = true,
                                                modifier = Modifier.weight(1f),
                                            )
                                            OutlinedTextField(
                                                value = line.unitCost,
                                                onValueChange = { v -> lines = lines.mapIndexed { i, l -> if (i == idx) l.copy(unitCost = v) else l } },
                                                label = { Text(stringResource(R.string.wh_item_unit_cost)) },
                                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                                                singleLine = true,
                                                modifier = Modifier.weight(1.4f),
                                            )
                                            // Desktop: the four short fields of a line in one row (DESKTOP-WEB-PLAN.md §4).
                                            if (wideLines) {
                                                OutlinedTextField(
                                                    value = line.usdPrice,
                                                    onValueChange = { v -> lines = lines.mapIndexed { i, l -> if (i == idx) l.copy(usdPrice = v.filter { ch -> ch.isDigit() || ch == '.' }) else l } },
                                                    label = { Text(stringResource(R.string.wh_item_usd_price)) },
                                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                                                    singleLine = true,
                                                    modifier = Modifier.weight(1.2f),
                                                )
                                                OutlinedTextField(
                                                    value = line.hsCode,
                                                    onValueChange = { v -> lines = lines.mapIndexed { i, l -> if (i == idx) l.copy(hsCode = v) else l } },
                                                    label = { Text(stringResource(R.string.wh_item_hs_code)) },
                                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                                                    singleLine = true,
                                                    modifier = Modifier.weight(1f),
                                                )
                                            }
                                        }
                                        if (!wideLines) {
                                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                                OutlinedTextField(
                                                    value = line.usdPrice,
                                                    onValueChange = { v -> lines = lines.mapIndexed { i, l -> if (i == idx) l.copy(usdPrice = v.filter { ch -> ch.isDigit() || ch == '.' }) else l } },
                                                    label = { Text(stringResource(R.string.wh_item_usd_price)) },
                                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                                                    singleLine = true,
                                                    modifier = Modifier.weight(1.2f),
                                                )
                                                OutlinedTextField(
                                                    value = line.hsCode,
                                                    onValueChange = { v -> lines = lines.mapIndexed { i, l -> if (i == idx) l.copy(hsCode = v) else l } },
                                                    label = { Text(stringResource(R.string.wh_item_hs_code)) },
                                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                                                    singleLine = true,
                                                    modifier = Modifier.weight(1f),
                                                )
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                // Optional shipping & payment fields
                item {
                    BentoCard(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Row(
                                Modifier.fillMaxWidth().pressable { showOptional = !showOptional },
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Text(stringResource(R.string.wh_purchase_optional), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                                Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted)
                            }
                            if (showOptional) {
                                OutlinedTextField(value = portLoading, onValueChange = { portLoading = it }, label = { Text(stringResource(R.string.wh_port_loading)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                                OutlinedTextField(value = portDischarge, onValueChange = { portDischarge = it }, label = { Text(stringResource(R.string.wh_port_discharge)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                                OutlinedTextField(value = deliveryTerms, onValueChange = { deliveryTerms = it }, label = { Text(stringResource(R.string.wh_delivery_terms)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                                OutlinedTextField(value = lcNumber, onValueChange = { lcNumber = it }, label = { Text(stringResource(R.string.wh_lc_number_field)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    OutlinedTextField(value = discount, onValueChange = { discount = it }, label = { Text(stringResource(R.string.wh_discount)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                                    OutlinedTextField(value = vat, onValueChange = { vat = it }, label = { Text(stringResource(R.string.wh_vat)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                                }
                                OutlinedTextField(value = paidAmount, onValueChange = { paidAmount = it }, label = { Text(stringResource(R.string.wh_paid_now)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text(stringResource(R.string.wh_note_optional)) }, maxLines = 3, modifier = Modifier.fillMaxWidth())
                            }
                        }
                    }
                }

                error?.let { err ->
                    item { ErrorLine(errorText(err)) }
                }

                item {
                    val canSubmit = !busy && supplier != null && lines.isNotEmpty() && purchaseDate.isNotBlank() && lines.all { (it.quantity.toIntOrNull() ?: 0) >= 1 && (it.unitCost.toDoubleOrNull() ?: -1.0) >= 0.0 }
                    LimeActionButton(
                        text = stringResource(R.string.wh_create_purchase_btn),
                        enabled = canSubmit,
                        onClick = {
                            val sup = supplier ?: return@LimeActionButton
                            busy = true
                            error = null
                            scope.launch {
                                runCatching {
                                    onCreate(
                                        opts.companyId,
                                        CreateWarehousePurchaseRequest(
                                            supplierId = sup.id,
                                            warehouseId = warehouseId,
                                            purchaseDate = purchaseDate.trim(),
                                            status = status,
                                            discount = discount.trim().takeIf { it.isNotBlank() },
                                            vat = vat.trim().takeIf { it.isNotBlank() },
                                            paidAmount = paidAmount.trim().takeIf { it.isNotBlank() },
                                            deliveryTerms = deliveryTerms.trim().takeIf { it.isNotBlank() },
                                            portOfLoading = portLoading.trim().takeIf { it.isNotBlank() },
                                            portOfDischarge = portDischarge.trim().takeIf { it.isNotBlank() },
                                            lcNumber = lcNumber.trim().takeIf { it.isNotBlank() },
                                            piNumber = piNumber.trim().takeIf { it.isNotBlank() },
                                            piDate = purchaseDate.trim().takeIf { piNumber.isNotBlank() },
                                            freightUsd = freightUsd.trim().takeIf { it.isNotBlank() },
                                            countryOfOrigin = countryOfOrigin.trim().takeIf { it.isNotBlank() },
                                            note = note.trim().takeIf { it.isNotBlank() },
                                            transportMode = transportMode.takeIf { opts.transportModes.isNotEmpty() },
                                            items = lines.map {
                                                CreateWarehousePurchaseItemRequest(
                                                    productId = it.product.id,
                                                    quantity = it.quantity.toIntOrNull() ?: 1,
                                                    unitCost = it.unitCost.trim().ifBlank { "0" },
                                                    fobUnitPriceUsd = it.usdPrice.trim().takeIf { v -> v.isNotBlank() },
                                                    hsCode = it.hsCode.trim().takeIf { v -> v.isNotBlank() },
                                                )
                                            },
                                        ),
                                    )
                                }.onSuccess { detail ->
                                    onCreated(detail.companyId, detail.id)
                                }.onFailure {
                                    if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                                    else error = it
                                }
                                busy = false
                            }
                        },
                        modifier = Modifier.fillMaxWidth(),
                    )
                }

                item { Spacer(Modifier.height(pageBottom())) }
            }
            }

            if (pickSupplierOpen) {
                var supSearch by remember { mutableStateOf("") }
                val filtered = allSuppliers.filter { supSearch.isBlank() || it.name.contains(supSearch, true) || (it.phone?.contains(supSearch, true) == true) }
                AlertDialog(
                    onDismissRequest = { pickSupplierOpen = false },
                    title = { Text(stringResource(R.string.wh_pick_supplier)) },
                    text = {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedTextField(value = supSearch, onValueChange = { supSearch = it }, label = { Text(stringResource(R.string.wh_search_suppliers)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                            Column(Modifier.heightIn(max = 300.dp).verticalScroll(rememberScrollState())) {
                                filtered.forEach { s ->
                                    Row(
                                        Modifier.fillMaxWidth().pressable { supplier = s; pickSupplierOpen = false }.padding(vertical = 8.dp),
                                        verticalAlignment = Alignment.CenterVertically,
                                    ) {
                                        RadioButton(selected = supplier?.id == s.id, onClick = { supplier = s; pickSupplierOpen = false })
                                        Column {
                                            Text(s.name, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                                            listOfNotNull(s.companyName, s.phone).joinToString(" · ").takeIf { it.isNotBlank() }?.let {
                                                Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    },
                    confirmButton = { TextButton(onClick = { pickSupplierOpen = false }) { Text(stringResource(R.string.cancel)) } },
                )
            }

            if (pickProductOpen) {
                var prodSearch by remember { mutableStateOf("") }
                val filtered = allProducts.filter { prodSearch.isBlank() || it.name.contains(prodSearch, true) || (it.sku?.contains(prodSearch, true) == true) }
                AlertDialog(
                    onDismissRequest = { pickProductOpen = false },
                    title = { Text(stringResource(R.string.wh_pick_product)) },
                    text = {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedTextField(value = prodSearch, onValueChange = { prodSearch = it }, label = { Text(stringResource(R.string.wh_search_products)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                            Column(Modifier.heightIn(max = 300.dp).verticalScroll(rememberScrollState())) {
                                filtered.forEach { p ->
                                    Row(
                                        Modifier.fillMaxWidth().pressable {
                                            lines = lines + DraftPurchaseLine(product = p)
                                            pickProductOpen = false
                                        }.padding(vertical = 8.dp),
                                        verticalAlignment = Alignment.CenterVertically,
                                    ) {
                                        Column(Modifier.weight(1f)) {
                                            Text(p.name, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                                            Text(listOfNotNull(p.sku, Money.full(p.costPrice, opts.currency)).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                        }
                                        Icon(CeoIcons.Add, contentDescription = null, tint = WhPalette.BotanicalMid)
                                    }
                                }
                            }
                        }
                    },
                    confirmButton = { TextButton(onClick = { pickProductOpen = false }) { Text(stringResource(R.string.cancel)) } },
                )
            }

            if (newSupplierOpen && onCreateSupplier != null) {
                NewSupplierDialog(
                    onDismiss = { newSupplierOpen = false },
                    onSave = { req -> onCreateSupplier(opts.companyId, req) },
                    onSaved = { created ->
                        addedSuppliers = listOf(created) + addedSuppliers
                        supplier = created
                        newSupplierOpen = false
                    },
                )
            }

            if (newProductOpen && onCreateProduct != null) {
                NewItemDialog(
                    categories = opts.categories,
                    onDismiss = { newProductOpen = false },
                    onSave = { req -> onCreateProduct(opts.companyId, req) },
                    onSaved = { created ->
                        addedProducts = listOf(created) + addedProducts
                        lines = lines + DraftPurchaseLine(product = created)
                        newProductOpen = false
                    },
                )
            }
        }
    }
}

/** The web's "new supplier" pop-up: name and opening balance required, the rest optional. */
@Composable
private fun NewSupplierDialog(
    onDismiss: () -> Unit,
    onSave: suspend (CreateQuickSupplierRequest) -> WarehouseSupplierOption,
    onSaved: (WarehouseSupplierOption) -> Unit,
) {
    val scope = rememberCoroutineScope()
    var name by remember { mutableStateOf("") }
    var companyName by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var opening by remember { mutableStateOf("0") }
    var address by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val canSave = !busy && name.isNotBlank() && opening.trim().toDoubleOrNull() != null

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_new_supplier_title)) },
        text = {
            Column(Modifier.heightIn(max = 460.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(name, { name = it }, label = { Text(stringResource(R.string.wh_field_supplier_name)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(companyName, { companyName = it }, label = { Text(stringResource(R.string.wh_field_company_name)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(phone, { phone = it }, label = { Text(stringResource(R.string.wh_field_phone)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(email, { email = it }, label = { Text(stringResource(R.string.wh_field_email)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(opening, { opening = it }, label = { Text(stringResource(R.string.wh_field_opening_balance)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(address, { address = it }, label = { Text(stringResource(R.string.wh_field_address)) }, maxLines = 3, modifier = Modifier.fillMaxWidth())
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = {
            TextButton(enabled = canSave, onClick = {
                busy = true
                error = null
                scope.launch {
                    runCatching {
                        onSave(
                            CreateQuickSupplierRequest(
                                name = name.trim(),
                                companyName = companyName.trim().takeIf { it.isNotBlank() },
                                phone = phone.trim().takeIf { it.isNotBlank() },
                                email = email.trim().takeIf { it.isNotBlank() },
                                openingBalance = opening.trim().ifBlank { "0" },
                                address = address.trim().takeIf { it.isNotBlank() },
                            ),
                        )
                    }.onSuccess(onSaved).onFailure { error = it }
                    busy = false
                }
            }) { Text(stringResource(R.string.save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

/** The web's "new product" pop-up: name, category, SKU, unit, cost and sale price, opening stock. */
@Composable
private fun NewItemDialog(
    categories: List<com.zamzamint.ims.data.WarehouseOptionItem>,
    onDismiss: () -> Unit,
    onSave: suspend (CreateQuickProductRequest) -> WarehouseProductOption,
    onSaved: (WarehouseProductOption) -> Unit,
) {
    val scope = rememberCoroutineScope()
    var name by remember { mutableStateOf("") }
    var categoryId by remember { mutableStateOf(categories.singleOrNull()?.id) }
    var sku by remember { mutableStateOf("") }
    var barcode by remember { mutableStateOf("") }
    var unit by remember { mutableStateOf("pcs") }
    var cost by remember { mutableStateOf("") }
    var sale by remember { mutableStateOf("") }
    var stock by remember { mutableStateOf("0") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val canSave = !busy && name.isNotBlank() && categoryId != null && sku.isNotBlank() && unit.isNotBlank() &&
        cost.trim().toDoubleOrNull() != null && sale.trim().toDoubleOrNull() != null && stock.trim().toIntOrNull() != null

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_new_item_title)) },
        text = {
            Column(Modifier.heightIn(max = 480.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(name, { name = it }, label = { Text(stringResource(R.string.wh_field_item_name)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Text(stringResource(R.string.wh_field_category), style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
                if (categories.isEmpty()) {
                    Text(stringResource(R.string.wh_no_categories), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                } else {
                    Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        categories.forEach { c -> SoftChip(c.name, categoryId == c.id, onClick = { categoryId = c.id }) }
                    }
                }
                OutlinedTextField(sku, { sku = it }, label = { Text(stringResource(R.string.wh_field_sku)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(barcode, { barcode = it }, label = { Text(stringResource(R.string.wh_field_barcode)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(unit, { unit = it }, label = { Text(stringResource(R.string.wh_field_unit)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(cost, { cost = it }, label = { Text(stringResource(R.string.wh_field_cost_price)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.weight(1f))
                    OutlinedTextField(sale, { sale = it }, label = { Text(stringResource(R.string.wh_field_sale_price)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.weight(1f))
                }
                OutlinedTextField(stock, { stock = it.filter { ch -> ch.isDigit() } }, label = { Text(stringResource(R.string.wh_field_opening_stock)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), modifier = Modifier.fillMaxWidth())
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = {
            TextButton(enabled = canSave, onClick = {
                val cat = categoryId ?: return@TextButton
                busy = true
                error = null
                scope.launch {
                    runCatching {
                        onSave(
                            CreateQuickProductRequest(
                                name = name.trim(),
                                categoryId = cat,
                                sku = sku.trim(),
                                barcode = barcode.trim().takeIf { it.isNotBlank() },
                                unit = unit.trim(),
                                costPrice = cost.trim(),
                                salePrice = sale.trim(),
                                stock = stock.trim().toIntOrNull() ?: 0,
                            ),
                        )
                    }.onSuccess(onSaved).onFailure { error = it }
                    busy = false
                }
            }) { Text(stringResource(R.string.save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

// ================================================================ W2: Import Detail (Owner-Approved Executive Journey Map)

@Composable
fun WarehouseImportDetailScreen(
    session: Session,
    load: suspend () -> WarehouseImportDetail,
    onAdvance: suspend (status: String, note: String?, date: String?, withoutBankCopy: Boolean) -> WarehouseImportDetail,
    onUpdateLogistics: suspend (UpdateImportLogisticsRequest) -> WarehouseImportDetail,
    onCreateLcForPurchase: suspend (CreateWarehouseLcRequest) -> WarehouseLcDetail,
    onDownloadDoc: suspend (type: String) -> com.zamzamint.ims.data.DocFile,
    onOpenLc: (companyId: Long, lcId: Long) -> Unit,
    onOpenLandedCost: (companyId: Long, lcId: Long) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    // The journey's papers and choices (owner 2026-12-10).
    onChangeMode: (suspend (mode: String) -> WarehouseImportDetail)? = null,
    onSetPayment: (suspend (route: String) -> WarehouseImportDetail)? = null,
    onUploadPaper: (suspend (kind: String, filename: String, mime: String, bytes: ByteArray, label: String?) -> WarehouseImportDetail)? = null,
    onDownloadPaper: (suspend (WarehouseImportPaper) -> com.zamzamint.ims.data.DocFile)? = null,
    // The PI's prices, the PI as Word and the bank request letter (owner 2026-12-13).
    onDownloadDocx: (suspend (type: String) -> com.zamzamint.ims.data.DocFile)? = null,
    onSavePiDetails: (suspend (PiDetailsRequest) -> WarehouseImportDetail)? = null,
    onMakeBankLetter: (suspend (BankLetterRequest) -> com.zamzamint.ims.data.DocFile)? = null,
    // The day and note of a step already done (owner 2026-12-26).
    onCorrectStep: (suspend (step: String, date: String, note: String?) -> WarehouseImportDetail)? = null,
) {
    var reload by remember { mutableIntStateOf(0) }
    var editingStep by remember { mutableStateOf<WarehouseFlowStep?>(null) }
    var editPi by remember { mutableStateOf(false) }
    var bankLetterOpen by remember { mutableStateOf(false) }
    var needsCopyNotice by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    var uploadKind by remember { mutableStateOf<Choice?>(null) }
    var actionBusy by remember { mutableStateOf(false) }
    var actionError by remember { mutableStateOf<Throwable?>(null) }
    fun runAction(block: suspend () -> Unit) {
        if (actionBusy) return
        actionBusy = true
        scope.launch {
            runCatching { block() }
                .onSuccess { reload++ }
                .onFailure {
                    if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                    else actionError = it
                }
            actionBusy = false
        }
    }
    var selectedTab by remember { mutableIntStateOf(0) } // 0 = Journey, 1 = LC & Docs, 2 = Landed Cost
    var showDetails by remember { mutableStateOf(false) }
    var focusedStep by remember { mutableStateOf<Int?>(null) }
    var confirmAdvance by remember { mutableStateOf<Choice?>(null) }
    var confirmCancel by remember { mutableStateOf(false) }
    var editLogistics by remember { mutableStateOf(false) }
    var openNewLc by remember { mutableStateOf(false) }
    val pdfOpener = rememberWhPdfOpener()
    // CEO-033: the phone's Back leaves the page like the arrow does (on the tester's phone it did nothing here).
    PlatformBackHandler { onBack() }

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
                        GlassIconButton(CeoIcons.ArrowBack, stringResource(R.string.back), onBack)
                        Spacer(Modifier.weight(1f))
                        if (session.sample) {
                            SampleBadge(stringResource(R.string.sample_badge))
                            Spacer(Modifier.width(8.dp))
                        }
                        if (detail.canEditLogistics) {
                            GlassIconButton(CeoIcons.Edit, stringResource(R.string.wh_edit_logistics_btn), onClick = { editLogistics = true })
                            Spacer(Modifier.width(8.dp))
                        }
                        GlassIconButton(CeoIcons.Description, stringResource(R.string.wh_tab_lc_docs), onClick = { selectedTab = 1 })
                    }

                    // The pieces of the page, shared by the phone list and the desktop columns.
                    val modeCard: @Composable () -> Unit = {
                                WarehouseModeCard(
                                    detail = detail,
                                    busy = actionBusy,
                                    onChange = if (detail.canChangeMode && onChangeMode != null) { m -> runAction { onChangeMode(m) } } else null,
                                )
                    }
                    val stepper: @Composable () -> Unit = {
                                WarehouseEditorialJourneyStepper(
                                    detail = detail,
                                    activeStepNum = activeStepNum,
                                    showDetails = showDetails,
                                    onSelectStep = { focusedStep = it },
                                    onToggleDetails = { showDetails = !showDetails },
                                    onEditLogistics = if (detail.canEditLogistics) { { editLogistics = true } } else null,
                                    onEditDate = if (onCorrectStep != null) { step -> editingStep = step } else null,
                                    papers = { step ->
                                        WarehouseStepPapersCard(
                                            detail = detail,
                                            step = step,
                                            pdfOpener = pdfOpener,
                                            busy = actionBusy,
                                            onDownloadDoc = onDownloadDoc,
                                            onSetPayment = if (detail.canUpdate && onSetPayment != null) { r -> runAction { onSetPayment(r) } } else null,
                                            onUpload = if (detail.canUpdate && onUploadPaper != null) { k -> uploadKind = k } else null,
                                            onOpenPaper = onDownloadPaper?.let { dl -> { p: WarehouseImportPaper -> pdfOpener.open("paper-${p.id}") { dl(p) } } },
                                            onDownloadDocx = onDownloadDocx,
                                            onEditPi = if (detail.canUpdate && onSavePiDetails != null) { { editPi = true } } else null,
                                            onOpenBankLetter = if (detail.canUpdate && onMakeBankLetter != null) { { bankLetterOpen = true } } else null,
                                        )
                                    },
                                )
                    }
                    val detailsPanel: @Composable () -> Unit = {
                                    WarehouseImportDetailsPanel(
                                        detail = detail,
                                        onCancelClick = if (detail.canCancel) { { confirmCancel = true } } else null,
                                    )
                    }
                    val docsPanel: @Composable () -> Unit = {
                                WarehouseDocsAndLcPanel(
                                    detail = detail,
                                    pdfOpener = pdfOpener,
                                    onDownloadDoc = onDownloadDoc,
                                    onOpenLc = onOpenLc,
                                    onCreateLc = if (detail.canCreateLc) { { openNewLc = true } } else null,
                                    onOpenPaper = onDownloadPaper?.let { dl -> { p: WarehouseImportPaper -> pdfOpener.open("paper-${p.id}") { dl(p) } } },
                                    onUploadOther = if (detail.canUpdate && onUploadPaper != null) { { uploadKind = Choice("other", "") } } else null,
                                )
                    }
                    val costsPanel: @Composable () -> Unit = {
                                WarehouseImportCostsPanel(
                                    detail = detail,
                                    onOpenLandedCost = onOpenLandedCost,
                                )
                    }
                    val tabs: @Composable () -> Unit = {
                        Row(
                            Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.spacedBy(10.dp),
                        ) {
                            WhPillTab(stringResource(R.string.wh_tab_journey), selectedTab == 0, Modifier.weight(1f)) { selectedTab = 0 }
                            WhPillTab(stringResource(R.string.wh_tab_lc_docs), selectedTab == 1, Modifier.weight(1f)) { selectedTab = 1 }
                            WhPillTab(stringResource(R.string.wh_tab_landed_cost), selectedTab == 2, Modifier.weight(1f)) { selectedTab = 2 }
                        }
                    }

                    if (isDesktop()) {
                        // Desktop (DESKTOP-WEB-PLAN.md §4): the journey, papers or costs on the left; the
                        // progress, the import's facts and the next step in a side column on the right.
                        DesktopBody {
                            Column(
                                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 18.dp, end = 18.dp, top = 4.dp, bottom = 28.dp),
                            ) {
                                WhSplit(
                                    main = {
                                        tabs()
                                        when (selectedTab) {
                                            0 -> stepper()
                                            1 -> docsPanel()
                                            else -> costsPanel()
                                        }
                                    },
                                    side = {
                                        WarehouseHeroProgressCard(detail)
                                        if (detail.canUpdate && detail.nextStatus != null) {
                                            val next = detail.nextStatus
                                            WarehouseAdvancePillBar(
                                                label = stringResource(R.string.wh_advance_to, shortStepLabel(next.key, next.label)),
                                                icon = stepIcon(next.key, detail.transportMode),
                                                onClick = { if (detail.needsBankCopy) needsCopyNotice = true else confirmAdvance = next },
                                            )
                                        }
                                        modeCard()
                                        detailsPanel()
                                    },
                                )
                            }
                        }
                    } else {
                    LazyColumn(
                        Modifier.fillMaxSize().padding(horizontal = 18.dp),
                        verticalArrangement = Arrangement.spacedBy(14.dp),
                    ) {
                        // 1. Botanical Lime-to-Emerald Hero Progress Card (approved design)
                        item {
                            WarehouseHeroProgressCard(detail)
                        }

                        // 2. Three Frosted Pill Tabs: Journey | LC & Docs | Landed Cost
                        item { tabs() }

                        // 3. Tab body
                        when (selectedTab) {
                            0 -> {
                                item { modeCard() }
                                item { stepper() }
                                if (showDetails) {
                                    item { detailsPanel() }
                                }
                            }
                            1 -> {
                                item { docsPanel() }
                            }
                            2 -> {
                                item { costsPanel() }
                            }
                        }

                        // Room for the floating bar (64 dp + 24 dp padding) and the phone's own navigation bar (CEO-021).
                        item { Spacer(Modifier.navigationBarsPadding().height(if (hasFloatingBar) 104.dp else 28.dp)) }
                    }
                    }
                }

                // 4. Floating Bottom Advance Pill Bar (matching approved design)
                if (hasFloatingBar && !isDesktop()) {
                    val next = detail.nextStatus
                    // CEO-033: the pill stands on a strip in the page colour, so the step's papers
                    // ("Proforma Invoice" …) scroll behind the strip instead of showing through under the pill.
                    Box(
                        Modifier
                            .align(Alignment.BottomCenter)
                            .fillMaxWidth()
                            .height(96.dp)
                            .background(Brush.verticalGradient(0f to Ims.PageBottom.copy(alpha = 0f), 0.22f to Ims.PageBottom, 1f to Ims.PageBottom)),
                    )
                    WarehouseAdvancePillBar(
                        label = stringResource(R.string.wh_advance_to, shortStepLabel(next.key, next.label)),
                        icon = stepIcon(next.key, detail.transportMode),
                        onClick = { if (detail.needsBankCopy) needsCopyNotice = true else confirmAdvance = next },
                        modifier = Modifier.align(Alignment.BottomCenter).padding(horizontal = 18.dp, vertical = 12.dp),
                    )
                }
            }

            editingStep?.let { step ->
                StepDateDialog(
                    stepLabel = step.label,
                    initialDate = step.date,
                    initialNote = step.note,
                    onDismiss = { editingStep = null },
                    onSignedOut = onSignedOut,
                    onSave = { date, note ->
                        onCorrectStep?.invoke(step.key, date, note)
                        editingStep = null
                        reload++
                    },
                )
            }

            // Advance confirmation dialog with optional note
            confirmAdvance?.let { target ->
                AdvanceImportDialog(
                    target = target,
                    isFinalReceive = target.key == "received",
                    onDismiss = { confirmAdvance = null },
                    withoutBankCopy = detail.needsBankCopy,
                    onConfirm = { note, date ->
                        onAdvance(target.key, note, date, detail.needsBankCopy)
                        confirmAdvance = null
                        focusedStep = null
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            // Edit shipment / container / BL / Vessel / ETA dialog
            if (editLogistics) {
                EditImportLogisticsDialog(
                    detail = detail,
                    onDismiss = { editLogistics = false },
                    onSave = { req ->
                        onUpdateLogistics(req)
                        editLogistics = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            // Open new LC file right from this purchase
            if (openNewLc) {
                QuickCreateLcForPurchaseDialog(
                    purchaseId = detail.id,
                    purchaseNumber = detail.purchaseNumber,
                    onDismiss = { openNewLc = false },
                    onCreate = { req ->
                        val created = onCreateLcForPurchase(req)
                        openNewLc = false
                        reload++
                        onOpenLc(created.companyId, created.id)
                    },
                    onSignedOut = onSignedOut,
                )
            }

            // Upload one journey paper (LC copy, TT copy, factory documents, other)
            uploadKind?.let { kind ->
                if (onUploadPaper != null) {
                    UploadLcPaperDialog(
                        title = paperKindTitle(kind.key),
                        onDismiss = { uploadKind = null },
                        onUpload = { name, mime, bytes, label ->
                            val saved = onUploadPaper(kind.key, name, mime, bytes, label)
                            uploadKind = null
                            reload++
                            saved.message?.takeIf { it.isNotBlank() }?.let { com.zamzamint.ims.ui.components.AppToast.show(it, long = true) }
                        },
                        onSignedOut = onSignedOut,
                    )
                }
            }

            actionError?.let { err ->
                AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
                    onDismissRequest = { actionError = null },
                    text = { Text(errorText(err)) },
                    confirmButton = { TextButton(onClick = { actionError = null }) { Text(stringResource(R.string.ok)) } },
                )
            }

            if (needsCopyNotice) {
                AlertDialog(
                    onDismissRequest = { needsCopyNotice = false },
                    title = { Text(stringResource(R.string.wh_needs_bank_copy_title)) },
                    text = { Text(stringResource(R.string.wh_needs_bank_copy)) },
                    confirmButton = {
                        TextButton(onClick = {
                            needsCopyNotice = false
                            if (onUploadPaper != null && detail.canUpdate) uploadKind = Choice(if (detail.paymentRoute == "tt") "tt_copy" else "lc_copy", "")
                        }) { Text(stringResource(R.string.wh_upload_now)) }
                    },
                    // Not every import has an LC or TT copy (owner 2026-12-26); the ✕ closes the window.
                    dismissButton = {
                        TextButton(onClick = {
                            needsCopyNotice = false
                            confirmAdvance = detail.nextStatus
                        }) { Text(stringResource(R.string.wh_without_bank_copy)) }
                    },
                )
            }

            if (editPi && onSavePiDetails != null) {
                PiDetailsDialog(
                    detail = detail,
                    onDismiss = { editPi = false },
                    onSave = { req ->
                        onSavePiDetails(req)
                        editPi = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            if (bankLetterOpen && onMakeBankLetter != null) {
                detail.bankLetter?.let { info ->
                    BankLetterDialog(
                        detail = detail,
                        info = info,
                        pdfOpener = pdfOpener,
                        onMake = onMakeBankLetter,
                        onDismiss = {
                            bankLetterOpen = false
                            reload++
                        },
                    )
                }
            }

            // Cancel purchase confirmation dialog
            if (confirmCancel) {
                CancelImportDialog(
                    onDismiss = { confirmCancel = false },
                    onConfirm = {
                        onAdvance("cancelled", null, null, false)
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
                        imageVector = if (detail.transportMode.equals("air", true)) CeoIcons.Flight else CeoIcons.DirectionsBoat,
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
    onEditLogistics: (() -> Unit)? = null,
    onEditDate: ((WarehouseFlowStep) -> Unit)? = null,
    papers: (@Composable (WarehouseFlowStep) -> Unit)? = null,
) {
    val flow = detail.flow
    if (flow.isEmpty()) return

    Column(Modifier.fillMaxWidth().padding(top = 4.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
        flow.forEachIndexed { idx, step ->
            val isExpanded = step.stepNumber == activeStepNum
            val numText = step.stepNumber.toString().padStart(2, '0')
            val shortTitle = shortStepLabel(step.key, step.label)

            if (isExpanded) {
                // Active / Expanded editorial stage block with inline route map & step handling card
                Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), verticalAlignment = Alignment.Top) {
                    // Left stem column (stretches with the step's cards)
                    Column(
                        Modifier.width(20.dp).fillMaxHeight().padding(top = 18.dp),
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
                                    .weight(1f)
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
                                Icon(CeoIcons.KeyboardArrowRight.ceoSized(16.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(16.dp))
                            }
                        }

                        Spacer(Modifier.height(10.dp))

                        // Embedded Minimalist Route Map Card (China -> Chattogram -> Dhaka)
                        WarehouseInlineRouteMapCard(detail = detail, step = step)
                        Spacer(Modifier.height(10.dp))

                        // Step Handling & Logistics Card (who did it, when, note, B/L, vessel, container, ETA)
                        WarehouseStepHandlingCard(
                            detail = detail,
                            step = step,
                            onEditLogistics = onEditLogistics,
                            onEditDate = if (step.canEdit && onEditDate != null) { { onEditDate(step) } } else null,
                        )
                        Spacer(Modifier.height(8.dp))

                        // The papers of this step (PI + share, LC / TT, factory documents, PL + share)
                        if (papers != null && step.papers.isNotEmpty()) {
                            papers(step)
                            Spacer(Modifier.height(8.dp))
                        }
                    }
                }
            } else {
                // Compact muted editorial row (03 China Port, 05 Port Unload, ...)
                val metaLine = listOfNotNull(
                    step.changedBy?.takeIf { it.isNotBlank() },
                    step.changedAt?.takeIf { it.isNotBlank() },
                ).joinToString(" · ")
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
                    Column(Modifier.weight(1f)) {
                        Text(
                            text = shortTitle,
                            color = if (step.done) Ims.Ink.copy(alpha = 0.78f) else Ims.TextMuted,
                            fontSize = 15.5.sp,
                            fontWeight = if (step.current) FontWeight.Bold else FontWeight.Medium,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis,
                        )
                        if (metaLine.isNotBlank()) {
                            Text(
                                text = metaLine,
                                style = MaterialTheme.typography.bodySmall,
                                color = Ims.TextMuted,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                            )
                        }
                        if (!step.note.isNullOrBlank()) {
                            Text(
                                text = step.note,
                                style = MaterialTheme.typography.bodySmall,
                                color = WhPalette.BotanicalDeep,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                            )
                        }
                    }
                    if (step.done) {
                        Icon(CeoIcons.CheckCircle, contentDescription = null, tint = WhPalette.StageGreen.copy(alpha = 0.75f), modifier = Modifier.size(17.dp))
                    }
                }
            }
        }
    }
}

/** Sea or air (owner 2026-12-10). Can be changed only before the goods leave China. */
@Composable
private fun WarehouseModeCard(detail: WarehouseImportDetail, busy: Boolean, onChange: ((String) -> Unit)?) {
    val air = detail.transportMode.equals("air", true)
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(if (air) CeoIcons.Flight else CeoIcons.DirectionsBoat, if (air) Pastel.Sky else Pastel.Lime, 40.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.wh_shipped_by), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
                Text(detail.transportModeLabel.ifBlank { stringResource(if (air) R.string.wh_mode_air else R.string.wh_mode_sea) }, fontWeight = FontWeight.Bold, color = Ims.Ink)
            }
            WhInfoTip(stringResource(R.string.wh_shipped_by_info))
        }
        if (onChange != null && detail.transportModes.isNotEmpty()) {
            Spacer(Modifier.height(10.dp))
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                detail.transportModes.forEach { m ->
                    SoftChip(m.label, detail.transportMode == m.key, onClick = { if (!busy && detail.transportMode != m.key) onChange(m.key) })
                }
            }
        }
    }
}

/** One step's papers: PI / PL (open + share), LC or TT, the bank's copy, the factory's documents. */
@Composable
private fun WarehouseStepPapersCard(
    detail: WarehouseImportDetail,
    step: WarehouseFlowStep,
    pdfOpener: WhPdfOpener,
    busy: Boolean,
    onDownloadDoc: suspend (type: String) -> com.zamzamint.ims.data.DocFile,
    onSetPayment: ((String) -> Unit)?,
    onUpload: ((Choice) -> Unit)?,
    onOpenPaper: ((WarehouseImportPaper) -> Unit)?,
    onDownloadDocx: (suspend (type: String) -> com.zamzamint.ims.data.DocFile)? = null,
    onEditPi: (() -> Unit)? = null,
    onOpenBankLetter: (() -> Unit)? = null,
) {
    val route = detail.paymentRoute
    BentoCard(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(stringResource(R.string.wh_step_papers_title), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink)

            // Owner 2026-12-13: when the goods are loaded at the factory, the bank's LC / TT copy is asked for.
            if (step.current && detail.needsBankCopy) {
                Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Pastel.Peach.bg).padding(12.dp)) {
                    Text(stringResource(R.string.wh_needs_bank_copy), style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold, color = Pastel.Peach.fg)
                }
            }

            step.papers.forEach { key ->
                when (key) {
                    "pi", "pl" -> {
                        val doc = detail.documents.firstOrNull { it.type == key }
                        if (doc != null) {
                            val opening = pdfOpener.openingKey()?.endsWith("-$key") == true
                            val noUsd = key == "pi" && (detail.piTotalUsd.toDoubleOrNull() ?: 0.0) <= 0.0
                            SoftListRow(
                                icon = CeoIcons.Description,
                                tone = if (doc.ready && !noUsd) Pastel.Lime else Pastel.Neutral,
                                title = doc.title,
                                subtitle = when {
                                    opening -> stringResource(R.string.opening_document)
                                    !doc.ready -> doc.missingReason ?: ""
                                    noUsd -> stringResource(R.string.wh_pi_no_usd)
                                    key == "pi" -> listOfNotNull(doc.number, "USD " + detail.piTotalUsd).joinToString(" · ")
                                    else -> doc.number ?: stringResource(R.string.wh_doc_ready)
                                },
                                onClick = { pdfOpener.open("doc-$key") { onDownloadDoc(key) } },
                            )
                            if (doc.ready) {
                                WhPaperActions(
                                    onPdf = { pdfOpener.open("doc-$key") { onDownloadDoc(key) } },
                                    onWord = if (key == "pi" && onDownloadDocx != null) { { pdfOpener.open("word-$key") { onDownloadDocx(key) } } } else null,
                                    onEmail = { pdfOpener.email("mail-$key", detail.emailDrafts[key]) { onDownloadDoc(key) } },
                                    onShare = { pdfOpener.share("share-$key") { onDownloadDoc(key) } },
                                )
                            }
                            if (key == "pi" && onEditPi != null) {
                                TintPillButton(
                                    text = stringResource(if (noUsd) R.string.wh_pi_add_prices else R.string.wh_pi_edit),
                                    onClick = onEditPi,
                                    tone = if (noUsd) Pastel.Peach else Pastel.Mint,
                                    modifier = Modifier.fillMaxWidth(),
                                )
                            }
                        }
                    }
                    "bank_letter" -> {
                        val info = detail.bankLetter
                        if (info != null) {
                            SoftListRow(
                                icon = CeoIcons.AccountBalance,
                                tone = if (info.ready) Pastel.Sky else Pastel.Neutral,
                                title = stringResource(R.string.wh_bank_letter_title),
                                subtitle = if (info.ready) stringResource(R.string.wh_bank_letter_sub) else (info.missingReason ?: ""),
                                onClick = if (info.ready && onOpenBankLetter != null) onOpenBankLetter else null,
                            )
                            if (info.ready && onOpenBankLetter != null) {
                                TintPillButton(text = stringResource(R.string.wh_bank_letter_make), onClick = onOpenBankLetter, tone = Pastel.Sky, modifier = Modifier.fillMaxWidth())
                            }
                        }
                    }
                    "payment" -> {
                        Text(stringResource(R.string.wh_payment_route), style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
                        if (onSetPayment != null) {
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                SoftChip(stringResource(R.string.wh_route_lc), route == "lc", onClick = { if (!busy && route != "lc") onSetPayment("lc") })
                                SoftChip(stringResource(R.string.wh_route_tt), route == "tt", onClick = { if (!busy && route != "tt") onSetPayment("tt") })
                            }
                        }
                        val summary = detail.paymentMethodSummary?.takeIf { it.isNotBlank() }
                        if (summary != null) {
                            Text(summary, style = MaterialTheme.typography.bodySmall, color = WhPalette.BotanicalDeep, fontWeight = FontWeight.SemiBold)
                        } else if (onSetPayment == null) {
                            Text(stringResource(R.string.wh_route_not_chosen), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                        }
                    }
                    "lc_copy", "tt_copy", "factory_documents" -> {
                        val show = when (key) {
                            "lc_copy" -> route != "tt"
                            "tt_copy" -> route != "lc"
                            else -> true
                        }
                        if (show) {
                            val have = detail.attachments.filter { it.kind == key }
                            have.forEach { p -> WhPaperRow(p, pdfOpener, onOpenPaper) }
                            if (onUpload != null) {
                                TintPillButton(
                                    text = paperUploadLabel(key),
                                    onClick = { onUpload(Choice(key, "")) },
                                    tone = if (key == "factory_documents") Pastel.Peach else Pastel.Sky,
                                    modifier = Modifier.fillMaxWidth(),
                                )
                            } else if (have.isEmpty()) {
                                Text(stringResource(R.string.wh_paper_missing, paperKindTitle(key)), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                            }
                            if (key == "factory_documents") {
                                Text(stringResource(R.string.wh_factory_docs_from_mail), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                            }
                        }
                    }
                }
            }
        }
    }
}

/** PDF · Word · E-mail · Share under a paper: big, plain buttons (owner 2026-12-13). */
@Composable
private fun WhPaperActions(onPdf: () -> Unit, onWord: (() -> Unit)?, onEmail: () -> Unit, onShare: () -> Unit) {
    Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        TintPillButton(text = stringResource(R.string.wh_btn_pdf), onClick = onPdf, tone = Pastel.Lime)
        onWord?.let { TintPillButton(text = stringResource(R.string.wh_btn_word), onClick = it, tone = Pastel.Sky) }
        TintPillButton(text = stringResource(R.string.wh_btn_email), onClick = onEmail, tone = Pastel.Peach)
        TintPillButton(text = stringResource(R.string.wh_share), onClick = onShare, tone = Pastel.Mint)
    }
}

@Composable
private fun WhPaperRow(p: WarehouseImportPaper, pdfOpener: WhPdfOpener, onOpenPaper: ((WarehouseImportPaper) -> Unit)?) {
    val opening = pdfOpener.openingKey() == "paper-${p.id}"
    SoftListRow(
        icon = if (p.mime.startsWith("image/")) CeoIcons.PhotoCamera else CeoIcons.UploadFile,
        tone = Pastel.Mint,
        title = p.label?.takeIf { it.isNotBlank() } ?: p.filename,
        subtitle = if (opening) stringResource(R.string.opening_document) else listOfNotNull(
            p.kindLabel.takeIf { it.isNotBlank() },
            p.uploadedBy,
            if (p.fromEmail) stringResource(R.string.wh_paper_from_email) else null,
        ).joinToString(" · "),
        onClick = onOpenPaper?.let { open -> { open(p) } },
    )
}

@Composable
private fun paperKindTitle(kind: String): String = when (kind) {
    "lc_copy" -> stringResource(R.string.wh_paper_lc_copy)
    "tt_copy" -> stringResource(R.string.wh_paper_tt_copy)
    "factory_documents" -> stringResource(R.string.wh_paper_factory_docs)
    else -> stringResource(R.string.wh_paper_other)
}

@Composable
private fun paperUploadLabel(kind: String): String = when (kind) {
    "lc_copy" -> stringResource(R.string.wh_upload_lc_copy)
    "tt_copy" -> stringResource(R.string.wh_upload_tt_copy)
    else -> stringResource(R.string.wh_upload_factory_docs)
}

@Composable
private fun WarehouseStepHandlingCard(
    detail: WarehouseImportDetail,
    step: WarehouseFlowStep,
    onEditLogistics: (() -> Unit)?,
    onEditDate: (() -> Unit)?,
) {
    val firstShipment = detail.shipments.firstOrNull()
    val vessel = detail.lcFile?.vesselName?.takeIf { it.isNotBlank() }
    val bl = detail.lcFile?.blNumber?.takeIf { it.isNotBlank() }
    val container = detail.lcFile?.containerNumber?.takeIf { it.isNotBlank() } ?: firstShipment?.containerNumber?.takeIf { it.isNotBlank() }
    val carrier = detail.lcFile?.carrier?.takeIf { it.isNotBlank() } ?: firstShipment?.carrier?.takeIf { it.isNotBlank() }
    val eta = detail.lcFile?.eta?.takeIf { it.isNotBlank() } ?: firstShipment?.estimatedArrival?.takeIf { it.isNotBlank() }

    BentoCard(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(stringResource(R.string.wh_step_logistics_title), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                if (step.done) {
                    StatusPill(stringResource(R.string.wh_step_of, step.stepNumber, detail.totalSteps), PillTone.Lime, compact = true)
                }
            }

            if (!step.changedBy.isNullOrBlank() || !step.changedAt.isNullOrBlank()) {
                val who = step.changedBy?.takeIf { it.isNotBlank() }?.let { stringResource(R.string.wh_step_handled_by, it) }
                Text(
                    listOfNotNull(who, step.changedAt?.takeIf { it.isNotBlank() }).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall,
                    fontWeight = FontWeight.SemiBold,
                    color = WhPalette.BotanicalDeep,
                )
            } else if (!step.done) {
                Text(stringResource(R.string.wh_step_pending), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
            }

            if (!step.note.isNullOrBlank()) {
                Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).background(Pastel.Lime.bg).padding(horizontal = 10.dp, vertical = 6.dp)) {
                    Text(step.note, style = MaterialTheme.typography.bodySmall, color = Ims.Ink)
                }
            }

            vessel?.let { WhKeyValueRow(stringResource(R.string.wh_lc_vessel), it) }
            bl?.let { WhKeyValueRow(stringResource(R.string.wh_lc_bl), it) }
            container?.let { WhKeyValueRow(stringResource(R.string.wh_lc_container), it) }
            carrier?.let { WhKeyValueRow(stringResource(R.string.wh_carrier), it) }
            eta?.let { WhKeyValueRow(stringResource(R.string.wh_lc_eta), it) }

            if (onEditDate != null) {
                Spacer(Modifier.height(2.dp))
                TintPillButton(
                    text = stringResource(R.string.wh_edit_date_btn),
                    onClick = onEditDate,
                    tone = Pastel.Lime,
                    modifier = Modifier.fillMaxWidth(),
                )
            }

            if (onEditLogistics != null) {
                Spacer(Modifier.height(2.dp))
                TintPillButton(
                    text = stringResource(R.string.wh_edit_logistics_btn),
                    onClick = onEditLogistics,
                    tone = Pastel.Sky,
                    modifier = Modifier.fillMaxWidth(),
                )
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
    val air = detail.transportMode.equals("air", true)
    val chinaPort = if (air) stringResource(R.string.wh_map_china_airport) else stringResource(R.string.wh_map_china_port)
    val bdPort = if (air) stringResource(R.string.wh_map_dhaka_airport) else stringResource(R.string.wh_map_ctg_port)
    val originLabel = when {
        step.stepNumber <= 2 -> stringResource(R.string.wh_map_china_factory)
        isInlandLeg -> bdPort
        else -> detail.portOfLoading?.takeIf { it.isNotBlank() && !air }?.let { compactPortName(it) } ?: chinaPort
    }
    val destLabel = when {
        step.stepNumber <= 2 -> detail.portOfLoading?.takeIf { it.isNotBlank() && !air }?.let { compactPortName(it) } ?: chinaPort
        isInlandLeg -> detail.warehouseName?.takeIf { it.isNotBlank() } ?: stringResource(R.string.wh_map_dhaka_wh)
        else -> detail.portOfDischarge?.takeIf { it.isNotBlank() && !air }?.let { compactPortName(it) } ?: bdPort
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
        Icon(CeoIcons.KeyboardDoubleArrowRight, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(24.dp))
    }
}

@Composable
private fun WarehouseImportDetailsPanel(detail: WarehouseImportDetail, onCancelClick: (() -> Unit)?) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        // Expected arrival and whether it is late or stuck at the port (CEO-007).
        if (detail.eta != null || detail.portOverdue || detail.late || detail.atPortSince != null) {
            BentoCard(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.wh_arrival_section), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                    ImportAlertPill(detail.portOverdue, detail.daysAtPort, detail.late, detail.daysLate)
                }
                Spacer(Modifier.height(8.dp))
                detail.eta?.let { WhKeyValueRow(stringResource(R.string.wh_eta), it) }
                detail.atPortSince?.let { WhKeyValueRow(stringResource(R.string.wh_at_port_since), it + " · " + stringResource(R.string.import_days_at_port, detail.daysAtPort)) }
            }
        }
        // Supplier & Money summary
        BentoCard(Modifier.fillMaxWidth()) {
            Text(stringResource(R.string.wh_money_section), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            WhKeyValueRow(stringResource(R.string.wh_tile_suppliers), detail.supplierName)
            com.zamzamint.ims.ui.components.PhoneActions(detail.supplierPhone, Modifier.padding(bottom = 4.dp))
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
    onDownloadDoc: suspend (type: String) -> com.zamzamint.ims.data.DocFile,
    onOpenLc: (companyId: Long, lcId: Long) -> Unit,
    onCreateLc: (() -> Unit)? = null,
    onOpenPaper: ((WarehouseImportPaper) -> Unit)? = null,
    onUploadOther: (() -> Unit)? = null,
) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        SoftSection(stringResource(R.string.wh_trade_docs))
        detail.documents.forEach { doc ->
            val opening = pdfOpener.openingKey() == "doc-${doc.type}"
            SoftListRow(
                icon = CeoIcons.Description,
                tone = if (doc.ready) Pastel.Lime else Pastel.Neutral,
                title = doc.title,
                subtitle = if (doc.ready) (doc.number ?: stringResource(R.string.wh_doc_ready)) else (doc.missingReason ?: ""),
                onClick = { pdfOpener.open("doc-${doc.type}") { onDownloadDoc(doc.type) } },
                trailing = {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        StatusPill(
                            stringResource(if (opening) R.string.opening_document else R.string.download),
                            if (doc.ready) PillTone.Lime else PillTone.Amber,
                            compact = true,
                        )
                        if (doc.ready) {
                            GlassIconButton(CeoIcons.Email, stringResource(R.string.wh_btn_email), onClick = { pdfOpener.email("mail-${doc.type}", detail.emailDrafts[doc.type]) { onDownloadDoc(doc.type) } }, size = 36.dp)
                            GlassIconButton(CeoIcons.Share, stringResource(R.string.wh_share), onClick = { pdfOpener.share("share-${doc.type}") { onDownloadDoc(doc.type) } }, size = 36.dp)
                        }
                    }
                },
            )
        }

        // The journey's papers: the bank's LC / TT copy, factory documents, other (owner 2026-12-10).
        SoftSection(stringResource(R.string.wh_import_papers))
        if (detail.attachments.isEmpty()) {
            Text(stringResource(R.string.wh_no_papers_yet), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        }
        detail.attachments.forEach { p -> WhPaperRow(p, pdfOpener, onOpenPaper) }
        if (onUploadOther != null) {
            TintPillButton(text = stringResource(R.string.wh_upload_other_paper), onClick = onUploadOther, tone = Pastel.Sky, modifier = Modifier.fillMaxWidth())
        }

        SoftSection(stringResource(R.string.wh_linked_lc))
        val lc = detail.lcFile
        if (lc != null) {
            BentoCard(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    PastelBadge(CeoIcons.AccountBalance, Pastel.Sky, 42.dp)
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) {
                        Text(lc.lcNumber?.takeIf { it.isNotBlank() } ?: stringResource(R.string.wh_lc_not_opened), fontWeight = FontWeight.Bold, color = Ims.Ink)
                        Text(listOfNotNull(lc.lcBank, Money.full(lc.lcValueUsd, "USD")).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                    }
                    StatusPill(lc.stageLabel, PillTone.Lime, compact = true)
                }
                Spacer(Modifier.height(10.dp))
                lc.vesselName?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_vessel), it) }
                lc.blNumber?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_bl), it) }
                lc.containerNumber?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_container), it) }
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
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text(stringResource(R.string.wh_no_lc_linked), color = Ims.TextMuted)
                    if (onCreateLc != null) {
                        LimeActionButton(
                            text = stringResource(R.string.wh_new_lc),
                            onClick = onCreateLc,
                            modifier = Modifier.fillMaxWidth(),
                            compact = true,
                        )
                    }
                }
            }
        }

        if (detail.shipments.isNotEmpty()) {
            SoftSection(stringResource(R.string.wh_tile_shipments))
            detail.shipments.forEach { s ->
                SoftListRow(
                    icon = CeoIcons.LocalShipping,
                    tone = Pastel.Lavender,
                    title = s.trackingNumber,
                    subtitle = listOfNotNull(s.carrier, s.containerNumber, s.estimatedArrival?.let { stringResource(R.string.wh_eta_short, it) }).joinToString(" · "),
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
                    PastelBadge(CeoIcons.Calculate, Pastel.Lime, 44.dp)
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

/** Corrects the day, and the note, of a step already done (owner 2026-12-26). */
@Composable
internal fun StepDateDialog(
    stepLabel: String,
    initialDate: String?,
    initialNote: String?,
    onDismiss: () -> Unit,
    onSignedOut: () -> Unit,
    onSave: suspend (date: String, note: String?) -> Unit,
) {
    val scope = rememberCoroutineScope()
    var date by remember { mutableStateOf(initialDate.orEmpty()) }
    var note by remember { mutableStateOf(initialNote.orEmpty()) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_edit_date_title, stepLabel)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                com.zamzamint.ims.ui.components.PickDateField(
                    value = date,
                    onChange = { date = it },
                    label = stringResource(R.string.mgr_date),
                    max = com.zamzamint.ims.platform.time.LocalDate.now(),
                )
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
                enabled = !busy && date.isNotBlank(),
                onClick = {
                    busy = true
                    error = null
                    scope.launch {
                        runCatching { onSave(date, note.trim().takeIf { it.isNotBlank() }) }
                            .onFailure {
                                if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                                else error = it
                            }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.mgr_save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

@Composable
private fun AdvanceImportDialog(
    target: Choice,
    isFinalReceive: Boolean,
    withoutBankCopy: Boolean,
    onDismiss: () -> Unit,
    onConfirm: suspend (note: String?, date: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var note by remember { mutableStateOf("") }
    val today = remember { com.zamzamint.ims.platform.time.LocalDate.now().toString() }
    var date by remember { mutableStateOf(today) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_advance_confirm_title, target.label)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(stringResource(if (isFinalReceive) R.string.wh_advance_received_warn else R.string.wh_advance_milestone_note))
                if (withoutBankCopy) Text(stringResource(R.string.wh_moving_without_bank_copy), fontWeight = FontWeight.SemiBold)
                com.zamzamint.ims.ui.components.PickDateField(
                    value = date,
                    onChange = { date = it },
                    label = stringResource(R.string.mgr_date),
                    max = com.zamzamint.ims.platform.time.LocalDate.now(),
                )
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
                        runCatching { onConfirm(note.trim().takeIf { it.isNotBlank() }, date.takeIf { it != today }) }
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
            tone = com.zamzamint.ims.ui.components.DialogTone.Danger,
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_cancel_confirm_title)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.wh_cancel_confirm_body))
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = {
            TextButton(danger = true, 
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
            ) { Text(stringResource(R.string.wh_cancel_import)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.wh_keep_it)) } },
    )
}

@Composable
private fun EditImportLogisticsDialog(
    detail: WarehouseImportDetail,
    onDismiss: () -> Unit,
    onSave: suspend (UpdateImportLogisticsRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    val ship = detail.shipments.firstOrNull()
    val lc = detail.lcFile
    var vessel by remember { mutableStateOf(lc?.vesselName.orEmpty()) }
    var blNumber by remember { mutableStateOf(lc?.blNumber.orEmpty()) }
    var containerNo by remember { mutableStateOf(lc?.containerNumber ?: ship?.containerNumber.orEmpty()) }
    var carrier by remember { mutableStateOf(lc?.carrier ?: ship?.carrier.orEmpty()) }
    var eta by remember { mutableStateOf(lc?.eta ?: ship?.estimatedArrival.orEmpty()) }
    var etd by remember { mutableStateOf(lc?.etd.orEmpty()) }
    var portLoading by remember { mutableStateOf(detail.portOfLoading.orEmpty()) }
    var portDischarge by remember { mutableStateOf(detail.portOfDischarge.orEmpty()) }
    var note by remember { mutableStateOf(detail.note.orEmpty()) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_edit_logistics_title)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (detail.canEditLc) {
                    OutlinedTextField(value = vessel, onValueChange = { vessel = it }, label = { Text(stringResource(R.string.wh_lc_vessel)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = blNumber, onValueChange = { blNumber = it }, label = { Text(stringResource(R.string.wh_lc_bl)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                }
                OutlinedTextField(value = containerNo, onValueChange = { containerNo = it }, label = { Text(stringResource(R.string.wh_lc_container)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = carrier, onValueChange = { carrier = it }, label = { Text(stringResource(R.string.wh_carrier)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                WhDateField(stringResource(R.string.wh_etd), etd, { etd = it }, Modifier.fillMaxWidth())
                WhDateField(stringResource(R.string.wh_eta_hint), eta, { eta = it }, Modifier.fillMaxWidth())
                OutlinedTextField(value = portLoading, onValueChange = { portLoading = it }, label = { Text(stringResource(R.string.wh_port_loading)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = portDischarge, onValueChange = { portDischarge = it }, label = { Text(stringResource(R.string.wh_port_discharge)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text(stringResource(R.string.wh_note_optional)) }, maxLines = 3, modifier = Modifier.fillMaxWidth())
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
                        runCatching {
                            onSave(
                                UpdateImportLogisticsRequest(
                                    portOfLoading = portLoading.trim().ifBlank { null },
                                    portOfDischarge = portDischarge.trim().ifBlank { null },
                                    carrier = carrier.trim().ifBlank { null },
                                    vesselName = if (detail.canEditLc) vessel.trim().ifBlank { null } else null,
                                    blNumber = if (detail.canEditLc) blNumber.trim().ifBlank { null } else null,
                                    containerNumber = containerNo.trim().ifBlank { null },
                                    etd = etd.trim().ifBlank { null },
                                    eta = eta.trim().ifBlank { null },
                                    note = note.trim().ifBlank { null },
                                ),
                            )
                        }.onFailure {
                            if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                            else error = it
                        }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

@Composable
private fun QuickCreateLcForPurchaseDialog(
    purchaseId: Long,
    purchaseNumber: String,
    onDismiss: () -> Unit,
    onCreate: suspend (CreateWarehouseLcRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var lcNumber by remember { mutableStateOf("") }
    var lcBank by remember { mutableStateOf("") }
    var lcValueUsd by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text("${stringResource(R.string.wh_new_lc)} · $purchaseNumber") },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = lcNumber, onValueChange = { lcNumber = it }, label = { Text(stringResource(R.string.wh_lc_number_field)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = lcBank, onValueChange = { lcBank = it }, label = { Text(stringResource(R.string.wh_lc_bank)) }, singleLine = false, maxLines = 2, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = lcValueUsd, onValueChange = { lcValueUsd = it }, label = { Text(stringResource(R.string.wh_lc_value)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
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
                        runCatching {
                            onCreate(
                                CreateWarehouseLcRequest(
                                    purchaseId = purchaseId,
                                    stage = if (lcNumber.isNotBlank()) "lc_opened" else "pi_received",
                                    docStatus = "awaiting_docs",
                                    lcNumber = lcNumber.trim().ifBlank { null },
                                    lcBank = lcBank.trim().ifBlank { null },
                                    lcValueUsd = lcValueUsd.trim().ifBlank { null },
                                ),
                            )
                        }.onFailure {
                            if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                            else error = it
                        }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.wh_lc_create_btn)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

// ================================================================ W3: LC Files List & Detail

@Composable
fun WarehouseLcListScreen(
    session: Session,
    initialCompanyId: Long? = null,
    load: suspend (stage: String, q: String, companyId: Long?) -> WarehouseLcList,
    loadCreateOptions: suspend (companyId: Long?) -> WarehouseLcCreateOptions,
    onCreateLc: suspend (companyId: Long, req: CreateWarehouseLcRequest) -> WarehouseLcDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenLc: (WarehouseLcRow) -> Unit,
    onOpenCreatedLc: (companyId: Long, lcId: Long) -> Unit,
) {
    var query by rememberSaveable { mutableStateOf("") }
    var companyId by rememberSaveable { mutableStateOf(initialCompanyId) }
    var canCreate by remember { mutableStateOf(false) }
    var showCreate by remember { mutableStateOf(false) }
    var reload by remember { mutableIntStateOf(0) }

    PageFrame(
        title = stringResource(R.string.wh_lc_title),
        session = session,
        onBack = onBack,
        info = stringResource(R.string.term_lc),
        action = {
            if (canCreate) {
                GlassIconButton(CeoIcons.Add, stringResource(R.string.wh_new_lc), { showCreate = true })
            }
        },
    ) {
        Column(Modifier.fillMaxSize()) {
            SoftSearchField(query, { query = it }, stringResource(R.string.wh_search_lc))
            Loadable(load = { load("", query, companyId).also { canCreate = it.canCreate } }, onSignedOut = onSignedOut, reloadKey = "$query|${companyId ?: 0L}|$reload") { data ->
                val columns = whRowColumns()
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    if (data.companies.size > 1 && initialCompanyId == null) {
                        item {
                            WarehouseCompanyStrip(
                                companies = data.companies,
                                selectedCompanyId = companyId,
                                onSelect = { companyId = it },
                                forLc = true,
                            )
                        }
                    }
                    item {
                        BentoSummary(
                            value = data.openCount.toString(),
                            label = stringResource(R.string.wh_open_lc),
                            icon = CeoIcons.AccountBalance,
                            modifier = Modifier.padding(top = 4.dp),
                            action = if (data.canCreate) {
                                { WhitePillButton(stringResource(R.string.wh_new_lc), { showCreate = true }, icon = CeoIcons.Add) }
                            } else null,
                            stats = listOf(
                                BentoStat(data.clearedCount.toString(), stringResource(R.string.wh_lc_cleared_count), CeoIcons.CheckCircle, Pastel.Mint),
                                BentoStat(data.discrepancyCount.toString(), stringResource(R.string.wh_lc_discrepancy_count), CeoIcons.Info, Pastel.Rose),
                            ),
                        )
                    }
                    if (data.items.isEmpty()) item { SoftEmpty() }
                    whGridItems(data.items, columns, key = { "${it.companyId}-${it.id}" }) { row ->
                        SoftListRow(
                            icon = CeoIcons.AccountBalance,
                            tone = if (row.stage == "cleared") Pastel.Mint else Pastel.Sky,
                            title = row.lcNumber?.takeIf { it.isNotBlank() } ?: stringResource(R.string.wh_lc_not_opened),
                            subtitle = listOfNotNull(row.companyName.takeIf { it.isNotBlank() }, row.supplierName, Money.full(row.lcValueUsd, "USD"), row.stageLabel).joinToString(" · "),
                            onClick = { onOpenLc(row) },
                            trailing = { StatusPill(row.docStatusLabel, if (row.docStatus == "released") PillTone.Lime else if (row.docStatus == "discrepancy_pending") PillTone.Red else PillTone.Amber, compact = true) },
                        )
                    }
                    item { Spacer(Modifier.height(pageBottom())) }
                }
            }
        }
    }

    if (showCreate) {
        CreateLcDialog(
            initialCompanyId = companyId,
            loadOptions = loadCreateOptions,
            onDismiss = { showCreate = false },
            onCreate = { cId, req ->
                val created = onCreateLc(cId, req)
                showCreate = false
                reload++
                onOpenCreatedLc(created.companyId, created.id)
            },
            onSignedOut = onSignedOut,
        )
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun CreateLcDialog(
    initialCompanyId: Long?,
    loadOptions: suspend (companyId: Long?) -> WarehouseLcCreateOptions,
    onDismiss: () -> Unit,
    onCreate: suspend (companyId: Long, req: CreateWarehouseLcRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var pickedCompany by remember { mutableStateOf(initialCompanyId) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    // The form's state lives here so the Create button can sit in the dialog's own button row,
    // always visible on a small phone (CEO-005: it was at the bottom of the scrolling form).
    var loaded by remember { mutableStateOf<WarehouseLcCreateOptions?>(null) }
    var selectedPurchase by remember { mutableStateOf<WarehouseLcPurchaseOption?>(null) }
    var stage by remember { mutableStateOf("pi_received") }
    var docStatus by remember { mutableStateOf("awaiting_docs") }
    var lcNumber by remember { mutableStateOf("") }
    var lcBank by remember { mutableStateOf("") }
    var lcValueUsd by remember { mutableStateOf("") }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_new_lc)) },
        text = {
            Loadable(load = { loadOptions(pickedCompany) }, onSignedOut = onSignedOut, reloadKey = pickedCompany ?: 0L) { opts ->
                LaunchedEffect(opts) {
                    if (loaded?.companyId != opts.companyId) {
                        selectedPurchase = opts.purchases.firstOrNull()
                        stage = opts.stages.firstOrNull()?.key ?: "pi_received"
                        docStatus = opts.docStatuses.firstOrNull()?.key ?: "awaiting_docs"
                        lcNumber = ""; lcBank = ""; lcValueUsd = ""
                    }
                    loaded = opts
                }

                Column(Modifier.heightIn(max = 380.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (opts.companies.size > 1 && initialCompanyId == null) {
                        Text(stringResource(R.string.wh_purchase_company), fontWeight = FontWeight.Bold, color = Ims.Ink)
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            opts.companies.forEach { c ->
                                SoftChip(c.name, c.id == opts.companyId, onClick = { pickedCompany = c.id })
                            }
                        }
                    }

                    Text(stringResource(R.string.wh_lc_pick_purchase), fontWeight = FontWeight.Bold, color = Ims.Ink)
                    if (opts.purchases.isEmpty()) {
                        Text(stringResource(R.string.wh_lc_no_purchases), color = Ims.TextMuted, style = MaterialTheme.typography.bodyMedium)
                    } else {
                        opts.purchases.forEach { p ->
                            Row(
                                Modifier.fillMaxWidth().pressable { selectedPurchase = p },
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                RadioButton(selected = selectedPurchase?.id == p.id, onClick = { selectedPurchase = p })
                                Column {
                                    Text(p.purchaseNumber, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                                    Text(listOfNotNull(p.supplierName, p.purchaseDate).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                                }
                            }
                        }

                        OutlinedTextField(value = lcNumber, onValueChange = { lcNumber = it }, label = { Text(stringResource(R.string.wh_lc_number_field)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                        OutlinedTextField(value = lcBank, onValueChange = { lcBank = it }, label = { Text(stringResource(R.string.wh_lc_bank)) }, singleLine = false, maxLines = 2, modifier = Modifier.fillMaxWidth())
                        OutlinedTextField(value = lcValueUsd, onValueChange = { lcValueUsd = it }, label = { Text(stringResource(R.string.wh_lc_value)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())

                        Text(stringResource(R.string.wh_lc_stage), fontWeight = FontWeight.Bold, color = Ims.Ink)
                        FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            opts.stages.forEach { st -> SoftChip(st.label, stage == st.key, onClick = { stage = st.key }) }
                        }

                        Text(stringResource(R.string.wh_lc_doc_status), fontWeight = FontWeight.Bold, color = Ims.Ink)
                        FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            opts.docStatuses.forEach { ds -> SoftChip(ds.label, docStatus == ds.key, onClick = { docStatus = ds.key }) }
                        }

                        error?.let { ErrorLine(errorText(it)) }
                    }
                }
            }
        },
        confirmButton = {
            val opts = loaded
            TextButton(
                enabled = !busy && opts != null && selectedPurchase != null && opts.companyId != null,
                onClick = {
                    val o = opts ?: return@TextButton
                    val targetPurchase = selectedPurchase ?: return@TextButton
                    val targetCompany = o.companyId ?: return@TextButton
                    busy = true
                    error = null
                    scope.launch {
                        runCatching {
                            onCreate(
                                targetCompany,
                                CreateWarehouseLcRequest(
                                    purchaseId = targetPurchase.id,
                                    stage = stage,
                                    docStatus = docStatus,
                                    lcNumber = lcNumber.trim().ifBlank { null },
                                    lcBank = lcBank.trim().ifBlank { null },
                                    lcValueUsd = lcValueUsd.trim().ifBlank { null },
                                ),
                            )
                        }.onFailure {
                            if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                            else error = it
                        }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.wh_lc_create_btn), fontWeight = FontWeight.Bold) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

@Composable
fun WarehouseLcDetailScreen(
    session: Session,
    load: suspend () -> WarehouseLcDetail,
    onUpdateLc: suspend (UpdateWarehouseLcRequest) -> WarehouseLcDetail,
    onNextStage: suspend () -> WarehouseLcDetail,
    onUploadAttachment: suspend (filename: String, mime: String, bytes: ByteArray, label: String?) -> WarehouseLcDetail,
    onDownloadAttachment: suspend (attachment: WarehouseLcAttachment) -> com.zamzamint.ims.data.DocFile,
    onDownloadPaper: suspend (document: String) -> com.zamzamint.ims.data.DocFile,
    onOpenLandedCost: (companyId: Long, lcId: Long) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var confirmNext by remember { mutableStateOf<Choice?>(null) }
    var editOpen by remember { mutableStateOf(false) }
    var uploadOpen by remember { mutableStateOf(false) }
    var latestLc by remember { mutableStateOf<WarehouseLcDetail?>(null) }
    val pdfOpener = rememberWhPdfOpener()

    PageFrame(
        title = stringResource(R.string.wh_lc_title),
        session = session,
        onBack = onBack,
        action = {
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                WhInfoTip(stringResource(R.string.wh_lc_web_info))
                if (latestLc?.canEdit == true) {
                    GlassIconButton(CeoIcons.Edit, stringResource(R.string.wh_lc_edit_btn), { editOpen = true }, size = 40.dp)
                }
            }
        },
    ) {
        Loadable(load = { load().also { latestLc = it } }, onSignedOut = onSignedOut, reloadKey = reload) { lc ->
            // The pieces of the page, shared by the phone list and the desktop columns.
            val summaryCard: @Composable () -> Unit = {
                BentoSummary(
                    value = lc.lcNumber?.takeIf { it.isNotBlank() } ?: stringResource(R.string.wh_lc_not_opened),
                    label = listOfNotNull(lc.supplierName, lc.stageLabel).joinToString(" · "),
                    icon = CeoIcons.AccountBalance,
                    modifier = Modifier.padding(top = 4.dp),
                    action = lc.nextStage?.let { next ->
                        { WhitePillButton(stringResource(R.string.wh_lc_next_stage, next.label), { confirmNext = next }) }
                    },
                    stats = listOf(
                        BentoStat(Money.full(lc.lcValueUsd, "USD"), stringResource(R.string.wh_lc_value), CeoIcons.Payments, Pastel.Lime),
                        BentoStat(lc.docStatusLabel, stringResource(R.string.col_status), CeoIcons.Description, Pastel.Sky),
                    ),
                )
            }
            val stagesCard: @Composable () -> Unit = {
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
            val bankCard: @Composable () -> Unit = {
                BentoCard(Modifier.fillMaxWidth()) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(R.string.wh_lc_bank_info), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                        if (lc.canEdit) {
                            TintPillButton(text = stringResource(R.string.wh_lc_edit_btn), onClick = { editOpen = true }, tone = Pastel.Sky)
                        }
                    }
                    Spacer(Modifier.height(8.dp))
                    lc.lcBank?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_lc_bank), it) }
                    WhKeyValueRow(stringResource(R.string.wh_lc_value), Money.full(lc.lcValueUsd, "USD"), bold = true)
                    lc.marginPercent?.let { WhKeyValueRow(stringResource(R.string.wh_lc_margin), "$it%") }
                    lc.carrier?.takeIf { it.isNotBlank() }?.let { WhKeyValueRow(stringResource(R.string.wh_carrier), it) }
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
            val uploadsHeader: @Composable () -> Unit = {
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                    Box(Modifier.weight(1f)) { SoftSection(stringResource(R.string.wh_lc_uploads_section)) }
                    if (lc.canEdit) {
                        TintPillButton(text = stringResource(R.string.wh_lc_upload_btn), onClick = { uploadOpen = true }, tone = Pastel.Lime)
                    }
                }
            }
            val uploadsEmpty: @Composable () -> Unit = {
                BentoCard(Modifier.fillMaxWidth()) {
                    Text(stringResource(R.string.wh_lc_upload_empty), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                }
            }
            val attachmentRow: @Composable (WarehouseLcAttachment) -> Unit = { att ->
                val opening = pdfOpener.openingKey() == "att-${att.id}"
                SoftListRow(
                    icon = CeoIcons.UploadFile,
                    tone = Pastel.Sky,
                    title = att.label?.takeIf { it.isNotBlank() } ?: att.filename,
                    subtitle = listOfNotNull(att.filename.takeIf { !att.label.isNullOrBlank() }, att.uploadedBy, att.createdAt).joinToString(" · "),
                    onClick = { pdfOpener.open("att-${att.id}") { onDownloadAttachment(att) } },
                    trailing = {
                        StatusPill(
                            stringResource(if (opening) R.string.opening_document else R.string.download),
                            PillTone.Lime,
                            compact = true,
                        )
                    },
                )

            }
            val paperRow: @Composable (WarehouseLcPaper) -> Unit = { paper ->
                val opening = pdfOpener.openingKey() == "lc-${paper.key}"
                SoftListRow(
                    icon = CeoIcons.Description,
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
            if (isDesktop()) {
                // Desktop (DESKTOP-WEB-PLAN.md §4): the summary across the top, the papers on the
                // left in two columns, the stages and the bank facts in a side column.
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 4.dp, bottom = pageBottom()),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    summaryCard()
                    WhSplit(
                        main = {
                            uploadsHeader()
                            if (lc.attachments.isEmpty()) uploadsEmpty() else WhGrid(lc.attachments, whSplitRowColumns()) { attachmentRow(it) }
                            SoftSection(stringResource(R.string.wh_lc_papers))
                            WhGrid(lc.papers, whSplitRowColumns()) { paperRow(it) }
                        },
                        side = {
                            stagesCard()
                            bankCard()
                        },
                    )
                }
            } else {
            LazyColumn(
                Modifier.fillMaxSize().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item { summaryCard() }

                // 6-stage progress
                item { stagesCard() }

                // Bank & Vessel details + Edit button
                item { bankCard() }

                // Uploaded LC papers & scans (camera or PDF/JPG/PNG)
                item { uploadsHeader() }
                if (lc.attachments.isEmpty()) {
                    item { uploadsEmpty() }
                } else {
                    items(lc.attachments, key = { "att-${it.id}" }) { att -> attachmentRow(att) }
                }

                // 5 LC PDF Papers (kept unchanged)
                item { SoftSection(stringResource(R.string.wh_lc_papers)) }
                items(lc.papers, key = { it.key }) { paper -> paperRow(paper) }

                item { Spacer(Modifier.height(pageBottom())) }
            }
            }

            if (editOpen) {
                EditLcDialog(
                    lc = lc,
                    onDismiss = { editOpen = false },
                    onSave = { req ->
                        onUpdateLc(req)
                        editOpen = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
            }

            if (uploadOpen) {
                UploadLcPaperDialog(
                    onDismiss = { uploadOpen = false },
                    onUpload = { name, mime, bytes, label ->
                        onUploadAttachment(name, mime, bytes, label)
                        uploadOpen = false
                        reload++
                    },
                    onSignedOut = onSignedOut,
                )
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

@Composable
private fun EditLcDialog(
    lc: WarehouseLcDetail,
    onDismiss: () -> Unit,
    onSave: suspend (UpdateWarehouseLcRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var lcBank by remember { mutableStateOf(lc.lcBank.orEmpty()) }
    var lcNumber by remember { mutableStateOf(lc.lcNumber.orEmpty()) }
    var lcDate by remember { mutableStateOf(lc.lcDate.orEmpty()) }
    var lcValueUsd by remember { mutableStateOf(lc.lcValueUsd) }
    var marginPct by remember { mutableStateOf(lc.marginPercent.orEmpty()) }
    var vessel by remember { mutableStateOf(lc.vesselName.orEmpty()) }
    var carrier by remember { mutableStateOf(lc.carrier.orEmpty()) }
    var blNumber by remember { mutableStateOf(lc.blNumber.orEmpty()) }
    var containerNo by remember { mutableStateOf(lc.containerNumber.orEmpty()) }
    var etd by remember { mutableStateOf(lc.etd.orEmpty()) }
    var eta by remember { mutableStateOf(lc.eta.orEmpty()) }
    var docStatus by remember { mutableStateOf(lc.docStatus) }
    var note by remember { mutableStateOf(lc.note.orEmpty()) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(stringResource(R.string.wh_lc_edit_title), modifier = Modifier.weight(1f))
                WhInfoTip(stringResource(R.string.wh_lc_web_info))
            }
        },
        text = {
            Column(Modifier.heightIn(max = 420.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = lcBank, onValueChange = { lcBank = it }, label = { Text(stringResource(R.string.wh_lc_bank)) }, maxLines = 2, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = lcNumber, onValueChange = { lcNumber = it }, label = { Text(stringResource(R.string.wh_lc_number_field)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                WhDateField(stringResource(R.string.wh_lc_date_field), lcDate, { lcDate = it }, Modifier.fillMaxWidth())
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = lcValueUsd, onValueChange = { lcValueUsd = it }, label = { Text(stringResource(R.string.wh_lc_value)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1.3f))
                    OutlinedTextField(value = marginPct, onValueChange = { marginPct = it }, label = { Text(stringResource(R.string.wh_lc_margin)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(0.9f))
                }
                OutlinedTextField(value = vessel, onValueChange = { vessel = it }, label = { Text(stringResource(R.string.wh_lc_vessel)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = carrier, onValueChange = { carrier = it }, label = { Text(stringResource(R.string.wh_carrier)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = blNumber, onValueChange = { blNumber = it }, label = { Text(stringResource(R.string.wh_lc_bl)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = containerNo, onValueChange = { containerNo = it }, label = { Text(stringResource(R.string.wh_lc_container)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                WhDateField(stringResource(R.string.wh_etd), etd, { etd = it }, Modifier.fillMaxWidth())
                WhDateField(stringResource(R.string.wh_eta_hint), eta, { eta = it }, Modifier.fillMaxWidth())

                if (lc.docStatusOptions.isNotEmpty()) {
                    Text(stringResource(R.string.wh_lc_doc_status), fontWeight = FontWeight.Bold, color = Ims.Ink)
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        lc.docStatusOptions.forEach { ds ->
                            SoftChip(ds.label, docStatus == ds.key, onClick = { docStatus = ds.key })
                        }
                    }
                }
                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text(stringResource(R.string.wh_note_optional)) }, maxLines = 3, modifier = Modifier.fillMaxWidth())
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
                        runCatching {
                            onSave(
                                UpdateWarehouseLcRequest(
                                    lcBank = lcBank.trim().ifBlank { null },
                                    lcNumber = lcNumber.trim().ifBlank { null },
                                    lcDate = lcDate.trim().ifBlank { null },
                                    lcValueUsd = lcValueUsd.trim().ifBlank { null },
                                    marginPercent = marginPct.trim().ifBlank { null },
                                    vesselName = vessel.trim().ifBlank { null },
                                    carrier = carrier.trim().ifBlank { null },
                                    blNumber = blNumber.trim().ifBlank { null },
                                    containerNumber = containerNo.trim().ifBlank { null },
                                    etd = etd.trim().ifBlank { null },
                                    eta = eta.trim().ifBlank { null },
                                    docStatus = docStatus,
                                    note = note.trim().ifBlank { null },
                                ),
                            )
                        }.onFailure {
                            if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                            else error = it
                        }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

@Composable
private fun UploadLcPaperDialog(
    title: String? = null,
    onDismiss: () -> Unit,
    onUpload: suspend (filename: String, mime: String, bytes: ByteArray, label: String?) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var label by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var tooBig by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    fun submitUri(uri: com.zamzamint.ims.platform.PlatformFile, isCameraPhoto: Boolean) {
        busy = true
        tooBig = false
        error = null
        scope.launch {
            val payload = withContext(IoDispatcher) {
                if (isCameraPhoto) {
                    readPhoto(uri, 1800)?.let { p -> Triple("lc-scan-${nowMillis()}.jpg", p.type, p.bytes) }
                } else {
                    uri.readPicked(10 * 1024 * 1024L, "lc-paper.pdf", "application/pdf", guessType = true)
                }
            }
            if (payload == null) {
                tooBig = true
                busy = false
                return@launch
            }
            runCatching {
                onUpload(payload.first, payload.second, payload.third, label.trim().ifBlank { null })
            }.onFailure {
                if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                else error = it
            }
            busy = false
        }
    }

    val camera = com.zamzamint.ims.platform.rememberCamera { file -> if (file != null) submitUri(file, true) }
    val docPicker = rememberFilePicker(arrayOf("application/pdf", "image/jpeg", "image/png")) { files ->
        files.firstOrNull()?.let { submitUri(it, false) }
    }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(title ?: stringResource(R.string.wh_lc_upload_btn)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(
                    value = label,
                    onValueChange = { label = it },
                    label = { Text(stringResource(R.string.wh_lc_upload_label)) },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth(),
                )
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    TintPillButton(
                        text = stringResource(R.string.wh_lc_upload_camera),
                        onClick = {
                            if (!busy) camera()
                        },
                        tone = Pastel.Lime,
                        modifier = Modifier.weight(1f),
                    )
                    TintPillButton(
                        text = stringResource(R.string.wh_lc_upload_file),
                        onClick = {
                            if (!busy) docPicker()
                        },
                        tone = Pastel.Sky,
                        modifier = Modifier.weight(1f),
                    )
                }
                if (tooBig) ErrorLine(stringResource(R.string.wh_lc_upload_too_big))
                error?.let { ErrorLine(errorText(it)) }
            }
        },
        confirmButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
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

    PageFrame(stringResource(R.string.wh_landed_title), session, onBack, info = stringResource(R.string.term_landed_cost)) {
        Loadable(load = load, onSignedOut = onSignedOut, reloadKey = reload) { sheet ->
            val columns = desktopColumns(minCell = 380.dp, max = 2)
            LazyColumn(
                Modifier.fillMaxSize().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoSummary(
                        value = Money.full(sheet.total, sheet.currency),
                        label = listOfNotNull(sheet.lcNumber ?: sheet.purchaseNumber, sheet.supplierName).joinToString(" · "),
                        icon = CeoIcons.Calculate,
                        modifier = Modifier.padding(top = 4.dp),
                        action = { WhitePillButton(stringResource(R.string.wh_landed_add_cost), { showAdd = true }, icon = CeoIcons.Add) },
                        stats = listOf(
                            BentoStat(Money.full(sheet.goodsBdt, sheet.currency), stringResource(R.string.wh_landed_goods), CeoIcons.Store, Pastel.Sky),
                            BentoStat(Money.full(sheet.costs, sheet.currency), stringResource(R.string.wh_landed_costs), CeoIcons.ReceiptLong, Pastel.Amber),
                        ),
                    )
                }

                if (!sheet.appliedAt.isNullOrBlank()) {
                    item {
                        BentoCard(Modifier.fillMaxWidth()) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                PastelBadge(CeoIcons.CheckCircle, Pastel.Mint, 36.dp)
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
                    whGridItems(sheet.lines, columns, key = { it.id }) { line ->
                        SoftListRow(
                            icon = CeoIcons.ReceiptLong,
                            tone = Pastel.Amber,
                            title = line.label,
                            // The amount leads the second line, so the cost's name has the whole width (CEO-022).
                            subtitle = listOfNotNull(Money.full(line.amount, sheet.currency), line.sourceLabel, line.paidOn, line.note).joinToString(" · "),
                            trailing = {
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Box(
                                        Modifier.size(34.dp).clip(CircleShape).background(Pastel.Rose.bg).pressable { deleteTarget = line },
                                        contentAlignment = Alignment.Center,
                                    ) {
                                        Icon(CeoIcons.DeleteOutline, contentDescription = stringResource(R.string.wh_landed_remove_btn), tint = Pastel.Rose.fg, modifier = Modifier.size(18.dp))
                                    }
                                }
                            },
                        )
                    }
                }

                // Per-item landed unit cost share
                if (sheet.items.isNotEmpty()) {
                    item { SoftSection(stringResource(R.string.wh_landed_items_share)) }
                    whGridItems(sheet.items, columns, key = { it.product }) { item ->
                        SoftListRow(
                            icon = CeoIcons.Inventory2,
                            tone = Pastel.Lime,
                            title = item.product,
                            subtitle = stringResource(R.string.wh_landed_unit_line, item.quantity, item.share, Money.full(item.landedUnit, sheet.currency)),
                            trailing = { StatusPill(Money.full(item.landedUnit, sheet.currency), PillTone.Lime, compact = true) },
                        )
                    }
                }

                if (sheet.canApply) {
                    item {
                        // Desktop: a button that reads well, not one stretched across the page (DESKTOP-WEB-PLAN.md §4).
                        WhNarrow(420.dp) {
                            LimeActionButton(
                                text = stringResource(R.string.wh_landed_apply_btn),
                                onClick = { confirmApply = true },
                                modifier = Modifier.fillMaxWidth().padding(top = 6.dp),
                            )
                        }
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
            SoftSearchField(query, { query = it }, stringResource(R.string.wh_search_shipments))

            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = "$query|$reload") { data ->
                val columns = whRowColumns()
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item {
                        BentoSummary(
                            value = data.activeShipmentsCount.toString(),
                            label = stringResource(R.string.wh_active_shipments),
                            icon = CeoIcons.LocalShipping,
                            modifier = Modifier.padding(top = 4.dp),
                            stats = listOf(
                                BentoStat(data.activeContainersCount.toString(), stringResource(R.string.wh_active_containers), CeoIcons.Inventory2, Pastel.Sky) { tab = 1 },
                            ),
                        )
                    }
                    if (tab == 0) {
                        if (data.shipments.isEmpty()) item { SoftEmpty() }
                        whGridItems(data.shipments, columns, key = { "s-${it.companyId}-${it.id}" }) { s ->
                            SoftListRow(
                                icon = if (s.transportMode.equals("air", true)) CeoIcons.Flight else CeoIcons.DirectionsBoat,
                                tone = if (s.status == "received") Pastel.Mint else Pastel.Lime,
                                title = s.trackingNumber,
                                subtitle = listOfNotNull(s.purchaseNumber, s.carrier, s.estimatedArrival?.let { stringResource(R.string.wh_eta_short, it) }).joinToString(" · "),
                                onClick = if (data.canUpdate) { { editShipment = s } } else null,
                                trailing = { StatusPill(s.statusLabel, if (s.status == "received") PillTone.Lime else PillTone.Amber, compact = true) },
                            )
                        }
                    } else {
                        if (data.containers.isEmpty()) item { SoftEmpty() }
                        whGridItems(data.containers, columns, key = { "c-${it.companyId}-${it.id}" }) { c ->
                            SoftListRow(
                                icon = CeoIcons.Inventory2,
                                tone = if (c.status == "released") Pastel.Mint else Pastel.Sky,
                                title = c.containerNumber,
                                subtitle = listOfNotNull(c.shippingLine, listOfNotNull(c.origin, c.destination).joinToString(" → ").takeIf { it.isNotBlank() }, c.estimatedArrival?.let { stringResource(R.string.wh_eta_short, it) }).joinToString(" · "),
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
    /** A tap on a supplier opens his account (ERP audit A6 + A9, WarehouseSupplierScreen.kt). */
    onOpenSupplier: ((companyId: Long, supplierId: Long) -> Unit)? = null,
) {
    var tab by remember { mutableIntStateOf(0) } // 0 = Suppliers, 1 = Payments
    var query by remember { mutableStateOf("") }

    PageFrame(
        title = stringResource(R.string.wh_suppliers_title),
        session = session,
        onBack = onBack,
        action = { WhInfoTip(stringResource(R.string.wh_readonly_note)) },
    ) {
        Column(Modifier.fillMaxSize()) {
            Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                SoftChip(stringResource(R.string.wh_suppliers_title), tab == 0, onClick = { tab = 0 })
                SoftChip(stringResource(R.string.wh_payments_tab), tab == 1, onClick = { tab = 1 })
            }
            SoftSearchField(query, { query = it }, stringResource(R.string.wh_search_suppliers))

            Loadable(load = { load(query) }, onSignedOut = onSignedOut, reloadKey = query) { data ->
                val columns = whRowColumns()
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item {
                        BentoSummary(
                            value = Money.full(data.totalPayable, data.suppliers.firstOrNull()?.currency ?: "BDT"),
                            label = stringResource(R.string.wh_total_payable),
                            icon = CeoIcons.Groups,
                            modifier = Modifier.padding(top = 4.dp),
                            stats = listOf(
                                BentoStat(data.supplierCount.toString(), stringResource(R.string.wh_suppliers_title), CeoIcons.Store, Pastel.Peach),
                                BentoStat(data.payments.size.toString(), stringResource(R.string.wh_payments_tab), CeoIcons.Payments, Pastel.Mint) { tab = 1 },
                            ),
                        )
                    }
                    if (tab == 0) {
                        if (data.suppliers.isEmpty()) item { SoftEmpty() }
                        whGridItems(data.suppliers, columns, key = { "sup-${it.companyId}-${it.id}" }) { sup ->
                            val hasDue = (sup.balance.toDoubleOrNull() ?: 0.0) > 0.0
                            SoftListRow(
                                icon = CeoIcons.Store,
                                tone = if (hasDue) Pastel.Rose else Pastel.Mint,
                                title = sup.name,
                                subtitle = listOfNotNull(sup.companyLabel, sup.phone).joinToString(" · "),
                                onClick = onOpenSupplier?.let { open -> { open(sup.companyId, sup.id) } },
                                trailing = {
                                    // Call / WhatsApp the supplier in one tap (CEO-026).
                                    Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                        StatusPill(Money.full(sup.balance, sup.currency), if (hasDue) PillTone.Red else PillTone.Lime, compact = true)
                                        com.zamzamint.ims.ui.components.PhoneActions(sup.phone)
                                    }
                                },
                            )
                        }
                    } else {
                        if (data.payments.isEmpty()) item { SoftEmpty() }
                        whGridItems(data.payments, columns, key = { "pay-${it.companyId}-${it.id}" }) { p ->
                            SoftListRow(
                                icon = CeoIcons.Payments,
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

@Composable
private fun shortStepLabel(key: String, fallback: String): String = when (key) {
    "china_purchased" -> stringResource(R.string.wh_step_china_factory)
    "factory_pickup" -> stringResource(R.string.wh_step_factory_pickup)
    "china_port_shipped" -> stringResource(R.string.wh_step_china_port)
    "chittagong_arrived" -> stringResource(R.string.wh_step_chattogram)
    "chittagong_unloaded" -> stringResource(R.string.wh_step_port_unload)
    "in_transit_to_warehouse" -> stringResource(R.string.wh_step_to_warehouse)
    "warehouse_unloaded" -> stringResource(R.string.wh_step_warehouse_unload)
    "received" -> stringResource(R.string.wh_step_received)
    else -> fallback.ifBlank { key }
}

private fun compactPortName(raw: String): String =
    raw.trim().split(",").firstOrNull()?.trim()?.take(22).orEmpty().ifBlank { raw.take(22) }

@Composable
private fun stepIcon(key: String, mode: String): ImageVector = when (key) {
    "china_purchased" -> CeoIcons.Store
    "factory_pickup", "in_transit_to_warehouse" -> CeoIcons.LocalShipping
    "china_port_shipped", "chittagong_arrived" -> if (mode.equals("air", true)) CeoIcons.Flight else CeoIcons.DirectionsBoat
    "china_airport_shipped", "dhaka_airport_arrived" -> CeoIcons.Flight
    "customs_cleared" -> CeoIcons.CheckCircle
    "chittagong_unloaded" -> CeoIcons.Anchor
    "warehouse_unloaded" -> CeoIcons.Warehouse
    "received" -> CeoIcons.CheckCircle
    else -> CeoIcons.DirectionsBoat
}

/**
 * The PI's own details (owner 2026-12-13): the factory's PI number and date, and the USD price
 * and HS code of each item. Without the USD prices the PI and the bank letter would show 0.
 */
@Composable
internal fun PiDetailsDialog(
    detail: WarehouseImportDetail,
    onDismiss: () -> Unit,
    onSave: suspend (PiDetailsRequest) -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var piNumber by remember { mutableStateOf(detail.piNumber.orEmpty()) }
    var piDate by remember { mutableStateOf(detail.piDate ?: detail.purchaseDate.orEmpty()) }
    var freight by remember { mutableStateOf(detail.freightUsd?.takeIf { (it.toDoubleOrNull() ?: 0.0) > 0.0 }.orEmpty()) }
    var origin by remember { mutableStateOf(detail.countryOfOrigin ?: "China") }
    var prices by remember { mutableStateOf(detail.items.associate { it.id to (it.fobUnitPriceUsd?.takeIf { p -> (p.toDoubleOrNull() ?: 0.0) > 0.0 }.orEmpty()) }) }
    var codes by remember { mutableStateOf(detail.items.associate { it.id to it.hsCode.orEmpty() }) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val total = detail.items.sumOf { (prices[it.id]?.toDoubleOrNull() ?: 0.0) * it.quantity } + (freight.toDoubleOrNull() ?: 0.0)

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.wh_pi_edit)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = piNumber, onValueChange = { piNumber = it }, label = { Text(stringResource(R.string.wh_pi_number)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                WhDateField(stringResource(R.string.wh_pi_date), piDate, { piDate = it }, Modifier.fillMaxWidth())
                detail.items.forEach { item ->
                    Text("${item.name} × ${item.quantity}", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(
                            value = prices[item.id].orEmpty(),
                            onValueChange = { v -> prices = prices + (item.id to v.filter { ch -> ch.isDigit() || ch == '.' }) },
                            label = { Text(stringResource(R.string.wh_item_usd_price)) },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1.2f),
                        )
                        OutlinedTextField(
                            value = codes[item.id].orEmpty(),
                            onValueChange = { v -> codes = codes + (item.id to v) },
                            label = { Text(stringResource(R.string.wh_item_hs_code)) },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                            singleLine = true,
                            modifier = Modifier.weight(1f),
                        )
                    }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = freight, onValueChange = { freight = it.filter { ch -> ch.isDigit() || ch == '.' } }, label = { Text(stringResource(R.string.wh_freight_usd)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                    OutlinedTextField(value = origin, onValueChange = { origin = it }, label = { Text(stringResource(R.string.wh_country_of_origin)) }, singleLine = true, modifier = Modifier.weight(1f))
                }
                Text(stringResource(R.string.wh_pi_total, String.format(com.zamzamint.ims.platform.time.Locale.US, "%,.2f", total)), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = WhPalette.BotanicalDeep)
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
                        runCatching {
                            onSave(
                                PiDetailsRequest(
                                    piNumber = piNumber.trim().ifBlank { null },
                                    piDate = piDate.trim().ifBlank { null },
                                    freightUsd = freight.trim().ifBlank { null },
                                    countryOfOrigin = origin.trim().ifBlank { null },
                                    items = detail.items.map { PiDetailsItem(it.id, prices[it.id]?.trim()?.ifBlank { null }, codes[it.id]?.trim()?.ifBlank { null }) },
                                ),
                            )
                        }.onFailure {
                            if (it is com.zamzamint.ims.data.AppException && it.error is com.zamzamint.ims.data.AppError.SignedOut) onSignedOut()
                            else error = it
                        }
                        busy = false
                    }
                },
            ) { Text(stringResource(R.string.save)) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

/**
 * The letter to the bank made from the PI (owner 2026-12-13): LC opening or TT payment, to NCC
 * Bank or Al-Arafah Islami Bank only (owner 2026-12-14), as PDF or Word, and by e-mail. The
 * branch is typed; with "Remember" ticked, the branch, account and margin come filled in next time.
 */
@Composable
internal fun BankLetterDialog(
    detail: WarehouseImportDetail,
    info: BankLetterInfo,
    pdfOpener: WhPdfOpener,
    onMake: suspend (BankLetterRequest) -> com.zamzamint.ims.data.DocFile,
    onDismiss: () -> Unit,
) {
    val d = info.defaults
    var route by remember { mutableStateOf(info.route.takeIf { it == "tt" } ?: "lc") }
    var bankKey by remember { mutableStateOf(d.bank) }
    fun bankOf(key: String) = info.banks.firstOrNull { it.key == key }
    var address by remember { mutableStateOf(bankOf(d.bank)?.address.orEmpty()) }
    var recipient by remember { mutableStateOf(bankOf(d.bank)?.recipient ?: "The Senior Vice President") }
    var accountName by remember { mutableStateOf(bankOf(d.bank)?.accountName.orEmpty()) }
    var accountNumber by remember { mutableStateOf(bankOf(d.bank)?.accountNumber.orEmpty()) }
    var margin by remember { mutableStateOf(bankOf(d.bank)?.marginPercent.orEmpty()) }
    var letterDate by remember { mutableStateOf(d.letterDate.ifBlank { com.zamzamint.ims.platform.time.LocalDate.now().toString() }) }
    var goods by remember { mutableStateOf(d.goods) }
    var hsCodes by remember { mutableStateOf(d.hsCodes) }
    var shipmentFrom by remember { mutableStateOf(d.shipmentFrom) }
    var origin by remember { mutableStateOf(d.countryOfOrigin) }
    var partShipment by remember { mutableStateOf(d.partShipment) }
    var transshipment by remember { mutableStateOf(d.transshipment) }
    var more by remember { mutableStateOf(false) }
    // "Remember this branch" (owner 2026-12-14): keeps branch, account and margin for the next letter.
    var rememberBank by remember { mutableStateOf(d.remember) }

    fun pickBank(key: String) {
        bankKey = key
        bankOf(key)?.let { b ->
            address = b.address
            recipient = b.recipient.ifBlank { "The Senior Vice President" }
            accountName = b.accountName
            accountNumber = b.accountNumber
            margin = b.marginPercent
        }
    }
    fun request(format: String) = BankLetterRequest(
        route = route,
        bank = bankKey,
        bankName = bankOf(bankKey)?.name,
        bankAddress = address.trim().ifBlank { null },
        recipient = recipient.trim().ifBlank { null },
        letterDate = letterDate.ifBlank { null },
        marginPercent = margin.trim().ifBlank { null },
        accountName = accountName.trim().ifBlank { null },
        accountNumber = accountNumber.trim().ifBlank { null },
        goods = goods.trim().ifBlank { null },
        hsCodes = hsCodes.trim().ifBlank { null },
        shipmentFrom = shipmentFrom.trim().ifBlank { null },
        countryOfOrigin = origin.trim().ifBlank { null },
        partShipment = partShipment.trim().ifBlank { null },
        transshipment = transshipment.trim().ifBlank { null },
        format = format,
        remember = rememberBank,
    )
    val ready = address.isNotBlank() && (route == "tt" || margin.isNotBlank())
    val opening = pdfOpener.openingKey()?.startsWith("letter-") == true

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(stringResource(R.string.wh_bank_letter_title)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("USD " + info.amountUsd + " · " + (detail.piNumber ?: detail.purchaseNumber), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = WhPalette.BotanicalDeep)
                Text(stringResource(R.string.wh_bank_letter_for), style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    SoftChip(stringResource(R.string.wh_route_lc), route == "lc", onClick = { route = "lc" })
                    SoftChip(stringResource(R.string.wh_route_tt), route == "tt", onClick = { route = "tt" })
                }
                Text(stringResource(R.string.wh_bank_letter_bank), style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    SoftChip(stringResource(R.string.wh_bank_ncc), bankKey == "ncc", onClick = { pickBank("ncc") })
                    SoftChip(stringResource(R.string.wh_bank_al_arafah), bankKey == "al_arafah", onClick = { pickBank("al_arafah") })
                }
                OutlinedTextField(value = address, onValueChange = { address = it }, label = { Text(stringResource(R.string.wh_bank_branch)) }, minLines = 2, maxLines = 3, modifier = Modifier.fillMaxWidth())
                Row(
                    Modifier.fillMaxWidth().clickable { rememberBank = !rememberBank },
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Checkbox(checked = rememberBank, onCheckedChange = { rememberBank = it })
                    Text(stringResource(R.string.wh_bank_remember), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                }
                WhDateField(stringResource(R.string.wh_letter_date), letterDate, { letterDate = it }, Modifier.fillMaxWidth(), optional = false)
                if (route == "lc") {
                    OutlinedTextField(value = margin, onValueChange = { margin = it.filter { ch -> ch.isDigit() || ch == '.' } }, label = { Text(stringResource(R.string.wh_lc_margin)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                } else {
                    OutlinedTextField(value = goods, onValueChange = { goods = it }, label = { Text(stringResource(R.string.wh_letter_goods)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                }
                OutlinedTextField(value = accountName, onValueChange = { accountName = it }, label = { Text(stringResource(R.string.wh_account_name)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = accountNumber, onValueChange = { accountNumber = it }, label = { Text(stringResource(R.string.wh_account_number)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = hsCodes, onValueChange = { hsCodes = it }, label = { Text(stringResource(R.string.wh_letter_hs_codes)) }, maxLines = 2, modifier = Modifier.fillMaxWidth())
                Text(
                    stringResource(if (more) R.string.wh_letter_less else R.string.wh_letter_more),
                    style = MaterialTheme.typography.labelLarge,
                    color = WhPalette.BotanicalDeep,
                    modifier = Modifier.clickable { more = !more }.padding(vertical = 4.dp),
                )
                if (more) {
                    OutlinedTextField(value = recipient, onValueChange = { recipient = it }, label = { Text(stringResource(R.string.wh_letter_to)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = shipmentFrom, onValueChange = { shipmentFrom = it }, label = { Text(stringResource(R.string.wh_letter_shipment_from)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = origin, onValueChange = { origin = it }, label = { Text(stringResource(R.string.wh_country_of_origin)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(value = partShipment, onValueChange = { partShipment = it }, label = { Text(stringResource(R.string.wh_letter_part_shipment)) }, singleLine = true, modifier = Modifier.weight(1f))
                        OutlinedTextField(value = transshipment, onValueChange = { transshipment = it }, label = { Text(stringResource(R.string.wh_letter_transshipment)) }, singleLine = true, modifier = Modifier.weight(1f))
                    }
                }
                if (opening) Text(stringResource(R.string.opening_document), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                if (!ready) Text(stringResource(R.string.wh_letter_need_bank), style = MaterialTheme.typography.bodySmall, color = Pastel.Peach.fg)
                if (ready) {
                    WhPaperActions(
                        onPdf = { pdfOpener.open("letter-pdf") { onMake(request("pdf")) } },
                        onWord = { pdfOpener.open("letter-word") { onMake(request("docx")) } },
                        onEmail = { pdfOpener.email("letter-mail", detail.emailDrafts["bank_letter_$route"]) { onMake(request("pdf")) } },
                        onShare = { pdfOpener.share("letter-share") { onMake(request("pdf")) } },
                    )
                }
            }
        },
        confirmButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.wh_done)) } },
    )
}
