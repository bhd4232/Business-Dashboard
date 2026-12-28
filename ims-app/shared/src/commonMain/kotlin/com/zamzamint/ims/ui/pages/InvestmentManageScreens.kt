package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.layout.Arrangement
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
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.size
import androidx.compose.ui.draw.clip
import androidx.compose.ui.unit.sp
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import com.zamzamint.ims.ui.components.pressable
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.AccountBalance
import androidx.compose.material.icons.rounded.PhoneAndroid
import androidx.compose.material.icons.rounded.*
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.DocumentRow
import com.zamzamint.ims.data.GroupDetail
import com.zamzamint.ims.data.GroupRow
import com.zamzamint.ims.data.SettlementRow
import com.zamzamint.ims.data.InvestorDetail
import com.zamzamint.ims.data.InvestorRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.NewInvestor
import com.zamzamint.ims.data.ProjectDetail
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CeoLine
import com.zamzamint.ims.ui.components.DetailAction
import com.zamzamint.ims.ui.components.DetailActionTone
import com.zamzamint.ims.ui.components.DetailRow
import com.zamzamint.ims.ui.components.DetailTable
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import com.zamzamint.ims.platform.DecimalZero
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * The Investment area made whole for the executive (owner, 2026-12-08): everything about
 * investors, projects, profit distribution and papers in one place, built from pages the
 * app already had plus the web's own "New investor" form (OfficeInvestorManageController).
 */

// ================================================================ O3 Investors

/** O3 Investors: Bento summary, search, and "+" to invite an investor or add one by the office. */
@Composable
fun InvestorsHubScreen(
    session: Session,
    load: suspend (String) -> List<InvestorRow>,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpen: (InvestorRow) -> Unit,
    onInvite: () -> Unit,
    onAdd: () -> Unit,
    loadGroup: (suspend (companyId: Long, groupId: Long) -> GroupDetail)? = null,
) {
    var group by rememberSaveable { mutableStateOf<Long?>(null) }
    var query by rememberSaveable { mutableStateOf("") }
    var submitted by rememberSaveable { mutableStateOf("") }
    var choosing by remember { mutableStateOf(false) }
    val canAdd = session.user.hasPermission("investments.manage")
    val keyboard = androidx.compose.ui.platform.LocalSoftwareKeyboardController.current

    PageFrame(
        stringResource(R.string.investors_title), session, onBack,
        action = { GlassIconButton(CeoIcons.PersonAdd, stringResource(R.string.investor_add_title), { choosing = true }) },
    ) {
        Loadable({ load(submitted) }, onSignedOut, reloadKey = submitted) { rows ->
            LazyColumn(
                // Desktop: a readable width, centred (the table and search do not stretch across the window).
                Modifier.fillMaxSize().deskCentre(com.zamzamint.ims.ui.desktop.CeoReadingWidth),
                contentPadding = androidx.compose.foundation.layout.PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    OutlinedTextField(
                        value = query,
                        onValueChange = { query = it; if (it.isBlank() || it.length >= 2) submitted = it },
                        placeholder = { Text(stringResource(R.string.search_hint)) },
                        leadingIcon = { Icon(CeoIcons.Search, contentDescription = null) },
                        singleLine = true,
                        // "Search" closes the keyboard so the matching person shows (CEO-012).
                        keyboardOptions = androidx.compose.foundation.text.KeyboardOptions(imeAction = androidx.compose.ui.text.input.ImeAction.Search),
                        keyboardActions = androidx.compose.foundation.text.KeyboardActions(onSearch = { submitted = query; keyboard?.hide() }),
                        shape = RoundedCornerShape(22.dp),
                        colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = Ims.Ink, unfocusedContainerColor = Ims.Surface, focusedContainerColor = Ims.Surface),
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                // While searching, the figures step aside so the results sit right under the box.
                if (submitted.isBlank()) item {
                    BentoSummary(
                        value = rows.size.toString(),
                        label = stringResource(R.string.investors_total),
                        icon = CeoIcons.Groups,
                        action = { WhitePillButton(stringResource(R.string.investor_add_short), { choosing = true }, icon = CeoIcons.Add) },
                        stats = listOf(
                            BentoStat(rows.count { it.kycStatus == "verified" }.toString(), stringResource(R.string.kyc_verified_short), CeoIcons.VerifiedUser, Pastel.Mint),
                            BentoStat(rows.count { it.kycStatus == "pending" }.toString(), stringResource(R.string.kyc_waiting_short), CeoIcons.HourglassTop, Pastel.Amber),
                            BentoStat(rows.count { it.kycStatus == "not_submitted" || it.kycStatus == "rejected" }.toString(), stringResource(R.string.kyc_missing_short), CeoIcons.ErrorOutline, Pastel.Rose),
                        ),
                    )
                }
                // Investors by group, as a short 5-column table (owner, 2026-12-08).
                val groups = rows.flatMap { r -> r.groups.map { Triple(it.id, it.code, r.companyId) } }.distinctBy { it.first }.sortedBy { it.second }
                if (groups.isNotEmpty()) item { GroupChips(groups.map { it.first to it.second }, group) { group = it } }
                val picked = groups.firstOrNull { it.first == group }
                if (picked != null && loadGroup != null) {
                    item {
                        Loadable({ loadGroup(picked.third, picked.first) }, onSignedOut, reloadKey = picked.first) { g ->
                            val wanted = rows.map { it.id }.toSet()
                            MemberTable(
                                g.members.filter { submitted.isBlank() || it.investorId in wanted }
                                    .map { m -> MemberCells(m.investorId, m.name, g.code, m.amount, m.status, m.kycStatus, m.leavesAfterSequence) },
                                g.currency,
                            ) { id -> onOpenInvestorFallback(g.companyId, id, rows, onOpen) }
                        }
                    }
                } else {
                    if (rows.isEmpty()) item { SoftEmpty("ill_investors_people") }
                    else item {
                        MemberTable(
                            rows.map { r -> MemberCells(r.id, r.name, r.groups.joinToString(", ") { it.code }, r.lifetimeInvested, r.status, r.kycStatus) },
                            rows.first().currency,
                        ) { id -> rows.firstOrNull { it.id == id }?.let(onOpen) }
                    }
                }
            }
        }
    }

    if (choosing) {
        AlertDialog(
            onDismissRequest = { choosing = false },
            title = { Text(stringResource(R.string.investor_add_title)) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    SoftListRow(
                        CeoIcons.Send, Pastel.Sky, stringResource(R.string.investor_add_invite),
                        subtitle = stringResource(R.string.investor_add_invite_note),
                        subtitleLines = 3,
                        onClick = { choosing = false; onInvite() },
                    )
                    if (canAdd) {
                        SoftListRow(
                            CeoIcons.PersonAdd, Pastel.Lime, stringResource(R.string.investor_add_office),
                            subtitle = stringResource(R.string.investor_add_office_note),
                            subtitleLines = 3,
                            onClick = { choosing = false; onAdd() },
                        )
                    }
                }
            },
            confirmButton = { TextButton(onClick = { choosing = false }) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
}

/** O4 One investor, all in one place: figures, details, KYC, nominees, papers and investments. */
@Composable
fun InvestorFullScreen(
    session: Session,
    load: suspend () -> InvestorDetail,
    download: suspend (DocumentRow) -> com.zamzamint.ims.data.DocFile,
    onOpenKyc: (InvestorDetail) -> Unit,
    onEditNominees: (InvestorDetail) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** Owner 2026-12-17: put this investor in a group or project with the money. */
    onPlace: (InvestorDetail) -> Unit = {},
) {
    val open = rememberDocumentOpener(download)
    var papersOf by remember { mutableStateOf<InvestorDetail?>(null) }
    PageFrame(stringResource(R.string.investors_title), session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut) { d ->
            val deskSummary: @Composable () -> Unit = {
                BentoSummary(
                    value = Money.short(d.lifetimeInvested, d.currency),
                    label = "${d.name} · ${stringResource(R.string.lifetime_invested)}",
                    icon = CeoIcons.Person,
                    stats = listOf(
                        BentoStat(Money.short(d.profitReceived, d.currency), stringResource(R.string.profit_received), CeoIcons.Savings, Pastel.Mint),
                        BentoStat(d.investments.size.toString(), stringResource(R.string.investments_title), CeoIcons.Work, Pastel.Sky),
                        // Tap "Papers" to see this investor's papers at once (owner 2026-12-13).
                        BentoStat(
                            d.documents.size.toString(), stringResource(R.string.tile_documents), CeoIcons.Description, Pastel.Lavender,
                            onClick = if (d.canManage) { { papersOf = d } } else null,
                        ),
                    ),
                    // The three small figures sit inside the lime card, smaller (owner 2026-12-17); taps work as before.
                    statsInside = true,
                )
            }
            val deskInvited: @Composable () -> Unit = {
                // Joined through an invite made for a group or project, and not in it yet (owner 2026-12-17).
                if (d.canManage) d.invitedFor?.let { f ->
                    SoftListRow(
                        CeoIcons.Groups, Pastel.Lime, stringResource(R.string.place_invited_for, f.label),
                        subtitle = stringResource(R.string.place_invited_add), subtitleLines = 3,
                        onClick = { onPlace(d) },
                    )
                }
            }
            val deskDetails: @Composable () -> Unit = {
                SoftSection(stringResource(R.string.investor_section_details))
                // Laid out like a neat office spreadsheet, with Call / SMS / WhatsApp by the phone and the
                // investor's own WhatsApp number in a row of its own (owner 2026-12-17).
                val whatsApp = d.whatsappNumber?.takeIf { com.zamzamint.ims.ui.components.dialable(it) != null }
                val whatsAppLink = com.zamzamint.ims.ui.components.whatsAppLink(whatsApp ?: d.phone)
                val lCall = stringResource(R.string.call)
                val lSms = stringResource(R.string.email_tab_sms)
                val lWhatsApp = stringResource(R.string.whatsapp)
                DetailTable(
                    buildList {
                        add(DetailRow(stringResource(R.string.status), content = { Pills { moneyStatusPill(d.status); kycPill(d.kycStatus) } }))
                        val phone = com.zamzamint.ims.ui.components.dialable(d.phone)
                        add(
                            DetailRow(
                                stringResource(R.string.investor_field_phone), d.phone, oneLine = true,
                                actions = if (phone == null) null else ({
                                    DetailAction(CeoIcons.Call, lCall, DetailActionTone.CallBg, DetailActionTone.CallFg) { dialNumber(phone) }
                                    DetailAction(CeoIcons.Sms, lSms, DetailActionTone.SmsBg, DetailActionTone.SmsFg) { openUrl("sms:$phone") }
                                    whatsAppLink?.let { link -> DetailAction(CeoLine.WhatsApp, lWhatsApp, DetailActionTone.WhatsAppBg, DetailActionTone.WhatsAppFg) { openUrl(link) } }
                                }),
                            ),
                        )
                        val ownLink = com.zamzamint.ims.ui.components.whatsAppLink(whatsApp)
                        add(
                            DetailRow(
                                stringResource(R.string.investor_field_whatsapp), whatsApp, oneLine = true,
                                onClick = ownLink?.let { link -> { openUrl(link) } },
                                actions = ownLink?.let { link -> { DetailAction(CeoLine.WhatsApp, lWhatsApp, DetailActionTone.WhatsAppBg, DetailActionTone.WhatsAppFg) { openUrl(link) } } },
                            ),
                        )
                        d.email?.let { mail -> add(DetailRow(stringResource(R.string.investor_field_email), mail, onClick = { openUrl("mailto:$mail") })) }
                        d.investorId?.let { add(DetailRow(stringResource(R.string.investor_field_id), it)) }
                        if (d.isCompany) add(DetailRow(stringResource(R.string.investor_type_label), stringResource(R.string.investor_type_company)))
                        d.tradeLicenceNumber?.let { add(DetailRow(stringResource(R.string.investor_trade_licence), it)) }
                        d.tinNumber?.let { add(DetailRow(stringResource(R.string.investor_tin), it)) }
                        d.representativeName?.let { rep -> add(DetailRow(stringResource(R.string.investor_rep_title), listOfNotNull(rep, d.representativeDesignation).joinToString(" · "))) }
                        d.representativePhone?.let { rep ->
                            val repPhone = com.zamzamint.ims.ui.components.dialable(rep)
                            add(
                                DetailRow(
                                    stringResource(R.string.investor_rep_phone), rep, oneLine = true,
                                    actions = if (repPhone == null) null else ({
                                        DetailAction(CeoIcons.Call, lCall, DetailActionTone.CallBg, DetailActionTone.CallFg) { dialNumber(repPhone) }
                                    }),
                                ),
                            )
                        }
                        d.guardianName?.let { add(DetailRow(stringResource(R.string.investor_field_guardian), it)) }
                        d.dateOfBirth?.let { add(DetailRow(stringResource(R.string.kyc_date_of_birth), it)) }
                        d.address?.let { add(DetailRow(stringResource(R.string.investor_field_address), it)) }
                        if (d.payoutAccounts.isEmpty()) add(DetailRow(stringResource(R.string.investor_bank_accounts), d.bankAccounts.toString()))
                        if (d.company.isNotBlank()) add(DetailRow(stringResource(R.string.company_label), d.company))
                    },
                )
            }
            val deskAccounts: @Composable () -> Unit = {
                // The payout accounts themselves, number masked to the last 4 digits (CEO-023).
                if (d.payoutAccounts.isNotEmpty()) {
                    SoftSection(stringResource(R.string.investor_bank_accounts))
                    d.payoutAccounts.forEach { a ->
                        SoftListRow(
                            if (a.type == "mfs") CeoIcons.PhoneAndroid else CeoIcons.AccountBalance,
                            when (a.status) { "approved" -> Pastel.Lime; "pending" -> Pastel.Amber; "rejected" -> Pastel.Rose; else -> Pastel.Neutral },
                            listOfNotNull(a.provider.ifBlank { null }, a.numberMasked).joinToString("  "),
                            subtitle = listOfNotNull(a.accountName, if (a.isDefault) stringResource(R.string.account_default) else null).joinToString(" · ").ifBlank { null },
                            trailing = {
                                StatusPill(
                                    stringResource(when (a.status) { "approved" -> R.string.account_approved; "pending" -> R.string.account_pending; "rejected" -> R.string.account_rejected; else -> R.string.account_pending }),
                                    when (a.status) { "approved" -> PillTone.Lime; "rejected" -> PillTone.Red; else -> PillTone.Amber }, compact = true,
                                )
                            },
                        )
                    }
                }
            }
            val deskKyc: @Composable () -> Unit = {
                SoftSection(stringResource(R.string.my_kyc_title))
                SoftListRow(
                    CeoIcons.VerifiedUser,
                    when (d.kycStatus) { "verified" -> Pastel.Lime; "pending" -> Pastel.Amber; "rejected" -> Pastel.Rose; else -> Pastel.Neutral },
                    stringResource(
                        when (d.kycStatus) {
                            "verified" -> R.string.investor_kyc_verified
                            "pending" -> R.string.investor_kyc_pending
                            "rejected" -> R.string.investor_kyc_rejected
                            else -> R.string.investor_kyc_not_sent
                        },
                    ),
                    subtitle = if (d.kycCanOpen) stringResource(R.string.investor_kyc_open) else stringResource(R.string.investor_kyc_how),
                    onClick = if (d.kycCanOpen) ({ onOpenKyc(d) }) else null,
                )
            }
            val deskNominees: @Composable () -> Unit = {
                // A company investor has no nominees (owner 2026-11-28).
                if (!d.isCompany && (d.nominees.isNotEmpty() || d.canManage)) {
                    SoftSection(stringResource(R.string.investor_nominees))
                    if (d.nominees.isNotEmpty()) {
                        BentoCard(Modifier.fillMaxWidth()) {
                            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                d.nominees.forEach { n ->
                                    Line(listOfNotNull(n.name, n.relation).joinToString(" · "), n.sharePercent?.let { "${it.toInt()}%" } ?: "—")
                                }
                            }
                        }
                    }
                    if (d.canManage) {
                        SoftListRow(
                            CeoIcons.Groups, Pastel.Mint, stringResource(R.string.nominees_edit),
                            subtitle = stringResource(R.string.nominee_rules),
                            // The whole rule shows (owner screenshot 2026-12-13: it was cut after two lines).
                            subtitleLines = 5,
                            onClick = { onEditNominees(d) },
                        )
                    }
                }
            }
            val deskPapers: @Composable () -> Unit = {
                if (d.canManage) {
                    SoftSection(stringResource(R.string.tile_documents))
                    if (d.documents.isEmpty()) Muted(stringResource(R.string.empty_list))
                    d.documents.forEach { doc -> PaperCard(doc, open) }
                }
            }
            val deskInvestments: @Composable () -> Unit = {
                SoftSection(stringResource(R.string.investments_title))
                if (d.canManage) {
                    SoftListRow(CeoIcons.Add, Pastel.Mint, stringResource(R.string.place_add), onClick = { onPlace(d) })
                }
                if (d.investments.isEmpty()) Muted(stringResource(R.string.empty_list))
                d.investments.forEach { inv ->
                    BentoCard(Modifier.fillMaxWidth()) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Title(inv.project ?: "—")
                                Muted(inv.investedAt.orEmpty())
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                Text(Money.full(inv.amount, d.currency), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                                moneyStatusPill(inv.status)
                            }
                        }
                    }
                }
            }
            // Desktop (DESKTOP-WEB-PLAN.md): the record on the left, its figures and actions on the right.
            if (com.zamzamint.ims.ui.desktop.deskSplitFits()) {
                Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp)) {
                    com.zamzamint.ims.ui.desktop.DeskSplit(
                        sideWidth = 400.dp,
                        main = {
                            deskDetails()
                            deskInvestments()
                            deskPapers()
                        },
                        side = {
                            deskSummary()
                            deskInvited()
                            deskKyc()
                            deskNominees()
                            deskAccounts()
                        },
                    )
                    Spacer(Modifier.height(pageBottom()))
                }
            } else {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    deskSummary()
                    deskInvited()
                    deskDetails()
                    deskAccounts()
                    deskKyc()
                    deskNominees()
                    deskPapers()
                    deskInvestments()
                    Spacer(Modifier.height(pageBottom()))
                }
            }
        }
    }
    papersOf?.let { d -> InvestorPapersSheet(d.name, d.documents, open) { papersOf = null } }
    open.ErrorDialog()
}

/** One investor's papers in a sheet from the bottom: a header with their name and count, then each paper. */
@OptIn(androidx.compose.material3.ExperimentalMaterial3Api::class)
@Composable
private fun InvestorPapersSheet(name: String, docs: List<DocumentRow>, opener: DocumentOpener, onDismiss: () -> Unit) {
    androidx.compose.material3.ModalBottomSheet(onDismissRequest = onDismiss, containerColor = Ims.Surface, shape = com.zamzamint.ims.ui.components.ImsSheetShape, dragHandle = { com.zamzamint.ims.ui.components.ImsSheetHandle() }) {
        Column(
            Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PersonInitials(name, 46.dp)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(stringResource(R.string.investor_papers_title, name), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    Muted(stringResource(R.string.docs_papers_count, docs.size))
                }
            }
            if (docs.isEmpty()) Muted(stringResource(R.string.empty_list))
            docs.forEach { doc -> PaperCard(doc, opener) }
        }
    }
}

/** A person's or project's initials in a soft lavender circle. */
@Composable
internal fun PersonInitials(name: String, size: androidx.compose.ui.unit.Dp) {
    val initials = name.split(' ', '-', '—').filter { it.isNotBlank() }.take(2).joinToString("") { it.take(1).uppercase() }.ifBlank { "?" }
    androidx.compose.foundation.layout.Box(
        Modifier.size(size).clip(androidx.compose.foundation.shape.CircleShape).background(Pastel.Lavender.bg),
        contentAlignment = Alignment.Center,
    ) {
        Text(initials, color = Pastel.Lavender.fg, fontWeight = FontWeight.ExtraBold, fontSize = (size.value * 0.36f).sp, maxLines = 1)
    }
}

@Composable
private fun paperIcon(fileType: String?) = when (fileType?.lowercase()) {
    "pdf" -> CeoIcons.PictureAsPdf
    "jpg", "jpeg", "png", "webp", "heic" -> CeoIcons.Image
    else -> CeoIcons.Description
}

/** One paper: its kind of file, its name and date, and an "Open" pill; the whole card opens it. */
@Composable
internal fun PaperCard(doc: DocumentRow, opener: DocumentOpener, showAbout: Boolean = false) {
    BentoCard(Modifier.fillMaxWidth(), onClick = { opener.open(doc) }, padding = androidx.compose.foundation.layout.PaddingValues(12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(paperIcon(doc.fileType), if (doc.fileType?.lowercase() == "pdf") Pastel.Rose else Pastel.Lavender, 40.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(doc.label, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
                val sub = listOfNotNull(
                    doc.about.takeIf { showAbout && it.isNotBlank() },
                    doc.fileType?.uppercase()?.takeIf { it.isNotBlank() },
                    doc.createdAt,
                ).joinToString(" · ")
                if (sub.isNotBlank()) Text(sub, style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Spacer(Modifier.width(8.dp))
            StatusPill(stringResource(if (opener.opening() == doc.id) R.string.opening_document else R.string.wh_door_open), PillTone.Lime, compact = true)
        }
    }
}

/**
 * The papers of one investor (or project) together in one card (owner 2026-12-13): their initials,
 * name and how many papers, then each paper as a short row that opens it.
 */
@Composable
internal fun PaperOwnerCard(owner: String, docs: List<DocumentRow>, opener: DocumentOpener) {
    BentoCard(Modifier.fillMaxWidth(), padding = androidx.compose.foundation.layout.PaddingValues(14.dp)) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PersonInitials(owner, 42.dp)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(owner, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(
                        listOfNotNull(stringResource(R.string.docs_papers_count, docs.size), docs.firstOrNull()?.company?.takeIf { it.isNotBlank() }).joinToString(" · "),
                        style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                    )
                }
            }
            docs.forEach { doc ->
                Row(
                    Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Pastel.Neutral.bg.copy(alpha = 0.55f))
                        .pressable { opener.open(doc) }.padding(horizontal = 10.dp, vertical = 9.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Icon(paperIcon(doc.fileType), contentDescription = null, tint = if (doc.fileType?.lowercase() == "pdf") Pastel.Rose.fg else Pastel.Lavender.fg, modifier = Modifier.size(20.dp))
                    Spacer(Modifier.width(10.dp))
                    Column(Modifier.weight(1f)) {
                        Text(doc.label, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        doc.createdAt?.let { Text(it, style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted, maxLines = 1) }
                    }
                    if (opener.opening() == doc.id) Text(stringResource(R.string.opening_document), style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted)
                    else Icon(CeoIcons.KeyboardArrowRight, contentDescription = stringResource(R.string.wh_door_open), tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
                }
            }
        }
    }
}

private fun trimShare(v: Double) = if (v % 1.0 == 0.0) v.toLong().toString() else v.toString()

/** A group member who is not in the loaded list (e.g. hidden by the search) still opens. */
private fun onOpenInvestorFallback(companyId: Long, id: Long, rows: List<InvestorRow>, onOpen: (InvestorRow) -> Unit) {
    onOpen(rows.firstOrNull { it.id == id && it.companyId == companyId } ?: InvestorRow(companyId = companyId, id = id, name = ""))
}

// ================================================================ O6 Project

/** O6 One project: figures, who has money in it (tap to open), papers, and writing an update. */
@Composable
fun ProjectFullScreen(
    session: Session,
    load: suspend () -> ProjectDetail,
    download: suspend (DocumentRow) -> com.zamzamint.ims.data.DocFile,
    onOpenInvestor: (companyId: Long, investorId: Long) -> Unit,
    onWriteUpdate: (projectId: Long) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenGroup: ((companyId: Long, groupId: Long) -> Unit)? = null,
    /** Moves a project made by mistake or for testing to Trash (owner 2026-12-17); null = not offered. */
    onTrash: (suspend (ProjectDetail, String) -> String?)? = null,
) {
    val open = rememberDocumentOpener(download)
    val actions = rememberActions()
    var trashing by remember { mutableStateOf<ProjectDetail?>(null) }
    val runTrash = runner(actions) { trashing = null; onBack() }
    PageFrame(stringResource(R.string.projects_title), session, onBack, art = "ill_my_projects") {
        Loadable(load, onSignedOut) { p ->
            val deskPSummary: @Composable () -> Unit = {
                BentoSummary(
                    value = Money.short(p.invested, p.currency),
                    label = listOf(p.code, p.name).filter { it.isNotBlank() }.joinToString(" — "),
                    icon = CeoIcons.Work,
                    stats = listOf(
                        BentoStat(p.target?.let { Money.short(it, p.currency) } ?: "—", stringResource(R.string.target), CeoIcons.Flag, Pastel.Sky),
                        BentoStat(maxOf(p.investorCount, p.investors.size).toString(), stringResource(R.string.investors_title), CeoIcons.Groups, Pastel.Mint),
                    ),
                )
            }
            val deskPRing: @Composable () -> Unit = {
                // The money as a 3D ring: the investors' money and the company's top-up (owner, 2026-12-08).
                BentoCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        val total = ((p.invested.toBigDecimalOrNull() ?: com.zamzamint.ims.platform.DecimalZero) + (p.companyContribution.toBigDecimalOrNull() ?: com.zamzamint.ims.platform.DecimalZero)).toPlainString()
                        val left = daysLeft(p.endDate)
                        MoneyRing(
                            p.invested, p.companyContribution, Money.short(total, p.currency),
                            if (p.status == "running" || p.status == "open") left?.let { stringResource(R.string.days_left, it.toInt()) } else null,
                        )
                        RingLegend(p.invested, p.companyContribution, p.currency)
                        if (p.investorSharePercent + p.companySharePercent > 0) {
                            Muted(stringResource(R.string.project_profit_split, trimShare(p.investorSharePercent), trimShare(p.partnerSharePercent), trimShare(p.companySharePercent)))
                        }
                    }
                }
            }
            val deskPGroup: @Composable () -> Unit = {
                if (p.groupId != null && onOpenGroup != null) {
                    SoftListRow(
                        CeoIcons.Workspaces, Pastel.Mint, p.group ?: stringResource(R.string.groups_title),
                        subtitle = p.sequence?.let { stringResource(R.string.group_project_now, it) }, onClick = { onOpenGroup(p.companyId, p.groupId) },
                    )
                }
            }
            val deskPFacts: @Composable () -> Unit = {
                BentoCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Pills { projectPill(p.status) }
                        // The group already has its own row above when it can be opened (CEO-024: shown twice).
                        if (p.groupId == null || onOpenGroup == null) Line(stringResource(R.string.project_group), p.group ?: stringResource(R.string.project_no_group_short))
                        dates(p.startDate, p.endDate).takeIf { it.isNotBlank() }?.let { Line(stringResource(R.string.project_dates), it) }
                        if (p.company.isNotBlank()) Line(stringResource(R.string.company_label), p.company)
                    }
                }
            }
            val deskPUpdate: @Composable () -> Unit = {
                SoftListRow(CeoIcons.Campaign, Pastel.Lime, stringResource(R.string.project_write_update), subtitle = stringResource(R.string.project_write_update_note), onClick = { onWriteUpdate(p.id) })
            }
            val deskPInvestors: @Composable () -> Unit = {
                SoftSection(stringResource(R.string.investors_title))
                if (p.investors.isEmpty()) Muted(stringResource(R.string.empty_list))
                p.investors.forEach { inv ->
                    BentoCard(Modifier.fillMaxWidth(), onClick = { onOpenInvestor(p.companyId, inv.investorId) }) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            PastelBadge(CeoIcons.Person, Pastel.Neutral, 40.dp)
                            Spacer(Modifier.width(12.dp))
                            Title(inv.name)
                            Spacer(Modifier.weight(1f))
                            Column(horizontalAlignment = Alignment.End) {
                                Text(Money.full(inv.amount, p.currency), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                                moneyStatusPill(inv.status)
                            }
                        }
                    }
                }
            }
            val deskPPapers: @Composable () -> Unit = {
                if (p.documents.isNotEmpty()) {
                    SoftSection(stringResource(R.string.tile_documents))
                    p.documents.forEach { doc -> DocumentLine(doc, open) }
                }
            }
            val deskPTrash: @Composable () -> Unit = {
                if (p.canTrash && onTrash != null) {
                    SoftListRow(
                        CeoIcons.DeleteOutline, Pastel.Rose, stringResource(R.string.project_trash),
                        subtitle = stringResource(R.string.project_trash_note), onClick = { trashing = p },
                    )
                }
            }
            // Desktop (DESKTOP-WEB-PLAN.md): the record on the left, its figures and actions on the right.
            if (com.zamzamint.ims.ui.desktop.deskSplitFits()) {
                Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp)) {
                    com.zamzamint.ims.ui.desktop.DeskSplit(
                        sideWidth = 400.dp,
                        main = {
                            deskPInvestors()
                            deskPPapers()
                        },
                        side = {
                            deskPSummary()
                            deskPRing()
                            deskPGroup()
                            deskPFacts()
                            deskPUpdate()
                            deskPTrash()
                        },
                    )
                    Spacer(Modifier.height(pageBottom()))
                }
            } else {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    deskPSummary()
                    deskPRing()
                    deskPGroup()
                    deskPFacts()
                    deskPUpdate()
                    deskPInvestors()
                    deskPPapers()
                    deskPTrash()
                    Spacer(Modifier.height(pageBottom()))
                }
            }
        }
    }
    open.ErrorDialog()
    trashing?.let { p ->
        var typed by remember(p.id) { mutableStateOf("") }
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Danger,
            onDismissRequest = { if (!actions.busy) trashing = null },
            title = { Text(stringResource(R.string.project_trash)) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(stringResource(R.string.project_trash_type))
                    Text(p.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                    OutlinedTextField(typed, { typed = it }, singleLine = true, modifier = Modifier.fillMaxWidth())
                }
            },
            confirmButton = {
                TextButton(danger = true, onClick = { onTrash?.let { t -> runTrash { t(p, typed.trim()) } } }, enabled = !actions.busy && typed.trim() == p.name.trim()) {
                    Text(stringResource(R.string.project_trash))
                }
            },
            dismissButton = { TextButton(onClick = { trashing = null }, enabled = !actions.busy) { Text(stringResource(R.string.cancel)) } },
        )
    }
    ActionErrorDialog(actions)
}

// ================================================================ Profit distribution

/** The "Profit distribution" tile: every step of paying investors, in the web's order. */
@Composable
fun ProfitHubScreen(
    session: Session,
    onProposals: () -> Unit,
    onSettlements: () -> Unit,
    onBatches: () -> Unit,
    onCapital: () -> Unit,
    onMoney: () -> Unit,
    onBack: () -> Unit,
    loadGroups: (suspend () -> List<GroupRow>)? = null,
    loadSettlements: (suspend () -> List<SettlementRow>)? = null,
    onOpenSettlement: (SettlementRow) -> Unit = {},
    onSignedOut: () -> Unit = {},
    onSettle: (() -> Unit)? = null,
) {
    var group by rememberSaveable { mutableStateOf<Long?>(null) }
    PageFrame(stringResource(R.string.tile_profit_distribution), session, onBack, art = "ill_profit_coins") {
        val deskHNote: @Composable () -> Unit = {
            NoteBento(stringResource(R.string.profit_hub_note))
        }
        val deskHSteps: @Composable () -> Unit = {
            // The steps come first and never move (CEO-028): the group list below loads late,
            // and when it sat above the steps it pushed them down, so a tap on "1. Profit
            // proposals" landed on "3. Payout batches".
            SoftSection(stringResource(R.string.profit_steps))
            if (onSettle != null) {
                SoftListRow(CeoIcons.Calculate, Pastel.Lime, stringResource(R.string.settle_title), subtitle = stringResource(R.string.settle_hub_note), onClick = onSettle)
            }
            SoftListRow(CeoIcons.Lightbulb, Pastel.Lime, "1. " + stringResource(R.string.profit_step_proposals), subtitle = stringResource(R.string.profit_step_proposals_note), onClick = onProposals)
            SoftListRow(CeoIcons.Calculate, Pastel.Sky, "2. " + stringResource(R.string.profit_step_settlements), subtitle = stringResource(R.string.profit_step_settlements_note), onClick = onSettlements)
            SoftListRow(CeoIcons.Payments, Pastel.Mint, "3. " + stringResource(R.string.profit_step_batches), subtitle = stringResource(R.string.profit_step_batches_note), onClick = onBatches)
            SoftListRow(CeoIcons.Savings, Pastel.Amber, stringResource(R.string.profit_step_capital), subtitle = stringResource(R.string.profit_step_capital_note), onClick = onCapital)
            SoftListRow(CeoIcons.AccountBalanceWallet, Pastel.Peach, stringResource(R.string.profit_step_money), subtitle = stringResource(R.string.profit_step_money_note), onClick = onMoney)
        }
        val deskHGroups: @Composable () -> Unit = {
            // Pick a group first, then its settlements (owner, 2026-12-08).
            if (loadGroups != null && loadSettlements != null) {
                Loadable({ loadGroups() to loadSettlements() }, onSignedOut) { (groups, settlements) ->
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        SoftSection(stringResource(R.string.profit_by_group))
                        GroupChips(groups.filter { it.projectsCount > 0 }.map { it.id to it.code.ifBlank { it.name } }, group) { group = it }
                        val picked = groups.firstOrNull { it.id == group }
                        val shown = if (picked == null) settlements.filter { it.status == "draft" || it.pendingPayouts > 0 } else settlements.filter { it.groupId == picked.id }
                        if (picked != null) {
                            BentoSummary(
                                value = Money.short(shown.filter { !it.isLoss }.fold(com.zamzamint.ims.platform.DecimalZero) { a, r -> a + (r.investorPool.toBigDecimalOrNull() ?: com.zamzamint.ims.platform.DecimalZero) }.toPlainString(), picked.currency),
                                label = stringResource(R.string.profit_group_pool, picked.code.ifBlank { picked.name }, trimShare(picked.investorSharePercent)),
                                icon = CeoIcons.Payments,
                                stats = listOf(
                                    BentoStat(shown.count { it.status == "draft" }.toString(), stringResource(R.string.profit_to_check), CeoIcons.Calculate, Pastel.Amber),
                                    BentoStat(shown.sumOf { it.pendingPayouts }.toString(), stringResource(R.string.profit_to_send), CeoIcons.Payments, Pastel.Lime),
                                ),
                            )
                        } else if (shown.isNotEmpty()) {
                            Muted(stringResource(R.string.profit_waiting_all))
                        }
                        if (picked != null && shown.isEmpty()) Muted(stringResource(R.string.profit_group_none))
                        shown.take(12).forEach { r ->
                            SoftListRow(
                                CeoIcons.Calculate, if (r.status == "draft") Pastel.Amber else Pastel.Mint,
                                listOfNotNull(r.projectCode, r.project.takeIf { it.isNotBlank() }).joinToString(" — "),
                                subtitle = listOfNotNull(
                                    Money.full(r.netProfit, r.currency),
                                    r.statusLabel.takeIf { it.isNotBlank() },
                                    r.pendingPayouts.takeIf { it > 0 }?.let { stringResource(R.string.settlement_pending_payouts, it) },
                                ).joinToString(" · "),
                                onClick = { onOpenSettlement(r) },
                            )
                        }
                    }
                }
            }
        }
        // Desktop (DESKTOP-WEB-PLAN.md): the record on the left, its figures and actions on the right.
        if (com.zamzamint.ims.ui.desktop.deskSplitFits()) {
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp)) {
                com.zamzamint.ims.ui.desktop.DeskSplit(
                    sideWidth = 480.dp,
                    main = {
                        deskHNote()
                        deskHSteps()
                    },
                    side = {
                        deskHGroups()
                    },
                )
                Spacer(Modifier.height(pageBottom()))
            }
        } else {
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                deskHNote()
                deskHSteps()
                deskHGroups()
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
}

// ================================================================ Papers

/** Downloads a paper into the app's private cache and opens it with the phone's viewer. */
internal class DocumentOpener(val open: (DocumentRow) -> Unit, val opening: () -> Long?, val ErrorDialog: @Composable () -> Unit)

@Composable
internal fun rememberDocumentOpener(download: suspend (DocumentRow) -> com.zamzamint.ims.data.DocFile): DocumentOpener {
    val scope = rememberCoroutineScope()
    var opening by remember { mutableStateOf<Long?>(null) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val noApp = stringResource(R.string.no_app_to_open)
    return DocumentOpener(
        open = { d ->
            if (opening == null) {
                opening = d.id
                scope.launch {
                    runCatching { download(d) }
                        .onSuccess { file -> com.zamzamint.ims.ui.components.openDoc(file, noApp) }
                        .onFailure { error = it }
                    opening = null
                }
            }
        },
        opening = { opening },
        ErrorDialog = {
            error?.let { e ->
                AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
                    onDismissRequest = { error = null },
                    text = { Text(errorText(e)) },
                    confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(R.string.ok)) } },
                )
            }
        },
    )
}

@Composable
internal fun DocumentLine(doc: DocumentRow, opener: DocumentOpener) {
    BentoCard(Modifier.fillMaxWidth(), onClick = { opener.open(doc) }) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.Description, Pastel.Lavender, 40.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(doc.label, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Muted(listOfNotNull(doc.about.takeIf { it.isNotBlank() }, doc.createdAt).joinToString(" · "))
            }
            StatusPill(stringResource(if (opener.opening() == doc.id) R.string.opening_document else R.string.download), PillTone.Lime, compact = true)
        }
    }
}
