package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.ColumnScope
import com.zamzamint.ims.ui.desktop.desktopColumns
import com.zamzamint.ims.ui.desktop.gridItems
import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.ui.desktop.isDesktop
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.horizontalScroll
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.ui.pages.NotificationDialog
import com.zamzamint.ims.ui.pages.notificationTime
import com.zamzamint.ims.ui.pages.rememberNotificationReads
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.automirrored.outlined.NoteAdd
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.Apartment
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Checklist
import androidx.compose.material.icons.outlined.DynamicFeed
import androidx.compose.material.icons.outlined.Forum
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Language
import androidx.compose.material.icons.outlined.Layers
import androidx.compose.material.icons.outlined.Lightbulb
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Mail
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.NotificationsActive
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.PersonAdd
import androidx.compose.material.icons.outlined.PhotoCamera
import androidx.compose.material.icons.outlined.Savings
import androidx.compose.material.icons.outlined.SupportAgent
import androidx.compose.material.icons.outlined.SwapHoriz
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material.icons.outlined.VerifiedUser
import androidx.compose.material3.Icon
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.data.OfficeMode
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.NotificationRow
import com.zamzamint.ims.data.ProfileInfo
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.TodoItem
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.home.erpRoleLabel
import kotlinx.coroutines.launch

/*
 * Staff-only versions of the navbar pages (owner 2026-12-09: "notification, approval and More
 * pages still look like the executive command center"): Approvals (office work), Notifications,
 * More and Profile. Same loaders, same to-do keys, same password rules as ui/pages/; only the
 * look is the Staff one. The CEO keeps the pages in ui/pages/.
 */

// ================================================================ Approvals (office work)

@Composable
fun StaffApprovalsScreen(
    session: Session,
    load: suspend () -> List<TodoItem>,
    onSignedOut: () -> Unit,
    onMoney: () -> Unit,
    onKyc: () -> Unit,
    onRequests: () -> Unit,
    onDrafts: () -> Unit,
    onProposals: () -> Unit,
    onSupport: () -> Unit,
    onSettlements: () -> Unit,
    onCapital: () -> Unit,
    onBatches: () -> Unit,
    onUpdates: () -> Unit,
    onFeed: () -> Unit,
    onInvites: () -> Unit,
    onCompanies: () -> Unit,
) {
    val webOnly = stringResource(R.string.web_for_now)
    // Same keys as OfficeWorkScreen; lines the app does not cover yet stay on the website.
    fun open(key: String) = when (key) {
        "pending_money" -> onMoney()
        "kyc" -> onKyc()
        "requests" -> onRequests()
        "proposals" -> onProposals()
        "support" -> onSupport()
        "payouts" -> onSettlements()
        "capital_returns" -> onCapital()
        else -> com.zamzamint.ims.ui.components.AppToast.info(webOnly)
    }

    StaffPageFrame(session, stringResource(R.string.nav_approvals), stringResource(R.string.staff_approvals_b), onBack = null) {
        Loadable(load, onSignedOut) { items ->
            val count = { key: String -> items.firstOrNull { it.key == key }?.count ?: 0 }
            val total = items.sumOf { it.count }
            val next = items.firstOrNull { it.count > 0 }
            val more = listOf(
                Triple(R.string.drafts_title, Icons.AutoMirrored.Outlined.NoteAdd to Tint.Sky, onDrafts),
                Triple(R.string.proposals_title, Icons.Outlined.Lightbulb to Tint.Lavender, onProposals),
                Triple(R.string.settlements_title, Icons.Outlined.AccountBalance to Tint.Lime, onSettlements),
                Triple(R.string.capital_title, Icons.Outlined.Savings to Tint.Amber, onCapital),
                Triple(R.string.batches_title, Icons.Outlined.Layers to Tint.Mint, onBatches),
                Triple(R.string.support_title, Icons.Outlined.SupportAgent to Tint.Sky, onSupport),
                Triple(R.string.project_updates_title, Icons.Outlined.PhotoCamera to Tint.Peach, onUpdates),
                Triple(R.string.feed_title, Icons.Outlined.DynamicFeed to Tint.Lavender, onFeed),
                Triple(R.string.invites_title, Icons.Outlined.PersonAdd to Tint.Mint, onInvites),
                Triple(R.string.all_companies_title, Icons.Outlined.Apartment to Tint.Plain, onCompanies),
            )
            if (isDesktop()) {
                // Desktop: the lime hero and the five counters in one Bento row, the lists as grids.
                val cols = desktopColumns(minCell = 320.dp, max = 3)
                LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(top = 8.dp, bottom = 28.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item {
                        Row(Modifier.padding(horizontal = 16.dp).height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                            Column(
                                Modifier.weight(1f).fillMaxHeight().clip(RoundedCornerShape(30.dp)).background(Staff.Lime).padding(18.dp),
                            ) {
                                CardHeader(Icons.Outlined.TaskAlt, stringResource(R.string.todo_section), null, onLime = true)
                                Spacer(Modifier.height(14.dp))
                                BigNumber(total.toString(), 52.sp)
                                Text(
                                    stringResource(if (total > 0) R.string.approvals_pending else R.string.approvals_all_clear),
                                    style = staffText(15.sp, FontWeight.Medium), maxLines = 1, overflow = TextOverflow.Ellipsis,
                                )
                                Spacer(Modifier.weight(1f).height(14.dp))
                                Box(Modifier.handCursor()) {
                                    StaffActionPill(stringResource(R.string.review_next), strong = true, enabled = next != null) { next?.let { open(it.key) } }
                                }
                            }
                            Column(Modifier.weight(1.5f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                                Row(Modifier.weight(1f), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                                    StatBento(stringResource(R.string.bento_money), count("pending_money").toString(), Icons.Outlined.Payments, lime = false, modifier = Modifier.weight(1f).fillMaxHeight().handCursor(), onClick = onMoney)
                                    StatBento(stringResource(R.string.bento_kyc), count("kyc").toString(), Icons.Outlined.VerifiedUser, lime = false, modifier = Modifier.weight(1f).fillMaxHeight().handCursor(), onClick = onKyc)
                                }
                                Row(Modifier.weight(1f), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                                    StatBento(stringResource(R.string.bento_proposals), count("proposals").toString(), Icons.Outlined.Lightbulb, lime = false, modifier = Modifier.weight(1f).fillMaxHeight().handCursor(), onClick = onProposals)
                                    StatBento(stringResource(R.string.bento_support), count("support").toString(), Icons.Outlined.SupportAgent, lime = false, modifier = Modifier.weight(1f).fillMaxHeight().handCursor(), onClick = onSupport)
                                    StatBento(stringResource(R.string.bento_requests), count("requests").toString(), Icons.Outlined.Forum, lime = false, modifier = Modifier.weight(1f).fillMaxHeight().handCursor(), onClick = onRequests)
                                }
                            }
                        }
                    }
                    item { Box(Modifier.padding(horizontal = 16.dp)) { SectionHead(stringResource(R.string.todo_section)) } }
                    if (items.isEmpty()) item { Box(Modifier.padding(horizontal = 16.dp)) { StaffEmpty() } }
                    gridItems(items, cols, key = { it.key }) { item ->
                        val (icon, tint) = todoLook(item.key)
                        Box(Modifier.handCursor()) {
                            StaffRow(icon, tint, com.zamzamint.ims.ui.pages.todoLabel(item), onClick = { open(item.key) }, showArrow = false) {
                                StaffPill(item.count.toString(), if (item.tone == "danger" && item.count > 0) Tint.Rose else if (item.count > 0) Tint.Lime else Tint.Plain, height = 24.dp)
                            }
                        }
                    }
                    item { Box(Modifier.padding(horizontal = 16.dp)) { SectionHead(stringResource(R.string.more_office_work)) } }
                    gridItems(more, cols, key = { it.first.key }) { (title, look, go) ->
                        Box(Modifier.handCursor()) { StaffRow(look.first, look.second, stringResource(title), onClick = go) }
                    }
                }
                return@Loadable
            }
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 110.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                // Lime hero: how much waits, one black pill to the next waiting job.
                item {
                    Column(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(30.dp)).background(Staff.Lime).padding(18.dp),
                    ) {
                        CardHeader(Icons.Outlined.TaskAlt, stringResource(R.string.todo_section), null, onLime = true)
                        Spacer(Modifier.height(14.dp))
                        BigNumber(total.toString(), 52.sp)
                        Text(
                            stringResource(if (total > 0) R.string.approvals_pending else R.string.approvals_all_clear),
                            style = staffText(15.sp, FontWeight.Medium), maxLines = 1, overflow = TextOverflow.Ellipsis,
                        )
                        Spacer(Modifier.height(14.dp))
                        StaffActionPill(stringResource(R.string.review_next), strong = true, enabled = next != null) { next?.let { open(it.key) } }
                    }
                }
                item {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        StatBento(stringResource(R.string.bento_money), count("pending_money").toString(), Icons.Outlined.Payments, lime = false, modifier = Modifier.weight(1f), onClick = onMoney)
                        StatBento(stringResource(R.string.bento_kyc), count("kyc").toString(), Icons.Outlined.VerifiedUser, lime = false, modifier = Modifier.weight(1f), onClick = onKyc)
                    }
                }
                item {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        StatBento(stringResource(R.string.bento_proposals), count("proposals").toString(), Icons.Outlined.Lightbulb, lime = false, modifier = Modifier.weight(1f), onClick = onProposals)
                        StatBento(stringResource(R.string.bento_support), count("support").toString(), Icons.Outlined.SupportAgent, lime = false, modifier = Modifier.weight(1f), onClick = onSupport)
                        StatBento(stringResource(R.string.bento_requests), count("requests").toString(), Icons.Outlined.Forum, lime = false, modifier = Modifier.weight(1f), onClick = onRequests)
                    }
                }
                item { SectionHead(stringResource(R.string.todo_section)) }
                if (items.isEmpty()) item { StaffEmpty() }
                items(items) { item ->
                    val (icon, tint) = todoLook(item.key)
                    StaffRow(icon, tint, com.zamzamint.ims.ui.pages.todoLabel(item), onClick = { open(item.key) }, showArrow = false) {
                        StaffPill(item.count.toString(), if (item.tone == "danger" && item.count > 0) Tint.Rose else if (item.count > 0) Tint.Lime else Tint.Plain, height = 24.dp)
                    }
                }
                item { SectionHead(stringResource(R.string.more_office_work)) }
                items(more) { (title, look, go) -> StaffRow(look.first, look.second, stringResource(title), onClick = go) }
            }
        }
    }
}

private fun todoLook(key: String): Pair<ImageVector, Tint> = when (key) {
    "pending_money" -> Icons.Outlined.Payments to Tint.Lime
    "kyc" -> Icons.Outlined.VerifiedUser to Tint.Mint
    "proposals" -> Icons.Outlined.Lightbulb to Tint.Lavender
    "support" -> Icons.Outlined.SupportAgent to Tint.Sky
    "requests" -> Icons.Outlined.Forum to Tint.Peach
    "payouts" -> Icons.Outlined.AccountBalance to Tint.Lime
    "capital_returns" -> Icons.Outlined.Savings to Tint.Amber
    else -> Icons.Outlined.Checklist to Tint.Plain
}

// ================================================================ Notifications

@Composable
fun StaffNotificationsScreen(
    session: Session,
    load: suspend () -> List<NotificationRow>,
    onSignedOut: () -> Unit,
    markRead: suspend (String) -> Unit = {},
    markAllRead: suspend () -> Unit = {},
    onUnreadChanged: (Int) -> Unit = {},
    onOpen: ((NotificationRow) -> Unit)? = null,
) {
    var onlyNew by rememberSaveable { mutableStateOf(false) }
    StaffPageFrame(session, stringResource(R.string.notifications_title), stringResource(R.string.staff_notif_b), onBack = null) {
        Loadable(load, onSignedOut) { loaded ->
            // Every card opens the whole message and marks it read (STF-006, CEO-030).
            val reads = rememberNotificationReads(loaded, markRead, markAllRead, onUnreadChanged)
            val all = reads.rows
            val unread = all.count { !it.read }
            val rows = if (onlyNew) all.filter { !it.read } else all
            if (isDesktop()) {
                // Desktop: chips and the two counters on one line, the messages as a grid of cards.
                val cols = desktopColumns(minCell = 420.dp, max = 3)
                LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(top = 6.dp, bottom = 28.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item {
                        Row(Modifier.padding(horizontal = 16.dp), horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
                            StatBento(stringResource(R.string.notif_unread_label), Money.digits(unread.toString()), Icons.Outlined.NotificationsActive, lime = true, modifier = Modifier.width(240.dp).handCursor()) { onlyNew = true }
                            StatBento(stringResource(R.string.notif_total_label), Money.digits(all.size.toString()), Icons.Outlined.Inbox, lime = false, modifier = Modifier.width(240.dp).handCursor()) { onlyNew = false }
                            Spacer(Modifier.weight(1f))
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.filter_all), !onlyNew, count = all.size) { onlyNew = false } }
                                Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.filter_new), onlyNew, count = unread) { onlyNew = true } }
                                if (unread > 0) Box(Modifier.handCursor()) { StaffChip(stringResource(R.string.notif_mark_all_read), false) { reads.readAll() } }
                            }
                        }
                    }
                    if (rows.isEmpty()) item { Box(Modifier.padding(horizontal = 16.dp)) { StaffEmpty() } }
                    gridItems(rows, cols, key = { it.id }) { n ->
                        Box(Modifier.handCursor()) { NotificationLine(n, onOpen != null && n.target != null) { reads.open(n) } }
                    }
                }
            } else LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = 110.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                item {
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        StaffChip(stringResource(R.string.filter_all), !onlyNew, count = all.size) { onlyNew = false }
                        StaffChip(stringResource(R.string.filter_new), onlyNew, count = unread) { onlyNew = true }
                        if (unread > 0) StaffChip(stringResource(R.string.notif_mark_all_read), false) { reads.readAll() }
                    }
                }
                item {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        StatBento(stringResource(R.string.notif_unread_label), Money.digits(unread.toString()), Icons.Outlined.NotificationsActive, lime = true, modifier = Modifier.weight(1f)) { onlyNew = true }
                        StatBento(stringResource(R.string.notif_total_label), Money.digits(all.size.toString()), Icons.Outlined.Inbox, lime = false, modifier = Modifier.weight(1f)) { onlyNew = false }
                    }
                }
                if (rows.isEmpty()) item { StaffEmpty() }
                items(rows, key = { it.id }) { n -> NotificationLine(n, onOpen != null && n.target != null) { reads.open(n) } }
            }
            reads.opened?.let { n ->
                NotificationDialog(n, onOpen?.takeIf { n.target != null }?.let { open -> { reads.close(); open(n) } }) { reads.close() }
            }
        }
    }
}

private val notifTints = listOf(Tint.Lime, Tint.Sky, Tint.Lavender, Tint.Peach, Tint.Mint)

@Composable
private fun NotificationLine(n: NotificationRow, hasPage: Boolean, onClick: () -> Unit) {
    val tint = if (n.read) Tint.Plain else notifTints[(n.id.hashCode()).mod(notifTints.size)]
    StaffCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.Top) {
            TintIcon(if (n.read) Icons.Outlined.Notifications else Icons.Outlined.NotificationsActive, tint, size = 42.dp, iconSize = 20.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(n.title.ifBlank { n.body }, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                if (n.title.isNotBlank() && n.body.isNotBlank()) {
                    Text(n.body, style = staffText(12.5.sp, FontWeight.Normal, Staff.Muted), maxLines = 3, overflow = TextOverflow.Ellipsis)
                }
                notificationTime(n)?.let { Text(it, style = staffText(11.sp, FontWeight.Normal, Staff.Faint), modifier = Modifier.padding(top = 4.dp)) }
            }
            if (!n.read) Box(Modifier.padding(start = 8.dp, top = 4.dp).size(10.dp).clip(CircleShape).background(Staff.LimeStrong))
            if (hasPage) Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Staff.Muted, modifier = Modifier.padding(start = 4.dp))
        }
    }
}

// ================================================================ More

@Composable
fun StaffMoreScreen(
    session: Session,
    officeMode: OfficeMode,
    onSwitchOfficeMode: (() -> Unit)?,
    onProfile: () -> Unit,
    onSignOut: () -> Unit,
    onNotifications: (() -> Unit)?,
) {
    val user = session.user
    // The account card, language and view (left) and the links (right) share the phone pieces.
    val accountPart: @Composable ColumnScope.() -> Unit = {
        StaffLanguageCard()
        // Who is signed in.
        StaffCard(onClick = onProfile) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Initials(user.name, 58.dp)
                Spacer(Modifier.width(14.dp))
                Column(Modifier.weight(1f)) {
                    Text(user.name, style = staffText(18.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Spacer(Modifier.height(6.dp))
                    StaffPill(erpRoleLabel(user.erpRole, user.isOwner), Tint.Lime, height = 24.dp)
                }
                ArrowButton(null)
            }
        }
        Row(Modifier.height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            StatBento(
                stringResource(R.string.companies_title), Money.digits(user.companies.size.takeIf { it > 0 }?.toString() ?: "1"),
                Icons.Outlined.Apartment, lime = true, modifier = Modifier.weight(1f).fillMaxHeight(),
            )
            StatBento(
                stringResource(R.string.view_label),
                stringResource(if (officeMode == OfficeMode.Owner) R.string.view_executive else R.string.view_staff),
                Icons.Outlined.TaskAlt, lime = false, valueSize = 22.sp, modifier = Modifier.weight(1f).fillMaxHeight(),
            )
        }
        if (onSwitchOfficeMode != null) {
            // Quiet, unhighlighted corner switch (owner, 2026-12-08) — kept as quiet here.
            // Above the rows (CEO-033): below Sign out it sat under the floating bar.
            Row(Modifier.fillMaxWidth().padding(top = 6.dp), horizontalArrangement = Arrangement.End) {
                Row(
                    Modifier
                        .clip(CircleShape)
                        .background(Color.White.copy(alpha = 0.7f))
                        .border(1.dp, Color.White, CircleShape)
                        .pressable(onSwitchOfficeMode)
                        .padding(horizontal = 14.dp, vertical = 9.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Icon(Icons.Outlined.SwapHoriz, contentDescription = null, tint = Staff.Muted, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(6.dp))
                    Text(
                        stringResource(if (officeMode == OfficeMode.Owner) R.string.switch_to_staff_erp else R.string.switch_to_executive),
                        style = staffText(12.sp, FontWeight.Medium, Staff.Muted),
                    )
                }
            }
        }
    }
    val linksPart: @Composable ColumnScope.() -> Unit = {
        SectionHead(stringResource(R.string.profile_and_password))
        StaffRow(Icons.Outlined.Person, Tint.Lavender, stringResource(R.string.profile), stringResource(R.string.tile_password), onClick = onProfile)
        if (onNotifications != null) {
            StaffRow(Icons.Outlined.Notifications, Tint.Peach, stringResource(R.string.nav_notifications), stringResource(R.string.tile_open), onClick = onNotifications)
        }
        StaffRow(Icons.AutoMirrored.Outlined.Logout, Tint.Rose, stringResource(R.string.sign_out), stringResource(R.string.tile_bye), onClick = onSignOut)
    }
    StaffPageFrame(session, stringResource(R.string.more_title), stringResource(R.string.staff_more_b), onBack = null) {
        if (isDesktop()) {
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 28.dp)) {
                Row(Modifier.widthIn(max = 1040.dp), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Top) {
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp), content = accountPart)
                    Column(Modifier.weight(1f).handCursor(), verticalArrangement = Arrangement.spacedBy(10.dp), content = linksPart)
                }
            }
            return@StaffPageFrame
        }
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 110.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            accountPart()
            linksPart()
        }
    }
}

@Composable
private fun Initials(name: String, size: androidx.compose.ui.unit.Dp) {
    val letters = name.split(' ').filter { it.isNotBlank() }.take(2).joinToString("") { it.first().uppercase() }.ifBlank { "?" }
    Box(Modifier.size(size).clip(CircleShape).background(Staff.Ink), contentAlignment = Alignment.Center) {
        Text(letters, style = staffText((size.value / 2.6f).sp, FontWeight.SemiBold, Staff.Lime))
    }
}

/** Bangla / English toggle for every Android version (minSdk 26+). */
@Composable
internal fun StaffLanguageCard() {
    val current = com.zamzamint.ims.data.AppLanguage.current()
    StaffCard {
        CardHeader(Icons.Outlined.Language, stringResource(R.string.language), null)
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            StaffChip(stringResource(R.string.language_bangla), current == "bn") { com.zamzamint.ims.data.AppLanguage.set("bn") }
            StaffChip(stringResource(R.string.language_english), current != "bn") { com.zamzamint.ims.data.AppLanguage.set("en") }
        }
    }
}

// ================================================================ Profile

@Composable
fun StaffProfileScreen(
    session: Session,
    load: suspend () -> ProfileInfo,
    changePassword: suspend (current: String, new: String, confirm: String) -> Session,
    onPasswordChanged: (Session) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    StaffPageFrame(session, stringResource(R.string.profile), stringResource(R.string.staff_profile_b), onBack) {
        Loadable(load, onSignedOut) { p ->
            if (isDesktop()) {
                // Desktop: who you are on the left, the password card on the right.
                Column(Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 28.dp)) {
                    Row(Modifier.widthIn(max = 1040.dp), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.Top) {
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(30.dp)).background(Staff.Lime).padding(18.dp)) {
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Initials(p.name, 64.dp)
                                    Spacer(Modifier.width(14.dp))
                                    Column(Modifier.weight(1f)) {
                                        Text(p.name, style = staffText(20.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                                        Spacer(Modifier.height(8.dp))
                                        StaffPill(erpRoleLabel(p.erpRole, p.isOwner), Tint.Plain, height = 26.dp, white = true)
                                    }
                                }
                            }
                            StaffRow(Icons.Outlined.Call, Tint.Mint, title = p.phone ?: "—", note = stringResource(R.string.field_phone), onClick = null, titleMaxLines = 2)
                            StaffRow(Icons.Outlined.Mail, Tint.Sky, title = p.email ?: "—", note = stringResource(R.string.field_email), onClick = null, titleMaxLines = 2)
                            StaffRow(Icons.Outlined.Info, Tint.Plain, stringResource(R.string.profile_change_note), onClick = null, titleMaxLines = 3)
                        }
                        Column(Modifier.weight(1f)) { StaffPasswordCard(session, changePassword, onPasswordChanged, onSignedOut) }
                    }
                }
                return@Loadable
            }
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 110.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(30.dp)).background(Staff.Lime).padding(18.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Initials(p.name, 64.dp)
                        Spacer(Modifier.width(14.dp))
                        Column(Modifier.weight(1f)) {
                            Text(p.name, style = staffText(20.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
                            Spacer(Modifier.height(8.dp))
                            StaffPill(erpRoleLabel(p.erpRole, p.isOwner), Tint.Plain, height = 26.dp, white = true)
                        }
                    }
                }
                StaffRow(Icons.Outlined.Call, Tint.Mint, title = p.phone ?: "—", note = stringResource(R.string.field_phone), onClick = null, titleMaxLines = 2)
                StaffRow(Icons.Outlined.Mail, Tint.Sky, title = p.email ?: "—", note = stringResource(R.string.field_email), onClick = null, titleMaxLines = 2)
                StaffRow(Icons.Outlined.Info, Tint.Plain, stringResource(R.string.profile_change_note), onClick = null, titleMaxLines = 3)
                StaffPasswordCard(session, changePassword, onPasswordChanged, onSignedOut)
            }
        }
    }
}

/** Same steps as the shared PasswordCard: fill all, new == again, the server checks the rest. */
@Composable
private fun StaffPasswordCard(
    session: Session,
    changePassword: suspend (String, String, String) -> Session,
    onPasswordChanged: (Session) -> Unit,
    onSignedOut: () -> Unit,
) {
    var current by remember { mutableStateOf("") }
    var new by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var localError by remember { mutableStateOf<org.jetbrains.compose.resources.StringResource?>(null) }
    var done by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    StaffCard {
        CardHeader(Icons.Outlined.Lock, stringResource(R.string.change_password), null)
        Spacer(Modifier.height(12.dp))
        if (session.sample) {
            Text(stringResource(R.string.sample_no_change), style = staffText(13.sp, FontWeight.Normal, Staff.Muted))
            return@StaffCard
        }
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            PasswordField(current, { current = it; done = false }, stringResource(R.string.field_current_password))
            PasswordField(new, { new = it; done = false }, stringResource(R.string.field_new_password))
            PasswordField(confirm, { confirm = it; done = false }, stringResource(R.string.field_confirm_new_password))
            ErrorLine(localError?.let { stringResource(it) } ?: error?.let { errorText(it) })
            if (done) {
                Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Tint.Mint.bg).padding(12.dp)) {
                    Text(stringResource(R.string.password_changed_note), style = staffText(13.sp, FontWeight.Normal))
                }
            }
            Spacer(Modifier.height(4.dp))
            StaffActionPill(stringResource(R.string.action_reset_password), strong = true, enabled = !busy) {
                localError = when {
                    current.isBlank() || new.isBlank() -> R.string.error_fill_all
                    new != confirm -> R.string.error_passwords_differ
                    else -> null
                }
                if (localError != null) return@StaffActionPill
                busy = true
                error = null
                scope.launch {
                    runCatching { changePassword(current, new, confirm) }
                        .onSuccess { s ->
                            current = ""; new = ""; confirm = ""
                            done = true
                            onPasswordChanged(s)
                        }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }
        }
    }
}

@Composable
private fun PasswordField(value: String, onChange: (String) -> Unit, label: String) {
    OutlinedTextField(
        value, onChange,
        label = { Text(label) },
        singleLine = true,
        visualTransformation = PasswordVisualTransformation(),
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, autoCorrectEnabled = false),
        shape = RoundedCornerShape(18.dp),
        modifier = Modifier.fillMaxWidth(),
    )
}
