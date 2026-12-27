package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.ui.desktop.isWideDesktop
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.runtime.key
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.wrapContentWidth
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
import androidx.compose.foundation.layout.navigationBarsPadding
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
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ModalBottomSheet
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
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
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
import com.zamzamint.ims.ui.components.CompanyLogo
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.ImsSheetHandle
import com.zamzamint.ims.ui.components.ImsSheetShape
import com.zamzamint.ims.ui.components.InfoTipButton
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
 *
 * Owner, 2026-12-15: the company comes first as a switch card with its logo (a sheet with
 * the four companies), a new-mail alert switch right on that card, and Gmail's bottom bar
 * inside the page — Inbox · Sent · round Compose in the middle · Archive · Trash.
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
    /**
     * Desktop only (DESKTOP-WEB-PLAN.md): when given, a wide desktop window reads the picked
     * conversation in this pane on the right (classic three-pane mail) instead of a new page.
     */
    threadPane: (@Composable (row: EmailThreadRow, onClose: () -> Unit) -> Unit)? = null,
) {
    var folder by rememberSaveable { mutableStateOf("inbox") }
    var box by rememberSaveable { mutableStateOf<Long?>(null) }
    // Company first (owner 2026-12-10): which company's mailboxes to read and write from.
    var company by rememberSaveable { mutableStateOf<Long?>(null) }
    // Until the person picks (or picks "All companies"), the first company is shown, so its logo is on top.
    var companyPicked by rememberSaveable { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    var notifyError by remember { mutableStateOf<Throwable?>(null) }
    var query by rememberSaveable { mutableStateOf("") }
    var typing by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var composeFrom by remember { mutableStateOf<List<MailboxOption>?>(null) }
    var latest by remember { mutableStateOf<EmailThreadList?>(null) }
    val drawer = rememberDrawerState(DrawerValue.Closed)
    val list = rememberLazyListState()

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
    val setNotify: (MailboxOption, Boolean) -> Unit = { m, on ->
        notifyError = null
        scope.launch {
            runCatching { onSetNotify(m.companyId, m.id, on) }
                .onSuccess { reload++ }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else notifyError = e }
        }
    }

    // The thread list: the phone shows it under the search bar; a desktop window beside the folders.
    val threadList: @Composable (open: (EmailThreadRow) -> Unit, selected: EmailThreadRow?) -> Unit = { open, selected ->
                Loadable({ loadThreads(folder, query).also { latest = it } }, onSignedOut, reloadKey = "$folder|$query|$reload") { data ->
                    val companies = data.mailboxes.distinctBy { it.companyId }
                    LaunchedEffect(companies.map { it.companyId }) {
                        if (!companyPicked && company == null && companies.isNotEmpty()) company = companies.first().companyId
                    }
                    val shownBoxes = data.mailboxes.filter { company == null || it.companyId == company }
                    val rows = data.items.filter { (company == null || it.companyId == company) && (box == null || it.mailboxId == box) }
                    val unread = if (company == null && box == null) data.unreadTotal else rows.sumOf { it.unreadCount }
                    LazyColumn(
                        Modifier.fillMaxSize(),
                        state = list,
                        contentPadding = PaddingValues(start = 12.dp, end = 12.dp, top = 4.dp, bottom = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        if (companies.isNotEmpty()) {
                            item {
                                // The company comes first (owner 2026-12-10), as a switch card with its logo (2026-12-15).
                                MailCompanyCard(
                                    data = data,
                                    company = company,
                                    notifyError = notifyError,
                                    onCompany = { company = it; companyPicked = true; box = null },
                                    onNotify = { boxesToSet, on -> boxesToSet.filter { it.notify != on }.forEach { setNotify(it, on) } },
                                )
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
                            items(rows, key = { "${it.companyId}-${it.id}" }) { row ->
                                if (selected != null && selected.id == row.id && selected.companyId == row.companyId) {
                                    // The conversation open in the desktop reading pane is outlined in lime.
                                    Box(Modifier.clip(RoundedCornerShape(22.dp)).border(2.dp, Ims.Lime, RoundedCornerShape(22.dp))) {
                                        ThreadRow(row, showBox = shownBoxes.size > 1) { open(row) }
                                    }
                                } else ThreadRow(row, showBox = shownBoxes.size > 1) { open(row) }
                            }
                        }
                    }
                }
    }

    if (isDesktop()) {
        // Desktop (DESKTOP-WEB-PLAN.md): folders and mailboxes stay open on the left, the list in
        // the middle and, when the app passes [threadPane], the open conversation on the right.
        var picked by remember { mutableStateOf<EmailThreadRow?>(null) }
        val twoPane = threadPane != null && isWideDesktop()
        SoftBackground {
            Row(Modifier.fillMaxSize().safeDrawingPadding().padding(12.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                Column(
                    Modifier.width(if (isWideDesktop()) 280.dp else 240.dp).fillMaxHeight()
                        .shadow(10.dp, RoundedCornerShape(26.dp), ambientColor = Ims.Shadow.copy(alpha = 0.12f), spotColor = Ims.Shadow.copy(alpha = 0.12f))
                        .clip(RoundedCornerShape(26.dp)).background(Color.White),
                ) {
                    DesktopComposeButton(canWrite) { composeFrom = boxes }
                    Box(Modifier.weight(1f).handCursor()) {
                        MailDrawer(
                            data = latest,
                            company = company,
                            folder = folder,
                            box = box,
                            notifyError = notifyError,
                            onFolder = { folder = it; picked = null },
                            onBox = { box = it; picked = null },
                            onNotify = setNotify,
                        )
                    }
                }
                val open = picked
                Column(Modifier.weight(if (twoPane && open != null) 0.95f else 1f).fillMaxHeight()) {
                    MailSearchBar(
                        value = typing,
                        onValueChange = { typing = it },
                        onSearch = { query = typing },
                        onBack = onBack,
                        onMenu = null,
                        name = session.user.name,
                    )
                    if (session.sample) Box(Modifier.align(Alignment.CenterHorizontally).padding(bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
                    Box(Modifier.weight(1f).fillMaxWidth().handCursor()) {
                        threadList({ row -> if (twoPane) picked = row else onOpenThread(row) }, open)
                    }
                }
                if (twoPane && open != null) {
                    Box(
                        Modifier.weight(1.25f).fillMaxHeight()
                            .shadow(10.dp, RoundedCornerShape(26.dp), ambientColor = Ims.Shadow.copy(alpha = 0.12f), spotColor = Ims.Shadow.copy(alpha = 0.12f))
                            .clip(RoundedCornerShape(26.dp)).background(Color.White),
                    ) {
                        key(open.companyId, open.id) { threadPane!!(open) { picked = null } }
                    }
                }
            }
        }
    } else     ModalNavigationDrawer(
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
                    onNotify = setNotify,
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
                    threadList(onOpenThread, null)
                }
                val inboxUnread = latest?.let { d -> if (folder == "inbox") d.items.filter { company == null || it.companyId == company }.sumOf { it.unreadCount } else 0 } ?: 0
                MailBottomBar(
                    tabs = listOf(
                        MailBarTab("inbox", stringResource(R.string.email_tab_inbox), CeoIcons.Inbox, inboxUnread),
                        MailBarTab("sent", stringResource(R.string.email_tab_sent), CeoIcons.Send),
                        MailBarTab("archived", stringResource(R.string.email_tab_archived), CeoIcons.Archive),
                        MailBarTab("trash", stringResource(R.string.email_tab_trash), CeoIcons.Delete),
                    ),
                    selected = folder,
                    canWrite = canWrite,
                    onSelect = { folder = it },
                    onCompose = { composeFrom = boxes },
                )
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
private fun MailSearchBar(value: String, onValueChange: (String) -> Unit, onSearch: () -> Unit, onBack: () -> Unit, onMenu: (() -> Unit)?, name: String) {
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
            // No menu button on a desktop: the folders are always open there.
            if (onMenu != null) {
                Box(Modifier.size(44.dp).clip(CircleShape).pressable(onMenu), contentAlignment = Alignment.Center) {
                    Icon(CeoIcons.Menu, contentDescription = stringResource(R.string.inbox_menu), tint = Ims.Ink, modifier = Modifier.size(24.dp))
                }
            } else {
                Box(Modifier.size(44.dp), contentAlignment = Alignment.Center) {
                    Icon(CeoIcons.Search, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(22.dp))
                }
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

/**
 * The company switch (owner 2026-12-15): the chosen company's logo and name on a white card,
 * a soft "Change" pill that opens a sheet of the companies, and the new-mail alert switch
 * for that company's mailboxes on the same card.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun MailCompanyCard(
    data: EmailThreadList,
    company: Long?,
    notifyError: Throwable?,
    onCompany: (Long?) -> Unit,
    onNotify: (List<MailboxOption>, Boolean) -> Unit,
) {
    val companies = data.mailboxes.distinctBy { it.companyId }
    val current = companies.firstOrNull { it.companyId == company }
    val canSwitch = companies.size > 1
    var open by remember { mutableStateOf(false) }
    val shape = RoundedCornerShape(26.dp)
    val changeText = stringResource(R.string.wh_company_change)
    val allText = stringResource(R.string.inbox_all_companies)
    val name = current?.companyName ?: allText
    val scopeBoxes = data.mailboxes.filter { company == null || it.companyId == company }
    val alertBoxes = scopeBoxes.filter { it.canChangeNotify }

    Column(
        Modifier
            .fillMaxWidth()
            .padding(horizontal = 2.dp, vertical = 2.dp)
            .shadow(10.dp, shape, ambientColor = Color(0x33202A18), spotColor = Color(0x26202A18))
            .clip(shape)
            .background(Color.White)
            .border(1.dp, Color(0xFFEDEFEA), shape),
    ) {
        Row(
            Modifier
                .fillMaxWidth()
                .then(if (canSwitch) Modifier.pressable { open = true } else Modifier)
                .semantics { contentDescription = name + if (canSwitch) ", $changeText" else "" }
                .padding(10.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            if (current != null) CompanyLogo(current.companyName, current.companyLogoUrl, 50.dp) else AllCompaniesBadge(50.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.mail_company_label), fontSize = 12.sp, color = Ims.TextMuted, fontWeight = FontWeight.SemiBold)
                Text(name, fontSize = 17.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(boxLine(scopeBoxes), fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            if (canSwitch) {
                Spacer(Modifier.width(8.dp))
                Row(
                    Modifier.clip(CircleShape).background(Color(0xFFF3F4F0)).border(1.dp, Color(0xFFE8EBE5), CircleShape).padding(start = 13.dp, end = 9.dp, top = 9.dp, bottom = 9.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text(changeText, fontSize = 14.sp, color = Ims.Ink, fontWeight = FontWeight.Bold, maxLines = 1)
                    Spacer(Modifier.width(3.dp))
                    Icon(CeoIcons.UnfoldMore.ceoSized(17.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(17.dp))
                }
            }
        }
        if (alertBoxes.isNotEmpty()) {
            Box(Modifier.fillMaxWidth().padding(horizontal = 14.dp).height(1.dp).background(MailLine))
            val on = alertBoxes.all { it.notify }
            Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 12.dp, top = 4.dp, bottom = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(34.dp).clip(CircleShape).background(if (on) Pastel.Lime.bg else MailBar), contentAlignment = Alignment.Center) {
                    Icon(
                        (if (on) CeoIcons.NotificationsActive else CeoIcons.Notifications).ceoSized(18.dp), contentDescription = null,
                        tint = if (on) Pastel.Lime.fg else Ims.TextMuted, modifier = Modifier.size(18.dp),
                    )
                }
                Spacer(Modifier.width(12.dp))
                Text(
                    stringResource(R.string.mail_alerts_toggle), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, fontWeight = FontWeight.SemiBold,
                    maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
                )
                InfoTipButton(stringResource(R.string.mail_alerts_info), size = 28.dp)
                Spacer(Modifier.width(4.dp))
                Switch(
                    checked = on,
                    onCheckedChange = { onNotify(alertBoxes, it) },
                    colors = SwitchDefaults.colors(checkedTrackColor = Ims.Lime, checkedThumbColor = Color.White, checkedBorderColor = Ims.Lime),
                )
            }
            if (notifyError != null) Box(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 8.dp)) { ErrorLine(errorText(notifyError)) }
        }
    }

    if (open) {
        ModalBottomSheet(onDismissRequest = { open = false }, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
            Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(start = 18.dp, end = 18.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(stringResource(R.string.wh_company_pick_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.mail_switch_info))
                }
                Spacer(Modifier.height(2.dp))
                companies.forEach { c ->
                    val boxesOf = data.mailboxes.filter { it.companyId == c.companyId }
                    CompanySheetRow(
                        logo = { CompanyLogo(c.companyName, c.companyLogoUrl, 46.dp) },
                        name = c.companyName,
                        line = boxLine(boxesOf),
                        unread = data.items.filter { it.companyId == c.companyId }.sumOf { it.unreadCount },
                        selected = company == c.companyId,
                    ) { open = false; onCompany(c.companyId) }
                }
                CompanySheetRow(
                    logo = { AllCompaniesBadge(46.dp) },
                    name = allText,
                    line = boxLine(data.mailboxes),
                    unread = data.unreadTotal,
                    selected = company == null,
                ) { open = false; onCompany(null) }
            }
        }
    }
}

@Composable
private fun CompanySheetRow(logo: @Composable () -> Unit, name: String, line: String, unread: Int, selected: Boolean, onClick: () -> Unit) {
    val rowShape = RoundedCornerShape(22.dp)
    Row(
        Modifier
            .fillMaxWidth()
            .clip(rowShape)
            .background(Color.White)
            .border(if (selected) 1.5.dp else 1.dp, if (selected) Ims.Lime else Color(0xFFECEFE9), rowShape)
            .pressable(onClick)
            .semantics { this.selected = selected }
            .padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        logo()
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(name, fontSize = 15.sp, fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(line, fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        if (unread > 0) {
            Text(
                unread.toString(), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = Ims.Ink,
                modifier = Modifier.padding(end = 8.dp).clip(CircleShape).background(Pastel.Lime.bg).padding(horizontal = 9.dp, vertical = 3.dp),
            )
        }
        if (selected) {
            Box(Modifier.size(26.dp).clip(CircleShape).background(Ims.Lime), contentAlignment = Alignment.Center) {
                Icon(CeoIcons.Check.ceoSized(17.dp), contentDescription = stringResource(R.string.website_selected), tint = Ims.Ink, modifier = Modifier.size(17.dp))
            }
        } else {
            Box(Modifier.size(26.dp).clip(CircleShape).border(1.5.dp, Color(0xFFDDE1DA), CircleShape))
        }
    }
}

/** The "All companies" stand-in for a logo: a soft lime tile with the apps icon. */
@Composable
private fun AllCompaniesBadge(size: androidx.compose.ui.unit.Dp) {
    Box(Modifier.size(size).clip(RoundedCornerShape(size * 0.3f)).background(Pastel.Lime.bg), contentAlignment = Alignment.Center) {
        Icon(CeoIcons.Apps.ceoSized(size * 0.46f), contentDescription = null, tint = Pastel.Lime.fg, modifier = Modifier.size(size * 0.46f))
    }
}

/** "sales@… +1" — the first mailbox's address and how many more. */
private fun boxLine(boxes: List<MailboxOption>): String = when {
    boxes.isEmpty() -> ""
    boxes.size == 1 -> boxes.first().address
    else -> boxes.first().address + " +" + (boxes.size - 1)
}

/**
 * Gmail's bottom bar inside the e-mail page (owner 2026-12-15): Inbox (with the unread count),
 * Sent, a round Compose in the middle, Archive and Trash. Spam and the mailboxes stay in the menu.
 * The Staff e-mail page uses the same bar with Inbox · Sent · Compose · SMS.
 */
internal data class MailBarTab(val key: String, val label: String, val icon: ImageVector, val badge: Int = 0)

@Composable
internal fun MailBottomBar(tabs: List<MailBarTab>, selected: String, canWrite: Boolean, onSelect: (String) -> Unit, onCompose: () -> Unit, modifier: Modifier = Modifier, underNavBar: Boolean = false) {
    val composeText = stringResource(R.string.inbox_compose)
    val half = (tabs.size + 1) / 2
    Box(modifier.fillMaxWidth()) {
        Row(
            Modifier
                .fillMaxWidth()
                .padding(top = 14.dp)
                .shadow(14.dp, RoundedCornerShape(topStart = 26.dp, topEnd = 26.dp), ambientColor = Ims.Shadow.copy(alpha = 0.2f), spotColor = Ims.Shadow.copy(alpha = 0.2f))
                .clip(RoundedCornerShape(topStart = 26.dp, topEnd = 26.dp))
                .background(Color.White)
                .then(if (underNavBar) Modifier.navigationBarsPadding() else Modifier)
                .padding(horizontal = 6.dp, vertical = 8.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            tabs.take(half).forEach { t -> MailBarItem(t.icon, t.label, selected == t.key, t.badge) { onSelect(t.key) } }
            Column(Modifier.weight(1f), horizontalAlignment = Alignment.CenterHorizontally) {
                Spacer(Modifier.height(40.dp))
                Text(composeText, fontSize = 11.sp, fontWeight = FontWeight.Bold, color = if (canWrite) Ims.Ink else Ims.TextMuted, maxLines = 1)
            }
            tabs.drop(half).forEach { t -> MailBarItem(t.icon, t.label, selected == t.key, t.badge) { onSelect(t.key) } }
        }
        // The round Compose sits a little above the bar, in the middle.
        Box(
            Modifier
                .align(Alignment.TopCenter)
                .size(58.dp)
                .shadow(12.dp, CircleShape, ambientColor = Ims.Shadow.copy(alpha = 0.3f), spotColor = Ims.Shadow.copy(alpha = 0.3f))
                .clip(CircleShape)
                .background(if (canWrite) Ims.Lime else MailBar)
                .border(3.dp, Color.White, CircleShape)
                .then(if (canWrite) Modifier.pressable(onCompose) else Modifier)
                .semantics { contentDescription = composeText },
            contentAlignment = Alignment.Center,
        ) {
            Icon(CeoIcons.Edit.ceoSized(24.dp), contentDescription = null, tint = if (canWrite) Ims.Ink else Ims.TextMuted, modifier = Modifier.size(24.dp))
        }
    }
}

@Composable
private fun androidx.compose.foundation.layout.RowScope.MailBarItem(icon: ImageVector, label: String, selected: Boolean, badge: Int, onClick: () -> Unit) {
    Column(
        Modifier.weight(1f).clip(RoundedCornerShape(18.dp)).pressable(onClick).semantics { this.selected = selected }.padding(vertical = 4.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Box(contentAlignment = Alignment.Center) {
            Box(
                Modifier.width(54.dp).height(32.dp).clip(CircleShape).background(if (selected) Pastel.Lime.bg else Color.Transparent),
                contentAlignment = Alignment.Center,
            ) {
                Icon(icon.ceoSized(22.dp), contentDescription = null, tint = if (selected) Pastel.Lime.fg else Ims.TextMuted, modifier = Modifier.size(22.dp))
            }
            if (badge > 0) {
                Text(
                    if (badge > 99) "99+" else badge.toString(), fontSize = 10.sp, fontWeight = FontWeight.Bold, color = Color.White,
                    modifier = Modifier.align(Alignment.TopEnd).clip(CircleShape).background(Color(0xFFE5484D)).padding(horizontal = 5.dp, vertical = 1.dp),
                )
            }
        }
        Spacer(Modifier.height(3.dp))
        Text(label, fontSize = 11.sp, fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium, color = if (selected) Ims.Ink else Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

/** Desktop: the lime "Compose" pill at the top of the folder column (the phone has it in the bottom bar). */
@Composable
private fun DesktopComposeButton(canWrite: Boolean, onCompose: () -> Unit) {
    val composeText = stringResource(R.string.inbox_compose)
    Row(
        Modifier
            .padding(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 4.dp)
            .height(52.dp)
            .clip(RoundedCornerShape(18.dp))
            .background(if (canWrite) Ims.Lime else MailBar)
            .then(if (canWrite) Modifier.handCursor().pressable(onCompose) else Modifier)
            .padding(horizontal = 20.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(CeoIcons.Edit.ceoSized(22.dp), contentDescription = null, tint = if (canWrite) Ims.Ink else Ims.TextMuted, modifier = Modifier.size(22.dp))
        Spacer(Modifier.width(10.dp))
        Text(composeText, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = if (canWrite) Ims.Ink else Ims.TextMuted, maxLines = 1)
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
        Column(
            Modifier.fillMaxSize().safeDrawingPadding()
                // Desktop: a reading column no wider than reads well (DESKTOP-WEB-PLAN.md §4).
                .then(if (isDesktop()) Modifier.wrapContentWidth(Alignment.CenterHorizontally).widthIn(max = 960.dp) else Modifier),
        ) {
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
