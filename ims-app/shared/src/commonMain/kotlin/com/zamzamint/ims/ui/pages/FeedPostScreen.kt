package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*
import com.zamzamint.ims.*

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import com.zamzamint.ims.ui.desktop.isDesktop
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.FeedPostComment
import com.zamzamint.ims.data.FeedPostDetail
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.EmptyBento
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftPanel
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.components.feedText
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton

/**
 * One post of the office's Feed, opened from the list (owner 2026-12-17: "who commented and what
 * cannot be seen"). The whole text, the pictures, how many saw and liked it, and every comment
 * with the investor who wrote it, as the web's post page and its Comments list show them to the
 * office. A comment can be hidden by someone allowed to moderate the feed (the web's "Hide").
 */
@Composable
fun FeedPostScreen(
    session: Session,
    load: suspend () -> FeedPostDetail,
    loadImage: suspend (String) -> ByteArray,
    hide: suspend (FeedPostDetail, FeedPostComment) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    var reload by remember { mutableIntStateOf(0) }
    var hiding by remember { mutableStateOf<Pair<FeedPostDetail, FeedPostComment>?>(null) }
    var preview by remember { mutableStateOf<ImageBitmap?>(null) }
    val run = runner(actions) { hiding = null; reload++ }

    PageFrame(stringResource(R.string.feed_post_title), session, onBack) {
        Loadable(load, onSignedOut, reloadKey = reload) { post ->
            if (isDesktop()) {
                // Desktop (DESKTOP-WEB-PLAN.md): the post and its comments in a centred ~680 dp column, like a
                // social feed, with the seen / likes / comments card in a side column.
                Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
                    Row(Modifier.widthIn(max = 1024.dp).fillMaxSize().padding(horizontal = 16.dp), verticalAlignment = Alignment.Top) {
                        LazyColumn(Modifier.weight(1f).widthIn(max = 680.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                            item { Spacer(Modifier.height(4.dp)) }
                            item { PostBody(post, loadImage) { preview = it } }
                            item { Section(stringResource(R.string.feed_comments_title)) }
                            if (post.comments.isEmpty()) {
                                item {
                                    EmptyBento(
                                        stringResource(if (post.commentsEnabled) R.string.feed_no_comments else R.string.feed_comments_closed),
                                        art = null, icon = CeoIcons.Comment, compact = true,
                                    )
                                }
                            }
                            items(post.comments, key = { it.id }) { c ->
                                CommentCard(c, canHide = post.canHide, busy = actions.busy) { hiding = post to c }
                            }
                            item { Spacer(Modifier.height(pageBottom())) }
                        }
                        Spacer(Modifier.width(20.dp))
                        Column(Modifier.width(320.dp).padding(top = 4.dp)) {
                            BentoSummary(
                                value = Money.digits(post.seen.toString()),
                                label = stringResource(R.string.feed_seen_by),
                                icon = CeoIcons.DynamicFeed,
                                stats = listOf(
                                    BentoStat(Money.digits(post.likes.toString()), stringResource(R.string.feed_likes), CeoIcons.Favorite, Pastel.Rose),
                                    BentoStat(Money.digits(post.commentsCount.toString()), stringResource(R.string.feed_comments_title), CeoIcons.Comment, Pastel.Sky),
                                ),
                            )
                        }
                    }
                }
                return@Loadable
            }
            LazyColumn(
                Modifier.fillMaxSize().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoSummary(
                        value = Money.digits(post.seen.toString()),
                        label = stringResource(R.string.feed_seen_by),
                        icon = CeoIcons.DynamicFeed,
                        modifier = Modifier.padding(top = 4.dp),
                        stats = listOf(
                            BentoStat(Money.digits(post.likes.toString()), stringResource(R.string.feed_likes), CeoIcons.Favorite, Pastel.Rose),
                            BentoStat(Money.digits(post.commentsCount.toString()), stringResource(R.string.feed_comments_title), CeoIcons.Comment, Pastel.Sky),
                        ),
                    )
                }
                item { PostBody(post, loadImage) { preview = it } }
                item { Section(stringResource(R.string.feed_comments_title)) }
                if (post.comments.isEmpty()) {
                    item {
                        EmptyBento(
                            stringResource(if (post.commentsEnabled) R.string.feed_no_comments else R.string.feed_comments_closed),
                            art = null, icon = CeoIcons.Comment, compact = true,
                        )
                    }
                }
                items(post.comments, key = { it.id }) { c ->
                    CommentCard(c, canHide = post.canHide, busy = actions.busy) { hiding = post to c }
                }
                item { Spacer(Modifier.height(pageBottom())) }
            }
        }
    }

    hiding?.let { (post, comment) ->
        ConfirmDialog(
            title = stringResource(R.string.feed_hide_title),
            text = stringResource(R.string.feed_hide_confirm),
            confirmText = stringResource(R.string.feed_hide),
            busy = actions.busy,
            onDismiss = { hiding = null },
            onConfirm = { run { hide(post, comment) } },
        )
    }

    preview?.let { bmp ->
        AlertDialog(
            onDismissRequest = { preview = null },
            text = {
                Image(
                    bmp, contentDescription = null, contentScale = ContentScale.Fit,
                    modifier = Modifier.fillMaxWidth().heightIn(max = 460.dp).clip(RoundedCornerShape(16.dp)),
                )
            },
            confirmButton = { TextButton(onClick = { preview = null }) { Text(stringResource(R.string.back)) } },
            containerColor = Ims.Surface,
        )
    }

    ActionErrorDialog(actions)
}

@Composable
private fun PostBody(post: FeedPostDetail, loadImage: suspend (String) -> ByteArray, onPreview: (ImageBitmap) -> Unit) {
    SoftPanel(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Pills {
                StatusPill(post.kindLabel?.takeIf { it.isNotBlank() } ?: post.kind, PillTone.Neutral)
                if (post.pinned) StatusPill(stringResource(R.string.feed_pinned), PillTone.Lime)
            }
            post.title?.takeIf { it.isNotBlank() }?.let {
                Text(it, fontSize = 19.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
            }
            Text(feedText(post.body), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink)
            post.linkUrl?.trim()?.takeIf { it.startsWith("http://") || it.startsWith("https://") }?.let { url ->
                Row(
                    Modifier.clip(CircleShape).background(Pastel.Sky.bg).pressable { openUrl(url) }.padding(horizontal = 14.dp, vertical = 8.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                ) {
                    Icon(CeoIcons.OpenInNew, contentDescription = null, tint = Pastel.Sky.fg, modifier = Modifier.size(16.dp))
                    Text(stringResource(R.string.feed_open_link), color = Pastel.Sky.fg, fontWeight = FontWeight.Bold, fontSize = 13.sp)
                }
            }
            if (post.images.isNotEmpty()) {
                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    post.images.forEach { url -> PostPicture(url, loadImage, onPreview) }
                }
            }
            Muted(Money.digits(listOfNotNull(post.company.takeIf { it.isNotBlank() }, day(post.publishedAt).ifBlank { null }).joinToString(" · ")))
        }
    }
}

/** A post's picture: one fixed square, the whole picture fitted inside; a tap shows it large. */
@Composable
private fun PostPicture(url: String, loadImage: suspend (String) -> ByteArray, onPreview: (ImageBitmap) -> Unit) {
    val state by produceState<Result<ImageBitmap>?>(null, url) {
        value = runCatching {
            val bytes = loadImage(url)
            kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { bytes.toImageBitmap() ?: error("not a picture") }
        }
    }
    Box(
        Modifier.size(150.dp).clip(RoundedCornerShape(18.dp)).background(Color(0xFFF4F6F1)),
        contentAlignment = Alignment.Center,
    ) {
        val r = state
        when {
            r == null -> CircularProgressIndicator(color = Ims.Ink, strokeWidth = 2.dp, modifier = Modifier.size(24.dp))
            r.isSuccess -> {
                val bmp = r.getOrThrow()
                // Fades in over the grey square it was given (image reveal).
                val reveal = com.zamzamint.ims.ui.components.rememberReveal(url, fetched = true)
                Image(bmp, contentDescription = null, contentScale = ContentScale.Fit, modifier = Modifier.fillMaxSize().graphicsLayer { alpha = reveal.value }.pressable { onPreview(bmp) })
            }
            else -> Icon(CeoIcons.BrokenImage, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(28.dp))
        }
    }
}

@Composable
private fun CommentCard(c: FeedPostComment, canHide: Boolean, busy: Boolean, onHide: () -> Unit) {
    SoftPanel(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(34.dp).clip(CircleShape).background(Pastel.Lime.bg), contentAlignment = Alignment.Center) {
                    Text(c.author.trim().take(1).uppercase().ifBlank { "?" }, fontWeight = FontWeight.ExtraBold, color = Pastel.Lime.fg, fontSize = 15.sp)
                }
                Spacer(Modifier.size(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(c.author, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = Ims.Ink, maxLines = 1)
                    Muted(Money.digits(day(c.createdAt)), maxLines = 1)
                }
                if (c.hidden) StatusPill(stringResource(R.string.feed_hidden), PillTone.Neutral)
            }
            Text(c.body, style = MaterialTheme.typography.bodyMedium, color = if (c.hidden) Ims.TextMuted else Ims.Ink)
            if (canHide && !c.hidden) {
                TintPillButton(stringResource(R.string.feed_hide), onClick = onHide, modifier = Modifier.padding(top = 4.dp), tone = Pastel.Rose, enabled = !busy)
            }
        }
    }
}
