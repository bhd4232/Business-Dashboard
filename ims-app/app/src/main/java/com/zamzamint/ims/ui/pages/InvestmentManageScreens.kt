package com.zamzamint.ims.ui.pages

import android.content.ActivityNotFoundException
import android.content.Intent
import android.net.Uri
import android.webkit.MimeTypeMap
import android.widget.Toast
import androidx.compose.foundation.layout.Arrangement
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
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.core.content.FileProvider
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.DocumentRow
import com.zamzamint.ims.data.InvestorDetail
import com.zamzamint.ims.data.InvestorRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.NewInvestor
import com.zamzamint.ims.data.ProjectDetail
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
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
import java.io.File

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
) {
    var query by rememberSaveable { mutableStateOf("") }
    var submitted by rememberSaveable { mutableStateOf("") }
    var choosing by remember { mutableStateOf(false) }
    val canAdd = session.user.hasPermission("investments.manage")

    PageFrame(
        stringResource(R.string.investors_title), session, onBack,
        action = { GlassIconButton(Icons.Rounded.PersonAdd, stringResource(R.string.investor_add_title), { choosing = true }) },
    ) {
        Loadable({ load(submitted) }, onSignedOut, reloadKey = submitted) { rows ->
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = androidx.compose.foundation.layout.PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoSummary(
                        value = rows.size.toString(),
                        label = stringResource(R.string.investors_total),
                        icon = Icons.Rounded.Groups,
                        action = { WhitePillButton(stringResource(R.string.investor_add_short), { choosing = true }, icon = Icons.Rounded.Add) },
                        stats = listOf(
                            BentoStat(rows.count { it.kycStatus == "verified" }.toString(), stringResource(R.string.kyc_verified_short), Icons.Rounded.VerifiedUser, Pastel.Mint),
                            BentoStat(rows.count { it.kycStatus == "pending" }.toString(), stringResource(R.string.kyc_waiting_short), Icons.Rounded.HourglassTop, Pastel.Amber),
                            BentoStat(rows.count { it.kycStatus == "not_submitted" || it.kycStatus == "rejected" }.toString(), stringResource(R.string.kyc_missing_short), Icons.Rounded.ErrorOutline, Pastel.Rose),
                        ),
                    )
                }
                item {
                    OutlinedTextField(
                        value = query,
                        onValueChange = { query = it; if (it.isBlank() || it.length >= 2) submitted = it },
                        placeholder = { Text(stringResource(R.string.search_hint)) },
                        leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
                        singleLine = true,
                        shape = RoundedCornerShape(22.dp),
                        colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = Ims.Ink, unfocusedContainerColor = Ims.Surface, focusedContainerColor = Ims.Surface),
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                if (rows.isEmpty()) item { SoftEmpty("ill_investors_people") }
                items(rows, key = { "${it.companyId}-${it.id}" }) { r ->
                    BentoCard(Modifier.fillMaxWidth(), onClick = { onOpen(r) }) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            PastelBadge(Icons.Rounded.Person, if (r.kycStatus == "verified") Pastel.Lime else Pastel.Neutral, 44.dp)
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Title(r.name)
                                Muted(listOfNotNull(r.phone, r.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                Text(Money.short(r.lifetimeInvested, r.currency), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                                kycPill(r.kycStatus)
                            }
                        }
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
                        Icons.Rounded.Send, Pastel.Sky, stringResource(R.string.investor_add_invite),
                        subtitle = stringResource(R.string.investor_add_invite_note),
                        subtitleLines = 3,
                        onClick = { choosing = false; onInvite() },
                    )
                    if (canAdd) {
                        SoftListRow(
                            Icons.Rounded.PersonAdd, Pastel.Lime, stringResource(R.string.investor_add_office),
                            subtitle = stringResource(R.string.investor_add_office_note),
                            subtitleLines = 3,
                            onClick = { choosing = false; onAdd() },
                        )
                    }
                }
            },
            confirmButton = { TextButton(onClick = { choosing = false }) { Text(stringResource(R.string.cancel), color = Ims.Ink) } },
            containerColor = Ims.Surface,
        )
    }
}

/** The office adds a person as an investor: the web's "New investor" form, with Google's scanner for the NID. */
@Composable
fun AddInvestorScreen(
    session: Session,
    loadCompanies: suspend () -> List<Choice>,
    onSave: suspend (NewInvestor) -> String?,
    onSaved: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val context = LocalContext.current
    val actions = rememberActions()
    val run = runner(actions) { onSaved() }

    PageFrame(stringResource(R.string.investor_add_office), session, onBack, art = "ill_investors_people") {
        Loadable(loadCompanies, onSignedOut) { companies ->
            var company by rememberSaveable { mutableStateOf(companies.firstOrNull()?.key.orEmpty()) }
            var name by rememberSaveable { mutableStateOf("") }
            var guardian by rememberSaveable { mutableStateOf("") }
            var dob by rememberSaveable { mutableStateOf("") }
            var phone by rememberSaveable { mutableStateOf("") }
            var email by rememberSaveable { mutableStateOf("") }
            var nid by rememberSaveable { mutableStateOf("") }
            var address by rememberSaveable { mutableStateOf("") }
            var front by rememberSaveable { mutableStateOf<Uri?>(null) }
            var back by rememberSaveable { mutableStateOf<Uri?>(null) }
            val scanFront = rememberCardScanner { front = it }
            val scanBack = rememberCardScanner { back = it }

            val dobOk = dob.isBlank() || Regex("^\\d{4}-\\d{2}-\\d{2}$").matches(dob)
            val ready = company.isNotBlank() && name.isNotBlank() && phone.length >= 11 && nid.length >= 5 && dobOk

            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                NoteBento(stringResource(R.string.investor_add_rules))
                if (companies.size > 1) {
                    FormSection(stringResource(R.string.support_which_company)) { PickList(companies, company) { company = it } }
                }
                FormSection(stringResource(R.string.investor_field_name)) { PlainField(name, { name = it }) }
                FormSection(stringResource(R.string.investor_field_phone)) { PlainField(phone, { phone = it.filter { c -> c.isDigit() || c == '+' }.take(15) }, hint = "01XXXXXXXXX", keyboard = KeyboardType.Phone) }
                FormSection(stringResource(R.string.kyc_nid_number)) { PlainField(nid, { nid = it.filter { c -> c.isLetterOrDigit() }.take(20) }, keyboard = KeyboardType.Text) }
                PictureSlot(stringResource(R.string.kyc_nid_front), Icons.Rounded.CreditCard, front, stringResource(R.string.kyc_scan), actions.busy, scanFront)
                PictureSlot(stringResource(R.string.kyc_nid_back), Icons.Rounded.CreditCard, back, stringResource(R.string.kyc_scan), actions.busy, scanBack)
                FormSection(stringResource(R.string.investor_field_guardian)) { PlainField(guardian, { guardian = it }) }
                FormSection(stringResource(R.string.kyc_date_of_birth)) { PlainField(dob, { dob = it.filter { c -> c.isDigit() || c == '-' }.take(10) }, hint = "1990-01-31", keyboard = KeyboardType.Number) }
                FormSection(stringResource(R.string.investor_field_email)) { PlainField(email, { email = it.trim() }, keyboard = KeyboardType.Email) }
                FormSection(stringResource(R.string.investor_field_address)) { PlainField(address, { address = it }, minLines = 2) }
                LimeActionButton(
                    stringResource(R.string.investor_add_save),
                    onClick = {
                        val uris = listOfNotNull(front, back)
                        run {
                            val pictures = if (uris.isEmpty()) emptyList() else readPhotos(context, uris)
                                ?: throw AppException(AppError.Refused(context.getString(R.string.photo_unreadable)))
                            onSave(NewInvestor(company.toLong(), name, guardian, dob, phone, email, nid, address, pictures))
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

/** O4 One investor, all in one place: figures, details, KYC, nominees, papers and investments. */
@Composable
fun InvestorFullScreen(
    session: Session,
    load: suspend () -> InvestorDetail,
    download: suspend (DocumentRow) -> File,
    onOpenKyc: (InvestorDetail) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val open = rememberDocumentOpener(download)
    PageFrame(stringResource(R.string.investors_title), session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut) { d ->
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                BentoSummary(
                    value = Money.short(d.lifetimeInvested, d.currency),
                    label = "${d.name} · ${stringResource(R.string.lifetime_invested)}",
                    icon = Icons.Rounded.Person,
                    stats = listOf(
                        BentoStat(Money.short(d.profitReceived, d.currency), stringResource(R.string.profit_received), Icons.Rounded.Savings, Pastel.Mint),
                        BentoStat(d.investments.size.toString(), stringResource(R.string.investments_title), Icons.Rounded.Work, Pastel.Sky),
                        BentoStat(d.documents.size.toString(), stringResource(R.string.tile_documents), Icons.Rounded.Description, Pastel.Lavender),
                    ),
                )

                SoftSection(stringResource(R.string.investor_section_details))
                BentoCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Pills { moneyStatusPill(d.status); kycPill(d.kycStatus) }
                        d.phone?.let { Line(stringResource(R.string.investor_field_phone), it) }
                        d.email?.let { Line(stringResource(R.string.investor_field_email), it) }
                        d.investorId?.let { Line(stringResource(R.string.investor_field_id), it) }
                        d.guardianName?.let { Line(stringResource(R.string.investor_field_guardian), it) }
                        d.dateOfBirth?.let { Line(stringResource(R.string.kyc_date_of_birth), it) }
                        d.address?.let { Muted(it) }
                        Line(stringResource(R.string.investor_bank_accounts), d.bankAccounts.toString())
                        if (d.company.isNotBlank()) Line(stringResource(R.string.company_label), d.company)
                    }
                }

                SoftSection(stringResource(R.string.my_kyc_title))
                SoftListRow(
                    Icons.Rounded.VerifiedUser,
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

                if (d.nominees.isNotEmpty()) {
                    SoftSection(stringResource(R.string.investor_nominees))
                    BentoCard(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            d.nominees.forEach { n ->
                                Line(listOfNotNull(n.name, n.relation).joinToString(" · "), n.sharePercent?.let { "${it.toInt()}%" } ?: "—")
                            }
                        }
                    }
                }

                if (d.canManage) {
                    SoftSection(stringResource(R.string.tile_documents))
                    if (d.documents.isEmpty()) Muted(stringResource(R.string.empty_list))
                    d.documents.forEach { doc -> DocumentLine(doc, open) }
                }

                SoftSection(stringResource(R.string.investments_title))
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
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    open.ErrorDialog()
}

// ================================================================ O6 Project

/** O6 One project: figures, who has money in it (tap to open), papers, and writing an update. */
@Composable
fun ProjectFullScreen(
    session: Session,
    load: suspend () -> ProjectDetail,
    download: suspend (DocumentRow) -> File,
    onOpenInvestor: (companyId: Long, investorId: Long) -> Unit,
    onWriteUpdate: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val open = rememberDocumentOpener(download)
    PageFrame(stringResource(R.string.projects_title), session, onBack, art = "ill_my_projects") {
        Loadable(load, onSignedOut) { p ->
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                BentoSummary(
                    value = Money.short(p.invested, p.currency),
                    label = listOf(p.code, p.name).filter { it.isNotBlank() }.joinToString(" — "),
                    icon = Icons.Rounded.Work,
                    stats = listOf(
                        BentoStat(p.target?.let { Money.short(it, p.currency) } ?: "—", stringResource(R.string.target), Icons.Rounded.Flag, Pastel.Sky),
                        BentoStat(maxOf(p.investorCount, p.investors.size).toString(), stringResource(R.string.investors_title), Icons.Rounded.Groups, Pastel.Mint),
                    ),
                )
                BentoCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Pills { projectPill(p.status) }
                        p.group?.let { Line(stringResource(R.string.project_group), it) }
                        dates(p.startDate, p.endDate).takeIf { it.isNotBlank() }?.let { Line(stringResource(R.string.project_dates), it) }
                        if (p.company.isNotBlank()) Line(stringResource(R.string.company_label), p.company)
                    }
                }
                SoftListRow(Icons.Rounded.Campaign, Pastel.Lime, stringResource(R.string.project_write_update), subtitle = stringResource(R.string.project_write_update_note), onClick = onWriteUpdate)

                SoftSection(stringResource(R.string.investors_title))
                if (p.investors.isEmpty()) Muted(stringResource(R.string.empty_list))
                p.investors.forEach { inv ->
                    BentoCard(Modifier.fillMaxWidth(), onClick = { onOpenInvestor(p.companyId, inv.investorId) }) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            PastelBadge(Icons.Rounded.Person, Pastel.Neutral, 40.dp)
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

                if (p.documents.isNotEmpty()) {
                    SoftSection(stringResource(R.string.tile_documents))
                    p.documents.forEach { doc -> DocumentLine(doc, open) }
                }
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    open.ErrorDialog()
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
) {
    PageFrame(stringResource(R.string.tile_profit_distribution), session, onBack, art = "ill_profit_coins") {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            NoteBento(stringResource(R.string.profit_hub_note))
            SoftListRow(Icons.Rounded.Lightbulb, Pastel.Lime, "1. " + stringResource(R.string.profit_step_proposals), subtitle = stringResource(R.string.profit_step_proposals_note), onClick = onProposals)
            SoftListRow(Icons.Rounded.Calculate, Pastel.Sky, "2. " + stringResource(R.string.profit_step_settlements), subtitle = stringResource(R.string.profit_step_settlements_note), onClick = onSettlements)
            SoftListRow(Icons.Rounded.Payments, Pastel.Mint, "3. " + stringResource(R.string.profit_step_batches), subtitle = stringResource(R.string.profit_step_batches_note), onClick = onBatches)
            SoftListRow(Icons.Rounded.Savings, Pastel.Amber, stringResource(R.string.profit_step_capital), subtitle = stringResource(R.string.profit_step_capital_note), onClick = onCapital)
            SoftListRow(Icons.Rounded.AccountBalanceWallet, Pastel.Peach, stringResource(R.string.profit_step_money), subtitle = stringResource(R.string.profit_step_money_note), onClick = onMoney)
            Spacer(Modifier.height(pageBottom()))
        }
    }
}

// ================================================================ Papers

/** Downloads a paper into the app's private cache and opens it with the phone's viewer. */
internal class DocumentOpener(val open: (DocumentRow) -> Unit, val opening: () -> Long?, val ErrorDialog: @Composable () -> Unit)

@Composable
internal fun rememberDocumentOpener(download: suspend (DocumentRow) -> File): DocumentOpener {
    val context = LocalContext.current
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
                        .onSuccess { file ->
                            val uri = FileProvider.getUriForFile(context, context.packageName + ".files", file)
                            val type = MimeTypeMap.getSingleton().getMimeTypeFromExtension(file.extension.lowercase()) ?: "application/octet-stream"
                            val intent = Intent(Intent.ACTION_VIEW).setDataAndType(uri, type).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                            try { context.startActivity(intent) } catch (_: ActivityNotFoundException) { Toast.makeText(context, noApp, Toast.LENGTH_LONG).show() }
                        }
                        .onFailure { error = it }
                    opening = null
                }
            }
        },
        opening = { opening },
        ErrorDialog = {
            error?.let { e ->
                AlertDialog(
                    onDismissRequest = { error = null },
                    text = { Text(errorText(e)) },
                    confirmButton = { TextButton(onClick = { error = null }) { Text(stringResource(android.R.string.ok)) } },
                )
            }
        },
    )
}

@Composable
internal fun DocumentLine(doc: DocumentRow, opener: DocumentOpener) {
    BentoCard(Modifier.fillMaxWidth(), onClick = { opener.open(doc) }) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(Icons.Rounded.Description, Pastel.Lavender, 40.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(doc.label, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Muted(listOfNotNull(doc.about.takeIf { it.isNotBlank() }, doc.createdAt).joinToString(" · "))
            }
            StatusPill(stringResource(if (opener.opening() == doc.id) R.string.opening_document else R.string.download), PillTone.Lime, compact = true)
        }
    }
}
