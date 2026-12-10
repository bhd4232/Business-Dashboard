package com.zamzamint.ims.ui.pages

import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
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
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.EmailAttachmentRow
import com.zamzamint.ims.data.EmailThreadList
import com.zamzamint.ims.data.MailFile
import com.zamzamint.ims.data.EmailThreadRow
import com.zamzamint.ims.data.MailboxOption
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.SoftSearchField
import com.zamzamint.ims.ui.components.WhitePillButton
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch

/*
 * The executive's built-in e-mail inbox (owner, 2026-12-08): the first tile of "More work".
 * The business mailboxes are connected by the owner on the website ("Email inbox settings");
 * the app reads, answers and writes through the ERP (`office/email/...`, permission
 * `crm.view` to read, `crm.manage` to send), only in the mailboxes this person may open.
 */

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
    var reload by remember { mutableIntStateOf(0) }
    var composeFrom by remember { mutableStateOf<List<MailboxOption>?>(null) }
    var latest by remember { mutableStateOf<EmailThreadList?>(null) }

    PageFrame(
        stringResource(R.string.inbox_title), session, onBack,
        action = {
            val boxes = latest?.mailboxes.orEmpty().filter { company == null || it.companyId == company }
            if (latest?.canSend == true && boxes.isNotEmpty()) GlassIconButton(Icons.Rounded.Edit, stringResource(R.string.email_compose), { composeFrom = boxes })
        },
    ) {
        Loadable({ loadThreads(folder, query).also { latest = it } }, onSignedOut, reloadKey = "$folder|$query|$reload") { data ->
            val companies = data.mailboxes.distinctBy { it.companyId }
            val boxes = data.mailboxes.filter { company == null || it.companyId == company }
            val rows = data.items.filter { (company == null || it.companyId == company) && (box == null || it.mailboxId == box) }
            // An alert switch for each mailbox on show: the one picked, or all of the company's (CEO-018).
            val alertBoxes = boxes.filter { box == null || it.id == box }
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoSummary(
                        value = data.unreadTotal.toString(),
                        label = stringResource(R.string.inbox_unread),
                        icon = Icons.Rounded.MarkEmailUnread,
                        action = if (data.canSend && boxes.isNotEmpty()) {
                            { WhitePillButton(stringResource(R.string.inbox_write), { composeFrom = boxes }, icon = Icons.Rounded.Edit) }
                        } else null,
                        stats = listOf(
                            BentoStat(boxes.size.toString(), stringResource(R.string.stat_mailboxes), Icons.Rounded.Inbox, Pastel.Sky),
                            BentoStat(rows.size.toString(), stringResource(R.string.stat_threads), Icons.Rounded.Forum, Pastel.Mint),
                        ),
                    )
                }
                if (companies.isNotEmpty()) {
                    item {
                        // The highlighted company button: pick the company first.
                        Column(
                            Modifier.fillMaxWidth().clip(androidx.compose.foundation.shape.RoundedCornerShape(24.dp)).background(Pastel.Lime.bg).padding(14.dp),
                            verticalArrangement = Arrangement.spacedBy(10.dp),
                        ) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                androidx.compose.material3.Icon(Icons.Rounded.Business, contentDescription = null, tint = Pastel.Lime.fg, modifier = Modifier.size(20.dp))
                                Spacer(Modifier.width(8.dp))
                                Text(stringResource(R.string.inbox_pick_company), style = MaterialTheme.typography.titleSmall, color = Ims.Ink, fontWeight = FontWeight.Bold)
                            }
                            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                if (companies.size > 1) SoftChip(stringResource(R.string.inbox_all_companies), company == null, onClick = { company = null; box = null })
                                companies.forEach { c -> SoftChip(c.companyName, company == c.companyId || companies.size == 1, onClick = { company = c.companyId; box = null }) }
                            }
                        }
                    }
                }
                if (data.mailboxes.isEmpty()) {
                    item { NoteBento(stringResource(R.string.inbox_no_mailbox)) }
                } else {
                    item {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                listOf(
                                    "inbox" to R.string.email_tab_inbox, "sent" to R.string.email_tab_sent, "archived" to R.string.email_tab_archived,
                                    "spam" to R.string.email_tab_spam, "trash" to R.string.email_tab_trash,
                                ).forEach { (key, label) -> SoftChip(stringResource(label), folder == key, onClick = { folder = key }) }
                            }
                            if (boxes.size > 1) {
                                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    SoftChip(stringResource(R.string.inbox_all_boxes), box == null, onClick = { box = null })
                                    boxes.forEach { m ->
                                        val unread = data.items.filter { it.mailboxId == m.id }.sumOf { it.unreadCount }
                                        SoftChip(if (unread > 0) "${m.name} · $unread" else m.name, box == m.id, onClick = { box = m.id })
                                    }
                                }
                            }
                            alertBoxes.forEach { m ->
                                // "Alert staff on new mail": push to the phone (Firebase) when on. Same people as the web settings.
                                Row(
                                    Modifier.fillMaxWidth().clip(androidx.compose.foundation.shape.RoundedCornerShape(18.dp)).background(androidx.compose.ui.graphics.Color.White).padding(horizontal = 14.dp, vertical = 6.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    androidx.compose.material3.Icon(Icons.Rounded.NotificationsActive, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
                                    Spacer(Modifier.width(10.dp))
                                    Column(Modifier.weight(1f)) {
                                        Text(if (alertBoxes.size > 1) "${stringResource(R.string.inbox_notify)} · ${m.name}" else stringResource(R.string.inbox_notify), style = MaterialTheme.typography.titleSmall, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                        Text(m.address, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                    }
                                    androidx.compose.material3.Switch(
                                        checked = m.notify,
                                        enabled = m.canChangeNotify,
                                        onCheckedChange = { on ->
                                            notifyError = null
                                            scope.launch {
                                                runCatching { onSetNotify(m.companyId, m.id, on) }
                                                    .onSuccess { reload++ }
                                                    .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else notifyError = e }
                                            }
                                        },
                                        colors = androidx.compose.material3.SwitchDefaults.colors(checkedTrackColor = Ims.Lime, checkedThumbColor = androidx.compose.ui.graphics.Color.White),
                                    )
                                }
                            }
                            ErrorLine(notifyError?.let { errorText(it) })
                            SoftSearchField(query, { query = it }, stringResource(R.string.inbox_search))
                        }
                    }
                    if (rows.isEmpty()) item { SoftEmpty() }
                    items(rows, key = { "${it.companyId}-${it.id}" }) { row -> ThreadCard(row, showBox = boxes.size > 1) { onOpenThread(row) } }
                }
            }
        }
    }

    composeFrom?.let { boxes ->
        ComposeMailDialog(
            mailboxes = boxes,
            preferred = box,
            onDismiss = { composeFrom = null },
            onSend = { c, m, to, subject, html, files -> onCompose(c, m, to, subject, html, files); composeFrom = null; reload++ },
            onSignedOut = onSignedOut,
        )
    }
}

/** One conversation of the inbox: the messages as soft bubbles, and an answer box at the bottom. */
@Composable
fun EmailConversationScreen(
    session: Session,
    load: suspend () -> com.zamzamint.ims.data.EmailThreadDetail,
    onReply: suspend (html: String, files: List<MailFile>) -> String?,
    onOpenAttachment: suspend (companyId: Long, file: EmailAttachmentRow) -> java.io.File,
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
    val context = androidx.compose.ui.platform.LocalContext.current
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

    PageFrame(stringResource(R.string.inbox_title), session, onBack) {
        Loadable(load, onSignedOut, reloadKey = reload) { t ->
            Column(Modifier.fillMaxSize().imePadding()) {
                LazyColumn(
                    Modifier.weight(1f),
                    contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = 12.dp),
                    verticalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    item {
                        BentoCard(Modifier.fillMaxWidth()) {
                            Text(t.subject, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                            Text(
                                listOfNotNull(t.contactName, t.contactEmail).joinToString(" · "),
                                style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis,
                            )
                            if (t.mailboxName.isNotBlank()) {
                                Spacer(Modifier.size(6.dp))
                                Text(
                                    t.mailboxName, fontSize = 12.sp, fontWeight = FontWeight.Bold, color = Pastel.Sky.fg,
                                    modifier = Modifier.clip(CircleShape).background(Pastel.Sky.bg).padding(horizontal = 10.dp, vertical = 3.dp),
                                )
                            }
                        }
                    }
                    items(t.messages, key = { it.id }) { m ->
                        val mine = m.direction == "out"
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = if (mine) Arrangement.End else Arrangement.Start) {
                            Column(
                                Modifier.fillMaxWidth(0.88f)
                                    .clip(androidx.compose.foundation.shape.RoundedCornerShape(22.dp))
                                    .background(if (mine) Pastel.Lime.bg else androidx.compose.ui.graphics.Color.White)
                                    .padding(14.dp),
                                verticalArrangement = Arrangement.spacedBy(4.dp),
                            ) {
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Text(
                                        if (mine) stringResource(R.string.inbox_you) else (m.fromName ?: m.fromAddress.orEmpty()),
                                        style = MaterialTheme.typography.labelLarge, color = Ims.Ink, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f),
                                    )
                                    Text(when_(m.sentAt), style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted)
                                }
                                if (!m.bodyHtml.isNullOrBlank()) MailHtmlText(m.bodyHtml, Modifier.fillMaxWidth())
                                else Text(m.bodyText, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                                m.attachments.forEach { f ->
                                    Row(
                                        Modifier.fillMaxWidth().clip(androidx.compose.foundation.shape.RoundedCornerShape(14.dp)).background(Pastel.Sky.bg)
                                            .pressable {
                                                scope.launch {
                                                    runCatching { onOpenAttachment(t.companyId, f) }
                                                        .onSuccess { com.zamzamint.ims.ui.investor.openFile(context, it, noApp) }
                                                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                                                }
                                            }
                                            .padding(horizontal = 12.dp, vertical = 8.dp),
                                        verticalAlignment = Alignment.CenterVertically,
                                    ) {
                                        androidx.compose.material3.Icon(Icons.Rounded.Description, contentDescription = null, tint = Pastel.Sky.fg, modifier = Modifier.size(18.dp))
                                        Spacer(Modifier.width(8.dp))
                                        Text(f.filename, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                                        Text(sizeLabel(f.size), style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted)
                                        val paperLike = f.filename.substringAfterLast('.', "").lowercase() in setOf("pdf", "jpg", "jpeg", "png")
                                        if (!mine && paperLike && loadImports != null && onSaveToImport != null) {
                                            Spacer(Modifier.width(6.dp))
                                            androidx.compose.material3.Icon(
                                                Icons.Rounded.Inventory2, contentDescription = stringResource(R.string.mail_save_to_import), tint = Pastel.Lime.fg,
                                                modifier = Modifier.size(30.dp).clip(CircleShape).background(Pastel.Lime.bg).pressable { saveFile = t.companyId to f }.padding(6.dp),
                                            )
                                        }
                                        Spacer(Modifier.width(8.dp))
                                        androidx.compose.material3.Icon(
                                            Icons.Rounded.Download, contentDescription = stringResource(R.string.email_attachments), tint = Ims.Ink,
                                            modifier = Modifier.size(22.dp),
                                        )
                                    }
                                }
                            }
                        }
                    }
                }
                if (t.canReply) {
                    Column(
                        Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, bottom = pageBottom() - 16.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        ErrorLine(error?.let { errorText(it) })
                        if (!writing) {
                            WhitePillButton(stringResource(R.string.email_reply_hint), { writing = true }, icon = Icons.Rounded.Reply)
                        } else {
                            RichMailEditor(reply, stringResource(R.string.email_reply_hint), Modifier.fillMaxWidth(), minLines = 3)
                            MailAttachments(files, { files = it }, onTooBig = { error = AppException(AppError.Refused(tooBig)) })
                            WhitePillButton(stringResource(R.string.email_send_btn), {
                                if (!busy && !reply.isBlank) {
                                    busy = true; error = null
                                    scope.launch {
                                        runCatching { onReply(reply.html(), files) }
                                            .onSuccess { reply.clear(); files = emptyList(); writing = false; reload++ }
                                            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                                        busy = false
                                    }
                                }
                            }, icon = Icons.AutoMirrored.Rounded.Send, enabled = !busy && !reply.isBlank)
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun ThreadCard(row: EmailThreadRow, showBox: Boolean, onOpen: () -> Unit) {
    val unread = row.unreadCount > 0
    BentoCard(Modifier.fillMaxWidth(), onClick = onOpen, padding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.Top) {
            val who = (row.contactName ?: row.contactEmail ?: "?").trim()
            Box(
                Modifier.size(42.dp).clip(CircleShape).background(if (unread) Pastel.Lime.bg else Pastel.Neutral.bg),
                contentAlignment = Alignment.Center,
            ) { Text(who.take(1).uppercase(), fontWeight = FontWeight.ExtraBold, fontSize = 17.sp, color = if (unread) Pastel.Lime.fg else Ims.TextMuted) }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(who, style = MaterialTheme.typography.titleSmall, color = Ims.Ink, fontWeight = if (unread) FontWeight.ExtraBold else FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                    Text(when_(row.lastMessageAt), style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted)
                }
                Text(row.subject, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, fontWeight = if (unread) FontWeight.Bold else FontWeight.Normal, maxLines = 1, overflow = TextOverflow.Ellipsis)
                if (row.snippet.isNotBlank()) Text(row.snippet, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 2, overflow = TextOverflow.Ellipsis)
                if (showBox && row.mailboxName.isNotBlank()) {
                    Spacer(Modifier.size(4.dp))
                    Text(
                        row.mailboxName, fontSize = 11.sp, fontWeight = FontWeight.Bold, color = Pastel.Sky.fg,
                        modifier = Modifier.clip(CircleShape).background(Pastel.Sky.bg).padding(horizontal = 8.dp, vertical = 2.dp),
                    )
                }
            }
            if (unread) {
                Spacer(Modifier.width(8.dp))
                Text(
                    row.unreadCount.toString(), fontSize = 12.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink,
                    modifier = Modifier.clip(CircleShape).background(Ims.Lime).padding(horizontal = 8.dp, vertical = 2.dp),
                )
            }
        }
    }
}

/** "10:05" for today, otherwise the date. */
private fun when_(iso: String?): String {
    if (iso.isNullOrBlank()) return ""
    val day = iso.take(10)
    return if (day == java.time.LocalDate.now().toString()) iso.drop(11).take(5) else day
}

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

    androidx.compose.ui.window.Dialog(
        onDismissRequest = { if (!busy) onDismiss() },
        properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false),
    ) {
        Column(
            Modifier.fillMaxSize().background(Ims.Background).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                GlassIconButton(Icons.Rounded.Close, stringResource(R.string.cancel), { if (!busy) onDismiss() })
                Spacer(Modifier.width(12.dp))
                Text(stringResource(R.string.email_compose), style = MaterialTheme.typography.titleLarge, color = Ims.Ink, fontWeight = FontWeight.ExtraBold, modifier = Modifier.weight(1f))
                WhitePillButton(stringResource(R.string.email_send_btn), {
                    val box = from ?: return@WhitePillButton
                    busy = true; error = null
                    scope.launch {
                        runCatching { onSend(box.companyId, box.id, to, subject, body.html(), files) }
                            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                        busy = false
                    }
                }, icon = Icons.AutoMirrored.Rounded.Send, enabled = canSend)
            }
            from?.let {
                Text(
                    it.companyName, fontSize = 12.sp, fontWeight = FontWeight.Bold, color = Pastel.Lime.fg,
                    modifier = Modifier.clip(CircleShape).background(Pastel.Lime.bg).padding(horizontal = 10.dp, vertical = 3.dp),
                )
            }
            Text(stringResource(R.string.inbox_from), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                mailboxes.forEach { m -> SoftChip(m.name, from?.id == m.id, onClick = { from = m }) }
            }
            from?.let { Text(it.address, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted) }
            OutlinedTextField(to, { to = it }, label = { Text(stringResource(R.string.email_to_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(subject, { subject = it }, label = { Text(stringResource(R.string.email_subject_label)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            RichMailEditor(body, stringResource(R.string.email_body_label), Modifier.fillMaxWidth(), minLines = 8)
            MailAttachments(files, { files = it }, onTooBig = { error = AppException(AppError.Refused(tooBig)) })
            ErrorLine(error?.let { errorText(it) })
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
    val context = androidx.compose.ui.platform.LocalContext.current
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

    androidx.compose.material3.AlertDialog(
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
            androidx.compose.material3.TextButton(enabled = !busy && picked != null, onClick = {
                val row = picked ?: return@TextButton
                busy = true
                error = null
                scope.launch {
                    runCatching { onSave(companyId, row.id, file.id, kind) }
                        .onSuccess {
                            android.widget.Toast.makeText(context, context.getString(R.string.mail_saved_to_import, row.purchaseNumber), android.widget.Toast.LENGTH_LONG).show()
                            onDismiss()
                        }
                        .onFailure { if ((it as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = it }
                    busy = false
                }
            }) { Text(stringResource(R.string.save)) }
        },
        dismissButton = { androidx.compose.material3.TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}
