package com.zamzamint.ims.ui.manager

import com.zamzamint.ims.ui.desktop.*
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.platform.readPicked
import com.zamzamint.ims.platform.rememberFilePicker
import kotlinx.coroutines.launch
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.Badge
import androidx.compose.material.icons.outlined.Draw
import androidx.compose.material.icons.outlined.Image
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.LocationOn
import androidx.compose.material.icons.outlined.People
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.layout.ContentScale
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TradeProfileBank
import com.zamzamint.ims.data.TradeProfileBankBody
import com.zamzamint.ims.data.TradeImportDone
import com.zamzamint.ims.data.TradeImportKind
import com.zamzamint.ims.data.TradeProfile
import com.zamzamint.ims.data.TradeProfileBody
import com.zamzamint.ims.data.TradeProfileFields
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.staff.CardHeader
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffActionPill
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.staffText

/*
 * Manager portal M5: the web Trade Portal's Setup pages in the Staff look.
 * "Bring in old data" (ImportOldData): two cards, each with its sample file and a
 * CSV / Excel upload; the server reads the file (TradeImportService::bringIn()) and the
 * page shows its answer word for word. "Business profile" (BusinessProfile): every field
 * of the web form, the bank accounts and the letterhead picture; the server checks and
 * saves (TradeBusinessProfileService). Nothing is checked or worked out here.
 */

// ------------------------------------------------------------------ Bring in old data

@Composable
fun ManagerOldDataScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit) {
    val pdf = rememberMgrPdf(onSignedOut)
    val toast = rememberToast()
    var upload by remember { mutableStateOf<TradeImportKind?>(null) }
    // The last answer per card ("Done: 3 new, 1 updated."), kept on the page as the web's notice.
    var answers by remember { mutableStateOf<Map<String, String>>(emptyMap()) }
    ManagerFrame(
        session, stringResource(R.string.mgr_old_data_a), stringResource(R.string.mgr_old_data_b), onBack, maxWidth = MgrWidth.Detail,
        actions = { MgrTip(stringResource(R.string.mgr_tip_old_data_file)) },
    ) {
        Loadable(load = { repo.tradeImportPage(session, ManagerCompany.selected) }, onSignedOut = onSignedOut, reloadKey = ManagerCompany.selected ?: 0L) { page ->
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                ManagerCompanyTabs(page.companies, page.companyId) { ManagerCompany.selected = it; answers = emptyMap() }
                MgrGrid(page.kinds, desktopColumns(minCell = 420.dp, max = 2)) { kind ->
                    StaffCard {
                        CardHeader(if (kind.key == "items") Icons.Outlined.Inventory2 else Icons.Outlined.People, kind.title) {
                            if (kind.note.isNotBlank()) MgrTip(kind.note)
                        }
                        if (kind.columns.isNotEmpty()) {
                            Spacer(Modifier.height(10.dp))
                            MgrLabel(stringResource(R.string.mgr_columns))
                            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                kind.columns.forEach { StaffPill(it) }
                            }
                        }
                        answers[kind.key]?.let { said ->
                            Spacer(Modifier.height(10.dp))
                            Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.Lime).padding(horizontal = 12.dp, vertical = 10.dp)) {
                                Text(said, style = staffText(13.5.sp, FontWeight.SemiBold))
                            }
                        }
                        Spacer(Modifier.height(12.dp))
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            StaffActionPill(kind.button.ifBlank { stringResource(R.string.mgr_bring_in) }, strong = true) { upload = kind }
                            StaffActionPill(stringResource(R.string.mgr_sample_file), Tint.Plain, enabled = !pdf.busy()) {
                                pdf.share { repo.downloadTradeImportSample(session, page.companyId, kind.key) }
                            }
                        }
                    }
                }
            }
            upload?.let { kind ->
                ImportFileDialog(
                    kind = kind,
                    maxKb = page.maxKb,
                    onSignedOut = onSignedOut,
                    onDismiss = { upload = null },
                    upload = { name, mime, bytes -> repo.uploadTradeImport(session, page.companyId, kind.key, name, mime, bytes) },
                ) { done ->
                    val said = done.message.orEmpty()
                    answers = answers + (kind.key to said)
                    toast(said)
                }
            }
        }
    }
    MgrPdfError(pdf)
}

/** "Bring in …": pick the CSV / Excel file and send it; a refusal (the rows to fix) stays in the window. */
@Composable
private fun ImportFileDialog(
    kind: TradeImportKind,
    maxKb: Int,
    onSignedOut: () -> Unit,
    onDismiss: () -> Unit,
    upload: suspend (name: String, mime: String, bytes: ByteArray) -> TradeImportDone,
    onDone: (TradeImportDone) -> Unit,
) {
    var picked by remember { mutableStateOf<Triple<String, String, ByteArray>?>(null) }
    var tooBig by remember { mutableStateOf(false) }
    val action = rememberMgrAction(onSignedOut)
    val scope = rememberCoroutineScope()
    val picker = rememberFilePicker(SHEET_TYPES) { files ->
        files.firstOrNull()?.let { uri ->
            scope.launch {
                val file = uri.readPicked(maxKb * 1024L, "old-data.csv")
                tooBig = file == null
                picked = file
                action.reset()
            }
        }
    }
    MgrDialog(
        title = kind.button.ifBlank { kind.title }, saveLabel = stringResource(R.string.mgr_bring_in), canSave = picked != null,
        busy = action.busy, error = action.error, onDismiss = onDismiss,
        onSave = { picked?.let { (name, mime, bytes) -> action.run({ upload(name, mime, bytes) }) { done -> onDone(done); onDismiss() } } },
    ) {
        MgrLabel(stringResource(R.string.mgr_csv_or_excel), tip = kind.note.ifBlank { null }, required = true)
        StaffActionPill(stringResource(R.string.mgr_pick_sheet), Tint.Sky) { picker() }
        picked?.let { Text(it.first, style = staffText(13.sp, FontWeight.SemiBold)) }
        if (tooBig) Text(stringResource(R.string.mgr_sheet_too_big, maxKb / 1024), style = staffText(13.sp, FontWeight.Medium, Staff.Red))
    }
}

/** What the letterhead picker offers: pictures. */
private val LETTERHEAD_TYPES = arrayOf("image/*")

/** What the file picker offers: CSV and Excel files (the server checks the type again). */
private val SHEET_TYPES = arrayOf(
    "text/csv", "text/comma-separated-values", "text/plain",
    "application/vnd.ms-excel", "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    "application/vnd.oasis.opendocument.spreadsheet", "application/octet-stream",
)

// ------------------------------------------------------------------ Business profile

@Composable
fun ManagerBusinessProfileScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit) {
    ManagerFrame(session, stringResource(R.string.mgr_business_profile_a), stringResource(R.string.mgr_business_profile_b), onBack, maxWidth = MgrWidth.Detail) {
        Loadable(load = { repo.tradeProfile(session, ManagerCompany.selected) }, onSignedOut = onSignedOut, reloadKey = ManagerCompany.selected ?: 0L) { loaded ->
            ProfileForm(session, repo, loaded, onSignedOut)
        }
    }
}

@Composable
private fun ProfileForm(session: Session, repo: Repository, loaded: TradeProfile, onSignedOut: () -> Unit) {
    val toast = rememberToast()
    var current by remember(loaded) { mutableStateOf(loaded) }
    var f by remember(loaded) { mutableStateOf(loaded.profile) }
    val save = rememberMgrAction(onSignedOut)
    val picture = rememberMgrAction(onSignedOut)
    var letterhead by remember { mutableStateOf<ImageBitmap?>(null) }
    var letterheadVersion by remember { mutableIntStateOf(0) }
    var tooBig by remember { mutableStateOf(false) }
    var confirmRemove by remember { mutableStateOf(false) }

    LaunchedEffect(current.companyId, current.hasLetterhead, letterheadVersion) {
        letterhead = if (current.hasLetterhead) repo.tradeLetterhead(session, current.companyId) else null
    }
    val pickScope = rememberCoroutineScope()
    val picker = rememberFilePicker(LETTERHEAD_TYPES) { files ->
        files.firstOrNull()?.let { uri ->
            pickScope.launch {
                val file = uri.readPicked(current.letterheadMaxKb * 1024L, "letterhead.jpg")
                tooBig = file == null
                file?.let { (name, mime, bytes) ->
                    picture.run({ repo.uploadTradeLetterhead(session, current.companyId, name, mime, bytes) }) { p ->
                        current = p
                        letterheadVersion++
                        toast(p.message)
                    }
                }
            }
        }
    }

    val part0: @Composable () -> Unit = {
        ManagerCompanyTabs(current.companies, current.companyId) { ManagerCompany.selected = it }

    }
    val part1: @Composable () -> Unit = {
        ProfileSection(Icons.Outlined.LocationOn, stringResource(R.string.mgr_addresses)) {
            MgrField(f.registeredAddress, { f = f.copy(registeredAddress = it) }, stringResource(R.string.mgr_registered_address), minLines = 3, tip = stringResource(R.string.mgr_tip_registered_address))
            MgrField(f.factoryAddress, { f = f.copy(factoryAddress = it) }, stringResource(R.string.mgr_factory_address), minLines = 3, tip = stringResource(R.string.mgr_tip_factory_address))
            MgrPair(
                first = { m -> MgrField(f.phone, { f = f.copy(phone = it) }, stringResource(R.string.mgr_phone), keyboard = KeyboardType.Phone, modifier = m) },
                second = { m -> MgrField(f.email, { f = f.copy(email = it) }, stringResource(R.string.mgr_email), keyboard = KeyboardType.Email, modifier = m) },
            )
        }

    }
    val part2: @Composable () -> Unit = {
        ProfileSection(Icons.Outlined.Badge, stringResource(R.string.mgr_registration_numbers)) {
            MgrPair(
                first = { m -> MgrField(f.tinNumber, { f = f.copy(tinNumber = it) }, stringResource(R.string.mgr_tin_number), modifier = m) },
                second = { m -> MgrField(f.ircNumber, { f = f.copy(ircNumber = it) }, stringResource(R.string.mgr_irc_number), modifier = m) },
            )
            MgrPair(
                first = { m -> MgrField(f.binNumber, { f = f.copy(binNumber = it) }, stringResource(R.string.mgr_bin_import), tip = stringResource(R.string.mgr_tip_bin_import), modifier = m) },
                second = { m -> MgrField(f.challanBinNumber, { f = f.copy(challanBinNumber = it) }, stringResource(R.string.mgr_bin_challan), tip = stringResource(R.string.mgr_tip_bin_challan), modifier = m) },
            )
        }

    }
    val part3: @Composable () -> Unit = {
        ProfileSection(Icons.Outlined.Draw, stringResource(R.string.mgr_signatory)) {
            MgrPair(
                first = { m -> MgrField(f.signatoryName, { f = f.copy(signatoryName = it) }, stringResource(R.string.mgr_signatory_name), modifier = m) },
                second = { m -> MgrField(f.signatoryTitle, { f = f.copy(signatoryTitle = it) }, stringResource(R.string.mgr_signatory_title), hint = stringResource(R.string.mgr_signatory_title_hint), modifier = m) },
            )
        }

    }
    val part4: @Composable () -> Unit = {
        ProfileSection(Icons.Outlined.AccountBalance, stringResource(R.string.mgr_bank_accounts), tip = stringResource(R.string.mgr_tip_bank_accounts)) {
            f.bankAccounts.forEachIndexed { i, bank ->
                BankAccountBox(bank, onChange = { changed -> f = f.copy(bankAccounts = f.bankAccounts.toMutableList().also { it[i] = changed }) }) {
                    f = f.copy(bankAccounts = f.bankAccounts.toMutableList().also { it.removeAt(i) })
                }
            }
            StaffActionPill(stringResource(R.string.mgr_add_bank_account), Tint.Sky) { f = f.copy(bankAccounts = f.bankAccounts + TradeProfileBank()) }
        }

    }
    val part5: @Composable () -> Unit = {
        ProfileSection(Icons.Outlined.Image, stringResource(R.string.mgr_letterhead)) {
            MgrLabel(stringResource(R.string.mgr_letterhead_image), tip = stringResource(R.string.mgr_tip_letterhead))
            val shown = letterhead
            when {
                shown != null -> Image(
                    shown, stringResource(R.string.mgr_letterhead_image), contentScale = ContentScale.FillWidth,
                    modifier = Modifier.fillMaxWidth().heightIn(max = 220.dp).clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft),
                )
                current.hasLetterhead -> Box(Modifier.fillMaxWidth().height(64.dp).clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
                }
                else -> Text(stringResource(R.string.mgr_no_letterhead), style = staffText(13.sp, FontWeight.Medium, Staff.Muted))
            }
            if (picture.busy) {
                CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
            } else {
                if (current.canUploadLetterhead) {
                    StaffActionPill(stringResource(if (current.hasLetterhead) R.string.mgr_change_letterhead else R.string.mgr_pick_letterhead), Tint.Sky) {
                        tooBig = false
                        picture.reset()
                        picker()
                    }
                }
                if (current.hasLetterhead) StaffActionPill(stringResource(R.string.mgr_remove_letterhead), Tint.Rose) { confirmRemove = true }
            }
            if (tooBig) Text(stringResource(R.string.mgr_sheet_too_big, current.letterheadMaxKb / 1024), style = staffText(13.sp, FontWeight.Medium, Staff.Red))
            picture.error?.let { Text(errorText(it), style = staffText(13.sp, FontWeight.Medium, Staff.Red)) }
        }

    }
    val part6: @Composable () -> Unit = {
        ProfileSection(Icons.AutoMirrored.Outlined.ReceiptLong, stringResource(R.string.mgr_delivery_challan)) {
            MgrField(f.challanTerms, { f = f.copy(challanTerms = it) }, stringResource(R.string.mgr_challan_terms), minLines = 5, tip = stringResource(R.string.mgr_tip_challan_terms))
        }

    }
    val part7: @Composable () -> Unit = {
        if (f != current.profile) Text(stringResource(R.string.mgr_unsaved_changes), style = staffText(13.sp, FontWeight.Medium, Tint.Amber.fg))
    }
    val part8: @Composable () -> Unit = {
        save.error?.let { Text(errorText(it), style = staffText(13.sp, FontWeight.Medium, Staff.Red)) }
    }
    val part9: @Composable () -> Unit = {
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.CenterEnd) {
            if (save.busy) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
            else StaffActionPill(stringResource(R.string.mgr_save), strong = true) {
                save.run({ repo.saveTradeProfile(session, current.companyId, f.toBody()) }) { p ->
                    current = p
                    f = p.profile
                    toast(p.message)
                }
            }
        }

    }
    if (isDesktop()) {
        // Desktop: a main column and a side column of the same cards.
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp)) {
            MgrSplit(
                side = 440.dp,
                main = {
                    part0()
                    part1()
                    part2()
                    part3()
                    part6()
                },
                aside = {
                    part4()
                    part5()
                    part7()
                    part8()
                    part9()
                },
            )
        }
    } else {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        part0()
        part1()
        part2()
        part3()
        part4()
        part5()
        part6()
        part7()
        part8()
        part9()
    }
    }

    if (confirmRemove) {
        ConfirmDialog(
            title = stringResource(R.string.mgr_remove_letterhead),
            text = stringResource(R.string.mgr_remove_letterhead_q),
            yes = stringResource(R.string.mgr_remove),
            onSignedOut = onSignedOut,
            onDismiss = { confirmRemove = false },
            danger = true,
        ) {
            val p = repo.removeTradeLetterhead(session, current.companyId)
            current = p
            letterheadVersion++
            toast(p.message)
        }
    }
}

/** One card of the profile: icon, title, its ⓘ, and the fields. */
@Composable
private fun ProfileSection(icon: androidx.compose.ui.graphics.vector.ImageVector, title: String, tip: String? = null, content: @Composable ColumnScope.() -> Unit) {
    StaffCard {
        CardHeader(icon, title) { if (tip != null) MgrTip(tip) }
        Spacer(Modifier.height(10.dp))
        Column(verticalArrangement = Arrangement.spacedBy(10.dp), content = content)
    }
}

/** One bank account (the web repeater's item): six fields and "remove". */
@Composable
private fun BankAccountBox(bank: TradeProfileBank, onChange: (TradeProfileBank) -> Unit, onRemove: () -> Unit) {
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(Staff.PageSoft).padding(12.dp),
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        MgrField(bank.bankName, { onChange(bank.copy(bankName = it)) }, stringResource(R.string.mgr_bank_name), required = true)
        MgrField(bank.branch, { onChange(bank.copy(branch = it)) }, stringResource(R.string.mgr_branch))
        MgrField(bank.accountName, { onChange(bank.copy(accountName = it)) }, stringResource(R.string.mgr_account_name))
        MgrField(bank.accountNumber, { onChange(bank.copy(accountNumber = it)) }, stringResource(R.string.mgr_account_number))
        MgrField(bank.routingNumber, { onChange(bank.copy(routingNumber = it)) }, stringResource(R.string.mgr_routing_number))
        MgrField(bank.swiftCode, { onChange(bank.copy(swiftCode = it)) }, stringResource(R.string.mgr_swift_code))
        Text(
            stringResource(R.string.mgr_remove_bank_account),
            style = staffText(12.5.sp, FontWeight.SemiBold, Staff.Red),
            modifier = Modifier.padding(top = 2.dp, start = 4.dp).clickable(onClick = onRemove),
        )
    }
}

/** Every field goes to the server, so a field the person emptied is emptied there too. */
private fun TradeProfileFields.toBody() = TradeProfileBody(
    registeredAddress = registeredAddress, factoryAddress = factoryAddress, phone = phone.trim(), email = email.trim(),
    tinNumber = tinNumber.trim(), ircNumber = ircNumber.trim(), binNumber = binNumber.trim(), challanBinNumber = challanBinNumber.trim(),
    signatoryName = signatoryName.trim(), signatoryTitle = signatoryTitle.trim(), challanTerms = challanTerms,
    bankAccounts = bankAccounts.map { TradeProfileBankBody(it.bankName.trim(), it.branch.trim(), it.accountName.trim(), it.accountNumber.trim(), it.routingNumber.trim(), it.swiftCode.trim()) },
)
