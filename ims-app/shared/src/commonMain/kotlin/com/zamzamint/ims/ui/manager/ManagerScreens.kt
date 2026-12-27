package com.zamzamint.ims.ui.manager

import com.zamzamint.ims.ui.desktop.*
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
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
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.automirrored.outlined.MenuBook
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Apartment
import androidx.compose.material.icons.outlined.BarChart
import androidx.compose.material.icons.outlined.Business
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.PostAdd
import androidx.compose.material.icons.outlined.Public
import androidx.compose.material.icons.outlined.QrCode2
import androidx.compose.material.icons.outlined.Scale
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.UploadFile
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppUser
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TradeHome
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.staff.ArrowButton
import com.zamzamint.ims.ui.staff.CardHeader
import com.zamzamint.ims.ui.staff.LimeHeroCard
import com.zamzamint.ims.ui.staff.ModuleTile
import com.zamzamint.ims.ui.staff.SectionHead
import com.zamzamint.ims.ui.staff.Staff
import com.zamzamint.ims.ui.staff.StaffBackground
import com.zamzamint.ims.ui.staff.StaffCard
import com.zamzamint.ims.ui.staff.StaffChip
import com.zamzamint.ims.ui.staff.StaffLanguageCard
import com.zamzamint.ims.ui.staff.StaffPill
import com.zamzamint.ims.ui.staff.StaffRow
import com.zamzamint.ims.ui.staff.StaffSampleMark
import com.zamzamint.ims.ui.staff.StatBento
import com.zamzamint.ims.ui.staff.Tint
import com.zamzamint.ims.ui.staff.TintIcon
import com.zamzamint.ims.ui.staff.TwoToneTitle
import com.zamzamint.ims.ui.staff.staffText
import com.zamzamint.ims.platform.BigDecimal
import com.zamzamint.ims.platform.DecimalZero
import com.zamzamint.ims.platform.toBigDecimalOrNull

/*
 * The Manager portal (owner 2026-12-11, docs/mobile-app/MANAGER-PORTAL-PLAN.md): the web
 * Trade Portal (/trade) in the app, for a Trade-only role, drawn with the Staff pieces
 * (ui/staff/) on a white page. Every figure comes from office/trade/... as the server sends
 * it; the app adds nothing up.
 */

/** Every page of the Manager portal (the web's TradeNavigation::layout()), plus the Home jobs. */
enum class ManagerDest {
    Home, Sales, Stock, Dues, Menu,
    // Home's quick buttons (Home::quickActions()).
    NewChallan, ReceiveMoney, GoodsIn, NewItem,
    // Menu sheet: Accounts and reports.
    Reports, CashBook, BalanceSheet, MoneyAccounts,
    // Menu sheet: Import and goods.
    Imports, LcFiles, Serials,
    // Menu sheet: Setup.
    OldData, BusinessProfile,
    Profile,
}

/**
 * Which Manager pages exist in this build (plan §6). A bottom-bar tab, a Menu tile and a
 * card's "see all" appear only for these; each later phase adds its pages here.
 * M1: Home and Menu. M2: Sales (+ New challan), Stock (+ New item), Dues (+ Receive money).
 * M3: Imports (+ Goods in), LC files (with Landed cost), Serial numbers.
 * M4: Cash and bank accounts, Cash book, Balance sheet, Reports.
 * M5: Bring in old data, Business profile — every Menu tile of plan §3 is live.
 */
object ManagerPages {
    val built: Set<ManagerDest> = setOf(
        ManagerDest.Home, ManagerDest.Menu, ManagerDest.Profile,
        ManagerDest.Sales, ManagerDest.NewChallan, ManagerDest.Stock, ManagerDest.NewItem, ManagerDest.Dues, ManagerDest.ReceiveMoney,
        ManagerDest.Imports, ManagerDest.GoodsIn, ManagerDest.LcFiles, ManagerDest.Serials,
        ManagerDest.MoneyAccounts, ManagerDest.CashBook, ManagerDest.BalanceSheet, ManagerDest.Reports,
        ManagerDest.OldData, ManagerDest.BusinessProfile,
    )

    fun isBuilt(dest: ManagerDest): Boolean = dest in built

    /** The page's permission, the same check as the web page's canAccess(). */
    fun permitted(user: AppUser, dest: ManagerDest): Boolean = when (dest) {
        ManagerDest.Home, ManagerDest.Menu, ManagerDest.Profile -> user.hasPermission("trade.access")
        ManagerDest.Sales, ManagerDest.NewChallan -> user.hasPermission("trade.sales")
        ManagerDest.Stock, ManagerDest.NewItem -> user.hasPermission("trade.stock")
        ManagerDest.Dues, ManagerDest.ReceiveMoney -> user.hasPermission("trade.dues")
        ManagerDest.Reports -> user.hasPermission("trade.reports")
        ManagerDest.CashBook, ManagerDest.BalanceSheet -> user.hasPermission("trade.cashbook")
        ManagerDest.MoneyAccounts -> user.hasPermission("trade.money_accounts")
        ManagerDest.Imports, ManagerDest.GoodsIn -> user.hasPermission("trade.purchases")
        ManagerDest.LcFiles -> user.hasPermission("trade.lc")
        // MachineSerialResource::canAccess(): LC files or sales.
        ManagerDest.Serials -> user.hasPermission("trade.lc") || user.hasPermission("trade.sales")
        ManagerDest.OldData -> user.hasPermission("trade.import")
        ManagerDest.BusinessProfile -> user.hasPermission("trade.profile.manage")
    }

    /** Built and permitted: the page may be opened from a tab, tile or card. */
    fun canOpen(user: AppUser, dest: ManagerDest): Boolean = isBuilt(dest) && permitted(user, dest)
}

/** A page's name, in the web Trade Portal's words. */
@Composable
fun managerTitle(dest: ManagerDest): String = stringResource(
    when (dest) {
        ManagerDest.Home -> R.string.nav_home
        ManagerDest.Sales -> R.string.mgr_nav_sales
        ManagerDest.Stock -> R.string.mgr_nav_stock
        ManagerDest.Dues -> R.string.mgr_nav_dues
        ManagerDest.Menu -> R.string.mgr_nav_menu
        ManagerDest.NewChallan -> R.string.mgr_new_challan
        ManagerDest.ReceiveMoney -> R.string.mgr_receive_money
        ManagerDest.GoodsIn -> R.string.mgr_goods_in
        ManagerDest.NewItem -> R.string.mgr_new_item
        ManagerDest.Reports -> R.string.mgr_reports
        ManagerDest.CashBook -> R.string.mgr_cash_book
        ManagerDest.BalanceSheet -> R.string.mgr_balance_sheet
        ManagerDest.MoneyAccounts -> R.string.mgr_money_accounts
        ManagerDest.Imports -> R.string.mgr_imports
        ManagerDest.LcFiles -> R.string.mgr_lc_files
        ManagerDest.Serials -> R.string.mgr_serials
        ManagerDest.OldData -> R.string.mgr_old_data
        ManagerDest.BusinessProfile -> R.string.mgr_business_profile
        ManagerDest.Profile -> R.string.profile
    },
)

private fun quickDest(key: String): ManagerDest? = when (key) {
    "new_challan" -> ManagerDest.NewChallan
    "receive_money" -> ManagerDest.ReceiveMoney
    "goods_in" -> ManagerDest.GoodsIn
    "new_item" -> ManagerDest.NewItem
    else -> null
}

private fun quickLook(dest: ManagerDest): Pair<ImageVector, Tint> = when (dest) {
    ManagerDest.NewChallan -> Icons.Outlined.PostAdd to Tint.Lime
    ManagerDest.ReceiveMoney -> Icons.Outlined.Payments to Tint.Mint
    ManagerDest.GoodsIn -> Icons.Outlined.LocalShipping to Tint.Sky
    else -> Icons.Outlined.Inventory2 to Tint.Peach
}

/** "4.00" → "4": a stock count as the server sends it, without the trailing zeros. */
private fun plain(amount: String): String =
    amount.toBigDecimalOrNull()?.stripTrailingZeros()?.let { if (it.signum() == 0) DecimalZero else it }?.toPlainString() ?: amount

private fun initials(name: String): String =
    name.trim().split(Regex("\\s+")).filter { it.isNotEmpty() }.take(2).joinToString("") { it.first().uppercase() }.ifBlank { "?" }

// ================================================================ Home

/**
 * Manager Home = the web Trade Home (app/Filament/Trade/Pages/Home.php): greeting, today's
 * sales on the one lime card, "At a glance" (dues, cash and bank, low stock, LC files), the
 * quick jobs, then who owes money, what is running low and the open LC files. A card the
 * server could not build says so on its own; company tabs when there is more than one.
 */
@Composable
fun ManagerHomeScreen(
    session: Session,
    load: suspend (companyId: Long?) -> TradeHome,
    onSignedOut: () -> Unit,
    onOpen: (ManagerDest) -> Unit,
) {
    // The company tab is shared with the Sales, Stock and Dues pages (ManagerCompany).
    val companyId = ManagerCompany.selected
    StaffBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            ManagerCentered {
                Column(Modifier.fillMaxSize()) {
                    ManagerTopBar(session) { onOpen(ManagerDest.Profile) }
                    Loadable(load = { load(companyId) }, onSignedOut = onSignedOut, reloadKey = companyId ?: 0L) { home ->
                        ManagerHomeBody(session, home, onCompany = { ManagerCompany.selected = it }, onOpen = onOpen)
                    }
                }
            }
        }
    }
}

@Composable
private fun ManagerTopBar(session: Session, onProfile: () -> Unit) {
    Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(26.dp).clip(CircleShape).background(Staff.Faint.copy(alpha = 0.7f)))
        Box(Modifier.offset(x = (-10).dp).size(26.dp).clip(CircleShape).background(Staff.LimeStrong))
        Spacer(Modifier.weight(1f))
        if (session.sample) {
            StaffSampleMark(stringResource(R.string.sample_badge))
            Spacer(Modifier.width(8.dp))
        }
        Box(
            Modifier.size(46.dp).clip(CircleShape).background(Staff.LimeStrong).pressable(onProfile),
            contentAlignment = Alignment.Center,
        ) { Text(initials(session.user.name), style = staffText(15.sp, FontWeight.Bold)) }
    }
}

@Composable
private fun ManagerHomeBody(session: Session, home: TradeHome, onCompany: (Long) -> Unit, onOpen: (ManagerDest) -> Unit) {
    val user = session.user
    val cur = home.currency
    fun link(dest: ManagerDest): (() -> Unit)? = if (ManagerPages.canOpen(user, dest)) { { onOpen(dest) } } else null
    if (isDesktop()) {
        ManagerHomeDesktop(home, onCompany, onOpen, ::link)
        return
    }

    Column(
        Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .padding(start = 16.dp, end = 16.dp, top = 6.dp, bottom = 16.dp + LocalBarSpace.current),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        // ---- greeting (the server's words, as the web: Good morning / afternoon / evening)
        Column(Modifier.padding(top = 6.dp, start = 2.dp)) {
            Text("${home.greeting}, ${home.name}", style = staffText(14.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
            Spacer(Modifier.height(4.dp))
            TwoToneTitle(stringResource(R.string.mgr_title_a), stringResource(R.string.mgr_title_b))
            Spacer(Modifier.height(10.dp))
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                StaffPill(stringResource(R.string.mgr_role), Tint.Lime, height = 28.dp)
                StaffPill(home.companyName, white = true, height = 28.dp)
            }
        }

        // ---- company tabs (only with more than one Trade Portal company)
        if (home.companies.size > 1) {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                home.companies.forEach { c -> StaffChip(c.name, c.id == home.companyId) { if (c.id != home.companyId) onCompany(c.id) } }
            }
        }

        // ---- today's sales: the page's one lime card
        val sales = home.sales
        LimeHeroCard(
            icon = Icons.Outlined.BarChart,
            title = stringResource(R.string.mgr_today_sales),
            note = when {
                sales == null -> stringResource(R.string.mgr_card_failed)
                sales.count == 0 -> stringResource(R.string.mgr_no_sale_today)
                else -> stringResource(R.string.mgr_sales_today_n, sales.count.toString())
            },
            amount = sales?.let { Money.full(it.total, cur) } ?: "—",
            tiles = emptyList(),
            onOpen = link(ManagerDest.Sales),
        )

        // ---- at a glance
        SectionHead(stringResource(R.string.mgr_at_a_glance))
        val dues = home.dues
        val low = home.lowStock
        val lcs = home.openLcs
        val glance = homeGlance(home, cur, ::link)
        glance.chunked(2).forEach { pair ->
            Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                pair.forEach { g -> GlanceCard(g, Modifier.weight(1f).fillMaxHeight()) }
                if (pair.size == 1) Spacer(Modifier.weight(1f))
            }
        }

        // ---- quick jobs (Home::quickActions(): each only with its page's permission)
        val quick = home.quick.mapNotNull(::quickDest)
        if (quick.isNotEmpty()) {
            SectionHead(stringResource(R.string.mgr_quick_jobs))
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                quick.forEachIndexed { i, dest ->
                    val (icon, tint) = quickLook(dest)
                    ModuleTile(
                        title = managerTitle(dest),
                        icon = icon,
                        tint = tint,
                        badge = null,
                        featured = i == 0,
                        onClick = { onOpen(dest) },
                        modifier = Modifier.weight(1f),
                    )
                }
                repeat(4 - quick.size) { Spacer(Modifier.weight(1f)) }
            }
        }

        // ---- who owes money
        if (dues != null && dues.count > 0) {
            ListCard(Icons.Outlined.Schedule, stringResource(R.string.mgr_dues), link(ManagerDest.Dues)) {
                dues.customers.forEach { row -> ListLine(row.name, null, Money.full(row.due, cur), Tint.Amber) }
            }
        }

        // ---- what is running low
        if (low != null && low.count > 0) {
            ListCard(Icons.Outlined.WarningAmber, stringResource(R.string.mgr_low_stock), link(ManagerDest.Stock)) {
                low.products.forEach { row -> ListLine(row.name, null, stringResource(R.string.mgr_stock_left, plain(row.stock)), Tint.Rose) }
            }
        }

        // ---- LC files still open
        if (lcs != null && lcs.count > 0) {
            ListCard(Icons.Outlined.Public, stringResource(R.string.mgr_lc_files), link(ManagerDest.LcFiles) ?: link(ManagerDest.Imports)) {
                lcs.files.forEach { row -> ListLine(stringResource(R.string.mgr_lc_number, row.lc), row.supplier, row.stage, Tint.Sky) }
            }
        }
    }
}


/**
 * Manager Home on a desktop: the greeting, then today's sales (the lime card) beside the quick
 * jobs, "At a glance" as one Bento row, and the three lists (dues, low stock, LC files) side by side.
 * The same cards and figures as the phone layout, only arranged for the width.
 */
@Composable
private fun ManagerHomeDesktop(home: TradeHome, onCompany: (Long) -> Unit, onOpen: (ManagerDest) -> Unit, link: (ManagerDest) -> (() -> Unit)?) {
    val cur = home.currency
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 6.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        Row(Modifier.fillMaxWidth().padding(top = 6.dp, start = 2.dp), verticalAlignment = Alignment.Bottom) {
            Column(Modifier.weight(1f)) {
                Text("${home.greeting}, ${home.name}", style = staffText(14.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
                Spacer(Modifier.height(4.dp))
                TwoToneTitle(stringResource(R.string.mgr_title_a), stringResource(R.string.mgr_title_b))
            }
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                StaffPill(stringResource(R.string.mgr_role), Tint.Lime, height = 28.dp)
                StaffPill(home.companyName, white = true, height = 28.dp)
            }
        }
        if (home.companies.size > 1) {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                home.companies.forEach { c -> StaffChip(c.name, c.id == home.companyId) { if (c.id != home.companyId) onCompany(c.id) } }
            }
        }

        // ---- today's sales (the one lime card) beside the quick jobs
        val sales = home.sales
        val quick = home.quick.mapNotNull(::quickDest)
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Top) {
            Box(Modifier.weight(1f)) {
                LimeHeroCard(
                    icon = Icons.Outlined.BarChart,
                    title = stringResource(R.string.mgr_today_sales),
                    note = when {
                        sales == null -> stringResource(R.string.mgr_card_failed)
                        sales.count == 0 -> stringResource(R.string.mgr_no_sale_today)
                        else -> stringResource(R.string.mgr_sales_today_n, sales.count.toString())
                    },
                    amount = sales?.let { Money.full(it.total, cur) } ?: "—",
                    tiles = emptyList(),
                    onOpen = link(ManagerDest.Sales),
                )
            }
            if (quick.isNotEmpty()) {
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    SectionHead(stringResource(R.string.mgr_quick_jobs))
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        quick.forEachIndexed { i, dest ->
                            val (icon, tint) = quickLook(dest)
                            ModuleTile(
                                title = managerTitle(dest), icon = icon, tint = tint, badge = null, featured = i == 0,
                                onClick = { onOpen(dest) }, modifier = Modifier.weight(1f).handCursor(),
                            )
                        }
                        repeat(4 - quick.size) { Spacer(Modifier.weight(1f)) }
                    }
                }
            }
        }

        // ---- at a glance: one Bento row
        SectionHead(stringResource(R.string.mgr_at_a_glance))
        val glance = homeGlance(home, cur, link)
        MgrBentoRow(glance.size) { i, m ->
            val g = glance[i]
            GlanceCard(g, m.then(if (g.onClick != null) Modifier.handCursor() else Modifier))
        }

        // ---- the lists, side by side
        val dues = home.dues
        val low = home.lowStock
        val lcs = home.openLcs
        val cards = buildList<@Composable () -> Unit> {
            if (dues != null && dues.count > 0) add {
                ListCard(Icons.Outlined.Schedule, stringResource(R.string.mgr_dues), link(ManagerDest.Dues)) {
                    dues.customers.forEach { row -> ListLine(row.name, null, Money.full(row.due, cur), Tint.Amber) }
                }
            }
            if (low != null && low.count > 0) add {
                ListCard(Icons.Outlined.WarningAmber, stringResource(R.string.mgr_low_stock), link(ManagerDest.Stock)) {
                    low.products.forEach { row -> ListLine(row.name, null, stringResource(R.string.mgr_stock_left, plain(row.stock)), Tint.Rose) }
                }
            }
            if (lcs != null && lcs.count > 0) add {
                ListCard(Icons.Outlined.Public, stringResource(R.string.mgr_lc_files), link(ManagerDest.LcFiles) ?: link(ManagerDest.Imports)) {
                    lcs.files.forEach { row -> ListLine(stringResource(R.string.mgr_lc_number, row.lc), row.supplier, row.stage, Tint.Sky) }
                }
            }
        }
        if (cards.isNotEmpty()) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Top) {
                cards.forEach { card -> Box(Modifier.weight(1f)) { card() } }
                repeat((desktopColumns(minCell = 300.dp, max = 3) - cards.size).coerceAtLeast(0)) { Spacer(Modifier.weight(1f)) }
            }
        }
    }
}

/** The "At a glance" boxes of Manager Home, in the web's order (shared by the phone and desktop layouts). */
@Composable
private fun homeGlance(home: TradeHome, cur: String, link: (ManagerDest) -> (() -> Unit)?): List<Glance> {
    val dues = home.dues
    val money = home.money
    val low = home.lowStock
    val lcs = home.openLcs
    return listOfNotNull(
        Glance(
            stringResource(R.string.mgr_dues), Icons.Outlined.Schedule, Tint.Amber,
            value = dues?.let { Money.full(it.total, cur) },
            note = when {
                dues == null -> stringResource(R.string.mgr_card_failed)
                dues.count == 0 -> stringResource(R.string.mgr_no_dues)
                else -> stringResource(R.string.mgr_dues_customers_n, dues.count.toString())
            },
            onClick = link(ManagerDest.Dues),
        ),
        // Only with "trade.cashbook", as the web card.
        if (!home.moneyShown) null else Glance(
            stringResource(R.string.mgr_cash_bank_now), Icons.Outlined.AccountBalanceWallet, Tint.Mint,
            value = money?.takeIf { it.accounts > 0 }?.let { Money.full(it.total, cur) },
            note = when {
                money == null -> stringResource(R.string.mgr_card_failed)
                money.accounts == 0 -> stringResource(R.string.mgr_add_accounts_first)
                else -> stringResource(R.string.mgr_cash_in_hand, Money.full(money.cash, cur))
            },
            onClick = link(ManagerDest.CashBook),
        ),
        Glance(
            stringResource(R.string.mgr_low_stock), Icons.Outlined.WarningAmber, Tint.Rose,
            value = low?.count?.toString(),
            note = when {
                low == null -> stringResource(R.string.mgr_card_failed)
                low.count == 0 -> stringResource(R.string.mgr_stock_fine)
                else -> stringResource(R.string.mgr_low_stock_note)
            },
            onClick = link(ManagerDest.Stock),
        ),
        Glance(
            stringResource(R.string.mgr_lc_files), Icons.Outlined.LocalShipping, Tint.Sky,
            value = lcs?.count?.toString(),
            note = when {
                lcs == null -> stringResource(R.string.mgr_card_failed)
                lcs.count == 0 -> stringResource(R.string.mgr_no_open_lc)
                else -> stringResource(R.string.mgr_open_lc_note)
            },
            onClick = link(ManagerDest.LcFiles) ?: link(ManagerDest.Imports),
        ),
    )
}

/** One "At a glance" box: label + icon, big figure (none when it could not be read), the web's short line. */
private class Glance(val label: String, val icon: ImageVector, val tint: Tint, val value: String?, val note: String, val onClick: (() -> Unit)?)

@Composable
private fun GlanceCard(g: Glance, modifier: Modifier) {
    val (label, icon, tint) = Triple(g.label, g.icon, g.tint)
    val value = g.value
    val note = g.note
    val onClick = g.onClick
    Column(
        modifier
            .clip(RoundedCornerShape(24.dp))
            .background(Color.White.copy(alpha = 0.9f))
            .border(1.dp, Color.White, RoundedCornerShape(24.dp))
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(14.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(label, style = staffText(12.sp, FontWeight.SemiBold, Staff.Muted), maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
            Spacer(Modifier.width(6.dp))
            TintIcon(icon, tint, size = 32.dp, iconSize = 16.dp)
        }
        if (value != null) {
            Spacer(Modifier.height(6.dp))
            Text(value, style = staffText(24.sp, FontWeight.Light).copy(letterSpacing = (-0.5).sp), maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.height(4.dp))
        Text(note, style = staffText(11.5.sp, FontWeight.Normal, Staff.Muted).copy(lineHeight = 15.sp), maxLines = 3, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun ListCard(icon: ImageVector, title: String, onSeeAll: (() -> Unit)?, rows: @Composable () -> Unit) {
    StaffCard {
        CardHeader(icon, title, null, onOpen = null) {
            if (onSeeAll != null) {
                Text(
                    stringResource(R.string.mgr_see_all),
                    style = staffText(12.sp, FontWeight.SemiBold, Staff.Muted),
                    modifier = Modifier.clip(CircleShape).pressable(onSeeAll).padding(horizontal = 8.dp, vertical = 4.dp),
                )
            }
        }
        Spacer(Modifier.height(10.dp))
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) { rows() }
    }
}

@Composable
private fun ListLine(title: String, note: String?, trailing: String, tint: Tint) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Staff.PageSoft).padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Text(title, style = staffText(13.5.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis)
            if (!note.isNullOrBlank()) Text(note, style = staffText(11.5.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.width(8.dp))
        StaffPill(trailing, tint)
    }
}

// ================================================================ Menu

private data class MenuTile(val dest: ManagerDest, val icon: ImageVector, val tint: Tint)

/** The web's Menu sheet groups (TradeNavigation::GROUPS), in its order. */
private val menuGroups: List<Pair<org.jetbrains.compose.resources.StringResource, List<MenuTile>>> = listOf(
    R.string.mgr_group_money to listOf(
        MenuTile(ManagerDest.Reports, Icons.Outlined.BarChart, Tint.Amber),
        MenuTile(ManagerDest.CashBook, Icons.AutoMirrored.Outlined.MenuBook, Tint.Mint),
        MenuTile(ManagerDest.BalanceSheet, Icons.Outlined.Scale, Tint.Lavender),
        MenuTile(ManagerDest.MoneyAccounts, Icons.Outlined.AccountBalance, Tint.Sky),
    ),
    R.string.mgr_group_import to listOf(
        MenuTile(ManagerDest.Imports, Icons.Outlined.LocalShipping, Tint.Lime),
        MenuTile(ManagerDest.LcFiles, Icons.Outlined.Public, Tint.Sky),
        MenuTile(ManagerDest.Serials, Icons.Outlined.QrCode2, Tint.Peach),
    ),
    R.string.mgr_group_setup to listOf(
        MenuTile(ManagerDest.OldData, Icons.Outlined.UploadFile, Tint.Plain),
        MenuTile(ManagerDest.BusinessProfile, Icons.Outlined.Business, Tint.Rose),
    ),
)

/**
 * Menu tab = the web's phone Menu sheet: the pages off the bottom bar as tiles under their
 * headings (only pages built in this app and allowed for the person), then Profile,
 * language and sign out.
 */
@Composable
fun ManagerMenuScreen(session: Session, onOpen: (ManagerDest) -> Unit, onSignOut: () -> Unit) {
    val user = session.user
    ManagerFrame(session, stringResource(R.string.mgr_nav_menu), stringResource(R.string.mgr_menu_b), onBack = null) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 16.dp + LocalBarSpace.current),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            val desk = isDesktop()
            // Who is signed in.
            val who: @Composable (Modifier) -> Unit = { m ->
                StaffCard(m, onClick = { onOpen(ManagerDest.Profile) }) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(Modifier.size(58.dp).clip(CircleShape).background(Staff.Ink), contentAlignment = Alignment.Center) {
                            Text(initials(user.name), style = staffText(22.sp, FontWeight.SemiBold, Staff.Lime))
                        }
                        Spacer(Modifier.width(14.dp))
                        Column(Modifier.weight(1f)) {
                            Text(user.name, style = staffText(18.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Spacer(Modifier.height(6.dp))
                            StaffPill(stringResource(R.string.mgr_role), Tint.Lime, height = 24.dp)
                        }
                        ArrowButton(null)
                    }
                }
            }
            val companies: @Composable (Modifier) -> Unit = { m ->
                StatBento(
                    stringResource(R.string.companies_title),
                    if (user.companies.size == 1) user.companies.first().name else stringResource(R.string.mgr_companies_n, user.companies.size),
                    Icons.Outlined.Apartment, lime = true, valueSize = 20.sp, modifier = m,
                )
            }
            if (desk && user.companies.isNotEmpty()) {
                Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    who(Modifier.weight(1f).fillMaxHeight().handCursor())
                    companies(Modifier.weight(1f).fillMaxHeight())
                }
            } else {
                who(Modifier)
                if (user.companies.isNotEmpty()) companies(Modifier.fillMaxWidth())
            }

            menuGroups.forEach { (heading, tiles) ->
                val open = tiles.filter { ManagerPages.canOpen(user, it.dest) }
                if (open.isNotEmpty()) {
                    SectionHead(stringResource(heading))
                    val perRow = if (desk) 6 else 3
                    open.chunked(perRow).forEach { row ->
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(if (desk) 12.dp else 8.dp)) {
                            row.forEach { t ->
                                ModuleTile(managerTitle(t.dest), t.icon, t.tint, badge = null, featured = false, onClick = { onOpen(t.dest) }, modifier = Modifier.weight(1f).then(if (desk) Modifier.handCursor() else Modifier))
                            }
                            repeat(perRow - row.size) { Spacer(Modifier.weight(1f)) }
                        }
                    }
                }
            }

            SectionHead(stringResource(R.string.profile_and_password))
            val account = listOf<@Composable () -> Unit>(
                { StaffRow(Icons.Outlined.Person, Tint.Lavender, stringResource(R.string.profile), stringResource(R.string.tile_password), onClick = { onOpen(ManagerDest.Profile) }) },
                { StaffLanguageCard() },
                { StaffRow(Icons.AutoMirrored.Outlined.Logout, Tint.Rose, stringResource(R.string.sign_out), stringResource(R.string.tile_bye), onClick = onSignOut) },
            )
            if (desk) {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.Top) {
                    account.forEach { item -> Box(Modifier.weight(1f).handCursor()) { item() } }
                }
            } else {
                account.forEach { it() }
            }
        }
    }
}

// ================================================================ Not built yet

/**
 * A Home quick job whose page comes in a later phase (plan §6): the Staff look's
 * "being built" page instead of a dead button.
 */
@Composable
fun ManagerSoonScreen(session: Session, dest: ManagerDest, onBack: () -> Unit) {
    ManagerFrame(session, managerTitle(dest), stringResource(R.string.mgr_soon_b), onBack) {
        Column(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            StaffRow(Icons.Outlined.Info, Tint.Plain, stringResource(R.string.coming_soon), onClick = null, titleMaxLines = 3)
        }
    }
}

/** Icons for the Manager bottom bar (line icons, as the Staff bar). */
object ManagerIcons {
    val Sales: ImageVector = Icons.AutoMirrored.Outlined.ReceiptLong
    val Stock: ImageVector = Icons.Outlined.Inventory2
    val Dues: ImageVector = Icons.Outlined.Schedule
}
