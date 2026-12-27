package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.desktop.DesktopGrid
import com.zamzamint.ims.ui.desktop.DesktopNarrow
import com.zamzamint.ims.ui.desktop.DesktopSplit
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.components.CeoIconSet
import com.zamzamint.ims.ui.components.ceoIconSet
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Article
import androidx.compose.material.icons.rounded.CalendarMonth
import androidx.compose.material.icons.rounded.Comment
import androidx.compose.material.icons.rounded.ContactPhone
import androidx.compose.material.icons.rounded.EditNote
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.MoreHoriz
import androidx.compose.material.icons.rounded.PhotoLibrary
import androidx.compose.material.icons.rounded.Settings
import androidx.compose.material.icons.rounded.TableChart
import androidx.compose.material.icons.rounded.Warning
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshots.SnapshotStateList
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.AppUser
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.OkMessage
import com.zamzamint.ims.data.Photo
import com.zamzamint.ims.data.ProductRow
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.WebCommentList
import com.zamzamint.ims.data.WebCommentRow
import com.zamzamint.ims.data.WebContactRequest
import com.zamzamint.ims.data.WebContentItemResponse
import com.zamzamint.ims.data.WebContentList
import com.zamzamint.ims.data.WebContentType
import com.zamzamint.ims.data.WebContentTypes
import com.zamzamint.ims.data.WebField
import com.zamzamint.ims.data.WebFormList
import com.zamzamint.ims.data.WebFormRow
import com.zamzamint.ims.data.WebLeadDetail
import com.zamzamint.ims.data.WebLeadList
import com.zamzamint.ims.data.WebLeadRow
import com.zamzamint.ims.data.WebNewSheetRequest
import com.zamzamint.ims.data.WebOption
import com.zamzamint.ims.data.WebSettingsResponse
import com.zamzamint.ims.data.WebSheet
import com.zamzamint.ims.data.WebSheetList
import com.zamzamint.ims.data.WebStockCompany
import com.zamzamint.ims.data.WebStockRequest
import com.zamzamint.ims.data.WebStockResponse
import com.zamzamint.ims.data.flag
import com.zamzamint.ims.data.long
import com.zamzamint.ims.data.plain
import com.zamzamint.ims.data.text
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.NewPill
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.PhoneActions
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSearchField
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.jsonArray
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.put
import com.zamzamint.ims.platform.nowMillis

/*
 * Website-admin move, step 4 (docs/website-admin-move/PLAN.md): the "Websites" work on the
 * app. The Website page (O21) lists the tools the person may open; each tool is the web's
 * own screen in small (same permissions, same rules, the server decides everything):
 * leads, unfinished forms, stock desk, blog comments, website content, the Next.js site's
 * settings and staff sheets. The app adds nothing up and keeps no rule of its own.
 */

// ================================================================ the tools on the Website page

/**
 * The website tools, each shown only to someone with the web's permission for it. The owner's three main ones
 * (2026-12-12: products, blog posts, the leads / contact messages, and the gallery) come first; the rest sit under "More".
 */
enum class WebTool(val route: String, val title: org.jetbrains.compose.resources.StringResource, private val pick: CeoIconSet.() -> ImageVector, val tone: Pastel, val main: Boolean = false, val hint: org.jetbrains.compose.resources.StringResource = R.string.web_hint_more) {
    Products("products", R.string.web_products, { Inventory2 }, Pastel.Mint, main = true, hint = R.string.web_hint_products),
    Blog("web/content/blog_posts", R.string.web_blog, { Article }, Pastel.Lavender, main = true, hint = R.string.web_hint_blog),
    Leads("web/leads", R.string.web_leads, { ContactPhone }, Pastel.Sky, main = true, hint = R.string.web_hint_leads),
    // Tasneem's gallery of installations is kept as Projects in the ERP (tasneem-mapping.md): one picture or video each.
    Gallery("web/content/projects", R.string.web_gallery, { PhotoLibrary }, Pastel.Peach, main = true, hint = R.string.web_hint_gallery),
    Forms("web/forms", R.string.web_forms, { EditNote }, Pastel.Peach),
    Stock("web/stock", R.string.web_stock, { Inventory2 }, Pastel.Mint),
    Comments("web/comments", R.string.web_comments, { Comment }, Pastel.Sky),
    Content("web/content", R.string.web_content, { Article }, Pastel.Lavender),
    Settings("web/settings", R.string.web_settings, { Settings }, Pastel.Neutral),
    Sheets("web/sheets", R.string.web_sheets, { TableChart }, Pastel.Amber);

    /** The CEO line icon on the CEO side, the earlier icon for Staff. */
    val icon: ImageVector @Composable get() = ceoIconSet.pick()

    fun allowed(user: AppUser): Boolean = when (this) {
        Leads, Forms -> user.hasPermission("crm.view")
        Products, Stock -> user.hasPermission("inventory.view")
        Comments, Settings, Gallery -> user.hasPermission("settings.manage")
        Blog, Content -> user.hasPermission("settings.manage") || user.hasPermission("website.blog")
        Sheets -> user.hasPermission("sheets.use")
    }

    /** Products is a shared page: opened from the Website page it carries the picked website (company). */
    fun routeFor(company: Long): String = if (this == Products && company > 0) "$route?company=$company" else route

    companion object {
        fun forUser(user: AppUser?): List<WebTool> = if (user == null) emptyList() else entries.filter { it.allowed(user) }
    }
}

/** "More website tools" (CEO-032): the tools that are not one of the owner's main four. */
@Composable
fun WebMoreToolsScreen(session: Session, tools: List<WebTool>, onOpen: (WebTool) -> Unit, onBack: () -> Unit) {
    PageFrame(stringResource(R.string.web_more), session, onBack, art = "ill_website_store") {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            val more = tools.filterNot { it.main }
            if (more.isEmpty()) EmptyBento(stringResource(R.string.empty_list), "ill_website_store")
            if (isDesktop()) {
                // Desktop: the tools as a grid of rows (DESKTOP-WEB-PLAN.md).
                DesktopGrid(more, desktopColumns(minCell = 300.dp, max = 3)) { tool ->
                    SoftListRow(icon = tool.icon, tone = tool.tone, title = stringResource(tool.title), modifier = Modifier.handCursor(), onClick = { onOpen(tool) })
                }
            } else {
                more.forEach { tool -> SoftListRow(icon = tool.icon, tone = tool.tone, title = stringResource(tool.title), onClick = { onOpen(tool) }) }
            }
            Spacer(Modifier.height(pageBottom()))
        }
    }
}

// ================================================================ small shared pieces

/** Runs a change, tells the person it is done (the server's own words when it sends some), or shows why not. */
@Composable
private fun rememberActor(onSignedOut: () -> Unit, onDone: () -> Unit): Actor {
    val scope = rememberCoroutineScope()
    val doneText = stringResource(R.string.done_ok)
    val actor = remember { Actor() }
    actor.go = { block ->
        actor.busy = true
        actor.error = null
        scope.launch {
            runCatching { block() }
                .onSuccess { message ->
                    com.zamzamint.ims.ui.components.AppToast.show(message?.takeIf { it.isNotBlank() } ?: doneText)
                    onDone()
                }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else actor.error = e }
            actor.busy = false
        }
    }
    return actor
}

private class Actor {
    var busy by mutableStateOf(false)
    var error by mutableStateOf<Throwable?>(null)
    var go: (suspend () -> String?) -> Unit = {}
}

@Composable
private fun ActorError(actor: Actor) {
    actor.error?.let { e ->
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Error,
            onDismissRequest = { actor.error = null },
            text = { Text(errorText(e)) },
            confirmButton = { TextButton(onClick = { actor.error = null }) { Text(stringResource(R.string.back)) } },
            containerColor = Ims.Surface,
        )
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun OptionChips(options: List<WebOption>, selected: String?, onSelect: (String) -> Unit) {
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        options.forEach { o -> SoftChip(o.label, o.value == selected, { onSelect(o.value) }) }
    }
}

/** A day from today on, picked from the calendar; sent as 2026-12-10. Empty = no date. */
@Composable
private fun FutureDateField(value: String, label: String, onChange: (String) -> Unit) {
    val pickDate = com.zamzamint.ims.platform.rememberDatePicker { onChange(it.toString()) }
    val day = runCatching { com.zamzamint.ims.platform.time.LocalDate.parse(value) }.getOrNull()
    val shown = day?.format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d MMM yyyy", com.zamzamint.ims.platform.time.Locale.getDefault())).orEmpty()
    Box(Modifier.fillMaxWidth()) {
        OutlinedTextField(
            value = shown, onValueChange = {}, readOnly = true, singleLine = true, label = { Text(label) },
            trailingIcon = { Icon(CeoIcons.CalendarMonth, contentDescription = null) },
            shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth(),
        )
        Box(
            Modifier.matchParentSize().clickable {
                val start = day ?: com.zamzamint.ims.platform.time.LocalDate.now()
                pickDate(start, com.zamzamint.ims.platform.time.LocalDate.now(), null)
            },
        )
    }
}

/** "12 Dec 2026, 3:10 pm" from the server's ISO time; the raw text when it cannot be read. */
internal fun webTime(raw: String?): String {
    if (raw.isNullOrBlank()) return ""
    return runCatching {
        com.zamzamint.ims.platform.time.OffsetDateTime.parse(raw).atZoneSameInstant(com.zamzamint.ims.platform.time.ZoneId.systemDefault())
            .format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d MMM yyyy, h:mm a", com.zamzamint.ims.platform.time.Locale.getDefault()))
    }.getOrDefault(raw)
}

internal fun webDay(raw: String?): String {
    if (raw.isNullOrBlank()) return ""
    return runCatching {
        com.zamzamint.ims.platform.time.OffsetDateTime.parse(raw).atZoneSameInstant(com.zamzamint.ims.platform.time.ZoneId.systemDefault()).toLocalDate()
            .format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d MMM yyyy", com.zamzamint.ims.platform.time.Locale.getDefault()))
    }.getOrDefault(raw.take(10))
}

private fun leadTone(status: String) = when (status) {
    "won" -> PillTone.Lime
    "lost" -> PillTone.Red
    "new" -> PillTone.Amber
    else -> PillTone.Neutral
}

@Composable
private fun DialogButtons(busy: Boolean, okText: String, okEnabled: Boolean = true, danger: Boolean = false, onOk: () -> Unit) =
    TextButton(onClick = onOk, enabled = !busy && okEnabled, danger = danger) { Text(okText) }

// ================================================================ leads

@Composable
fun WebLeadsScreen(session: Session, load: suspend (String?, String) -> WebLeadList, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (WebLeadRow) -> Unit) {
    var filter by remember { mutableStateOf("") }
    var query by remember { mutableStateOf("") }
    var applied by remember { mutableStateOf("") }
    PageFrame(stringResource(R.string.web_leads), session, onBack, info = stringResource(R.string.web_leads_info)) {
        Column(Modifier.fillMaxSize()) {
            // Owner 2026-12-13: the leads card (total, follow-up today, not contacted yet) is the first thing on the page.
            // Counted from the whole list (no filter, no search), so it stays the same while the chips change.
            val summary by produceState<WebLeadList?>(null) { value = runCatching { load("", "") }.getOrNull() }
            val desk = isDesktop()
            val summaryCard: @Composable () -> Unit = {
                summary?.let { all ->
                    BentoSummary(
                        value = Money.digits(all.items.size.toString()),
                        label = stringResource(R.string.web_leads_total),
                        icon = CeoIcons.ContactPhone,
                        statsInside = true,
                        stats = listOf(
                            BentoStat(Money.digits(all.items.count { it.followUpDue }.toString()), stringResource(R.string.web_filter_follow_up_due), CeoIcons.CalendarMonth, Pastel.Amber) { filter = "follow_up_due" },
                            BentoStat(Money.digits(all.items.count { it.lastContactedAt == null && it.status in setOf("new", "contacted", "quoted") }.toString()), stringResource(R.string.web_filter_not_contacted), CeoIcons.Warning, Pastel.Peach) { filter = "not_contacted" },
                        ),
                    )
                }
            }
            val filters: @Composable () -> Unit = {
                SoftSearchField(query, { query = it; if (it.isBlank() || it.length >= 3) applied = it }, stringResource(R.string.web_leads_search))
                OptionChips(
                    listOf(
                        WebOption("", stringResource(R.string.web_filter_all)),
                        WebOption("not_contacted", stringResource(R.string.web_filter_not_contacted)),
                        WebOption("follow_up_due", stringResource(R.string.web_filter_follow_up_due)),
                    ),
                    filter,
                ) { filter = it }
            }
            if (desk) {
                // Desktop: the leads card and the search + filters side by side (DESKTOP-WEB-PLAN.md).
                Row(Modifier.padding(horizontal = 16.dp, vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
                    Box(Modifier.weight(1f)) { summaryCard() }
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) { filters() }
                }
            } else {
                Box(Modifier.padding(horizontal = 16.dp, vertical = 4.dp)) { summaryCard() }
                Column(Modifier.padding(horizontal = 16.dp, vertical = 4.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { filters() }
            }
            Loadable({ load(filter, applied) }, onSignedOut, reloadKey = filter + "|" + applied) { list ->
                CardList(list.items) { lead ->
                    RowCard(onClick = { onOpen(lead) }) {
                        Title(lead.name.ifBlank { lead.phone.orEmpty() })
                        Muted(listOfNotNull(lead.reference, lead.interest, lead.companyName.takeIf { it.isNotBlank() }).joinToString(" · "))
                        Pills {
                            StatusPill(lead.statusLabel.ifBlank { lead.status }, leadTone(lead.status), compact = true)
                            if (lead.followUpDue) StatusPill(stringResource(R.string.web_follow_up_due_pill), PillTone.Amber, dot = true, compact = true)
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun WebLeadScreen(
    session: Session,
    load: suspend () -> WebLeadDetail,
    logContact: suspend (WebContactRequest) -> OkMessage,
    setFollowUp: suspend (String?) -> OkMessage,
    setStatus: suspend (String) -> OkMessage,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    val actor = rememberActor(onSignedOut) { reload++ }
    var contactOpen by remember { mutableStateOf(false) }
    var followOpen by remember { mutableStateOf(false) }
    var statusOpen by remember { mutableStateOf(false) }
    var current by remember { mutableStateOf<WebLeadDetail?>(null) }

    PageFrame(stringResource(R.string.web_lead), session, onBack) {
        Loadable(load, onSignedOut, reloadKey = reload) { lead ->
            current = lead
            val details: @Composable () -> Unit = {
                BentoCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Title(lead.name)
                                Muted(listOfNotNull(lead.reference, lead.companyName).joinToString(" · "))
                            }
                            PhoneActions(lead.phone)
                        }
                        Pills {
                            StatusPill(lead.statusLabel.ifBlank { lead.status }, leadTone(lead.status), compact = true)
                            if (lead.followUpDue) StatusPill(stringResource(R.string.web_follow_up_due_pill), PillTone.Amber, dot = true, compact = true)
                        }
                        lead.phone?.let { Line(stringResource(R.string.web_phone), it) }
                        lead.email?.let { Line(stringResource(R.string.web_email), it) }
                        lead.buyerCompany?.let { Line(stringResource(R.string.web_buyer_company), it) }
                        lead.location?.let { Line(stringResource(R.string.web_location), it) }
                        lead.interest?.let { Line(stringResource(R.string.web_interest), it) }
                        lead.quantityNote?.let { Line(stringResource(R.string.web_quantity), it) }
                        Line(stringResource(R.string.web_attempts), lead.contactAttempts.toString())
                        lead.lastContactedAt?.let { Line(stringResource(R.string.web_last_contact), webDay(it)) }
                        lead.nextFollowUpAt?.let { Line(stringResource(R.string.web_follow_up), webDay(it)) }
                        lead.assignedTo?.let { Line(stringResource(R.string.web_assigned), it) }
                        lead.note?.takeIf { it.isNotBlank() }?.let { Muted(it, maxLines = 6) }
                    }
                }
            }
            val manageButtons: @Composable () -> Unit = {
                if (lead.canManage) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        LimeActionButton(stringResource(R.string.web_log_contact), { contactOpen = true }, Modifier.weight(1f), enabled = !actor.busy)
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        TintPillButton(stringResource(R.string.web_follow_up), { followOpen = true }, Modifier.weight(1f), tone = Pastel.Amber)
                        TintPillButton(stringResource(R.string.web_change_status), { statusOpen = true }, Modifier.weight(1f), tone = Pastel.Sky)
                    }
                }
            }
            val itemsAndHistory: @Composable () -> Unit = {
                if (lead.items.isNotEmpty()) {
                    SoftSection(stringResource(R.string.web_items))
                    BentoCard(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            lead.items.forEach { item ->
                                Line(listOfNotNull(item.name, item.model).joinToString(" · "), listOf(item.quantity.plain(), item.unitNote.orEmpty()).filter { it.isNotBlank() }.joinToString(" "))
                            }
                        }
                    }
                }
                SoftSection(stringResource(R.string.web_history))
                if (lead.activities.isEmpty()) EmptyBento(stringResource(R.string.empty_list), "ill_empty_box")
                lead.activities.forEach { a ->
                    BentoCard(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                            Text(listOfNotNull(a.typeLabel, a.outcomeLabel).joinToString(" · "), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                            a.note?.takeIf { it.isNotBlank() }?.let { Muted(it, maxLines = 6) }
                            Muted(listOfNotNull(a.by, webTime(a.at)).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 1)
                        }
                    }
                }
            }
            if (isDesktop()) {
                // Desktop: the lead and its history on the left, the actions in a side column (DESKTOP-WEB-PLAN.md).
                Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp)) {
                    DesktopSplit(sideWidth = 340.dp, main = {
                        details()
                        itemsAndHistory()
                    }, side = {
                        manageButtons()
                    })
                    Spacer(Modifier.height(pageBottom()))
                }
                return@Loadable
            }
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                details()
                manageButtons()
                itemsAndHistory()
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }

    val lead = current
    if (contactOpen && lead != null) {
        var channel by remember { mutableStateOf(lead.channels.firstOrNull()?.value ?: "call") }
        var outcome by remember { mutableStateOf(lead.outcomes.firstOrNull()?.value ?: "reached") }
        var note by remember { mutableStateOf("") }
        var date by remember { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { if (!actor.busy) contactOpen = false },
            title = { Text(stringResource(R.string.web_log_contact)) },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Muted(stringResource(R.string.web_how))
                    OptionChips(lead.channels, channel) { channel = it }
                    Muted(stringResource(R.string.web_outcome))
                    OptionChips(lead.outcomes, outcome) { outcome = it }
                    OutlinedTextField(note, { note = it.take(500) }, label = { Text(stringResource(R.string.web_note)) }, minLines = 2, modifier = Modifier.fillMaxWidth())
                    FutureDateField(date, stringResource(R.string.web_next_follow_up)) { date = it }
                }
            },
            confirmButton = {
                DialogButtons(actor.busy, stringResource(R.string.save)) {
                    actor.go { logContact(WebContactRequest(channel, outcome, note.trim().ifBlank { null }, date.ifBlank { null })).message.also { contactOpen = false } }
                }
            },
            dismissButton = { TextButton(onClick = { contactOpen = false }, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
    if (followOpen && lead != null) {
        var date by remember { mutableStateOf(lead.nextFollowUpAt?.take(10).orEmpty()) }
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Danger,
            onDismissRequest = { if (!actor.busy) followOpen = false },
            title = { Text(stringResource(R.string.web_follow_up)) },
            text = { FutureDateField(date, stringResource(R.string.web_next_follow_up)) { date = it } },
            confirmButton = {
                Row {
                    if (lead.nextFollowUpAt != null) DialogButtons(actor.busy, stringResource(R.string.web_clear), danger = true) {
                        actor.go { setFollowUp(null).message.also { followOpen = false } }
                    }
                    DialogButtons(actor.busy, stringResource(R.string.save), okEnabled = date.isNotBlank()) {
                        actor.go { setFollowUp(date).message.also { followOpen = false } }
                    }
                }
            },
            dismissButton = { TextButton(onClick = { followOpen = false }, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
    if (statusOpen && lead != null) {
        var status by remember { mutableStateOf(lead.status) }
        AlertDialog(
            onDismissRequest = { if (!actor.busy) statusOpen = false },
            title = { Text(stringResource(R.string.web_change_status)) },
            text = { OptionChips(lead.statuses, status) { status = it } },
            confirmButton = {
                DialogButtons(actor.busy, stringResource(R.string.save), okEnabled = status != lead.status) {
                    actor.go { setStatus(status).message.also { statusOpen = false } }
                }
            },
            dismissButton = { TextButton(onClick = { statusOpen = false }, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
    ActorError(actor)
}

// ================================================================ unfinished forms

@Composable
fun WebFormsScreen(
    session: Session,
    load: suspend (String) -> WebFormList,
    setStatus: suspend (WebFormRow, String, String?) -> OkMessage,
    convert: suspend (WebFormRow) -> OkMessage,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var status by remember { mutableStateOf("open") }
    var reload by remember { mutableIntStateOf(0) }
    val actor = rememberActor(onSignedOut) { reload++ }
    var editing by remember { mutableStateOf<Pair<WebFormRow, List<WebOption>>?>(null) }
    var converting by remember { mutableStateOf<WebFormRow?>(null) }

    PageFrame(stringResource(R.string.web_forms), session, onBack, info = stringResource(R.string.web_forms_info)) {
        Column(Modifier.fillMaxSize()) {
            Box(Modifier.padding(horizontal = 16.dp, vertical = 4.dp)) {
                OptionChips(
                    listOf(WebOption("open", stringResource(R.string.web_forms_open)), WebOption("all", stringResource(R.string.web_filter_all))),
                    status,
                ) { status = it }
            }
            Loadable({ load(status) }, onSignedOut, reloadKey = "$status|$reload") { list ->
                CardList(list.items) { f ->
                    BentoCard(Modifier.fillMaxWidth()) {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Title(f.name.ifBlank { f.phone ?: f.email.orEmpty() })
                                    Muted(listOfNotNull(f.formLabel, f.productName, f.companyName).filter { it.isNotBlank() }.joinToString(" · "))
                                }
                                PhoneActions(f.phone)
                            }
                            Pills {
                                StatusPill(f.statusLabel, if (f.status == "converted") PillTone.Lime else PillTone.Neutral, compact = true)
                                if (f.knownCustomer) StatusPill(stringResource(R.string.web_known_customer), PillTone.Lime, compact = true)
                            }
                            f.email?.let { Muted(it, maxLines = 1) }
                            f.note?.takeIf { it.isNotBlank() }?.let { Muted(it, maxLines = 4) }
                            Muted(webTime(f.updatedAt), maxLines = 1)
                            if (f.canSetStatus || f.canConvert) {
                                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    if (f.canSetStatus) TintPillButton(stringResource(R.string.web_change_status), { editing = f to list.statuses }, Modifier.weight(1f), tone = Pastel.Sky)
                                    if (f.canConvert) TintPillButton(stringResource(R.string.web_make_lead), { converting = f }, Modifier.weight(1f), tone = Pastel.Lime, strong = true)
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    editing?.let { (f, statuses) ->
        var choice by remember(f.id) { mutableStateOf(f.status) }
        var note by remember(f.id) { mutableStateOf(f.note.orEmpty()) }
        AlertDialog(
            onDismissRequest = { if (!actor.busy) editing = null },
            title = { Text(stringResource(R.string.web_change_status)) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    OptionChips(statuses, choice) { choice = it }
                    OutlinedTextField(note, { note = it.take(2000) }, label = { Text(stringResource(R.string.web_note)) }, minLines = 2, modifier = Modifier.fillMaxWidth())
                }
            },
            confirmButton = { DialogButtons(actor.busy, stringResource(R.string.save), okEnabled = statuses.any { it.value == choice }) { actor.go { setStatus(f, choice, note).message.also { editing = null } } } },
            dismissButton = { TextButton(onClick = { editing = null }, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
    converting?.let { f ->
        AlertDialog(
            onDismissRequest = { if (!actor.busy) converting = null },
            title = { Text(stringResource(R.string.web_make_lead)) },
            text = { Text(stringResource(R.string.web_make_lead_q, f.name.ifBlank { f.phone.orEmpty() })) },
            confirmButton = { DialogButtons(actor.busy, stringResource(R.string.confirm)) { actor.go { convert(f).message.also { converting = null } } } },
            dismissButton = { TextButton(onClick = { converting = null }, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
    ActorError(actor)
}

// ================================================================ stock desk

@Composable
fun WebStockScreen(
    session: Session,
    load: suspend () -> WebStockResponse,
    findProducts: suspend (String) -> List<ProductRow>,
    record: suspend (Long, WebStockRequest) -> OkMessage,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    val actor = rememberActor(onSignedOut) { reload++ }
    var recording by remember { mutableStateOf<Pair<WebStockCompany, List<WebOption>>?>(null) }

    PageFrame(stringResource(R.string.web_stock), session, onBack, info = stringResource(R.string.web_stock_info)) {
        Loadable(load, onSignedOut, reloadKey = reload) { data ->
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (data.companies.isEmpty()) EmptyBento(stringResource(R.string.empty_list), "ill_empty_box")
                // One block per company: money is never added up across companies.
                data.companies.forEach { co ->
                    SoftSection(co.companyName)
                    val s = co.summary
                    val head: @Composable () -> Unit = {
                    BentoSummary(
                        value = Money.full(s.today.amount.toString(), co.currency),
                        label = stringResource(R.string.web_stock_today, s.today.count),
                        icon = CeoIcons.Inventory2,
                        stats = listOf(
                            BentoStat(Money.short(s.month.amount.toString(), co.currency), stringResource(R.string.web_stock_month), CeoIcons.CalendarMonth, Pastel.Mint),
                            BentoStat(s.lowStockCount.toString(), stringResource(R.string.web_stock_low), CeoIcons.Warning, if (s.lowStockCount > 0) Pastel.Peach else Pastel.Neutral),
                        ),
                    )
                    s.month.profit?.let { Line(stringResource(R.string.web_stock_profit), Money.full(it.toString(), co.currency)) }
                    s.stockValue?.let { Line(stringResource(R.string.web_stock_value), Money.full(it.toString(), co.currency)) }
                    val kinds = data.kinds.filter { it.value in co.canRecord }
                    if (kinds.isNotEmpty()) LimeActionButton(stringResource(R.string.web_stock_record), { recording = co to kinds }, Modifier.fillMaxWidth(), enabled = !actor.busy)
                    }
                    val lowCard: @Composable () -> Unit = {
                    if (s.lowStock.isNotEmpty()) {
                        BentoCard(Modifier.fillMaxWidth()) {
                            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                Text(stringResource(R.string.web_stock_low), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                                s.lowStock.take(8).forEach { p -> Line(p.name, "${p.stock} / ${p.level} ${p.unit.orEmpty()}".trim()) }
                            }
                        }
                    }
                    }
                    val ledgerCard: @Composable () -> Unit = {
                    if (co.ledger.isNotEmpty()) {
                        BentoCard(Modifier.fillMaxWidth()) {
                            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                Text(stringResource(R.string.web_stock_ledger), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                                co.ledger.take(30).forEach { row ->
                                    Column {
                                        Line(row.productName, "${if (row.quantity > 0) "+" else ""}${row.quantity} ${row.unit.orEmpty()}".trim())
                                        Muted(
                                            listOfNotNull(row.typeLabel, row.unitPrice?.let { Money.full(it, co.currency) }, row.customerName, row.note, webTime(row.at))
                                                .filter { it.isNotBlank() }.joinToString(" · "),
                                        )
                                    }
                                }
                            }
                        }
                    }
                    }
                    if (isDesktop()) {
                        // Desktop: the figures and low stock on the left, the ledger beside them (DESKTOP-WEB-PLAN.md).
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Top) {
                            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) { head(); lowCard() }
                            Column(Modifier.weight(1.2f), verticalArrangement = Arrangement.spacedBy(12.dp)) { ledgerCard() }
                        }
                    } else {
                        head()
                        lowCard()
                        ledgerCard()
                    }
                }
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }

    recording?.let { (co, kinds) ->
        StockRecordDialog(co, kinds, actor, findProducts, record) { recording = null }
    }
    ActorError(actor)
}

@Composable
private fun StockRecordDialog(
    co: WebStockCompany,
    kinds: List<WebOption>,
    actor: Actor,
    findProducts: suspend (String) -> List<ProductRow>,
    record: suspend (Long, WebStockRequest) -> OkMessage,
    onClose: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var kind by remember { mutableStateOf(kinds.first().value) }
    var search by remember { mutableStateOf("") }
    val found = remember { mutableStateListOf<ProductRow>() }
    var product by remember { mutableStateOf<ProductRow?>(null) }
    var qty by remember { mutableStateOf("") }
    var price by remember { mutableStateOf("") }
    var buyer by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var note by remember { mutableStateOf("") }
    val counting = kind == "adjust"

    AlertDialog(
        onDismissRequest = { if (!actor.busy) onClose() },
        title = { Text(stringResource(R.string.web_stock_record)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Muted(co.companyName, maxLines = 1)
                OptionChips(kinds, kind) { kind = it }
                val chosen = product
                if (chosen == null) {
                    OutlinedTextField(search, { search = it }, label = { Text(stringResource(R.string.web_stock_find)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    TextButton(onClick = {
                        scope.launch {
                            val rows = runCatching { findProducts(search) }.getOrDefault(emptyList()).filter { it.companyId == co.companyId }
                            found.clear(); found.addAll(rows.take(12))
                        }
                    }) { Text(stringResource(R.string.web_stock_search), color = Ims.Ink) }
                    found.forEach { p ->
                        Text(
                            "${p.name} · ${stringResource(R.string.web_stock_in_hand, p.stock)}",
                            style = MaterialTheme.typography.bodyLarge, color = Ims.Ink,
                            modifier = Modifier.fillMaxWidth().clickable { product = p }.padding(vertical = 8.dp),
                        )
                    }
                } else {
                    Line(chosen.name, stringResource(R.string.web_stock_in_hand, chosen.stock))
                    TextButton(onClick = { product = null }) { Text(stringResource(R.string.web_stock_other_product), color = Ims.TextMuted) }
                }
                OutlinedTextField(
                    qty, { qty = it.filter { c -> c.isDigit() } },
                    label = { Text(stringResource(if (counting) R.string.web_stock_counted else R.string.web_stock_qty)) },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.fillMaxWidth(),
                )
                if (kind == "sale" || kind == "in" || kind == "return") {
                    OutlinedTextField(
                        price, { price = it.filter { c -> c.isDigit() || c == '.' } }, label = { Text(stringResource(R.string.web_stock_price)) },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth(),
                    )
                }
                if (kind == "sale" || kind == "return") {
                    OutlinedTextField(buyer, { buyer = it.take(120) }, label = { Text(stringResource(R.string.web_stock_buyer)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(
                        phone, { phone = it.take(30) }, label = { Text(stringResource(R.string.web_phone)) },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), singleLine = true, modifier = Modifier.fillMaxWidth(),
                    )
                }
                OutlinedTextField(
                    note, { note = it.take(1000) },
                    label = { Text(stringResource(if (counting) R.string.web_stock_why else R.string.web_note)) },
                    minLines = 2, modifier = Modifier.fillMaxWidth(),
                )
            }
        },
        confirmButton = {
            val p = product
            DialogButtons(actor.busy, stringResource(R.string.save), okEnabled = p != null && qty.isNotBlank()) {
                if (p == null) return@DialogButtons
                val n = qty.toIntOrNull() ?: return@DialogButtons
                actor.go {
                    record(
                        co.companyId,
                        WebStockRequest(
                            productId = p.id, kind = kind,
                            quantity = if (counting) null else n, counted = if (counting) n else null,
                            unitPrice = price.ifBlank { null }, customerName = buyer.trim().ifBlank { null },
                            customerPhone = phone.trim().ifBlank { null }, note = note.trim().ifBlank { null },
                        ),
                    ).message.also { onClose() }
                }
            }
        },
        dismissButton = { TextButton(onClick = onClose, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

// ================================================================ blog comments

@Composable
fun WebCommentsScreen(
    session: Session,
    load: suspend (String) -> WebCommentList,
    setStatus: suspend (WebCommentRow, String) -> OkMessage,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var status by remember { mutableStateOf("pending") }
    var reload by remember { mutableIntStateOf(0) }
    val actor = rememberActor(onSignedOut) { reload++ }

    PageFrame(stringResource(R.string.web_comments), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Loadable({ load(status) }, onSignedOut, reloadKey = "$status|$reload") { list ->
                Column(Modifier.fillMaxSize()) {
                    Box(Modifier.padding(horizontal = 16.dp, vertical = 4.dp)) {
                        OptionChips(listOf(WebOption("", stringResource(R.string.web_filter_all))) + list.statuses, status) { status = it }
                    }
                    CardList(list.items) { c ->
                        BentoCard(Modifier.fillMaxWidth()) {
                            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                Title(c.authorName)
                                Muted(listOf(c.postTitle, c.companyName).filter { it.isNotBlank() }.joinToString(" · "))
                                Text(c.content, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                                Pills {
                                    StatusPill(c.statusLabel, if (c.status == "approved") PillTone.Lime else if (c.status == "pending") PillTone.Amber else PillTone.Neutral, compact = true)
                                    if (c.isReply) StatusPill(stringResource(R.string.web_reply), PillTone.Neutral, compact = true)
                                }
                                Muted(webTime(c.createdAt), maxLines = 1)
                                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    list.statuses.filter { it.value != c.status }.forEach { o ->
                                        TintPillButton(o.label, { actor.go { setStatus(c, o.value).message } }, Modifier.weight(1f), tone = if (o.value == "approved") Pastel.Lime else Pastel.Neutral)
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    ActorError(actor)
}

// ================================================================ website content

@Composable
fun WebContentTypesScreen(session: Session, load: suspend () -> WebContentTypes, onSignedOut: () -> Unit, onBack: () -> Unit, onOpen: (WebContentType) -> Unit) {
    PageFrame(stringResource(R.string.web_content), session, onBack, info = stringResource(R.string.web_content_info)) {
        Loadable(load, onSignedOut) { data ->
            CardList(data.types) { t ->
                SoftListRow(icon = CeoIcons.Article, tone = Pastel.Lavender, title = t.label, onClick = { onOpen(t) })
            }
        }
    }
}

@Composable
fun WebContentListScreen(
    session: Session,
    type: String,
    loadTypes: suspend () -> WebContentTypes,
    load: suspend (String) -> WebContentList,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpen: (Long, Long) -> Unit,
    onAdd: () -> Unit,
) {
    var query by remember { mutableStateOf("") }
    var applied by remember { mutableStateOf("") }
    val kind by produceState<WebContentType?>(null) { value = runCatching { loadTypes().types.firstOrNull { it.type == type } }.getOrNull() }
    val k = kind
    PageFrame(
        // The website's "projects" are the gallery: titled so, not "Projects" like the Investment pages (CEO-032).
        if (type == "projects") stringResource(R.string.web_gallery_title) else k?.label ?: stringResource(R.string.web_content), session, onBack,
        action = if (k?.canCreate == true) ({ NewPill(stringResource(R.string.web_add), onAdd) }) else null,
    ) {
        Column(Modifier.fillMaxSize()) {
            Box(Modifier.padding(horizontal = 16.dp, vertical = 4.dp)) {
                // Desktop: the search box keeps a reading width instead of running across the page.
                SoftSearchField(query, { query = it; if (it.isBlank() || it.length >= 2) applied = it }, stringResource(R.string.web_search), if (isDesktop()) Modifier.widthIn(max = 560.dp) else Modifier)
            }
            Loadable({ load(applied) }, onSignedOut, reloadKey = applied) { list ->
                if (type == "blog_posts") {
                    BlogByCategory(list.items) { item -> onOpen(item.long("company_id"), item.long("id")) }
                    return@Loadable
                }
                CardList(list.items) { item -> ContentRow(item) { onOpen(item.long("company_id"), item.long("id")) } }
            }
        }
    }
}

@Composable
private fun ContentRow(item: JsonObject, onClick: () -> Unit) {
    RowCard(onClick = onClick) {
        Title(item.text("title"))
        val bits = buildList {
            add(item.text("company_name"))
            if (item.containsKey("status")) add(item.text("status"))
            if (item.containsKey("is_active") && !item.flag("is_active")) add("⏸")
        }.filter { it.isNotBlank() }
        Muted(bits.joinToString(" · "), maxLines = 1)
        // A draft is not on the website: said in words, not only a pencil mark (owner 2026-12-16).
        if (item.containsKey("is_published") && !item.flag("is_published")) StatusPill(stringResource(R.string.web_draft_badge), PillTone.Amber, compact = true)
    }
}

/** A post's categories: its tags as written on the post (comma separated), as the website shows them. */
private fun blogCategories(item: JsonObject): List<String> =
    item.text("tags").split(',').map { it.trim() }.filter { it.isNotEmpty() }.distinctBy { it.lowercase() }

/**
 * Blog posts organised by category (owner 2026-12-13): a summary card (published / drafts inside),
 * category chips with counts, and — on "All" — one group per category. A post with two
 * categories shows in both groups; a post without one is under "No category".
 */
@Composable
private fun BlogByCategory(items: List<JsonObject>, onOpen: (JsonObject) -> Unit) {
    val none = stringResource(R.string.category_none)
    val groups = remember(items) {
        val map = linkedMapOf<String, MutableList<JsonObject>>()
        items.forEach { post -> blogCategories(post).ifEmpty { listOf(none) }.forEach { c -> map.getOrPut(c) { mutableListOf() }.add(post) } }
        map.entries.sortedWith(compareBy({ it.key == none }, { -it.value.size }, { it.key.lowercase() }))
    }
    var picked by remember(items) { mutableStateOf<String?>(null) }
    val columns = desktopColumns()
    if (columns > 1) {
        BlogByCategoryGrid(items, groups, none, picked, { picked = it }, columns, onOpen)
        return
    }
    androidx.compose.foundation.lazy.LazyColumn(
        Modifier.fillMaxSize().padding(horizontal = 16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        item {
            BentoSummary(
                value = Money.digits(items.size.toString()),
                label = stringResource(R.string.web_blog),
                icon = CeoIcons.Article,
                modifier = Modifier.padding(top = 4.dp),
                statsInside = true,
                stats = listOf(
                    BentoStat(Money.digits(items.count { it.flag("is_published") }.toString()), stringResource(R.string.web_blog_published), CeoIcons.Article, Pastel.Mint),
                    BentoStat(Money.digits(items.count { !it.flag("is_published") }.toString()), stringResource(R.string.web_blog_drafts), CeoIcons.EditNote, Pastel.Amber),
                ),
            )
        }
        if (groups.isNotEmpty()) item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(stringResource(R.string.categories_title), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f))
                com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.web_blog_categories_info), stringResource(R.string.categories_title), 34.dp)
            }
            Spacer(Modifier.height(6.dp))
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                SoftChip("${stringResource(R.string.web_filter_all)} · ${Money.digits(items.size.toString())}", picked == null, { picked = null })
                groups.forEach { (name, posts) -> SoftChip("$name · ${Money.digits(posts.size.toString())}", picked == name, { picked = name }) }
            }
        }
        if (items.isEmpty()) item { EmptyBento(stringResource(R.string.empty_list), "ill_empty_box") }
        // "Latest" on top of "All": the newest posts, drafts included, so a post just written is
        // never lost at the end of a category (owner 2026-12-16). The server sends newest first.
        if (picked == null && items.size > 3) {
            item(key = "h-latest") {
                Row(Modifier.padding(top = 8.dp, start = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                    PastelBadge(CeoIcons.Article, Pastel.Lime, 30.dp)
                    Spacer(Modifier.width(8.dp))
                    Text(stringResource(R.string.web_blog_latest), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                }
            }
            items.take(3).forEach { post -> item(key = "latest-${post.long("company_id")}-${post.long("id")}") { ContentRow(post) { onOpen(post) } } }
        }
        val shown = if (picked == null) groups else groups.filter { it.key == picked }
        shown.forEach { (name, posts) ->
            item(key = "h-$name") {
                Row(Modifier.padding(top = 8.dp, start = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                    PastelBadge(CeoIcons.Article, if (name == none) Pastel.Neutral else Pastel.Lavender, 30.dp)
                    Spacer(Modifier.width(8.dp))
                    Text(name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                    StatusPill(Money.digits(posts.size.toString()), PillTone.Neutral, compact = true)
                }
            }
            posts.forEach { post -> item(key = "p-$name-${post.long("company_id")}-${post.long("id")}") { ContentRow(post) { onOpen(post) } } }
        }
        item { Spacer(Modifier.height(pageBottom())) }
    }
}

/** [BlogByCategory] on a desktop: the same parts, the posts of each group in a grid of cards (DESKTOP-WEB-PLAN.md). */
@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun BlogByCategoryGrid(
    items: List<JsonObject>,
    groups: List<Map.Entry<String, MutableList<JsonObject>>>,
    none: String,
    picked: String?,
    onPick: (String?) -> Unit,
    columns: Int,
    onOpen: (JsonObject) -> Unit,
) {
    val full: (androidx.compose.foundation.lazy.grid.LazyGridItemSpanScope) -> androidx.compose.foundation.lazy.grid.GridItemSpan =
        { androidx.compose.foundation.lazy.grid.GridItemSpan(it.maxLineSpan) }
    androidx.compose.foundation.lazy.grid.LazyVerticalGrid(
        androidx.compose.foundation.lazy.grid.GridCells.Fixed(columns),
        Modifier.fillMaxSize().padding(horizontal = 16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
        horizontalArrangement = Arrangement.spacedBy(14.dp),
    ) {
        item(span = full) {
            Row(Modifier.padding(top = 4.dp), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) {
                    BentoSummary(
                        value = Money.digits(items.size.toString()),
                        label = stringResource(R.string.web_blog),
                        icon = CeoIcons.Article,
                        statsInside = true,
                        stats = listOf(
                            BentoStat(Money.digits(items.count { it.flag("is_published") }.toString()), stringResource(R.string.web_blog_published), CeoIcons.Article, Pastel.Mint),
                            BentoStat(Money.digits(items.count { !it.flag("is_published") }.toString()), stringResource(R.string.web_blog_drafts), CeoIcons.EditNote, Pastel.Amber),
                        ),
                    )
                }
                if (groups.isNotEmpty()) {
                    Column(Modifier.weight(1f)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(stringResource(R.string.categories_title), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f))
                            com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.web_blog_categories_info), stringResource(R.string.categories_title), 34.dp)
                        }
                        Spacer(Modifier.height(8.dp))
                        FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            SoftChip("${stringResource(R.string.web_filter_all)} · ${Money.digits(items.size.toString())}", picked == null, { onPick(null) })
                            groups.forEach { (name, posts) -> SoftChip("$name · ${Money.digits(posts.size.toString())}", picked == name, { onPick(name) }) }
                        }
                    }
                }
            }
        }
        if (items.isEmpty()) item(span = full) { EmptyBento(stringResource(R.string.empty_list), "ill_empty_box") }
        if (picked == null && items.size > 3) {
            item(key = "h-latest", span = full) {
                Row(Modifier.padding(top = 8.dp, start = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                    PastelBadge(CeoIcons.Article, Pastel.Lime, 30.dp)
                    Spacer(Modifier.width(8.dp))
                    Text(stringResource(R.string.web_blog_latest), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                }
            }
            items.take(3).forEach { post -> item(key = "latest-${post.long("company_id")}-${post.long("id")}") { ContentRow(post) { onOpen(post) } } }
        }
        val shown = if (picked == null) groups else groups.filter { it.key == picked }
        shown.forEach { (name, posts) ->
            item(key = "h-$name", span = full) {
                Row(Modifier.padding(top = 8.dp, start = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                    PastelBadge(CeoIcons.Article, if (name == none) Pastel.Neutral else Pastel.Lavender, 30.dp)
                    Spacer(Modifier.width(8.dp))
                    Text(name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                    StatusPill(Money.digits(posts.size.toString()), PillTone.Neutral, compact = true)
                }
            }
            posts.forEach { post -> item(key = "p-$name-${post.long("company_id")}-${post.long("id")}") { ContentRow(post) { onOpen(post) } } }
        }
        item(span = full) { Spacer(Modifier.height(pageBottom())) }
    }
}

/**
 * One content item, or a new one (id == null). The form is drawn from the fields the server
 * sends for the kind; a field with a Bangla version gets a second box under it.
 */
@Composable
fun WebContentEditScreen(
    session: Session,
    type: String,
    company: Long?,
    id: Long?,
    loadTypes: suspend () -> WebContentTypes,
    loadItem: suspend () -> WebContentItemResponse,
    save: suspend (Long, JsonObject) -> WebContentItemResponse,
    picture: suspend (Long, String, Photo?) -> WebContentItemResponse,
    delete: suspend (Long, String) -> OkMessage,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onSaved: (Long, Long) -> Unit,
    inlinePicture: (suspend (Long, Photo) -> String)? = null,
) {
    var reload by remember { mutableIntStateOf(0) }
    val actor = rememberActor(onSignedOut) { reload++ }
    val load: suspend () -> Pair<WebContentType?, WebContentItemResponse?> = {
        val t = loadTypes().types.firstOrNull { it.type == type }
        t to (if (id == null) null else loadItem())
    }
    PageFrame(stringResource(if (id == null) R.string.web_new_item else R.string.web_edit_item), session, onBack) {
        Loadable(load, onSignedOut, reloadKey = reload) { (kind, loaded) ->
            if (kind == null) {
                EmptyBento(stringResource(R.string.empty_list), "ill_empty_box")
                return@Loadable
            }
            ContentForm(session, kind, company, id, loaded, actor, save, picture, delete, onBack, onSaved, inlinePicture)
        }
    }
    ActorError(actor)
}

@Composable
private fun ContentForm(
    session: Session,
    kind: WebContentType,
    company: Long?,
    id: Long?,
    loaded: WebContentItemResponse?,
    actor: Actor,
    save: suspend (Long, JsonObject) -> WebContentItemResponse,
    picture: suspend (Long, String, Photo?) -> WebContentItemResponse,
    delete: suspend (Long, String) -> OkMessage,
    onBack: () -> Unit,
    onSaved: (Long, Long) -> Unit,
    inlinePicture: (suspend (Long, Photo) -> String)?,
) {
    val item = loaded?.item
    val values = remember(item) { mutableStateMapOf<String, String>().apply { kind.fields.forEach { f -> put(f.name, item?.text(f.name).orEmpty()); if (f.bangla) put(f.name + "_bn", item?.text(f.name + "_bn").orEmpty()) } } }
    val flags = remember(item) { mutableStateMapOf<String, Boolean>().apply { kind.fields.filter { it.kind == "bool" }.forEach { f -> put(f.name, item?.flag(f.name) ?: (f.name == "is_active")) } } }
    val companies = session.user.companies
    var companyId by remember { mutableStateOf(company ?: companies.singleOrNull()?.id) }
    var deleting by remember { mutableStateOf(false) }
    var picking by remember { mutableStateOf<String?>(null) }
    val editable = id == null || loaded?.canEdit == true

    val heading: @Composable () -> Unit = {
        Text(kind.label, style = MaterialTheme.typography.titleMedium, color = Ims.TextMuted)
    }
    val companyLine: @Composable () -> Unit = {
        // The website is picked once, on the Website page; the form asks only when nothing was picked there.
        if (id == null && company == null && companies.size > 1) {
            Muted(stringResource(R.string.web_which_company))
            OptionChips(companies.map { WebOption(it.id.toString(), it.name) }, companyId?.toString()) { companyId = it.toLongOrNull() }
        } else if (item != null) {
            Muted(item.text("company_name"), maxLines = 1)
        } else {
            companies.firstOrNull { it.id == companyId }?.let { Muted(it.name, maxLines = 1) }
        }
    }
    val readonlyCard: @Composable () -> Unit = {
        // What the visitor sent (guest-post requests, subscribers): shown, never changed.
        if (item != null && kind.readonly.isNotEmpty()) {
            BentoCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Title(item.text("title"))
                    kind.readonly.forEach { r -> item.text(r).takeIf { it.isNotBlank() }?.let { Line(fieldLabel(r), it) } }
                }
            }
        }
    }
    val fieldInputs: @Composable () -> Unit = {
        kind.fields.forEach { f ->
            if (kind.type == "blog_posts" && f.name == "content") {
                // The article text is Markdown, as on the web: a small toolbar, and pictures once the post exists.
                val up = inlinePicture
                val upload: (suspend (Photo) -> String)? = if (up != null && item != null) { photo -> up(item.long("company_id"), photo) } else null
                ArticleField(fieldLabel(f.name) + " *", "content", values, editable, upload)
                ArticleField(stringResource(R.string.web_in_bangla, fieldLabel(f.name)), "content_bn", values, editable, upload)
            } else {
                FieldInput(f, values, flags, editable)
            }
        }
    }
    val saveButton: @Composable () -> Unit = {
        if (editable && kind.fields.isNotEmpty()) {
            LimeActionButton(stringResource(R.string.save), {
                val cid = companyId ?: return@LimeActionButton
                actor.go {
                    val saved = save(cid, formJson(kind.fields, values, flags))
                    onSaved(saved.item.long("company_id"), saved.item.long("id"))
                    saved.message
                }
            }, Modifier.fillMaxWidth(), enabled = !actor.busy && companyId != null)
        }
    }
    val pictureCards: @Composable () -> Unit = {
        // Pictures: only once the item exists (the upload goes into its company's folder).
        if (item != null && kind.pictures.isNotEmpty() && editable) {
            SoftSection(stringResource(R.string.web_pictures))
            kind.pictures.forEach { p ->
                BentoCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Line(fieldLabel(p), if (item.text(p).isNotBlank()) stringResource(R.string.web_picture_set) else stringResource(R.string.web_picture_none))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            TintPillButton(stringResource(R.string.web_picture_upload), { picking = p }, Modifier.weight(1f), tone = Pastel.Sky)
                            if (item.text(p).isNotBlank()) TintPillButton(stringResource(R.string.web_picture_remove), {
                                actor.go { picture(item.long("company_id"), p, null).message }
                            }, Modifier.weight(1f), tone = Pastel.Neutral)
                        }
                    }
                }
            }
        }
    }
    val deleteButton: @Composable () -> Unit = {
        if (item != null && loaded.canDelete) {
            Spacer(Modifier.height(8.dp))
            TextButton(onClick = { deleting = true }, enabled = !actor.busy) { Text(stringResource(R.string.web_delete), color = Ims.Red) }
        }
    }
    if (isDesktop()) {
        // Desktop: the editor (max ~860 dp) with a side column for the website, Save, pictures and delete (DESKTOP-WEB-PLAN.md).
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp)) {
            DesktopSplit(sideWidth = 320.dp, mainMax = 860.dp, spacing = 10.dp, main = {
                heading()
                readonlyCard()
                fieldInputs()
            }, side = {
                // The "publish" box: which website, and Save.
                BentoCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        companyLine()
                        saveButton()
                    }
                }
                pictureCards()
                deleteButton()
            })
            Spacer(Modifier.height(pageBottom()))
        }
    } else {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            heading()
            companyLine()
            readonlyCard()
            fieldInputs()
            saveButton()
            pictureCards()
            deleteButton()
            Spacer(Modifier.height(pageBottom()))
        }
    }

    picking?.let { field ->
        val photos = remember { mutableStateListOf<com.zamzamint.ims.platform.PlatformFile>() }
        val unreadable = stringResource(R.string.photo_unreadable)
        val scope = rememberCoroutineScope()
        AlertDialog(
            onDismissRequest = { if (!actor.busy) picking = null },
            title = { Text(fieldLabel(field)) },
            text = { Column(verticalArrangement = Arrangement.spacedBy(8.dp)) { PhotoPicker(photos = photos, max = 1, enabled = !actor.busy) } },
            confirmButton = {
                DialogButtons(actor.busy, stringResource(R.string.save), okEnabled = photos.isNotEmpty()) {
                    val it0 = item ?: return@DialogButtons
                    scope.launch {
                        val read = readPhotos(photos.toList())?.firstOrNull()
                        if (read == null) {
                            com.zamzamint.ims.ui.components.AppToast.info(unreadable)
                        } else {
                            actor.go { picture(it0.long("company_id"), field, read).message.also { picking = null } }
                        }
                    }
                }
            },
            dismissButton = { TextButton(onClick = { picking = null }, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
    if (deleting && item != null) {
        TypeNameDialog(item.text("title"), actor, onClose = { deleting = false }) { typed ->
            delete(item.long("company_id"), typed).message.also { deleting = false; onBack() }
        }
    }
}

/**
 * The blog article's text (Markdown, as the web editor writes it) with a small toolbar: heading, bold, list, link and
 * a picture. Each button puts its mark where the cursor is. A picture is uploaded first and its address written in.
 */
@Composable
private fun ArticleField(
    label: String,
    key: String,
    values: MutableMap<String, String>,
    editable: Boolean,
    upload: (suspend (Photo) -> String)?,
) {
    var field by remember { mutableStateOf(TextFieldValue(values[key].orEmpty())) }
    var picking by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val unreadable = stringResource(R.string.photo_unreadable)
    var uploadError by remember { mutableStateOf<Throwable?>(null) }

    fun insert(before: String, after: String = "", lineStart: Boolean = false) {
        val text = field.text
        val start = field.selection.min
        val end = field.selection.max
        val prefix = if (lineStart && start > 0 && text[start - 1] != '\n') "\n" else ""
        val chosen = text.substring(start, end)
        val piece = prefix + before + chosen + after
        val next = text.substring(0, start) + piece + text.substring(end)
        val cursor = start + prefix.length + before.length + chosen.length
        field = TextFieldValue(next, TextRange(cursor))
        values[key] = next
    }

    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        if (editable) {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                SoftChip(stringResource(R.string.web_md_heading), false, { insert("## ", lineStart = true) })
                SoftChip(stringResource(R.string.web_md_bold), false, { insert("**", "**") })
                SoftChip(stringResource(R.string.web_md_list), false, { insert("- ", lineStart = true) })
                SoftChip(stringResource(R.string.web_md_link), false, { insert("[", "](https://)") })
                if (upload != null) SoftChip(stringResource(R.string.web_md_picture), false, { picking = true })
            }
        }
        OutlinedTextField(
            value = field,
            onValueChange = { field = it; values[key] = it.text },
            label = { Text(label) },
            enabled = editable,
            minLines = 8,
            shape = MaterialTheme.shapes.large,
            modifier = Modifier.fillMaxWidth(),
        )
    }

    if (picking && upload != null) {
        val photos = remember { mutableStateListOf<com.zamzamint.ims.platform.PlatformFile>() }
        AlertDialog(
            onDismissRequest = { if (!busy) picking = false },
            title = { Text(stringResource(R.string.web_md_picture)) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    PhotoPicker(photos = photos, max = 1, enabled = !busy)
                    uploadError?.let { Text(errorText(it), style = MaterialTheme.typography.bodySmall, color = Ims.Red) }
                }
            },
            confirmButton = {
                DialogButtons(busy, stringResource(R.string.web_md_insert), okEnabled = photos.isNotEmpty()) {
                    scope.launch {
                        busy = true
                        uploadError = null
                        val read = readPhotos(photos.toList())?.firstOrNull()
                        if (read == null) {
                            com.zamzamint.ims.ui.components.AppToast.info(unreadable)
                        } else {
                            runCatching { upload(read) }
                                .onSuccess { url -> insert("![]($url)", lineStart = true); picking = false }
                                .onFailure { e -> uploadError = e }
                        }
                        busy = false
                    }
                }
            },
            dismissButton = { TextButton(onClick = { picking = false }, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
}

/** Delete = type the name, then Trash (owner rule 2026-11-01): the button opens only when the name matches. */
@Composable
private fun TypeNameDialog(name: String, actor: Actor, onClose: () -> Unit, onDelete: suspend (String) -> String?) {
    var typed by remember { mutableStateOf("") }
    AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Danger,
        onDismissRequest = { if (!actor.busy) onClose() },
        title = { Text(stringResource(R.string.web_delete)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.web_delete_type_name), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                Text(name, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold)
                OutlinedTextField(typed, { typed = it }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Muted(stringResource(R.string.web_delete_trash))
            }
        },
        confirmButton = { DialogButtons(actor.busy, stringResource(R.string.web_delete), okEnabled = typed.trim() == name.trim(), danger = true) { actor.go { onDelete(typed.trim()) } } },
        dismissButton = { TextButton(onClick = onClose, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
        containerColor = Ims.Surface,
    )
}

/** A field's name in plain words: "author_name" → "Author name". The server sends the field keys only. */
internal fun fieldLabel(name: String): String =
    name.removeSuffix("_bn").replace('_', ' ').replaceFirstChar { it.uppercase() }

@Composable
private fun FieldInput(f: WebField, values: MutableMap<String, String>, flags: MutableMap<String, Boolean>, editable: Boolean) {
    val label = fieldLabel(f.name) + if (f.required) " *" else ""
    when (f.kind) {
        "bool" -> Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
            Switch(checked = flags[f.name] ?: false, onCheckedChange = { flags[f.name] = it }, enabled = editable)
        }
        "enum" -> Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Muted(label)
            OptionChips(f.options.orEmpty().map { WebOption(it, fieldLabel(it)) }, values[f.name]) { if (editable) values[f.name] = it }
        }
        // A date is picked on the calendar, never typed (owner 2026-12-17).
        "date" -> if (editable) {
            com.zamzamint.ims.ui.components.PickDateField(values[f.name].orEmpty(), { values[f.name] = it }, label = label, optional = !f.required)
        } else {
            OutlinedTextField(value = values[f.name].orEmpty(), onValueChange = {}, label = { Text(label) }, enabled = false, singleLine = true, modifier = Modifier.fillMaxWidth())
        }
        else -> {
            val long = f.kind == "long"
            OutlinedTextField(
                value = values[f.name].orEmpty(),
                onValueChange = { v -> values[f.name] = f.max?.takeIf { f.kind != "int" }?.let { v.take(it) } ?: v },
                label = { Text(label) },
                enabled = editable,
                singleLine = !long,
                minLines = if (long) 3 else 1,
                keyboardOptions = KeyboardOptions(
                    keyboardType = when (f.kind) {
                        "int" -> KeyboardType.Number
                        "url" -> KeyboardType.Uri
                        "email" -> KeyboardType.Email
                        else -> KeyboardType.Text
                    },
                ),
                shape = MaterialTheme.shapes.large,
                modifier = Modifier.fillMaxWidth(),
            )
            if (f.bangla) {
                OutlinedTextField(
                    value = values[f.name + "_bn"].orEmpty(),
                    onValueChange = { v -> values[f.name + "_bn"] = f.max?.let { v.take(it) } ?: v },
                    label = { Text(stringResource(R.string.web_in_bangla, fieldLabel(f.name))) },
                    enabled = editable,
                    singleLine = !long,
                    minLines = if (long) 3 else 1,
                    shape = MaterialTheme.shapes.large,
                    modifier = Modifier.fillMaxWidth(),
                )
            }
        }
    }
}

/** Desktop form rows: two short one-line fields side by side; long text, switches, choices and fields with a Bangla box get a row each. */
private fun desktopFieldRows(fields: List<WebField>): List<List<WebField>> {
    val rows = mutableListOf<List<WebField>>()
    var pending: WebField? = null
    fields.forEach { f ->
        val short = f.kind !in setOf("long", "bool", "enum") && !f.bangla
        if (!short) {
            pending?.let { rows.add(listOf(it)) }
            pending = null
            rows.add(listOf(f))
        } else if (pending == null) {
            pending = f
        } else {
            rows.add(listOf(pending!!, f))
            pending = null
        }
    }
    pending?.let { rows.add(listOf(it)) }
    return rows
}

private fun formJson(fields: List<WebField>, values: Map<String, String>, flags: Map<String, Boolean>): JsonObject = buildJsonObject {
    fields.forEach { f ->
        when (f.kind) {
            "bool" -> put(f.name, flags[f.name] ?: false)
            "int" -> {
                val n = values[f.name]?.trim()?.toLongOrNull()
                if (n != null) put(f.name, n) else put(f.name, JsonNull)
            }
            else -> {
                val v = values[f.name]?.trim().orEmpty()
                if (v.isEmpty()) put(f.name, JsonNull) else put(f.name, v)
            }
        }
        if (f.bangla) {
            val bn = values[f.name + "_bn"]?.trim().orEmpty()
            if (bn.isEmpty()) put(f.name + "_bn", JsonNull) else put(f.name + "_bn", bn)
        }
    }
}

// ================================================================ the Next.js site's settings

@Composable
fun WebSettingsScreen(
    session: Session,
    load: suspend (Long) -> WebSettingsResponse,
    save: suspend (Long, JsonObject) -> WebSettingsResponse,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    initialCompany: Long? = null,
) {
    val companies = session.user.companies
    var companyId by remember { mutableStateOf(companies.firstOrNull { it.id == initialCompany }?.id ?: companies.firstOrNull()?.id) }
    var reload by remember { mutableIntStateOf(0) }
    val actor = rememberActor(onSignedOut) { reload++ }

    PageFrame(stringResource(R.string.web_settings), session, onBack, info = stringResource(R.string.web_settings_info)) {
        Column(Modifier.fillMaxSize()) {
            // The website picked on the Website page decides it; the chips show only when nothing was picked there.
            if (companies.size > 1 && initialCompany == null) {
                Box(Modifier.padding(horizontal = 16.dp, vertical = 4.dp).horizontalScroll(rememberScrollState())) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        companies.forEach { c -> SoftChip(c.name, c.id == companyId, { companyId = c.id }) }
                    }
                }
            }
            val cid = companyId
            if (cid == null) {
                EmptyBento(stringResource(R.string.empty_list), "ill_empty_box")
                return@Column
            }
            Loadable({ load(cid) }, onSignedOut, reloadKey = "$cid|$reload") { data ->
                val values = remember(data) { mutableStateMapOf<String, String>().apply { data.fields.forEach { f -> put(f.name, data.settings.text(f.name)); if (f.bangla) put(f.name + "_bn", data.settings.text(f.name + "_bn")) } } }
                val flags = remember(data) { mutableStateMapOf<String, Boolean>().apply { data.fields.filter { it.kind == "bool" }.forEach { f -> put(f.name, data.settings.flag(f.name)) } } }
                if (isDesktop()) {
                    // Desktop: a form of reading width, short fields two to a row (DESKTOP-WEB-PLAN.md).
                    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp)) {
                        DesktopNarrow(760.dp) {
                            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                                desktopFieldRows(data.fields).forEach { row ->
                                    if (row.size == 1) {
                                        FieldInput(row[0], values, flags, data.canEdit)
                                    } else {
                                        Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.Top) {
                                            row.forEach { f -> Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) { FieldInput(f, values, flags, data.canEdit) } }
                                        }
                                    }
                                }
                                if (data.canEdit) {
                                    Spacer(Modifier.height(4.dp))
                                    LimeActionButton(stringResource(R.string.save), { actor.go { save(cid, formJson(data.fields, values, flags)); null } }, Modifier.widthIn(max = 420.dp).fillMaxWidth().handCursor(), enabled = !actor.busy)
                                }
                            }
                        }
                        Spacer(Modifier.height(pageBottom()))
                    }
                    return@Loadable
                }
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                    verticalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    data.fields.forEach { f -> FieldInput(f, values, flags, data.canEdit) }
                    if (data.canEdit) {
                        LimeActionButton(stringResource(R.string.save), { actor.go { save(cid, formJson(data.fields, values, flags)); null } }, Modifier.fillMaxWidth(), enabled = !actor.busy)
                    }
                    Spacer(Modifier.height(pageBottom()))
                }
            }
        }
    }
    ActorError(actor)
}

// ================================================================ staff sheets

@Composable
fun WebSheetsScreen(
    session: Session,
    load: suspend () -> WebSheetList,
    create: suspend (Long, WebNewSheetRequest) -> WebSheet,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** The website picked on the Website page: a new sheet goes there without asking again. */
    initialCompany: Long? = null,
    onOpen: (WebSheet) -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    val actor = rememberActor(onSignedOut) { reload++ }
    var adding by remember { mutableStateOf<WebSheetList?>(null) }
    var lastList by remember { mutableStateOf<WebSheetList?>(null) }

    PageFrame(
        stringResource(R.string.web_sheets), session, onBack,
        action = { NewPill(stringResource(R.string.web_add), { adding = lastList ?: WebSheetList() }) },
    ) {
        Loadable(load, onSignedOut, reloadKey = reload) { list ->
            lastList = list
            CardList(list.items) { sheet ->
                RowCard(onClick = { onOpen(sheet) }) {
                    Title(sheet.title)
                    Muted(listOfNotNull(sheet.companyName, sheet.visibilityLabel, sheet.updatedByName).filter { it.isNotBlank() }.joinToString(" · "), maxLines = 1)
                    Muted(stringResource(R.string.web_sheet_size, sheet.rows, sheet.cols) + " · " + webTime(sheet.updatedAt), maxLines = 1)
                }
            }
        }
    }

    adding?.let { list ->
        val companies = session.user.companies
        var title by remember { mutableStateOf("") }
        var template by remember { mutableStateOf(list.templates.firstOrNull()?.value ?: "blank") }
        var visibility by remember { mutableStateOf(list.visibilities.firstOrNull()?.value ?: "team") }
        var companyId by remember { mutableStateOf(companies.firstOrNull { it.id == initialCompany }?.id ?: companies.singleOrNull()?.id ?: companies.firstOrNull()?.id) }
        AlertDialog(
            onDismissRequest = { if (!actor.busy) adding = null },
            title = { Text(stringResource(R.string.web_sheet_new)) },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    OutlinedTextField(title, { title = it.take(120) }, label = { Text(stringResource(R.string.web_sheet_name)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    if (companies.size > 1 && initialCompany == null) OptionChips(companies.map { WebOption(it.id.toString(), it.name) }, companyId?.toString()) { companyId = it.toLongOrNull() }
                    if (list.templates.isNotEmpty()) OptionChips(list.templates, template) { template = it }
                    if (list.visibilities.isNotEmpty()) OptionChips(list.visibilities, visibility) { visibility = it }
                }
            },
            confirmButton = {
                DialogButtons(actor.busy, stringResource(R.string.save), okEnabled = title.isNotBlank() && companyId != null) {
                    val cid = companyId ?: return@DialogButtons
                    actor.go { val made = create(cid, WebNewSheetRequest(title.trim(), template, visibility)); adding = null; onOpen(made); null }
                }
            },
            dismissButton = { TextButton(onClick = { adding = null }, enabled = !actor.busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
    ActorError(actor)
}

/** The most cells the phone edits at once; a bigger sheet is shown, and edited on the web. */
private const val MAX_PHONE_CELLS = 2500

@Composable
fun WebSheetScreen(
    session: Session,
    load: suspend () -> WebSheet,
    save: suspend (JsonObject) -> WebSheet,
    delete: suspend (String) -> OkMessage,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    val actor = rememberActor(onSignedOut) { reload++ }
    var deleting by remember { mutableStateOf<WebSheet?>(null) }

    PageFrame(stringResource(R.string.web_sheets), session, onBack, info = stringResource(R.string.web_sheet_conflict_note)) {
        Loadable(load, onSignedOut, reloadKey = reload) { sheet ->
            val grid = remember(sheet.id, sheet.updatedAt) { SheetGrid.from(sheet.data) }
            var title by remember(sheet.id, sheet.updatedAt) { mutableStateOf(sheet.title) }
            val canEdit = grid.cellCount() <= MAX_PHONE_CELLS
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                OutlinedTextField(title, { title = it.take(120) }, label = { Text(stringResource(R.string.web_sheet_name)) }, singleLine = true, modifier = if (isDesktop()) Modifier.widthIn(max = 560.dp).fillMaxWidth() else Modifier.fillMaxWidth())
                Muted(listOfNotNull(sheet.companyName, sheet.visibilityLabel, sheet.updatedByName?.let { stringResource(R.string.web_sheet_saved_by, it) }).joinToString(" · "))
                if (!canEdit) Muted(stringResource(R.string.web_sheet_too_big), maxLines = 3)
                Box(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState())) {
                    Column {
                        if (grid.headers.any { it.isNotBlank() }) {
                            Row { grid.headers.forEach { h -> Text(h, style = MaterialTheme.typography.labelLarge, color = Ims.Ink, modifier = Modifier.width(120.dp).padding(4.dp)) } }
                        }
                        grid.rows.forEachIndexed { r, row ->
                            Row {
                                row.forEachIndexed { c, cell ->
                                    BasicTextField(
                                        value = cell,
                                        onValueChange = { v -> if (canEdit) grid.set(r, c, v) },
                                        readOnly = !canEdit,
                                        textStyle = TextStyle(fontSize = 14.sp, color = Ims.Ink),
                                        modifier = Modifier.width(120.dp).border(BorderStroke(1.dp, Ims.Outline), RoundedCornerShape(2.dp)).padding(6.dp),
                                    )
                                }
                            }
                        }
                    }
                }
                if (canEdit) {
                    // Desktop: the two buttons keep a reading width (no buttons stretched across the page).
                    Row(if (isDesktop()) Modifier.widthIn(max = 560.dp) else Modifier, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        TintPillButton(stringResource(R.string.web_sheet_add_row), { grid.addRow() }, Modifier.weight(1f), tone = Pastel.Sky)
                        LimeActionButton(stringResource(R.string.save), {
                            actor.go {
                                save(buildJsonObject {
                                    put("title", title.trim())
                                    put("data", grid.toJson(sheet.data))
                                    put("base_updated_at", sheet.updatedAt)
                                })
                                null
                            }
                        }, Modifier.weight(1f), enabled = !actor.busy && title.isNotBlank())
                    }
                }
                if (sheet.canDelete) TextButton(onClick = { deleting = sheet }, enabled = !actor.busy) { Text(stringResource(R.string.web_delete), color = Ims.Red) }
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    deleting?.let { s ->
        TypeNameDialog(s.title, actor, onClose = { deleting = null }) { typed -> delete(typed).message.also { deleting = null; onBack() } }
    }
    ActorError(actor)
}

/** The sheet's grid as text cells (formulas stay as typed, "=…"); the rest of the website's sheet data is kept. */
private class SheetGrid(val headers: List<String>, val rows: SnapshotStateList<SnapshotStateList<String>>) {
    fun cellCount() = rows.sumOf { it.size }

    fun set(r: Int, c: Int, v: String) {
        rows[r][c] = v
    }

    fun addRow() {
        val width = maxOf(headers.size, rows.maxOfOrNull { it.size } ?: 0, 1)
        rows.add(mutableStateListOf<String>().apply { repeat(width) { add("") } })
    }

    fun toJson(original: JsonObject?): JsonObject = buildJsonObject {
        original?.forEach { (k, v) -> if (k != "data") put(k, v) }
        put("data", JsonArray(rows.map { row -> JsonArray(row.map { JsonPrimitive(it) }) }))
    }

    companion object {
        fun from(data: JsonObject?): SheetGrid {
            val headers = (data?.get("columns") as? JsonArray)?.map { col -> (col as? JsonObject)?.text("title").orEmpty() }.orEmpty()
            val raw = (data?.get("data") as? JsonArray).orEmpty()
            val width = maxOf(headers.size, raw.maxOfOrNull { (it as? JsonArray)?.size ?: 0 } ?: 0, 1)
            val rows = mutableStateListOf<SnapshotStateList<String>>()
            raw.forEach { row ->
                val cells = (row as? JsonArray)?.map { cell: JsonElement -> cell.plain() }.orEmpty()
                rows.add(mutableStateListOf<String>().apply { addAll(cells); while (size < width) add("") })
            }
            return SheetGrid(headers, rows)
        }
    }
}
