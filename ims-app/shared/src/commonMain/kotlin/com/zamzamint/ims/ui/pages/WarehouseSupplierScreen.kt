package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.SupplierAccount
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.desktop.DesktopMaxWidth
import com.zamzamint.ims.ui.desktop.deskCentre
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

// ================================================================ Warehouse → Purchasing → Suppliers → one supplier
//
// ERP audit A6 + A9, placed where the owner's rule of 2027-01-02 puts them (each thing in its own place): a tap on
// a supplier in the Suppliers list opens his account. The same pieces as every Warehouse page — the summary card,
// sections, soft rows — and the web's own figures: the Supplier Account block line by line, the products, the
// goods receipts (GRN) the account is worked out from, and the payments. Read only.

@Composable
fun WarehouseSupplierAccountScreen(
    session: Session,
    load: suspend () -> SupplierAccount,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    PageFrame(stringResource(R.string.sa_title), session, onBack, info = stringResource(R.string.sa_info)) {
        Loadable(load = load, onSignedOut = onSignedOut) { data -> SupplierAccountBody(data) }
    }
}

@Composable
private fun SupplierAccountBody(data: SupplierAccount) {
    val owed = (data.balance.toDoubleOrNull() ?: 0.0) > 0.0
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).deskCentre(DesktopMaxWidth).padding(horizontal = 16.dp, vertical = 4.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        // Who, and what we still owe him: the account's last line.
        BentoSummary(
            value = Money.full(data.balance, data.currency),
            label = data.lines.lastOrNull()?.label ?: data.supplier.name,
            icon = CeoIcons.Store,
            modifier = Modifier.padding(top = 2.dp),
            statsInside = true,
            action = { com.zamzamint.ims.ui.components.PhoneActions(data.supplier.phone) },
            stats = listOf(
                BentoStat(data.receiptsTotal.toString(), stringResource(R.string.sa_receipts_short), CeoIcons.Inventory2, Pastel.Lime),
                BentoStat(data.payments.size.toString(), stringResource(R.string.wh_payments_tab), CeoIcons.Payments, Pastel.Mint),
            ),
        )
        Text(
            listOfNotNull(data.supplier.name, data.supplier.companyLabel?.takeIf { it.isNotBlank() }).joinToString(" · "),
            color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 18.sp,
        )
        if (data.balanceNote.isNotBlank()) {
            StatusPill(data.balanceNote, if (!data.isFinal) PillTone.Amber else if (owed) PillTone.Red else PillTone.Lime, compact = true)
        }

        // The account block, as the web report prints it.
        SoftSection(stringResource(R.string.sa_account))
        BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(horizontal = 14.dp, vertical = 8.dp)) {
            data.lines.forEach { line ->
                Row(Modifier.fillMaxWidth().padding(vertical = 7.dp), verticalAlignment = Alignment.CenterVertically) {
                    Text(line.label, color = if (line.strong) Ims.Ink else Ims.TextMuted, fontWeight = if (line.strong) FontWeight.Bold else FontWeight.Normal, fontSize = 14.sp, modifier = Modifier.weight(1f))
                    Spacer(Modifier.width(8.dp))
                    Text(Money.full(line.value, data.currency), color = Ims.Ink, fontWeight = if (line.strong) FontWeight.ExtraBold else FontWeight.Medium, fontSize = 14.sp, textAlign = TextAlign.End)
                }
                if (line.strong) Box(Modifier.fillMaxWidth().height(1.dp).background(Color(0xFFF0F2EC)))
            }
        }

        if (data.products.isNotEmpty()) {
            SoftSection(stringResource(R.string.sa_products))
            data.products.forEach { p ->
                SoftListRow(
                    icon = CeoIcons.Inventory2, tone = Pastel.Sky, title = p.name,
                    subtitle = Money.digits(stringResource(R.string.sa_product_line, p.received, p.short, p.damage, p.sold, p.stock)),
                    trailing = { StatusPill(Money.full(p.value, data.currency), PillTone.Neutral, compact = true) },
                )
            }
            if (data.moreProducts > 0) {
                Text(Money.digits(stringResource(R.string.sa_more_products, data.moreProducts)), color = Ims.TextMuted, fontSize = 13.sp)
            }
        }

        // Goods receipts (GRN): each delivery, newest first.
        SoftSection(stringResource(R.string.sa_receipts))
        if (data.receipts.isEmpty()) {
            Text(stringResource(R.string.sa_no_receipts), color = Ims.TextMuted, fontSize = 14.sp)
        }
        data.receipts.forEach { r ->
            SoftListRow(
                icon = CeoIcons.Inventory2, tone = Pastel.Lime,
                title = listOfNotNull(r.number, r.date?.let { Money.digits(com.zamzamint.ims.ui.manager.shownDate(it)) }).joinToString(" · "),
                subtitle = Money.digits(
                    listOfNotNull(
                        stringResource(R.string.sa_receipt_line, r.pieces, r.short, r.damage),
                        r.reference?.takeIf { it.isNotBlank() },
                        if (r.opening) stringResource(R.string.sa_opening) else null,
                    ).joinToString(" · "),
                ),
                trailing = { StatusPill(Money.full(r.value, data.currency), PillTone.Lime, compact = true) },
            )
        }
        if (data.receiptsTotal > data.receipts.size) {
            Text(Money.digits(stringResource(R.string.sa_receipts_more, data.receipts.size, data.receiptsTotal)), color = Ims.TextMuted, fontSize = 13.sp)
        }

        if (data.payments.isNotEmpty()) {
            SoftSection(stringResource(R.string.wh_payments_tab))
            data.payments.forEach { p ->
                SoftListRow(
                    icon = CeoIcons.Payments, tone = Pastel.Mint, title = p.number,
                    subtitle = listOfNotNull(p.date?.let { Money.digits(com.zamzamint.ims.ui.manager.shownDate(it)) }, p.method.takeIf { it.isNotBlank() }, p.reference?.takeIf { it.isNotBlank() }).joinToString(" · "),
                    trailing = { StatusPill(Money.full(p.amount, data.currency), PillTone.Lime, compact = true) },
                )
            }
        }
        Spacer(Modifier.height(pageBottom()))
    }
}
