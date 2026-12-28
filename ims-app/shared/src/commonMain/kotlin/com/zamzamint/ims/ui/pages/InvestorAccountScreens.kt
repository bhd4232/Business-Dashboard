package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.ui.desktop.InvestorButtonWidth
import com.zamzamint.ims.ui.desktop.InvestorGridRow
import com.zamzamint.ims.ui.desktop.investorMaxWidth
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import androidx.compose.foundation.layout.widthIn
import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.layout.Arrangement
import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Box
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
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.InvestorAccountDetails
import com.zamzamint.ims.data.InvestorSupportList
import com.zamzamint.ims.data.NewPaymentAccount
import com.zamzamint.ims.data.NewSupportQuestion
import com.zamzamint.ims.data.PaymentAccountRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.ThreadRow
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CountBubble
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.NewPill
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

/*
 * Investor Portal phase 2 (docs/mobile-app/ARCHITECTURE.md I9, I10): Support
 * (questions to the office) and the person's details, nominees and payment
 * accounts. The ERP decides everything with the same services as the web
 * portal; the details and nominees are shown only (a change goes through the
 * office, as on the website), and a new payment account waits for approval.
 */

// ---------------------------------------------------------------- I9 Support

@Composable
fun MySupportScreen(
    session: Session,
    load: suspend () -> InvestorSupportList,
    onOpen: (ThreadRow) -> Unit,
    onNew: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    PageFrame(stringResource(R.string.my_support_title), session, onBack, action = { NewPill(stringResource(R.string.support_new_question), onNew) }) {
        Loadable(load, onSignedOut) { data ->
            val rows = data.items
            val cols = desktopColumns()
            LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item {
                    BentoSummary(
                        value = rows.size.toString(),
                        label = stringResource(R.string.my_support_title),
                        icon = CeoIcons.SupportAgent,
                        modifier = Modifier.padding(top = 4.dp),
                        stats = listOf(
                            BentoStat(rows.count { it.unread }.toString(), stringResource(R.string.stat_unread), CeoIcons.MarkEmailUnread, Pastel.Rose),
                            BentoStat(rows.count { it.status == "open" }.toString(), stringResource(R.string.support_open), CeoIcons.Forum, Pastel.Mint),
                        ),
                    )
                }
                if (data.companies.isEmpty()) item { NoteBento(stringResource(R.string.support_not_open)) }
                if (rows.isEmpty()) item { SoftEmpty() }
                // Desktop: the questions as a grid of cards (DESKTOP-WEB-PLAN.md §4).
                if (cols > 1) items(rows.chunked(cols)) { row -> InvestorGridRow(row, cols, 12.dp) { t -> ThreadCard(t, onOpen) } }
                else items(rows, key = { "${it.companyId}-${it.id}" }) { t -> ThreadCard(t, onOpen) }
                item { Spacer(Modifier.height(pageBottom())) }
            }
        }
    }
}

/** One question to the office: subject, project, company, last message day, unread or open/closed. */
@Composable
private fun ThreadCard(t: ThreadRow, onOpen: (ThreadRow) -> Unit) {
    BentoCard(Modifier.fillMaxWidth().then(if (isDesktop()) Modifier.handCursor() else Modifier), onClick = { onOpen(t) }) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.Forum, if (t.unread) Pastel.Lime else Pastel.Sky, 42.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Title(t.subject)
                Muted(listOfNotNull(t.project, t.company.takeIf { it.isNotBlank() }, day(t.lastMessageAt).takeIf { it.isNotBlank() }).joinToString(" · "))
            }
            if (t.unread) CountBubble(1) else StatusPill(stringResource(if (t.status == "open") R.string.support_open else R.string.support_closed), if (t.status == "open") PillTone.Lime else PillTone.Neutral)
        }
    }
}

@Composable
fun NewQuestionScreen(
    session: Session,
    /** "<company id>:<project id>" when asked from a project card (INV-001). */
    preset: String? = null,
    load: suspend () -> InvestorSupportList,
    onSend: suspend (NewSupportQuestion) -> String?,
    onSent: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    val run = runner(actions, onSent)

    PageFrame(stringResource(R.string.support_new_question), session, onBack) {
        Loadable(load, onSignedOut) { data ->
            val presetProject = data.projects.firstOrNull { it.key == preset }
            var company by remember { mutableStateOf(presetProject?.key?.substringBefore(':') ?: data.companies.firstOrNull()?.key.orEmpty()) }
            var project by remember { mutableStateOf(presetProject?.key.orEmpty()) }
            var subject by remember { mutableStateOf("") }
            var body by remember { mutableStateOf("") }
            val projects = data.projects.filter { it.key.substringBefore(':') == company }

            val desk = isDesktop()
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).investorMaxWidth(desk).padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                if (data.companies.isEmpty()) {
                    NoteBento(stringResource(R.string.support_not_open))
                    return@Column
                }
                if (data.companies.size > 1) {
                    FormSection(stringResource(R.string.support_which_company)) { PickList(data.companies, company) { company = it; project = "" } }
                }
                if (projects.isNotEmpty()) {
                    FormSection(stringResource(R.string.support_about_project)) {
                        PickList(projects, project) { project = if (project == it) "" else it }
                    }
                }
                FormSection(stringResource(R.string.support_subject)) { PlainField(subject, { subject = it.take(255) }) }
                FormSection(stringResource(R.string.support_your_message)) { PlainField(body, { body = it.take(3000) }, minLines = 4) }
                LimeActionButton(
                    stringResource(R.string.support_send_message),
                    onClick = {
                        run {
                            onSend(
                                NewSupportQuestion(
                                    companyId = company.toLongOrNull(),
                                    projectId = project.substringAfter(':', "").toLongOrNull(),
                                    subject = subject.trim(),
                                    body = body.trim(),
                                ),
                            )
                        }
                    },
                    modifier = if (desk) Modifier.align(Alignment.End).widthIn(max = InvestorButtonWidth).fillMaxWidth() else Modifier.fillMaxWidth(),
                    enabled = body.isNotBlank() && !actions.busy,
                )
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    ActionErrorDialog(actions)
}

// ---------------------------------------------------------------- I10 My details

@Composable
fun MyAccountScreen(
    session: Session,
    load: suspend () -> InvestorAccountDetails,
    onAddPayment: () -> Unit,
    onKyc: () -> Unit,
    onAgreements: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    PageFrame(stringResource(R.string.my_account_title), session, onBack) {
        Loadable(load, onSignedOut) { d ->
            if (desktopColumns() > 1) {
                // Desktop: who the person is on the left; nominees and payment accounts beside it (plan §4.2).
                Row(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp),
                    horizontalArrangement = Arrangement.spacedBy(20.dp), verticalAlignment = Alignment.Top,
                ) {
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        AccountSummary(d)
                        AccountDetails(d)
                        d.representative?.let { r ->
                            SoftSection(stringResource(R.string.my_account_representative))
                            AccountRepresentative(r)
                        }
                        NoteBento(stringResource(R.string.my_account_change_note))
                        AccountLinks(onKyc, onAgreements)
                    }
                    Column(Modifier.weight(1f).padding(top = 4.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        if (!d.isCompany) {
                            SoftSection(stringResource(R.string.nominees_title))
                            if (d.nominees.isEmpty()) Muted(stringResource(R.string.nominees_none))
                            d.nominees.forEach { n -> NomineeCard(n) }
                        }
                        PaymentAccountsHeader(onAddPayment)
                        if (d.paymentAccounts.isEmpty()) SoftEmpty()
                        d.paymentAccounts.forEach { a -> PaymentAccountCard(a, showCompany = d.companies.size > 1) }
                        Spacer(Modifier.height(24.dp))
                    }
                }
                return@Loadable
            }
            LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item { AccountSummary(d) }
                item { AccountDetails(d) }
                d.representative?.let { r ->
                    item {
                        SoftSection(stringResource(R.string.my_account_representative))
                    }
                    item { AccountRepresentative(r) }
                }
                item { NoteBento(stringResource(R.string.my_account_change_note)) }
                item { AccountLinks(onKyc, onAgreements) }

                if (!d.isCompany) {
                    item { SoftSection(stringResource(R.string.nominees_title)) }
                    if (d.nominees.isEmpty()) item { Muted(stringResource(R.string.nominees_none)) }
                    items(d.nominees) { n -> NomineeCard(n) }
                }

                item { PaymentAccountsHeader(onAddPayment) }
                if (d.paymentAccounts.isEmpty()) item { SoftEmpty() }
                items(d.paymentAccounts, key = { "${it.companyId}-${it.id}" }) { a -> PaymentAccountCard(a, showCompany = d.companies.size > 1) }
                item { Spacer(Modifier.height(pageBottom())) }
            }
        }
    }
}

@Composable
private fun AccountSummary(d: InvestorAccountDetails) {
    BentoSummary(
        value = d.name,
        label = d.phone.orEmpty(),
        icon = CeoIcons.Person,
        modifier = Modifier.padding(top = 4.dp),
        stats = listOf(
            BentoStat(d.paymentAccounts.size.toString(), stringResource(R.string.payment_accounts_title), CeoIcons.AccountBalance, Pastel.Sky),
            BentoStat(d.nominees.size.toString(), stringResource(R.string.nominees_title), CeoIcons.Groups, Pastel.Lavender),
        ),
    )
}

@Composable
private fun AccountDetails(d: InvestorAccountDetails) {
    BentoCard(Modifier.fillMaxWidth()) {
        Line(stringResource(R.string.my_account_email), d.email ?: "—")
        Line(stringResource(R.string.my_account_address), d.address ?: "—")
        d.investorIdMasked?.let { Line(stringResource(if (d.isCompany) R.string.my_account_trade_licence else R.string.my_account_investor_id), it) }
        d.tinNumber?.let { Line(stringResource(R.string.my_account_tin), it) }
    }
}

@Composable
private fun AccountRepresentative(r: com.zamzamint.ims.data.RepresentativeInfo) {
    BentoCard(Modifier.fillMaxWidth()) {
        Title(r.name ?: "—")
        Muted(listOfNotNull(r.designation, r.phone).joinToString(" · "))
    }
}

@Composable
private fun AccountLinks(onKyc: () -> Unit, onAgreements: () -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        AccountLinkTile(stringResource(R.string.my_kyc_title), CeoIcons.Badge, Pastel.Sky, Modifier.weight(1f), onKyc)
        AccountLinkTile(stringResource(R.string.agreements_title), CeoIcons.Description, Pastel.Peach, Modifier.weight(1f), onAgreements)
    }
}

@Composable
private fun NomineeCard(n: com.zamzamint.ims.data.NomineeInfo) {
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.Person, Pastel.Lavender, 40.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Title(n.name)
                Muted(listOfNotNull(n.relation, n.phone).joinToString(" · "))
            }
            n.share?.let { StatusPill("${if (it % 1.0 == 0.0) it.toInt().toString() else it.toString()}%", PillTone.Lime) }
        }
    }
}

@Composable
private fun PaymentAccountsHeader(onAddPayment: () -> Unit) {
    Row(Modifier.fillMaxWidth().padding(top = 6.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(stringResource(R.string.payment_accounts_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
        NewPill(stringResource(R.string.payment_account_add), onAddPayment)
    }
}

/** A small Bento tile that opens a page (KYC, agreements). */
@Composable
private fun AccountLinkTile(text: String, icon: androidx.compose.ui.graphics.vector.ImageVector, tone: Pastel, modifier: Modifier, onClick: () -> Unit) {
    BentoCard(if (isDesktop()) modifier.handCursor() else modifier, onClick = onClick) {
        PastelBadge(icon, tone, 40.dp)
        Spacer(Modifier.height(10.dp))
        Text(text, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink, maxLines = 1)
    }
}

@Composable
private fun PaymentAccountCard(a: PaymentAccountRow, showCompany: Boolean) {
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(if (a.type == "mfs") CeoIcons.PhoneAndroid else CeoIcons.AccountBalance, if (a.isDefault) Pastel.Lime else Pastel.Sky, 42.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Title(a.display)
                Muted(listOfNotNull(a.accountName, a.company.takeIf { showCompany && it.isNotBlank() }).joinToString(" · "))
            }
            StatusPill(
                a.statusLabel.ifBlank { a.status },
                when (a.status) { "approved" -> PillTone.Lime; "rejected" -> PillTone.Red; else -> PillTone.Amber },
            )
        }
        if (a.isDefault) {
            Spacer(Modifier.height(6.dp))
            Text(stringResource(R.string.payment_account_default), style = MaterialTheme.typography.labelLarge, color = Ims.LimeDeep)
        }
        a.rejectionReason?.takeIf { it.isNotBlank() }?.let {
            Spacer(Modifier.height(6.dp))
            Text(it, style = MaterialTheme.typography.bodySmall, color = Ims.Red)
        }
    }
}

@Composable
fun AddPaymentAccountScreen(
    session: Session,
    load: suspend () -> InvestorAccountDetails,
    onSend: suspend (NewPaymentAccount) -> String?,
    onSent: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    val run = runner(actions, onSent)
    val bankLabel = stringResource(R.string.payment_type_bank)
    val mfsLabel = stringResource(R.string.payment_type_mfs)

    PageFrame(stringResource(R.string.payment_account_add), session, onBack) {
        Loadable(load, onSignedOut) { d ->
            var company by remember { mutableStateOf(d.companies.firstOrNull()?.key.orEmpty()) }
            var type by remember { mutableStateOf("bank") }
            var bank by remember { mutableStateOf("") }
            var branch by remember { mutableStateOf("") }
            var routing by remember { mutableStateOf("") }
            var holder by remember { mutableStateOf("") }
            var number by remember { mutableStateOf("") }
            var provider by remember { mutableStateOf("") }
            var mobile by remember { mutableStateOf("") }

            val ready = if (type == "bank") {
                bank.isNotBlank() && branch.isNotBlank() && routing.length == 9 && holder.isNotBlank() && number.isNotBlank()
            } else {
                provider.isNotBlank() && Regex("^01\\d{9}$").matches(mobile)
            }

            val desk = isDesktop()
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).investorMaxWidth(desk).padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                NoteBento(stringResource(R.string.payment_account_note))
                if (d.companies.size > 1) {
                    FormSection(stringResource(R.string.support_which_company)) { PickList(d.companies, company) { company = it } }
                }
                FormSection(stringResource(R.string.payment_type)) {
                    ChipPick(listOf(Choice("bank", bankLabel), Choice("mfs", mfsLabel)), type) { type = it }
                }
                if (type == "bank" && desk) {
                    // Desktop: the short bank fields two to a row (plan §4.2).
                    Row(horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                        Box(Modifier.weight(1f)) { FormSection(stringResource(R.string.payment_bank_name)) { PlainField(bank, { bank = it.take(255) }) } }
                        Box(Modifier.weight(1f)) { FormSection(stringResource(R.string.payment_branch)) { PlainField(branch, { branch = it.take(255) }) } }
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                        Box(Modifier.weight(1f)) { FormSection(stringResource(R.string.payment_routing)) { PlainField(routing, { routing = it.filter(Char::isDigit).take(9) }, keyboard = KeyboardType.Number) } }
                        Box(Modifier.weight(1f)) { FormSection(stringResource(R.string.payment_account_number)) { PlainField(number, { number = it.take(40) }, keyboard = KeyboardType.Number) } }
                    }
                    FormSection(stringResource(R.string.payment_account_name)) { PlainField(holder, { holder = it.take(255) }) }
                } else if (type == "bank") {
                    FormSection(stringResource(R.string.payment_bank_name)) { PlainField(bank, { bank = it.take(255) }) }
                    FormSection(stringResource(R.string.payment_branch)) { PlainField(branch, { branch = it.take(255) }) }
                    FormSection(stringResource(R.string.payment_routing)) { PlainField(routing, { routing = it.filter(Char::isDigit).take(9) }, keyboard = KeyboardType.Number) }
                    FormSection(stringResource(R.string.payment_account_name)) { PlainField(holder, { holder = it.take(255) }) }
                    FormSection(stringResource(R.string.payment_account_number)) { PlainField(number, { number = it.take(40) }, keyboard = KeyboardType.Number) }
                } else {
                    FormSection(stringResource(R.string.payment_service)) { ChipPick(d.mfsProviders, provider) { provider = it } }
                    FormSection(stringResource(R.string.payment_mobile)) { PlainField(mobile, { mobile = it.filter(Char::isDigit).take(11) }, hint = "01XXXXXXXXX", keyboard = KeyboardType.Phone) }
                }
                LimeActionButton(
                    stringResource(R.string.payment_account_send),
                    onClick = {
                        run {
                            onSend(
                                if (type == "bank") {
                                    NewPaymentAccount(company.toLongOrNull(), "bank", bank.trim(), branch.trim(), routing, holder.trim(), number.trim())
                                } else {
                                    NewPaymentAccount(company.toLongOrNull(), "mfs", mfsProvider = provider, mfsNumber = mobile)
                                },
                            )
                        }
                    },
                    modifier = if (desk) Modifier.align(Alignment.End).widthIn(max = InvestorButtonWidth).fillMaxWidth() else Modifier.fillMaxWidth(),
                    enabled = ready && !actions.busy,
                )
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    ActionErrorDialog(actions)
}
