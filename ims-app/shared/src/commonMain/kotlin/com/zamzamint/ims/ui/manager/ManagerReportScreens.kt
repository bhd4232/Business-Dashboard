package com.zamzamint.ims.ui.manager

import com.zamzamint.ims.ui.desktop.*
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.ui.draw.clip
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Calculate
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.Public
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.Shield
import androidx.compose.material.icons.outlined.TableChart
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TradeReport
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffActionPill
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.StaffRow
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.staffText

/*
 * Manager portal M4 — Reports (MANAGER-PORTAL-PLAN.md §3): the web Trade Portal's Reports list
 * and Report page in the Staff look. Each report is built by the server (TradeReportService),
 * every cell already written as the web writes it; the PDF and Excel files are the web's own
 * (TradeReportFileService), opened or shared from the app.
 */

/** The web's icon for each report (Reports::ICONS), as line icons. */
private fun reportLook(key: String): Pair<ImageVector, Tint> = when (key) {
    "daily_sales" -> Icons.Outlined.Description to Tint.Lime
    "monthly_sales" -> Icons.Outlined.CalendarMonth to Tint.Lime
    "receivables_aging" -> Icons.Outlined.Schedule to Tint.Amber
    "stock_ledger" -> Icons.Outlined.Inventory2 to Tint.Peach
    "supplier_payable" -> Icons.Outlined.LocalShipping to Tint.Rose
    "cash_bank" -> Icons.Outlined.AccountBalanceWallet to Tint.Mint
    "lc_status" -> Icons.Outlined.Public to Tint.Sky
    "landed_cost" -> Icons.Outlined.Calculate to Tint.Lavender
    "shipment_advice_register" -> Icons.Outlined.Shield to Tint.Sky
    else -> Icons.Outlined.TableChart to Tint.Plain
}

/** Reports: the 9 reports, one row each; a tap opens it. */
@Composable
fun ManagerReportsScreen(session: Session, repo: Repository, onBack: () -> Unit, onSignedOut: () -> Unit, onOpen: (key: String) -> Unit) {
    ManagerFrame(session, stringResource(R.string.mgr_reports), stringResource(R.string.mgr_reports_b), onBack) {
        Loadable(load = { repo.tradeReports(session, ManagerCompany.selected) }, onSignedOut = onSignedOut, reloadKey = ManagerCompany.selected ?: 0L) { list ->
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                ManagerCompanyTabs(list.companies, list.companyId) { ManagerCompany.selected = it }
                MgrGrid(list.reports, desktopColumns(minCell = 320.dp, max = 3)) { r ->
                    val (icon, tint) = reportLook(r.key)
                    StaffRow(icon, tint, r.title, onClick = { onOpen(r.key) }, titleMaxLines = 2)
                }
            }
        }
    }
}

/**
 * One report: the period (a day, a month, from–to, or as of today), PDF and Excel to open or
 * share, then one card per row (first column as the card's title, the rest as label / value
 * lines) and the total; the report's notes in an ⓘ.
 */
@Composable
fun ManagerReportScreen(session: Session, repo: Repository, key: String, onBack: () -> Unit, onSignedOut: () -> Unit) {
    var from by rememberSaveable { mutableStateOf("") }
    var to by rememberSaveable { mutableStateOf("") }
    val pdf = rememberMgrPdf(onSignedOut)
    ManagerFrame(session, stringResource(R.string.mgr_report_a), stringResource(R.string.mgr_report_b), onBack) {
        Loadable(
            load = { repo.tradeReport(session, key, ManagerCompany.selected, from, to) },
            onSignedOut = onSignedOut,
            reloadKey = listOf(ManagerCompany.selected, from, to),
        ) { report ->
            ReportBody(
                report,
                onFrom = { from = it },
                onTo = { to = it },
                onFile = { format, share ->
                    val download: suspend () -> com.zamzamint.ims.data.DocFile = { repo.downloadTradeReport(session, report.companyId, report.key, format, report.from, report.to) }
                    if (share) pdf.share(download) else pdf.open(download)
                },
                busy = pdf.busy(),
            )
        }
    }
    MgrPdfError(pdf)
}

@Composable
private fun ReportBody(report: TradeReport, onFrom: (String) -> Unit, onTo: (String) -> Unit, onFile: (format: String, share: Boolean) -> Unit, busy: Boolean) {
    val columns = report.columns
    if (isDesktop()) {
        ReportDesktop(report, onFrom, onTo, onFile, busy)
        return
    }
    LazyColumn(
        Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        item {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                ManagerCompanyTabs(report.companies, report.companyId) { ManagerCompany.selected = it }
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(report.title, style = staffText(18.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                    if (report.notes.isNotEmpty()) MgrTip(report.notes.joinToString("\n\n"))
                }
                // The period, as the web page offers it for this report.
                when (report.kind) {
                    "day" -> MgrDateField(report.from, onFrom, stringResource(R.string.mgr_date))
                    "month" -> MgrDateField(report.from, onFrom, stringResource(R.string.mgr_month_any_day))
                    "range" -> Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        MgrDateField(report.from, onFrom, stringResource(R.string.mgr_from), modifier = Modifier.weight(1f))
                        MgrDateField(report.to, onTo, stringResource(R.string.mgr_to), modifier = Modifier.weight(1f))
                    }
                }
                StaffPill(report.period, white = true, height = 28.dp)
                // PDF (in English, as the web's) and Excel, to open or share.
                Row(verticalAlignment = Alignment.CenterVertically) {
                    if (busy) {
                        CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
                        Spacer(Modifier.weight(1f))
                    } else {
                        Row(Modifier.weight(1f).horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            StaffActionPill(stringResource(R.string.mgr_pdf), strong = true) { onFile("pdf", false) }
                            StaffActionPill(stringResource(R.string.mgr_share_pdf), Tint.Sky) { onFile("pdf", true) }
                            StaffActionPill(stringResource(R.string.mgr_excel), Tint.Mint) { onFile("xlsx", false) }
                            StaffActionPill(stringResource(R.string.mgr_share_excel), Tint.Sky) { onFile("xlsx", true) }
                        }
                    }
                    MgrTip(stringResource(R.string.mgr_tip_report_files))
                }
            }
        }
        if (report.rows.isEmpty()) {
            item { StaffRow(Icons.Outlined.TableChart, Tint.Plain, stringResource(R.string.mgr_nothing_period), onClick = null, titleMaxLines = 2) }
        }
        items(report.rows) { row -> ReportCard(columns.map { it.label }, row, total = false) }
        report.totals?.let { totals ->
            item { ReportCard(columns.map { it.label }, listOf(stringResource(R.string.mgr_total)) + totals.drop(1), total = true) }
        }
    }
}

/** One row as a card: the first cell as the title, then every non-empty cell with its column's name. */
@Composable
private fun ReportCard(labels: List<String>, cells: List<String>, total: Boolean) {
    StaffCard {
        Text(cells.firstOrNull().orEmpty(), style = staffText(15.sp, FontWeight.SemiBold), maxLines = 3, overflow = TextOverflow.Ellipsis)
        Spacer(Modifier.height(6.dp))
        labels.drop(1).forEachIndexed { i, label ->
            val value = cells.getOrNull(i + 1).orEmpty()
            if (value.isNotBlank()) {
                Row(Modifier.fillMaxWidth().padding(vertical = 2.dp), verticalAlignment = Alignment.Top) {
                    Text(label, style = staffText(12.5.sp, FontWeight.Medium, Staff.Muted), modifier = Modifier.weight(0.45f))
                    Spacer(Modifier.width(8.dp))
                    Text(
                        value,
                        style = staffText(13.5.sp, if (total) FontWeight.Bold else FontWeight.SemiBold),
                        textAlign = TextAlign.End,
                        modifier = Modifier.weight(0.55f),
                    )
                }
            }
        }
    }
}

/**
 * Desktop: the period and the file buttons on one line, then the report as a real table: every
 * column with its name, numbers right-aligned, the total as the last (shaded) line.
 */
@Composable
private fun ReportDesktop(report: TradeReport, onFrom: (String) -> Unit, onTo: (String) -> Unit, onFile: (format: String, share: Boolean) -> Unit, busy: Boolean) {
    val columns = report.columns
    val weightOf = { i: Int -> if (i == 0) 1.8f else 1f }
    LazyColumn(
        Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        item {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                ManagerCompanyTabs(report.companies, report.companyId) { ManagerCompany.selected = it }
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(report.title, style = staffText(20.sp, FontWeight.SemiBold))
                    if (report.notes.isNotEmpty()) {
                        Spacer(Modifier.width(8.dp))
                        MgrTip(report.notes.joinToString("\n\n"))
                    }
                    Spacer(Modifier.width(12.dp))
                    StaffPill(report.period, white = true, height = 28.dp)
                }
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Bottom) {
                    when (report.kind) {
                        "day" -> MgrDateField(report.from, onFrom, stringResource(R.string.mgr_date), modifier = Modifier.width(260.dp))
                        "month" -> MgrDateField(report.from, onFrom, stringResource(R.string.mgr_month_any_day), modifier = Modifier.width(260.dp))
                        "range" -> {
                            MgrDateField(report.from, onFrom, stringResource(R.string.mgr_from), modifier = Modifier.width(220.dp))
                            MgrDateField(report.to, onTo, stringResource(R.string.mgr_to), modifier = Modifier.width(220.dp))
                        }
                    }
                    Spacer(Modifier.weight(1f))
                    Row(Modifier.padding(bottom = 10.dp), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                        if (busy) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp, modifier = Modifier.size(28.dp))
                        else {
                            StaffActionPill(stringResource(R.string.mgr_pdf), strong = true) { onFile("pdf", false) }
                            StaffActionPill(stringResource(R.string.mgr_share_pdf), Tint.Sky) { onFile("pdf", true) }
                            StaffActionPill(stringResource(R.string.mgr_excel), Tint.Mint) { onFile("xlsx", false) }
                            StaffActionPill(stringResource(R.string.mgr_share_excel), Tint.Sky) { onFile("xlsx", true) }
                        }
                        MgrTip(stringResource(R.string.mgr_tip_report_files))
                    }
                }
            }
        }
        if (report.rows.isEmpty()) {
            item { StaffRow(Icons.Outlined.TableChart, Tint.Plain, stringResource(R.string.mgr_nothing_period), onClick = null, titleMaxLines = 2) }
        } else item {
            StaffCard {
                // Header line.
                Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    columns.forEachIndexed { i, c ->
                        Text(
                            c.label.uppercase(), style = staffText(11.sp, FontWeight.SemiBold, Staff.Muted).copy(letterSpacing = 0.6.sp),
                            textAlign = if (c.numeric) TextAlign.End else TextAlign.Start, maxLines = 2, overflow = TextOverflow.Ellipsis,
                            modifier = Modifier.weight(weightOf(i)),
                        )
                    }
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(Staff.Line))
                @Composable
                fun line(cells: List<String>, total: Boolean) {
                    Row(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).then(if (total) Modifier.background(Staff.PageSoft) else Modifier)
                            .padding(horizontal = 12.dp, vertical = 9.dp),
                        horizontalArrangement = Arrangement.spacedBy(12.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        columns.forEachIndexed { i, c ->
                            Text(
                                cells.getOrNull(i).orEmpty(),
                                style = staffText(if (i == 0) 14.sp else 13.5.sp, if (total || i == 0) FontWeight.SemiBold else FontWeight.Medium),
                                textAlign = if (c.numeric) TextAlign.End else TextAlign.Start, maxLines = 2, overflow = TextOverflow.Ellipsis,
                                modifier = Modifier.weight(weightOf(i)),
                            )
                        }
                    }
                }
                report.rows.forEachIndexed { i, row ->
                    if (i > 0) LedgerRule()
                    line(row, total = false)
                }
                report.totals?.let { totals ->
                    Spacer(Modifier.height(4.dp))
                    line(listOf(stringResource(R.string.mgr_total)) + totals.drop(1), total = true)
                }
            }
        }
    }
}
