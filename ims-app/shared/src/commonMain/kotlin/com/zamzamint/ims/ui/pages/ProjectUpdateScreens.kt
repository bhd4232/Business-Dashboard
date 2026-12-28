package com.zamzamint.ims.ui.pages

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.animateContentSize
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import com.zamzamint.ims.*
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.NewUpdate
import com.zamzamint.ims.data.ProjectChoice
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.UpdateList
import com.zamzamint.ims.data.UpdateRow
import com.zamzamint.ims.platform.PlatformBackHandler
import com.zamzamint.ims.platform.PlatformFile
import com.zamzamint.ims.platform.dayText
import com.zamzamint.ims.platform.openUrl
import com.zamzamint.ims.platform.rememberCamera
import com.zamzamint.ims.platform.rememberGalleryPicker
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.platform.toImageBitmap
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.FeedMarkTransformation
import com.zamzamint.ims.ui.components.ImsSheetHandle
import com.zamzamint.ims.ui.components.ImsSheetShape
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.ceoSized
import com.zamzamint.ims.ui.components.feedText
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton

/*
 * Project updates (owner 2026-12-17): "the write-an-update window is very unfriendly — make it
 * like Facebook; an update must be viewable and deletable; investors must be told."
 *
 * - The list reads like a news feed: a "What's new on a project?" box on top, then one card per
 *   update with the project, its group, the time, the text (bold / italic / list marks drawn),
 *   the photos as a grid, whether investors see it and how many were told, and View · Show ·
 *   Delete at the bottom.
 * - Writing is a full page like Facebook's "Create post" (the Feed's composer, DESIGN.md §14):
 *   project switch with its group and investor count, title, a big text box, photo tiles, tools
 *   above the keyboard, and "Show to investors now" (on by default: they get a push and a
 *   portal notice through ProjectUpdateService).
 * - An update opens whole (every photo, who wrote it); Delete asks for the title and sends it to
 *   Trash (docs/rules/delete-and-trash.md); it can come back from the web's Trash page.
 */

@Composable
fun UpdatesScreen(
    session: Session,
    load: suspend () -> UpdateList,
    write: suspend (Long, NewUpdate) -> String?,
    show: suspend (UpdateRow) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
    /** Opened from a project's "Write a project update": the composer opens at once for that project (CEO-024). */
    writeFor: Long? = null,
    loadOne: suspend (UpdateRow) -> UpdateRow = { it },
    loadPhoto: suspend (String) -> ByteArray = { error("no photo") },
    trash: suspend (UpdateRow, String) -> String? = { _, _ -> null },
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var writing by remember { mutableStateOf(writeFor != null) }
    var showing by remember { mutableStateOf<UpdateRow?>(null) }
    var viewing by remember { mutableStateOf<UpdateRow?>(null) }
    var deleting by remember { mutableStateOf<UpdateRow?>(null) }
    var filter by remember { mutableStateOf("all") }
    var data by remember { mutableStateOf<UpdateList?>(null) }
    val run = runner(actions) { writing = false; showing = null; deleting = null; viewing = null; reload++ }

    PageFrame(stringResource(R.string.project_updates_title), session, onBack, info = stringResource(R.string.updates_note)) {
        Loadable(load, onSignedOut, reloadKey = reload) { list ->
            data = list
            val rows = list.items.filter { filter == "all" || (filter == "shown") == it.visible }
            CardList(rows, header = {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    if (list.projects.isEmpty()) {
                        Muted(stringResource(R.string.updates_no_project))
                    } else {
                        ComposePrompt(session.user.name) { writing = true }
                    }
                    Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        SoftChip(stringResource(R.string.filter_all) + " · " + Money.digits(list.items.size.toString()), filter == "all", onClick = { filter = "all" })
                        SoftChip(stringResource(R.string.pu_filter_shown) + " · " + Money.digits(list.items.count { it.visible }.toString()), filter == "shown", onClick = { filter = "shown" })
                        SoftChip(stringResource(R.string.update_hidden) + " · " + Money.digits(list.items.count { !it.visible }.toString()), filter == "hidden", onClick = { filter = "hidden" })
                    }
                }
            }, emptyArt = "ill_my_projects") { u ->
                UpdateCard(
                    u, loadPhoto, busy = actions.busy,
                    onView = { viewing = u }, onShow = { showing = u }, onDelete = { deleting = u },
                )
            }
        }
    }

    if (writing && data != null) {
        UpdateComposer(
            data?.projects.orEmpty(), data?.maxPhotos ?: 12, actions.busy, initial = writeFor,
            author = session.user.name, onDismiss = { writing = false },
        ) { company, form -> run { write(company, form) } }
    }
    viewing?.let { u ->
        UpdateViewer(
            u, loadOne, loadPhoto, actions.busy,
            onDismiss = { viewing = null }, onShow = { showing = it }, onDelete = { deleting = it },
        )
    }
    showing?.let { u ->
        ConfirmDialog(
            stringResource(R.string.update_show),
            stringResource(R.string.update_show_q) + if (u.investors > 0) "\n\n" + Money.digits(stringResource(R.string.pu_will_tell, u.investors)) else "",
            stringResource(R.string.update_show),
            actions.busy, onDismiss = { showing = null },
        ) { run { show(u) } }
    }
    deleting?.let { u ->
        var typed by remember(u.id) { mutableStateOf("") }
        AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Danger,
            onDismissRequest = { if (!actions.busy) deleting = null },
            title = { Text(stringResource(R.string.pu_delete_title)) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(stringResource(R.string.pu_delete_type))
                    Text(u.title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                    OutlinedTextField(typed, { typed = it }, singleLine = true, modifier = Modifier.fillMaxWidth())
                }
            },
            confirmButton = {
                TextButton(danger = true, onClick = { run { trash(u, typed.trim()) } }, enabled = !actions.busy && typed.trim() == u.title.trim()) {
                    Text(stringResource(R.string.pu_delete))
                }
            },
            dismissButton = { TextButton(onClick = { deleting = null }, enabled = !actions.busy) { Text(stringResource(R.string.cancel)) } },
        )
    }
    ActionErrorDialog(actions)
}

// ================================================================ list

/** Facebook's "What's on your mind?" box: the writer's initial and a round field that opens the composer. */
@Composable
private fun ComposePrompt(author: String, onOpen: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(26.dp)).background(Color.White)
            .border(1.dp, FeedLine, RoundedCornerShape(26.dp)).pressable(onOpen).padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Initial(author, 42.dp, Pastel.Lime)
        Spacer(Modifier.width(10.dp))
        Box(Modifier.weight(1f).clip(CircleShape).background(FeedSoft).padding(horizontal = 16.dp, vertical = 12.dp)) {
            Text(stringResource(R.string.pu_whats_new), fontSize = 15.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.width(8.dp))
        Box(Modifier.size(40.dp).clip(CircleShape).background(Pastel.Mint.bg), contentAlignment = Alignment.Center) {
            Icon(CeoIcons.PhotoLibrary.ceoSized(21.dp), contentDescription = null, tint = Color(0xFF2E9E4F), modifier = Modifier.size(21.dp))
        }
    }
}

@Composable
private fun UpdateCard(u: UpdateRow, loadPhoto: suspend (String) -> ByteArray, busy: Boolean, onView: () -> Unit, onShow: () -> Unit, onDelete: () -> Unit) {
    val shape = RoundedCornerShape(26.dp)
    Column(Modifier.fillMaxWidth().clip(shape).background(Color.White).border(1.dp, FeedLine, shape)) {
        Column(Modifier.fillMaxWidth().pressable(onView).padding(start = 16.dp, end = 16.dp, top = 14.dp, bottom = 10.dp)) {
            UpdateHeader(u)
            Spacer(Modifier.height(10.dp))
            Text(u.title, fontSize = 17.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, lineHeight = 23.sp)
            u.body?.takeIf { it.isNotBlank() }?.let { body ->
                Spacer(Modifier.height(4.dp))
                Text(feedText(body), style = MaterialTheme.typography.bodyLarge, color = Color(0xFF30342F), maxLines = 5, overflow = TextOverflow.Ellipsis)
                if (body.length > 220 || body.count { it == '\n' } > 4) {
                    Text(stringResource(R.string.pu_see_more), fontSize = 14.sp, fontWeight = FontWeight.Bold, color = Ims.TextMuted, modifier = Modifier.padding(top = 2.dp))
                }
            }
        }
        if (u.photoUrls.isNotEmpty()) PhotoGrid(u.photoUrls, u.photos, loadPhoto, onView)
        // Who knows about it.
        Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
            if (u.visible) {
                Icon(CeoIcons.CheckCircle.ceoSized(17.dp), contentDescription = null, tint = Ims.Green, modifier = Modifier.size(17.dp))
                Spacer(Modifier.width(6.dp))
                Text(Money.digits(stringResource(R.string.pu_told, u.investors)), fontSize = 13.sp, color = Ims.TextMuted, modifier = Modifier.weight(1f))
            } else {
                Icon(CeoIcons.HourglassTop.ceoSized(17.dp), contentDescription = null, tint = Color(0xFFB07D00), modifier = Modifier.size(17.dp))
                Spacer(Modifier.width(6.dp))
                Text(stringResource(R.string.update_hidden), fontSize = 13.sp, color = Color(0xFF8A6300), fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
            }
            if (u.videoUrl?.isNotBlank() == true) StatusPill(stringResource(R.string.pu_video), PillTone.Neutral)
        }
        Box(Modifier.fillMaxWidth().padding(horizontal = 12.dp).height(1.dp).background(FeedLine))
        // Facebook's bottom row: one tap each.
        Row(Modifier.fillMaxWidth().padding(horizontal = 6.dp, vertical = 4.dp)) {
            CardAction(CeoIcons.Article, stringResource(R.string.pu_view), Ims.Ink, enabled = true, onClick = onView)
            if (!u.visible) CardAction(CeoIcons.Campaign, stringResource(R.string.pu_publish), Ims.LimeDeep, enabled = !busy, onClick = onShow)
            if (u.canDelete) CardAction(CeoIcons.DeleteOutline, stringResource(R.string.pu_delete), Color(0xFFC62F35), enabled = !busy, onClick = onDelete)
        }
    }
}

@Composable
private fun androidx.compose.foundation.layout.RowScope.CardAction(icon: ImageVector, label: String, tint: Color, enabled: Boolean, onClick: () -> Unit) {
    Row(
        Modifier.weight(1f).clip(RoundedCornerShape(14.dp)).then(if (enabled) Modifier.pressable(onClick) else Modifier).padding(vertical = 10.dp),
        horizontalArrangement = Arrangement.Center, verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(icon.ceoSized(19.dp), contentDescription = null, tint = if (enabled) tint else Ims.TextMuted, modifier = Modifier.size(19.dp))
        Spacer(Modifier.width(6.dp))
        Text(label, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = if (enabled) tint else Ims.TextMuted, maxLines = 1)
    }
}

/** Project initial, project and group, and when it was written. */
@Composable
private fun UpdateHeader(u: UpdateRow) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Initial(u.project, 44.dp, Pastel.Lime)
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            Text(u.project.ifBlank { u.company }, fontSize = 15.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(u.group ?: stringResource(R.string.project_no_group_short), fontSize = 12.5.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
            whenText(u)?.let { Text(it, fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis) }
        }
        if (u.visible) StatusPill(stringResource(R.string.update_visible), PillTone.Lime)
        else StatusPill(stringResource(R.string.update_hidden), PillTone.Amber)
    }
}

@Composable
private fun Initial(name: String, size: androidx.compose.ui.unit.Dp, tone: Pastel) {
    Box(
        Modifier.size(size).clip(CircleShape).background(Brush.linearGradient(listOf(Ims.LimeSoft, tone.bg))).border(1.5.dp, Color.White, CircleShape),
        contentAlignment = Alignment.Center,
    ) {
        Text(name.trim().take(1).uppercase().ifBlank { "•" }, fontSize = (size.value * 0.42f).sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
    }
}

/** "6 Dec 2026, 10:30 AM" from the server's time, or the day alone. */
private fun whenText(u: UpdateRow): String? {
    val at = u.writtenAt
    if (at != null && at.length >= 16) {
        val parsed = runCatching { com.zamzamint.ims.platform.time.LocalDateTime.parse(at.take(19).let { if (it.length == 16) "$it:00" else it }) }.getOrNull()
        if (parsed != null) {
            return Money.digits(parsed.format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("d MMM yyyy, h:mm a", com.zamzamint.ims.platform.time.Locale.getDefault())))
        }
    }
    return u.writtenOn?.let { runCatching { dayText(com.zamzamint.ims.platform.time.LocalDate.parse(it)) }.getOrDefault(it) }
}

/** Facebook's photo grid: one wide picture, two side by side, or four with "+N" on the last. */
@Composable
private fun PhotoGrid(urls: List<String>, total: Int, loadPhoto: suspend (String) -> ByteArray, onOpen: () -> Unit) {
    val gap = 3.dp
    Column(Modifier.fillMaxWidth().pressable(onOpen), verticalArrangement = Arrangement.spacedBy(gap)) {
        when (urls.size) {
            1 -> Photo(urls[0], loadPhoto, Modifier.fillMaxWidth().aspectRatio(1.5f))
            2 -> Row(horizontalArrangement = Arrangement.spacedBy(gap)) {
                urls.forEach { Photo(it, loadPhoto, Modifier.weight(1f).aspectRatio(1f)) }
            }
            3 -> {
                Photo(urls[0], loadPhoto, Modifier.fillMaxWidth().aspectRatio(2f))
                Row(horizontalArrangement = Arrangement.spacedBy(gap)) { urls.drop(1).forEach { Photo(it, loadPhoto, Modifier.weight(1f).aspectRatio(1.4f)) } }
            }
            else -> urls.take(4).chunked(2).forEachIndexed { row, pair ->
                Row(horizontalArrangement = Arrangement.spacedBy(gap)) {
                    pair.forEachIndexed { i, url ->
                        val more = if (row == 1 && i == 1) total - 4 else 0
                        Box(Modifier.weight(1f).aspectRatio(1f)) {
                            Photo(url, loadPhoto, Modifier.fillMaxSize())
                            if (more > 0) {
                                Box(Modifier.fillMaxSize().background(Color.Black.copy(alpha = 0.45f)), contentAlignment = Alignment.Center) {
                                    Text(Money.digits("+$more"), fontSize = 28.sp, fontWeight = FontWeight.ExtraBold, color = Color.White)
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

/** One photo, fetched with the sign-in; a soft shimmer while it comes. */
@Composable
private fun Photo(url: String, loadPhoto: suspend (String) -> ByteArray, modifier: Modifier, fit: ContentScale = ContentScale.Crop, onTap: ((ImageBitmap) -> Unit)? = null) {
    val state by produceState<Result<ImageBitmap>?>(null, url) {
        value = runCatching {
            val bytes = loadPhoto(url)
            kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { bytes.toImageBitmap() ?: error("not a picture") }
        }
    }
    Box(modifier.background(FeedSoft), contentAlignment = Alignment.Center) {
        val r = state
        when {
            r == null -> com.zamzamint.ims.ui.components.ShimmerBox(Modifier.fillMaxSize())
            r.isSuccess -> {
                val bmp = r.getOrThrow()
                Image(bmp, contentDescription = null, contentScale = fit, modifier = Modifier.fillMaxSize().then(if (onTap != null) Modifier.pressable { onTap(bmp) } else Modifier))
            }
            else -> Icon(CeoIcons.Image.ceoSized(30.dp), contentDescription = null, tint = Color(0xFFB9BDB5), modifier = Modifier.size(30.dp))
        }
    }
}

// ================================================================ one update

@Composable
private fun UpdateViewer(
    row: UpdateRow,
    loadOne: suspend (UpdateRow) -> UpdateRow,
    loadPhoto: suspend (String) -> ByteArray,
    busy: Boolean,
    onDismiss: () -> Unit,
    onShow: (UpdateRow) -> Unit,
    onDelete: (UpdateRow) -> Unit,
) {
    val full by produceState(row, row.id) { value = runCatching { loadOne(row) }.getOrDefault(row) }
    var zoom by remember { mutableStateOf<ImageBitmap?>(null) }
    val u = full
    Dialog(onDismissRequest = onDismiss, properties = com.zamzamint.ims.platform.fullScreenDialog()) {
        // Desktop: a centred panel, not the whole window.
        com.zamzamint.ims.ui.desktop.DeskDialogFrame {
            Column(Modifier.fillMaxSize().background(Color.White).safeDrawingPadding()) {
                Row(Modifier.fillMaxWidth().padding(start = 8.dp, end = 14.dp, top = 8.dp, bottom = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                    RoundTool(CeoIcons.Close, stringResource(R.string.close), enabled = true, onClick = onDismiss)
                    Text(stringResource(R.string.pu_update), fontSize = 19.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f).padding(start = 6.dp))
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(FeedLine))
                Column(Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState())) {
                    Column(Modifier.padding(horizontal = 18.dp, vertical = 14.dp)) {
                        UpdateHeader(u)
                        Spacer(Modifier.height(14.dp))
                        Text(u.title, fontSize = 21.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, lineHeight = 27.sp)
                        u.body?.takeIf { it.isNotBlank() }?.let {
                            Spacer(Modifier.height(8.dp))
                            Text(feedText(it), fontSize = 16.sp, lineHeight = 24.sp, color = Color(0xFF30342F))
                        }
                        u.videoUrl?.trim()?.takeIf { it.startsWith("http://") || it.startsWith("https://") }?.let { url ->
                            Spacer(Modifier.height(12.dp))
                            Row(
                                Modifier.clip(CircleShape).background(Pastel.Sky.bg).pressable { openUrl(url) }.padding(horizontal = 14.dp, vertical = 9.dp),
                                verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp),
                            ) {
                                Icon(CeoIcons.PlayCircle.ceoSized(18.dp), contentDescription = null, tint = Pastel.Sky.fg, modifier = Modifier.size(18.dp))
                                Text(stringResource(R.string.pu_open_video), color = Pastel.Sky.fg, fontWeight = FontWeight.Bold, fontSize = 14.sp)
                            }
                        }
                    }
                    u.photoUrls.forEach { url ->
                        Photo(url, loadPhoto, Modifier.fillMaxWidth().heightIn(min = 180.dp).aspectRatio(1.25f).padding(bottom = 4.dp), fit = ContentScale.Crop) { zoom = it }
                    }
                    Column(Modifier.padding(horizontal = 18.dp, vertical = 12.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Muted(if (u.visible) Money.digits(stringResource(R.string.pu_told, u.investors)) else stringResource(R.string.update_hidden))
                        u.writtenBy?.takeIf { it.isNotBlank() }?.let { Muted(stringResource(R.string.pu_written_by, it)) }
                        if (u.company.isNotBlank()) Muted(u.company)
                    }
                }
                if (!u.visible || u.canDelete) {
                    Box(Modifier.fillMaxWidth().height(1.dp).background(FeedLine))
                    Row(Modifier.fillMaxWidth().padding(horizontal = 6.dp, vertical = 4.dp)) {
                        if (!u.visible) CardAction(CeoIcons.Campaign, stringResource(R.string.pu_publish), Ims.LimeDeep, enabled = !busy) { onShow(u) }
                        if (u.canDelete) CardAction(CeoIcons.DeleteOutline, stringResource(R.string.pu_delete), Color(0xFFC62F35), enabled = !busy) { onDelete(u) }
                    }
                }
            }
            zoom?.let { bmp ->
                Dialog(onDismissRequest = { zoom = null }, properties = com.zamzamint.ims.platform.fullScreenDialog()) {
                    Box(Modifier.fillMaxSize().background(Color.Black).pressable { zoom = null }, contentAlignment = Alignment.Center) {
                        Image(bmp, contentDescription = null, contentScale = ContentScale.Fit, modifier = Modifier.fillMaxSize())
                    }
                }
            }
        }
    }
}

// ================================================================ composer

@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
private fun UpdateComposer(
    projects: List<ProjectChoice>,
    maxPhotos: Int,
    busy: Boolean,
    initial: Long?,
    author: String,
    onDismiss: () -> Unit,
    onConfirm: (Long, NewUpdate) -> Unit,
) {
    val scope = rememberCoroutineScope()
    var project by remember { mutableStateOf(projects.firstOrNull { it.id == initial } ?: projects.singleOrNull()) }
    var pickProject by remember { mutableStateOf(project == null) }
    var title by remember { mutableStateOf("") }
    var body by remember { mutableStateOf(TextFieldValue("")) }
    var video by remember { mutableStateOf("") }
    var showVideo by remember { mutableStateOf(false) }
    var visible by remember { mutableStateOf(true) }
    var emojiOpen by remember { mutableStateOf(false) }
    val photos = remember { mutableStateListOf<PlatformFile>() }
    var reading by remember { mutableStateOf(false) }
    val unreadable = stringResource(R.string.photo_unreadable)
    val tooMany = stringResource(R.string.photos_max, maxPhotos)
    val locked = busy || reading
    val ok = project != null && title.isNotBlank() && !locked

    val camera = rememberCamera { file -> if (file != null && photos.size < maxPhotos) photos.add(file) }
    val gallery = rememberGalleryPicker("image/*", multiple = true) { files ->
        val room = maxPhotos - photos.size
        if (files.size > room) AppToast.info(tooMany)
        files.take(room).forEach { photos.add(it) }
    }

    fun close() { if (!locked) onDismiss() }

    Dialog(onDismissRequest = ::close, properties = com.zamzamint.ims.platform.fullScreenDialog()) {
        // Desktop: a centred panel, not the whole window.
        com.zamzamint.ims.ui.desktop.DeskDialogFrame {
            PlatformBackHandler(enabled = emojiOpen) { emojiOpen = false }
            Column(Modifier.fillMaxSize().background(Color.White).safeDrawingPadding().imePadding()) {
                // Top bar: close · "Write an update" · Post.
                Row(Modifier.fillMaxWidth().padding(start = 8.dp, end = 14.dp, top = 8.dp, bottom = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                    RoundTool(CeoIcons.Close, stringResource(R.string.close), enabled = !locked, onClick = ::close)
                    Text(stringResource(R.string.update_write), fontSize = 19.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f).padding(start = 6.dp))
                    Box(
                        Modifier.clip(CircleShape).background(if (ok) Ims.Lime else FeedSoft)
                            .then(
                                if (ok) Modifier.pressable {
                                    val p = project ?: return@pressable
                                    reading = true
                                    scope.launch {
                                        val read = readPhotos(photos.toList())
                                        reading = false
                                        if (read == null) AppToast.info(unreadable)
                                        else onConfirm(p.companyId, NewUpdate(p.id, title.trim(), body.text.trim(), if (showVideo) video.trim() else "", visible, read))
                                    }
                                } else Modifier,
                            )
                            .padding(horizontal = 20.dp, vertical = 10.dp),
                    ) {
                        Text(
                            stringResource(if (locked) R.string.feed_posting else if (visible) R.string.feed_post else R.string.save),
                            fontSize = 15.sp, fontWeight = FontWeight.Bold, color = if (ok || locked) Ims.Ink else Ims.TextMuted,
                        )
                    }
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(FeedLine))

                Column(Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState()).padding(horizontal = 18.dp, vertical = 14.dp)) {
                    // Who writes, about which project, and who will be told.
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Initial(author, 48.dp, Pastel.Lime)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(author, fontSize = 16.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Spacer(Modifier.height(5.dp))
                            // The project chip: tap to change.
                            val changeText = stringResource(R.string.wh_company_change)
                            Row(
                                Modifier.clip(CircleShape).background(Pastel.Lime.bg)
                                    .then(if (!locked && projects.size > 1) Modifier.pressable { pickProject = true } else Modifier)
                                    .semantics { contentDescription = (project?.name ?: "") + ", $changeText" }
                                    .padding(horizontal = 12.dp, vertical = 6.dp),
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Icon(CeoIcons.Work.ceoSized(15.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(15.dp))
                                Spacer(Modifier.width(6.dp))
                                Text(project?.name ?: stringResource(R.string.pu_choose_project), fontSize = 13.sp, fontWeight = FontWeight.Bold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                                if (projects.size > 1) Icon(CeoIcons.UnfoldMore.ceoSized(15.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.padding(start = 4.dp).size(15.dp))
                            }
                        }
                    }
                    project?.let { p ->
                        Text(
                            listOf(p.group ?: stringResource(R.string.project_no_group_short), if (visible) Money.digits(stringResource(R.string.pu_will_tell, p.investors)) else stringResource(R.string.pu_saved_hidden)).joinToString(" · "),
                            fontSize = 12.5.sp, fontWeight = FontWeight.SemiBold, color = if (visible && p.investors == 0) Ims.Red else Ims.TextMuted,
                            modifier = Modifier.padding(top = 8.dp, start = 60.dp),
                        )
                    }
                    Spacer(Modifier.height(16.dp))
                    ComposerLine(title, { if (it.length <= 255) title = it }, stringResource(R.string.pu_title_hint), TextStyle(fontSize = 19.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink), enabled = !locked)
                    Spacer(Modifier.height(8.dp))
                    // The big text box: large letters while it is short, like Facebook.
                    val big = body.text.length < 90 && photos.isEmpty()
                    BasicTextField(
                        value = body,
                        onValueChange = { if (it.text.length <= 5000) body = it },
                        enabled = !locked,
                        textStyle = TextStyle(fontSize = if (big) 21.sp else 16.sp, lineHeight = if (big) 29.sp else 23.sp, color = Ims.Ink),
                        cursorBrush = SolidColor(Ims.Ink),
                        visualTransformation = remember { FeedMarkTransformation(Color(0xFFB4B9B0)) },
                        keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Sentences),
                        modifier = Modifier.fillMaxWidth().heightIn(min = 130.dp).animateContentSize(),
                        decorationBox = { inner ->
                            Box {
                                if (body.text.isEmpty()) Text(stringResource(R.string.pu_body_hint), fontSize = if (big) 21.sp else 16.sp, color = Ims.TextMuted)
                                inner()
                            }
                        },
                    )
                    AnimatedVisibility(photos.isNotEmpty()) {
                        Column {
                            Spacer(Modifier.height(10.dp))
                            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                photos.forEachIndexed { i, uri -> PhotoTile(uri, enabled = !locked) { photos.removeAt(i) } }
                            }
                            Text(Money.digits(stringResource(R.string.photos_label, photos.size, maxPhotos)), fontSize = 12.sp, color = Ims.TextMuted, modifier = Modifier.padding(top = 6.dp))
                        }
                    }
                    AnimatedVisibility(showVideo) {
                        Row(
                            Modifier.padding(top = 12.dp).fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(FeedSoft).padding(horizontal = 14.dp, vertical = 12.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Icon(CeoIcons.PlayCircle.ceoSized(20.dp), contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
                            Spacer(Modifier.width(10.dp))
                            Box(Modifier.weight(1f)) {
                                ComposerLine(video, { if (it.length <= 500) video = it }, stringResource(R.string.update_video_label), TextStyle(fontSize = 15.sp, color = Ims.Ink), enabled = !locked, uri = true)
                            }
                        }
                    }
                    Spacer(Modifier.height(18.dp))
                    Box(Modifier.fillMaxWidth().height(1.dp).background(FeedLine))
                    OptionRow(CeoIcons.Campaign, stringResource(R.string.update_show_now), visible, !locked) { visible = it }
                }

                // Tool row above the keyboard.
                Box(Modifier.fillMaxWidth().height(1.dp).background(FeedLine))
                Row(Modifier.fillMaxWidth().padding(horizontal = 8.dp, vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                    val room = !locked && photos.size < maxPhotos
                    RoundTool(CeoIcons.PhotoLibrary, stringResource(R.string.photo_gallery), enabled = room, tint = Color(0xFF2E9E4F)) { gallery() }
                    RoundTool(CeoIcons.PhotoCamera, stringResource(R.string.photo_take), enabled = room, tint = Color(0xFF3B82F6)) { camera() }
                    RoundTool(CeoIcons.EmojiEmotions, stringResource(R.string.feed_emoji), enabled = !locked, tint = Color(0xFFE0A100), selected = emojiOpen) { emojiOpen = !emojiOpen }
                    RoundTool(CeoIcons.FormatBold, stringResource(R.string.feed_bold), enabled = !locked) { body = wrapSelection(body, "**") }
                    RoundTool(CeoIcons.FormatItalic, stringResource(R.string.feed_italic), enabled = !locked) { body = wrapSelection(body, "_") }
                    RoundTool(CeoIcons.FormatListBulleted, stringResource(R.string.feed_list), enabled = !locked) { body = toggleBullets(body) }
                    RoundTool(CeoIcons.PlayCircle, stringResource(R.string.pu_video), enabled = !locked, tint = Color(0xFFE5484D), selected = showVideo) { showVideo = !showVideo }
                    Spacer(Modifier.weight(1f))
                    InfoTipButton(stringResource(R.string.feed_format_info), size = 30.dp)
                }
                if (emojiOpen) {
                    FlowRow(
                        Modifier.fillMaxWidth().heightIn(max = 230.dp).verticalScroll(rememberScrollState()).background(FeedSoft).padding(horizontal = 8.dp, vertical = 8.dp),
                        maxItemsInEachRow = 8,
                    ) {
                        FeedEmoji.forEach { e ->
                            Box(Modifier.weight(1f).height(44.dp).clip(RoundedCornerShape(12.dp)).pressable { body = insertText(body, e) }, contentAlignment = Alignment.Center) {
                                Text(e, fontSize = 24.sp)
                            }
                        }
                    }
                }
            }

            if (pickProject) {
                ModalBottomSheet(onDismissRequest = { pickProject = false }, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
                    Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(start = 18.dp, end = 18.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Text(stringResource(R.string.pu_which_project), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                        projects.forEach { p ->
                            val selected = p == project
                            val rowShape = RoundedCornerShape(22.dp)
                            Row(
                                Modifier.fillMaxWidth().clip(rowShape)
                                    .border(if (selected) 1.5.dp else 1.dp, if (selected) Ims.Lime else FeedLine, rowShape)
                                    .pressable { project = p; pickProject = false }
                                    .padding(12.dp),
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Initial(p.name, 42.dp, Pastel.Lime)
                                Spacer(Modifier.width(12.dp))
                                Column(Modifier.weight(1f)) {
                                    Text(listOf(p.code, p.name).filter { it.isNotBlank() }.joinToString(" — "), fontSize = 15.sp, fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                    Text(
                                        Money.digits(listOfNotNull(p.group ?: stringResource(R.string.project_no_group_short), stringResource(R.string.pu_investors_n, p.investors), p.company.takeIf { it.isNotBlank() }).joinToString(" · ")),
                                        fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                                    )
                                }
                                if (selected) {
                                    Box(Modifier.size(26.dp).clip(CircleShape).background(Ims.Lime), contentAlignment = Alignment.Center) {
                                        Icon(CeoIcons.Check.ceoSized(17.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(17.dp))
                                    }
                                } else {
                                    Box(Modifier.size(26.dp).clip(CircleShape).border(1.5.dp, Color(0xFFDDE1DA), CircleShape))
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}
