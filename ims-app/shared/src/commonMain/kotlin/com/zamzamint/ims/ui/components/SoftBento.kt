package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import com.zamzamint.ims.ui.investor.FinLookAvatar
import com.zamzamint.ims.ui.investor.FinLookBackground
import com.zamzamint.ims.ui.investor.FinLookBadge
import com.zamzamint.ims.ui.investor.FinLookCard
import com.zamzamint.ims.ui.investor.FinLookChip
import com.zamzamint.ims.ui.investor.FinLookCount
import com.zamzamint.ims.ui.investor.FinLookEmpty
import com.zamzamint.ims.ui.investor.FinLookIconButton
import com.zamzamint.ims.ui.investor.FinLookLimeCard
import com.zamzamint.ims.ui.investor.FinLookListRow
import com.zamzamint.ims.ui.investor.FinLookMainAction
import com.zamzamint.ims.ui.investor.FinLookMetric
import com.zamzamint.ims.ui.investor.FinLookNewPill
import com.zamzamint.ims.ui.investor.FinLookPanel
import com.zamzamint.ims.ui.investor.FinLookRoundAction
import com.zamzamint.ims.ui.investor.FinLookSearch
import com.zamzamint.ims.ui.investor.FinLookSection
import com.zamzamint.ims.ui.investor.FinLookSummary
import com.zamzamint.ims.ui.investor.FinLookSurface
import com.zamzamint.ims.ui.investor.FinLookTintPill
import com.zamzamint.ims.ui.investor.FinLookWhitePill
import com.zamzamint.ims.ui.investor.LocalFinLook
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowForward
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Face
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.Res as R
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.runtime.getValue
import androidx.compose.animation.togetherWith
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import org.jetbrains.compose.resources.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.theme.Motion
import com.zamzamint.ims.ui.staff.StaffLookAvatar
import com.zamzamint.ims.ui.staff.StaffLookBackground
import com.zamzamint.ims.ui.staff.StaffLookBadge
import com.zamzamint.ims.ui.staff.StaffLookCard
import com.zamzamint.ims.ui.staff.StaffLookChip
import com.zamzamint.ims.ui.staff.StaffLookCount
import com.zamzamint.ims.ui.staff.StaffLookEmpty
import com.zamzamint.ims.ui.staff.StaffLookIconButton
import com.zamzamint.ims.ui.staff.StaffLookLimeCard
import com.zamzamint.ims.ui.staff.StaffLookListRow
import com.zamzamint.ims.ui.staff.StaffLookMainAction
import com.zamzamint.ims.ui.staff.StaffLookMetric
import com.zamzamint.ims.ui.staff.StaffLookNewPill
import com.zamzamint.ims.ui.staff.StaffLookPanel
import com.zamzamint.ims.ui.staff.StaffLookRoundAction
import com.zamzamint.ims.ui.staff.StaffLookSearch
import com.zamzamint.ims.ui.staff.StaffLookSection
import com.zamzamint.ims.ui.staff.StaffLookSummary
import com.zamzamint.ims.ui.staff.StaffLookSurface
import com.zamzamint.ims.ui.staff.StaffLookTintPill
import com.zamzamint.ims.ui.staff.StaffLookWhitePill

/*
 * Soft Minimalist + Bento Grid + Subtle Liquid Glass (docs/mobile-app/DESIGN.md §9,
 * owner approved 2026-12-08). The shared pieces every inner page is built from:
 * a pearl page with a pastel-lime top wash, white 24 dp Bento cards with feather
 * shadows, a pastel-lime highlight card with white pill buttons, whisper-pastel
 * icon badges, frosted chips, and the floating liquid-glass bottom bar.
 * References: docs/mobile-app/references/final-inner-pages-soft-bento.webp,
 * cohesive-flow-samples/07-soft-lime-bento-minimalist.jpg and 08-soft-lime-top-glow-minimalist.jpg.
 * No harsh black slabs: the only dark surface is the small pill of the active tab.
 */

/** Pastel pairs for icon badges: a whisper background and a deeper icon colour readable on it. */
enum class Pastel(val bg: Color, val fg: Color) {
    Lime(Color(0xFFE6F8C2), Color(0xFF4C7A00)),
    Mint(Color(0xFFDDF5E8), Color(0xFF1E8A55)),
    Sky(Color(0xFFDDEBFF), Color(0xFF2F6FD6)),
    Lavender(Color(0xFFEDE4FF), Color(0xFF7A4FD6)),
    Peach(Color(0xFFFFE8D8), Color(0xFFD5622A)),
    Rose(Color(0xFFFFE1E5), Color(0xFFCF3A4E)),
    Amber(Color(0xFFFFF2CC), Color(0xFFA67800)),
    Neutral(Color(0xFFF0F2EC), Color(0xFF5E625C)),
}

object Soft {
    val Page = Color(0xFFF8F9FA)
    val Card = Color.White
    val Rim = Color(0xFFEDEFE8)
    val Shadow = Color(0xFF3B5200)
    val Highlight = listOf(Color(0xFFF0FBD8), Color(0xFFD7F59A), Color(0xFFC4EE6E))
    val ActivePill = Color(0xFF1E211C)
    val Card24 = RoundedCornerShape(24.dp)
}

/** Room the floating bottom bar takes over the page; scrolling pages end with this much space. */
val LocalBarSpace = compositionLocalOf { 0.dp }

/** Staff office mode (owner 2026-12-09): the shared pieces draw the Staff look (ui/staff/StaffLook.kt). Off for CEO and Investor. */
val LocalStaffLook = compositionLocalOf { false }

/** Pearl page with a dreamy pastel-lime mist at the top that fades into the background. */
@Composable
fun SoftBackground(modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    if (LocalFinLook.current) return FinLookBackground(modifier, content)
    if (LocalStaffLook.current) return StaffLookBackground(modifier, content)
    // Plain white on every page (owner 2026-12-10): the lime top wash is gone.
    Box(modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Ims.PageTop, Ims.PageBottom))), content = content)
}

/** Round frosted-white icon button (back, search, settings) used in the page header. */
@Composable
fun GlassIconButton(icon: ImageVector, description: String?, onClick: () -> Unit, size: Dp = 44.dp) {
    if (LocalFinLook.current) return FinLookIconButton(icon, description, onClick, size)
    if (LocalStaffLook.current) return StaffLookIconButton(icon, description, onClick, size)
    Box(
        Modifier
            .size(size)
            .shadow(6.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.25f), spotColor = Soft.Shadow.copy(alpha = 0.25f))
            .clip(CircleShape)
            .background(Color.White.copy(alpha = 0.86f))
            .border(1.dp, Color.White, CircleShape)
            .pressable(onClick),
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon, contentDescription = description, tint = Ims.Ink, modifier = Modifier.size(22.dp))
    }
}

/** ⓘ button: help text is never printed as grey text, it opens from this icon (DESIGN.md §1). */
@Composable
fun InfoTipButton(text: String, title: String? = null, size: Dp = 32.dp) {
    val open = androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(false) }
    GlassIconButton(CeoIcons.Info, stringResource(R.string.info_tip_title), { open.value = true }, size)
    if (open.value) {
        com.zamzamint.ims.ui.components.ImsAlertDialog(
            tone = DialogTone.Info,
            onDismissRequest = { open.value = false },
            title = { Text(title ?: stringResource(R.string.info_tip_title)) },
            text = { Text(text) },
            confirmButton = { com.zamzamint.ims.ui.components.ImsTextButton(onClick = { open.value = false }) { Text(stringResource(R.string.ok)) } },
        )
    }
}

/** White 24 dp Bento card with a feather shadow and a 1 dp white rim. */
@Composable
fun BentoCard(
    modifier: Modifier = Modifier,
    onClick: (() -> Unit)? = null,
    padding: PaddingValues = PaddingValues(16.dp),
    content: @Composable ColumnScope.() -> Unit,
) {
    if (LocalFinLook.current) return FinLookCard(modifier, onClick, padding, content)
    if (LocalStaffLook.current) return StaffLookCard(modifier, onClick, padding, content)
    Column(
        modifier
            .shadow(10.dp, Soft.Card24, ambientColor = Soft.Shadow.copy(alpha = 0.18f), spotColor = Soft.Shadow.copy(alpha = 0.14f))
            .clip(Soft.Card24)
            .background(Brush.verticalGradient(listOf(Color.White, Color(0xFFFBFCF9))))
            .border(1.dp, Soft.Rim, Soft.Card24)
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(padding),
        content = content,
    )
}

/** The soft pastel-lime highlight Bento card (the one place lime fills a big area). */
@Composable
fun LimeHighlightCard(
    modifier: Modifier = Modifier,
    padding: PaddingValues = PaddingValues(18.dp),
    content: @Composable BoxScope.() -> Unit,
) {
    if (LocalFinLook.current) return FinLookLimeCard(modifier, padding, content)
    if (LocalStaffLook.current) return StaffLookLimeCard(modifier, padding, content)
    Box(
        modifier
            .shadow(14.dp, Soft.Card24, ambientColor = Ims.Lime, spotColor = Ims.Lime.copy(alpha = 0.6f))
            .clip(Soft.Card24)
            .background(Brush.linearGradient(Soft.Highlight, start = Offset.Zero, end = Offset.Infinite))
            .drawBehind {
                // a soft white glow in the top-left corner, like frosted glass catching light
                drawCircle(
                    Brush.radialGradient(listOf(Color.White.copy(alpha = 0.65f), Color.Transparent), center = Offset(0f, 0f), radius = size.width * 0.6f),
                    radius = size.width * 0.6f, center = Offset(0f, 0f),
                )
            }
            .border(1.dp, Color.White.copy(alpha = 0.7f), Soft.Card24)
            .padding(padding),
        content = content,
    )
}

/** Crisp white pill button that sits inside a highlight card (or anywhere a soft action is needed). */
@Composable
fun WhitePillButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, icon: ImageVector? = CeoIcons.ArrowForward, enabled: Boolean = true) {
    if (LocalFinLook.current) return FinLookWhitePill(text, onClick, modifier, icon, enabled)
    if (LocalStaffLook.current) return StaffLookWhitePill(text, onClick, modifier, icon, enabled)
    Row(
        modifier
            .heightIn(min = 44.dp)
            .shadow(6.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.25f), spotColor = Soft.Shadow.copy(alpha = 0.2f))
            .clip(CircleShape)
            .background(Color.White)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = 18.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        Text(text, color = if (enabled) Ims.Ink else Ims.TextMuted, fontWeight = FontWeight.Bold, fontSize = 15.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (icon != null) {
            Spacer(Modifier.width(6.dp))
            Icon(icon, contentDescription = null, tint = if (enabled) Ims.Ink else Ims.TextMuted, modifier = Modifier.size(18.dp))
        }
    }
}

/** Soft tinted pill action (Approve, Stage, Payment …): pastel fill, deep text. */
@Composable
fun TintPillButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, tone: Pastel = Pastel.Lime, strong: Boolean = false, enabled: Boolean = true) {
    if (LocalFinLook.current) return FinLookTintPill(text, onClick, modifier, tone, strong, enabled)
    if (LocalStaffLook.current) return StaffLookTintPill(text, onClick, modifier, tone, strong, enabled)
    val bg = if (strong) Ims.Lime else tone.bg
    val fg = if (strong) Ims.Ink else tone.fg
    Box(
        modifier
            .heightIn(min = 40.dp)
            .clip(CircleShape)
            .background(if (enabled) bg else Pastel.Neutral.bg)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = 16.dp, vertical = 9.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, color = if (enabled) fg else Ims.TextMuted, fontWeight = FontWeight.Bold, fontSize = 14.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

/** Whisper-pastel circular icon badge. */
@Composable
fun PastelBadge(icon: ImageVector, tone: Pastel, size: Dp = 44.dp) {
    if (LocalFinLook.current) return FinLookBadge(icon, tone, size)
    if (LocalStaffLook.current) return StaffLookBadge(icon, tone, size)
    Box(
        Modifier
            .size(size)
            .clip(CircleShape)
            .background(tone.bg)
            .border(1.dp, Color.White, CircleShape),
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon.ceoSized(size * 0.5f), contentDescription = null, tint = tone.fg, modifier = Modifier.size(size * 0.5f))
    }
}

/**
 * A small Bento metric tile: badge, big clean number, soft label. [inline] puts the badge
 * beside the number (2-column tiles); otherwise it is stacked and centred (3-column tiles).
 */
@Composable
fun MetricTile(
    value: String,
    label: String,
    icon: ImageVector,
    tone: Pastel,
    modifier: Modifier = Modifier,
    inline: Boolean = true,
    onClick: (() -> Unit)? = null,
) {
    // Bangla digits in Bangla mode on every tile, whatever the caller passed ("5" -> "৫").
    @Suppress("NAME_SHADOWING") val value = com.zamzamint.ims.data.Money.digits(value)
    if (LocalFinLook.current) return FinLookMetric(value, label, icon, tone, modifier, inline, onClick)
    if (LocalStaffLook.current) return StaffLookMetric(value, label, icon, tone, modifier, inline, onClick)
    BentoCard(modifier, onClick, padding = PaddingValues(horizontal = 12.dp, vertical = 14.dp)) {
        if (inline) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PastelBadge(icon, tone, 42.dp)
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    FigureText(value) { v -> Text(v, fontSize = if (v.length > 5) 17.sp else 22.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis) }
                    Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
        } else {
            Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                PastelBadge(icon, tone, 40.dp)
                Spacer(Modifier.height(8.dp))
                FigureText(value) { v -> Text(v, fontSize = if (v.length > 5) 15.sp else 19.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, textAlign = TextAlign.Center) }
                Text(label, fontSize = 12.5.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis, textAlign = TextAlign.Center)
            }
        }
    }
}

/**
 * A key figure that eases to its new value when it changes — a refreshed page, a new period — and
 * never on the page's first show (number transition, Motion tokens 2026-12-30). The old figure drifts
 * up and fades while the new one rises into place; the space it takes switches at once (no layout motion).
 */
@Composable
fun FigureText(value: String, modifier: Modifier = Modifier, content: @Composable (String) -> Unit) {
    androidx.compose.animation.AnimatedContent(
        targetState = value,
        modifier = modifier,
        transitionSpec = {
            (androidx.compose.animation.fadeIn(Motion.enter(Motion.Menu)) + androidx.compose.animation.slideInVertically(Motion.enter(Motion.Menu)) { it / 3 })
                .togetherWith(androidx.compose.animation.fadeOut(Motion.exit(Motion.Quick)) + androidx.compose.animation.slideOutVertically(Motion.exit(Motion.Quick)) { -it / 3 })
                .using(androidx.compose.animation.SizeTransform(clip = false) { _, _ -> androidx.compose.animation.core.snap() })
        },
        label = "figure",
    ) { v -> content(v) }
}

/** Frosted pill chip (filters, tabs); the selected one is filled soft lime. */
@Composable
fun GlassChip(text: String, selected: Boolean, onClick: () -> Unit, modifier: Modifier = Modifier) {
    if (LocalFinLook.current) return FinLookChip(text, selected, onClick, modifier)
    if (LocalStaffLook.current) return StaffLookChip(text, selected, onClick, modifier)
    Box(
        modifier
            .heightIn(min = 42.dp)
            .shadow(if (selected) 8.dp else 3.dp, CircleShape, ambientColor = if (selected) Ims.Lime else Soft.Shadow.copy(alpha = 0.2f), spotColor = if (selected) Ims.Lime else Soft.Shadow.copy(alpha = 0.15f))
            .clip(CircleShape)
            .background(if (selected) Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime)) else Brush.verticalGradient(listOf(Color.White.copy(alpha = 0.92f), Color.White.copy(alpha = 0.72f))))
            .border(1.dp, Color.White, CircleShape)
            .pressable(onClick)
            .padding(horizontal = 20.dp, vertical = 10.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, color = Ims.Ink, fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold, fontSize = 15.sp, maxLines = 1)
    }
}

/** A list row: pastel badge, title + soft subtitle, optional trailing (pill / count), chevron when tappable. */
@Composable
fun SoftListRow(
    icon: ImageVector,
    tone: Pastel,
    title: String,
    modifier: Modifier = Modifier,
    subtitle: String? = null,
    onClick: (() -> Unit)? = null,
    trailing: (@Composable () -> Unit)? = null,
    subtitleLines: Int = 2,
) {
    if (LocalFinLook.current) return FinLookListRow(icon, tone, title, modifier, subtitle, onClick, trailing, subtitleLines)
    if (LocalStaffLook.current) return StaffLookListRow(icon, tone, title, modifier, subtitle, onClick, trailing, subtitleLines)
    BentoCard(modifier.fillMaxWidth(), onClick, padding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(icon, tone, 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
                if (!subtitle.isNullOrBlank()) Text(subtitle, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = subtitleLines, overflow = TextOverflow.Ellipsis)
            }
            if (trailing != null) {
                Spacer(Modifier.width(8.dp))
                trailing()
            }
            if (onClick != null) {
                Spacer(Modifier.width(4.dp))
                Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted)
            }
        }
    }
}

/** Soft count bubble for a list row (lime when there is work, grey when nothing waits). */
@Composable
fun CountBubble(count: Int, danger: Boolean = false) {
    if (LocalFinLook.current) return FinLookCount(count, danger)
    if (LocalStaffLook.current) return StaffLookCount(count, danger)
    val tone = when {
        count == 0 -> Pastel.Neutral
        danger -> Pastel.Rose
        else -> Pastel.Lime
    }
    Box(
        Modifier.heightIn(min = 30.dp).clip(CircleShape).background(if (count > 0 && !danger) Ims.Lime.copy(alpha = 0.55f) else tone.bg).padding(horizontal = 11.dp, vertical = 4.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(if (count > 99) "99+" else count.toString(), color = if (count > 0 && !danger) Ims.Ink else tone.fg, fontWeight = FontWeight.ExtraBold, fontSize = 15.sp)
    }
}

/** Small section heading with breathing room. */
@Composable
fun SoftSection(text: String, modifier: Modifier = Modifier) {
    if (LocalFinLook.current) return FinLookSection(text, modifier)
    if (LocalStaffLook.current) return StaffLookSection(text, modifier)
    Text(text, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = modifier.padding(top = 10.dp, bottom = 2.dp, start = 4.dp))
}

/** Empty state that still looks complete: a soft Bento card with the page's illustration. */
@Composable
fun EmptyBento(text: String, art: String? = "ill_empty_box", icon: ImageVector? = null, compact: Boolean = false) {
    if (LocalFinLook.current) return FinLookEmpty(text)
    if (LocalStaffLook.current) return StaffLookEmpty(text)
    // compact: a smaller card for an empty part of a page that has more parts (one page, two empty lists).
    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(vertical = if (compact) 18.dp else 28.dp, horizontal = 20.dp)) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
            val id = illustrationId(art)
            if (id != null) {
                Box(contentAlignment = Alignment.Center) {
                    Box(Modifier.size(if (compact) 88.dp else 130.dp).drawBehind { drawCircle(Brush.radialGradient(listOf(Ims.Lime.copy(alpha = 0.30f), Color.Transparent))) })
                    Image(painterResource(id), contentDescription = null, modifier = Modifier.size(if (compact) 72.dp else 112.dp))
                }
            } else if (icon != null) {
                PastelBadge(icon, Pastel.Lime, 64.dp)
            }
            Spacer(Modifier.height(10.dp))
            Text(text, style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted, textAlign = TextAlign.Center)
        }
    }
}

/** Avatar: soft lime orb with the person's initial (or an icon). */
@Composable
fun LimeAvatar(name: String, size: Dp = 72.dp, icon: ImageVector? = null, photo: androidx.compose.ui.graphics.ImageBitmap? = null) {
    if (LocalFinLook.current && photo == null) return FinLookAvatar(name, size, icon)
    if (LocalStaffLook.current && photo == null) return StaffLookAvatar(name, size, icon)
    Box(
        Modifier
            .size(size)
            .shadow(14.dp, CircleShape, ambientColor = Ims.Lime, spotColor = Ims.Lime)
            .clip(CircleShape)
            .background(Brush.radialGradient(listOf(Ims.LimeBright, Ims.Lime, Color(0xFF9ED62A)), center = Offset(size.value * 0.9f, size.value * 0.7f)))
            .border(2.dp, Color.White, CircleShape),
        contentAlignment = Alignment.Center,
    ) {
        val initial = name.trim().firstOrNull()?.uppercaseChar()
        if (photo != null) {
            androidx.compose.foundation.Image(photo, contentDescription = name, contentScale = androidx.compose.ui.layout.ContentScale.Crop, modifier = Modifier.size(size).clip(CircleShape))
        } else if (icon != null || initial == null) {
            Icon(icon ?: CeoIcons.Face, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(size * 0.5f))
        } else {
            Text(initial.toString(), fontSize = (size.value * 0.42f).sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
        }
    }
}

/** One tab of the floating bar. */
data class GlassTab(val route: String, val label: String, val icon: ImageVector, val badge: Int = 0)

/**
 * Floating frosted liquid-glass capsule bottom bar. Every tab has the same width; only the
 * active tab gets the soft dark pill (lime icon over its name), as in
 * final-inner-pages-soft-bento.webp. The others are quiet icons with a small name.
 */
@Composable
fun GlassBottomBar(tabs: List<GlassTab>, current: String?, onSelect: (String) -> Unit, modifier: Modifier = Modifier) {
    if (tabs.isEmpty()) return
    Box(modifier.fillMaxWidth().navigationBarsPadding().padding(start = 12.dp, end = 12.dp, bottom = 8.dp)) {
        androidx.compose.foundation.layout.BoxWithConstraints(
            Modifier
                .fillMaxWidth()
                .shadow(24.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.35f), spotColor = Soft.Shadow.copy(alpha = 0.30f))
                .clip(CircleShape)
                // frosted glass: nearly opaque so text scrolling under it never shows through
                .background(Brush.verticalGradient(listOf(Color.White, Color(0xFFF4F7EE))))
                .border(1.dp, Color.White, CircleShape)
                .padding(horizontal = 6.dp, vertical = 5.dp),
        ) {
            // One shared dark pill glides from the old tab to the new one (tab pill glide, Motion tokens
            // 2026-12-30). Every tab has the same width, so its place is the tab's index times that width.
            val index = tabs.indexOfFirst { it.route == current }
            val slot = maxWidth / tabs.size
            val glide by androidx.compose.animation.core.animateFloatAsState(index.coerceAtLeast(0).toFloat(), Motion.move(Motion.Tab), label = "glassPill")
            if (index >= 0) {
                Box(
                    Modifier
                        .offset { androidx.compose.ui.unit.IntOffset((slot * glide).roundToPx(), 0) }
                        .width(slot)
                        .height(60.dp)
                        .shadow(10.dp, CircleShape, ambientColor = Soft.Shadow, spotColor = Soft.Shadow)
                        .clip(CircleShape)
                        .background(Brush.verticalGradient(listOf(Color(0xFF363A31), Soft.ActivePill))),
                )
            }
            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                tabs.forEach { tab ->
                    val active = tab.route == current
                    // The icon and name turn lime as the pill arrives, and back as it leaves.
                    val iconTint by androidx.compose.animation.animateColorAsState(if (active) Ims.Lime else Ims.Ink.copy(alpha = 0.78f), Motion.move(Motion.Tab), label = "glassIcon")
                    val labelTint by androidx.compose.animation.animateColorAsState(if (active) Ims.Lime else Ims.TextMuted, Motion.move(Motion.Tab), label = "glassLabel")
                    Column(
                        Modifier
                            .weight(1f)
                            .height(60.dp)
                            .clip(CircleShape)
                            .then(if (active) Modifier else Modifier.pressable { onSelect(tab.route) }),
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.Center,
                    ) {
                        Box(Modifier.size(width = 36.dp, height = 26.dp)) {
                            Icon(
                                tab.icon, contentDescription = if (active) null else tab.label,
                                tint = iconTint,
                                modifier = Modifier.size(24.dp).align(Alignment.Center),
                            )
                            if (tab.badge > 0 && !active) {
                                Box(
                                    Modifier.align(Alignment.TopEnd).size(18.dp)
                                        .clip(CircleShape).background(Ims.Lime).border(1.5.dp, Color.White, CircleShape),
                                    contentAlignment = Alignment.Center,
                                ) {
                                    Text(com.zamzamint.ims.data.Money.digits(if (tab.badge > 9) "9+" else tab.badge.toString()), fontSize = 9.sp, lineHeight = 9.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                                }
                            }
                        }
                        Spacer(Modifier.height(2.dp))
                        Text(
                            tab.label,
                            color = labelTint,
                            fontSize = 11.sp, lineHeight = 13.sp,
                            fontWeight = if (active) FontWeight.Bold else FontWeight.SemiBold,
                            maxLines = 1, overflow = TextOverflow.Ellipsis,
                            modifier = Modifier.padding(horizontal = 4.dp),
                        )
                    }
                }
            }
        }
    }
}

/** Height the floating bar covers above the system navigation bar (bar 64 + margins). */
val GlassBarHeight = 86.dp

// ---------------------------------------------------------------- ERP / list pages (step 2)

/** A soft Bento surface without padding, for cards that lay out their own inner padding. */
@Composable
fun SoftSurface(modifier: Modifier = Modifier, content: @Composable () -> Unit) {
    if (LocalFinLook.current) return FinLookSurface(modifier, content)
    if (LocalStaffLook.current) return StaffLookSurface(modifier, content)
    Box(
        modifier
            .shadow(10.dp, Soft.Card24, ambientColor = Soft.Shadow.copy(alpha = 0.18f), spotColor = Soft.Shadow.copy(alpha = 0.14f))
            .clip(Soft.Card24)
            .background(Brush.verticalGradient(listOf(Color.White, Color(0xFFFBFCF9))))
            .border(1.dp, Soft.Rim, Soft.Card24),
    ) { content() }
}

/** Soft Bento panel with inner padding (BoxScope), replacing the old 3D SoftCard on inner pages. */
@Composable
fun SoftPanel(modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    if (LocalFinLook.current) return FinLookPanel(modifier, content)
    if (LocalStaffLook.current) return StaffLookPanel(modifier, content)
    Box(
        modifier
            .shadow(10.dp, Soft.Card24, ambientColor = Soft.Shadow.copy(alpha = 0.18f), spotColor = Soft.Shadow.copy(alpha = 0.14f))
            .clip(Soft.Card24)
            .background(Brush.verticalGradient(listOf(Color.White, Color(0xFFFBFCF9))))
            .border(1.dp, Soft.Rim, Soft.Card24)
            .padding(18.dp),
        content = content,
    )
}

/** Compact frosted chip for filter rows and tab switches on list pages. */
@Composable
fun SoftChip(text: String, selected: Boolean, onClick: () -> Unit, modifier: Modifier = Modifier) {
    if (LocalFinLook.current) return FinLookChip(text, selected, onClick, modifier)
    if (LocalStaffLook.current) return StaffLookChip(text, selected, onClick, modifier)
    Box(
        modifier
            .heightIn(min = 38.dp)
            .shadow(if (selected) 6.dp else 2.dp, CircleShape, ambientColor = if (selected) Ims.Lime else Soft.Shadow.copy(alpha = 0.2f), spotColor = if (selected) Ims.Lime else Soft.Shadow.copy(alpha = 0.12f))
            .clip(CircleShape)
            .background(if (selected) Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime)) else Brush.verticalGradient(listOf(Color.White.copy(alpha = 0.95f), Color.White.copy(alpha = 0.78f))))
            .border(1.dp, Color.White, CircleShape)
            .pressable(onClick)
            .padding(horizontal = 15.dp, vertical = 8.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, color = Ims.Ink, fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold, fontSize = 14.sp, maxLines = 1)
    }
}

/** Frosted pill search field with a soft search icon (like "Search orders…" in the reference). */
@Composable
fun SoftSearchField(value: String, onValueChange: (String) -> Unit, hint: String, modifier: Modifier = Modifier) {
    if (LocalFinLook.current) return FinLookSearch(value, onValueChange, hint, modifier)
    if (LocalStaffLook.current) return StaffLookSearch(value, onValueChange, hint, modifier)
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        placeholder = { Text(hint, color = Ims.TextMuted) },
        leadingIcon = { Icon(CeoIcons.Search, contentDescription = null, tint = Ims.Ink.copy(alpha = 0.7f)) },
        singleLine = true,
        shape = CircleShape,
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor = Ims.Lime,
            unfocusedBorderColor = Color.White,
            focusedContainerColor = Color.White,
            unfocusedContainerColor = Color.White.copy(alpha = 0.88f),
            cursorColor = Ims.Ink,
        ),
        modifier = modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 6.dp)
            .shadow(4.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.15f), spotColor = Soft.Shadow.copy(alpha = 0.1f)),
    )
}

/** Small lime "+ New …" pill for the top of a list page. */
@Composable
fun NewPill(text: String, onClick: () -> Unit, modifier: Modifier = Modifier) {
    if (LocalFinLook.current) return FinLookNewPill(text, onClick, modifier)
    if (LocalStaffLook.current) return StaffLookNewPill(text, onClick, modifier)
    Row(
        modifier
            .heightIn(min = 38.dp)
            .shadow(8.dp, CircleShape, ambientColor = Ims.Lime, spotColor = Ims.Lime)
            .clip(CircleShape)
            .background(Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime)))
            .pressable(onClick)
            .padding(horizontal = 14.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(CeoIcons.Add, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(18.dp))
        Spacer(Modifier.width(4.dp))
        Text(text.removePrefix("+").trim(), color = Ims.Ink, fontWeight = FontWeight.ExtraBold, fontSize = 14.sp, maxLines = 1)
    }
}

/** The main action on an inner page: a soft lime pill (no heavy black slab). */
@Composable
fun LimeActionButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true, compact: Boolean = false) {
    if (LocalFinLook.current) return FinLookMainAction(text, onClick, modifier, enabled, compact)
    if (LocalStaffLook.current) return StaffLookMainAction(text, onClick, modifier, enabled, compact)
    Row(
        modifier
            .heightIn(min = if (compact) 44.dp else 52.dp)
            .shadow(if (enabled) 10.dp else 0.dp, CircleShape, ambientColor = Ims.Lime, spotColor = Ims.Lime.copy(alpha = 0.7f))
            .clip(CircleShape)
            .background(if (enabled) Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime)) else Brush.verticalGradient(listOf(Pastel.Neutral.bg, Pastel.Neutral.bg)))
            .border(1.dp, Color.White.copy(alpha = 0.7f), CircleShape)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = if (compact) 14.dp else 20.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        Text(text, color = if (enabled) Ims.Ink else Ims.TextMuted, fontWeight = FontWeight.ExtraBold, fontSize = if (compact) 14.sp else 16.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Spacer(Modifier.width(6.dp))
        Icon(CeoIcons.ArrowForward, contentDescription = null, tint = if (enabled) Ims.Ink else Ims.TextMuted, modifier = Modifier.size(18.dp))
    }
}

/** "Nothing here yet" for list pages, as a complete soft Bento card. */
@Composable
fun SoftEmpty(art: String = "ill_empty_box") {
    Box(Modifier.fillMaxWidth().padding(16.dp)) { EmptyBento(stringResource(R.string.empty_list), art) }
}

/** One small number tile of a [BentoSummary]. */
data class BentoStat(val value: String, val label: String, val icon: ImageVector, val tone: Pastel, val onClick: (() -> Unit)? = null)

/**
 * The Bento summary at the top of every list page (DESIGN.md §9): a soft lime highlight card
 * with the page's main number (and an optional white pill action), then 2 or 3 small tiles.
 */
@Composable
fun BentoSummary(
    value: String,
    label: String,
    icon: ImageVector,
    modifier: Modifier = Modifier,
    art: String? = null,
    action: (@Composable () -> Unit)? = null,
    stats: List<BentoStat> = emptyList(),
    statsInside: Boolean = false,
) {
    @Suppress("NAME_SHADOWING") val value = com.zamzamint.ims.data.Money.digits(value)
    @Suppress("NAME_SHADOWING") val stats = stats.map { it.copy(value = com.zamzamint.ims.data.Money.digits(it.value)) }
    if (LocalFinLook.current) return FinLookSummary(value, label, icon, modifier, action, stats)
    if (LocalStaffLook.current) return StaffLookSummary(value, label, icon, modifier, action, stats)
    // Compact form (owner 2026-12-13): the small figures sit inside the lime card, not as tiles under it.
    val compact = statsInside && stats.isNotEmpty()
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        LimeHighlightCard(Modifier.fillMaxWidth(), padding = if (compact) PaddingValues(start = 16.dp, end = 14.dp, top = 12.dp, bottom = 12.dp) else PaddingValues(horizontal = 18.dp, vertical = 16.dp)) {
          Column {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    if (compact) {
                        Row(verticalAlignment = Alignment.Bottom) {
                            FigureText(value) { v -> Text(v, fontSize = if (v.length > 8) 22.sp else 28.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1) }
                            Spacer(Modifier.width(8.dp))
                            Text(label, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = Ims.Ink.copy(alpha = 0.8f), maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.padding(bottom = 4.dp))
                        }
                    } else {
                        FigureText(value) { v -> Text(v, fontSize = if (v.length > 8) 26.sp else 34.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis) }
                        Text(label, fontSize = 16.sp, fontWeight = FontWeight.Bold, color = Ims.Ink.copy(alpha = 0.8f), maxLines = 2, overflow = TextOverflow.Ellipsis)
                    }
                    if (action != null) {
                        Spacer(Modifier.height(if (compact) 8.dp else 12.dp))
                        action()
                    }
                }
                val id = illustrationId(art)
                if (id != null) Image(painterResource(id), contentDescription = null, modifier = Modifier.size(if (compact) 64.dp else 92.dp))
                else PastelBadge(icon, Pastel.Lime, if (compact) 44.dp else 56.dp)
            }
            if (compact) {
                Spacer(Modifier.height(10.dp))
                Row(Modifier.fillMaxWidth().height(androidx.compose.foundation.layout.IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    stats.forEach { s -> InsideStat(s, Modifier.weight(1f).fillMaxHeight()) }
                }
            }
          }
        }
        if (stats.isNotEmpty() && !compact) {
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                stats.forEach { s ->
                    MetricTile(s.value, s.label, s.icon, s.tone, Modifier.weight(1f), inline = stats.size < 3, onClick = s.onClick)
                }
            }
        }
    }
}

/** One small figure inside the lime summary card: a white frosted cell with a tiny icon, the number and its name. */
@Composable
private fun InsideStat(s: BentoStat, modifier: Modifier) {
    Column(
        modifier
            .clip(RoundedCornerShape(16.dp))
            .background(Color.White.copy(alpha = 0.72f))
            .border(1.dp, Color.White, RoundedCornerShape(16.dp))
            .then(if (s.onClick != null) Modifier.pressable(s.onClick) else Modifier)
            .padding(horizontal = 9.dp, vertical = 7.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(22.dp).clip(CircleShape).background(s.tone.bg), contentAlignment = Alignment.Center) {
                Icon(s.icon.ceoSized(13.dp), contentDescription = null, tint = s.tone.fg, modifier = Modifier.size(13.dp))
            }
            Spacer(Modifier.width(6.dp))
            // A word value ("Awaiting docs") gets a smaller size than a number so it fits the box (CEO-033).
            Text(s.value, fontSize = if (' ' in s.value.trim()) 13.sp else 17.sp, lineHeight = if (' ' in s.value.trim()) 15.sp else 20.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
            if (s.onClick != null) {
                Spacer(Modifier.weight(1f))
                Icon(CeoIcons.KeyboardArrowRight.ceoSized(14.dp), contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(14.dp))
            }
        }
        Spacer(Modifier.height(2.dp))
        Text(s.label, fontSize = 11.sp, lineHeight = 13.sp, fontWeight = FontWeight.SemiBold, color = Ims.Ink.copy(alpha = 0.7f), maxLines = 2, overflow = TextOverflow.Ellipsis)
    }
}

/** Small round pastel icon action (call, open …) for list cards. */
@Composable
fun RoundIconAction(icon: ImageVector, description: String?, onClick: () -> Unit, tone: Pastel = Pastel.Mint) {
    if (LocalFinLook.current) return FinLookRoundAction(icon, description, onClick, tone)
    if (LocalStaffLook.current) return StaffLookRoundAction(icon, description, onClick, tone)
    Box(
        Modifier.size(42.dp).clip(CircleShape).background(tone.bg).border(1.dp, Color.White, CircleShape).pressable(onClick),
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon, contentDescription = description, tint = tone.fg, modifier = Modifier.size(20.dp))
    }
}
