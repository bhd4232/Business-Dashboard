package com.zamzamint.ims.ui.home

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.Image
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ceoSized
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import com.zamzamint.ims.ui.desktop.handCursor
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.rounded.ShowChart
import androidx.compose.material.icons.automirrored.rounded.TrendingUp
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.runtime.currentCompositeKeyHash
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import org.jetbrains.compose.resources.painterResource
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppCache
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CeoHome
import com.zamzamint.ims.data.CompanyFilter
import com.zamzamint.ims.data.CompanyOption
import com.zamzamint.ims.data.InvestmentCenter
import com.zamzamint.ims.data.InvestorHome
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.CommandHub
import com.zamzamint.ims.ui.components.CommandTile
import com.zamzamint.ims.ui.components.TileGlyph
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.HealthBars
import com.zamzamint.ims.ui.components.HubConnectors
import com.zamzamint.ims.ui.components.HubGlow
import com.zamzamint.ims.ui.components.IllustrationPuck
import com.zamzamint.ims.ui.components.ImsBackground
import com.zamzamint.ims.ui.components.LimeAvatar
import com.zamzamint.ims.ui.components.LimeHighlightCard
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.pages.CeoPlusButton
import com.zamzamint.ims.ui.pages.CeoQuickSheet
import com.zamzamint.ims.ui.pages.showsCeoPlus
import com.zamzamint.ims.ui.components.GlassChip
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.ScreenHeader
import com.zamzamint.ims.ui.components.SoftBackground
import com.zamzamint.ims.ui.components.SoftCard
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.SwitchPill
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.components.illustrationId
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.platform.DecimalZero
import com.zamzamint.ims.platform.toBigDecimalOrNull

/** Identifies the active screen route + session + language for [Loadable]'s in-memory cache. */
val LocalCacheScope = compositionLocalOf { "" }

/**
 * Loads [load] and shows a spinner, an error with "Try again", or [content].
 * Uses Stale-While-Revalidate via [AppCache] so returning to a visited screen renders
 * immediately without flashing a full-screen spinner, while refreshing stale data silently.
 * A token the server no longer accepts calls [onSignedOut] (back to the sign-in screen).
 */
@Composable
fun <T> Loadable(
    load: suspend () -> T,
    onSignedOut: () -> Unit,
    reloadKey: Any = Unit,
    /** The last answer kept on the phone (the CEO home after the app is opened again): shown at once, then refreshed. */
    saved: (() -> T?)? = null,
    content: @Composable (T) -> Unit,
) {
    var attempt by remember { mutableIntStateOf(0) }
    val currentScope = LocalCacheScope.current
    val lockedScope = remember { currentScope }
    val keyHash = currentCompositeKeyHash
    val cacheKey = remember(lockedScope, keyHash, reloadKey) { listOf(lockedScope, keyHash, reloadKey) }
    val initialHit = remember(cacheKey) { AppCache.peekScreen<T>(cacheKey) ?: saved?.invoke()?.let { AppCache.ScreenHit(it, isFresh = false) } }
    // Typing in a search box changes the key on every letter: a key that changes again within a
    // moment waits a little first, so a word costs one request, not one per letter (lightweight,
    // owner 2026-12-16). One tap on a tab or filter still loads at once.
    val keyTimes = remember { LongArray(2) } // [0] = last key change, [1] = 1 once the first load ran
    val state by produceState<Result<T>?>(initialHit?.let { Result.success(it.value) }, attempt, cacheKey) {
        val hit = if (attempt == 0) AppCache.peekScreen<T>(cacheKey) ?: initialHit?.takeIf { !it.isFresh } else null
        if (hit != null && hit.isFresh) {
            value = Result.success(hit.value)
            return@produceState
        }
        if (hit != null) {
            value = Result.success(hit.value)
        } else if (attempt > 0 && value?.isFailure == true) {
            value = null
        }
        if (attempt == 0 && hit == null && keyTimes[1] == 1L) {
            val now = nowMillis()
            val quick = now - keyTimes[0] < 700L
            keyTimes[0] = now
            if (quick) kotlinx.coroutines.delay(350L) // cancelled by the next letter
        }
        keyTimes[1] = 1L
        val fresh = runCatching { load() }
        if (fresh.isSuccess) {
            AppCache.putScreen(cacheKey, fresh.getOrThrow())
            value = fresh
        } else {
            val isSignedOut = (fresh.exceptionOrNull() as? AppException)?.error == AppError.SignedOut
            if (value == null || value?.isFailure == true || isSignedOut) {
                value = fresh
            }
        }
    }
    val r = state
    val signedOut = r?.exceptionOrNull()?.let { (it as? AppException)?.error == AppError.SignedOut } == true
    LaunchedEffect(signedOut) { if (signedOut) onSignedOut() }
    // A page that had to wait fades and rises into place once its figures arrive (owner 2026-12-17);
    // a page shown from the cache appears at once, with no animation.
    val waited = remember(cacheKey) { initialHit == null }
    when {
        r == null -> com.zamzamint.ims.ui.components.PageSkeleton()
        r.isSuccess -> if (waited) {
            val appear = remember(cacheKey) { androidx.compose.animation.core.Animatable(0f) }
            LaunchedEffect(cacheKey) { appear.animateTo(1f, androidx.compose.animation.core.tween(320, easing = androidx.compose.animation.core.FastOutSlowInEasing)) }
            // A Column keeps the content stacked exactly as before (no Box overlap).
            Column(Modifier.graphicsLayer { alpha = appear.value; translationY = (1f - appear.value) * 18.dp.toPx() }) {
                content(r.getOrThrow())
            }
        } else {
            content(r.getOrThrow())
        }
        else -> Column(Modifier.fillMaxSize().padding(32.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
            Text(errorText(r.exceptionOrNull()!!), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
            Spacer(Modifier.height(16.dp))
            InkButton(stringResource(R.string.retry), onClick = { attempt++ })
        }
    }
}

@Composable
private fun PageColumn(
    session: Session,
    title: String,
    subtitle: String,
    onProfile: () -> Unit,
    onSettings: () -> Unit,
    photo: androidx.compose.ui.graphics.ImageBitmap? = null,
    /** False = no title row, no profile / settings icons (the clean CEO home, owner 2026-12-10). */
    showHeader: Boolean = true,
    body: @Composable () -> Unit,
) {
    ImsBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            if (showHeader) ScreenHeader(
                title = title,
                subtitle = subtitle,
                onAvatar = onProfile,
                onSettings = onSettings,
                settingsLabel = stringResource(R.string.settings),
                profileLabel = stringResource(R.string.profile),
                photo = photo,
            )
            if (session.sample) Box(Modifier.padding(start = 20.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            body()
        }
    }
}

// ---------------------------------------------------------------- CEO / Office

enum class CeoArea {
    Investment, Warehouse, Website, Office, Dashboard, Settings, Profile,
    // The office's work, laid out on the home under the hub (owner, 2026-12-08).
    Inbox, Drafts, Proposals, Settlements, Capital, Batches, Support, Updates, Feed, Invites, Companies,
    // "More work" on the clean home (owner 2026-12-10): E-mail, Add new investor, Feed.
    AddInvestor,
    // Document Scanner (owner 2026-12-13): highlighted under the "More work" tiles.
    Scanner,
    // Accounts (owner 2026-12-26): a wide card under the four tiles, above "More work".
    Accounts,

    // CEO Quotations (owner 2026-12-26): a card under the four tiles, before "More work".
    Quotations,

    // The CEO "+" (owner 2026-12-29, CeoQuickSheet.kt): New sale opens the quick-sale form.
    NewSale,
}

@Composable
fun CeoHomeScreen(
    session: Session,
    load: suspend () -> CeoHome,
    onSignedOut: () -> Unit,
    photo: androidx.compose.ui.graphics.ImageBitmap? = null,
    /** The home as last seen on this phone, so the app opens straight onto it (owner 2026-12-17). */
    saved: (() -> CeoHome?)? = null,
    /** The "+" (owner 2026-12-29): a new quotation for this company, in the CEO look. */
    onNewQuotation: (companyId: Long) -> Unit = {},
    onOpen: (CeoArea) -> Unit,
) {
    // The "+" for a new quotation or sale (owner 2026-12-29), the same jobs as the Staff home's "+".
    val showPlus = session.user.showsCeoPlus()
    var quickOpen by remember { mutableStateOf(false) }
    if (quickOpen) {
        CeoQuickSheet(
            session.user,
            onDismiss = { quickOpen = false },
            onNewQuotation = { id -> quickOpen = false; onNewQuotation(id) },
            onNewSale = { quickOpen = false; onOpen(CeoArea.NewSale) },
        )
    }
    val onPlus: (() -> Unit)? = if (showPlus) ({ quickOpen = true }) else null
    // Clean top (owner 2026-12-10): no title, no profile / settings icons; both stay in the More tab.
    PageColumn(session, stringResource(R.string.ceo_title), stringResource(R.string.ceo_subtitle), { onOpen(CeoArea.Profile) }, { onOpen(CeoArea.Settings) }, photo, showHeader = false) {
        Loadable(load, onSignedOut, saved = saved) { home ->
            // No company chips on the Command Center home (owner 2026-12-10): every tile is for all companies.
            Box(Modifier.fillMaxSize()) {
                CeoBody(home, session.user, onOpen, onPlus)
                // Phone: the "+" floats at the bottom right, just above the glass bar (the home has no top bar).
                if (onPlus != null && !com.zamzamint.ims.ui.desktop.isDesktop()) {
                    CeoPlusButton(
                        onPlus,
                        Modifier.align(Alignment.BottomEnd).padding(end = 18.dp, bottom = LocalBarSpace.current + 14.dp),
                    )
                }
            }
        }
    }
}

/** C11: "All" and one chip per company; shown only when the person can open more than one company. */
@Composable
fun CompanyPicker(options: List<CompanyOption>, selected: Long?) {
    if (options.size < 2) return
    Row(
        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        GlassChip(stringResource(R.string.filter_all), selected == null, { CompanyFilter.selected = null })
        options.forEach { option ->
            GlassChip(option.name, selected == option.id, { CompanyFilter.selected = option.id })
        }
    }
}

@Composable
private fun CeoBody(home: CeoHome, user: com.zamzamint.ims.data.AppUser, onOpen: (CeoArea) -> Unit, onPlus: (() -> Unit)?) {
    // Desktop (DESKTOP-WEB-PLAN.md): the tiles at a fixed size beside the home's figures.
    if (com.zamzamint.ims.ui.desktop.isDesktop()) return CeoDeskBody(home, user, onOpen, onPlus)
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(bottom = LocalBarSpace.current)) {
        CeoTiles(home, onOpen)
        // Below the four tiles only "More work" (owner 2026-12-10): no health card, no "Today's work",
        // no "Go to Dashboard", no to-do list. The hub still opens the Business Health page.
        // Accounts (owner 2026-12-26): one wide card, so the four tiles and the hub stay as they are.
        home.accounts?.let { card ->
            Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 18.dp)) {
                com.zamzamint.ims.ui.pages.AccountsHomeCard(card, home.currency) { onOpen(CeoArea.Accounts) }
            }
        }
        val tools = moreWorkTiles(user)
        Column(Modifier.padding(horizontal = 16.dp).graphicsLayer()) {
            // CEO Quotations (owner 2026-12-26, CEO-QUOTATIONS-PLAN.md §3): a card, not a fifth tile, so the
            // four plates and the hub stay as they are. With the Accounts card it goes: Accounts, Quotations, More work.
            home.quotations?.let { q ->
                com.zamzamint.ims.ui.pages.CeoQuotationsCard(q, onOpen = { onOpen(CeoArea.Quotations) })
                Spacer(Modifier.height(18.dp))
            }
            Text(stringResource(R.string.more_office_work), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
            Spacer(Modifier.height(10.dp))
            if (tools.isNotEmpty()) {
                MoreWorkTiles(tools, onOpen)
                Spacer(Modifier.height(14.dp))
            }
            // Document Scanner under E-mail / New investor / Feed (owner 2026-12-13), highlighted.
            com.zamzamint.ims.ui.pages.DocumentScannerHomeCard(onOpen = { onOpen(CeoArea.Scanner) })
        }
        // Room so the last card scrolls clear of the floating "+".
        Spacer(Modifier.height(if (onPlus != null) 84.dp else 24.dp))
    }
}

/**
 * The CEO home on a desktop (DESKTOP-WEB-PLAN.md, owner 2026-12-27): the four tiles and the hub at
 * a fixed size that fits above the fold, and beside them the same figures the home already
 * receives as soft Bento cards (no new figures): investment pool, warehouse, website, office,
 * business health and what is waiting. "More work" and the scanner sit under the tiles.
 */
@Composable
private fun CeoDeskBody(home: CeoHome, user: com.zamzamint.ims.data.AppUser, onOpen: (CeoArea) -> Unit, onPlus: (() -> Unit)?) {
    val wide = com.zamzamint.ims.ui.desktop.deskSplitFits()
    BoxWithConstraints(Modifier.fillMaxSize()) {
        // The tile block is about 2.74 tile widths tall: size it from the window's height so all of it
        // shows without scrolling, never wider than 760 dp.
        val fromHeight = ((maxHeight - 64.dp) / 2.74f) * 2 + 24.dp
        val sideWidth = 420.dp
        val room = if (wide) maxWidth - sideWidth - 56.dp else maxWidth - 32.dp
        val tilesWidth = minOf(fromHeight, 760.dp, room).coerceAtLeast(440.dp)
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            if (wide) {
                Row(
                    Modifier.widthIn(max = com.zamzamint.ims.ui.desktop.DesktopMaxWidth),
                    horizontalArrangement = Arrangement.spacedBy(24.dp),
                    verticalAlignment = Alignment.Top,
                ) {
                    Column(Modifier.width(tilesWidth)) {
                        CeoTiles(home, onOpen)
                        CeoDeskMoreWork(user, onOpen)
                    }
                    Column(Modifier.width(sideWidth).padding(top = 10.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                        CeoDeskFigures(home, onOpen, columns = 2, onPlus = onPlus)
                    }
                }
            } else {
                Column(Modifier.widthIn(max = 760.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                    Box(Modifier.width(tilesWidth).align(Alignment.CenterHorizontally)) { CeoTiles(home, onOpen) }
                    CeoDeskFigures(home, onOpen, columns = 2, onPlus = onPlus)
                    CeoDeskMoreWork(user, onOpen)
                }
            }
            Spacer(Modifier.height(24.dp))
        }
    }
}

/** The desktop home's side column: title, the four tile figures, business health, waiting work. */
@Composable
private fun CeoDeskFigures(home: CeoHome, onOpen: (CeoArea) -> Unit, columns: Int, onPlus: (() -> Unit)? = null) {
    val soon = stringResource(R.string.soon)
    Row(Modifier.fillMaxWidth().padding(horizontal = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            Text(stringResource(R.string.ceo_title), style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, maxLines = 2)
            Text(stringResource(R.string.ceo_subtitle), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1)
        }
        // Desktop: the "+" (owner 2026-12-29) next to the title, as on the Staff desktop home.
        if (onPlus != null) {
            Spacer(Modifier.width(12.dp))
            CeoPlusButton(onPlus, Modifier.handCursor(), size = 48.dp)
        }
    }
    val cards: List<@Composable (Modifier) -> Unit> = listOf(
        { m ->
            com.zamzamint.ims.ui.desktop.DeskKpiCard(CeoIcons.Lock, Pastel.Lime, stringResource(R.string.tile_investment), m, onClick = { onOpen(CeoArea.Investment) }) {
                com.zamzamint.ims.ui.desktop.DeskKpiValue(stringResource(R.string.pool_amount, Money.short(home.investmentPool, home.currency)))
            }
        },
        { m ->
            com.zamzamint.ims.ui.desktop.DeskKpiCard(CeoIcons.Warehouse, Pastel.Sky, stringResource(R.string.tile_warehouse), m, onClick = { onOpen(CeoArea.Warehouse) }) {
                if (home.warehouseInStock == null) {
                    StatusPill(soon, PillTone.Neutral)
                } else {
                    val problems = home.health?.alerts.orEmpty().filter { it.key == "port_overdue" || it.key == "imports_late" }.sumOf { it.count }
                    androidx.compose.foundation.layout.FlowRow(horizontalArrangement = Arrangement.spacedBy(5.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        TileDotPill(stringResource(R.string.in_stock), if (home.warehouseInStock) TileDot.Green else TileDot.Grey)
                        if (problems > 0) TileDotPill(stringResource(R.string.late_pill, problems), TileDot.Red)
                        else TileDotPill(stringResource(R.string.in_transit), if (home.warehouseInTransit == true) TileDot.Amber else TileDot.Grey)
                    }
                }
            }
        },
        { m ->
            com.zamzamint.ims.ui.desktop.DeskKpiCard(CeoIcons.Storefront, Pastel.Lavender, stringResource(R.string.tile_website), m, onClick = { onOpen(CeoArea.Website) }) {
                val online = home.websiteOnline
                if (online == null) StatusPill(soon, PillTone.Neutral)
                else SwitchPill(stringResource(if (online) R.string.online else R.string.offline), online)
            }
        },
        { m ->
            com.zamzamint.ims.ui.desktop.DeskKpiCard(CeoIcons.MeetingRoom, Pastel.Amber, stringResource(R.string.tile_office), m, onClick = { onOpen(CeoArea.Office) }) {
                com.zamzamint.ims.ui.desktop.DeskKpiValue(
                    if (home.officePending > 0) stringResource(R.string.pending_count, home.officePending) else stringResource(R.string.all_done),
                )
            }
        },
    )
    cards.chunked(columns).forEach { row ->
        Row(Modifier.fillMaxWidth().height(androidx.compose.foundation.layout.IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(14.dp)) {
            row.forEach { card -> card(Modifier.weight(1f).fillMaxHeight()) }
            repeat(columns - row.size) { Spacer(Modifier.weight(1f)) }
        }
    }
    // Accounts and Quotations (owner 2026-12-26): the same two cards as on the phone home, same order.
    home.accounts?.let { card ->
        Box(Modifier.handCursorDesk()) { com.zamzamint.ims.ui.pages.AccountsHomeCard(card, home.currency) { onOpen(CeoArea.Accounts) } }
    }
    home.quotations?.let { q ->
        Box(Modifier.handCursorDesk()) { com.zamzamint.ims.ui.pages.CeoQuotationsCard(q, onOpen = { onOpen(CeoArea.Quotations) }) }
    }
    // Business health (the hub's page) and today's sales, as on the health card.
    if (home.health != null) {
        Box(Modifier.handCursorDesk()) { com.zamzamint.ims.ui.pages.HealthCard(home) { onOpen(CeoArea.Dashboard) } }
    }
    // What is waiting for the office, oldest first; a tap opens the office's approvals.
    if (home.todo.isNotEmpty()) {
        BentoCard(Modifier.fillMaxWidth().handCursorDesk(), onClick = { onOpen(CeoArea.Office) }) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PastelBadge(CeoIcons.Checklist, Pastel.Amber, 44.dp)
                Spacer(Modifier.width(12.dp))
                Text(stringResource(R.string.todo_section), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
            }
            Spacer(Modifier.height(10.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                home.todo.take(6).forEach { item ->
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(
                            com.zamzamint.ims.ui.pages.todoLabel(item), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink,
                            maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
                        )
                        Spacer(Modifier.width(8.dp))
                        Box(
                            Modifier.size(width = 36.dp, height = 26.dp).clip(CircleShape).background(if (item.tone == "danger") Ims.Red else Ims.Lime),
                            contentAlignment = Alignment.Center,
                        ) {
                            Text(
                                Money.digits(if (item.count > 99) "99+" else item.count.toString()),
                                color = if (item.tone == "danger") Color.White else Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 13.sp,
                            )
                        }
                    }
                }
            }
        }
    }
}

/** "More office work" and the scanner card on the desktop home, under the tiles. */
@Composable
private fun CeoDeskMoreWork(user: com.zamzamint.ims.data.AppUser, onOpen: (CeoArea) -> Unit) {
    val tools = moreWorkTiles(user)
    Column(Modifier.padding(horizontal = 4.dp)) {
        Text(stringResource(R.string.more_office_work), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
        Spacer(Modifier.height(10.dp))
        if (tools.isNotEmpty()) {
            Box(Modifier.handCursorDesk()) { MoreWorkTiles(tools, onOpen) }
            Spacer(Modifier.height(14.dp))
        }
        Box(Modifier.handCursorDesk()) { com.zamzamint.ims.ui.pages.DocumentScannerHomeCard(onOpen = { onOpen(CeoArea.Scanner) }) }
    }
}

/** A hand cursor over the clickables inside (desktop only). */
@Composable
private fun Modifier.handCursorDesk(): Modifier =
    if (com.zamzamint.ims.ui.desktop.isDesktop()) this.handCursor() else this

/** The four 3D tiles around the "Business Command" hub, as wide as they are given. */
@Composable
private fun CeoTiles(home: CeoHome, onOpen: (CeoArea) -> Unit, modifier: Modifier = Modifier) {
    val soon = stringResource(R.string.soon)
    // Laid out like the owner's image (references/ceo-four-tiles-final.png, 2026-12-10). Everything
    // follows the tile width, so the proportions hold on any phone: tiles almost edge to edge, a
    // narrow channel between the columns, a wider one between the rows, and the hub in the round
    // recess where the four plates meet.
    // Drawn once into its own picture (an offscreen layer) and only moved while the page scrolls: the four
    // 3D slabs, their shadows, the hub and its glow are not drawn again every frame (owner 2026-12-17:
    // "scroll করতে একটু lag"). The picture is the full width with room above and below, so the slabs'
    // soft shadows are never cut at its edge. The web draws on its own canvas, where an offscreen layer
    // would cost more, so it keeps the plain layer.
    Box(
        modifier.fillMaxWidth().graphicsLayer {
            compositingStrategy = if (com.zamzamint.ims.platform.isWeb) androidx.compose.ui.graphics.CompositingStrategy.Auto
            else androidx.compose.ui.graphics.CompositingStrategy.Offscreen
        },
    ) {
    BoxWithConstraints(Modifier.fillMaxWidth().padding(start = 6.dp, end = 6.dp, top = 10.dp, bottom = 22.dp)) {
        val gapX = 12.dp
        val gapY = 12.dp
        val tileWidth = (maxWidth - gapX) / 2
        val topHeight = tileWidth / 0.72f
        val bottomHeight = tileWidth / 0.74f
        val hub = tileWidth * 0.92f
        val recess = tileWidth * 0.37f
        val halfX = gapX / 2
        val halfY = gapY / 2
        Column(verticalArrangement = Arrangement.spacedBy(gapY)) {
            Row(horizontalArrangement = Arrangement.spacedBy(gapX)) {
                CommandTile(
                    stringResource(R.string.tile_investment), TileGlyph.Investment, CeoIcons.Lock,
                    onClick = { onOpen(CeoArea.Investment) }, modifier = Modifier.weight(1f).height(topHeight), art = "ill_investment_safe",
                    awayFromHub = Alignment.Start, hubCorner = 2, hubRadius = recess, gapX = halfX, gapY = halfY, artShare = 0.66f, plateFrom = 0.42f,
                ) { TileLimePill(stringResource(R.string.pool_amount, Money.short(home.investmentPool, home.currency)), true) }
                CommandTile(
                    stringResource(R.string.tile_warehouse), TileGlyph.Warehouse, CeoIcons.Warehouse,
                    onClick = { onOpen(CeoArea.Warehouse) }, modifier = Modifier.weight(1f).height(topHeight), art = "ill_warehouse",
                    awayFromHub = Alignment.End, hubCorner = 3, hubRadius = recess, gapX = halfX, gapY = halfY, artShare = 0.8f, plateFrom = 0.42f,
                ) {
                    if (home.warehouseInStock == null) {
                        StatusPill(soon, PillTone.Neutral)
                    } else {
                        // Late or stuck imports turn the second pill red with a count (CEO-007).
                        val problems = home.health?.alerts.orEmpty().filter { it.key == "port_overdue" || it.key == "imports_late" }.sumOf { it.count }
                        // Two pale pills side by side, centred; they wrap only when a language makes them too wide.
                        androidx.compose.foundation.layout.FlowRow(
                            horizontalArrangement = Arrangement.spacedBy(5.dp, Alignment.CenterHorizontally),
                            verticalArrangement = Arrangement.spacedBy(4.dp),
                        ) {
                            TileDotPill(stringResource(R.string.in_stock), if (home.warehouseInStock) TileDot.Green else TileDot.Grey)
                            if (problems > 0) TileDotPill(stringResource(R.string.late_pill, problems), TileDot.Red)
                            else TileDotPill(stringResource(R.string.in_transit), if (home.warehouseInTransit == true) TileDot.Amber else TileDot.Grey)
                        }
                    }
                }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(gapX)) {
                CommandTile(
                    stringResource(R.string.tile_website), TileGlyph.Website, CeoIcons.Storefront,
                    onClick = { onOpen(CeoArea.Website) }, modifier = Modifier.weight(1f).height(bottomHeight), art = "ill_website_store",
                    awayFromHub = Alignment.Start, hubCorner = 1, hubRadius = recess, gapX = halfX, gapY = halfY, artShare = 0.7f,
                ) {
                    val online = home.websiteOnline
                    if (online == null) StatusPill(soon, PillTone.Neutral)
                    // The black ONLINE pill with the lime switch, as in the owner's image. It only shows the
                    // state: a tap opens the Website page like the rest of the tile (the page only reads, CEO-019).
                    else SwitchPill(stringResource(if (online) R.string.online else R.string.offline), online)
                }
                CommandTile(
                    stringResource(R.string.tile_office), TileGlyph.Office, CeoIcons.MeetingRoom,
                    onClick = { onOpen(CeoArea.Office) }, modifier = Modifier.weight(1f).height(bottomHeight), art = "ill_office_room",
                    awayFromHub = Alignment.End, hubCorner = 0, hubRadius = recess, gapX = halfX, gapY = halfY, artShare = 0.72f,
                ) {
                    TileLimePill(
                        if (home.officePending > 0) stringResource(R.string.pending_count, home.officePending) else stringResource(R.string.all_done),
                        home.officePending > 0,
                    )
                }
            }
        }
        // The hub sits where the four plates meet (the rows differ in height, so it is placed, not centred);
        // its lime light runs round the ring and out along the lower plates' edges.
        HubGlow(
            Modifier.matchParentSize(),
            hubCenter = androidx.compose.ui.unit.DpOffset(maxWidth / 2, topHeight + halfY),
            recess = recess, gapX = halfX, gapY = halfY, reach = tileWidth * 0.16f,
        )
        CommandHub(
            stringResource(R.string.hub_line1), stringResource(R.string.hub_line2), size = hub, onClick = { onOpen(CeoArea.Dashboard) },
            modifier = Modifier.align(Alignment.TopCenter).offset(y = topHeight + halfY - hub / 2),
        )
    }
    }
}

private enum class TileDot(val dot: androidx.compose.ui.graphics.Color, val bg: androidx.compose.ui.graphics.Color) {
    Green(Ims.Green, androidx.compose.ui.graphics.Color(0xFFEAF8CF)),
    Amber(Ims.Amber, androidx.compose.ui.graphics.Color(0xFFFFF3C9)),
    Red(Ims.Red, Ims.RedSoft),
    Grey(Ims.TextMuted, Ims.SurfaceDim),
}

/** The lime pill of the Investment and Office tiles ("50K Pool", "3 Pending"), sized as in the owner's image; grey when [lime] is false. */
@Composable
private fun TileLimePill(text: String, lime: Boolean) {
    Box(
        Modifier
            .shadow(if (lime) 6.dp else 1.dp, CircleShape, ambientColor = Ims.Lime, spotColor = Ims.Lime)
            .clip(CircleShape)
            .background(
                if (lime) androidx.compose.ui.graphics.Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime))
                else androidx.compose.ui.graphics.Brush.verticalGradient(listOf(Ims.Surface, Ims.SurfaceDim)),
            )
            .padding(horizontal = 16.dp, vertical = 5.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 14.sp, maxLines = 1)
    }
}

/** The small pale pill with a coloured dot on the Warehouse tile (In-Stock / In-Transit), as in the owner's image. */
@Composable
private fun TileDotPill(text: String, tone: TileDot) {
    Row(
        Modifier.clip(CircleShape).background(tone.bg).padding(horizontal = 7.dp, vertical = 3.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(6.dp).clip(CircleShape).background(tone.dot))
        Spacer(Modifier.width(4.dp))
        Text(text, color = Ims.Ink, fontWeight = FontWeight.SemiBold, fontSize = 10.sp, maxLines = 1)
    }
}

private data class MoreWorkTile(val area: CeoArea, val title: org.jetbrains.compose.resources.StringResource, val icon: ImageVector, val tone: Pastel)

/**
 * The three "More work" tiles, each shown only when the person may open its page (the same
 * permission the server checks): the inbox needs crm.view, a new investor investments.manage,
 * the feed ims.feed.write or ims.feed.moderate.
 */
@Composable
private fun moreWorkTiles(user: com.zamzamint.ims.data.AppUser): List<MoreWorkTile> = listOfNotNull(
    MoreWorkTile(CeoArea.Inbox, R.string.home_tile_email, CeoIcons.Email, Pastel.Sky).takeIf { user.hasPermission("crm.view") },
    MoreWorkTile(CeoArea.AddInvestor, R.string.home_tile_add_investor, CeoIcons.PersonAdd, Pastel.Lime).takeIf { user.hasPermission("investments.manage") },
    MoreWorkTile(CeoArea.Feed, R.string.feed_title, CeoIcons.DynamicFeed, Pastel.Lavender)
        .takeIf { user.hasPermission("ims.feed.write") || user.hasPermission("ims.feed.moderate") },
)

/** One row of up to three Soft Bento icon tiles: big pastel icon, short label. Empty slots keep the tile size. */
@Composable
private fun MoreWorkTiles(tools: List<MoreWorkTile>, onOpen: (CeoArea) -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        tools.forEach { tool ->
            BentoCard(Modifier.weight(1f), onClick = { onOpen(tool.area) }, padding = PaddingValues(horizontal = 8.dp, vertical = 18.dp)) {
                Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                    PastelBadge(tool.icon, tool.tone, 58.dp)
                    Spacer(Modifier.height(10.dp))
                    Text(
                        stringResource(tool.title), style = MaterialTheme.typography.titleSmall, color = Ims.Ink, fontWeight = FontWeight.Bold,
                        maxLines = 2, minLines = 2, overflow = TextOverflow.Ellipsis, textAlign = androidx.compose.ui.text.style.TextAlign.Center,
                    )
                }
            }
        }
        repeat(3 - tools.size) { Spacer(Modifier.weight(1f)) }
    }
}

enum class InvestmentArea { Groups, Investors, Projects, Profit, Documents, Settings, Profile, RunningGroups, RunningProjects, Companies }

@Composable
fun InvestmentCenterScreen(
    session: Session,
    load: suspend () -> InvestmentCenter,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    photo: androidx.compose.ui.graphics.ImageBitmap? = null,
    loadGroups: suspend () -> List<com.zamzamint.ims.data.GroupRow> = { emptyList() },
    onOpenGroup: (com.zamzamint.ims.data.GroupRow) -> Unit = {},
    onOpenProject: (com.zamzamint.ims.data.GroupRow, com.zamzamint.ims.data.GroupProjectLine) -> Unit = { _, _ -> },
    onOpen: (InvestmentArea) -> Unit,
) {
    // The Overview's groups load on their own: if they fail, the money and tiles still show.
    val groups by produceState<List<com.zamzamint.ims.data.GroupRow>?>(null) {
        value = try { loadGroups() } catch (e: kotlin.coroutines.cancellation.CancellationException) { throw e } catch (e: Exception) { emptyList() }
    }
    // No fixed "Investment Center" title bar on top (owner 2026-12-11): the page starts with the back row,
    // like the clean CEO home; profile and settings stay in the More tab.
    PageColumn(session, stringResource(R.string.investment_center_title), stringResource(R.string.investment_center_subtitle), { onOpen(InvestmentArea.Profile) }, { onOpen(InvestmentArea.Settings) }, photo, showHeader = false) {
        Loadable(load, onSignedOut) { data ->
            Column {
                InvestmentBody(data, groups, onBack, onOpenGroup, onOpenProject, onOpen)
            }
        }
    }
}

@Composable
private fun InvestmentBody(
    data: InvestmentCenter,
    groups: List<com.zamzamint.ims.data.GroupRow>?,
    onBack: () -> Unit,
    onOpenGroup: (com.zamzamint.ims.data.GroupRow) -> Unit,
    onOpenProject: (com.zamzamint.ims.data.GroupRow, com.zamzamint.ims.data.GroupProjectLine) -> Unit,
    onOpen: (InvestmentArea) -> Unit,
) {
    // Desktop (DESKTOP-WEB-PLAN.md): the money and the timeline on the left, the way in to each part on the right.
    if (com.zamzamint.ims.ui.desktop.isDesktop()) return InvestmentDeskBody(data, groups, onBack, onOpenGroup, onOpenProject, onOpen)
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, bottom = LocalBarSpace.current)) {
        // Documents & agreements are a small icon now (owner, 2026-12-08): groups and investors come first.
        Row(Modifier.fillMaxWidth().padding(top = 6.dp, bottom = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            // Back at the top as on every inner page (CEO-024).
            GlassIconButton(CeoIcons.ArrowBack, stringResource(R.string.back), onBack, size = 40.dp)
            Spacer(Modifier.width(10.dp))
            Text(stringResource(R.string.investment_money_title), style = MaterialTheme.typography.titleMedium, color = Ims.TextMuted, modifier = Modifier.weight(1f))
            Text(stringResource(R.string.tile_documents), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
            Spacer(Modifier.width(8.dp))
            GlassIconButton(CeoIcons.Description, stringResource(R.string.tile_documents_agreements), { onOpen(InvestmentArea.Documents) }, size = 40.dp)
        }
        // The money card first, small and compact (owner 2026-12-13), in taka only (owner 2026-12-11).
        (data.totals.firstOrNull { it.currency == "BDT" } ?: data.totals.firstOrNull())?.let { t ->
            CapitalCard(t, onOpen)
            Spacer(Modifier.height(14.dp))
        }
        // Then the Overview timeline (owner 2026-12-11), whose filter chips now carry the running counts
        // with icons — the separate "Running groups / Running projects" tiles are gone (owner 2026-12-13).
        if (!groups.isNullOrEmpty()) {
            com.zamzamint.ims.ui.pages.InvestmentOverview(groups, onOpenGroup, onOpenProject, onOpenAll = { onOpen(InvestmentArea.Groups) })
            Spacer(Modifier.height(16.dp))
        }
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            MiniTile(stringResource(R.string.groups_title), CeoIcons.Workspaces, Modifier.weight(1f), { onOpen(InvestmentArea.Groups) }, "ill_my_projects") {}
            MiniTile(stringResource(R.string.tile_investors), CeoIcons.Groups, Modifier.weight(1f), { onOpen(InvestmentArea.Investors) }, "ill_investors_people") {}
        }
        Spacer(Modifier.height(12.dp))
        com.zamzamint.ims.ui.components.SoftListRow(
            CeoIcons.Payments, Pastel.Lime, stringResource(R.string.tile_profit_distribution),
            subtitle = stringResource(R.string.investment_profit_note), onClick = { onOpen(InvestmentArea.Profit) },
        )
        Spacer(Modifier.height(10.dp))
        com.zamzamint.ims.ui.components.SoftListRow(
            CeoIcons.Work, Pastel.Sky, stringResource(R.string.projects_all),
            subtitle = stringResource(R.string.projects_all_note), onClick = { onOpen(InvestmentArea.Projects) },
        )
        if (data.companies.size > 1) {
            Spacer(Modifier.height(18.dp))
            Text(stringResource(R.string.companies_title), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
            Spacer(Modifier.height(8.dp))
            SoftCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    data.companies.forEach { c ->
                        // A company opens its own board with what is waiting (CEO-016).
                        Row(Modifier.fillMaxWidth().pressable { onOpen(InvestmentArea.Companies) }, verticalAlignment = Alignment.CenterVertically) {
                            Icon(CeoIcons.Business, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(22.dp))
                            Spacer(Modifier.width(10.dp))
                            Column(Modifier.weight(1f)) {
                                Text(c.name, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                // Taka only on this page (owner 2026-12-11): no dollar figure here either.
                                if (c.currency == "BDT") Text(Money.full(c.capitalAtWork, c.currency), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                            }
                            if (c.waiting > 0) StatusPill(stringResource(R.string.waiting_count, c.waiting), PillTone.Amber)
                            Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
                        }
                    }
                }
            }
        }
        Spacer(Modifier.height(20.dp))
        // A soft pill, not a bare word, at the end of the page (DESIGN.md §9 rule 4).
        com.zamzamint.ims.ui.components.TintPillButton(stringResource(R.string.back), onBack, Modifier.align(Alignment.CenterHorizontally), tone = com.zamzamint.ims.ui.components.Pastel.Neutral)
        Spacer(Modifier.height(24.dp))
    }
}

/**
 * The Investment Center on a desktop: the same parts as on the phone, laid out in two columns —
 * the money card (its four figures in one row) and the Overview timeline on the left; groups,
 * investors, profit distribution, projects and the companies on the right.
 */
@Composable
private fun InvestmentDeskBody(
    data: InvestmentCenter,
    groups: List<com.zamzamint.ims.data.GroupRow>?,
    onBack: () -> Unit,
    onOpenGroup: (com.zamzamint.ims.data.GroupRow) -> Unit,
    onOpenProject: (com.zamzamint.ims.data.GroupRow, com.zamzamint.ims.data.GroupProjectLine) -> Unit,
    onOpen: (InvestmentArea) -> Unit,
) {
    val wide = com.zamzamint.ims.ui.desktop.deskSplitFits()
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp)) {
        Row(Modifier.fillMaxWidth().padding(top = 10.dp, bottom = 12.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.handCursor()) { GlassIconButton(CeoIcons.ArrowBack, stringResource(R.string.back), onBack, size = 44.dp) }
            Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.investment_center_title), style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, maxLines = 1)
                Text(stringResource(R.string.investment_money_title), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1)
            }
            com.zamzamint.ims.ui.components.TintPillButton(
                stringResource(R.string.tile_documents_agreements), { onOpen(InvestmentArea.Documents) }, Modifier.handCursor(), tone = Pastel.Neutral,
            )
        }
        val main: @Composable androidx.compose.foundation.layout.ColumnScope.() -> Unit = {
            (data.totals.firstOrNull { it.currency == "BDT" } ?: data.totals.firstOrNull())?.let { t -> CapitalDeskCard(t, onOpen) }
            if (!groups.isNullOrEmpty()) {
                com.zamzamint.ims.ui.pages.InvestmentOverview(groups, onOpenGroup, onOpenProject, onOpenAll = { onOpen(InvestmentArea.Groups) })
            }
        }
        val side: @Composable androidx.compose.foundation.layout.ColumnScope.() -> Unit = {
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                MiniTile(stringResource(R.string.groups_title), CeoIcons.Workspaces, Modifier.weight(1f).handCursor(), { onOpen(InvestmentArea.Groups) }, "ill_my_projects") {}
                MiniTile(stringResource(R.string.tile_investors), CeoIcons.Groups, Modifier.weight(1f).handCursor(), { onOpen(InvestmentArea.Investors) }, "ill_investors_people") {}
            }
            com.zamzamint.ims.ui.components.SoftListRow(
                CeoIcons.Payments, Pastel.Lime, stringResource(R.string.tile_profit_distribution), Modifier.handCursor(),
                subtitle = stringResource(R.string.investment_profit_note), onClick = { onOpen(InvestmentArea.Profit) },
            )
            com.zamzamint.ims.ui.components.SoftListRow(
                CeoIcons.Work, Pastel.Sky, stringResource(R.string.projects_all), Modifier.handCursor(),
                subtitle = stringResource(R.string.projects_all_note), onClick = { onOpen(InvestmentArea.Projects) },
            )
            if (data.companies.size > 1) {
                Text(stringResource(R.string.companies_title), style = MaterialTheme.typography.titleLarge, color = Ims.Ink, modifier = Modifier.padding(top = 4.dp))
                SoftCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        data.companies.forEach { c ->
                            Row(Modifier.fillMaxWidth().handCursor().pressable { onOpen(InvestmentArea.Companies) }, verticalAlignment = Alignment.CenterVertically) {
                                Icon(CeoIcons.Business, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(22.dp))
                                Spacer(Modifier.width(10.dp))
                                Column(Modifier.weight(1f)) {
                                    Text(c.name, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                    if (c.currency == "BDT") Text(Money.full(c.capitalAtWork, c.currency), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                                }
                                if (c.waiting > 0) StatusPill(stringResource(R.string.waiting_count, c.waiting), PillTone.Amber)
                                Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
                            }
                        }
                    }
                }
            }
        }
        if (wide) {
            com.zamzamint.ims.ui.desktop.DeskSplit(sideWidth = 400.dp, main = main, side = side)
        } else {
            Column(verticalArrangement = Arrangement.spacedBy(14.dp)) { main(); side() }
        }
        Spacer(Modifier.height(28.dp))
    }
}

/** The money card on a desktop: capital at work with its share bar, then the four figures in one row. */
@Composable
private fun CapitalDeskCard(t: com.zamzamint.ims.data.CurrencyTotals, onOpen: (InvestmentArea) -> Unit) {
    val atWork = t.capitalAtWork.toBigDecimalOrNull() ?: com.zamzamint.ims.platform.DecimalZero
    val invested = t.invested.toBigDecimalOrNull() ?: com.zamzamint.ims.platform.DecimalZero
    val share = if (invested.signum() > 0) (atWork.toFloat() / invested.toFloat()).coerceIn(0f, 1f) else 0f
    SoftCard(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                IllustrationPuck(CeoIcons.Lock, size = 64.dp, art = "ill_investment_safe")
                Spacer(Modifier.width(16.dp))
                Column(Modifier.weight(1f)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(R.string.capital_at_work), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                        Spacer(Modifier.width(4.dp))
                        com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.investment_totals_info), size = 24.dp)
                    }
                    Text(Money.full(t.capitalAtWork, t.currency), fontSize = 30.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    if (invested.signum() > 0) {
                        Spacer(Modifier.height(6.dp))
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Box(Modifier.weight(1f).height(8.dp).clip(CircleShape).background(Ims.LimeSoft)) {
                                Box(Modifier.fillMaxWidth(share).fillMaxHeight().clip(CircleShape).background(Ims.Lime))
                            }
                            Spacer(Modifier.width(10.dp))
                            Text(stringResource(R.string.capital_share_at_work, (share * 100).toInt()), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted, maxLines = 1)
                        }
                    }
                }
            }
            Row(Modifier.height(androidx.compose.foundation.layout.IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                MoneyTile(CeoIcons.Savings, Pastel.Lime, stringResource(R.string.total_invested), Money.short(t.invested, t.currency), null, Modifier.weight(1f).fillMaxHeight().handCursor()) { onOpen(InvestmentArea.Projects) }
                MoneyTile(CeoIcons.AccountBalanceWallet, Pastel.Sky, stringResource(R.string.received_this_month), Money.short(t.receivedThisMonth, t.currency), null, Modifier.weight(1f).fillMaxHeight(), null)
                MoneyTile(CeoIcons.Payments, Pastel.Lime, stringResource(R.string.profit_paid_this_month), Money.short(t.profitPaidThisMonth, t.currency), null, Modifier.weight(1f).fillMaxHeight().handCursor()) { onOpen(InvestmentArea.Profit) }
                MoneyTile(CeoIcons.Checklist, Pastel.Amber, stringResource(R.string.payouts_due), Money.short(t.payoutsDue, t.currency), stringResource(R.string.payouts_due_count, t.payoutsDueCount), Modifier.weight(1f).fillMaxHeight().handCursor()) { onOpen(InvestmentArea.Profit) }
            }
        }
    }
}

/**
 * The one money card of the Investment Center, in taka (owner 2026-12-11): capital at work in big
 * figures, how much of all money invested is working now, then four soft tiles. Profit paid and
 * payouts due open Profit distribution; total invested opens the projects.
 */
@Composable
private fun CapitalCard(t: com.zamzamint.ims.data.CurrencyTotals, onOpen: (InvestmentArea) -> Unit) {
    val atWork = t.capitalAtWork.toBigDecimalOrNull() ?: com.zamzamint.ims.platform.DecimalZero
    val invested = t.invested.toBigDecimalOrNull() ?: com.zamzamint.ims.platform.DecimalZero
    val share = if (invested.signum() > 0) (atWork.toFloat() / invested.toFloat()).coerceIn(0f, 1f) else 0f
    // Compact (owner 2026-12-13): one line for the capital at work with its share bar, then the four
    // figures as small cells in a 2 × 2 grid — the whole card fits the top of the page.
    SoftCard(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    // What each total means (CEO-001): the same figure as the Home tile, explained.
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(R.string.capital_at_work), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                        Spacer(Modifier.width(4.dp))
                        com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.investment_totals_info), size = 24.dp)
                    }
                    Text(Money.full(t.capitalAtWork, t.currency), fontSize = 24.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                IllustrationPuck(CeoIcons.Lock, size = 52.dp, art = "ill_investment_safe")
            }
            if (invested.signum() > 0) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Box(Modifier.weight(1f).height(8.dp).clip(CircleShape).background(Ims.LimeSoft)) {
                        Box(Modifier.fillMaxWidth(share).fillMaxHeight().clip(CircleShape).background(Ims.Lime))
                    }
                    Spacer(Modifier.width(8.dp))
                    Text(stringResource(R.string.capital_share_at_work, (share * 100).toInt()), style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted, maxLines = 1)
                }
            }
            Row(Modifier.height(androidx.compose.foundation.layout.IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                MoneyTile(CeoIcons.Savings, Pastel.Lime, stringResource(R.string.total_invested), Money.short(t.invested, t.currency), null, Modifier.weight(1f).fillMaxHeight()) { onOpen(InvestmentArea.Projects) }
                MoneyTile(CeoIcons.AccountBalanceWallet, Pastel.Sky, stringResource(R.string.received_this_month), Money.short(t.receivedThisMonth, t.currency), null, Modifier.weight(1f).fillMaxHeight(), null)
            }
            Row(Modifier.height(androidx.compose.foundation.layout.IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                MoneyTile(CeoIcons.Payments, Pastel.Lime, stringResource(R.string.profit_paid_this_month), Money.short(t.profitPaidThisMonth, t.currency), null, Modifier.weight(1f).fillMaxHeight()) { onOpen(InvestmentArea.Profit) }
                MoneyTile(CeoIcons.Checklist, Pastel.Amber, stringResource(R.string.payouts_due), Money.short(t.payoutsDue, t.currency), stringResource(R.string.payouts_due_count, t.payoutsDueCount), Modifier.weight(1f).fillMaxHeight()) { onOpen(InvestmentArea.Profit) }
            }
        }
    }
}

/** One small money cell of the compact card: a tiny icon beside its name, the figure underneath. */
@Composable
private fun MoneyTile(icon: ImageVector, tone: Pastel, label: String, value: String, note: String?, modifier: Modifier, onClick: (() -> Unit)?) {
    Column(
        modifier.clip(RoundedCornerShape(16.dp)).background(Color.White.copy(alpha = 0.85f))
            .border(1.dp, Ims.LimeSoft, RoundedCornerShape(16.dp))
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = 10.dp, vertical = 8.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(24.dp).clip(CircleShape).background(tone.bg), contentAlignment = Alignment.Center) {
                Icon(icon.ceoSized(14.dp), contentDescription = null, tint = tone.fg, modifier = Modifier.size(14.dp))
            }
            Spacer(Modifier.width(6.dp))
            Text(label, style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.height(4.dp))
        Text(value, style = MaterialTheme.typography.titleSmall, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (note != null) Text(note, style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted, maxLines = 1)
    }
}

// ---------------------------------------------------------------- Investor

enum class InvestorArea { Projects, ProfitHistory, Documents, Statement, Settings, Profile, Requests, Businesses, Support, Account, Feed, Kyc, Agreements }

/**
 * Investor Home in the approved Soft Minimalist + Bento Grid + Subtle Liquid
 * Glass style (docs/mobile-app/DESIGN.md §9): pastel-lime mist top wash,
 * highlight Bento summary card with white pill CTA, 2-column profit KPIs, and
 * a calm 2-column Bento grid for every investor portal area.
 */
@Composable
fun InvestorHomeScreen(session: Session, load: suspend () -> InvestorHome, onSignedOut: () -> Unit, photo: androidx.compose.ui.graphics.ImageBitmap? = null, onOpen: (InvestorArea) -> Unit) {
    SoftBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            Row(
                Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(Modifier.pressable { onOpen(InvestorArea.Profile) }) {
                    LimeAvatar(session.user.name, size = 46.dp, photo = photo)
                }
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(
                        stringResource(R.string.investor_title),
                        style = MaterialTheme.typography.headlineSmall,
                        fontWeight = FontWeight.ExtraBold,
                        color = Ims.Ink,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                    Text(
                        session.user.name.ifBlank { stringResource(R.string.investor_subtitle) },
                        style = MaterialTheme.typography.bodyMedium,
                        color = Ims.TextMuted,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                }
                GlassIconButton(CeoIcons.Settings, stringResource(R.string.settings), { onOpen(InvestorArea.Settings) })
            }
            if (session.sample) {
                Box(Modifier.padding(start = 16.dp, bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            }
            Loadable(load, onSignedOut) { home -> InvestorBody(home, onOpen) }
        }
    }
}

private data class InvestorGridTile(
    val area: InvestorArea,
    val titleRes: org.jetbrains.compose.resources.StringResource,
    val icon: ImageVector,
    val tone: Pastel,
    val badge: String? = null,
    val badgeTone: PillTone = PillTone.Neutral,
)

@Composable
private fun InvestorBody(home: InvestorHome, onOpen: (InvestorArea) -> Unit) {
    val tiles = listOf(
        InvestorGridTile(InvestorArea.Projects, R.string.tile_my_projects, CeoIcons.Work, Pastel.Lime, stringResource(R.string.active_count, home.activeProjects), PillTone.Lime),
        InvestorGridTile(InvestorArea.ProfitHistory, R.string.tile_profit_history, CeoIcons.TrendingUp, Pastel.Mint, stringResource(R.string.last_paid), PillTone.Amber),
        InvestorGridTile(InvestorArea.Feed, R.string.feed_title, CeoIcons.DynamicFeed, Pastel.Peach),
        InvestorGridTile(InvestorArea.Requests, R.string.my_requests_title, CeoIcons.Forum, Pastel.Sky, stringResource(R.string.request_new), PillTone.Lime),
        InvestorGridTile(InvestorArea.Documents, R.string.tile_documents, CeoIcons.Description, Pastel.Lavender, stringResource(R.string.download), PillTone.Neutral),
        InvestorGridTile(InvestorArea.Agreements, R.string.home_tile_agreements, CeoIcons.FactCheck, Pastel.Amber),
        InvestorGridTile(InvestorArea.Kyc, R.string.home_tile_kyc, CeoIcons.VerifiedUser, Pastel.Mint),
        InvestorGridTile(InvestorArea.Support, R.string.my_support_title, CeoIcons.SupportAgent, Pastel.Sky),
        InvestorGridTile(InvestorArea.Businesses, R.string.my_businesses_title, CeoIcons.Business, Pastel.Lavender),
        InvestorGridTile(InvestorArea.Account, R.string.my_account_title, CeoIcons.Badge, Pastel.Neutral),
    )

    Column(
        Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp + LocalBarSpace.current),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        // Hero pastel-lime Bento summary card (capital at work + status + statement CTA)
        LimeHighlightCard(Modifier.fillMaxWidth(), padding = PaddingValues(18.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    StatusPill(
                        stringResource(if (home.active) R.string.status_active else R.string.offline),
                        if (home.active) PillTone.Lime else PillTone.Neutral,
                        dot = true,
                    )
                    Spacer(Modifier.height(2.dp))
                    Text(
                        stringResource(R.string.invested_amount),
                        style = MaterialTheme.typography.bodyMedium,
                        fontWeight = FontWeight.SemiBold,
                        color = Ims.Ink.copy(alpha = 0.78f),
                    )
                    Text(
                        Money.full(home.capitalAtWork, home.currency),
                        fontSize = 28.sp,
                        fontWeight = FontWeight.ExtraBold,
                        color = Ims.Ink,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                    Spacer(Modifier.height(6.dp))
                    WhitePillButton(
                        stringResource(R.string.view_full_statement),
                        onClick = { onOpen(InvestorArea.Statement) },
                    )
                }
                val artId = illustrationId("ill_investor_vault")
                if (artId != null) {
                    Spacer(Modifier.width(8.dp))
                    Image(painterResource(artId), contentDescription = null, modifier = Modifier.size(88.dp))
                }
            }
        }

        // Profit Bento row: received & pending (only real fields from InvestorHome)
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            InvestorMoneyTile(
                label = stringResource(R.string.profit_received),
                value = "+" + Money.full(home.profitReceived, home.currency),
                valueColor = Ims.LimeDeep,
                icon = CeoIcons.ShowChart,
                tone = Pastel.Mint,
                onClick = { onOpen(InvestorArea.ProfitHistory) },
                modifier = Modifier.weight(1f),
            )
            InvestorMoneyTile(
                label = stringResource(R.string.profit_pending),
                value = Money.full(home.profitPending, home.currency),
                valueColor = Ims.Ink,
                icon = CeoIcons.AccountBalanceWallet,
                tone = Pastel.Amber,
                onClick = { onOpen(InvestorArea.ProfitHistory) },
                modifier = Modifier.weight(1f),
            )
        }

        // 2-column Soft Bento Grid for all portal areas
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            tiles.chunked(2).forEach { pair ->
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    pair.forEach { tile ->
                        InvestorBentoTile(
                            tile = tile,
                            onClick = { onOpen(tile.area) },
                            modifier = Modifier.weight(1f),
                        )
                    }
                    if (pair.size == 1) Spacer(Modifier.weight(1f))
                }
            }
        }
    }
}

@Composable
private fun InvestorMoneyTile(
    label: String,
    value: String,
    valueColor: androidx.compose.ui.graphics.Color,
    icon: ImageVector,
    tone: Pastel,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    BentoCard(modifier, onClick = onClick, padding = PaddingValues(14.dp)) {
        PastelBadge(icon, tone, 40.dp)
        Spacer(Modifier.height(10.dp))
        Text(label, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Spacer(Modifier.height(2.dp))
        Text(value, fontSize = 18.sp, fontWeight = FontWeight.ExtraBold, color = valueColor, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun InvestorBentoTile(tile: InvestorGridTile, onClick: () -> Unit, modifier: Modifier = Modifier) {
    BentoCard(modifier, onClick = onClick, padding = PaddingValues(14.dp)) {
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
            PastelBadge(tile.icon, tile.tone, 42.dp)
            Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
        }
        Spacer(Modifier.height(12.dp))
        Text(
            stringResource(tile.titleRes),
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold,
            color = Ims.Ink,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
        if (tile.badge != null) {
            Spacer(Modifier.height(6.dp))
            StatusPill(tile.badge, tile.badgeTone, compact = true)
        }
    }
}

@Composable
private fun MiniTile(title: String, icon: ImageVector, modifier: Modifier, onClick: () -> Unit, art: String? = null, pill: @Composable () -> Unit) {
    SoftCard(modifier.pressable(onClick)) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
            IllustrationPuck(icon, size = 52.dp, art = art)
            Text(title, style = MaterialTheme.typography.labelMedium, color = Ims.Ink, minLines = 2, maxLines = 2, textAlign = androidx.compose.ui.text.style.TextAlign.Center)
            pill()
        }
    }
}

@Composable
fun ComingSoonScreen(title: String, onBack: () -> Unit) {
    ImsBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
            CommandHub(stringResource(R.string.hub_line1), stringResource(R.string.hub_line2))
            Spacer(Modifier.height(20.dp))
            Text(title, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink)
            Spacer(Modifier.height(6.dp))
            Text(stringResource(R.string.coming_soon), style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
            Spacer(Modifier.height(24.dp))
            com.zamzamint.ims.ui.components.TintPillButton(stringResource(R.string.back), onBack, tone = com.zamzamint.ims.ui.components.Pastel.Neutral)
        }
    }
}
