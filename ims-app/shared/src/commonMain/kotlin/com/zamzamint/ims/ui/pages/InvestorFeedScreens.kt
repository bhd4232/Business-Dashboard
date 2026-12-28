package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.ui.desktop.isWideDesktop
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.OpenInNew
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.*
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.layout.ContentScale
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.InvestorFeedComment
import com.zamzamint.ims.data.InvestorFeedList
import com.zamzamint.ims.data.InvestorFeedPost
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.RoundIconAction
import com.zamzamint.ims.ui.components.Soft
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

/*
 * Investor Portal phase 2 (docs/mobile-app/ARCHITECTURE.md I8): Company Feed.
 * Shows published posts from every IMS-live company the investor or partner
 * belongs to (pinned first, newest first). Likes, comments (other investors
 * appear unnamed), and deleting own comments go through the server's
 * FeedService. Pictures are fetched in memory with the Bearer token.
 */

@Composable
fun MyFeedScreen(
    session: Session,
    load: suspend () -> InvestorFeedList,
    loadImage: suspend (String) -> ByteArray,
    onLike: suspend (InvestorFeedPost) -> String?,
    onComment: suspend (InvestorFeedPost, String) -> String?,
    onDeleteComment: suspend (Long, Long) -> String?,
    onSignedOut: () -> Unit,
    /** Null when Feed is opened as a tab of the investor bar (owner 2026-12-15). */
    onBack: (() -> Unit)?,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    val drafts = remember { mutableStateMapOf<String, String>() }
    var deleting by remember { mutableStateOf<Pair<Long, InvestorFeedComment>?>(null) }
    var previewImage by remember { mutableStateOf<ImageBitmap?>(null) }
    val run = runner(actions) {
        deleting = null
        reload++
    }

    PageFrame(stringResource(R.string.feed_title), session, onBack) {
        Loadable(load, onSignedOut, reloadKey = reload) { data ->
            val rows = data.items
            val postCard: @Composable (InvestorFeedPost) -> Unit = { post ->
                val key = "${post.companyId}-${post.id}"
                val draft = drafts[key].orEmpty()
                FeedPostCard(
                    post = post,
                    sample = session.sample,
                    draft = draft,
                    busy = actions.busy,
                    loadImage = loadImage,
                    onPreviewImage = { previewImage = it },
                    onDraftChange = { drafts[key] = it.take(1000) },
                    onLike = { run { onLike(post) } },
                    onSendComment = {
                        val text = draft.trim()
                        if (text.isNotEmpty()) {
                            run {
                                val msg = onComment(post, text)
                                drafts[key] = ""
                                msg
                            }
                        }
                    },
                    onRequestDelete = { comment -> deleting = post.companyId to comment },
                )
            }
            if (isWideDesktop()) {
                // Desktop: the posts as one reading column, the feed's figures in a side column (plan §4.2).
                Row(Modifier.fillMaxSize().padding(horizontal = 16.dp), horizontalArrangement = Arrangement.spacedBy(20.dp)) {
                    LazyColumn(Modifier.weight(1f).fillMaxHeight().imePadding(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        item { Spacer(Modifier.height(4.dp)) }
                        if (rows.isEmpty()) item { if (data.imsLive) EmptyBento(stringResource(R.string.feed_empty)) else SoftEmpty() }
                        items(rows, key = { "${it.companyId}-${it.id}" }) { post -> postCard(post) }
                        item { Spacer(Modifier.height(24.dp)) }
                    }
                    Column(Modifier.width(360.dp).fillMaxHeight().verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        FeedSummary(rows)
                        if (!data.imsLive) NoteBento(stringResource(R.string.feed_not_open))
                    }
                }
                return@Loadable
            }
            LazyColumn(
                Modifier.fillMaxSize().imePadding().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item { FeedSummary(rows) }
                if (!data.imsLive) item { NoteBento(stringResource(R.string.feed_not_open)) }
                if (rows.isEmpty()) {
                    item {
                        if (data.imsLive) EmptyBento(stringResource(R.string.feed_empty)) else SoftEmpty()
                    }
                }
                items(rows, key = { "${it.companyId}-${it.id}" }) { post -> postCard(post) }
                item { Spacer(Modifier.height(pageBottom())) }
            }
        }
    }

    deleting?.let { (companyId, comment) ->
        ConfirmDialog(
            title = stringResource(R.string.feed_delete_title),
            text = stringResource(R.string.feed_delete_confirm),
            confirmText = stringResource(R.string.feed_delete),
            busy = actions.busy,
            onDismiss = { deleting = null },
            onConfirm = { run { onDeleteComment(companyId, comment.id) } },
        )
    }

    previewImage?.let { bmp ->
        AlertDialog(
            onDismissRequest = { previewImage = null },
            text = {
                Image(
                    bmp,
                    contentDescription = null,
                    contentScale = ContentScale.Fit,
                    modifier = Modifier.fillMaxWidth().heightIn(max = 420.dp).clip(RoundedCornerShape(16.dp)),
                )
            },
            confirmButton = { TextButton(onClick = { previewImage = null }) { Text(stringResource(R.string.back)) } },
            containerColor = Ims.Surface,
        )
    }

    ActionErrorDialog(actions)
}

/** How many posts, how many pinned, how many likes. */
@Composable
private fun FeedSummary(rows: List<InvestorFeedPost>) {
    BentoSummary(
        value = rows.size.toString(),
        label = stringResource(R.string.feed_title),
        icon = CeoIcons.DynamicFeed,
        modifier = Modifier.padding(top = 4.dp),
        stats = listOf(
            BentoStat(rows.count { it.isPinned }.toString(), stringResource(R.string.feed_pinned), CeoIcons.PushPin, Pastel.Amber),
            BentoStat(rows.sumOf { it.likesCount }.toString(), stringResource(R.string.feed_likes), CeoIcons.Favorite, Pastel.Rose),
        ),
    )
}

@Composable
private fun FeedPostCard(
    post: InvestorFeedPost,
    sample: Boolean,
    draft: String,
    busy: Boolean,
    loadImage: suspend (String) -> ByteArray,
    onPreviewImage: (ImageBitmap) -> Unit,
    onDraftChange: (String) -> Unit,
    onLike: () -> Unit,
    onSendComment: () -> Unit,
    onRequestDelete: (InvestorFeedComment) -> Unit,
) {
    val (kindIcon, kindTone) = when (post.kind) {
        "news" -> CeoIcons.Campaign to Pastel.Peach
        "link" -> CeoIcons.Link to Pastel.Sky
        else -> CeoIcons.DynamicFeed to Pastel.Lime
    }

    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(16.dp)) {
        // Header: icon badge, company + published date, pinned/kind pills
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(kindIcon, kindTone, 42.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    post.company.ifBlank { stringResource(R.string.feed_title) },
                    style = MaterialTheme.typography.titleSmall,
                    fontWeight = FontWeight.Bold,
                    color = Ims.Ink,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                )
                val dateStr = day(post.publishedAt)
                if (dateStr.isNotBlank()) Muted(dateStr)
            }
            if (post.isPinned) {
                StatusPill(stringResource(R.string.feed_pinned), PillTone.Lime)
            } else if (post.kind == "news") {
                StatusPill(stringResource(R.string.feed_kind_news), PillTone.Amber)
            } else if (post.kind == "link") {
                StatusPill(stringResource(R.string.feed_kind_link), PillTone.Neutral)
            }
        }

        // Title and body
        post.title?.takeIf { it.isNotBlank() }?.let {
            Spacer(Modifier.height(10.dp))
            Title(it)
        }
        if (post.body.isNotBlank()) {
            Spacer(Modifier.height(6.dp))
            Text(com.zamzamint.ims.ui.components.feedText(post.body), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
        }

        // Optional external link
        post.linkUrl?.trim()?.takeIf { it.startsWith("http://") || it.startsWith("https://") }?.let { url ->
            Spacer(Modifier.height(10.dp))
            Row(
                Modifier
                    .clip(CircleShape)
                    .background(Pastel.Sky.bg)
                    .pressable { com.zamzamint.ims.platform.openUrl(url) }
                    .padding(horizontal = 14.dp, vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                Icon(CeoIcons.OpenInNew, contentDescription = null, tint = Pastel.Sky.fg, modifier = Modifier.size(16.dp))
                Text(
                    stringResource(R.string.feed_open_link),
                    color = Pastel.Sky.fg,
                    fontWeight = FontWeight.Bold,
                    fontSize = 13.sp,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                )
            }
        }

        // Horizontal photo strip (loaded with Bearer token into memory)
        if (post.images.isNotEmpty()) {
            Spacer(Modifier.height(12.dp))
            if (sample) {
                Muted(stringResource(R.string.feed_sample_image))
            } else {
                LazyRow(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    items(post.images, key = { it }) { url ->
                        FeedImageThumb(url, loadImage, onPreviewImage)
                    }
                }
            }
        }

        // Like pill + comment count
        Spacer(Modifier.height(12.dp))
        Row(
            Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            val likeBg = if (post.likedByMe) Pastel.Rose.bg else Soft.Page
            val likeFg = if (post.likedByMe) Pastel.Rose.fg else Ims.Ink
            Row(
                Modifier
                    .heightIn(min = 38.dp)
                    .clip(CircleShape)
                    .background(likeBg)
                    .border(1.dp, if (post.likedByMe) Pastel.Rose.fg.copy(alpha = 0.25f) else Soft.Rim, CircleShape)
                    .then(if (!busy) Modifier.pressable(onLike) else Modifier)
                    .padding(horizontal = 14.dp, vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                Icon(
                    if (post.likedByMe) CeoIcons.Favorite else CeoIcons.FavoriteBorder,
                    contentDescription = stringResource(if (post.likedByMe) R.string.feed_liked else R.string.feed_like),
                    tint = likeFg,
                    modifier = Modifier.size(18.dp),
                )
                Text(
                    "${stringResource(if (post.likedByMe) R.string.feed_liked else R.string.feed_like)} · ${post.likesCount}",
                    color = likeFg,
                    fontWeight = FontWeight.Bold,
                    fontSize = 14.sp,
                )
            }
            Text(
                stringResource(R.string.feed_comments_count, post.comments.size),
                style = MaterialTheme.typography.bodyMedium,
                color = Ims.TextMuted,
            )
        }

        // Comments list
        if (post.comments.isNotEmpty()) {
            Spacer(Modifier.height(12.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                post.comments.forEach { comment ->
                    Row(
                        Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(16.dp))
                            .background(Soft.Page)
                            .padding(horizontal = 12.dp, vertical = 10.dp),
                        verticalAlignment = Alignment.Top,
                    ) {
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                            val author = comment.author.ifBlank {
                                stringResource(if (comment.mine) R.string.feed_comment_you else R.string.feed_comment_other)
                            }
                            Row(
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(6.dp),
                            ) {
                                Text(author, style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
                                val cDate = day(comment.createdAt)
                                if (cDate.isNotBlank()) {
                                    Text(cDate, style = MaterialTheme.typography.labelSmall, color = Ims.TextMuted)
                                }
                            }
                            Text(comment.body, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                        }
                        if (comment.mine) {
                            Spacer(Modifier.width(6.dp))
                            Box(
                                Modifier
                                    .size(34.dp)
                                    .clip(CircleShape)
                                    .background(Pastel.Rose.bg)
                                    .then(if (!busy) Modifier.pressable { onRequestDelete(comment) } else Modifier),
                                contentAlignment = Alignment.Center,
                            ) {
                                Icon(
                                    CeoIcons.DeleteOutline,
                                    contentDescription = stringResource(R.string.feed_delete),
                                    tint = Pastel.Rose.fg,
                                    modifier = Modifier.size(18.dp),
                                )
                            }
                        }
                    }
                }
            }
        }

        // Comment composer or closed notice
        Spacer(Modifier.height(10.dp))
        if (post.commentsEnabled) {
            Row(
                Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                OutlinedTextField(
                    value = draft,
                    onValueChange = onDraftChange,
                    placeholder = { Text(stringResource(R.string.feed_comment_hint), fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis) },
                    singleLine = true,
                    shape = CircleShape,
                    colors = OutlinedTextFieldDefaults.colors(
                        focusedBorderColor = Ims.LimeDeep,
                        unfocusedBorderColor = Soft.Rim,
                        focusedContainerColor = Soft.Page,
                        unfocusedContainerColor = Soft.Page,
                        cursorColor = Ims.Ink,
                    ),
                    modifier = Modifier.weight(1f),
                )
                RoundIconAction(
                    icon = CeoIcons.Send,
                    description = stringResource(R.string.feed_send),
                    onClick = { if (!busy && draft.isNotBlank()) onSendComment() },
                    tone = if (draft.isNotBlank() && !busy) Pastel.Lime else Pastel.Neutral,
                )
            }
        } else {
            Muted(stringResource(R.string.feed_comments_closed))
        }
    }
}

@Composable
private fun FeedImageThumb(
    url: String,
    loadImage: suspend (String) -> ByteArray,
    onPreview: (ImageBitmap) -> Unit,
) {
    val state by produceState<Result<ImageBitmap>?>(null, url) {
        value = runCatching {
            val bytes = loadImage(url)
            withContext(Dispatchers.Default) {
                bytes.toImageBitmap() ?: error("invalid image")
            }
        }
    }
    val res = state
    Box(
        Modifier
            .size(150.dp)
            .clip(RoundedCornerShape(18.dp))
            .background(Soft.Page)
            .border(1.dp, Soft.Rim, RoundedCornerShape(18.dp)),
        contentAlignment = Alignment.Center,
    ) {
        when {
            res == null -> CircularProgressIndicator(color = Ims.Ink, strokeWidth = 2.dp, modifier = Modifier.size(24.dp))
            res.isSuccess -> {
                val bmp = res.getOrThrow()
                Image(
                    bmp,
                    contentDescription = null,
                    contentScale = ContentScale.Crop,
                    modifier = Modifier.fillMaxSize().pressable { onPreview(bmp) },
                )
            }
            else -> Icon(CeoIcons.BrokenImage, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(28.dp))
        }
    }
}
