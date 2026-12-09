package com.zamzamint.ims.ui.pages

import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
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
import com.zamzamint.ims.data.EmailThreadList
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
    onCompose: suspend (companyId: Long, mailboxId: Long, to: String, subject: String, body: String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    onOpenThread: (EmailThreadRow) -> Unit,
) {
    var folder by rememberSaveable { mutableStateOf("inbox") }
    var box by rememberSaveable { mutableStateOf<Long?>(null) }
    var query by rememberSaveable { mutableStateOf("") }
    var reload by remember { mutableIntStateOf(0) }
    var composeFrom by remember { mutableStateOf<List<MailboxOption>?>(null) }
    var latest by remember { mutableStateOf<EmailThreadList?>(null) }

    PageFrame(
        stringResource(R.string.inbox_title), session, onBack,
        action = {
            val boxes = latest?.mailboxes.orEmpty()
            if (latest?.canSend == true && boxes.isNotEmpty()) GlassIconButton(Icons.Rounded.Edit, stringResource(R.string.email_compose), { composeFrom = boxes })
        },
    ) {
        Loadable({ loadThreads(folder, query).also { latest = it } }, onSignedOut, reloadKey = "$folder|$query|$reload") { data ->
            val rows = data.items.filter { box == null || it.mailboxId == box }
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
                        action = if (data.canSend && data.mailboxes.isNotEmpty()) {
                            { WhitePillButton(stringResource(R.string.inbox_write), { composeFrom = data.mailboxes }, icon = Icons.Rounded.Edit) }
                        } else null,
                        stats = listOf(
                            BentoStat(data.mailboxes.size.toString(), stringResource(R.string.stat_mailboxes), Icons.Rounded.Inbox, Pastel.Sky),
                            BentoStat(data.items.size.toString(), stringResource(R.string.stat_threads), Icons.Rounded.Forum, Pastel.Mint),
                        ),
                    )
                }
                if (data.mailboxes.isEmpty()) {
                    item { NoteBento(stringResource(R.string.inbox_no_mailbox)) }
                } else {
                    item {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                SoftChip(stringResource(R.string.email_tab_inbox), folder == "inbox", onClick = { folder = "inbox" })
                                SoftChip(stringResource(R.string.email_tab_sent), folder == "sent", onClick = { folder = "sent" })
                            }
                            if (data.mailboxes.size > 1) {
                                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    SoftChip(stringResource(R.string.inbox_all_boxes), box == null, onClick = { box = null })
                                    data.mailboxes.forEach { m ->
                                        val unread = data.items.filter { it.mailboxId == m.id }.sumOf { it.unreadCount }
                                        SoftChip(if (unread > 0) "${m.name} · $unread" else m.name, box == m.id, onClick = { box = m.id })
                                    }
                                }
                            }
                            SoftSearchField(query, { query = it }, stringResource(R.string.inbox_search))
                        }
                    }
                    if (rows.isEmpty()) item { SoftEmpty() }
                    items(rows, key = { "${it.companyId}-${it.id}" }) { row -> ThreadCard(row, showBox = data.mailboxes.size > 1) { onOpenThread(row) } }
                }
            }
        }
    }

    composeFrom?.let { boxes ->
        ComposeMailDialog(
            mailboxes = boxes,
            preferred = box,
            onDismiss = { composeFrom = null },
            onSend = { c, m, to, subject, body -> onCompose(c, m, to, subject, body); composeFrom = null; reload++ },
            onSignedOut = onSignedOut,
        )
    }
}

/** One conversation of the inbox: the messages as soft bubbles, and an answer box at the bottom. */
@Composable
fun EmailConversationScreen(
    session: Session,
    load: suspend () -> com.zamzamint.ims.data.EmailThreadDetail,
    onReply: suspend (body: String) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var reply by rememberSaveable { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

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
                                Text(m.bodyText, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                            }
                        }
                    }
                }
                if (t.canReply) {
                    Column(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, bottom = pageBottom() - 16.dp)) {
                        ErrorLine(error?.let { errorText(it) })
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedTextField(
                                reply, { reply = it }, placeholder = { Text(stringResource(R.string.email_reply_hint)) },
                                maxLines = 5, shape = androidx.compose.foundation.shape.RoundedCornerShape(22.dp), modifier = Modifier.weight(1f),
                            )
                            WhitePillButton(stringResource(R.string.email_send_btn), {
                                if (!busy && reply.isNotBlank()) {
                                    busy = true; error = null
                                    scope.launch {
                                        runCatching { onReply(reply) }
                                            .onSuccess { reply = ""; reload++ }
                                            .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                                        busy = false
                                    }
                                }
                            }, icon = Icons.AutoMirrored.Rounded.Send, enabled = !busy && reply.isNotBlank())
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
    onSend: suspend (companyId: Long, mailboxId: Long, to: String, subject: String, body: String) -> Unit,
    onSignedOut: () -> Unit,
) {
    var from by remember { mutableStateOf(mailboxes.firstOrNull { it.id == preferred } ?: mailboxes.firstOrNull()) }
    var to by remember { mutableStateOf("") }
    var subject by remember { mutableStateOf("") }
    var body by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.email_compose)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.inbox_from), style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    mailboxes.forEach { m -> SoftChip(m.name, from?.id == m.id, onClick = { from = m }) }
                }
                from?.let { Text(it.address, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted) }
                OutlinedTextField(to, { to = it }, label = { Text(stringResource(R.string.email_to_label)) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(subject, { subject = it }, label = { Text(stringResource(R.string.email_subject_label)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(body, { body = it }, label = { Text(stringResource(R.string.email_body_label)) }, minLines = 4, modifier = Modifier.fillMaxWidth())
                ErrorLine(error?.let { errorText(it) })
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && from != null && to.isNotBlank() && subject.isNotBlank() && body.isNotBlank(), onClick = {
                val box = from ?: return@TextButton
                busy = true; error = null
                scope.launch {
                    runCatching { onSend(box.companyId, box.id, to, subject, body) }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }) { Text(stringResource(R.string.email_send_btn), color = Ims.Ink) }
        },
        dismissButton = { TextButton(enabled = !busy, onClick = onDismiss) { Text(stringResource(R.string.cancel), color = Ims.Ink) } },
        containerColor = Ims.Surface,
    )
}
