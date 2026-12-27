package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.animation.animateColorAsState
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ceoSized
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.CompanyWebsite
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.WebsiteResponse
import com.zamzamint.ims.data.WebsiteSite
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.CompanyLogo
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.desktop.DesktopGrid
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.ui.desktop.isDesktop

/**
 * O21 Website (docs/mobile-app/WEBSITE-TILE-PLAN.md), redesigned by the owner on 2026-12-13:
 * 1. the lime card on top says how many websites are running *now* (switched on and answering,
 *    `WebsiteSite.live`), with today's orders and the waiting ones inside it;
 * 2. "Website work" has a website picker: every tool opened from here (products, blog, leads,
 *    gallery and the more-tools pages) shows only the picked website's company;
 * 3. the tools are a two-column grid of icon tiles;
 * 4. each website's sales are a clear card, the picked one first.
 * Read only: switching a site stays on the web (said in the ⓘ).
 * Each company shows its own ERP logo (owner 2026-12-14, CompanyLogo).
 */
@Composable
fun WebsiteScreen(
    session: Session,
    load: suspend () -> WebsiteResponse,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    tools: List<WebTool> = emptyList(),
    onOpenTool: (WebTool) -> Unit = {},
    onMoreTools: (() -> Unit)? = null,
    selected: Long = 0L,
    onSelect: (Long) -> Unit = {},
) {
    // The overview needs settings.manage; website staff without it still get their tools (step 4).
    val overview = if (session.user.hasPermission("settings.manage")) load else null
    PageFrame(stringResource(R.string.tile_website), session, onBack, art = "ill_website_store", info = stringResource(R.string.website_live_info)) {
        if (overview == null) {
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (tools.isEmpty()) EmptyBento(stringResource(R.string.website_none), "ill_website_store")
                WebToolGrid(tools, onOpenTool, onMoreTools)
                Spacer(Modifier.height(pageBottom()))
            }
            return@PageFrame
        }
        Loadable(load = overview, onSignedOut = onSignedOut) { data ->
            val withSites = data.companies.filter { it.sites.isNotEmpty() }
            val sites = withSites.flatMap { it.sites }
            // The picker always has a website chosen; the first one until the person picks.
            val picked = withSites.firstOrNull { it.companyId == selected } ?: withSites.firstOrNull()
            LaunchedEffect(picked?.companyId) { picked?.let { if (it.companyId != selected) onSelect(it.companyId) } }
            if (isDesktop()) {
                WebsiteDesktop(data, withSites, picked, tools, onOpenTool, onMoreTools, onSelect)
                return@Loadable
            }
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (sites.isEmpty()) {
                    EmptyBento(stringResource(R.string.website_none), "ill_website_store")
                } else {
                    val live = sites.count { it.live }
                    // Orders are counts, so they may be added up; money never is (one currency per company).
                    BentoSummary(
                        value = stringResource(if (live > 0) R.string.online else R.string.offline),
                        label = stringResource(R.string.website_live_count, live, sites.size),
                        icon = CeoIcons.Storefront,
                        statsInside = true,
                        stats = listOf(
                            BentoStat(Money.digits(data.companies.sumOf { it.ordersToday }.toString()), stringResource(R.string.website_orders_today), CeoIcons.ShoppingBag, Pastel.Mint),
                            BentoStat(Money.digits(data.companies.sumOf { it.pendingOrders }.toString()), stringResource(R.string.website_pending), CeoIcons.HourglassTop, Pastel.Amber),
                        ),
                    )
                }
                if (tools.isNotEmpty()) {
                    SoftSection(stringResource(R.string.web_work))
                    if (withSites.size > 1) SitePicker(withSites, picked?.companyId, onSelect)
                    picked?.let { SiteStrip(it) }
                    WebToolGrid(tools, onOpenTool, onMoreTools, withTitle = false)
                }
                if (withSites.isNotEmpty()) {
                    SoftSection(stringResource(R.string.website_sales))
                    val ordered = listOfNotNull(picked) + withSites.filter { it.companyId != picked?.companyId }
                    ordered.forEach { co -> SalesCard(co, isPicked = co.companyId == picked?.companyId && withSites.size > 1) }
                }
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
}

/**
 * The Website page on a desktop (DESKTOP-WEB-PLAN.md): the live card and the website switch side by
 * side, the tools as one row of four tiles, and each website's sales as a grid of cards.
 */
@Composable
private fun WebsiteDesktop(
    data: WebsiteResponse,
    withSites: List<CompanyWebsite>,
    picked: CompanyWebsite?,
    tools: List<WebTool>,
    onOpenTool: (WebTool) -> Unit,
    onMoreTools: (() -> Unit)?,
    onSelect: (Long) -> Unit,
) {
    val sites = withSites.flatMap { it.sites }
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp),
    ) {
        if (sites.isEmpty()) {
            EmptyBento(stringResource(R.string.website_none), "ill_website_store")
        }
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Top) {
            if (sites.isNotEmpty()) {
                val live = sites.count { it.live }
                Box(Modifier.weight(1f)) {
                    BentoSummary(
                        value = stringResource(if (live > 0) R.string.online else R.string.offline),
                        label = stringResource(R.string.website_live_count, live, sites.size),
                        icon = CeoIcons.Storefront,
                        statsInside = true,
                        stats = listOf(
                            BentoStat(Money.digits(data.companies.sumOf { it.ordersToday }.toString()), stringResource(R.string.website_orders_today), CeoIcons.ShoppingBag, Pastel.Mint),
                            BentoStat(Money.digits(data.companies.sumOf { it.pendingOrders }.toString()), stringResource(R.string.website_pending), CeoIcons.HourglassTop, Pastel.Amber),
                        ),
                    )
                }
            }
            if (tools.isNotEmpty() && picked != null) {
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    SoftSection(stringResource(R.string.web_work))
                    if (withSites.size > 1) SitePicker(withSites, picked.companyId, onSelect)
                    SiteStrip(picked)
                }
            }
        }
        if (tools.isNotEmpty()) {
            if (picked == null) SoftSection(stringResource(R.string.web_work))
            WebToolGrid(tools, onOpenTool, onMoreTools, withTitle = false)
        }
        if (withSites.isNotEmpty()) {
            SoftSection(stringResource(R.string.website_sales))
            val ordered = listOfNotNull(picked) + withSites.filter { it.companyId != picked?.companyId }
            DesktopGrid(ordered, desktopColumns(minCell = 380.dp, max = 3)) { co ->
                SalesCard(co, isPicked = co.companyId == picked?.companyId && withSites.size > 1)
            }
        }
        Spacer(Modifier.height(pageBottom()))
    }
}

// ================================================================ website picker

/**
 * The website switch (owner 2026-12-13; all white with each company's logo, owner 2026-12-14):
 * one white card with the picked company's logo, name and websites, and a soft "Change" pill;
 * tapping it opens a white sheet with every company (logo, name, how many sites run) to pick one.
 * The logo is the company's own from the ERP (Companies → "Branding and Contact"), set once there.
 */
@OptIn(androidx.compose.material3.ExperimentalMaterial3Api::class)
@Composable
private fun SitePicker(companies: List<CompanyWebsite>, picked: Long?, onSelect: (Long) -> Unit) {
    val current = companies.firstOrNull { it.companyId == picked } ?: companies.first()
    var open by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(false) }
    val shape = RoundedCornerShape(26.dp)
    Row(
        Modifier
            .fillMaxWidth()
            .shadow(10.dp, shape, ambientColor = Color(0x33202A18), spotColor = Color(0x26202A18))
            .clip(shape)
            .background(Color.White)
            .border(1.dp, Color(0xFFEDEFEA), shape)
            .pressable { open = true }
            .then(if (isDesktop()) Modifier.handCursor() else Modifier)
            .padding(10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        CompanyLogo(current.companyName, current.logoUrl, 52.dp)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(stringResource(R.string.website_pick), fontSize = 12.sp, color = Ims.TextMuted, fontWeight = FontWeight.SemiBold)
            Text(current.companyName, fontSize = 17.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Row(verticalAlignment = Alignment.CenterVertically) {
                LiveDot(current)
                Spacer(Modifier.width(5.dp))
                Text(current.sites.mapNotNull { it.domain }.joinToString(" · ").ifBlank { stringResource(R.string.website_no_domain) }, fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        Spacer(Modifier.width(8.dp))
        Row(
            Modifier.clip(CircleShape).background(Color(0xFFF3F4F0)).border(1.dp, Color(0xFFE8EBE5), CircleShape).padding(start = 13.dp, end = 9.dp, top = 9.dp, bottom = 9.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Text(stringResource(R.string.website_change), fontSize = 14.sp, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1)
            Spacer(Modifier.width(3.dp))
            Icon(CeoIcons.UnfoldMore, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(17.dp))
        }
    }
    if (open) {
        androidx.compose.material3.ModalBottomSheet(
            onDismissRequest = { open = false },
            containerColor = Color.White,
            shape = com.zamzamint.ims.ui.components.ImsSheetShape,
            dragHandle = { com.zamzamint.ims.ui.components.ImsSheetHandle() },
        ) {
            Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(start = 18.dp, end = 18.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.website_pick), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.website_logo_info))
                }
                Spacer(Modifier.height(2.dp))
                companies.forEach { co ->
                    val on = co.companyId == current.companyId
                    val rowShape = RoundedCornerShape(22.dp)
                    Row(
                        Modifier
                            .fillMaxWidth()
                            .clip(rowShape)
                            .background(Color.White)
                            .border(if (on) 1.5.dp else 1.dp, if (on) Ims.Lime else Color(0xFFECEFE9), rowShape)
                            .pressable { open = false; if (!on) onSelect(co.companyId) }
                            .then(if (isDesktop()) Modifier.handCursor() else Modifier)
                            .padding(12.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        CompanyLogo(co.companyName, co.logoUrl, 46.dp)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(co.companyName, fontSize = 15.sp, fontWeight = if (on) FontWeight.ExtraBold else FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                LiveDot(co)
                                Spacer(Modifier.width(6.dp))
                                Text(
                                    listOf(stringResource(R.string.website_sites_running, co.sites.count { it.live }, co.sites.size)).plus(co.sites.mapNotNull { it.domain }).joinToString(" · "),
                                    fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                                )
                            }
                        }
                        if (on) {
                            Box(Modifier.size(26.dp).clip(CircleShape).background(Ims.Lime), contentAlignment = Alignment.Center) {
                                Icon(CeoIcons.Check, contentDescription = stringResource(R.string.website_selected), tint = Ims.Ink, modifier = Modifier.size(17.dp))
                            }
                        } else {
                            Box(Modifier.size(26.dp).clip(CircleShape).border(1.5.dp, Color(0xFFDDE1DA), CircleShape))
                        }
                    }
                }
            }
        }
    }
}

/** Green when a website of the company is running now, red when none is. */
@Composable
private fun LiveDot(co: CompanyWebsite) {
    Box(Modifier.size(7.dp).clip(CircleShape).background(if (co.sites.any { it.live }) Color(0xFF3CC46B) else Ims.Red))
}

/** Under the picker: the picked company's websites as small chips (domain + whether it is running). */
@Composable
private fun SiteStrip(co: CompanyWebsite) {
    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        co.sites.forEach { site ->
            val shape = CircleShape
            Row(
                Modifier.clip(shape).background(Color.White).border(1.dp, Color(0xFFE9ECE4), shape).padding(horizontal = 12.dp, vertical = 7.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon((if (site.type == "nextjs") CeoIcons.Language else CeoIcons.Storefront).ceoSized(15.dp), null, tint = Ims.TextMuted, modifier = Modifier.size(15.dp))
                Spacer(Modifier.width(6.dp))
                Text(site.domain ?: stringResource(R.string.website_no_domain), fontSize = 13.sp, color = Ims.Ink, fontWeight = FontWeight.SemiBold, maxLines = 1)
                Spacer(Modifier.width(6.dp))
                Box(Modifier.size(7.dp).clip(CircleShape).background(siteColor(site)))
            }
        }
    }
}

private fun siteColor(site: WebsiteSite): Color = when {
    site.live -> Color(0xFF3CC46B)
    site.online -> Ims.Red // switched on but not answering
    else -> Color(0xFFB4B9B0)
}

// ================================================================ tools grid

/** The website tools as a two-column grid of icon tiles (owner 2026-12-13); "More" is the last tile. */
@Composable
internal fun WebToolGrid(tools: List<WebTool>, onOpen: (WebTool) -> Unit, onMore: (() -> Unit)?, withTitle: Boolean = true) {
    if (tools.isEmpty()) return
    val main = tools.filter { it.main }
    val hasMore = tools.any { !it.main }
    if (withTitle) SoftSection(stringResource(R.string.web_work))
    data class Cell(val icon: ImageVector, val tone: Pastel, val title: String, val hint: String, val onClick: () -> Unit)
    val cells = main.map { tool -> Cell(tool.icon, tool.tone, stringResource(tool.title), stringResource(tool.hint)) { onOpen(tool) } } +
        if (hasMore && onMore != null) listOf(Cell(CeoIcons.GridView, Pastel.Neutral, stringResource(R.string.web_more), stringResource(R.string.web_hint_more), onMore)) else emptyList()
    // Desktop (DESKTOP-WEB-PLAN.md): one row of up to five tiles; the phone keeps two.
    val desk = isDesktop()
    val perRow = if (desk) desktopColumns(minCell = 200.dp, max = 5).coerceAtMost(cells.size.coerceAtLeast(1)) else 2
    if (desk) {
        DesktopGrid(cells, perRow) { c -> ToolTile(c.icon, c.tone, c.title, c.hint, Modifier.fillMaxWidth().handCursor(), c.onClick) }
        return
    }
    cells.chunked(2).forEach { pair ->
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            pair.forEach { c -> ToolTile(c.icon, c.tone, c.title, c.hint, Modifier.weight(1f), c.onClick) }
            if (pair.size == 1) Spacer(Modifier.weight(1f))
        }
    }
}

@Composable
private fun ToolTile(icon: ImageVector, tone: Pastel, title: String, hint: String, modifier: Modifier, onClick: () -> Unit) {
    BentoCard(modifier.heightIn(min = 138.dp), onClick = onClick, padding = androidx.compose.foundation.layout.PaddingValues(14.dp)) {
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.Top) {
            GradientIcon(icon, tone)
            Spacer(Modifier.weight(1f))
            Box(Modifier.size(28.dp).clip(CircleShape).background(Color(0xFFF3F5EF)), contentAlignment = Alignment.Center) {
                Icon(CeoIcons.NorthEast.ceoSized(15.dp), null, tint = Ims.Ink, modifier = Modifier.size(15.dp))
            }
        }
        Spacer(Modifier.height(14.dp))
        Text(title, fontWeight = FontWeight.ExtraBold, fontSize = 16.sp, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis, lineHeight = 19.sp)
        Text(hint, fontSize = 12.sp, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis, lineHeight = 15.sp)
    }
}

/** A modern squircle icon: soft two-tone gradient of the tile's pastel, white rim, coloured glow. */
@Composable
private fun GradientIcon(icon: ImageVector, tone: Pastel) {
    val shape = RoundedCornerShape(16.dp)
    Box(
        Modifier
            .size(50.dp)
            .shadow(10.dp, shape, ambientColor = tone.fg.copy(alpha = 0.45f), spotColor = tone.fg.copy(alpha = 0.35f))
            .clip(shape)
            .background(Brush.linearGradient(listOf(Color.White, tone.bg, tone.fg.copy(alpha = 0.28f))))
            .border(1.5.dp, Color.White, shape),
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon, contentDescription = null, tint = tone.fg, modifier = Modifier.size(25.dp))
    }
}

// ================================================================ sales per website

@Composable
private fun SalesCard(co: CompanyWebsite, isPicked: Boolean) {
    val shape = RoundedCornerShape(24.dp)
    Box(if (isPicked) Modifier.border(2.dp, Ims.Lime, shape) else Modifier) {
        BentoCard(Modifier.fillMaxWidth()) {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    CompanyLogo(co.companyName, co.logoUrl, 34.dp)
                    Spacer(Modifier.width(10.dp))
                    Text(co.companyName, fontWeight = FontWeight.ExtraBold, fontSize = 17.sp, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                    if (isPicked) {
                        StatusPill(stringResource(R.string.website_selected), PillTone.Lime, compact = true)
                        Spacer(Modifier.width(6.dp))
                    }
                    val live = co.sites.count { it.live }
                    StatusPill(stringResource(R.string.website_sites_running, live, co.sites.size), if (live == co.sites.size) PillTone.Lime else if (live == 0) PillTone.Red else PillTone.Amber, dot = true, compact = true)
                }
                // The big figure: today's website sales, with the order count beside it.
                Row(verticalAlignment = Alignment.Bottom) {
                    Column(Modifier.weight(1f)) {
                        Text(stringResource(R.string.website_today_amount), fontSize = 13.sp, color = Ims.TextMuted, fontWeight = FontWeight.SemiBold)
                        Text(Money.full(co.ordersTodayAmount, co.currency), fontSize = 28.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                    Box(
                        Modifier.clip(CircleShape).background(Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime))).padding(horizontal = 12.dp, vertical = 7.dp),
                    ) {
                        Text(stringResource(R.string.website_orders_n, co.ordersToday), fontWeight = FontWeight.Bold, fontSize = 13.sp, color = Ims.Ink)
                    }
                }
                SalesFigure(
                    CeoIcons.HourglassTop, Pastel.Amber, Money.full(co.pendingAmount, co.currency),
                    stringResource(R.string.website_pending) + " · " + stringResource(R.string.website_orders_n, co.pendingOrders), Modifier.fillMaxWidth(),
                )
                co.sites.forEach { SiteRow(it) }
            }
        }
    }
}

@Composable
private fun SalesFigure(icon: ImageVector, tone: Pastel, value: String, label: String, modifier: Modifier) {
    val shape = RoundedCornerShape(18.dp)
    Row(modifier.clip(shape).background(tone.bg.copy(alpha = 0.55f)).padding(10.dp), verticalAlignment = Alignment.CenterVertically) {
        PastelBadge(icon, tone, 34.dp)
        Spacer(Modifier.width(8.dp))
        Column {
            Text(value, fontWeight = FontWeight.ExtraBold, fontSize = 17.sp, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(label, fontSize = 11.sp, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis, lineHeight = 13.sp)
        }
    }
}

@Composable
private fun SiteRow(site: WebsiteSite) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        PastelBadge(if (site.type == "nextjs") CeoIcons.Language else CeoIcons.Storefront, if (site.live) Pastel.Lime else if (site.online) Pastel.Rose else Pastel.Neutral, size = 36.dp)
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            Text(
                stringResource(if (site.type == "nextjs") R.string.website_nextjs else R.string.website_store),
                style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink,
                maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            Muted(site.domain ?: stringResource(R.string.website_no_domain), maxLines = 1)
        }
        val (text, tone) = when {
            site.live -> stringResource(R.string.online) to PillTone.Lime
            site.online -> stringResource(R.string.website_not_answering) to PillTone.Red
            else -> stringResource(R.string.offline) to PillTone.Neutral
        }
        StatusPill(text, tone, dot = true, compact = true)
    }
}
