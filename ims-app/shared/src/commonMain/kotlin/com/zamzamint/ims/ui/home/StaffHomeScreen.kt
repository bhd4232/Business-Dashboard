package com.zamzamint.ims.ui.home

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.background
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Assignment
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.DocumentScanner
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.BarChart
import androidx.compose.material.icons.outlined.Business
import androidx.compose.material.icons.outlined.Groups
import androidx.compose.material.icons.outlined.Insights
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.Language
import androidx.compose.material.icons.outlined.Mail
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Receipt
import androidx.compose.material.icons.outlined.Refresh
import androidx.compose.material.icons.outlined.ShoppingCart
import androidx.compose.material.icons.outlined.Storefront
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material.icons.outlined.Warehouse
import androidx.compose.material.icons.outlined.WorkOutline
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppCache
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.AppUser
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.OrderCounts
import com.zamzamint.ims.data.SalesReportResponse
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.staff.BarItem
import com.zamzamint.ims.ui.staff.CardHeader
import com.zamzamint.ims.ui.staff.CircleButton
import com.zamzamint.ims.ui.staff.QuickAction
import com.zamzamint.ims.ui.staff.QuickActionSheet
import com.zamzamint.ims.ui.staff.canQuickSell
import com.zamzamint.ims.ui.staff.HeroTile
import com.zamzamint.ims.ui.staff.LimeHeroCard
import com.zamzamint.ims.ui.staff.ModuleTile
import com.zamzamint.ims.ui.staff.SectionHead
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffBackground
import com.zamzamint.ims.ui.staff.StaffBarChart
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffChip
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.StaffRow
import com.zamzamint.ims.ui.staff.StaffSampleMark
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.TwoToneTitle
import com.zamzamint.ims.ui.staff.staffText
import com.zamzamint.ims.platform.time.LocalTime
import com.zamzamint.ims.ui.desktop.DesktopBody
import com.zamzamint.ims.ui.desktop.SimpleGrid
import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.isWideDesktop
import com.zamzamint.ims.ui.staff.StatBento

/*
 * Staff ERP Home (docs/mobile-app/APP-VISION.md §1 & §3, ROLE-SPLIT.md), redesigned
 * 2026-12-08 to the owner's Staff look (docs/mobile-app/staff-design/STAFF-DESIGN-PLAN.md):
 * greeting, period chips, one lime sales card, order stages chart, module grid, IMS rows.
 * Every number comes from existing APIs (reports/sales, orders counts, office home);
 * a card is left out when the person has no permission for it.
 */

enum class StaffArea {
    Profile,
    Settings,
    Notifications,
    Orders,
    Courier,
    Products,
    Inventory,
    Purchasing,
    Reports,
    EmailSms,
    Resellers,
    ImsApprovals,
    ImsCenter,
    ImsInvestors,
    ImsProjects,
    ImsCompanies,
    Websites,
    Scanner,
    Quotations,

    QuickQuote,
    QuickSale,
    Quotes,
}

private data class ErpModuleTile(
    val area: StaffArea,
    val titleRes: org.jetbrains.compose.resources.StringResource,
    val icon: ImageVector,
    val tint: Tint,
    val permitted: Boolean,
)

@Composable
fun erpRoleLabel(erpRole: String?, isOwner: Boolean): String = when (erpRole) {
    "super_admin" -> stringResource(R.string.role_super_admin)
    "manager" -> stringResource(R.string.role_manager)
    "accountant" -> stringResource(R.string.role_accountant)
    "sales_staff" -> stringResource(R.string.role_sales_staff)
    "inventory_staff" -> stringResource(R.string.role_inventory_staff)
    else -> if (isOwner) stringResource(R.string.role_super_admin) else stringResource(R.string.side_office)
}

/** Whether this person may see the sales report figures (same check as the Reports tile). */
fun AppUser.canSeeSalesReport(): Boolean = hasPermission("reports.view") || hasPermission("finance.dashboard")

/** Whether this person may see order counts (same check as the Orders tile). */
fun AppUser.canSeeOrders(): Boolean = hasPermission("sales.view") || hasPermission("crm.view")

@Composable
fun StaffHomeScreen(
    session: Session,
    loadPending: suspend () -> Int?,
    loadReport: suspend (period: String) -> SalesReportResponse,
    loadOrderCounts: suspend () -> OrderCounts,
    onSignedOut: () -> Unit,
    onOpen: (StaffArea) -> Unit,
) {
    val user = session.user
    val pendingKey = remember(session.user.id, session.sample) { listOf("staffHomePending", session.user.id, session.sample) }
    var pendingCount by remember(session.token, user.hasImsAccess) {
        mutableStateOf(AppCache.peekScreen<Int>(pendingKey)?.value)
    }
    var period by rememberSaveable { mutableStateOf("today") }
    var companyIndex by rememberSaveable { mutableIntStateOf(0) }
    var reportAttempt by remember { mutableIntStateOf(0) }

    LaunchedEffect(session.token, user.hasImsAccess) {
        if (!user.hasImsAccess) return@LaunchedEffect
        val hit = AppCache.peekScreen<Int>(pendingKey)
        if (hit != null && hit.isFresh) {
            pendingCount = hit.value
            return@LaunchedEffect
        }
        runCatching { loadPending() }
            .onSuccess {
                pendingCount = it
                if (it != null) AppCache.putScreen(pendingKey, it)
            }
            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() }
    }

    val showReport = user.canSeeSalesReport()
    val showOrders = user.canSeeOrders()

    val reportKey = remember(session.user.id, session.sample, period) { listOf("staffHomeReport", session.user.id, session.sample, period) }
    val initialReport = remember(reportKey) { AppCache.peekScreen<SalesReportResponse>(reportKey) }
    val report by produceState<Result<SalesReportResponse>?>(initialReport?.let { Result.success(it.value) }, period, reportAttempt, session.token) {
        if (!showReport) return@produceState
        val hit = if (reportAttempt == 0) AppCache.peekScreen<SalesReportResponse>(reportKey) else null
        if (hit != null && hit.isFresh) {
            value = Result.success(hit.value)
            return@produceState
        }
        if (hit != null) {
            value = Result.success(hit.value)
        } else if (reportAttempt > 0 && value?.isFailure == true) {
            value = null
        }
        val fresh = runCatching { loadReport(period) }
        if (fresh.isSuccess) {
            AppCache.putScreen(reportKey, fresh.getOrThrow())
            value = fresh
        } else {
            val isSignedOut = (fresh.exceptionOrNull() as? AppException)?.error == AppError.SignedOut
            if (value == null || value?.isFailure == true || isSignedOut) value = fresh
        }
    }
    val countsKey = remember(session.user.id, session.sample) { listOf("staffHomeCounts", session.user.id, session.sample) }
    val initialCounts = remember(countsKey) { AppCache.peekScreen<OrderCounts>(countsKey) }
    val counts by produceState<OrderCounts?>(initialCounts?.value, session.token) {
        if (!showOrders) return@produceState
        val hit = AppCache.peekScreen<OrderCounts>(countsKey)
        if (hit != null && hit.isFresh) {
            value = hit.value
            return@produceState
        }
        runCatching { loadOrderCounts() }
            .onSuccess {
                AppCache.putScreen(countsKey, it)
                value = it
            }
            .onFailure { e ->
                if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut()
            }
    }
    LaunchedEffect(report) {
        if ((report?.exceptionOrNull() as? AppException)?.error == AppError.SignedOut) onSignedOut()
    }

    val roleName = erpRoleLabel(user.erpRole, user.isOwner)
    val modules = remember(user) { buildErpModules(user) }
    val firstName = user.name.trim().substringBefore(' ').ifBlank { user.name }
    val greeting = when (LocalTime.now().hour) {
        in 4..11 -> stringResource(R.string.staff_greet_morning, firstName)
        in 12..16 -> stringResource(R.string.staff_greet_afternoon, firstName)
        else -> stringResource(R.string.staff_greet_evening, firstName)
    }
    val companies = report?.getOrNull()?.companies.orEmpty()
    val company = companies.getOrNull(companyIndex.coerceIn(0, (companies.size - 1).coerceAtLeast(0)))
    val lowStock = companies.sumOf { it.lowStockCount }

    // The lime sales card of the chosen period (phone and desktop share it).
    val salesCard: @Composable () -> Unit = {
        val r = report
        when {
            r == null -> Box(Modifier.fillMaxWidth().height(150.dp), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = Staff.Ink, strokeWidth = 2.5.dp, modifier = Modifier.size(28.dp))
            }
            r.isFailure -> StaffRow(
                Icons.Outlined.Refresh, Tint.Rose,
                title = errorText(r.exceptionOrNull()!!),
                note = stringResource(R.string.retry),
                onClick = { reportAttempt++ },
            )
            company != null -> LimeHeroCard(
                icon = Icons.Outlined.BarChart,
                title = stringResource(
                    when (period) {
                        "week" -> R.string.staff_sales_week
                        "month" -> R.string.staff_sales_month
                        else -> R.string.staff_sales_today
                    },
                ),
                note = stringResource(R.string.staff_orders_n, company.periodOrders) + " · " + company.companyName,
                amount = Money.full(company.periodSales, company.currency),
                tiles = listOf(
                    HeroTile(stringResource(R.string.stat_collected), Money.short(company.collectionsToday, company.currency), Icons.Outlined.Payments),
                    HeroTile(stringResource(R.string.report_customer_due), Money.short(company.customerDue, company.currency), Icons.Outlined.Receipt),
                ),
                onOpen = { onOpen(StaffArea.Reports) },
            )
        }
    }

    // "+" at the far right of the top bar: new quotation, new sale or the quotation list (owner 2026-12-27).
    var quickOpen by remember { mutableStateOf(false) }
    val showQuick = user.canQuickSell()
    if (quickOpen) {
        QuickActionSheet(session, onDismiss = { quickOpen = false }) { action ->
            quickOpen = false
            onOpen(
                when (action) {
                    QuickAction.NewQuote -> StaffArea.QuickQuote
                    QuickAction.NewSale -> StaffArea.QuickSale
                    QuickAction.Quotes -> StaffArea.Quotes
                },
            )
        }
    }

    StaffBackground {
        if (isDesktop()) {
            StaffHomeDesktop(
                session = session,
                greeting = greeting,
                roleName = roleName,
                showReport = showReport,
                period = period,
                onPeriod = { period = it },
                companies = companies.map { it.companyName },
                companyIndex = companyIndex,
                onCompany = { companyIndex = it },
                salesCard = salesCard,
                kpis = buildList {
                    val c = counts
                    if (showOrders && c != null) {
                        add(DeskKpi(stringResource(R.string.stat_confirmed), c.confirmed.toString(), Icons.Outlined.ShoppingCart, Tint.Lime, StaffArea.Orders))
                        add(DeskKpi(stringResource(R.string.staff_stage_processing), c.processing.toString(), Icons.Outlined.Inventory2, Tint.Amber, StaffArea.Orders))
                        add(DeskKpi(stringResource(R.string.stat_shipping), c.shipping.toString(), Icons.Outlined.LocalShipping, Tint.Sky, StaffArea.Courier))
                    }
                    if (showReport && company != null) {
                        add(DeskKpi(stringResource(R.string.stat_low_stock), lowStock.toString(), Icons.Outlined.Warehouse, if (lowStock > 0) Tint.Rose else Tint.Mint, StaffArea.Inventory))
                    }
                },
                modules = modules.map { m ->
                    DeskModule(
                        m.area, stringResource(m.titleRes), m.icon, m.tint,
                        badge = when (m.area) {
                            StaffArea.Orders -> counts?.confirmed
                            StaffArea.Inventory -> lowStock.takeIf { it > 0 }
                            else -> null
                        },
                    )
                },
                counts = counts?.takeIf { showOrders && it.all > 0 },
                pendingCount = pendingCount,
                onQuick = if (showQuick) ({ quickOpen = true }) else null,
                onOpen = onOpen,
            )
            return@StaffBackground
        }
        Column(
            Modifier
                .fillMaxSize()
                .safeDrawingPadding()
                .verticalScroll(rememberScrollState())
                .padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            // ---- top bar: brand dots, sample mark, bell, avatar
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(26.dp).clip(CircleShape).background(Staff.Faint.copy(alpha = 0.7f)))
                Box(Modifier.offset(x = (-10).dp).size(26.dp).clip(CircleShape).background(Staff.LimeStrong))
                Spacer(Modifier.weight(1f))
                if (session.sample) {
                    StaffSampleMark(stringResource(R.string.sample_badge))
                    Spacer(Modifier.width(8.dp))
                }
                CircleButton(Icons.Outlined.Notifications, stringResource(R.string.nav_notifications), { onOpen(StaffArea.Notifications) })
                Spacer(Modifier.width(8.dp))
                Box(
                    Modifier.size(46.dp).clip(CircleShape).background(Staff.LimeStrong).pressable { onOpen(StaffArea.Profile) },
                    contentAlignment = Alignment.Center,
                ) {
                    Text(initials(user.name), style = staffText(15.sp, FontWeight.Bold))
                }
                if (showQuick) {
                    Spacer(Modifier.width(8.dp))
                    QuickPlusButton { quickOpen = true }
                }
            }

            // ---- greeting
            Column(Modifier.padding(top = 6.dp, start = 2.dp)) {
                Text(greeting, style = staffText(14.sp, FontWeight.Normal, Staff.Muted))
                Spacer(Modifier.height(4.dp))
                TwoToneTitle(stringResource(R.string.staff_title_a), stringResource(R.string.staff_title_b))
                Spacer(Modifier.height(10.dp))
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    StaffPill(roleName, Tint.Lime, height = 28.dp)
                    when {
                        user.companies.size == 1 -> StaffPill(user.companies.first().name, white = true, height = 28.dp)
                        user.companies.size > 1 -> StaffPill(stringResource(R.string.staff_companies_n, user.companies.size), white = true, height = 28.dp)
                    }
                }
            }

            // ---- period chips (only when there is a report to filter)
            if (showReport) {
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    StaffChip(stringResource(R.string.report_today), period == "today") { period = "today" }
                    StaffChip(stringResource(R.string.report_week), period == "week") { period = "week" }
                    StaffChip(stringResource(R.string.report_month), period == "month") { period = "month" }
                }
                if (companies.size > 1) {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        companies.forEachIndexed { i, c -> StaffChip(c.companyName, i == companyIndex) { companyIndex = i } }
                    }
                }

                // ---- the one lime card: sales of the chosen period
                salesCard()
            }

            // ---- modules
            if (modules.isNotEmpty()) {
                SectionHead(stringResource(R.string.staff_modules), stringResource(R.string.staff_modules_n, modules.size))
                modules.chunked(3).forEach { row ->
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        row.forEach { m ->
                            val badge = when (m.area) {
                                StaffArea.Orders -> counts?.confirmed
                                StaffArea.Inventory -> lowStock.takeIf { it > 0 }
                                else -> null
                            }
                            ModuleTile(
                                title = stringResource(m.titleRes),
                                icon = m.icon,
                                tint = m.tint,
                                badge = badge,
                                badgeRed = m.area == StaffArea.Inventory,
                                featured = m.area == modules.first().area,
                                onClick = { onOpen(m.area) },
                                modifier = Modifier.weight(1f),
                            )
                        }
                        repeat(3 - row.size) { Spacer(Modifier.weight(1f)) }
                    }
                }
            }

            // ---- document scanner (owner 2026-12-13): scan paper into a PDF, share or save it
            StaffRow(
                Icons.Outlined.DocumentScanner, Tint.Lime,
                title = stringResource(R.string.scanner_title),
                note = stringResource(R.string.scanner_home_note),
                onClick = { onOpen(StaffArea.Scanner) },
            )

            // ---- order stages chart
            val c = counts
            if (showOrders && c != null && c.all > 0) {
                StaffCard(onClick = { onOpen(StaffArea.Orders) }) {
                    CardHeader(Icons.Outlined.Insights, stringResource(R.string.staff_pipeline), stringResource(R.string.staff_pipeline_note), onOpen = { onOpen(StaffArea.Orders) })
                    Spacer(Modifier.height(14.dp))
                    StaffBarChart(
                        listOf(
                            BarItem(stringResource(R.string.stat_confirmed), c.confirmed.toFloat(), c.confirmed.toString()),
                            BarItem(stringResource(R.string.staff_stage_processing), c.processing.toFloat(), c.processing.toString()),
                            BarItem(stringResource(R.string.stat_shipping), c.shipping.toFloat(), c.shipping.toString()),
                            BarItem(stringResource(R.string.stat_completed), c.completed.toFloat(), c.completed.toString()),
                        ),
                        limeIndex = 3,
                    )
                }
            }

            // ---- investment office
            if (user.hasImsAccess) {
                SectionHead(stringResource(R.string.staff_section_ims))
                StaffRow(
                    Icons.Outlined.TaskAlt, Tint.Lime,
                    title = stringResource(R.string.office_work_title),
                    note = stringResource(R.string.staff_ims_approvals_note),
                    onClick = { onOpen(StaffArea.ImsApprovals) },
                ) {
                    pendingCount?.takeIf { it > 0 }?.let { StaffPill(stringResource(R.string.pending_count, it), Tint.Amber) }
                }
                StaffRow(Icons.Outlined.AccountBalanceWallet, Tint.Mint, stringResource(R.string.investment_center_title), stringResource(R.string.investment_center_subtitle), onClick = { onOpen(StaffArea.ImsCenter) })
                StaffRow(Icons.Outlined.Groups, Tint.Sky, stringResource(R.string.investors_title), onClick = { onOpen(StaffArea.ImsInvestors) })
                StaffRow(Icons.Outlined.WorkOutline, Tint.Lavender, stringResource(R.string.projects_title), onClick = { onOpen(StaffArea.ImsProjects) })
                StaffRow(Icons.Outlined.Business, Tint.Peach, stringResource(R.string.all_companies_title), onClick = { onOpen(StaffArea.ImsCompanies) })
            }
        }
    }
}

// ================================================================ desktop (DESKTOP-WEB-PLAN.md)

private data class DeskKpi(val label: String, val value: String, val icon: ImageVector, val tint: Tint, val area: StaffArea)

private data class DeskModule(val area: StaffArea, val title: String, val icon: ImageVector, val tint: Tint, val badge: Int?)

/**
 * Staff Home on a desktop window: greeting with the period chips beside it; one Bento row
 * with the lime sales card and the KPI tiles; then the module grid (4 columns) with a side
 * column holding the order stages, the scanner and the investment office.
 */
@Composable
private fun StaffHomeDesktop(
    session: Session,
    greeting: String,
    roleName: String,
    showReport: Boolean,
    period: String,
    onPeriod: (String) -> Unit,
    companies: List<String>,
    companyIndex: Int,
    onCompany: (Int) -> Unit,
    salesCard: @Composable () -> Unit,
    kpis: List<DeskKpi>,
    modules: List<DeskModule>,
    counts: OrderCounts?,
    pendingCount: Int?,
    onQuick: (() -> Unit)?,
    onOpen: (StaffArea) -> Unit,
) {
    val user = session.user
    val wide = isWideDesktop()
    DesktopBody(modifier = Modifier.safeDrawingPadding()) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            // ---- greeting + role on the left; sample mark, bell and avatar on the right
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f).padding(start = 2.dp)) {
                    Text(greeting, style = staffText(14.sp, FontWeight.Normal, Staff.Muted))
                    Spacer(Modifier.height(4.dp))
                    TwoToneTitle(stringResource(R.string.staff_title_a), stringResource(R.string.staff_title_b))
                    Spacer(Modifier.height(10.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        StaffPill(roleName, Tint.Lime, height = 28.dp)
                        when {
                            user.companies.size == 1 -> StaffPill(user.companies.first().name, white = true, height = 28.dp)
                            user.companies.size > 1 -> StaffPill(stringResource(R.string.staff_companies_n, user.companies.size), white = true, height = 28.dp)
                        }
                    }
                }
                if (session.sample) {
                    StaffSampleMark(stringResource(R.string.sample_badge))
                    Spacer(Modifier.width(8.dp))
                }
                Box(Modifier.handCursor()) {
                    CircleButton(Icons.Outlined.Notifications, stringResource(R.string.nav_notifications), { onOpen(StaffArea.Notifications) })
                }
                Spacer(Modifier.width(8.dp))
                Box(
                    Modifier.size(46.dp).clip(CircleShape).background(Staff.LimeStrong).handCursor().pressable { onOpen(StaffArea.Profile) },
                    contentAlignment = Alignment.Center,
                ) {
                    Text(initials(user.name), style = staffText(15.sp, FontWeight.Bold))
                }
                if (onQuick != null) {
                    Spacer(Modifier.width(8.dp))
                    Box(Modifier.handCursor()) { QuickPlusButton(onQuick) }
                }
            }

            // ---- period and company chips in one line
            if (showReport) {
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                    Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.report_today), period == "today") { onPeriod("today") } }
                    Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.report_week), period == "week") { onPeriod("week") } }
                    Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.report_month), period == "month") { onPeriod("month") } }
                    if (companies.size > 1) {
                        Spacer(Modifier.width(8.dp))
                        Box(Modifier.width(1.dp).height(24.dp).background(Staff.Line))
                        Spacer(Modifier.width(8.dp))
                        companies.forEachIndexed { i, name -> Box(Modifier.handCursor()) { StaffChip(name, i == companyIndex) { onCompany(i) } } }
                    }
                }
            }

            // ---- Bento row: lime sales card + KPI tiles
            if (showReport || kpis.isNotEmpty()) {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(14.dp), verticalAlignment = Alignment.Top) {
                    if (showReport) Box(Modifier.weight(if (wide) 1.15f else 1f).handCursor()) { salesCard() }
                    if (kpis.isNotEmpty()) {
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                            kpis.chunked(2).forEach { pair ->
                                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                                    pair.forEach { k ->
                                        StatBento(
                                            k.label, k.value, k.icon, lime = false,
                                            modifier = Modifier.weight(1f).handCursor(),
                                            pill = stringResource(R.string.staff_open_list), pillTint = k.tint,
                                        ) { onOpen(k.area) }
                                    }
                                    if (pair.size == 1) Spacer(Modifier.weight(1f))
                                }
                            }
                        }
                    }
                }
            }

            // ---- modules (4 columns) + side column
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Top) {
                Column(Modifier.weight(if (wide) 1.6f else 1f), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    if (modules.isNotEmpty()) {
                        SectionHead(stringResource(R.string.staff_modules), stringResource(R.string.staff_modules_n, modules.size))
                        val cols = if (wide) 4 else 3
                        SimpleGrid(modules, cols, gap = 10.dp) { m ->
                            ModuleTile(
                                title = m.title, icon = m.icon, tint = m.tint, badge = m.badge,
                                badgeRed = m.area == StaffArea.Inventory,
                                featured = m.area == modules.first().area,
                                onClick = { onOpen(m.area) },
                                modifier = Modifier.handCursor(),
                            )
                        }
                    }
                    if (!wide) StaffHomeSide(user, counts, pendingCount, onOpen)
                }
                if (wide) {
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        StaffHomeSide(user, counts, pendingCount, onOpen)
                    }
                }
            }
        }
    }
}

/** The side column of the desktop Staff Home: order stages, scanner, investment office. */
@Composable
private fun StaffHomeSide(user: AppUser, counts: OrderCounts?, pendingCount: Int?, onOpen: (StaffArea) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        if (counts != null) {
            Box(Modifier.handCursor()) {
                StaffCard(onClick = { onOpen(StaffArea.Orders) }) {
                    CardHeader(Icons.Outlined.Insights, stringResource(R.string.staff_pipeline), stringResource(R.string.staff_pipeline_note), onOpen = { onOpen(StaffArea.Orders) })
                    Spacer(Modifier.height(14.dp))
                    StaffBarChart(
                        listOf(
                            BarItem(stringResource(R.string.stat_confirmed), counts.confirmed.toFloat(), counts.confirmed.toString()),
                            BarItem(stringResource(R.string.staff_stage_processing), counts.processing.toFloat(), counts.processing.toString()),
                            BarItem(stringResource(R.string.stat_shipping), counts.shipping.toFloat(), counts.shipping.toString()),
                            BarItem(stringResource(R.string.stat_completed), counts.completed.toFloat(), counts.completed.toString()),
                        ),
                        limeIndex = 3,
                    )
                }
            }
        }
        Box(Modifier.handCursor()) {
            StaffRow(
                Icons.Outlined.DocumentScanner, Tint.Lime,
                title = stringResource(R.string.scanner_title),
                note = stringResource(R.string.scanner_home_note),
                onClick = { onOpen(StaffArea.Scanner) },
            )
        }
        if (user.hasImsAccess) {
            SectionHead(stringResource(R.string.staff_section_ims))
            Box(Modifier.handCursor()) {
                StaffRow(
                    Icons.Outlined.TaskAlt, Tint.Lime,
                    title = stringResource(R.string.office_work_title),
                    note = stringResource(R.string.staff_ims_approvals_note),
                    onClick = { onOpen(StaffArea.ImsApprovals) },
                ) {
                    pendingCount?.takeIf { it > 0 }?.let { StaffPill(stringResource(R.string.pending_count, it), Tint.Amber) }
                }
            }
            Box(Modifier.handCursor()) { StaffRow(Icons.Outlined.AccountBalanceWallet, Tint.Mint, stringResource(R.string.investment_center_title), stringResource(R.string.investment_center_subtitle), onClick = { onOpen(StaffArea.ImsCenter) }) }
            Box(Modifier.handCursor()) { StaffRow(Icons.Outlined.Groups, Tint.Sky, stringResource(R.string.investors_title), onClick = { onOpen(StaffArea.ImsInvestors) }) }
            Box(Modifier.handCursor()) { StaffRow(Icons.Outlined.WorkOutline, Tint.Lavender, stringResource(R.string.projects_title), onClick = { onOpen(StaffArea.ImsProjects) }) }
            Box(Modifier.handCursor()) { StaffRow(Icons.Outlined.Business, Tint.Peach, stringResource(R.string.all_companies_title), onClick = { onOpen(StaffArea.ImsCompanies) }) }
        }
    }
}

private fun initials(name: String): String =
    name.trim().split(Regex("\\s+")).filter { it.isNotEmpty() }.take(2).joinToString("") { it.first().uppercase() }.ifBlank { "?" }

private fun buildErpModules(user: AppUser): List<ErpModuleTile> = listOf(
    // Noor Solar quotations (owner 2026-12-26): first, so a quotation-only role finds it at once.
    ErpModuleTile(StaffArea.Quotations, R.string.quote_tile, Icons.Outlined.Description, Tint.Lime, user.canOpenQuotations),
    ErpModuleTile(StaffArea.Orders, R.string.erp_orders_sales, Icons.Outlined.ShoppingCart, Tint.Lime, user.canSeeOrders()),
    ErpModuleTile(StaffArea.Courier, R.string.erp_courier, Icons.Outlined.LocalShipping, Tint.Sky, user.hasPermission("sales.view")),
    ErpModuleTile(StaffArea.Products, R.string.erp_products, Icons.Outlined.Inventory2, Tint.Mint, user.hasPermission("inventory.view")),
    ErpModuleTile(StaffArea.Inventory, R.string.erp_inventory, Icons.Outlined.Warehouse, Tint.Peach, user.hasPermission("inventory.view")),
    ErpModuleTile(StaffArea.Purchasing, R.string.erp_purchasing, Icons.AutoMirrored.Outlined.Assignment, Tint.Lavender, user.hasPermission("purchasing.view")),
    ErpModuleTile(StaffArea.Reports, R.string.erp_reports, Icons.Outlined.BarChart, Tint.Amber, user.canSeeSalesReport()),
    ErpModuleTile(StaffArea.EmailSms, R.string.erp_email_sms, Icons.Outlined.Mail, Tint.Rose, user.hasPermission("crm.view") || user.hasPermission("marketing.view")),
    ErpModuleTile(StaffArea.Resellers, R.string.erp_resellers, Icons.Outlined.Storefront, Tint.Plain, user.hasPermission("sales.view")),
    // Website-admin move step 4: the website work (leads, forms, stock desk, content, sheets), by the web's permissions.
    ErpModuleTile(StaffArea.Websites, R.string.tile_website, Icons.Outlined.Language, Tint.Sky, com.zamzamint.ims.ui.pages.WebTool.forUser(user).isNotEmpty()),
).filter { it.permitted }

/** The black "+" circle at the far right of the Staff home top bar. */
@Composable
private fun QuickPlusButton(onClick: () -> Unit) {
    Box(
        Modifier.size(46.dp).clip(CircleShape).background(Staff.Ink).pressable(onClick),
        contentAlignment = Alignment.Center,
    ) {
        androidx.compose.material3.Icon(
            androidx.compose.material.icons.Icons.Outlined.Add,
            stringResource(R.string.qs_plus),
            tint = androidx.compose.ui.graphics.Color.White,
            modifier = Modifier.size(24.dp),
        )
    }
}
