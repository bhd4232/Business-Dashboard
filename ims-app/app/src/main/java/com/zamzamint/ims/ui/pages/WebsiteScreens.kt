package com.zamzamint.ims.ui.pages

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.CompanyWebsite
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.WebsiteResponse
import com.zamzamint.ims.data.WebsiteSite
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

/**
 * O21 Website (docs/mobile-app/WEBSITE-TILE-PLAN.md): which websites are open, company by
 * company, and today's website orders. Read only: switching a site stays on the web.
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
) {
    // The overview needs settings.manage; website staff without it still get their tools (step 4).
    val overview = if (session.user.hasPermission("settings.manage")) load else null
    PageFrame(stringResource(R.string.tile_website), session, onBack, art = "ill_website_store") {
        if (overview == null) {
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (tools.isEmpty()) EmptyBento(stringResource(R.string.website_none), "ill_website_store")
                WebToolList(tools, onOpenTool, onMoreTools)
                Spacer(Modifier.height(pageBottom()))
            }
            return@PageFrame
        }
        Loadable(load = overview, onSignedOut = onSignedOut) { data ->
            val sites = data.companies.flatMap { it.sites }
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (sites.isEmpty()) {
                    EmptyBento(stringResource(R.string.website_none), "ill_website_store")
                } else {
                    val open = sites.count { it.online }
                    // One currency per company: the summary tiles add up orders (counts), never money.
                    BentoSummary(
                        value = stringResource(if (open > 0) R.string.online else R.string.offline),
                        label = stringResource(R.string.website_open_count, open, sites.size),
                        icon = Icons.Rounded.Storefront,
                        stats = listOf(
                            BentoStat(Money.digits(data.companies.sumOf { it.ordersToday }.toString()), stringResource(R.string.website_orders_today), Icons.Rounded.ShoppingBag, Pastel.Mint),
                            BentoStat(Money.digits(data.companies.sumOf { it.pendingOrders }.toString()), stringResource(R.string.website_pending), Icons.Rounded.HourglassTop, Pastel.Amber),
                        ),
                    )
                }
                WebToolList(tools, onOpenTool, onMoreTools)
                data.companies.filter { it.sites.isNotEmpty() }.forEach { co -> CompanyWebsiteCard(co) }
                Text(
                    stringResource(R.string.website_switch_on_web),
                    style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted,
                    modifier = Modifier.padding(horizontal = 4.dp),
                )
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
}

@Composable
private fun CompanyWebsiteCard(co: CompanyWebsite) {
    SoftSection(co.companyName)
    BentoCard(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            co.sites.forEach { SiteRow(it) }
            Line(stringResource(R.string.website_orders_today), co.ordersToday.toString())
            Line(stringResource(R.string.website_today_amount), Money.full(co.ordersTodayAmount, co.currency))
            Line(stringResource(R.string.website_pending), "${co.pendingOrders} · ${Money.full(co.pendingAmount, co.currency)}")
        }
    }
}

@Composable
private fun SiteRow(site: WebsiteSite) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        PastelBadge(if (site.type == "nextjs") Icons.Rounded.Language else Icons.Rounded.Storefront, if (site.online) Pastel.Lime else Pastel.Neutral, size = 40.dp)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(
                stringResource(if (site.type == "nextjs") R.string.website_nextjs else R.string.website_store),
                style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink,
                maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            Muted(site.domain ?: stringResource(R.string.website_no_domain))
        }
        StatusPill(stringResource(if (site.online) R.string.online else R.string.offline), if (site.online) PillTone.Lime else PillTone.Neutral, dot = true, compact = true)
    }
}
