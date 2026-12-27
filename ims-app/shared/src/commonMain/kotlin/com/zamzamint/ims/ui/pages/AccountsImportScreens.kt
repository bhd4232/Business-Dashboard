package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.ImportMoneyDetail
import com.zamzamint.ims.data.ImportMoneyList
import com.zamzamint.ims.data.ImportMoneyRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.DetailRow
import com.zamzamint.ims.ui.components.DetailTable
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.desktop.CeoReadingWidth
import com.zamzamint.ims.ui.desktop.DeskGrid
import com.zamzamint.ims.ui.desktop.DeskSplit
import com.zamzamint.ims.ui.desktop.deskCentre
import com.zamzamint.ims.ui.desktop.deskSplitFits
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

/*
 * Accounts → Import money (ACCOUNTS-PLAN.md "ধাপ ২", 2026-12-27): for each import, the invoice, what was
 * paid, what is still due, the China-to-BD costs, the LC's landed-cost sheet, and per piece the buying
 * price, the cost per piece and the selling price. Read only; every figure is the server's
 * (OfficeAccountsImportsController). Cost figures come empty without the cost-price permission and are
 * then not shown. Phone and desktop (isDesktop()) layouts.
 */

private fun positive(amount: String?): Boolean = (amount?.toDoubleOrNull() ?: 0.0) > 0.0

@Composable
fun AccountsImportsScreen(
    session: Session,
    load: suspend (companyId: Long?, filter: String) -> ImportMoneyList,
    onOpen: (companyId: Long, purchaseId: Long) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var companyId by rememberSaveable { mutableStateOf<Long?>(null) }
    var filter by rememberSaveable { mutableStateOf("open") }
    PageFrame(stringResource(R.string.aim_title), session, onBack, info = stringResource(R.string.aim_info)) {
        Loadable(load = { load(companyId, filter) }, onSignedOut = onSignedOut, reloadKey = "${companyId ?: 0L}|$filter") { data ->
            ImportsBody(data, filter, onCompany = { companyId = it }, onFilter = { filter = it }, onOpen = onOpen)
        }
    }
}

@Composable
private fun ImportsBody(
    data: ImportMoneyList,
    filter: String,
    onCompany: (Long) -> Unit,
    onFilter: (String) -> Unit,
    onOpen: (Long, Long) -> Unit,
) {
    val cur = data.currency
    val t = data.totals
    val desk = isDesktop()
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 4.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        if (data.companies.size > 1) {
            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                data.companies.forEach { c -> SoftChip(c.name, c.id == data.companyId, { onCompany(c.id) }) }
            }
        }
        BentoSummary(
            value = Money.short(t.openTotal, cur),
            label = "${data.companyName} · ${stringResource(R.string.aim_on_the_way)}",
            icon = CeoIcons.DirectionsBoat,
            statsInside = true,
            stats = listOf(
                BentoStat(t.openCount.toString(), stringResource(R.string.aim_count), CeoIcons.LocalShipping, Pastel.Sky, onClick = { onFilter("open") }),
                BentoStat(Money.short(t.paid, cur), stringResource(R.string.aim_paid), CeoIcons.CheckCircle, Pastel.Mint),
                BentoStat(Money.short(t.due, cur), stringResource(R.string.aim_due), CeoIcons.Payments, Pastel.Peach, onClick = { onFilter("due") }),
            ),
        )
        Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            SoftChip(stringResource(R.string.aim_filter_open), filter == "open", { onFilter("open") })
            SoftChip(stringResource(R.string.aim_filter_due), filter == "due", { onFilter("due") })
            SoftChip(stringResource(R.string.filter_all), filter == "all", { onFilter("all") })
        }
        if (data.items.isEmpty()) {
            EmptyBento(stringResource(R.string.aim_empty), compact = true)
        } else if (desk) {
            DeskGrid(data.items, desktopColumns(minCell = 360.dp, max = 3), gap = 12.dp) { row -> ImportRow(row, cur) { onOpen(data.companyId, row.id) } }
        } else {
            data.items.forEach { row -> ImportRow(row, cur) { onOpen(data.companyId, row.id) } }
        }
        Spacer(Modifier.height(LocalBarSpace.current + 12.dp))
    }
}

@Composable
private fun ImportRow(row: ImportMoneyRow, currency: String, onClick: () -> Unit) {
    SoftListRow(
        CeoIcons.DirectionsBoat, if (row.status == "received") Pastel.Mint else Pastel.Sky,
        listOfNotNull(row.number, row.supplier).joinToString(" · "),
        subtitle = Money.digits(listOfNotNull(row.statusLabel.takeIf { it.isNotBlank() }, row.lcStageLabel, row.date.takeIf { it.isNotBlank() }).joinToString(" · ")),
        onClick = onClick,
        trailing = {
            Column(horizontalAlignment = Alignment.End) {
                Text(Money.short(row.total, currency), fontWeight = FontWeight.ExtraBold, color = Ims.Ink, fontSize = 15.sp, maxLines = 1)
                Spacer(Modifier.height(3.dp))
                if (positive(row.due)) StatusPill(stringResource(R.string.aim_due) + " " + Money.short(row.due, currency), PillTone.Amber, compact = true)
                else StatusPill(stringResource(R.string.aim_paid), PillTone.Lime, compact = true)
            }
        },
    )
}

// ---------------------------------------------------------------- one import

@Composable
fun AccountsImportScreen(
    session: Session,
    load: suspend () -> ImportMoneyDetail,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    PageFrame(stringResource(R.string.aim_title), session, onBack, info = stringResource(R.string.aim_info)) {
        Loadable(load = load, onSignedOut = onSignedOut) { d -> ImportDetailBody(d) }
    }
}

@Composable
private fun ImportDetailBody(d: ImportMoneyDetail) {
    val split = deskSplitFits()
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState())
            .then(if (isDesktop() && !split) Modifier.deskCentre(CeoReadingWidth) else Modifier)
            .padding(horizontal = 16.dp, vertical = 4.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        if (split) {
            DeskSplit(sideWidth = 400.dp, main = { ImportItems(d); ImportCosts(d); ImportLc(d) }, side = { ImportMoneyCard(d) })
        } else {
            ImportMoneyCard(d)
            ImportItems(d)
            ImportCosts(d)
            ImportLc(d)
        }
        Spacer(Modifier.height(LocalBarSpace.current + 12.dp))
    }
}

/** The invoice: total, paid, due (the web purchase page's Totals). */
@Composable
private fun ColumnScope.ImportMoneyCard(d: ImportMoneyDetail) {
    val cur = d.currency
    val m = d.money
    BentoSummary(
        value = Money.short(m.total, cur),
        label = Money.digits(listOfNotNull(d.number, d.supplier).joinToString(" · ")),
        icon = CeoIcons.ReceiptLong,
        statsInside = true,
        action = { StatusPill(d.statusLabel, if (d.status == "received") PillTone.Lime else PillTone.Amber) },
        stats = listOf(
            BentoStat(Money.short(m.paid, cur), stringResource(R.string.aim_paid), CeoIcons.CheckCircle, Pastel.Mint),
            BentoStat(Money.short(m.due, cur), stringResource(R.string.aim_due), CeoIcons.Payments, Pastel.Peach),
        ),
    )
    SoftSection(stringResource(R.string.aim_invoice))
    DetailTable(
        buildList {
            add(DetailRow(stringResource(R.string.aim_goods), Money.full(m.subtotal, cur)))
            if (positive(d.costsTotal)) add(DetailRow(stringResource(R.string.aim_costs), Money.full(d.costsTotal, cur)))
            if (positive(m.discount)) add(DetailRow(stringResource(R.string.aim_discount), Money.full(m.discount, cur)))
            if (positive(m.vat)) add(DetailRow(stringResource(R.string.aim_vat), Money.full(m.vat, cur)))
            add(DetailRow(stringResource(R.string.aim_total), content = { Text(Money.full(m.total, cur), fontWeight = FontWeight.ExtraBold, color = Ims.Ink) }))
            add(DetailRow(stringResource(R.string.aim_paid), Money.full(m.paid, cur)))
            add(DetailRow(stringResource(R.string.aim_due), content = { Text(Money.full(m.due, cur), fontWeight = FontWeight.ExtraBold, color = if (positive(m.due)) Ims.Red else Ims.Ink) }))
            d.paymentMethod?.takeIf { it.isNotBlank() }?.let { add(DetailRow(stringResource(R.string.aim_how_paid), it)) }
        },
    )
}

/** Per piece: buying price, cost per piece (purchase), cost per piece (LC) and the selling price now. */
@Composable
private fun ColumnScope.ImportItems(d: ImportMoneyDetail) {
    if (d.items.isEmpty()) return
    val cur = d.currency
    SoftSection(stringResource(R.string.aim_items))
    val cells = desktopColumns(minCell = 300.dp, max = 2).takeIf { deskSplitFits() } ?: 1
    DeskGrid(d.items, cells, gap = 12.dp) { item ->
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            SoftListRow(
                CeoIcons.Inventory2, Pastel.Sky, item.product,
                subtitle = Money.digits(stringResource(R.string.aim_qty, item.quantity)),
            )
            DetailTable(
                listOfNotNull(
                    item.unitCost?.let { DetailRow(stringResource(R.string.aim_buy), Money.full(it, cur)) },
                    item.landedUnitCost?.let { DetailRow(stringResource(R.string.aim_landed_unit), Money.full(it, cur)) },
                    item.lcLandedUnit?.let { DetailRow(stringResource(R.string.aim_lc_unit), Money.full(it, cur)) },
                    item.sellingPrice?.let { DetailRow(stringResource(R.string.aim_sell), content = { Text(Money.full(it, cur), fontWeight = FontWeight.ExtraBold, color = Ims.Ink) }) },
                ),
            )
        }
    }
}

/** The China-to-BD costs written on the purchase. */
@Composable
private fun ColumnScope.ImportCosts(d: ImportMoneyDetail) {
    if (d.costs.isEmpty()) return
    val cur = d.currency
    SoftSection(stringResource(R.string.aim_costs))
    DetailTable(
        d.costs.map { DetailRow(it.label, Money.full(it.amount, cur)) } +
            DetailRow(stringResource(R.string.aim_costs_total), content = { Text(Money.full(d.costsTotal, cur), fontWeight = FontWeight.ExtraBold, color = Ims.Ink) }) +
            DetailRow(stringResource(R.string.aim_landed_total), Money.full(d.landedTotal, cur)),
    )
}

/** The LC file's landed-cost sheet, when the import has an LC file. */
@Composable
private fun ColumnScope.ImportLc(d: ImportMoneyDetail) {
    val lc = d.lc ?: return
    val cur = d.currency
    Row(verticalAlignment = Alignment.CenterVertically) {
        SoftSection(stringResource(R.string.aim_lc), Modifier.weight(1f))
        StatusPill(
            stringResource(if (lc.applied) R.string.aim_lc_applied else R.string.aim_lc_not_applied),
            if (lc.applied) PillTone.Lime else PillTone.Neutral, compact = true,
        )
    }
    DetailTable(
        buildList {
            val rate = lc.rate?.let { r -> if (r == kotlin.math.floor(r)) r.toLong().toString() else r.toString() } ?: "—"
            add(DetailRow(Money.digits(stringResource(R.string.aim_lc_goods, rate)), Money.full(lc.goodsBdt, cur)))
            lc.lines.forEach { line ->
                add(DetailRow(line.label, Money.digits(Money.full(line.amount, cur) + (if (line.paidBy.isNotBlank()) " · " + stringResource(R.string.aim_paid_by, line.paidBy) else ""))))
            }
            add(DetailRow(stringResource(R.string.aim_lc_costs), Money.full(lc.costs, cur)))
            add(DetailRow(stringResource(R.string.aim_lc_total), content = { Text(Money.full(lc.total, cur), fontWeight = FontWeight.ExtraBold, color = Ims.Ink) }))
            lc.perUnit?.let { add(DetailRow(stringResource(R.string.aim_lc_per_unit), Money.full(it, cur))) }
        },
    )
}
