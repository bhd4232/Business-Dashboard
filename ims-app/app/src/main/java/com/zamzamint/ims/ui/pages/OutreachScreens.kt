package com.zamzamint.ims.ui.pages

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.media.ExifInterface
import android.net.Uri
import android.widget.Toast
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.FileProvider
import com.zamzamint.ims.R
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.CompanyBoard
import com.zamzamint.ims.data.FeedList
import com.zamzamint.ims.data.InviteList
import com.zamzamint.ims.data.InviteMade
import com.zamzamint.ims.data.InviteRow
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.NewPost
import com.zamzamint.ims.data.NewUpdate
import com.zamzamint.ims.data.Photo
import com.zamzamint.ims.data.ProjectChoice
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.UpdateList
import com.zamzamint.ims.data.UpdateRow
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftPanel
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.ByteArrayOutputStream
import java.io.File

/*
 * Phase 2 office pages (docs/mobile-app/ARCHITECTURE.md O17, O18, O19): news
 * for investors with photos from the phone's camera, investor invites shared
 * by WhatsApp or SMS, and every company's own figures. The ERP's services
 * decide (ProjectUpdateService, FeedService, InviteService,
 * AllCompaniesFigures). Pinning, closing comments, hiding comments and
 * deleting a post stay on the website.
 */

// ================================================================ photos

/** The longest side a photo is sent at: the web's own resize (imageResizeTargetWidth 1600). */
private const val PHOTO_SIDE = 1600

/**
 * Reads a picked or taken picture, turns it upright, shrinks it to
 * [PHOTO_SIDE] and makes it a JPEG. Kept in memory only; null when it is not
 * a picture the phone can read.
 */
internal fun readPhoto(context: Context, uri: Uri, side: Int = PHOTO_SIDE): Photo? = runCatching {
    val resolver = context.contentResolver
    val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
    resolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
    if (bounds.outWidth <= 0 || bounds.outHeight <= 0) return null
    var sample = 1
    while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= side) sample *= 2
    val decoded = resolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = sample }) } ?: return null
    val degrees = resolver.openInputStream(uri)?.use {
        when (ExifInterface(it).getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL)) {
            ExifInterface.ORIENTATION_ROTATE_90 -> 90f
            ExifInterface.ORIENTATION_ROTATE_180 -> 180f
            ExifInterface.ORIENTATION_ROTATE_270 -> 270f
            else -> 0f
        }
    } ?: 0f
    val scale = minOf(1f, side.toFloat() / maxOf(decoded.width, decoded.height))
    val matrix = Matrix().apply { postScale(scale, scale); postRotate(degrees) }
    val upright = Bitmap.createBitmap(decoded, 0, 0, decoded.width, decoded.height, matrix, true)
    val out = ByteArrayOutputStream()
    upright.compress(Bitmap.CompressFormat.JPEG, 85, out)
    Photo(out.toByteArray(), "image/jpeg")
}.getOrNull()

/** "Take a photo" and "From gallery", the list of chosen pictures, and a way to clear it. */
@Composable
internal fun PhotoPicker(photos: MutableList<Uri>, max: Int, enabled: Boolean) {
    val context = LocalContext.current
    var pending by remember { mutableStateOf<Uri?>(null) }
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val uri = pending
        if (ok && uri != null && photos.size < max) photos.add(uri)
        pending = null
    }
    val gallery = rememberLauncherForActivityResult(ActivityResultContracts.GetMultipleContents()) { uris ->
        val room = max - photos.size
        if (uris.size > room) Toast.makeText(context, context.getString(R.string.photos_max, max), Toast.LENGTH_SHORT).show()
        uris.take(room).forEach { photos.add(it) }
    }
    Text(stringResource(R.string.photos_label, photos.size, max), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
    Row(verticalAlignment = Alignment.CenterVertically) {
        TextButton(
            onClick = {
                val dir = File(context.cacheDir, "photos").apply { mkdirs() }
                val file = File(dir, "photo-${System.currentTimeMillis()}.jpg")
                val uri = FileProvider.getUriForFile(context, context.packageName + ".files", file)
                pending = uri
                camera.launch(uri)
            },
            enabled = enabled && photos.size < max,
        ) { Text(stringResource(R.string.photo_take), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
        TextButton(onClick = { gallery.launch("image/*") }, enabled = enabled && photos.size < max) {
            Text(stringResource(R.string.photo_gallery), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
        }
    }
    // On its own line: three buttons do not fit side by side on a narrow phone.
    if (photos.isNotEmpty()) DangerTextButton(stringResource(R.string.photos_clear), enabled = enabled) { photos.clear() }
}

/** Reads the chosen pictures only when the form is sent; returns null when one could not be read. */
internal suspend fun readPhotos(context: Context, uris: List<Uri>): List<Photo>? = withContext(Dispatchers.IO) {
    val photos = uris.map { readPhoto(context, it) }
    if (photos.any { it == null }) null else photos.filterNotNull()
}

@Composable
private fun Toggle(label: String, checked: Boolean, onChange: (Boolean) -> Unit) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
        Switch(
            checked = checked, onCheckedChange = onChange,
            colors = SwitchDefaults.colors(checkedThumbColor = Ims.Ink, checkedTrackColor = Ims.Lime),
        )
    }
}

@Composable
private fun Field(value: String, label: String, onChange: (String) -> Unit, max: Int = 255, lines: Int = 1, uri: Boolean = false) {
    OutlinedTextField(
        value = value, onValueChange = { if (it.length <= max) onChange(it) },
        label = { Text(label) }, singleLine = lines == 1, minLines = lines,
        keyboardOptions = if (uri) KeyboardOptions(keyboardType = KeyboardType.Uri) else KeyboardOptions.Default,
        modifier = Modifier.fillMaxWidth(),
    )
}

// ================================================================ O17 Project updates

/** O17 Project updates: write one with photos, and show a hidden one to investors. */
@Composable
fun UpdatesScreen(
    session: Session,
    load: suspend () -> UpdateList,
    write: suspend (Long, NewUpdate) -> String?,
    show: suspend (UpdateRow) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** Opened from a project's "Write a project update": the form opens at once for that project (CEO-024). */
    writeFor: Long? = null,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var writing by remember { mutableStateOf(writeFor != null) }
    var showing by remember { mutableStateOf<UpdateRow?>(null) }
    var data by remember { mutableStateOf<UpdateList?>(null) }
    val run = runner(actions) { writing = false; showing = null; reload++ }

    PageFrame(stringResource(R.string.project_updates_title), session, onBack, art = "ill_my_projects") {
        Loadable(load, onSignedOut, reloadKey = reload) { list ->
            data = list
            CardList(list.items, header = {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Muted(stringResource(R.string.updates_note))
                    if (list.projects.isEmpty()) Muted(stringResource(R.string.updates_no_project))
                    else Buttons { InkButton(stringResource(R.string.update_write), onClick = { writing = true }, enabled = !actions.busy) }
                }
            }, emptyArt = "ill_my_projects") { u ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills {
                            if (u.visible) StatusPill(stringResource(R.string.update_visible), PillTone.Lime)
                            else StatusPill(stringResource(R.string.update_hidden), PillTone.Amber)
                            if (u.photos > 0) StatusPill(stringResource(R.string.update_photos, u.photos), PillTone.Neutral)
                        }
                        Title(u.title)
                        Muted(listOfNotNull(u.project.takeIf { it.isNotBlank() }, u.company.takeIf { it.isNotBlank() }, u.writtenOn).joinToString(" · "))
                        u.body?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, maxLines = 4) }
                        u.videoUrl?.takeIf { it.isNotBlank() }?.let { Muted(it) }
                        if (!u.visible) Buttons { InkButton(stringResource(R.string.update_show), onClick = { showing = u }, enabled = !actions.busy) }
                    }
                }
            }
        }
    }

    if (writing && data != null) {
        WriteUpdateDialog(data?.projects.orEmpty(), data?.maxPhotos ?: 12, actions.busy, initial = writeFor, onDismiss = { writing = false }) { company, form -> run { write(company, form) } }
    }
    showing?.let { u ->
        ConfirmDialog(
            stringResource(R.string.update_show), stringResource(R.string.update_show_q), stringResource(R.string.update_show),
            actions.busy, onDismiss = { showing = null },
        ) { run { show(u) } }
    }
    ActionErrorDialog(actions)
}

/** The web's "Write an update": project, title, what happened, video link, photos, "Show to investors now". */
@Composable
private fun WriteUpdateDialog(projects: List<ProjectChoice>, maxPhotos: Int, busy: Boolean, initial: Long? = null, onDismiss: () -> Unit, onConfirm: (Long, NewUpdate) -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var project by remember { mutableStateOf(projects.firstOrNull { it.id == initial } ?: projects.singleOrNull()) }
    var title by remember { mutableStateOf("") }
    var body by remember { mutableStateOf("") }
    var video by remember { mutableStateOf("") }
    var visible by remember { mutableStateOf(true) }
    val photos = remember { mutableStateListOf<Uri>() }
    var reading by remember { mutableStateOf(false) }
    val unreadable = stringResource(R.string.photo_unreadable)
    val ok = project != null && title.isNotBlank()

    AlertDialog(
        onDismissRequest = { if (!busy && !reading) onDismiss() },
        title = { Text(stringResource(R.string.update_write)) },
        text = {
            Column(Modifier.heightIn(max = 520.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(stringResource(R.string.update_project), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                projects.forEach { p -> Choose(p.name, project == p) { project = p } }
                Field(title, stringResource(R.string.update_title_label), { title = it })
                Field(body, stringResource(R.string.update_body_label), { body = it }, max = 5000, lines = 3)
                Field(video, stringResource(R.string.update_video_label), { video = it }, max = 500, uri = true)
                PhotoPicker(photos, maxPhotos, enabled = !busy && !reading)
                Toggle(stringResource(R.string.update_show_now), visible) { visible = it }
                if (visible) Muted(stringResource(R.string.update_show_now_note))
            }
        },
        confirmButton = {
            TextButton(
                onClick = {
                    val p = project ?: return@TextButton
                    reading = true
                    scope.launch {
                        val read = readPhotos(context, photos.toList())
                        reading = false
                        if (read == null) Toast.makeText(context, unreadable, Toast.LENGTH_LONG).show()
                        else onConfirm(p.companyId, NewUpdate(p.id, title, body, video, visible, read))
                    }
                },
                enabled = !busy && !reading && ok,
            ) { Text(stringResource(R.string.save), color = Ims.Ink) }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy && !reading) { Text(stringResource(R.string.cancel), color = Ims.TextMuted) } },
        containerColor = Ims.Surface,
    )
}

// ================================================================ O17 Feed posts

/** O17 The investors' feed: what was posted, who saw and liked it, and "Write a post". */
@Composable
fun FeedScreen(
    session: Session,
    load: suspend () -> FeedList,
    write: suspend (Long, NewPost) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var writing by remember { mutableStateOf(false) }
    var data by remember { mutableStateOf<FeedList?>(null) }
    val run = runner(actions) { writing = false; reload++ }

    // Who sees the feed and what stays on the website: behind the header ⓘ, not a grey paragraph.
    PageFrame(stringResource(R.string.feed_title), session, onBack, info = stringResource(R.string.feed_note)) {
        Loadable(load, onSignedOut, reloadKey = reload) { list ->
            data = list
            CardList(list.items, header = if (list.canWrite) {
                { Buttons { InkButton(stringResource(R.string.feed_write), onClick = { writing = true }, enabled = !actions.busy) } }
            } else null, emptyArt = "ill_notifications") { p ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills {
                            StatusPill(list.kinds.firstOrNull { it.key == p.kind }?.label ?: p.kind, PillTone.Neutral)
                            if (p.pinned) StatusPill(stringResource(R.string.feed_pinned), PillTone.Lime)
                        }
                        p.title?.takeIf { it.isNotBlank() }?.let { Title(it) }
                        Text(p.body, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, maxLines = 4)
                        Muted(stringResource(R.string.feed_counts, p.seen, p.likes, p.comments))
                        Muted(Money.digits(listOfNotNull(p.company.takeIf { it.isNotBlank() }, p.postedOn).joinToString(" · ")))
                    }
                }
            }
        }
    }

    if (writing) {
        val companies = session.user.companies
        WritePostDialog(
            companies.map { Choice(it.id.toString(), it.name) }, data?.kinds.orEmpty(), data?.maxImages ?: 6, actions.busy,
            onDismiss = { writing = false },
        ) { company, form -> run { write(company, form) } }
    }
    ActionErrorDialog(actions)
}

/** The web's "Write a post": company, kind, title, text, link, pictures, pin and comments. */
@Composable
private fun WritePostDialog(companies: List<Choice>, kinds: List<Choice>, maxImages: Int, busy: Boolean, onDismiss: () -> Unit, onConfirm: (Long, NewPost) -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var company by remember { mutableStateOf(companies.singleOrNull()?.key) }
    var kind by remember { mutableStateOf(kinds.firstOrNull()?.key ?: "post") }
    var title by remember { mutableStateOf("") }
    var body by remember { mutableStateOf("") }
    var link by remember { mutableStateOf("") }
    var pinned by remember { mutableStateOf(false) }
    var comments by remember { mutableStateOf(true) }
    val photos = remember { mutableStateListOf<Uri>() }
    var reading by remember { mutableStateOf(false) }
    val unreadable = stringResource(R.string.photo_unreadable)
    val ok = company != null && body.isNotBlank()

    AlertDialog(
        onDismissRequest = { if (!busy && !reading) onDismiss() },
        title = { Text(stringResource(R.string.feed_write)) },
        text = {
            Column(Modifier.heightIn(max = 520.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                if (companies.size > 1) {
                    Text(stringResource(R.string.company_label), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                    companies.forEach { c -> Choose(c.label, company == c.key) { company = c.key } }
                }
                Text(stringResource(R.string.feed_kind), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                kinds.forEach { k -> Choose(k.label, kind == k.key) { kind = k.key } }
                Field(title, stringResource(R.string.feed_title_label), { title = it })
                Field(body, stringResource(R.string.feed_body_label), { body = it }, max = 5000, lines = 3)
                Field(link, stringResource(R.string.feed_link_label), { link = it }, max = 500, uri = true)
                PhotoPicker(photos, maxImages, enabled = !busy && !reading)
                Toggle(stringResource(R.string.feed_pin), pinned) { pinned = it }
                Toggle(stringResource(R.string.feed_comments), comments) { comments = it }
            }
        },
        confirmButton = {
            TextButton(
                onClick = {
                    val c = company?.toLongOrNull() ?: return@TextButton
                    reading = true
                    scope.launch {
                        val read = readPhotos(context, photos.toList())
                        reading = false
                        if (read == null) Toast.makeText(context, unreadable, Toast.LENGTH_LONG).show()
                        else onConfirm(c, NewPost(kind, title, body, link, pinned, comments, read))
                    }
                },
                enabled = !busy && !reading && ok,
            ) { Text(stringResource(R.string.feed_post), color = Ims.Ink) }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy && !reading) { Text(stringResource(R.string.cancel), color = Ims.TextMuted) } },
        containerColor = Ims.Surface,
    )
}

// ================================================================ O18 Investor invites

@Composable
private fun invitePill(row: InviteRow) = StatusPill(
    row.statusLabel.ifBlank { row.status },
    when (row.status) {
        "joined" -> PillTone.Lime
        "waiting" -> PillTone.Amber
        else -> PillTone.Neutral
    },
)

/** O18 Invites: make a join link for a phone or e-mail and share it by WhatsApp, SMS or anything else; cancel one not used yet. */
@Composable
fun InvitesScreen(
    session: Session,
    load: suspend () -> InviteList,
    invite: suspend (Long, String, String) -> InviteMade,
    cancel: suspend (InviteRow) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    val scope = rememberCoroutineScope()
    var reload by remember { mutableIntStateOf(0) }
    var inviting by remember { mutableStateOf(false) }
    var cancelling by remember { mutableStateOf<InviteRow?>(null) }
    var made by remember { mutableStateOf<InviteMade?>(null) }
    var data by remember { mutableStateOf<InviteList?>(null) }
    val run = runner(actions) { cancelling = null; reload++ }

    // The note needs the server's "valid for N days", so the ⓘ is drawn once the list is loaded.
    PageFrame(stringResource(R.string.invites_title), session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut, reloadKey = reload) { list ->
            data = list
            CardList(list.items, header = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    list.companies.filter { !it.joiningOn }.forEach {
                        Text(stringResource(R.string.invites_joining_off, it.company), color = Ims.Red, style = MaterialTheme.typography.bodyMedium)
                    }
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        if (list.companies.any { it.imsLive }) InkButton(stringResource(R.string.invite_new), onClick = { inviting = true }, enabled = !actions.busy, compact = true)
                        Spacer(Modifier.weight(1f))
                        com.zamzamint.ims.ui.components.InfoTipButton(Money.digits(stringResource(R.string.invites_note, list.validDays)), stringResource(R.string.invites_title), 36.dp)
                    }
                }
            }, emptyArt = "ill_investors_people") { r ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills { invitePill(r) }
                        Title(r.name?.takeIf { it.isNotBlank() } ?: r.contact)
                        Muted(listOfNotNull(r.contact.takeIf { r.name?.isNotBlank() == true }, r.company.takeIf { it.isNotBlank() }).joinToString(" · "))
                        if (r.status == "waiting") r.worksUntil?.let { Muted(Money.digits(stringResource(R.string.invite_works_until, it))) }
                        r.sentBy?.let { Muted(Money.digits(stringResource(R.string.invite_sent_by, it, day(r.sentAt)))) }
                        if (r.canCancel) TintPillButton(stringResource(R.string.invite_cancel), onClick = { cancelling = r }, modifier = Modifier.padding(top = 4.dp), tone = Pastel.Rose, enabled = !actions.busy)
                    }
                }
            }
        }
    }

    if (inviting) {
        InviteDialog(
            data?.companies.orEmpty().filter { it.imsLive }.map { Choice(it.companyId.toString(), it.company) }, actions.busy,
            onDismiss = { inviting = false },
        ) { company, contact, name ->
            if (!actions.busy) {
                actions.busy = true
                scope.launch {
                    runCatching { invite(company, contact, name) }
                        .onSuccess { inviting = false; made = it; reload++ }
                        .onFailure { actions.error = it }
                    actions.busy = false
                }
            }
        }
    }
    made?.let { m -> InviteMadeDialog(m) { made = null } }
    cancelling?.let { r ->
        ConfirmDialog(
            stringResource(R.string.invite_cancel), stringResource(R.string.invite_cancel_q, r.name?.takeIf { it.isNotBlank() } ?: r.contact), stringResource(R.string.invite_cancel),
            actions.busy, onDismiss = { cancelling = null },
        ) { run { cancel(r) } }
    }
    ActionErrorDialog(actions)
}

/** The web's "Invite an investor": a mobile number or e-mail, and the name if known. */
@Composable
private fun InviteDialog(companies: List<Choice>, busy: Boolean, onDismiss: () -> Unit, onConfirm: (Long, String, String) -> Unit) {
    var company by remember { mutableStateOf(companies.singleOrNull()?.key) }
    var contact by remember { mutableStateOf("") }
    var name by remember { mutableStateOf("") }
    // Pressing the button on an unfinished form says what is missing (CEO-013).
    var tried by remember { mutableStateOf(false) }
    val missing = buildList {
        if (company == null) add(stringResource(R.string.company_label))
        if (contact.isBlank()) add(stringResource(R.string.invite_contact))
    }
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text(stringResource(R.string.invite_new)) },
        text = {
            Column(Modifier.heightIn(max = 520.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                if (companies.size > 1) {
                    Text(stringResource(R.string.company_label), style = MaterialTheme.typography.titleSmall, color = Ims.Ink)
                    companies.forEach { c -> Choose(c.label, company == c.key) { company = c.key } }
                }
                OutlinedTextField(
                    value = contact, onValueChange = { if (it.length <= 255) contact = it.trimStart() },
                    label = { Text(stringResource(R.string.invite_contact) + " *") }, singleLine = true,
                    isError = tried && contact.isBlank(),
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), modifier = Modifier.fillMaxWidth(),
                )
                Field(name, stringResource(R.string.invite_name), { name = it })
                Muted(stringResource(R.string.invite_dialog_note), maxLines = 4)
                if (tried && missing.isNotEmpty()) com.zamzamint.ims.ui.auth.ErrorLine(stringResource(R.string.form_missing, missing.joinToString(", ")))
            }
        },
        confirmButton = {
            TextButton(
                onClick = { if (missing.isNotEmpty()) tried = true else company?.toLongOrNull()?.let { onConfirm(it, contact, name) } },
                enabled = !busy,
            ) { Text(stringResource(R.string.invite_make), color = Ims.Ink) }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text(stringResource(R.string.cancel), color = Ims.TextMuted) } },
        containerColor = Ims.Surface,
    )
}

/** The link the server made: shown, copied, or shared with the phone's share sheet (WhatsApp, SMS, e-mail …). */
@Composable
private fun InviteMadeDialog(made: InviteMade, onClose: () -> Unit) {
    val context = LocalContext.current
    val shareText = stringResource(R.string.invite_share_text, made.company, made.link, made.validDays)
    val shareTitle = stringResource(R.string.invite_share)
    val copied = stringResource(R.string.invite_copied)
    AlertDialog(
        onDismissRequest = onClose,
        title = { Text(made.message?.takeIf { it.isNotBlank() } ?: stringResource(R.string.done_ok)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Muted(stringResource(if (made.sent) R.string.invite_sent_note else R.string.invite_not_sent_note))
                SelectionContainer { Text(made.link, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink) }
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                    InkButton(shareTitle, onClick = {
                        val send = Intent(Intent.ACTION_SEND).apply { type = "text/plain"; putExtra(Intent.EXTRA_TEXT, shareText) }
                        context.startActivity(Intent.createChooser(send, shareTitle))
                    })
                    TextButton(onClick = {
                        (context.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager).setPrimaryClip(ClipData.newPlainText("invite", made.link))
                        Toast.makeText(context, copied, Toast.LENGTH_SHORT).show()
                    }) { Text(stringResource(R.string.invite_copy), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
                }
            }
        },
        confirmButton = { TextButton(onClick = onClose) { Text(stringResource(R.string.close), color = Ims.Ink) } },
        containerColor = Ims.Surface,
    )
}

// ================================================================ O19 All companies

/** O19 All companies: each company on its own card, in its own currency, never added across currencies. */
@Composable
fun CompaniesScreen(session: Session, load: suspend () -> List<CompanyBoard>, onSignedOut: () -> Unit, onBack: () -> Unit) {
    // "Each company on its own currency" is an explanation: it goes behind the header ⓘ, not as grey text.
    PageFrame(stringResource(R.string.all_companies_title), session, onBack, info = stringResource(R.string.companies_note)) {
        Loadable(load, onSignedOut) { rows ->
            CardList(rows, emptyArt = "ill_investment_safe") { c ->
                SoftPanel(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pills { StatusPill(c.currency, PillTone.Neutral) }
                        Text(c.company, fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                        Text(stringResource(R.string.capital_at_work_label), style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted)
                        Text(Money.full(c.capitalAtWork, c.currency), fontSize = 28.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1)
                        Figures(
                            stringResource(R.string.company_invested) to Money.full(c.invested, c.currency),
                            stringResource(R.string.company_received_month) to Money.full(c.receivedThisMonth, c.currency),
                        )
                        Figures(
                            stringResource(R.string.company_profit_paid_month) to Money.full(c.profitPaidThisMonth, c.currency),
                            Money.digits(stringResource(R.string.company_payouts_due, c.payoutsDueCount)) to Money.full(c.payoutsDue, c.currency),
                        )
                        Figures(stringResource(R.string.company_new_investors) to Money.digits(c.newInvestors.toString()))
                        if (c.waiting.isNotEmpty()) {
                            Section(stringResource(R.string.company_waiting))
                            c.waiting.forEach { w ->
                                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                    Text(w.label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
                                    StatusPill(Money.digits(w.count.toString()), if (w.tone == "danger") PillTone.Red else PillTone.Lime)
                                }
                            }
                        }
                        if (c.projects.isNotEmpty()) {
                            Section(stringResource(R.string.company_projects))
                            c.projects.forEach { p -> Line(p.name, Money.full(p.invested, c.currency)) }
                        }
                    }
                }
            }
        }
    }
}
