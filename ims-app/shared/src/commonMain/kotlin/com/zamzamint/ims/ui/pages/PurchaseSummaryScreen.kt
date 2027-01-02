package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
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
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.PurchaseGroup
import com.zamzamint.ims.data.PurchaseGroupItem
import com.zamzamint.ims.data.PurchaseHomeCard
import com.zamzamint.ims.data.PurchaseSummary
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.ImsSheetHandle
import com.zamzamint.ims.ui.components.ImsSheetShape
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.RemoteImage
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.desktop.DeskGrid
import com.zamzamint.ims.ui.desktop.DesktopMaxWidth
import com.zamzamint.ims.ui.desktop.deskCentre
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

// ================================================================ ক্রয় সামারি (owner 2027-01-02)
//
// The CEO liked a hand-made one-page purchase report: one sentence with one big figure, a card with a
// picture for each kind of thing, a small table, and a line saying where the numbers came from. This page
// is that report made by the app from the ERP's own purchases, in the Soft Bento look (DESIGN.md §9):
//   1. a sentence: "We spent / 53 lakh 16 thousand taka / to buy and bring these 5 kinds of things";
//   2. a card per kind, with the product's picture and the money in words; a tap opens the detail sheet;
//   3. "Everything at a glance": goods price, bringing it in, total;
//   4. the trust line, with the rules behind an ⓘ.
// No sums are made here: every figure is the server's (App\Ims\Accounts\PurchaseSummary).

@Composable
fun PurchaseSummaryScreen(
    session: Session,
    load: suspend (companyId: Long?, month: String?) -> PurchaseSummary,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** The company already chosen on the Warehouse Center; null opens the person's first company. */
    initialCompanyId: Long? = null,
) {
    var companyId by rememberSaveable { mutableStateOf(initialCompanyId) }
    var month by rememberSaveable { mutableStateOf<String?>(null) }
    PageFrame(stringResource(R.string.ps_title), session, onBack) {
        Loadable(load = { load(companyId, month) }, onSignedOut = onSignedOut, reloadKey = "${companyId ?: 0L}|${month.orEmpty()}") { data ->
            SummaryBody(data, showCompanies = initialCompanyId == null, onCompany = { companyId = it }, onMonth = { month = it })
        }
    }
}

@Composable
private fun SummaryBody(data: PurchaseSummary, showCompanies: Boolean, onCompany: (Long) -> Unit, onMonth: (String) -> Unit) {
    var open by remember { mutableStateOf<PurchaseGroup?>(null) }
    val desk = isDesktop()

    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).deskCentre(DesktopMaxWidth).padding(horizontal = 16.dp, vertical = 4.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp),
    ) {
        // From Purchasing the company was chosen once on the Warehouse Center (owner 2026-12-13): no chips.
        if (showCompanies && data.companies.size > 1) {
            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                data.companies.forEach { c -> SoftChip(c.name, c.id == data.companyId, { onCompany(c.id) }) }
            }
        }
        if (data.months.size > 1) {
            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                data.months.forEach { m -> SoftChip(monthText(m), m == data.month, { onMonth(m) }) }
            }
        }

        Hero(data)

        if (data.groups.isEmpty()) {
            EmptyBento(stringResource(R.string.ps_empty), compact = true)
        } else {
            if (desk) {
                DeskGrid(data.groups, desktopColumns(minCell = 300.dp, max = 3), gap = 12.dp) { g -> GroupCard(g) { open = g } }
            } else {
                data.groups.forEach { g -> GroupCard(g) { open = g } }
            }
            Glance(data)
            TrustLine(data)
        }
        Spacer(Modifier.height(LocalBarSpace.current + 12.dp))
    }

    open?.let { g -> GroupSheet(g) { open = null } }
}

/**
 * The card on the CEO home (owner 2027-01-02): this month's buying as the page says it, in lakh / thousand
 * words, with how many purchases and how many are still on the way. A tap opens the page.
 */
@Composable
fun PurchaseSummaryHomeCard(card: PurchaseHomeCard, onOpen: () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), onOpen, padding = PaddingValues(horizontal = 16.dp, vertical = 14.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.ShoppingBag, Pastel.Lime, 48.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.ps_title), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 18.sp)
                val month = monthText(card.month)
                Text(
                    Money.digits(if (card.companies > 1) stringResource(R.string.ps_home_sub_all, month, card.companies) else stringResource(R.string.ps_home_sub, month)),
                    color = Ims.TextMuted, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
            }
            Spacer(Modifier.width(8.dp))
            Icon(CeoIcons.ChevronRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
        }
        Spacer(Modifier.height(10.dp))
        if (card.purchaseCount == 0) {
            Text(stringResource(R.string.ps_home_none), color = Ims.TextMuted, fontSize = 15.sp)
        } else {
            Text(Money.words(card.total, withTaka = true), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 24.sp, lineHeight = 30.sp)
            Spacer(Modifier.height(8.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StatusPill(Money.digits(stringResource(R.string.ps_home_count, card.purchaseCount)), PillTone.Lime, compact = true)
                if (card.onTheWay > 0) StatusPill(Money.digits(stringResource(R.string.ps_home_way, card.onTheWay)), PillTone.Neutral, compact = true)
            }
        }
    }
}

/** The sentence with the one big figure, on the soft lime highlight card. */
@Composable
private fun Hero(data: PurchaseSummary) {
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(28.dp)).background(Pastel.Lime.bg).padding(horizontal = 18.dp, vertical = 22.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Text(monthText(data.month), color = Pastel.Lime.fg, fontWeight = FontWeight.Bold, fontSize = 13.sp, modifier = Modifier.clip(CircleShape).background(Color.White).padding(horizontal = 12.dp, vertical = 5.dp))
        Spacer(Modifier.height(12.dp))
        Text(stringResource(R.string.ps_hero_top), color = Ims.TextMuted, fontSize = 17.sp, textAlign = TextAlign.Center)
        Spacer(Modifier.height(4.dp))
        Text(Money.words(data.total, withTaka = true), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 34.sp, lineHeight = 40.sp, textAlign = TextAlign.Center)
        Spacer(Modifier.height(4.dp))
        if (data.groups.isNotEmpty()) {
            Text(Money.digits(stringResource(R.string.ps_hero_sub, data.groups.size)), color = Ims.TextMuted, fontSize = 16.sp, textAlign = TextAlign.Center)
        }
        if (data.onTheWay > 0) {
            Spacer(Modifier.height(10.dp))
            StatusPill(Money.digits(stringResource(R.string.ps_on_the_way, data.onTheWay)), PillTone.Neutral, compact = true)
        }
    }
}

/** "Battery, 440 pcs" / "Chargers and parts, 8 kinds": pieces while a few kinds, kinds after that. */
@Composable
private fun groupLine(g: PurchaseGroup): String =
    Money.digits(if (g.kinds <= 3) stringResource(R.string.ps_group_pieces, g.name, g.pieces) else stringResource(R.string.ps_group_kinds, g.name, g.kinds))

@Composable
private fun GroupCard(g: PurchaseGroup, onOpen: () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), onOpen, padding = PaddingValues(10.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Picture(g.imageUrl, 96)
            Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) {
                Text(groupLine(g), color = Ims.TextMuted, fontSize = 14.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Spacer(Modifier.height(2.dp))
                Text(Money.words(g.total), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 22.sp, maxLines = 1)
                Spacer(Modifier.height(4.dp))
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.ps_see), color = Ims.LimeDeep, fontWeight = FontWeight.Bold, fontSize = 14.sp)
                    Icon(CeoIcons.ChevronRight, contentDescription = null, tint = Ims.LimeDeep, modifier = Modifier.size(18.dp))
                }
            }
        }
    }
}

/** The product's picture, or a soft box with a parcel icon when it has none. */
@Composable
private fun Picture(url: String?, side: Int) {
    val shape = RoundedCornerShape(if (side > 60) 18.dp else 10.dp)
    Box(Modifier.size(side.dp).clip(shape).background(Pastel.Neutral.bg), contentAlignment = Alignment.Center) {
        RemoteImage(url, contentDescription = null, modifier = Modifier.size(side.dp), side = side * 3) {
            Icon(CeoIcons.Inventory2, contentDescription = null, tint = Pastel.Neutral.fg, modifier = Modifier.size((side * 0.42f).dp))
        }
    }
}

/** Plain figure with lakh commas and no taka sign, for the tables ("27,98,400"). */
private fun plain(amount: String): String = Money.full(amount).replace("৳", "")

/** "Everything at a glance": what was bought, goods price, bringing it in, total. */
@Composable
private fun Glance(data: PurchaseSummary) {
    SoftSection(stringResource(R.string.ps_glance))
    Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(22.dp)).background(Color.White).border(1.dp, Color(0xFFECEFE9), RoundedCornerShape(22.dp))) {
        TableRow(stringResource(R.string.ps_col_what), stringResource(R.string.ps_col_goods), stringResource(R.string.ps_col_extra), stringResource(R.string.ps_col_total), head = true)
        data.groups.forEach { g ->
            val sub = Money.digits(if (g.kinds <= 3) stringResource(R.string.ps_pieces, g.pieces) else stringResource(R.string.ps_kinds, g.kinds))
            TableRow(g.name, plain(g.goods), if ((g.extra.toDoubleOrNull() ?: 0.0) == 0.0) "—" else plain(g.extra), plain(g.total), sub = sub)
        }
        TableRow(stringResource(R.string.ps_all), plain(data.goods), plain(data.extra), plain(data.total), foot = true)
    }
}

@Composable
private fun TableRow(what: String, goods: String, extra: String, total: String, sub: String? = null, head: Boolean = false, foot: Boolean = false) {
    val bg = when {
        head -> Pastel.Mint.bg
        foot -> Pastel.Lime.bg
        else -> Color.White
    }
    val strong = head || foot
    Row(Modifier.fillMaxWidth().background(bg).padding(horizontal = 12.dp, vertical = if (strong) 11.dp else 10.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1.35f)) {
            Text(what, color = Ims.Ink, fontWeight = if (strong) FontWeight.ExtraBold else FontWeight.SemiBold, fontSize = 13.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (sub != null) Text(sub, color = Ims.TextMuted, fontSize = 11.sp)
        }
        listOf(goods, extra, total).forEachIndexed { i, v ->
            Text(
                v, color = Ims.Ink, fontSize = 12.sp, textAlign = TextAlign.End, maxLines = 2,
                fontWeight = if (strong || i == 2) FontWeight.ExtraBold else FontWeight.Medium,
                modifier = Modifier.weight(1f).padding(start = 4.dp),
            )
        }
    }
    if (!foot) Box(Modifier.fillMaxWidth().height(1.dp).background(Color(0xFFF0F2EC)))
}

/** "The exact total is 53,16,424 taka, taken from the bills of 4 purchases." with the rules behind an ⓘ. */
@Composable
private fun TrustLine(data: PurchaseSummary) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(
            Money.digits(stringResource(R.string.ps_trust, plain(data.total), data.purchaseCount)),
            color = Ims.TextMuted, fontSize = 13.sp, modifier = Modifier.weight(1f),
        )
        InfoTipButton(stringResource(R.string.ps_rules), stringResource(R.string.ps_title))
    }
}

/** One kind of thing: every product with its pieces and money, then the cost of bringing them, then the total. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun GroupSheet(g: PurchaseGroup, onClose: () -> Unit) {
    // Opens all the way: the detail is the point of the tap.
    val state = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    ModalBottomSheet(onDismissRequest = onClose, sheetState = state, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
        Column(
            Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(0.dp),
        ) {
            Text(g.name, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 22.sp, textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth().padding(bottom = 12.dp))

            SheetHead(stringResource(R.string.ps_col_item), stringResource(R.string.ps_col_qty), stringResource(R.string.ps_col_money), Pastel.Mint.bg)
            g.items.forEach { item -> ItemRow(item) }
            SheetLine(stringResource(R.string.ps_goods), Money.digits(stringResource(R.string.ps_pieces, g.pieces)), plain(g.goods), strong = true, bg = Pastel.Mint.bg.copy(alpha = 0.55f))

            if (g.costs.isNotEmpty()) {
                Spacer(Modifier.height(14.dp))
                Text(stringResource(R.string.ps_extra_head), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 14.sp, modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(topStart = 12.dp, topEnd = 12.dp)).background(Pastel.Amber.bg).padding(horizontal = 12.dp, vertical = 10.dp))
                g.costs.forEach { c -> SheetLine(c.label, "", plain(c.amount)) }
                SheetLine(stringResource(R.string.ps_extra_total), "", plain(g.extra), strong = true, bg = Pastel.Amber.bg.copy(alpha = 0.45f))
            }

            Spacer(Modifier.height(14.dp))
            Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(Pastel.Lime.bg).padding(horizontal = 16.dp, vertical = 14.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.ps_grand), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 16.sp, modifier = Modifier.weight(1f))
                    Text(Money.digits(stringResource(R.string.ps_taka, plain(g.total))), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 19.sp)
                }
                Text(Money.digits(stringResource(R.string.ps_kinds_pieces, g.kinds, g.pieces)), color = Ims.TextMuted, fontSize = 12.sp)
                // Bringing it in, as a share of the goods price: the one figure that says where to look.
                val goods = g.goods.toDoubleOrNull() ?: 0.0
                val extra = g.extra.toDoubleOrNull() ?: 0.0
                if (goods > 0 && extra > 0) {
                    Spacer(Modifier.height(6.dp))
                    Text(Money.digits(stringResource(R.string.ps_extra_share, kotlin.math.round(extra * 100 / goods).toInt())), color = Pastel.Lime.fg, fontWeight = FontWeight.Bold, fontSize = 13.sp)
                }
            }
            Spacer(Modifier.height(14.dp))
            Box(
                Modifier.fillMaxWidth().clip(CircleShape).background(Ims.Lime).pressable(onClose).padding(vertical = 14.dp),
                contentAlignment = Alignment.Center,
            ) {
                Text(stringResource(R.string.ps_close), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 16.sp)
            }
        }
    }
}

@Composable
private fun SheetHead(a: String, b: String, c: String, bg: Color) {
    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(topStart = 12.dp, topEnd = 12.dp)).background(bg).padding(horizontal = 12.dp, vertical = 10.dp)) {
        Text(a, color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 13.sp, modifier = Modifier.weight(1.6f))
        Text(b, color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 13.sp, textAlign = TextAlign.End, modifier = Modifier.weight(0.8f))
        Text(c, color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 13.sp, textAlign = TextAlign.End, modifier = Modifier.weight(1f))
    }
}

@Composable
private fun unitText(unit: String, quantity: Int): String =
    Money.digits(if (unit.isBlank() || unit == "pcs" || unit == "pc") stringResource(R.string.ps_pieces, quantity) else "$quantity $unit")

@Composable
private fun ItemRow(item: PurchaseGroupItem) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
        Row(Modifier.weight(1.6f), verticalAlignment = Alignment.CenterVertically) {
            Picture(item.imageUrl, 40)
            Spacer(Modifier.width(10.dp))
            Text(item.name, color = Ims.Ink, fontSize = 14.sp, maxLines = 3, overflow = TextOverflow.Ellipsis)
        }
        Text(unitText(item.unit, item.quantity), color = Ims.Ink, fontSize = 13.sp, textAlign = TextAlign.End, modifier = Modifier.weight(0.8f))
        Text(plain(item.amount), color = Ims.Ink, fontWeight = FontWeight.Bold, fontSize = 14.sp, textAlign = TextAlign.End, modifier = Modifier.weight(1f))
    }
    Box(Modifier.fillMaxWidth().height(1.dp).background(Color(0xFFF0F2EC)))
}

@Composable
private fun SheetLine(label: String, middle: String, amount: String, strong: Boolean = false, bg: Color = Color.White) {
    Row(Modifier.fillMaxWidth().background(bg).padding(horizontal = 12.dp, vertical = 11.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(label, color = Ims.Ink, fontWeight = if (strong) FontWeight.ExtraBold else FontWeight.Medium, fontSize = 14.sp, modifier = Modifier.weight(1.6f))
        Text(middle, color = Ims.Ink, fontWeight = if (strong) FontWeight.Bold else FontWeight.Normal, fontSize = 13.sp, textAlign = TextAlign.End, modifier = Modifier.weight(0.8f))
        Text(amount, color = Ims.Ink, fontWeight = if (strong) FontWeight.ExtraBold else FontWeight.SemiBold, fontSize = 14.sp, textAlign = TextAlign.End, modifier = Modifier.weight(1f))
    }
    Box(Modifier.fillMaxWidth().height(1.dp).background(Color(0xFFF0F2EC)))
}

/** "December 2026" / "ডিসেম্বর ২০২৬" from "2026-12". */
@Composable
private fun monthText(ym: String): String {
    val parts = ym.split("-")
    val m = parts.getOrNull(1)?.toIntOrNull() ?: return ym
    val names = listOf(
        R.string.ps_m1, R.string.ps_m2, R.string.ps_m3, R.string.ps_m4, R.string.ps_m5, R.string.ps_m6,
        R.string.ps_m7, R.string.ps_m8, R.string.ps_m9, R.string.ps_m10, R.string.ps_m11, R.string.ps_m12,
    )
    val name = names.getOrNull(m - 1)?.let { stringResource(it) } ?: return ym
    return Money.digits("$name ${parts[0]}")
}
