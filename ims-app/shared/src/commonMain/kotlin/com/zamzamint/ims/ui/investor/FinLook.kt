package com.zamzamint.ims.ui.investor

import com.zamzamint.ims.platform.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowForward
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.Urbanist

/*
 * Investor side (owner 2026-12-10): the shared pieces draw the investor glass look while
 * this is on, so every investor page — also the ones built from the shared Soft Bento
 * pieces (feed, KYC, agreements, requests, businesses, support, my details) — matches the
 * owner's image (docs/mobile-app/references/investor-glass-reference.png). MainActivity
 * turns it on only for an investor session; CEO and Staff never see it. Same idea as
 * LocalStaffLook (ui/staff/StaffLook.kt): each shared piece starts with a one-line guard.
 */
val LocalFinLook = compositionLocalOf { false }

/** A light fill and a readable icon colour from the investor palette (icons stay ink, as in the image). */
private fun Pastel.fin(): Pair<Color, Color> = when (this) {
    Pastel.Lime, Pastel.Mint -> Fin.GreenSoft to Fin.Income
    Pastel.Amber, Pastel.Peach -> Fin.AmberSoft to Fin.Amber
    Pastel.Rose -> Fin.RedSoft to Fin.Transfer
    Pastel.Sky, Pastel.Lavender, Pastel.Neutral -> Fin.Field to Fin.Ink
}

private val Card26 = RoundedCornerShape(26.dp)

/** A frosted glass card on the sky (white 55 % with a bright rim). */
@Composable
private fun Modifier.finCard(onClick: (() -> Unit)?): Modifier =
    this.shadow(12.dp, Card26, ambientColor = Fin.Shadow.copy(alpha = 0.10f), spotColor = Fin.Shadow.copy(alpha = 0.14f))
        .clip(Card26)
        .background(Fin.GlassStrong)
        .border(1.dp, Fin.GlassRim, Card26)
        .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)

@Composable
fun FinLookBackground(modifier: Modifier, content: @Composable BoxScope.() -> Unit) = SkyBackground(modifier, content)

@Composable
fun FinLookFrame(title: String, session: Session, onBack: (() -> Unit)?, action: (@Composable () -> Unit)?, content: @Composable () -> Unit) =
    FinFrame(title, session.sample, onBack, action) { content() }

@Composable
fun FinLookIconButton(icon: ImageVector, description: String?, onClick: () -> Unit, size: Dp) = RoundGlassButton(icon, description, onClick, size = size)

@Composable
fun FinLookCard(modifier: Modifier, onClick: (() -> Unit)?, padding: PaddingValues, content: @Composable ColumnScope.() -> Unit) =
    Column(modifier.finCard(onClick).padding(padding), content = content)

/** The highlight card becomes the glass card with the petal glow. */
@Composable
fun FinLookLimeCard(modifier: Modifier, padding: PaddingValues, content: @Composable BoxScope.() -> Unit) =
    PetalCard(modifier, padding = 0.dp) { Box(Modifier.padding(padding), content = content) }

@Composable
fun FinLookWhitePill(text: String, onClick: () -> Unit, modifier: Modifier, icon: ImageVector?, enabled: Boolean) {
    Row(
        modifier.heightIn(min = 42.dp).clip(CircleShape).background(if (enabled) Fin.White else Fin.Field)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier).padding(horizontal = 18.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        Text(text, color = if (enabled) Fin.Ink else Fin.Muted, fontFamily = Urbanist, fontWeight = FontWeight.Medium, fontSize = 15.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (icon != null) {
            Spacer(Modifier.width(6.dp))
            Icon(icon, contentDescription = null, tint = if (enabled) Fin.Ink else Fin.Muted, modifier = Modifier.size(16.dp))
        }
    }
}

@Composable
fun FinLookTintPill(text: String, onClick: () -> Unit, modifier: Modifier, tone: Pastel, strong: Boolean, enabled: Boolean) {
    val (bg, fg) = if (strong) Fin.Ink to Fin.White else tone.fin()
    Box(
        modifier.heightIn(min = 40.dp).clip(CircleShape).background(if (enabled) bg else Fin.Field)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier).padding(horizontal = 16.dp, vertical = 9.dp),
        contentAlignment = Alignment.Center,
    ) { Text(text, color = if (enabled) fg else Fin.Muted, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = 14.sp, maxLines = 1, overflow = TextOverflow.Ellipsis) }
}

@Composable
fun FinLookBadge(icon: ImageVector, tone: Pastel, size: Dp) {
    // Outline-icon discs as in the image: light fill, ink icon; red / amber only for those tones.
    val (bg, fg) = when (tone) {
        Pastel.Rose -> Fin.RedSoft to Fin.Transfer
        Pastel.Amber, Pastel.Peach -> Fin.AmberSoft to Fin.Amber
        else -> Fin.White to Fin.Ink
    }
    IconDisc(icon, size, fill = bg, tint = fg)
}

@Composable
fun FinLookMetric(value: String, label: String, icon: ImageVector, tone: Pastel, modifier: Modifier, inline: Boolean, onClick: (() -> Unit)?) {
    FinLookCard(modifier, onClick, PaddingValues(horizontal = 14.dp, vertical = 14.dp)) {
        FinLookBadge(icon, tone, 36.dp)
        Spacer(Modifier.size(10.dp))
        com.zamzamint.ims.ui.components.FigureText(value) { v -> Text(v, fontFamily = Urbanist, fontSize = if (v.length > 6) 17.sp else 22.sp, fontWeight = FontWeight.Medium, color = Fin.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis) }
        Text(label, fontFamily = Urbanist, fontSize = 13.sp, color = Fin.Muted, maxLines = 2, lineHeight = 16.sp)
    }
}

@Composable
fun FinLookChip(text: String, selected: Boolean, onClick: () -> Unit, modifier: Modifier) {
    Box(
        modifier.heightIn(min = 40.dp).clip(CircleShape).background(if (selected) Fin.Ink else Fin.Glass)
            .then(if (selected) Modifier else Modifier.border(1.dp, Fin.GlassRim, CircleShape))
            .pressable(onClick).padding(horizontal = 18.dp, vertical = 9.dp),
        contentAlignment = Alignment.Center,
    ) { Text(text, color = if (selected) Fin.White else Fin.Ink, fontFamily = Urbanist, fontWeight = FontWeight.Medium, fontSize = 14.sp, maxLines = 1) }
}

@Composable
fun FinLookListRow(
    icon: ImageVector, tone: Pastel, title: String, modifier: Modifier, subtitle: String?,
    onClick: (() -> Unit)?, trailing: (@Composable () -> Unit)?, subtitleLines: Int,
) {
    FinLookCard(modifier.fillMaxWidth(), onClick, PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            FinLookBadge(icon, tone, 44.dp)
            Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) {
                Text(title, color = Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = FontWeight.Medium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                if (!subtitle.isNullOrBlank()) Text(subtitle, color = Fin.Muted, fontFamily = Urbanist, fontSize = 13.sp, maxLines = subtitleLines, overflow = TextOverflow.Ellipsis)
            }
            if (trailing != null) {
                Spacer(Modifier.width(8.dp))
                trailing()
            }
            if (onClick != null) {
                Spacer(Modifier.width(4.dp))
                Icon(FinIcons.ChevronRight, contentDescription = null, tint = Fin.Faint)
            }
        }
    }
}

@Composable
fun FinLookCount(count: Int, danger: Boolean) {
    val (bg, fg) = when {
        count == 0 -> Fin.Field to Fin.Muted
        danger -> Fin.RedSoft to Fin.Transfer
        else -> Fin.Ink to Fin.White
    }
    Box(Modifier.heightIn(min = 26.dp).clip(CircleShape).background(bg).padding(horizontal = 10.dp, vertical = 3.dp), contentAlignment = Alignment.Center) {
        Text(if (count > 99) "99+" else count.toString(), color = fg, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
    }
}

@Composable
fun FinLookSection(text: String, modifier: Modifier) =
    Text(text, style = MaterialTheme.typography.titleLarge, color = Fin.Ink, modifier = modifier.padding(top = 12.dp, bottom = 2.dp, start = 4.dp))

@Composable
fun FinLookEmpty(text: String) {
    FinLookCard(Modifier.fillMaxWidth(), null, PaddingValues(vertical = 28.dp, horizontal = 20.dp)) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
            IconDisc(FinIcons.Search, 56.dp, fill = Fin.White)
            Spacer(Modifier.size(10.dp))
            Text(text, color = Fin.Muted, fontFamily = Urbanist, fontSize = 15.sp, textAlign = TextAlign.Center)
        }
    }
}

@Composable
fun FinLookAvatar(name: String, size: Dp, icon: ImageVector?) {
    if (icon != null) IconDisc(icon, size, fill = Fin.White) else Avatar(name, size)
}

@Composable
fun FinLookSurface(modifier: Modifier, content: @Composable () -> Unit) = Box(modifier.finCard(null)) { content() }

@Composable
fun FinLookPanel(modifier: Modifier, content: @Composable BoxScope.() -> Unit) =
    Box(modifier.finCard(null).padding(18.dp), content = content)

@Composable
fun FinLookSearch(value: String, onValueChange: (String) -> Unit, hint: String, modifier: Modifier) {
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        placeholder = { Text(hint, color = Fin.Muted, fontFamily = Urbanist) },
        leadingIcon = { Icon(FinIcons.Search, contentDescription = null, tint = Fin.Ink) },
        singleLine = true,
        shape = CircleShape,
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor = Fin.GlassRim, unfocusedBorderColor = Fin.GlassRim,
            focusedContainerColor = Fin.GlassStrong, unfocusedContainerColor = Fin.Glass, cursorColor = Fin.Ink,
        ),
        modifier = modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp),
    )
}

/** "+ New …" at the top of a list: the small white pill of the image ("Order a card"). */
@Composable
fun FinLookNewPill(text: String, onClick: () -> Unit, modifier: Modifier) {
    Box(modifier) { SmallWhitePill(text.removePrefix("+").trim(), onClick) }
}

/** The page's main action: the black pill. */
@Composable
fun FinLookMainAction(text: String, onClick: () -> Unit, modifier: Modifier, enabled: Boolean, compact: Boolean) {
    if (compact) {
        Box(
            modifier.heightIn(min = 42.dp).clip(CircleShape).background(if (enabled) Fin.Ink else Fin.Faint)
                .then(if (enabled) Modifier.pressable(onClick) else Modifier).padding(horizontal = 16.dp, vertical = 10.dp),
            contentAlignment = Alignment.Center,
        ) { Text(text, color = Fin.White, fontFamily = Urbanist, fontWeight = FontWeight.Medium, fontSize = 14.sp, maxLines = 1, overflow = TextOverflow.Ellipsis) }
    } else {
        BlackPill(text, onClick, modifier, enabled = enabled)
    }
}

/** A list page's summary: the main number on the petal glass card, then small glass figure cards. */
@Composable
fun FinLookSummary(value: String, label: String, icon: ImageVector, modifier: Modifier, action: (@Composable () -> Unit)?, stats: List<BentoStat>) {
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        PetalCard(Modifier.fillMaxWidth()) {
            Column(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Box(Modifier.size(34.dp).clip(CircleShape).background(Fin.White), contentAlignment = Alignment.Center) {
                        Icon(icon, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(18.dp))
                    }
                    Spacer(Modifier.width(10.dp))
                    Text(label, color = Fin.Text, fontFamily = Urbanist, fontSize = 15.sp, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                }
                Spacer(Modifier.size(14.dp))
                com.zamzamint.ims.ui.components.FigureText(value) { v -> AmountText(v, if (v.length > 9) 28.sp else 34.sp) }
                if (action != null) {
                    Spacer(Modifier.size(12.dp))
                    action()
                }
            }
        }
        if (stats.isNotEmpty()) {
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                stats.forEach { s -> FinLookMetric(s.value, s.label, s.icon, s.tone, Modifier.weight(1f), stats.size < 3, s.onClick) }
            }
        }
    }
}

@Composable
fun FinLookRoundAction(icon: ImageVector, description: String?, onClick: () -> Unit, tone: Pastel) {
    Box(Modifier.size(42.dp).clip(CircleShape).background(Fin.White).pressable(onClick), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = description, tint = Fin.Ink, modifier = Modifier.size(20.dp))
    }
}

@Composable
fun FinLookStatusPill(text: String, tone: PillTone, dot: Boolean, big: Boolean, compact: Boolean) {
    val (bg, fg) = when (tone) {
        PillTone.Lime -> Fin.GreenSoft to Fin.Income
        PillTone.Amber -> Fin.AmberSoft to Fin.Amber
        PillTone.Red -> Fin.RedSoft to Fin.Transfer
        PillTone.Neutral -> Fin.Field to Fin.Muted
    }
    Row(
        Modifier.clip(CircleShape).background(bg).padding(
            horizontal = if (big) 18.dp else if (compact) 8.dp else 12.dp,
            vertical = if (big) 7.dp else if (compact) 3.dp else 5.dp,
        ),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (dot) {
            Box(Modifier.size(if (compact) 6.dp else 7.dp).clip(CircleShape).background(fg))
            Spacer(Modifier.width(if (compact) 4.dp else 6.dp))
        }
        Text(text, color = fg, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = if (big) 16.sp else if (compact) 11.sp else 12.sp, maxLines = 1)
    }
}

@Composable
fun FinLookPuck(icon: ImageVector, size: Dp) = IconDisc(icon, size * 0.7f, fill = Fin.White)

@Composable
fun FinLookSampleBadge(@Suppress("UNUSED_PARAMETER") text: String) = SampleTag()

@Composable
fun FinLookInkButton(text: String, onClick: () -> Unit, modifier: Modifier, enabled: Boolean, busy: Boolean = false) =
    BlackPill(text, onClick, modifier, enabled = enabled, busy = busy)

@Composable
fun FinLookHeader(title: String, subtitle: String) {
    Column(Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 10.dp)) {
        Text(title, style = MaterialTheme.typography.headlineMedium, color = Fin.Ink)
        if (subtitle.isNotBlank()) Text(subtitle, color = Fin.Muted, fontFamily = Urbanist, fontSize = 14.sp)
    }
}
