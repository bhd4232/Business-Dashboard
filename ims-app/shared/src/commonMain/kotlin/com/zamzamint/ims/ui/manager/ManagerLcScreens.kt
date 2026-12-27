package com.zamzamint.ims.ui.manager

import com.zamzamint.ims.ui.desktop.*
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
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.QrCode2
import androidx.compose.material.icons.outlined.Route
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AddLandedCostLineRequest
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.LandedCostKindOption
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TradeBankAccount
import com.zamzamint.ims.data.TradeLandedCost
import com.zamzamint.ims.data.TradeLc
import com.zamzamint.ims.data.TradeLcPurchase
import com.zamzamint.ims.data.TradeSerialItem
import com.zamzamint.ims.data.TradeSerialRow
import com.zamzamint.ims.data.WarehouseLcRow
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.staff.CardHeader
import com.zamzamint.ims.ui.staff.HeroTile
import com.zamzamint.ims.ui.staff.InkFab
import com.zamzamint.ims.ui.staff.Kpi
import com.zamzamint.ims.ui.staff.KpiStrip
import com.zamzamint.ims.ui.staff.LimeHeroCard
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffActionPill
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffChip
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.StaffRow
import com.zamzamint.ims.ui.staff.StaffSearch
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.TintIcon
import com.zamzamint.ims.ui.staff.staffText
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.put
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * Manager portal M3 — LC files, Landed cost and Serial numbers (MANAGER-PORTAL-PLAN.md §3):
 * the web Trade LcFileResource (list, form), ViewLcFile (next stage, the five papers, scans,
 * serial numbers), LandedCost (cost lines, bank rate, apply to the stock buying price) and
 * MachineSerialResource, in the Staff look. The server (LcFileService, LandedCostService,
 * MachineSerialService) decides and words every answer.
 */

// ================================================================ LC list

@Composable
fun ManagerLcFilesScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit, onOpen: (companyId: Long, id: Long) -> Unit, onNew: () -> Unit) {
    var q by rememberSaveable { mutableStateOf("") }
    var stage by rememberSaveable { mutableStateOf("") }
    val list = rememberPaged(
        key = listOf(q, stage, ManagerCompany.selected),
        reload = 0,
        fetch = { page -> repo.tradeLcFiles(session, ManagerCompany.selected, stage, q, page) },
        rowsOf = { it.rows },
        moreOf = { it.hasMore },
        onSignedOut = onSignedOut,
    )
    val head = list.head
    val cols = desktopColumns(minCell = 380.dp, max = 3)
    ManagerFrame(session, stringResource(R.string.mgr_lc_files_a), stringResource(R.string.mgr_lc_files_b), onBack) {
        Box(Modifier.fillMaxSize()) {
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 96.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                item {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        if (head != null) {
                            ManagerCompanyTabs(head.companies, head.companyId) { ManagerCompany.selected = it }
                            KpiStrip(
                                listOf(
                                    Kpi(stringResource(R.string.mgr_open_lcs), head.counts.open.toString(), Icons.Outlined.Description, Tint.Sky),
                                    Kpi(stringResource(R.string.mgr_cleared), head.counts.cleared.toString(), Icons.Outlined.CheckCircle, Tint.Mint),
                                    Kpi(stringResource(R.string.mgr_discrepancy), head.counts.discrepancy.toString(), Icons.Outlined.WarningAmber, Tint.Rose),
                                ),
                            )
                        }
                        MgrSearchBar(search = { StaffSearch(q, { q = it }, stringResource(R.string.mgr_search_lc)) }) {
                            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                StaffChip(stringResource(R.string.mgr_all), stage.isBlank()) { stage = "" }
                                head?.stages?.forEach { s -> StaffChip(s.label, s.key == stage) { stage = s.key } }
                            }
                        }
                    }
                }
                mgrGridItems(list.rows, cols, key = { it.id }) { row -> LcCard(row) { onOpen(row.companyId, row.id) } }
                if (!list.loading && list.error == null && head != null && list.rows.isEmpty()) {
                    item {
                        StaffRow(Icons.Outlined.Description, Tint.Plain, stringResource(R.string.mgr_no_lc_yet), onClick = onNew, titleMaxLines = 2) {
                            MgrTip(stringResource(R.string.mgr_tip_lc_from_purchase))
                        }
                    }
                }
                item { PagedFooter(list) }
            }
            InkFab(
                Icons.Outlined.Add, stringResource(R.string.mgr_new_lc_file), onNew,
                Modifier.align(Alignment.BottomEnd).padding(end = 20.dp, bottom = 20.dp + LocalBarSpace.current),
            )
        }
    }
}

@Composable
private fun LcCard(row: WarehouseLcRow, onClick: () -> Unit) {
    StaffCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            TintIcon(Icons.Outlined.Description, if (row.stage == "cleared") Tint.Mint else Tint.Sky, size = 42.dp, iconSize = 20.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    row.lcNumber?.takeIf { it.isNotBlank() }?.let { stringResource(R.string.mgr_lc_no_is, it) } ?: stringResource(R.string.mgr_not_opened_yet),
                    style = staffText(14.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
                Text(row.supplierName.ifBlank { "—" }, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Spacer(Modifier.width(8.dp))
            StaffPill("$ " + plainAmount(row.lcValueUsd), Tint.Plain)
        }
        Spacer(Modifier.height(10.dp))
        StepBar(row.stepIndex, row.totalSteps, if (row.totalSteps > 0) row.stepIndex * 100 / row.totalSteps else 0)
        Spacer(Modifier.height(8.dp))
        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            StaffPill(row.stageLabel, if (row.stage == "cleared") Tint.Mint else Tint.Sky)
            if (row.docStatusLabel.isNotBlank()) StaffPill(row.docStatusLabel, if (row.docStatus == "discrepancy_pending") Tint.Rose else Tint.Plain)
        }
    }
}

// ================================================================ LC form (new / edit details)

/** One field of the web LC form: its key, its words, and what kind of box it is. */
private enum class LcBox { Text, Long, Date, FutureDate, Number, YesNo }

private data class LcField(val key: String, val label: org.jetbrains.compose.resources.StringResource, val box: LcBox = LcBox.Text, val tip: org.jetbrains.compose.resources.StringResource? = null)

private data class LcSection(val title: org.jetbrains.compose.resources.StringResource, val tip: org.jetbrains.compose.resources.StringResource? = null, val fields: List<LcField>)

/** LcFileResource::form(), section by section. */
private val LC_SECTIONS = listOf(
    LcSection(
        R.string.mgr_lc_sec_purchase, null,
        listOf(
            LcField("pi_number", R.string.mgr_lc_pi_number), LcField("pi_date", R.string.mgr_lc_pi_date, LcBox.Date),
            LcField("lc_value_usd", R.string.mgr_lc_value_usd, LcBox.Number, R.string.mgr_tip_lc_value),
            LcField("delivery_terms", R.string.mgr_delivery_terms),
            LcField("goods_description", R.string.mgr_lc_goods_description, LcBox.Long, R.string.mgr_tip_goods_description),
            LcField("goods_used", R.string.mgr_lc_goods_used, LcBox.YesNo, R.string.mgr_tip_goods_used),
            LcField("country_of_origin", R.string.mgr_lc_country_of_origin),
        ),
    ),
    LcSection(
        R.string.mgr_supplier, R.string.mgr_tip_lc_supplier,
        listOf(
            LcField("supplier_company_name", R.string.mgr_lc_supplier_company), LcField("supplier_country", R.string.mgr_lc_country),
            LcField("supplier_address", R.string.mgr_address, LcBox.Long), LcField("supplier_phone", R.string.mgr_phone),
            LcField("supplier_email", R.string.mgr_lc_email),
        ),
    ),
    LcSection(
        R.string.mgr_lc_sec_bank, null,
        listOf(
            LcField("lc_number", R.string.mgr_lc_no_label), LcField("lc_date", R.string.mgr_lc_date, LcBox.Date),
            LcField("lc_bank", R.string.mgr_lc_bank, LcBox.Long),
            LcField("lc_account_name", R.string.mgr_lc_account_name), LcField("lc_account_number", R.string.mgr_lc_account_number),
            LcField("margin_percent", R.string.mgr_lc_margin_percent, LcBox.Number), LcField("margin_amount_bdt", R.string.mgr_lc_margin_paid, LcBox.Number),
            LcField("opening_letter_date", R.string.mgr_lc_opening_letter_date, LcBox.Date),
            LcField("bank_branch", R.string.mgr_lc_bank_branch), LcField("bank_bin", R.string.mgr_lc_bank_bin),
        ),
    ),
    LcSection(
        R.string.mgr_lc_sec_insurance, null,
        listOf(
            LcField("insurer_name", R.string.mgr_lc_insurer), LcField("insurer_address", R.string.mgr_lc_insurer_address, LcBox.Long),
            LcField("cover_note_number", R.string.mgr_lc_cover_note), LcField("cover_note_date", R.string.mgr_lc_cover_note_date, LcBox.Date),
            LcField("psi_agency", R.string.mgr_lc_psi_agency), LcField("psi_date", R.string.mgr_lc_psi_date, LcBox.Date),
        ),
    ),
    LcSection(
        R.string.mgr_shipment, R.string.mgr_tip_lc_weights,
        listOf(
            LcField("port_of_loading", R.string.mgr_port_of_loading), LcField("port_of_shipment", R.string.mgr_lc_port_of_shipment),
            LcField("port_of_discharge", R.string.mgr_port_of_discharge), LcField("place_of_delivery", R.string.mgr_lc_place_of_delivery),
            LcField("carrier", R.string.mgr_carrier), LcField("vessel_name", R.string.mgr_vessel_name),
            LcField("etd", R.string.mgr_etd, LcBox.FutureDate), LcField("eta", R.string.mgr_eta, LcBox.FutureDate),
            LcField("bl_number", R.string.mgr_bl_number), LcField("bl_date", R.string.mgr_lc_bl_date, LcBox.Date),
            LcField("container_number", R.string.mgr_container_number), LcField("seal_number", R.string.mgr_lc_seal_number),
            LcField("total_packages", R.string.mgr_lc_total_packages),
            LcField("net_weight_kg", R.string.mgr_lc_net_weight, LcBox.Number), LcField("gross_weight_kg", R.string.mgr_lc_gross_weight, LcBox.Number),
            LcField("cbm", R.string.mgr_lc_cbm, LcBox.Number),
        ),
    ),
    LcSection(
        R.string.mgr_lc_sec_papers, null,
        listOf(
            LcField("ci_number", R.string.mgr_lc_ci_number), LcField("ci_date", R.string.mgr_lc_ci_date, LcBox.Date),
            LcField("certificate_date", R.string.mgr_lc_certificate_date, LcBox.Date), LcField("shipment_advice_date", R.string.mgr_lc_shipment_advice_date, LcBox.Date),
            LcField("drl_date", R.string.mgr_lc_drl_date, LcBox.Date), LcField("note", R.string.mgr_note, LcBox.Long),
        ),
    ),
)

private fun JsonObject.text(key: String): String = (this[key] as? JsonPrimitive)?.contentOrNull.orEmpty()

private fun JsonObject.yes(key: String): Boolean = (this[key] as? JsonPrimitive)?.let { it.booleanOrNull ?: (it.contentOrNull == "1") } ?: false

/** New LC file, or "Edit details" of one ([lcId]): every field of the web form. */
@Composable
fun ManagerLcFormScreen(
    session: Session,
    repo: Repository,
    companyId: Long?,
    lcId: Long?,
    startPurchase: Long?,
    onBack: () -> Unit,
    onSignedOut: () -> Unit,
    onSaved: (companyId: Long, id: Long) -> Unit,
) {
    ManagerFrame(
        session,
        stringResource(if (lcId == null) R.string.mgr_new_lc_a else R.string.mgr_edit_lc_a),
        stringResource(R.string.mgr_lc_form_b), onBack, maxWidth = MgrWidth.Form + 80.dp,
    ) {
        if (lcId == null || companyId == null) {
            Loadable(load = { repo.tradeLcForm(session, companyId ?: ManagerCompany.selected) }, onSignedOut = onSignedOut, reloadKey = ManagerCompany.selected ?: 0L) { form ->
                LcForm(
                    creating = true, companyId = form.companyId, purchases = form.purchases, startPurchase = startPurchase, values = form.form,
                    stages = form.stageOptions, docStatuses = form.docStatusOptions, banks = form.bankAccounts, onSignedOut = onSignedOut,
                    save = { body -> repo.saveTradeLc(session, form.companyId, null, body) }, onSaved = onSaved,
                )
            }
        } else {
            Loadable(load = { repo.tradeLc(session, companyId, lcId) }, onSignedOut = onSignedOut) { lc ->
                LcForm(
                    creating = false, companyId = companyId, purchases = emptyList(), startPurchase = null, values = lc.extra.form,
                    stages = lc.detail.stageOptions, docStatuses = lc.detail.docStatusOptions, banks = lc.extra.bankAccounts, onSignedOut = onSignedOut,
                    save = { body -> repo.saveTradeLc(session, companyId, lcId, body) }, onSaved = onSaved,
                )
            }
        }
    }
}

@Composable
private fun LcForm(
    creating: Boolean,
    companyId: Long,
    purchases: List<TradeLcPurchase>,
    startPurchase: Long?,
    values: JsonObject,
    stages: List<Choice>,
    docStatuses: List<Choice>,
    banks: List<TradeBankAccount>,
    onSignedOut: () -> Unit,
    save: suspend (JsonObject) -> TradeLc,
    onSaved: (Long, Long) -> Unit,
) {
    val fields = remember(values) {
        mutableStateMapOf<String, String>().apply { LC_SECTIONS.flatMap { it.fields }.filter { it.box != LcBox.YesNo }.forEach { put(it.key, values.text(it.key)) } }
    }
    var goodsUsed by remember(values) { mutableStateOf(values.yes("goods_used")) }
    var stage by remember(values) { mutableStateOf(values.text("stage").ifBlank { stages.firstOrNull()?.key.orEmpty() }) }
    var docStatus by remember(values) { mutableStateOf(values.text("doc_status").ifBlank { docStatuses.firstOrNull()?.key.orEmpty() }) }
    var purchase by remember(purchases) { mutableStateOf(purchases.firstOrNull { it.id == startPurchase }) }
    var pickPurchase by remember { mutableStateOf(false) }
    var pickBank by remember { mutableStateOf(false) }
    val action = rememberMgrAction(onSignedOut)
    val toast = rememberToast()

    // The supplier's saved details fill the form when the purchase is chosen (the web's afterStateUpdated).
    LaunchedEffect(purchase) { purchase?.supplier?.forEach { (k, v) -> fields[k] = v.orEmpty() } }

    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        if (creating) {
            StaffCard {
                MgrPickField(
                    stringResource(R.string.mgr_lc_purchase), purchase?.label, stringResource(R.string.mgr_pick_purchase),
                    tip = stringResource(R.string.mgr_tip_lc_from_purchase), onClear = null,
                ) { pickPurchase = true }
                if (purchases.isEmpty()) {
                    Spacer(Modifier.height(6.dp))
                    Text(stringResource(R.string.mgr_no_purchase_without_lc), style = staffText(13.sp, FontWeight.Medium, Tint.Amber.fg))
                }
            }
        }
        LC_SECTIONS.forEach { section ->
            StaffCard {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(section.title), style = staffText(16.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                    section.tip?.let { MgrTip(stringResource(it)) }
                }
                Spacer(Modifier.height(8.dp))
                if (isDesktop()) {
                    LcFieldsDesktop(section.fields, fields, goodsUsed, { goodsUsed = it }, showFill = banks.isNotEmpty()) { pickBank = true }
                } else
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    section.fields.forEach { f ->
                        val label = stringResource(f.label)
                        val tip = f.tip?.let { stringResource(it) }
                        when (f.box) {
                            LcBox.YesNo -> Row(verticalAlignment = Alignment.CenterVertically) {
                                Box(Modifier.weight(1f)) { MgrLabel(label, tip) }
                                Switch(checked = goodsUsed, onCheckedChange = { goodsUsed = it }, colors = SwitchDefaults.colors(checkedTrackColor = Staff.Ink, checkedThumbColor = Staff.Lime))
                            }
                            LcBox.Date, LcBox.FutureDate -> MgrDateField(fields[f.key].orEmpty(), { fields[f.key] = it }, label, optional = true, allowFuture = f.box == LcBox.FutureDate)
                            LcBox.Number -> MgrField(fields[f.key].orEmpty(), { fields[f.key] = it }, label, keyboard = KeyboardType.Decimal, tip = tip)
                            LcBox.Long -> MgrField(fields[f.key].orEmpty(), { fields[f.key] = it }, label, minLines = 2, tip = tip)
                            LcBox.Text -> MgrField(fields[f.key].orEmpty(), { fields[f.key] = it }, label, tip = tip)
                        }
                        // "Fill the account from your Business profile" sits right after the LC bank.
                        if (f.key == "lc_bank" && banks.isNotEmpty()) {
                            StaffActionPill(stringResource(R.string.mgr_lc_fill_account), Tint.Sky) { pickBank = true }
                        }
                    }
                }
            }
        }
        StaffCard {
            Text(stringResource(R.string.mgr_lc_sec_stands), style = staffText(16.sp, FontWeight.SemiBold))
            Spacer(Modifier.height(8.dp))
            MgrLabel(stringResource(R.string.mgr_stage), required = true)
            ChoiceList(stages, stage) { stage = it }
            Spacer(Modifier.height(8.dp))
            MgrLabel(stringResource(R.string.mgr_docs_at_bank), required = true)
            ChoiceList(docStatuses, docStatus) { docStatus = it }
        }
        action.error?.let { Text(errorText(it), style = staffText(13.sp, FontWeight.Medium, Staff.Red)) }
        Row(verticalAlignment = Alignment.CenterVertically) {
            StaffActionPill(stringResource(R.string.mgr_save), strong = true, enabled = !action.busy && stage.isNotBlank() && docStatus.isNotBlank() && (!creating || purchase != null)) {
                val body = buildJsonObject {
                    if (creating) purchase?.let { put("purchase_id", it.id) }
                    fields.forEach { (k, v) -> if (v.isBlank()) put(k, null as String?) else put(k, v.trim()) }
                    put("goods_used", goodsUsed)
                    put("stage", stage)
                    put("doc_status", docStatus)
                }
                action.run({ save(body) }) { saved ->
                    toast(saved.extra.message)
                    onSaved(companyId, saved.detail.id)
                }
            }
            if (action.busy) {
                Spacer(Modifier.width(10.dp))
                CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(22.dp))
            }
        }
    }

    if (pickPurchase) {
        MgrPickerDialog(stringResource(R.string.mgr_lc_purchase), purchases, labelOf = { it.label }, onPick = { purchase = it; pickPurchase = false }, onDismiss = { pickPurchase = false })
    }
    if (pickBank) {
        MgrPickerDialog(stringResource(R.string.mgr_lc_fill_account), banks, labelOf = { it.label }, onPick = { b ->
            fields["lc_account_name"] = b.accountName.orEmpty()
            fields["lc_account_number"] = b.accountNumber.orEmpty()
            pickBank = false
        }, onDismiss = { pickBank = false })
    }
}

/**
 * Desktop: a section's fields two to a line (a long box, a yes / no and the LC bank take a
 * whole line), the same boxes and the same "fill the account" button as the phone layout.
 */
@Composable
private fun LcFieldsDesktop(
    sectionFields: List<LcField>,
    fields: MutableMap<String, String>,
    goodsUsed: Boolean,
    onGoodsUsed: (Boolean) -> Unit,
    showFill: Boolean,
    onFill: () -> Unit,
) {
    val whole = { f: LcField -> f.box == LcBox.Long || f.box == LcBox.YesNo || f.key == "lc_bank" }
    val lines = mutableListOf<List<LcField>>()
    var i = 0
    while (i < sectionFields.size) {
        val f = sectionFields[i]
        val next = sectionFields.getOrNull(i + 1)
        if (!whole(f) && next != null && !whole(next)) {
            lines.add(listOf(f, next)); i += 2
        } else {
            lines.add(listOf(f)); i += 1
        }
    }
    @Composable
    fun box(f: LcField, modifier: Modifier) {
        val label = stringResource(f.label)
        val tip = f.tip?.let { stringResource(it) }
        when (f.box) {
            LcBox.YesNo -> Row(modifier, verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) { MgrLabel(label, tip) }
                Switch(checked = goodsUsed, onCheckedChange = onGoodsUsed, colors = SwitchDefaults.colors(checkedTrackColor = Staff.Ink, checkedThumbColor = Staff.Lime))
            }
            LcBox.Date, LcBox.FutureDate -> MgrDateField(fields[f.key].orEmpty(), { fields[f.key] = it }, label, optional = true, allowFuture = f.box == LcBox.FutureDate, modifier = modifier)
            LcBox.Number -> MgrField(fields[f.key].orEmpty(), { fields[f.key] = it }, label, keyboard = KeyboardType.Decimal, tip = tip, modifier = modifier)
            LcBox.Long -> MgrField(fields[f.key].orEmpty(), { fields[f.key] = it }, label, minLines = 2, tip = tip, modifier = modifier)
            LcBox.Text -> MgrField(fields[f.key].orEmpty(), { fields[f.key] = it }, label, tip = tip, modifier = modifier)
        }
    }
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        lines.forEach { line ->
            if (line.size == 2) {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.Top) {
                    line.forEach { f -> box(f, Modifier.weight(1f)) }
                }
            } else {
                box(line[0], Modifier.fillMaxWidth())
            }
            if (line.any { it.key == "lc_bank" } && showFill) {
                StaffActionPill(stringResource(R.string.mgr_lc_fill_account), Tint.Sky, onClick = onFill)
            }
        }
    }
}

@Composable
private fun ChoiceList(options: List<Choice>, selected: String, onPick: (String) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        options.forEach { o ->
            Row(
                Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(if (o.key == selected) Staff.Lime else Staff.PageSoft)
                    .clickable { onPick(o.key) }.padding(horizontal = 12.dp, vertical = 10.dp),
            ) { Text(o.label, style = staffText(13.5.sp, if (o.key == selected) FontWeight.SemiBold else FontWeight.Medium)) }
        }
    }
}

// ================================================================ One LC file

@Composable
fun ManagerLcScreen(
    session: Session,
    repo: Repository,
    companyId: Long,
    id: Long,
    onBack: () -> Unit,
    onSignedOut: () -> Unit,
    onEdit: () -> Unit,
    onLandedCost: () -> Unit,
) {
    var shown by remember { mutableStateOf<TradeLc?>(null) }
    ManagerFrame(session, stringResource(R.string.mgr_lc_a), shown?.extra?.title ?: "", onBack, maxWidth = MgrWidth.Detail) {
        Loadable(load = { repo.tradeLc(session, companyId, id) }, onSignedOut = onSignedOut) { loaded ->
            LaunchedEffect(loaded) { shown = loaded }
            LcBody(session, repo, shown ?: loaded, onSignedOut, onChanged = { shown = it }, onEdit = onEdit, onLandedCost = onLandedCost)
        }
    }
}

@Composable
private fun LcBody(session: Session, repo: Repository, lc: TradeLc, onSignedOut: () -> Unit, onChanged: (TradeLc) -> Unit, onEdit: () -> Unit, onLandedCost: () -> Unit) {
    val d = lc.detail
    val x = lc.extra
    val pdf = rememberMgrPdf(onSignedOut)
    val toast = rememberToast()
    var nextOpen by remember { mutableStateOf(false) }
    var serialsOpen by remember { mutableStateOf(false) }
    var scanOpen by remember { mutableStateOf(false) }
    val changed: (TradeLc) -> Unit = { n -> onChanged(n); toast(n.extra.message) }
    val stepIndex = d.stages.indexOfFirst { it.current }.let { if (it < 0) d.stages.count { s -> s.done } else it + 1 }

    val part0: @Composable () -> Unit = {
        LimeHeroCard(
            icon = Icons.Outlined.Description,
            title = d.stageLabel,
            note = listOfNotNull(d.supplierName.ifBlank { null }, d.purchaseNumber.ifBlank { null }).joinToString(" · "),
            amount = "$ " + plainAmount(d.lcValueUsd),
            tiles = listOf(
                HeroTile(stringResource(R.string.mgr_step), stringResource(R.string.mgr_step_of, stepIndex, d.stages.size), Icons.Outlined.Route),
                HeroTile(stringResource(R.string.mgr_docs_at_bank), d.docStatusLabel, Icons.Outlined.AccountBalance),
            ),
        )

    }
    val part1: @Composable () -> Unit = {
        MgrButtonRow {
            d.nextStage?.let { StaffActionPill(stringResource(R.string.mgr_move_to, it.label), strong = true) { nextOpen = true } }
            if (d.canLandedCost) StaffActionPill(stringResource(R.string.mgr_landed_cost), Tint.Mint, onClick = onLandedCost)
            if (x.serialItems.isNotEmpty()) StaffActionPill(stringResource(R.string.mgr_serials), Tint.Lavender) { serialsOpen = true }
            StaffActionPill(stringResource(R.string.mgr_upload_scan), Tint.Sky) { scanOpen = true }
            StaffActionPill(stringResource(R.string.mgr_edit_details), Tint.Plain, onClick = onEdit)
            if (pdf.busy()) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(22.dp))
        }

    }
    val part2: @Composable () -> Unit = {
        // The stages, as the web view's stepper.
        StaffCard {
            CardHeader(Icons.Outlined.Route, stringResource(R.string.mgr_stage))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                d.stages.forEach { s ->
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        TintIcon(
                            if (s.done) Icons.Outlined.CheckCircle else Icons.Outlined.Description,
                            when {
                                s.done -> Tint.Mint
                                s.current -> Tint.Lime
                                else -> Tint.Plain
                            },
                            size = 28.dp, iconSize = 15.dp,
                        )
                        Spacer(Modifier.width(10.dp))
                        Text(s.label, style = staffText(14.sp, if (s.current) FontWeight.Bold else FontWeight.Medium, if (s.done || s.current) Staff.Ink else Staff.Muted))
                    }
                }
            }
        }

    }
    val part3: @Composable () -> Unit = {
        // The file, as ViewLcFile lists it.
        StaffCard {
            CardHeader(Icons.Outlined.Description, stringResource(R.string.mgr_the_file))
            Spacer(Modifier.height(8.dp))
            x.facts.forEach { f -> Fact2(f.label, f.value) }
        }

    }
    val part4: @Composable () -> Unit = {
        // The five papers.
        StaffCard {
            CardHeader(Icons.Outlined.Description, stringResource(R.string.mgr_papers))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                d.papers.forEach { p ->
                    PaperRow(p.title, null, ready = p.ready, missing = p.missing.takeIf { it.isNotEmpty() }?.joinToString(", ")?.let { stringResource(R.string.mgr_missing_fields, it) }) { share ->
                        val get: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadTradeLcPaper(session, d.companyId, d.id, p.key) }
                        if (share) pdf.share(get) else pdf.open(get)
                    }
                }
            }
        }

    }
    val part5: @Composable () -> Unit = {
        // Uploaded papers: the LC's scans and its purchase's journey papers.
        StaffCard {
            CardHeader(Icons.Outlined.Description, stringResource(R.string.mgr_uploaded_papers), extra = { MgrTip(stringResource(R.string.mgr_tip_uploaded_papers)) })
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (d.attachments.isEmpty() && x.purchasePapers.isEmpty()) {
                    Text(stringResource(R.string.mgr_no_papers_yet), style = staffText(13.sp, FontWeight.Medium, Staff.Muted))
                }
                d.attachments.forEach { a ->
                    PaperRow(a.label?.takeIf { it.isNotBlank() } ?: a.filename, stringResource(R.string.mgr_lc_scan), ready = true, missing = null) { share ->
                        val get: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadTradeLcScan(session, d.companyId, d.id, a) }
                        if (share) pdf.share(get) else pdf.open(get)
                    }
                }
                x.purchasePapers.forEach { p ->
                    PaperRow(p.label?.takeIf { it.isNotBlank() } ?: p.filename, p.kindLabel, ready = true, missing = null) { share ->
                        val get: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadTradeLcPurchasePaper(session, d.companyId, d.id, p) }
                        if (share) pdf.share(get) else pdf.open(get)
                    }
                }
            }
        }

    }
    val part6: @Composable () -> Unit = {
        // Serial numbers written on this file.
        if (x.serials.isNotEmpty()) {
            StaffCard {
                CardHeader(Icons.Outlined.QrCode2, stringResource(R.string.mgr_serials))
                Spacer(Modifier.height(8.dp))
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) { x.serials.forEach { SerialLine(it) } }
            }
        }

    }
    if (isDesktop()) {
        // Desktop: a main column and a side column of the same cards.
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp)) {
            MgrSplit(
                side = 400.dp,
                asideFirst = true,
                main = {
                    part3()
                    part4()
                    part5()
                    part6()
                },
                aside = {
                    part0()
                    part1()
                    part2()
                },
            )
        }
    } else {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        part0()
        part1()
        part2()
        part3()
        part4()
        part5()
        part6()
    }
    }
    MgrPdfError(pdf)

    if (nextOpen) {
        d.nextStage?.let { next ->
            ConfirmDialog(stringResource(R.string.mgr_move_to, next.label), "", stringResource(R.string.mgr_move_to, next.label), onSignedOut, onDismiss = { nextOpen = false }) {
                changed(repo.tradeLcNextStage(session, d.companyId, d.id))
            }
        }
    }
    if (serialsOpen) {
        SerialsAddDialog(x.serialItems, onSignedOut, onDismiss = { serialsOpen = false }) { productId, text ->
            changed(repo.addTradeLcSerials(session, d.companyId, d.id, productId, text))
        }
    }
    if (scanOpen) {
        UploadDialog(stringResource(R.string.mgr_upload_scan), emptyList(), null, onSignedOut, onDismiss = { scanOpen = false }) { _, name, mime, bytes, label ->
            changed(repo.uploadTradeLcScan(session, d.companyId, d.id, name, mime, bytes, label))
        }
    }
}

@Composable
private fun SerialLine(s: TradeSerialRow) {
    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            Text(s.serialNumber, style = staffText(14.sp, FontWeight.SemiBold))
            Text(listOfNotNull(s.product.ifBlank { null }, s.lcNumber?.takeIf { it.isNotBlank() }).joinToString(" · "), style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.width(8.dp))
        StaffPill(s.where, if (s.sold) Tint.Amber else Tint.Mint)
    }
}

/** "Serial numbers": the item, then one serial per line (MachineSerialService checks the count). */
@Composable
private fun SerialsAddDialog(items: List<TradeSerialItem>, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (Long, String) -> Unit) {
    var item by remember { mutableStateOf(items.singleOrNull()) }
    var text by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    MgrDialog(
        title = stringResource(R.string.mgr_serials), saveLabel = stringResource(R.string.mgr_save), canSave = item != null && text.isNotBlank(),
        busy = action.busy, error = action.error, onDismiss = onDismiss,
        onSave = { item?.let { i -> action.run({ save(i.productId, text) }) { onDismiss() } } },
    ) {
        MgrLabel(stringResource(R.string.mgr_item), required = true)
        items.forEach { i ->
            Row(
                Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(if (i == item) Staff.Lime else Staff.PageSoft)
                    .clickable { item = i }.padding(horizontal = 12.dp, vertical = 10.dp),
            ) { Text(i.label, style = staffText(13.5.sp, if (i == item) FontWeight.SemiBold else FontWeight.Medium)) }
        }
        MgrField(text, { text = it }, stringResource(R.string.mgr_serials), minLines = 4, tip = stringResource(R.string.mgr_tip_serials_per_line), required = true)
    }
}

// ================================================================ Landed cost

@Composable
fun ManagerLandedCostScreen(session: Session, repo: Repository, companyId: Long, lcId: Long, onBack: () -> Unit, onSignedOut: () -> Unit) {
    var shown by remember { mutableStateOf<TradeLandedCost?>(null) }
    ManagerFrame(session, stringResource(R.string.mgr_landed_cost), shown?.extra?.title ?: "", onBack, maxWidth = MgrWidth.Detail) {
        Loadable(load = { repo.tradeLandedCost(session, companyId, lcId) }, onSignedOut = onSignedOut) { loaded ->
            LaunchedEffect(loaded) { shown = loaded }
            LandedBody(session, repo, companyId, lcId, shown ?: loaded, onSignedOut) { shown = it }
        }
    }
}

@Composable
private fun LandedBody(session: Session, repo: Repository, companyId: Long, lcId: Long, lc: TradeLandedCost, onSignedOut: () -> Unit, onChanged: (TradeLandedCost) -> Unit) {
    val s = lc.sheet
    val cur = s.currency
    val toast = rememberToast()
    val quick = rememberMgrAction(onSignedOut)
    var rate by remember(s.rate) { mutableStateOf(s.rate?.let(::plainAmount).orEmpty()) }
    var adding by remember { mutableStateOf(false) }
    var applying by remember { mutableStateOf(false) }
    var removing by remember { mutableStateOf<Long?>(null) }
    val changed: (TradeLandedCost) -> Unit = { n -> onChanged(n); toast(n.sheet.message) }

    val part0: @Composable () -> Unit = {
        LimeHeroCard(
            icon = Icons.Outlined.Payments,
            title = stringResource(R.string.mgr_total_landed_cost),
            note = stringResource(R.string.mgr_total_for_units, Money.full(s.total, cur), s.quantity),
            amount = Money.full(s.perUnit, cur),
            tiles = listOf(
                HeroTile(stringResource(R.string.mgr_goods_cfr), Money.full(s.goodsBdt, cur), Icons.Outlined.Inventory2),
                HeroTile(stringResource(R.string.mgr_costs), Money.full(s.costs, cur), Icons.Outlined.Payments),
            ),
        )
    }
    val part1: @Composable () -> Unit = {
        s.appliedAt?.takeIf { it.isNotBlank() }?.let { Banner(stringResource(R.string.mgr_applied_on, shownDate(it.take(10))), Tint.Mint) }

    }
    val part2: @Composable () -> Unit = {
        // Bank rate: Taka per US Dollar; the goods become the LC value × the rate.
        StaffCard {
            CardHeader(Icons.Outlined.AccountBalance, stringResource(R.string.mgr_bank_rate), extra = { MgrTip(stringResource(R.string.mgr_tip_bank_rate)) })
            Spacer(Modifier.height(8.dp))
            Text(
                if (s.goodsFrom == "rate") "$ " + plainAmount(s.goodsUsd) + " × " + plainAmount(s.rate.orEmpty()) + " = " + Money.full(s.goodsBdt, cur)
                else stringResource(R.string.mgr_goods_from_lines),
                style = staffText(13.sp, FontWeight.Medium, Staff.Muted),
            )
            Spacer(Modifier.height(8.dp))
            MgrField(rate, { rate = it }, stringResource(R.string.mgr_taka_per_dollar), keyboard = KeyboardType.Decimal)
            Spacer(Modifier.height(8.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                StaffActionPill(stringResource(R.string.mgr_save), strong = true, enabled = !quick.busy) {
                    quick.run({ repo.setTradeBankRate(session, companyId, lcId, rate) }, changed)
                }
                if (quick.busy) {
                    Spacer(Modifier.width(10.dp))
                    CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.dp, modifier = Modifier.size(22.dp))
                }
            }
            quick.error?.let { Text(errorText(it), style = staffText(13.sp, FontWeight.Medium, Staff.Red)) }
        }

    }
    val part3: @Composable () -> Unit = {
        // The cost lines.
        StaffCard {
            CardHeader(Icons.Outlined.Payments, stringResource(R.string.mgr_costs))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (s.lines.isEmpty()) Text(stringResource(R.string.mgr_no_cost_yet), style = staffText(13.sp, FontWeight.Medium, Staff.Muted))
                s.lines.forEach { line ->
                    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(line.label, style = staffText(14.sp, FontWeight.SemiBold))
                            Text(
                                listOfNotNull(line.sourceLabel.ifBlank { null }, line.paidOn?.let(::shownDate), line.note?.takeIf { it.isNotBlank() }).joinToString(" · "),
                                style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 2, overflow = TextOverflow.Ellipsis,
                            )
                        }
                        Spacer(Modifier.width(8.dp))
                        Text(Money.full(line.amount, cur), style = staffText(14.sp, FontWeight.SemiBold))
                        Spacer(Modifier.width(6.dp))
                        Icon(
                            Icons.Outlined.Delete, stringResource(R.string.mgr_remove), tint = Staff.Red,
                            modifier = Modifier.size(22.dp).clickable { removing = line.id },
                        )
                    }
                }
                StaffActionPill("+ " + stringResource(R.string.mgr_add_cost), Tint.Plain) { adding = true }
            }
        }

    }
    val part4: @Composable () -> Unit = {
        // Per item, and "Apply to stock buying price".
        StaffCard {
            CardHeader(Icons.Outlined.Inventory2, stringResource(R.string.mgr_per_item))
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                s.items.forEach { item ->
                    Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(12.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(item.product, style = staffText(14.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f), maxLines = 2, overflow = TextOverflow.Ellipsis)
                            Text(Money.full(item.landedUnit, cur), style = staffText(14.sp, FontWeight.Bold))
                        }
                        Text(
                            stringResource(R.string.mgr_units_share_now, item.quantity, plainAmount(item.share), Money.full(item.currentCost, cur)),
                            style = staffText(12.sp, FontWeight.Normal, Staff.Muted),
                        )
                    }
                }
                if (s.canApply) StaffActionPill(stringResource(R.string.mgr_apply_to_stock), strong = true) { applying = true }
            }
        }

    }
    if (isDesktop()) {
        // Desktop: a main column and a side column of the same cards.
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp)) {
            MgrSplit(
                side = 400.dp,
                asideFirst = true,
                main = {
                    part3()
                    part4()
                },
                aside = {
                    part0()
                    part1()
                    part2()
                },
            )
        }
    } else {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        part0()
        part1()
        part2()
        part3()
        part4()
    }
    }

    if (adding) {
        AddCostDialog(s.kindOptions, s.sourceOptions, onSignedOut, onDismiss = { adding = false }) { body ->
            changed(repo.addTradeLandedCost(session, companyId, lcId, body))
        }
    }
    removing?.let { lineId ->
        ConfirmDialog(stringResource(R.string.mgr_remove), "", stringResource(R.string.mgr_remove), onSignedOut, onDismiss = { removing = null }, danger = true) {
            changed(repo.removeTradeLandedCost(session, companyId, lcId, lineId))
        }
    }
    if (applying) {
        ConfirmDialog(stringResource(R.string.mgr_apply_to_stock), lc.extra.applyText, stringResource(R.string.mgr_apply_to_stock), onSignedOut, onDismiss = { applying = false }) {
            changed(repo.applyTradeLandedCost(session, companyId, lcId))
        }
    }
}

/** "Add a cost": what for (its own name for "other"), amount in Taka, figure from, paid on, note. */
@Composable
private fun AddCostDialog(kinds: List<LandedCostKindOption>, sources: List<Choice>, onSignedOut: () -> Unit, onDismiss: () -> Unit, save: suspend (AddLandedCostLineRequest) -> Unit) {
    var kind by remember { mutableStateOf<LandedCostKindOption?>(null) }
    var label by remember { mutableStateOf("") }
    var amount by remember { mutableStateOf("") }
    var source by remember { mutableStateOf<String?>(null) }
    var paidOn by remember { mutableStateOf("") }
    var note by remember { mutableStateOf("") }
    val action = rememberMgrAction(onSignedOut)
    val needsLabel = kind?.key == "other"
    MgrDialog(
        title = stringResource(R.string.mgr_add_cost), saveLabel = stringResource(R.string.mgr_save),
        canSave = kind != null && source != null && (amount.toBigDecimalOrNull()?.signum() ?: 0) > 0 && (!needsLabel || label.isNotBlank()),
        busy = action.busy, error = action.error, onDismiss = onDismiss,
        onSave = {
            val k = kind ?: return@MgrDialog
            val body = AddLandedCostLineRequest(
                kind = k.key, label = label.trim().ifBlank { null }, source = source ?: "other", amount = amount.trim(),
                paidOn = paidOn.ifBlank { null }, note = note.trim().ifBlank { null },
            )
            action.run({ save(body) }) { onDismiss() }
        },
    ) {
        MgrLabel(stringResource(R.string.mgr_what_for), required = true)
        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            kinds.forEach { k -> StaffChip(k.label, k == kind) { kind = k; source = k.defaultSource } }
        }
        if (needsLabel) MgrField(label, { label = it }, stringResource(R.string.mgr_name_of_cost), required = true)
        MgrField(amount, { amount = it }, stringResource(R.string.mgr_amount_taka), keyboard = KeyboardType.Decimal, required = true)
        MgrLabel(stringResource(R.string.mgr_figure_from), required = true)
        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            sources.forEach { c -> StaffChip(c.label, c.key == source) { source = c.key } }
        }
        MgrDateField(paidOn, { paidOn = it }, stringResource(R.string.mgr_paid_on), optional = true)
        MgrField(note, { note = it }, stringResource(R.string.mgr_note), hint = stringResource(R.string.mgr_cost_note_hint))
    }
}

// ================================================================ Serial numbers

private val SOLD_FILTERS = listOf("all", "no", "yes")

@Composable
fun ManagerSerialsScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit) {
    var q by rememberSaveable { mutableStateOf("") }
    var sold by rememberSaveable { mutableStateOf("all") }
    val list = rememberPaged(
        key = listOf(q, sold, ManagerCompany.selected),
        reload = 0,
        fetch = { page -> repo.tradeSerials(session, ManagerCompany.selected, sold, q, page) },
        rowsOf = { it.rows },
        moreOf = { it.hasMore },
        onSignedOut = onSignedOut,
    )
    val head = list.head
    val cols = desktopColumns(minCell = 340.dp, max = 3)
    ManagerFrame(session, stringResource(R.string.mgr_serials_a), stringResource(R.string.mgr_serials_b), onBack) {
        LazyColumn(
            Modifier.fillMaxSize(),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    if (head != null) ManagerCompanyTabs(head.companies, head.companyId) { ManagerCompany.selected = it }
                    MgrSearchBar(search = { StaffSearch(q, { q = it }, stringResource(R.string.mgr_search_serials)) }) {
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        SOLD_FILTERS.forEach { f ->
                            StaffChip(
                                stringResource(
                                    when (f) {
                                        "no" -> R.string.mgr_in_the_shop
                                        "yes" -> R.string.mgr_sold
                                        else -> R.string.mgr_all
                                    },
                                ),
                                f == sold,
                            ) { sold = f }
                        }
                    }
                    }
                }
            }
            mgrGridItems(list.rows, cols, key = { it.id }) { SerialLine(it) }
            if (!list.loading && list.error == null && head != null && list.rows.isEmpty()) {
                item {
                    StaffRow(Icons.Outlined.QrCode2, Tint.Plain, stringResource(R.string.mgr_no_serial_yet), onClick = null, titleMaxLines = 2) {
                        MgrTip(stringResource(R.string.mgr_tip_no_serial))
                    }
                }
            }
            item { PagedFooter(list) }
        }
    }
}
