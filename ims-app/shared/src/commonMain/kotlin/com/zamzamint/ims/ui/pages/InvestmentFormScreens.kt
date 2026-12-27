package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.Pastel
import androidx.compose.foundation.layout.Arrangement
import com.zamzamint.ims.ui.desktop.DeskFields
import com.zamzamint.ims.ui.desktop.deskCentre
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshots.SnapshotStateList
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.CompanyChoices
import com.zamzamint.ims.data.InvestorDetail
import com.zamzamint.ims.data.NewInvestor
import com.zamzamint.ims.data.NewProject
import com.zamzamint.ims.data.NomineeInput
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.platform.time.LocalDate
import kotlin.math.abs
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.platform.format

/*
 * The office's "add" forms on the phone, by the web's own rules (docs/mobile-app/ARCHITECTURE.md O3 / O5):
 * a person or a company investor (InvestorResource::form), the nominees of a person
 * (NomineesRelationManager) and a new project (InvestmentProjectResource::form).
 * The server checks everything again; these screens only stop an obviously unfinished form.
 */

private val DateShape = Regex("^\\d{4}-\\d{2}-\\d{2}$")

/** The office adds an investor: a person (NID scan, nominees) or a company (licence, TIN, representative). */
@Composable
fun AddInvestorScreen(
    session: Session,
    loadOptions: suspend () -> CompanyChoices,
    onSave: suspend (NewInvestor) -> String?,
    onSaved: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    val run = runner(actions) { onSaved() }

    PageFrame(stringResource(R.string.investor_add_office), session, onBack, art = "ill_investors_people") {
        Loadable(loadOptions, onSignedOut) { options ->
            val companies = options.companies
            var company by rememberSaveable { mutableStateOf(companies.firstOrNull()?.key.orEmpty()) }
            var type by rememberSaveable { mutableStateOf("individual") }
            var name by rememberSaveable { mutableStateOf("") }
            var phone by rememberSaveable { mutableStateOf("") }
            var whatsapp by rememberSaveable { mutableStateOf("") }
            var email by rememberSaveable { mutableStateOf("") }
            var address by rememberSaveable { mutableStateOf("") }
            // A person
            var guardian by rememberSaveable { mutableStateOf("") }
            var dob by rememberSaveable { mutableStateOf("") }
            var nid by rememberSaveable { mutableStateOf("") }
            var front by rememberSaveable(stateSaver = com.zamzamint.ims.platform.PlatformFileSaver) { mutableStateOf<com.zamzamint.ims.platform.PlatformFile?>(null) }
            var back by rememberSaveable(stateSaver = com.zamzamint.ims.platform.PlatformFileSaver) { mutableStateOf<com.zamzamint.ims.platform.PlatformFile?>(null) }
            val nominees = remember { mutableStateListOf<NomineeInput>() }
            val nomineePics = remember { NomineePictures() }
            // A company
            var licence by rememberSaveable { mutableStateOf("") }
            var tin by rememberSaveable { mutableStateOf("") }
            var repName by rememberSaveable { mutableStateOf("") }
            var repDesignation by rememberSaveable { mutableStateOf("") }
            var repNid by rememberSaveable { mutableStateOf("") }
            var repPhone by rememberSaveable { mutableStateOf("") }
            var licencePic by rememberSaveable(stateSaver = com.zamzamint.ims.platform.PlatformFileSaver) { mutableStateOf<com.zamzamint.ims.platform.PlatformFile?>(null) }
            var tinPic by rememberSaveable(stateSaver = com.zamzamint.ims.platform.PlatformFileSaver) { mutableStateOf<com.zamzamint.ims.platform.PlatformFile?>(null) }
            var repNidPic by rememberSaveable(stateSaver = com.zamzamint.ims.platform.PlatformFileSaver) { mutableStateOf<com.zamzamint.ims.platform.PlatformFile?>(null) }

            val scanFront = rememberCardScanner { front = it }
            val scanBack = rememberCardScanner { back = it }
            val scanLicence = rememberCardScanner { licencePic = it }
            val scanTin = rememberCardScanner { tinPic = it }
            val scanRepNid = rememberCardScanner { repNidPic = it }
            // Each card can also be a picture already on the phone (owner 2026-12-15).
            val pickFront = rememberImagePicker { front = it }
            val pickBack = rememberImagePicker { back = it }
            val pickLicence = rememberImagePicker { licencePic = it }
            val pickTin = rememberImagePicker { tinPic = it }
            val pickRepNid = rememberImagePicker { repNidPic = it }

            // Owner 2026-12-17: the group or project the investor joins, with the money, is a must.
            val money = rememberPlaceMoney()
            val places = options.places.filter { it.companyId.toString() == company }
            val moneyMissing = placeMoneyMissing(money, places)

            val isCompany = type == "company"
            val dobOk = dob.isBlank() || DateShape.matches(dob)

            // Required fields carry a "*"; pressing Save on an unfinished form names what is missing (CEO-013).
            var tried by rememberSaveable { mutableStateOf(false) }
            val lName = stringResource(if (isCompany) R.string.investor_company_name else R.string.investor_field_name)
            val lPhone = stringResource(R.string.investor_field_phone)
            val lNid = stringResource(R.string.kyc_nid_number)
            val lDob = stringResource(R.string.kyc_date_of_birth)
            val lLicence = stringResource(R.string.investor_trade_licence)
            val lTin = stringResource(R.string.investor_tin)
            val lRepName = stringResource(R.string.investor_rep_name)
            val lRepDesignation = stringResource(R.string.investor_rep_designation)
            val lRepNid = stringResource(R.string.investor_rep_nid)
            val lRepPhone = stringResource(R.string.investor_rep_phone)
            val lCompany = stringResource(R.string.support_which_company)
            val lNominees = stringResource(R.string.investor_nominees)
            val missing = buildList {
                if (company.isBlank()) add(lCompany)
                if (name.isBlank()) add(lName)
                if (phone.length < 11) add(lPhone)
                if (isCompany) {
                    if (licence.isBlank()) add(lLicence)
                    if (tin.isBlank()) add(lTin)
                    if (repName.isBlank()) add(lRepName)
                    if (repDesignation.isBlank()) add(lRepDesignation)
                    if (repNid.isBlank()) add(lRepNid)
                    if (repPhone.length < 11) add(lRepPhone)
                } else {
                    if (nid.length < 5) add(lNid)
                    if (!dobOk) add(lDob)
                    if (!nomineesOk(nominees)) add(lNominees)
                }
                addAll(moneyMissing)
            }
            fun req(label: String) = "$label *"
            val sideFront = stringResource(R.string.kyc_nid_front)
            val sideBack = stringResource(R.string.kyc_nid_back)

            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).deskCentre().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                NoteBento(stringResource(R.string.investor_add_rules))
                if (companies.size > 1) {
                    FormSection(stringResource(R.string.support_which_company)) { PickList(companies, company) { company = it } }
                }
                FormSection(stringResource(R.string.investor_type_label)) {
                    ChipPick(
                        listOf(Choice("individual", stringResource(R.string.investor_type_person)), Choice("company", stringResource(R.string.investor_type_company))),
                        type,
                    ) { type = it }
                }
                DeskFields({ FormSection(req(lName)) { PlainField(name, { name = it }) } }, { FormSection(req(lPhone)) { PlainField(phone, { phone = phoneOnly(it) }, hint = "01XXXXXXXXX", keyboard = KeyboardType.Phone) } })
                // Optional: the investor's WhatsApp number when it is not the phone (owner 2026-12-17).
                FormSection(stringResource(R.string.investor_field_whatsapp)) { PlainField(whatsapp, { whatsapp = phoneOnly(it) }, hint = "01XXXXXXXXX", keyboard = KeyboardType.Phone) }

                if (isCompany) {
                    DeskFields({ FormSection(req(lLicence)) { PlainField(licence, { licence = it.take(80) }) } }, { FormSection(req(lTin)) { PlainField(tin, { tin = it.take(40) }) } })
                    DeskFields({ PictureSlot(stringResource(R.string.paper_trade_licence), CeoIcons.Description, licencePic, stringResource(R.string.kyc_scan), actions.busy, scanLicence, pickLicence) }, { PictureSlot(stringResource(R.string.paper_tin), CeoIcons.Description, tinPic, stringResource(R.string.kyc_scan), actions.busy, scanTin, pickTin) })
                    SoftSection(stringResource(R.string.investor_rep_title))
                    DeskFields({ FormSection(req(lRepName)) { PlainField(repName, { repName = it }) } }, { FormSection(req(lRepDesignation)) { PlainField(repDesignation, { repDesignation = it.take(120) }) } })
                    DeskFields({ FormSection(req(lRepNid)) { PlainField(repNid, { repNid = it.filter { c -> c.isLetterOrDigit() }.take(40) }) } }, { FormSection(req(lRepPhone)) { PlainField(repPhone, { repPhone = phoneOnly(it) }, hint = "01XXXXXXXXX", keyboard = KeyboardType.Phone) } })
                    PictureSlot(stringResource(R.string.paper_rep_nid), CeoIcons.CreditCard, repNidPic, stringResource(R.string.kyc_scan), actions.busy, scanRepNid, pickRepNid)
                } else {
                    FormSection(req(lNid)) { PlainField(nid, { nid = it.filter { c -> c.isLetterOrDigit() }.take(20) }) }
                    DeskFields({ PictureSlot(stringResource(R.string.kyc_nid_front), CeoIcons.CreditCard, front, stringResource(R.string.kyc_scan), actions.busy, scanFront, pickFront) }, { PictureSlot(stringResource(R.string.kyc_nid_back), CeoIcons.CreditCard, back, stringResource(R.string.kyc_scan), actions.busy, scanBack, pickBack) })
                    DeskFields({ FormSection(stringResource(R.string.investor_field_guardian)) { PlainField(guardian, { guardian = it }) } }, { FormSection(stringResource(R.string.kyc_date_of_birth)) { com.zamzamint.ims.ui.components.PickDateField(dob, { dob = it }, title = stringResource(R.string.kyc_date_of_birth), max = LocalDate.now().minusYears(18), startOn = LocalDate.now().minusYears(30), optional = true) } })
                }

                FormSection(stringResource(R.string.investor_field_email)) { PlainField(email, { email = it.trim() }, keyboard = KeyboardType.Email) }
                FormSection(stringResource(R.string.investor_field_address)) { PlainField(address, { address = it }, minLines = 2) }

                if (!isCompany) {
                    SoftSection(stringResource(R.string.investor_nominees))
                    NomineeEditor(nominees, options.maxNominees, nomineePics)
                }

                SoftSection(stringResource(R.string.place_money_title))
                PlaceMoneyFields(money, places, options.paymentMethods)

                if (tried && missing.isNotEmpty()) {
                    ErrorLine(stringResource(R.string.form_missing, missing.joinToString(", ")))
                }
                LimeActionButton(
                    stringResource(R.string.investor_add_save),
                    onClick = {
                        if (missing.isNotEmpty()) { tried = true; return@LimeActionButton }
                        run {
                            // Every nominee row has a name by now (nomineesOk); each picture says whose it is.
                            val nomineeShots = nominees.flatMapIndexed { i, n ->
                                listOfNotNull(
                                    nomineePics.front(i)?.let { "${n.name.trim()} — $sideFront" to it },
                                    nomineePics.back(i)?.let { "${n.name.trim()} — $sideBack" to it },
                                )
                            }
                            suspend fun read(uris: List<com.zamzamint.ims.platform.PlatformFile?>) = uris.filterNotNull().let { list ->
                                if (list.isEmpty()) emptyList() else readPhotos(list)
                                    ?: throw AppException(AppError.Refused(Strings.get(R.string.photo_unreadable)))
                            }
                            onSave(
                                NewInvestor(
                                    companyId = company.toLong(), name = name, guardianName = guardian, dateOfBirth = dob, phone = phone, email = email, whatsappNumber = whatsapp,
                                    nidNumber = nid, address = address,
                                    nidPictures = if (isCompany) emptyList() else read(listOf(front, back)),
                                    isCompany = isCompany,
                                    tradeLicenceNumber = licence, tinNumber = tin,
                                    representativeName = repName, representativeDesignation = repDesignation, representativeNid = repNid, representativePhone = repPhone,
                                    tradeLicencePictures = if (isCompany) read(listOf(licencePic)) else emptyList(),
                                    tinPictures = if (isCompany) read(listOf(tinPic)) else emptyList(),
                                    representativeNidPictures = if (isCompany) read(listOf(repNidPic)) else emptyList(),
                                    nominees = if (isCompany) emptyList() else cleanNominees(nominees),
                                    nomineeNidPictures = if (isCompany) emptyList() else read(nomineeShots.map { it.second }),
                                    nomineeNidLabels = if (isCompany) emptyList() else nomineeShots.map { it.first },
                                    place = money.toMoney(),
                                ),
                            )
                        }
                    },
                    modifier = Modifier.fillMaxWidth(),
                    enabled = !actions.busy,
                )
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    ActionErrorDialog(actions)
}

/** The web's "Edit nominees": the whole list of a person's nominees, saved at once. */
@Composable
fun EditNomineesScreen(
    session: Session,
    load: suspend () -> InvestorDetail,
    onSave: suspend (InvestorDetail, List<NomineeInput>) -> String?,
    onSaved: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    val run = runner(actions) { onSaved() }

    PageFrame(stringResource(R.string.nominees_edit), session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut) { d ->
            val nominees = remember(d.id) {
                mutableStateListOf<NomineeInput>().apply {
                    addAll(d.nominees.map { NomineeInput(it.name, it.relation, it.phone, it.nid, it.address, it.sharePercent ?: 100.0) })
                }
            }
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).deskCentre().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                NoteBento(stringResource(R.string.nominee_rules))
                Text(d.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                NomineeEditor(nominees, 5)
                LimeActionButton(
                    stringResource(R.string.nominees_save),
                    onClick = { run { onSave(d, cleanNominees(nominees)) } },
                    modifier = Modifier.fillMaxWidth(),
                    enabled = nomineesOk(nominees) && !actions.busy,
                )
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    ActionErrorDialog(actions)
}

/**
 * The NID pictures of each nominee, side by side with the nominee rows (a new investor only;
 * owner 2026-12-15). Kept apart from [NomineeInput], which is what the server's nominee list takes.
 */
internal class NomineePictures {
    private val fronts = mutableStateListOf<com.zamzamint.ims.platform.PlatformFile?>()
    private val backs = mutableStateListOf<com.zamzamint.ims.platform.PlatformFile?>()

    fun front(i: Int): com.zamzamint.ims.platform.PlatformFile? = fronts.getOrNull(i)
    fun back(i: Int): com.zamzamint.ims.platform.PlatformFile? = backs.getOrNull(i)

    fun set(i: Int, back: Boolean, uri: com.zamzamint.ims.platform.PlatformFile) {
        val list = if (back) backs else fronts
        while (list.size <= i) list.add(null)
        list[i] = uri
    }

    fun removeAt(i: Int) {
        if (i < fronts.size) fronts.removeAt(i)
        if (i < backs.size) backs.removeAt(i)
    }
}

/**
 * One card per nominee: name, relation, phone, NID, address and (with more than one) the share.
 * With [pictures] each card also takes the nominee's NID front and back, scanned or uploaded
 * (saved as the web's "Nominee NID / Passport copy" papers).
 */
@Composable
internal fun NomineeEditor(rows: SnapshotStateList<NomineeInput>, max: Int, pictures: NomineePictures? = null) {
    // One scanner and one picker for every nominee card: [target] says which picture they fill (row * 2, +1 = back).
    var target by rememberSaveable { mutableStateOf(-1) }
    val place: (com.zamzamint.ims.platform.PlatformFile) -> Unit = { uri -> if (target >= 0) pictures?.set(target / 2, target % 2 == 1, uri) }
    val scan = rememberCardScanner(place)
    val pick = rememberImagePicker(place)
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        if (rows.isEmpty()) Muted(stringResource(R.string.nominees_none))
        rows.forEachIndexed { i, n ->
            BentoCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(R.string.nominee_number, i + 1), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                        TintPillButton(stringResource(R.string.nominee_remove), { rows.removeAt(i); pictures?.removeAt(i) }, tone = com.zamzamint.ims.ui.components.Pastel.Rose)
                    }
                    FormSection(stringResource(R.string.investor_field_name)) { PlainField(n.name, { rows[i] = n.copy(name = it.take(255)) }) }
                    FormSection(stringResource(R.string.nominee_relation)) { PlainField(n.relation.orEmpty(), { rows[i] = n.copy(relation = it.take(100)) }) }
                    FormSection(stringResource(R.string.investor_field_phone)) { PlainField(n.phone.orEmpty(), { rows[i] = n.copy(phone = phoneOnly(it)) }, keyboard = KeyboardType.Phone) }
                    FormSection(stringResource(R.string.kyc_nid_number)) { PlainField(n.nid.orEmpty(), { rows[i] = n.copy(nid = it.filter { c -> c.isLetterOrDigit() }.take(40)) }) }
                    if (pictures != null) {
                        PictureSlot(stringResource(R.string.kyc_nid_front), CeoIcons.CreditCard, pictures.front(i), stringResource(R.string.kyc_scan), false, { target = i * 2; scan() }, { target = i * 2; pick() })
                        PictureSlot(stringResource(R.string.kyc_nid_back), CeoIcons.CreditCard, pictures.back(i), stringResource(R.string.kyc_scan), false, { target = i * 2 + 1; scan() }, { target = i * 2 + 1; pick() })
                    }
                    FormSection(stringResource(R.string.investor_field_address)) { PlainField(n.address.orEmpty(), { rows[i] = n.copy(address = it.take(500)) }) }
                    if (rows.size > 1) {
                        FormSection(stringResource(R.string.nominee_share)) {
                            PlainField(
                                n.sharePercent.let { if (it == 0.0) "" else trimNumber(it) },
                                { rows[i] = n.copy(sharePercent = it.filter { c -> c.isDigit() || c == '.' }.take(6).toDoubleOrNull()?.coerceIn(0.0, 100.0) ?: 0.0) },
                                hint = "%",
                                keyboard = KeyboardType.Decimal,
                            )
                        }
                    }
                }
            }
        }
        if (rows.size > 1) {
            val total = rows.sumOf { it.sharePercent }
            StatusPill(stringResource(R.string.nominee_total, trimNumber(total)), if (abs(total - 100) <= 0.001) PillTone.Lime else PillTone.Red)
        }
        if (rows.size < max) {
            WhitePillButton(stringResource(R.string.nominee_add), { rows.add(NomineeInput(name = "", sharePercent = if (rows.isEmpty()) 100.0 else 0.0)) }, icon = CeoIcons.Add)
        }
    }
}

/** Starts a project: ERP → Investments → Projects → New, the fields the phone needs. */
@Composable
fun AddProjectScreen(
    session: Session,
    loadOptions: suspend () -> CompanyChoices,
    onSave: suspend (Long, NewProject) -> String?,
    onSaved: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    val run = runner(actions) { onSaved() }

    PageFrame(stringResource(R.string.project_add), session, onBack, art = "ill_my_projects") {
        Loadable(loadOptions, onSignedOut) { options ->
            var company by rememberSaveable { mutableStateOf(options.companies.firstOrNull()?.key.orEmpty()) }
            var name by rememberSaveable { mutableStateOf("") }
            var deal by rememberSaveable { mutableStateOf("") }
            var duration by rememberSaveable { mutableStateOf("custom_days") }
            var days by rememberSaveable { mutableStateOf("") }
            var start by rememberSaveable { mutableStateOf(LocalDate.now().toString()) }
            var end by rememberSaveable { mutableStateOf("") }
            var target by rememberSaveable { mutableStateOf("") }
            var status by rememberSaveable { mutableStateOf(options.projectStatuses.firstOrNull()?.key ?: "open") }
            var investorShare by rememberSaveable { mutableStateOf(options.defaultShares.investor) }
            var partnerShare by rememberSaveable { mutableStateOf(options.defaultShares.channelPartner) }
            var companyShare by rememberSaveable { mutableStateOf(options.defaultShares.company) }
            var description by rememberSaveable { mutableStateOf("") }

            val total = listOf(investorShare, partnerShare, companyShare).sumOf { it.toDoubleOrNull() ?: 0.0 }
            val splitOk = abs(total - 100) <= 0.001
            val datesOk = DateShape.matches(start) && (end.isBlank() || (DateShape.matches(end) && end >= start))
            val ready = company.isNotBlank() && name.isNotBlank() && datesOk && splitOk && (duration != "custom_days" || (days.toIntOrNull() ?: 0) >= 1)

            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).deskCentre().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                NoteBento(stringResource(R.string.project_add_rules))
                // Where the new project goes (owner 2026-12-17: "it does not say which group it goes to").
                SoftListRow(
                    CeoIcons.Workspaces, Pastel.Mint, stringResource(R.string.project_no_group),
                    subtitle = stringResource(R.string.project_goes_into),
                    trailing = { com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.project_group_info), title = stringResource(R.string.project_goes_into)) },
                )
                if (options.companies.size > 1) {
                    FormSection(stringResource(R.string.support_which_company)) { PickList(options.companies, company) { company = it } }
                }
                DeskFields({ FormSection(stringResource(R.string.project_field_name)) { PlainField(name, { name = it.take(255) }) } }, { FormSection(stringResource(R.string.project_field_deal)) { PlainField(deal, { deal = it.take(255) }) } })
                FormSection(stringResource(R.string.project_field_duration)) { PickList(options.durations, duration) { duration = it } }
                if (duration == "custom_days") {
                    FormSection(stringResource(R.string.project_field_days)) { PlainField(days, { days = it.filter { c -> c.isDigit() }.take(4) }, keyboard = KeyboardType.Number) }
                }
                DeskFields({ FormSection(stringResource(R.string.project_field_start)) { com.zamzamint.ims.ui.components.PickDateField(start, { start = it; if (end.isNotBlank() && end < it) end = "" }, title = stringResource(R.string.project_field_start)) } }, { FormSection(stringResource(R.string.project_field_end)) { com.zamzamint.ims.ui.components.PickDateField(end, { end = it }, title = stringResource(R.string.project_field_end), min = runCatching { LocalDate.parse(start) }.getOrNull(), optional = true) } })
                FormSection(stringResource(R.string.project_field_target)) { MoneyField(target) { target = it } }
                FormSection(stringResource(R.string.project_field_status)) { ChipPick(options.projectStatuses, status) { status = it } }

                SoftSection(stringResource(R.string.project_split_title))
                BentoCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        DeskFields({ FormSection(stringResource(R.string.project_split_investor)) { PlainField(investorShare, { investorShare = percentOnly(it) }, hint = "%", keyboard = KeyboardType.Decimal) } }, { FormSection(stringResource(R.string.project_split_partner)) { PlainField(partnerShare, { partnerShare = percentOnly(it) }, hint = "%", keyboard = KeyboardType.Decimal) } }, { FormSection(stringResource(R.string.project_split_company)) { PlainField(companyShare, { companyShare = percentOnly(it) }, hint = "%", keyboard = KeyboardType.Decimal) } })
                        StatusPill(stringResource(R.string.project_split_total, trimNumber(total)), if (splitOk) PillTone.Lime else PillTone.Red)
                    }
                }
                FormSection(stringResource(R.string.project_field_description)) { PlainField(description, { description = it.take(5000) }, minLines = 3) }

                LimeActionButton(
                    stringResource(R.string.project_add_save),
                    onClick = {
                        run {
                            onSave(
                                company.toLong(),
                                NewProject(
                                    name = name.trim(),
                                    dealReference = deal.trim().ifBlank { null },
                                    durationType = duration,
                                    tradeCycleDays = if (duration == "custom_days") days.toIntOrNull() else null,
                                    startDate = start,
                                    endDate = end.ifBlank { null },
                                    targetAmount = target.ifBlank { null },
                                    investorShare = investorShare.ifBlank { "0" },
                                    partnerShare = partnerShare.ifBlank { "0" },
                                    companyShare = companyShare.ifBlank { "0" },
                                    status = status,
                                    description = description.trim().ifBlank { null },
                                ),
                            )
                        }
                    },
                    modifier = Modifier.fillMaxWidth(),
                    enabled = ready && !actions.busy,
                )
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    ActionErrorDialog(actions)
}

private fun phoneOnly(text: String) = text.filter { it.isDigit() || it == '+' }.take(15)

private fun percentOnly(text: String) = text.filter { it.isDigit() || it == '.' }.take(6)

private fun trimNumber(value: Double): String = if (value % 1.0 == 0.0) value.toLong().toString() else "%.2f".format(value).trimEnd('0').trimEnd('.')

private fun cleanNominees(rows: List<NomineeInput>): List<NomineeInput> = rows.filter { it.name.isNotBlank() }.map { n ->
    n.copy(
        name = n.name.trim(),
        relation = n.relation?.trim()?.ifBlank { null },
        phone = n.phone?.trim()?.ifBlank { null },
        nid = n.nid?.trim()?.ifBlank { null },
        address = n.address?.trim()?.ifBlank { null },
    )
}

/** The web's rule (NomineeService::validate): up to five; with more than one, shares add up to 100%. */
private fun nomineesOk(rows: List<NomineeInput>): Boolean {
    val named = rows.filter { it.name.isNotBlank() }
    if (named.size != rows.size || named.size > 5) return false
    return named.size <= 1 || abs(named.sumOf { it.sharePercent } - 100) <= 0.001
}
