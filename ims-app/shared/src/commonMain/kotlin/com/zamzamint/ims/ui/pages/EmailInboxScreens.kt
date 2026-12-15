package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ceoSized
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.expandHorizontally
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.shrinkHorizontally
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
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.Reply
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.DrawerValue
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalDrawerSheet
import androidx.compose.material3.ModalNavigationDrawer
import androidx.compose.material3.NavigationDrawerItem
import androidx.compose.material3.NavigationDrawerItemDefaults
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextField
import androidx.compose.material3.TextFieldDefaults
import androidx.compose.material3.rememberDrawerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.EmailAttachmentRow
import com.zamzamint.ims.data.EmailMessageRow
import com.zamzamint.ims.data.EmailThreadList
import com.zamzamint.ims.data.EmailThreadRow
import com.zamzamint.ims.data.MailFile
import com.zamzamint.ims.data.MailboxOption
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.SoftBackground
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import com.zamzamint.ims.platform.Strings

/*
 * The executive's built-in e-mail inbox (owner, 2026-12-08): the first tile of "More work".
 * The business mailboxes are connected by the owner on the website ("Email inbox settings");
 * the app reads, answers and writes through the ERP (`office/email/...`, permission
 * `crm.view` to read, `crm.manage` to send), only in the mailboxes this person may open.
 *
 * Look (owner, 2026-12-11): laid out like the Gmail app — a round search bar with the menu,
 * one soft card per conversation, a floating "Compose" button and a side drawer for folders,
 * mailboxes and alerts — but in the app's light white + lime style (DESIGN.md §9).
 */

/** Gmail's whisper-grey search bar, in our light neutral. */
private val MailBar = Color(0xFFF0F2EE)
private val MailLine = Color(0xFFECEEE9)

private val folders: List<Triple<String, org.jetbrains.compose.resources.StringResource, ImageVector>>
    @Composable get() = listOf(
    Triple("inbox", R.string.email_tab_inbox, CeoIcons.Inbox),
    Triple("sent", R.string.email_tab_sent, CeoIcons.Send),
    Triple("archived", R.string.email_tab_archived, CeoIcons.Archive),
    Triple("spam", R.string.email_tab_spam, CeoIcons.Report),
    Triple("trash", R.string.email_tab_trash, CeoIcons.Delete),
)

@Composable
fun EmailInboxScreen(
    session: Session,
    loadThreads: suspend (folder: String, q: String) -> EmailThreadList,
    onCompose: suspend (companyId: Long, mailboxId: Long, to: String, subject: String, html: String, files: List<MailFile>) -> String?,
    onSetNotify: suspend (companyId: Long, mailboxId: Long, on: Boolean) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenThread: (EmailThreadRow) -> Unit,
) {
    var folder by rememberSaveable { mutableStateOf("inbox") }
    var box by rememberSaveable { mutableStateOf<Long?>(null) }
    // Company first (owner 2026-12-10): which company's mailboxes to read and write from.
    var company by rememberSaveable { mutableStateOf<Long?>(null) }
    val scope = rememberCoroutineScope()
    var notifyError by remember { mutableStateOf<Throwable?>(null) }
    var query by rememberSaveable { mutableStateOf("") }
    var typing by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var composeFrom by remember { mutableStateOf<List<MailboxOption>?>(null) }
    var latest by remember { mutableStateOf<EmailThreadList?>(null) }
    val drawer = rememberDrawerState(DrawerValue.Closed)
    val list = rememberLazyListState()
    val atTop by remember { derivedStateOf { list.firstVisibleItemIndex == 0 } }

    // Search a moment after the typing stops, not on every letter.
    LaunchedEffect(typing) {
        if (typing != query) {
            delay(400)
            query = typing
        }
    }
    // Composed only while the menu is open, so it is the newest back handler and wins over the page's own back.
    if (drawer.isOpen) PlatformBackHandler { scope.launch { drawer.close() } }

    val boxes = latest?.mailboxes.orEmpty().filter { company == null || it.companyId == company }
    val canWrite = latest?.canSend == true && boxes.isNotEmpty()

    ModalNavigationDrawer(
        drawerState = drawer,
        gesturesEnabled = drawer.isOpen,
        drawerContent = {
            ModalDrawerSheet(
                modifier = Modifier.width(300.dp),
                drawerContainerColor = Color.White,
                drawerShape = RoundedCornerShape(topEnd = 28.dp, bottomEnd = 28.dp),
            ) {
                MailDrawer(
                    data = latest,
                    company = company,
                    folder = folder,
                    box = box,
                    notifyError = notifyError,
                    onFolder = { folder = it; scope.launch { drawer.close() } },
                    onBox = { box = it; scope.launch { drawer.close() } },
                    onNotify = { m, on ->
                        notifyError = null
                        scope.launch {
                            runCatching { onSetNotify(m.companyId, m.id, on) }
                                .onSuccess { reload++ }
                                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else notifyError = e }
                        }
                    },
                )
            }
        },
    ) {
        SoftBackground {
            Column(Modifier.fillMaxSize().safeDrawingPadding()) {
                MailSearchBar(
                    value = typing,
                    onValueChange = { typing = it },
                    onSearch = { query = typing },
                    onBack = onBack,
                    onMenu = { scope.launch { drawer.open() } },
                    name = session.user.name,
                )
                if (session.sample) Box(Modifier.align(Alignment.CenterHorizontally).padding(bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
                Box(Modifier.weight(1f).fillMaxWidth()) {
                    Loadable({ loadThreads(folder, query).also { latest = it } }, onSignedOut, reloadKey = "$folder|$query|$reload") { data ->
                        val companies = data.mailboxes.distinctBy { it.companyId }
                        val shownBoxes = data.mailboxes.filter { company == null || it.companyId == company }
                        val rows = data.items.filter { (company == null || it.companyId == company) && (box == null || it.mailboxId == box) }
                        val unread = if (company == null && box == null) data.unreadTotal else rows.sumOf { it.unreadCount }
                        LazyColumn(
                            Modifier.fillMaxSize(),
                            state = list,
                            contentPadding = PaddingValues(start = 12.dp, end = 12.dp, top = 4.dp, bottom = 104.dp),
                            verticalArrangement = Arrangement.spacedBy(8.dp),
                        ) {
                            if (companies.size > 1) {
                                item {
                                    // The company button comes first (owner 2026-12-10), as light Gmail-style chips.
                                    Row(
                                        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 4.dp, vertical = 2.dp),
                                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                                    ) {
                                        MailChip(stringResource(R.string.inbox_all_companies), company == null, CeoIcons.Apps) { company = null; box = null }
                                        companies.forEach { c -> MailChip(c.companyName, company == c.companyId, CeoIcons.Business) { company = c.companyId; box = null } }
                                    }
                                }
                            }
                            if (data.mailboxes.isEmpty()) {
                                item { NoteBento(stringResource(R.string.inbox_no_mailbox)) }
                            } else {
                                item {
                                    // Gmail's small "Primary" line: which folder (and mailbox) is on show.
                                    val folderName = stringResource(folders.firstOrNull { it.first == folder }?.second ?: R.string.email_tab_inbox)
                                    val boxName = shownBoxes.firstOrNull { it.id == box }?.name
                                    Row(Modifier.fillMaxWidth().padding(start = 8.dp, end = 8.dp, top = 6.dp, bottom = 2.dp), verticalAlignment = Alignment.CenterVertically) {
                                        Text(
                                            listOfNotNull(folderName, boxName).joinToString(" · "),
                                            style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted, fontWeight = FontWeight.Medium,
                                            maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
                                        )
                                        if (unread > 0) {
                                            Text(
                                                stringResource(R.string.inbox_unread_count, unread), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = Ims.Ink,
                                                modifier = Modifier.clip(CircleShape).background(Pastel.Lime.bg).padding(horizontal = 10.dp, vertical = 3.dp),
                                            )
                                        }
                                    }
                                }
                                if (rows.isEmpty()) item { SoftEmpty() }
                                items(rows, key = { "${it.companyId}-${it.id}" }) { row -> ThreadRow(row, showBox = shownBoxes.size > 1) { onOpenThread(row) } }
                            }
                        }
                    }
                    if (canWrite) {
                        ComposeFab(expanded = atTop, onClick = { composeFrom = boxes }, modifier = Modifier.align(Alignment.BottomEnd).padding(end = 18.dp, bottom = 20.dp))
                    }
                }
            }
        }
    }

    composeFrom?.let { from ->
        ComposeMailDialog(
            mailboxes = from,
            preferred = box,
            onDismiss = { composeFrom = null },
            onSend = { c, m, to, subject, html, files -> onCompose(c, m, to, subject, html, files); composeFrom = null; reload++ },
            onSignedOut = onSignedOut,
        )
    }
}

/** Back arrow + Gmail's round search bar: menu on the left, the search text, the person's initial on the right. */
@Composable
private fun MailSearchBar(value: String, onValueChange: (String) -> Unit, onSearch: () -> Unit, onBack: () -> Unit, onMenu: () -> Unit, name: String) {
    Row(
        Modifier.fillMaxWidth().padding(start = 12.dp, end = 12.dp, top = 10.dp, bottom = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        GlassIconButton(CeoIcons.ArrowBack, stringResource(R.string.back), onBack, size = 42.dp)
        Spacer(Modifier.width(10.dp))
        Row(
            Modifier.weight(1f).height(54.dp).clip(CircleShape).background(MailBar).padding(start = 4.dp, end = 7.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Box(Modifier.size(44.dp).clip(CircleShape).pressable(onMenu), contentAlignment = Alignment.Center) {
                Icon(CeoIcons.Menu, contentDescription = stringResource(R.string.inbox_menu), tint = Ims.Ink, modifier = Modifier.size(24.dp))
            }
            BasicTextField(
                value = value,
                onValueChange = onValueChange,
                singleLine = true,
                textStyle = TextStyle(color = Ims.Ink, fontSize = 16.sp),
                cursorBrush = SolidColor(Ims.Ink),
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                keyboardActions = KeyboardActions(onSearch = { onSearch() }),
                modifier = Modifier.weight(1f).padding(horizontal = 6.dp),
                decorationBox = { inner ->
                    Box(contentAlignment = Alignment.CenterStart) {
                        if (value.isEmpty()) Text(stringResource(R.string.inbox_search), color = Ims.TextMuted, fontSize = 16.sp, maxLines = 1)
                        inner()
                    }
                },
            )
            if (value.isNotEmpty()) {
                Box(Modifier.size(36.dp).clip(CircleShape).pressable { onValueChange(""); onSearch() }, contentAlignment = Alignment.Center) {
                    Icon(CeoIcons.Close, contentDescription = stringResource(R.string.close), tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
                }
            }
            Box(
                Modifier.size(38.dp).clip(CircleShape).background(Ims.Lime).border(2.dp, Color.White, CircleShape),
                contentAlignment = Alignment.Center,
            ) { Text(name.trim().take(1).uppercase(), fontWeight = FontWeight.ExtraBold, fontSize = 16.sp, color = Ims.Ink) }
        }
    }
}

/** Light chip for the company row: soft lime when picked, outlined white otherwise. */
@Composable
private fun MailChip(text: String, selected: Boolean, icon: ImageVector, onClick: () -> Unit) {
    Row(
        Modifier.heightIn(min = 36.dp).clip(CircleShape)
            .background(if (selected) Pastel.Lime.bg else Color.White)
            .border(1.dp, if (selected) Pastel.Lime.bg else MailLine, CircleShape)
            .pressable(onClick)
            .padding(horizontal = 12.dp, vertical = 7.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon((if (selected) CeoIcons.Check else icon).ceoSized(16.dp), contentDescription = null, tint = if (selected) Pastel.Lime.fg else Ims.TextMuted, modifier = Modifier.size(16.dp))
        Spacer(Modifier.width(6.dp))
        Text(text, fontSize = 14.sp, color = Ims.Ink, fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium, maxLines = 1)
    }
}

/** Gmail's floating "Compose": pencil + word at the top of the list, only the pencil once scrolled. */
@Composable
private fun ComposeFab(expanded: Boolean, onClick: () -> Unit, modifier: Modifier = Modifier) {
    Row(
        modifier
            .shadow(10.dp, RoundedCornerShape(20.dp), ambientColor = Ims.Shadow.copy(alpha = 0.25f), spotColor = Ims.Shadow.copy(alpha = 0.25f))
            .clip(RoundedCornerShape(20.dp))
            .background(Pastel.Lime.bg)
            .pressable(onClick)
            .heightIn(min = 56.dp)
            .padding(horizontal = 18.dp, vertical = 16.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(CeoIcons.Edit, contentDescription = stringResource(R.string.inbox_compose), tint = Ims.Ink, modifier = Modifier.size(22.dp))
        AnimatedVisibility(expanded, enter = fadeIn() + expandHorizontally(), exit = fadeOut() + shrinkHorizontally()) {
            Text(stringResource(R.string.inbox_compose), fontSize = 15.sp, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.padding(start = 10.dp))
        }
    }
}

/** The side drawer: folders, the mailboxes of the chosen company, and the new-mail alert switches. */
@Composable
private fun MailDrawer(
    data: EmailThreadList?,
    company: Long?,
    folder: String,
    box: Long?,
    notifyError: Throwable?,
    onFolder: (String) -> Unit,
    onBox: (Long?) -> Unit,
    onNotify: (MailboxOption, Boolean) -> Unit,
) {
    val itemColors = NavigationDrawerItemDefaults.colors(
        selectedContainerColor = Pastel.Lime.bg,
        unselectedContainerColor = Color.Transparent,
        selectedTextColor = Ims.Ink,
        unselectedTextColor = Ims.Ink,
        selectedIconColor = Pastel.Lime.fg,
        unselectedIconColor = Ims.TextMuted,
        selectedBadgeColor = Ims.Ink,
        unselectedBadgeColor = Ims.TextMuted,
    )
    val boxes = data?.mailboxes.orEmpty().filter { company == null || it.companyId == company }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 12.dp, vertical = 16.dp)) {
        Text(
            stringResource(R.string.inbox_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink,
            modifier = Modifier.padding(start = 16.dp, bottom = 12.dp),
        )
        Box(Modifier.fillMaxWidth().padding(horizontal = 8.dp).height(1.dp).background(MailLine))
        DrawerLabel(stringResource(R.string.inbox_folders))
        folders.forEach { (key, label, icon) ->
            NavigationDrawerItem(
                label = { Text(stringResource(label), fontWeight = if (folder == key) FontWeight.Bold else FontWeight.Medium) },
                selected = folder == key,
                onClick = { onFolder(key) },
                icon = { Icon(icon, contentDescription = null) },
                badge = if (key == "inbox" && folder == "inbox" && (data?.unreadTotal ?: 0) > 0) {
                    { Text(data!!.unreadTotal.toString(), fontWeight = FontWeight.Bold, fontSize = 13.sp) }
                } else null,
                colors = itemColors,
                modifier = Modifier.height(48.dp),
            )
        }
        if (boxes.size > 1) {
            DrawerLabel(stringResource(R.string.inbox_mailboxes))
            NavigationDrawerItem(
                label = { Text(stringResource(R.string.inbox_all_boxes), fontWeight = if (box == null) FontWeight.Bold else FontWeight.Medium) },
                selected = box == null,
                onClick = { onBox(null) },
                icon = { Icon(CeoIcons.AllInbox, contentDescription = null) },
                colors = itemColors,
                modifier = Modifier.height(48.dp),
            )
            boxes.forEach { m ->
                val unread = data?.items.orEmpty().filter { it.mailboxId == m.id }.sumOf { it.unreadCount }
                NavigationDrawerItem(
                    label = {
                        Column {
                            Text(m.name, fontWeight = if (box == m.id) FontWeight.Bold else FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Text(m.address, fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        }
                    },
                    selected = box == m.id,
                    onClick = { onBox(m.id) },
                    icon = { Icon(CeoIcons.AlternateEmail, contentDescription = null) },
                    badge = if (unread > 0) { { Text(unread.toString(), fontWeight = FontWeight.Bold, fontSize = 13.sp) } } else null,
                    colors = itemColors,
                    modifier = Modifier.height(56.dp),
                )
            }
        }
        // "Alert staff on new mail": push to the phone (Firebase) when on. Same people as the web settings (CEO-018).
        val alertBoxes = boxes.filter { box == null || it.id == box }
        if (alertBoxes.isNotEmpty()) {
            DrawerLabel(stringResource(R.string.inbox_alerts))
            alertBoxes.forEach { m ->
                Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 8.dp, top = 2.dp, bottom = 2.dp), verticalAlignment = Alignment.CenterVertically) {
                    Icon(CeoIcons.NotificationsActive, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) {
                        Text(stringResource(R.string.inbox_notify), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Text(m.address, fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                    Switch(
                        checked = m.notify,
                        enabled = m.canChangeNotify,
                        onCheckedChange = { onNotify(m, it) },
                        colors = SwitchDefaults.colors(checkedTrackColor = Ims.Lime, checkedThumbColor = Color.White, checkedBorderColor = Ims.Lime),
                    )
                }
            }
            Box(Modifier.padding(horizontal = 16.dp)) { ErrorLine(notifyError?.let { errorText(it) }) }
        }
    }
}

@Composable
private fun DrawerLabel(text: String) {
    Text(
        text, style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted, fontWeight = FontWeight.SemiBold,
        modifier = Modifier.padding(start = 16.dp, top = 16.dp, bottom = 6.dp),
    )
}

/** A soft letter circle, its pastel picked from the name so one sender keeps one colour. */
@Composable
private fun LetterAvatar(name: String, size: androidx.compose.ui.unit.Dp = 44.dp) {
    val tones = listOf(Pastel.Sky, Pastel.Mint, Pastel.Lavender, Pastel.Peach, Pastel.Rose, Pastel.Amber, Pastel.Lime)
    val tone = tones[(name.lowercase().hashCode()).mod(tones.size)]
    Box(Modifier.size(size).clip(CircleShape).background(tone.bg), contentAlignment = Alignment.Center) {
        Text(name.trim().take(1).uppercase().ifEmpty { "?" }, fontWeight = FontWeight.ExtraBold, fontSize = (size.value * 0.4f).sp, color = tone.fg)
    }
}

/** One conversation, Gmail style: letter circle, sender and time, subject, one line of the text. */
@Composable
private fun ThreadRow(row: EmailThreadRow, showBox: Boolean, onOpen: () -> Unit) {
    val unread = row.unreadCount > 0
    val who = (row.contactName ?: row.contactEmail ?: "?").trim()
    Row(
        Modifier.fillMaxWidth()
            .shadow(if (unread) 3.dp else 1.dp, RoundedCornerShape(22.dp), ambientColor = Ims.Shadow.copy(alpha = 0.12f), spotColor = Ims.Shadow.copy(alpha = 0.10f))
            .clip(RoundedCornerShape(22.dp))
            .background(Color.White)
            .border(1.dp, MailLine, RoundedCornerShape(22.dp))
            .pressable(onOpen)
            .padding(horizontal = 14.dp, vertical = 12.dp),
        verticalAlignment = Alignment.Top,
    ) {
        LetterAvatar(who)
        Spacer(Modifier.width(14.dp))
        Column(Modifier.weight(1f)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    who, fontSize = 16.sp, color = Ims.Ink, fontWeight = if (unread) FontWeight.ExtraBold else FontWeight.Medium,
                    maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
                )
                Spacer(Modifier.width(8.dp))
                Text(mailTime(row.lastMessageAt), fontSize = 12.sp, color = if (unread) Ims.Ink else Ims.TextMuted, fontWeight = if (unread) FontWeight.Bold else FontWeight.Normal)
                if (unread) {
                    Spacer(Modifier.width(6.dp))
                    Box(Modifier.size(8.dp).clip(CircleShape).background(Ims.LimeDeep))
                }
            }
            Spacer(Modifier.height(2.dp))
            Text(
                row.subject.ifBlank { "—" }, fontSize = 14.sp, color = Ims.Ink, fontWeight = if (unread) FontWeight.Bold else FontWeight.Normal,
                maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    row.snippet, fontSize = 14.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f),
                )
                if (row.unreadCount > 1) {
                    Spacer(Modifier.width(8.dp))
                    Text(
                        row.unreadCount.toString(), fontSize = 11.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink,
                        modifier = Modifier.clip(CircleShape).background(Ims.Lime).padding(horizontal = 7.dp, vertical = 1.dp),
                    )
                }
            }
            if (showBox && row.mailboxName.isNotBlank()) {
                Spacer(Modifier.height(6.dp))
                MailLabel(row.mailboxName)
            }
        }
    }
}

/** Small grey label like Gmail's "Inbox" tag next to a subject. */
@Composable
private fun MailLabel(text: String) {
    Text(
        text, fontSize = 11.sp, fontWeight = FontWeight.SemiBold, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
        modifier = Modifier.clip(RoundedCornerShape(6.dp)).background(MailBar).padding(horizontal = 7.dp, vertical = 2.dp),
    )
}

/** "10:05" for today, "10 Dec" this year, otherwise "10/12/25" — like Gmail. */
private fun mailTime(iso: String?): String {
    if (iso.isNullOrBlank()) return ""
    val day = runCatching { com.zamzamint.ims.platform.time.LocalDate.parse(iso.take(10)) }.getOrNull() ?: return iso.take(10)
    val today = com.zamzamint.ims.platform.time.LocalDate.now()
    return when {
        day == today -> iso.drop(11).take(5)
        day.year == today.year -> day.format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d MMM", com.zamzamint.ims.platform.time.Locale.getDefault()))
        else -> day.format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d/M/yy", com.zamzamint.ims.platform.time.Locale.getDefault()))
    }
}

/** One conversation of the inbox, read like Gmail: subject on top, each e-mail with its sender, older ones folded. */
@Composable
fun EmailConversationScreen(
    session: Session,
    load: suspend () -> com.zamzamint.ims.data.EmailThreadDetail,
    onReply: suspend (html: String, files: List<MailFile>) -> String?,
    onOpenAttachment: suspend (companyId: Long, file: EmailAttachmentRow) -> com.zamzamint.ims.data.DocFile,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** "Save to an import" (owner 2026-12-10): the factory's documents go straight onto the purchase. */
    loadImports: (suspend (companyId: Long) -> List<com.zamzamint.ims.data.WarehouseImportRow>)? = null,
    onSaveToImport: (suspend (companyId: Long, purchaseId: Long, attachmentId: Long, kind: String) -> Unit)? = null,
) {
    var reload by remember { mutableIntStateOf(0) }
    var saveFile by remember { mutableStateOf<Pair<Long, EmailAttachmentRow>?>(null) }
    val reply = rememberRichEditor()
    var files by remember { mutableStateOf<List<MailFile>>(emptyList()) }
    var writing by rememberSaveable { mutableStateOf(false) }
    val noApp = stringResource(R.string.no_app_to_open)
    val tooBig = stringResource(R.string.email_files_too_big)
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    saveFile?.let { (companyId, file) ->
        if (loadImports != null && onSaveToImport != null) {
            SaveToImportDialog(
                companyId = companyId,
                file = file,
                loadImports = loadImports,
                onSave = onSaveToImport,
                onDismiss = { saveFile = null },
                onSignedOut = onSignedOut,
            )
        }
    }

    SoftBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            Row(Modifier.fillMaxWidth().padding(start = 12.dp, end = 12.dp, top = 10.dp, bottom = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                GlassIconButton(CeoIcons.ArrowBack, stringResource(R.string.back), onBack, size = 42.dp)
            }
            if (session.sample) Box(Modifier.align(Alignment.CenterHorizontally).padding(bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            Loadable(load, onSignedOut, reloadKey = reload) { t ->
                val lastId = t.messages.lastOrNull()?.id
                var open by remember(t) { mutableStateOf(setOfNotNull(lastId)) }
                Column(Modifier.fillMaxSize()) {
                    LazyColumn(
                        Modifier.weight(1f),
                        contentPadding = PaddingValues(start = 18.dp, end = 18.dp, top = 6.dp, bottom = 16.dp),
                    ) {
                        item {
                            Column(Modifier.fillMaxWidth().padding(bottom = 10.dp)) {
                                Text(t.subject.ifBlank { "—" }, fontSize = 22.sp, lineHeight = 28.sp, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                                if (t.mailboxName.isNotBlank() || t.companyName.isNotBlank()) {
                                    Spacer(Modifier.height(8.dp))
                                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                        if (t.mailboxName.isNotBlank()) MailLabel(t.mailboxName)
                                        if (t.companyName.isNotBlank()) MailLabel(t.companyName)
                                    }
                                }
                            }
                        }
                        items(t.messages, key = { it.id }) { m ->
                            MessageBlock(
                                m = m,
                                expanded = m.id in open,
                                onToggle = { open = if (m.id in open && m.id != lastId) open - m.id else open + m.id },
                                onAttachment = { f ->
                                    scope.launch {
                                        runCatching { onOpenAttachment(t.companyId, f) }
                                            .onSuccess { com.zamzamint.ims.ui.investor.openFile(it, noApp) }
                                            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                                    }
                                },
                                onSaveToImport = if (loadImports != null && onSaveToImport != null) { f -> saveFile = t.companyId to f } else null,
                            )
                        }
                    }
                    if (t.canReply) {
                        Column(
                            Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 6.dp, bottom = 14.dp),
                            verticalArrangement = Arrangement.spacedBy(8.dp),
                        ) {
                            ErrorLine(error?.let { errorText(it) })
                            if (!writing) {
                                // Gmail's outlined "Reply" pill at the end of the conversation.
                                Row(
                                    Modifier.clip(CircleShape).background(Color.White).border(1.dp, Ims.Outline, CircleShape)
                                        .pressable { writing = true }.padding(horizontal = 22.dp, vertical = 12.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    Icon(CeoIcons.Reply, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
                                    Spacer(Modifier.width(8.dp))
                                    Text(stringResource(R.string.inbox_reply), fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = Ims.Ink)
                                }
                            } else {
                                RichMailEditor(reply, stringResource(R.string.email_reply_hint), Modifier.fillMaxWidth(), minLines = 3)
                                MailAttachments(files, { files = it }, onTooBig = { error = AppException(AppError.Refused(tooBig)) })
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Spacer(Modifier.weight(1f))
                                    Text(
                                        stringResource(R.string.cancel), fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = Ims.TextMuted,
                                        modifier = Modifier.clip(CircleShape).pressable { if (!busy) writing = false }.padding(horizontal = 16.dp, vertical = 12.dp),
                                    )
                                    Spacer(Modifier.width(6.dp))
                                    SendPill(enabled = !busy && !reply.isBlank) {
                                        busy = true; error = null
                                        scope.launch {
                                            runCatching { onReply(reply.html(), files) }
                                                .onSuccess { reply.clear(); files = emptyList(); writing = false; reload++ }
                                                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                                            busy = false
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

/** One e-mail of a conversation: open shows the whole text and files; folded shows one line, like Gmail. */
@Composable
private fun MessageBlock(
    m: EmailMessageRow,
    expanded: Boolean,
    onToggle: () -> Unit,
    onAttachment: (EmailAttachmentRow) -> Unit,
    onSaveToImport: ((EmailAttachmentRow) -> Unit)?,
) {
    val mine = m.direction == "out"
    val who = if (mine) stringResource(R.string.inbox_you) else (m.fromName ?: m.fromAddress.orEmpty())
    Column(Modifier.fillMaxWidth()) {
        Box(Modifier.fillMaxWidth().height(1.dp).background(MailLine))
        Row(
            Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).pressable(onToggle).padding(vertical = 12.dp),
            verticalAlignment = Alignment.Top,
        ) {
            LetterAvatar(if (mine) who else (m.fromName ?: m.fromAddress ?: "?"), size = 40.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(who, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                    Spacer(Modifier.width(8.dp))
                    Text(mailTime(m.sentAt), fontSize = 12.sp, color = Ims.TextMuted)
                }
                if (expanded) {
                    Text(
                        if (mine) m.fromAddress.orEmpty() else stringResource(R.string.inbox_to_me),
                        fontSize = 13.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                    )
                } else {
                    Text(
                        m.bodyText.replace(Regex("\\s+"), " ").trim(), fontSize = 13.sp, color = Ims.TextMuted,
                        maxLines = 1, overflow = TextOverflow.Ellipsis,
                    )
                }
            }
        }
        if (expanded) {
            Column(Modifier.fillMaxWidth().padding(bottom = 14.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (!m.bodyHtml.isNullOrBlank()) MailHtmlText(m.bodyHtml, Modifier.fillMaxWidth())
                else Text(m.bodyText, fontSize = 15.sp, lineHeight = 22.sp, color = Ims.Ink)
                m.attachments.forEach { f ->
                    // Gmail's attachment card: a file badge, the name and size, then save / download.
                    Row(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Color.White).border(1.dp, MailLine, RoundedCornerShape(16.dp))
                            .pressable { onAttachment(f) }.padding(horizontal = 10.dp, vertical = 10.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Box(Modifier.size(36.dp).clip(RoundedCornerShape(10.dp)).background(Pastel.Sky.bg), contentAlignment = Alignment.Center) {
                            Icon(CeoIcons.Description, contentDescription = null, tint = Pastel.Sky.fg, modifier = Modifier.size(20.dp))
                        }
                        Spacer(Modifier.width(10.dp))
                        Column(Modifier.weight(1f)) {
                            Text(f.filename, fontSize = 14.sp, fontWeight = FontWeight.Medium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Text(sizeLabel(f.size), fontSize = 12.sp, color = Ims.TextMuted)
                        }
                        val paperLike = f.filename.substringAfterLast('.', "").lowercase() in setOf("pdf", "jpg", "jpeg", "png")
                        if (!mine && paperLike && onSaveToImport != null) {
                            Icon(
                                CeoIcons.Inventory2, contentDescription = stringResource(R.string.mail_save_to_import), tint = Pastel.Lime.fg,
                                modifier = Modifier.size(34.dp).clip(CircleShape).background(Pastel.Lime.bg).pressable { onSaveToImport(f) }.padding(7.dp),
                            )
                            Spacer(Modifier.width(6.dp))
                        }
                        Icon(
                            CeoIcons.Download, contentDescription = stringResource(R.string.email_attachments), tint = Ims.Ink,
                            modifier = Modifier.size(34.dp).clip(CircleShape).background(MailBar).padding(7.dp),
                        )
                    }
                }
            }
        }
    }
}

/** Soft-lime "Send" pill with the paper-plane, the one main action of a writing screen. */
@Composable
private fun SendPill(enabled: Boolean, onClick: () -> Unit) {
    Row(
        Modifier.clip(CircleShape).background(if (enabled) Ims.Lime else Pastel.Neutral.bg)
            .pressable { if (enabled) onClick() }.padding(horizontal = 20.dp, vertical = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(stringResource(R.string.email_send_btn), fontSize = 15.sp, fontWeight = FontWeight.Bold, color = if (enabled) Ims.Ink else Ims.TextMuted)
        Spacer(Modifier.width(8.dp))
        Icon(CeoIcons.Send, contentDescription = null, tint = if (enabled) Ims.Ink else Ims.TextMuted, modifier = Modifier.size(18.dp))
    }
}

/** Gmail's full-screen "Compose": From, To and Subject as plain lines, then the message. */
@Composable
private fun ComposeMailDialog(
    mailboxes: List<MailboxOption>,
    preferred: Long?,
    onDismiss: () -> Unit,
    onSend: suspend (companyId: Long, mailboxId: Long, to: String, subject: String, html: String, files: List<MailFile>) -> Unit,
    onSignedOut: () -> Unit,
) {
    var from by remember { mutableStateOf(mailboxes.firstOrNull { it.id == preferred } ?: mailboxes.firstOrNull()) }
    var to by remember { mutableStateOf("") }
    var subject by remember { mutableStateOf("") }
    val body = rememberRichEditor()
    var files by remember { mutableStateOf<List<MailFile>>(emptyList()) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val tooBig = stringResource(R.string.email_files_too_big)
    val scope = rememberCoroutineScope()
    val canSend = !busy && from != null && to.isNotBlank() && subject.isNotBlank() && !body.isBlank
    val plain = TextFieldDefaults.colors(
        focusedContainerColor = Color.Transparent, unfocusedContainerColor = Color.Transparent,
        focusedIndicatorColor = Color.Transparent, unfocusedIndicatorColor = Color.Transparent,
        cursorColor = Ims.Ink, focusedTextColor = Ims.Ink, unfocusedTextColor = Ims.Ink,
    )

    androidx.compose.ui.window.Dialog(
        onDismissRequest = { if (!busy) onDismiss() },
        properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false),
    ) {
        Column(Modifier.fillMaxSize().background(Color.White).safeDrawingPadding()) {
            Row(Modifier.fillMaxWidth().padding(start = 8.dp, end = 12.dp, top = 8.dp, bottom = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(48.dp).clip(CircleShape).pressable { if (!busy) onDismiss() }, contentAlignment = Alignment.Center) {
                    Icon(CeoIcons.Close, contentDescription = stringResource(R.string.cancel), tint = Ims.Ink, modifier = Modifier.size(24.dp))
                }
                Spacer(Modifier.width(6.dp))
                Text(stringResource(R.string.inbox_compose), fontSize = 20.sp, color = Ims.Ink, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
                SendPill(enabled = canSend) {
                    val box = from ?: return@SendPill
                    busy = true; error = null
                    scope.launch {
                        runCatching { onSend(box.companyId, box.id, to, subject, body.html(), files) }
                            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                        busy = false
                    }
                }
            }
            Column(Modifier.weight(1f).verticalScroll(rememberScrollState())) {
                // From: the company's mailboxes as small chips, its address under them.
                Row(Modifier.fillMaxWidth().padding(start = 20.dp, end = 12.dp, top = 10.dp, bottom = 10.dp), verticalAlignment = Alignment.Top) {
                    Text(stringResource(R.string.inbox_from), fontSize = 15.sp, color = Ims.TextMuted, modifier = Modifier.width(86.dp).padding(top = 8.dp))
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            mailboxes.forEach { m -> MailChip(m.name, from?.id == m.id, CeoIcons.AlternateEmail) { from = m } }
                        }
                        from?.let { Text(listOf(it.address, it.companyName).filter { s -> s.isNotBlank() }.joinToString(" · "), fontSize = 13.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis) }
                    }
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(MailLine))
                Row(Modifier.fillMaxWidth().padding(start = 20.dp), verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.inbox_to_short), fontSize = 15.sp, color = Ims.TextMuted, modifier = Modifier.width(70.dp))
                    TextField(to, { to = it }, singleLine = true, colors = plain, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next), modifier = Modifier.weight(1f))
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(MailLine))
                TextField(
                    subject, { subject = it }, singleLine = true, colors = plain,
                    placeholder = { Text(stringResource(R.string.email_subject_label), color = Ims.TextMuted, fontSize = 16.sp) },
                    textStyle = TextStyle(fontSize = 16.sp, fontWeight = FontWeight.Medium),
                    modifier = Modifier.fillMaxWidth().padding(start = 4.dp),
                )
                Box(Modifier.fillMaxWidth().height(1.dp).background(MailLine))
                Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    RichMailEditor(body, stringResource(R.string.email_body_label), Modifier.fillMaxWidth(), minLines = 8)
                    MailAttachments(files, { files = it }, onTooBig = { error = AppException(AppError.Refused(tooBig)) })
                    ErrorLine(error?.let { errorText(it) })
                }
            }
        }
    }
}

/** Pick an open import of the same company and what the file is; the server copies it onto the purchase. */
@Composable
private fun SaveToImportDialog(
    companyId: Long,
    file: EmailAttachmentRow,
    loadImports: suspend (companyId: Long) -> List<com.zamzamint.ims.data.WarehouseImportRow>,
    onSave: suspend (companyId: Long, purchaseId: Long, attachmentId: Long, kind: String) -> Unit,
    onDismiss: () -> Unit,
    onSignedOut: () -> Unit,
) {
    val scope = rememberCoroutineScope()
    var imports by remember { mutableStateOf<List<com.zamzamint.ims.data.WarehouseImportRow>?>(null) }
    var picked by remember { mutableStateOf<com.zamzamint.ims.data.WarehouseImportRow?>(null) }
    var kind by remember { mutableStateOf("factory_documents") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    LaunchedEffect(companyId) {
        runCatching { loadImports(companyId) }
            .onSuccess { imports = it }
            .onFailure { if ((it as? AppException)?.error == AppError.SignedOut) onSignedOut() else { error = it; imports = emptyList() } }
    }
    val kinds = listOf(
        "factory_documents" to stringResource(R.string.wh_paper_factory_docs),
        "lc_copy" to stringResource(R.string.wh_paper_lc_copy),
        "tt_copy" to stringResource(R.string.wh_paper_tt_copy),
        "other" to stringResource(R.string.wh_paper_other),
    )

    com.zamzamint.ims.ui.components.ImsAlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.mail_save_to_import)) },
        text = {
            Column(Modifier.heightIn(max = 460.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(file.filename, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(stringResource(R.string.mail_paper_kind), style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    kinds.forEach { (k, label) -> com.zamzamint.ims.ui.components.SoftChip(label, kind == k, onClick = { kind = k }) }
                }
                Text(stringResource(R.string.mail_pick_import), style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
                when {
                    imports == null -> Text(stringResource(R.string.mail_imports_loading), color = Ims.TextMuted)
                    imports.isNullOrEmpty() -> Text(stringResource(R.string.mail_no_open_imports), color = Ims.TextMuted)
                    else -> imports.orEmpty().forEach { row ->
                        Row(
                            Modifier.fillMaxWidth().clip(androidx.compose.foundation.shape.RoundedCornerShape(14.dp))
                                .background(if (picked?.id == row.id) Pastel.Lime.bg else androidx.compose.ui.graphics.Color.Transparent)
                                .pressable { picked = row }.padding(horizontal = 10.dp, vertical = 8.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Column(Modifier.weight(1f)) {
                                Text(row.purchaseNumber, fontWeight = FontWeight.Bold, color = Ims.Ink)
                                Text(listOf(row.supplierName, row.statusLabel).filter { it.isNotBlank() }.joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            }
                        }
                    }
                }
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            com.zamzamint.ims.ui.components.ImsTextButton(enabled = !busy && picked != null, onClick = {
                val row = picked ?: return@ImsTextButton
                busy = true
                error = null
                scope.launch {
                    runCatching { onSave(companyId, row.id, file.id, kind) }
                        .onSuccess {
                            com.zamzamint.ims.ui.components.AppToast.show(Strings.get(R.string.mail_saved_to_import, row.purchaseNumber), long = true)
                            onDismiss()
                        }
                        .onFailure { if ((it as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = it }
                    busy = false
                }
            }) { Text(stringResource(R.string.save)) }
        },
        dismissButton = { com.zamzamint.ims.ui.components.ImsTextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}
