package com.zamzamint.ims.ui.pages

import android.graphics.BitmapFactory
import android.net.Uri
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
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
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.core.content.FileProvider
import com.zamzamint.ims.R
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.FeedCompany
import com.zamzamint.ims.data.NewPost
import com.zamzamint.ims.ui.components.AppToast
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.CompanyLogo
import com.zamzamint.ims.ui.components.FeedMarkTransformation
import com.zamzamint.ims.ui.components.ImsSheetHandle
import com.zamzamint.ims.ui.components.ImsSheetShape
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.ceoSized
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/*
 * "Create post" (owner 2026-12-15): a full page like Facebook's, opened from the round "+" at the
 * bottom of the Feed. On top the company the post goes to (logo, name, switch sheet) and the kind;
 * then a big "What's on your mind?" box with bold / italic / list marks drawn as you type, the
 * chosen photos as tiles with a remove button, and a tool row above the keyboard: gallery,
 * camera, emoji, bold, italic, list, link. Pin and comments sit at the end. It still sends the
 * same form as before (FeedService decides), so the website and the app keep one rule.
 */

private val FeedLine = Color(0xFFECEEE9)
private val FeedSoft = Color(0xFFF3F4F0)

/** Emoji the office uses most in posts; a short, fixed set keeps the panel quick to scan. */
private val FeedEmoji = listOf(
    "😀", "😊", "😍", "🥳", "👍", "👏", "🙏", "💪", "🎉", "🎁", "🔥", "✨",
    "❤️", "💚", "⭐", "✅", "📢", "📣", "📦", "🚚", "🛍️", "💰", "📈", "📊",
    "🤝", "🏢", "🕌", "🌙", "☀️", "🌧️", "⏰", "📅", "📌", "📍", "📞", "✉️",
    "🎯", "🚀", "💡", "⚠️", "❗", "❓", "👉", "👇", "🇧🇩", "😢", "😮", "😂",
)

@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
internal fun FeedComposer(
    companies: List<FeedCompany>,
    kinds: List<Choice>,
    maxImages: Int,
    busy: Boolean,
    onDismiss: () -> Unit,
    onConfirm: (Long, NewPost) -> Unit,
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var company by remember { mutableStateOf(companies.firstOrNull()) }
    var kind by remember { mutableStateOf(kinds.firstOrNull()?.key ?: "post") }
    var title by remember { mutableStateOf("") }
    var body by remember { mutableStateOf(TextFieldValue("")) }
    var link by remember { mutableStateOf("") }
    var showLink by remember { mutableStateOf(false) }
    var pinned by remember { mutableStateOf(false) }
    var comments by remember { mutableStateOf(true) }
    var emojiOpen by remember { mutableStateOf(false) }
    var pickCompany by remember { mutableStateOf(false) }
    val photos = remember { mutableStateListOf<Uri>() }
    var reading by remember { mutableStateOf(false) }
    var pending by remember { mutableStateOf<Uri?>(null) }
    val unreadable = stringResource(R.string.photo_unreadable)
    val tooMany = stringResource(R.string.photos_max, maxImages)
    val locked = busy || reading
    val ok = company != null && body.text.isNotBlank() && !locked

    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { taken ->
        val uri = pending
        if (taken && uri != null && photos.size < maxImages) photos.add(uri)
        pending = null
    }
    val gallery = rememberLauncherForActivityResult(ActivityResultContracts.GetMultipleContents()) { uris ->
        val room = maxImages - photos.size
        if (uris.size > room) AppToast.info(tooMany)
        uris.take(room).forEach { photos.add(it) }
    }

    fun close() { if (!locked) onDismiss() }

    Dialog(onDismissRequest = ::close, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        BackHandler(enabled = emojiOpen) { emojiOpen = false }
        Column(Modifier.fillMaxSize().background(Color.White).safeDrawingPadding().imePadding()) {
            // Top bar: close · "Create post" · Post.
            Row(Modifier.fillMaxWidth().padding(start = 8.dp, end = 14.dp, top = 8.dp, bottom = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                RoundTool(CeoIcons.Close, stringResource(R.string.close), enabled = !locked, onClick = ::close)
                Text(
                    stringResource(R.string.feed_create_post), fontSize = 19.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink,
                    modifier = Modifier.weight(1f).padding(start = 6.dp),
                )
                Box(
                    Modifier.clip(CircleShape).background(if (ok) Ims.Lime else FeedSoft)
                        .then(
                            if (ok) Modifier.pressable {
                                val c = company ?: return@pressable
                                reading = true
                                scope.launch {
                                    val read = readPhotos(context, photos.toList())
                                    reading = false
                                    if (read == null) AppToast.info(unreadable)
                                    else onConfirm(c.id, NewPost(kind, title.trim(), body.text.trim(), if (showLink || kind == "link") link.trim() else "", pinned, comments, read))
                                }
                            } else Modifier,
                        )
                        .padding(horizontal = 20.dp, vertical = 10.dp),
                ) {
                    Text(
                        stringResource(if (locked) R.string.feed_posting else R.string.feed_post),
                        fontSize = 15.sp, fontWeight = FontWeight.Bold, color = if (ok || locked) Ims.Ink else Ims.TextMuted,
                    )
                }
            }
            Box(Modifier.fillMaxWidth().height(1.dp).background(FeedLine))

            Column(Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState()).padding(horizontal = 18.dp, vertical = 14.dp)) {
                // Who posts: the company's logo and name, a switch when there are more, and the kind.
                Row(verticalAlignment = Alignment.CenterVertically) {
                    company?.let { CompanyLogo(it.name, it.logoUrl, 48.dp) }
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) {
                        val canPick = companies.size > 1 && !locked
                        val changeText = stringResource(R.string.wh_company_change)
                        Row(
                            Modifier.clip(RoundedCornerShape(10.dp))
                                .then(if (canPick) Modifier.pressable { pickCompany = true } else Modifier)
                                .semantics { contentDescription = (company?.name ?: "") + if (canPick) ", $changeText" else "" },
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Text(company?.name ?: stringResource(R.string.company_label), fontSize = 16.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                            if (canPick) Icon(CeoIcons.UnfoldMore.ceoSized(18.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.padding(start = 4.dp).size(18.dp))
                        }
                        // Who reads it: the chosen company's investors (none = nobody would see the post).
                        company?.investors?.let { n ->
                            Text(
                                com.zamzamint.ims.data.Money.digits(stringResource(R.string.feed_audience, n)),
                                fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = if (n > 0) Ims.TextMuted else Ims.Red,
                            )
                        }
                        if (company == null) {
                            Text(stringResource(R.string.feed_no_company), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = Ims.Red)
                        }
                        Spacer(Modifier.height(6.dp))
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            kinds.forEach { k ->
                                val on = kind == k.key
                                Text(
                                    k.label, fontSize = 13.sp, fontWeight = if (on) FontWeight.Bold else FontWeight.Medium, color = Ims.Ink,
                                    modifier = Modifier.clip(CircleShape).background(if (on) Pastel.Lime.bg else Color.White)
                                        .border(1.dp, if (on) Pastel.Lime.bg else FeedLine, CircleShape)
                                        .pressable { if (!locked) { kind = k.key; if (k.key == "link") showLink = true } }
                                        .padding(horizontal = 12.dp, vertical = 5.dp),
                                )
                            }
                        }
                    }
                }
                Spacer(Modifier.height(14.dp))
                PlainField(title, { if (it.length <= 255) title = it }, stringResource(R.string.feed_title_optional), TextStyle(fontSize = 18.sp, fontWeight = FontWeight.Bold, color = Ims.Ink), enabled = !locked)
                Spacer(Modifier.height(6.dp))
                // The big text box: large letters while the post is short, like Facebook.
                val big = body.text.length < 90 && photos.isEmpty()
                BasicTextField(
                    value = body,
                    onValueChange = { if (it.text.length <= 5000) body = it },
                    enabled = !locked,
                    textStyle = TextStyle(fontSize = if (big) 22.sp else 16.sp, lineHeight = if (big) 30.sp else 23.sp, color = Ims.Ink),
                    cursorBrush = SolidColor(Ims.Ink),
                    visualTransformation = remember { FeedMarkTransformation(Color(0xFFB4B9B0)) },
                    keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Sentences),
                    modifier = Modifier.fillMaxWidth().heightIn(min = 140.dp),
                    decorationBox = { inner ->
                        Box {
                            if (body.text.isEmpty()) Text(stringResource(R.string.feed_whats_on_mind), fontSize = if (big) 22.sp else 16.sp, color = Ims.TextMuted)
                            inner()
                        }
                    },
                )
                if (photos.isNotEmpty()) {
                    Spacer(Modifier.height(10.dp))
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        photos.forEachIndexed { i, uri -> PhotoTile(uri, enabled = !locked) { photos.removeAt(i) } }
                    }
                    Text(stringResource(R.string.photos_label, photos.size, maxImages), fontSize = 12.sp, color = Ims.TextMuted, modifier = Modifier.padding(top = 6.dp))
                }
                if (showLink || kind == "link") {
                    Spacer(Modifier.height(12.dp))
                    Row(
                        Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(FeedSoft).padding(horizontal = 14.dp, vertical = 12.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Icon(CeoIcons.Link.ceoSized(20.dp), contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
                        Spacer(Modifier.width(10.dp))
                        Box(Modifier.weight(1f)) {
                            PlainField(link, { if (it.length <= 500) link = it }, stringResource(R.string.feed_link_label), TextStyle(fontSize = 15.sp, color = Ims.Ink), enabled = !locked, uri = true)
                        }
                    }
                }
                Spacer(Modifier.height(18.dp))
                Box(Modifier.fillMaxWidth().height(1.dp).background(FeedLine))
                OptionRow(CeoIcons.PushPin, stringResource(R.string.feed_pin), pinned, !locked) { pinned = it }
                OptionRow(CeoIcons.Comment, stringResource(R.string.feed_comments), comments, !locked) { comments = it }
            }

            // Tool row above the keyboard.
            Box(Modifier.fillMaxWidth().height(1.dp).background(FeedLine))
            Row(Modifier.fillMaxWidth().padding(horizontal = 8.dp, vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                val room = !locked && photos.size < maxImages
                RoundTool(CeoIcons.PhotoLibrary, stringResource(R.string.photo_gallery), enabled = room, tint = Color(0xFF2E9E4F)) { gallery.launch("image/*") }
                RoundTool(CeoIcons.PhotoCamera, stringResource(R.string.photo_take), enabled = room, tint = Color(0xFF3B82F6)) {
                    val dir = File(context.cacheDir, "photos").apply { mkdirs() }
                    val uri = FileProvider.getUriForFile(context, context.packageName + ".files", File(dir, "post-${System.currentTimeMillis()}.jpg"))
                    pending = uri
                    camera.launch(uri)
                }
                RoundTool(CeoIcons.EmojiEmotions, stringResource(R.string.feed_emoji), enabled = !locked, tint = Color(0xFFE0A100), selected = emojiOpen) { emojiOpen = !emojiOpen }
                RoundTool(CeoIcons.FormatBold, stringResource(R.string.feed_bold), enabled = !locked) { body = wrapSelection(body, "**") }
                RoundTool(CeoIcons.FormatItalic, stringResource(R.string.feed_italic), enabled = !locked) { body = wrapSelection(body, "_") }
                RoundTool(CeoIcons.FormatListBulleted, stringResource(R.string.feed_list), enabled = !locked) { body = toggleBullets(body) }
                RoundTool(CeoIcons.Link, stringResource(R.string.feed_link_label), enabled = !locked, selected = showLink || kind == "link") { showLink = !showLink || kind == "link" }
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

        if (pickCompany) {
            ModalBottomSheet(onDismissRequest = { pickCompany = false }, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
                Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(start = 18.dp, end = 18.dp, bottom = 28.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text(stringResource(R.string.feed_post_as), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                    companies.forEach { c ->
                        val selected = c.id == company?.id
                        val rowShape = RoundedCornerShape(22.dp)
                        Row(
                            Modifier.fillMaxWidth().clip(rowShape)
                                .border(if (selected) 1.5.dp else 1.dp, if (selected) Ims.Lime else FeedLine, rowShape)
                                .pressable { company = c; pickCompany = false }
                                .padding(12.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            CompanyLogo(c.name, c.logoUrl, 44.dp)
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(c.name, fontSize = 15.sp, fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                c.investors?.let { n ->
                                    Text(com.zamzamint.ims.data.Money.digits(stringResource(R.string.feed_audience, n)), fontSize = 12.sp, color = if (n > 0) Ims.TextMuted else Ims.Red)
                                }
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
                }
            }
        }
    }
}

@Composable
private fun RoundTool(icon: ImageVector, description: String, enabled: Boolean, tint: Color = Ims.Ink, selected: Boolean = false, onClick: () -> Unit) {
    Box(
        Modifier.size(42.dp).clip(CircleShape)
            .background(if (selected) Pastel.Lime.bg else Color.Transparent)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier)
            .semantics { contentDescription = description },
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon.ceoSized(22.dp), contentDescription = null, tint = if (enabled) tint else Ims.TextMuted.copy(alpha = 0.5f), modifier = Modifier.size(22.dp))
    }
}

@Composable
private fun PlainField(value: String, onChange: (String) -> Unit, placeholder: String, style: TextStyle, enabled: Boolean, uri: Boolean = false) {
    BasicTextField(
        value = value, onValueChange = onChange, enabled = enabled, singleLine = true, textStyle = style,
        cursorBrush = SolidColor(Ims.Ink),
        keyboardOptions = if (uri) KeyboardOptions(keyboardType = KeyboardType.Uri) else KeyboardOptions(capitalization = KeyboardCapitalization.Sentences),
        modifier = Modifier.fillMaxWidth(),
        decorationBox = { inner ->
            Box {
                if (value.isEmpty()) Text(placeholder, style = style.copy(color = Ims.TextMuted, fontWeight = FontWeight.Normal))
                inner()
            }
        },
    )
}

@Composable
private fun OptionRow(icon: ImageVector, label: String, checked: Boolean, enabled: Boolean, onChange: (Boolean) -> Unit) {
    Row(Modifier.fillMaxWidth().padding(vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(36.dp).clip(CircleShape).background(FeedSoft), contentAlignment = Alignment.Center) {
            Icon(icon.ceoSized(19.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(19.dp))
        }
        Spacer(Modifier.width(12.dp))
        Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
        Switch(
            checked = checked, onCheckedChange = onChange, enabled = enabled,
            colors = SwitchDefaults.colors(checkedTrackColor = Ims.Lime, checkedThumbColor = Color.White, checkedBorderColor = Ims.Lime),
        )
    }
}

/** A chosen photo as a small tile with a round "×" to take it out. */
@Composable
private fun PhotoTile(uri: Uri, enabled: Boolean, onRemove: () -> Unit) {
    val context = LocalContext.current
    val thumb by produceState<ImageBitmap?>(null, uri) {
        value = withContext(Dispatchers.IO) {
            runCatching {
                val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
                context.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
                var sample = 1
                while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= 300) sample *= 2
                context.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = sample }) }?.asImageBitmap()
            }.getOrNull()
        }
    }
    Box(Modifier.size(104.dp).clip(RoundedCornerShape(18.dp)).background(FeedSoft)) {
        thumb?.let { Image(it, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize()) }
        if (enabled) {
            val removeText = stringResource(R.string.feed_photo_remove)
            Box(
                Modifier.align(Alignment.TopEnd).padding(6.dp).size(26.dp).clip(CircleShape).background(Color.White.copy(alpha = 0.92f))
                    .pressable(onRemove).semantics { contentDescription = removeText },
                contentAlignment = Alignment.Center,
            ) { Icon(CeoIcons.Close.ceoSized(15.dp), contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(15.dp)) }
        }
    }
}

/** Puts [mark] around the chosen words, or two marks with the cursor between them when nothing is chosen. */
internal fun wrapSelection(value: TextFieldValue, mark: String): TextFieldValue {
    val start = minOf(value.selection.start, value.selection.end)
    val end = maxOf(value.selection.start, value.selection.end)
    val text = value.text
    if (start == end) {
        val t = text.substring(0, start) + mark + mark + text.substring(end)
        return TextFieldValue(t, TextRange(start + mark.length))
    }
    // Already marked: take the marks off again.
    if (start >= mark.length && end + mark.length <= text.length && text.substring(start - mark.length, start) == mark && text.substring(end, end + mark.length) == mark) {
        val t = text.substring(0, start - mark.length) + text.substring(start, end) + text.substring(end + mark.length)
        return TextFieldValue(t, TextRange(start - mark.length, end - mark.length))
    }
    val t = text.substring(0, start) + mark + text.substring(start, end) + mark + text.substring(end)
    return TextFieldValue(t, TextRange(start + mark.length, end + mark.length))
}

/** Starts each chosen line with "• ", or takes the "• " off when every chosen line has one. */
internal fun toggleBullets(value: TextFieldValue): TextFieldValue {
    val text = value.text
    val selStart = minOf(value.selection.start, value.selection.end)
    val selEnd = maxOf(value.selection.start, value.selection.end)
    val lineStart = text.lastIndexOf('\n', (selStart - 1).coerceAtLeast(0)).let { if (selStart == 0 || it < 0) 0 else it + 1 }
    val lineEnd = text.indexOf('\n', selEnd).let { if (it < 0) text.length else it }
    val lines = text.substring(lineStart, lineEnd).split('\n')
    val bullet = "• "
    val allBulleted = lines.all { it.startsWith(bullet) }
    val changed = lines.joinToString("\n") { if (allBulleted) it.removePrefix(bullet) else if (it.startsWith(bullet)) it else bullet + it }
    val t = text.substring(0, lineStart) + changed + text.substring(lineEnd)
    val cursor = (lineStart + changed.length).coerceIn(0, t.length)
    return TextFieldValue(t, TextRange(cursor))
}

/** Puts [insert] where the cursor is (in place of chosen words). */
internal fun insertText(value: TextFieldValue, insert: String): TextFieldValue {
    val start = minOf(value.selection.start, value.selection.end)
    val end = maxOf(value.selection.start, value.selection.end)
    if (value.text.length - (end - start) + insert.length > 5000) return value
    val t = value.text.substring(0, start) + insert + value.text.substring(end)
    return TextFieldValue(t, TextRange(start + insert.length))
}
