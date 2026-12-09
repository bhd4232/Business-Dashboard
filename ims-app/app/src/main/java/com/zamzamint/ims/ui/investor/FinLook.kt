package com.zamzamint.ims.ui.investor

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
import androidx.compose.ui.res.stringResource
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

/*
 * Investor side (owner 2026-12-09): the shared pieces draw the "Clean Minimal Fintech"
 * look while this is on, so every investor page — also the ones built from the shared
 * Soft Bento pieces (feed, KYC, agreements, requests, businesses, support, my details) —
 * has the same look as the investor home. MainActivity turns it on only for an investor
 * session; CEO and Staff never see it. Same idea as LocalStaffLook (ui/staff/StaffLook.kt):
 * each shared piece starts with a one-line guard that hands over to the function here.
 */
val LocalFinLook = compositionLocalOf { false }

/** A whisper fill and a readable icon colour, from the Fin palette only. */
private fun Pastel.fin(): Pair<Color, Color> = when (this) {
    Pastel.Lime, Pastel.Mint -> Fin.GreenSoft to Fin.GreenText
    Pastel.Amber, Pastel.Peach -> Fin.AmberSoft to Fin.Amber
    Pastel.Rose -> Fin.RedSoft to Fin.Red
    Pastel.Sky, Pastel.Lavender, Pastel.Neutral -> Fin.Field to Fin.Ink
}

private val Card28 = RoundedCornerShape(28.dp)

@Composable
private fun Modifier.finCard(onClick: (() -> Unit)?): Modifier =
    this.shadow(10.dp, Card28, ambientColor = Fin.Shadow.copy(alpha = 0.18f), spotColor = Fin.Shadow.copy(alpha = 0.12f))
        .clip(Card28)
        .background(Fin.White)
        .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)

@Composable
fun FinLookBackground(modifier: Modifier, content: @Composable BoxScope.() -> Unit) =
    Box(modifier.fillMaxSize().background(Fin.Background), content = content)

@Composable
fun FinLookFrame(title: String, session: Session, onBack: (() -> Unit)?, action: (@Composable () -> Unit)?, content: @Composable () -> Unit) =
    FinFrame(title, session.sample, onBack, action) { content() }

@Composable
fun FinLookIconButton(icon: ImageVector, description: String?, onClick: () -> Unit, size: Dp) {
    Box(
        Modifier.size(size).shadow(6.dp, CircleShape, ambientColor = Fin.Shadow.copy(alpha = 0.2f), spotColor = Fin.Shadow.copy(alpha = 0.15f))
            .clip(CircleShape).background(Fin.White).pressable(onClick),
        contentAlignment = Alignment.Center,
    ) { Icon(icon, contentDescription = description, tint = Fin.Ink, modifier = Modifier.size(size * 0.48f)) }
}

@Composable
fun FinLookCard(modifier: Modifier, onClick: (() -> Unit)?, padding: PaddingValues, content: @Composable ColumnScope.() -> Unit) =
    Column(modifier.finCard(onClick).padding(padding), content = content)

/** The highlight card: the bright green card of the reference (ink text reads well on it). */
@Composable
fun FinLookLimeCard(modifier: Modifier, padding: PaddingValues, content: @Composable BoxScope.() -> Unit) {
    Box(
        modifier.shadow(12.dp, Card28, ambientColor = Fin.Green, spotColor = Fin.Green.copy(alpha = 0.6f))
            .clip(Card28).background(Fin.Green).padding(padding),
        content = content,
    )
}

@Composable
fun FinLookWhitePill(text: String, onClick: () -> Unit, modifier: Modifier, icon: ImageVector?, enabled: Boolean) {
    // A black pill: reads on the green highlight card and on white alike.
    Row(
        modifier.heightIn(min = 44.dp).clip(CircleShape).background(if (enabled) Fin.Ink else Fin.Field)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier).padding(horizontal = 18.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        Text(text, color = if (enabled) Fin.White else Fin.Muted, fontWeight = FontWeight.Bold, fontSize = 15.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (icon != null) {
            Spacer(Modifier.width(6.dp))
            Icon(icon, contentDescription = null, tint = if (enabled) Fin.Green else Fin.Muted, modifier = Modifier.size(18.dp))
        }
    }
}

@Composable
fun FinLookTintPill(text: String, onClick: () -> Unit, modifier: Modifier, tone: Pastel, strong: Boolean, enabled: Boolean) {
    val (bg, fg) = if (strong) Fin.Green to Fin.Ink else tone.fin()
    Box(
        modifier.heightIn(min = 40.dp).clip(CircleShape).background(if (enabled) bg else Fin.Field)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier).padding(horizontal = 16.dp, vertical = 9.dp),
        contentAlignment = Alignment.Center,
    ) { Text(text, color = if (enabled) fg else Fin.Muted, fontWeight = FontWeight.Bold, fontSize = 14.sp, maxLines = 1, overflow = TextOverflow.Ellipsis) }
}

@Composable
fun FinLookBadge(icon: ImageVector, tone: Pastel, size: Dp) {
    val (bg, fg) = tone.fin()
    IconDisc(icon, size, fill = bg, tint = fg)
}

@Composable
fun FinLookMetric(value: String, label: String, icon: ImageVector, tone: Pastel, modifier: Modifier, inline: Boolean, onClick: (() -> Unit)?) {
    FinLookCard(modifier, onClick, PaddingValues(horizontal = 14.dp, vertical = 14.dp)) {
        if (inline) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                FinLookBadge(icon, tone, 40.dp)
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(value, fontSize = if (value.length > 5) 17.sp else 22.sp, fontWeight = FontWeight.ExtraBold, color = Fin.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(label, fontSize = 13.sp, lineHeight = 16.sp, color = Fin.Muted, maxLines = 2, overflow = TextOverflow.Ellipsis)
                }
            }
        } else {
            FinLookBadge(icon, tone, 36.dp)
            Spacer(Modifier.size(10.dp))
            Text(value, fontSize = if (value.length > 5) 16.sp else 20.sp, fontWeight = FontWeight.ExtraBold, color = Fin.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(label, fontSize = 12.5.sp, lineHeight = 15.5.sp, color = Fin.Muted, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
    }
}

@Composable
fun FinLookChip(text: String, selected: Boolean, onClick: () -> Unit, modifier: Modifier) {
    Box(
        modifier.heightIn(min = 40.dp).clip(CircleShape).background(if (selected) Fin.Ink else Fin.White)
            .then(if (selected) Modifier else Modifier.border(1.dp, Fin.Line, CircleShape))
            .pressable(onClick).padding(horizontal = 18.dp, vertical = 9.dp),
        contentAlignment = Alignment.Center,
    ) { Text(text, color = if (selected) Fin.White else Fin.Ink, fontWeight = FontWeight.SemiBold, fontSize = 14.sp, maxLines = 1) }
}

@Composable
fun FinLookListRow(
    icon: ImageVector, tone: Pastel, title: String, modifier: Modifier, subtitle: String?,
    onClick: (() -> Unit)?, trailing: (@Composable () -> Unit)?, subtitleLines: Int,
) {
    FinLookCard(modifier.fillMaxWidth(), onClick, PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            FinLookBadge(icon, tone, 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, color = Fin.Ink, fontSize = 16.sp, fontWeight = FontWeight.SemiBold, maxLines = 2, overflow = TextOverflow.Ellipsis)
                if (!subtitle.isNullOrBlank()) Text(subtitle, color = Fin.Muted, fontSize = 13.sp, maxLines = subtitleLines, overflow = TextOverflow.Ellipsis)
            }
            if (trailing != null) {
                Spacer(Modifier.width(8.dp))
                trailing()
            }
            if (onClick != null) {
                Spacer(Modifier.width(4.dp))
                Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Fin.Muted)
            }
        }
    }
}

@Composable
fun FinLookCount(count: Int, danger: Boolean) {
    val (bg, fg) = when {
        count == 0 -> Fin.Field to Fin.Muted
        danger -> Fin.RedSoft to Fin.Red
        else -> Fin.Green to Fin.Ink
    }
    Box(Modifier.heightIn(min = 28.dp).clip(CircleShape).background(bg).padding(horizontal = 11.dp, vertical = 4.dp), contentAlignment = Alignment.Center) {
        Text(if (count > 99) "99+" else count.toString(), color = fg, fontWeight = FontWeight.ExtraBold, fontSize = 14.sp)
    }
}

@Composable
fun FinLookSection(text: String, modifier: Modifier) =
    Text(text, style = MaterialTheme.typography.titleLarge, color = Fin.Ink, modifier = modifier.padding(top = 10.dp, bottom = 2.dp, start = 4.dp))

@Composable
fun FinLookEmpty(text: String) {
    FinLookCard(Modifier.fillMaxWidth(), null, PaddingValues(vertical = 28.dp, horizontal = 20.dp)) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
            IconDisc(Icons.Rounded.Search, 56.dp, fill = Fin.Field)
            Spacer(Modifier.size(10.dp))
            Text(text, color = Fin.Muted, fontSize = 15.sp, textAlign = TextAlign.Center)
        }
    }
}

@Composable
fun FinLookAvatar(name: String, size: Dp, icon: ImageVector?) {
    if (icon != null) IconDisc(icon, size, fill = Fin.Green) else Initials(name, size = size)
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
        placeholder = { Text(hint, color = Fin.Muted) },
        leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null, tint = Fin.Ink) },
        singleLine = true,
        shape = CircleShape,
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor = Fin.Green, unfocusedBorderColor = Fin.Line,
            focusedContainerColor = Fin.White, unfocusedContainerColor = Fin.White, cursorColor = Fin.Ink,
        ),
        modifier = modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp),
    )
}

@Composable
fun FinLookNewPill(text: String, onClick: () -> Unit, modifier: Modifier) {
    Row(
        modifier.heightIn(min = 40.dp).clip(CircleShape).background(Fin.Ink).pressable(onClick).padding(horizontal = 14.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(Icons.Rounded.Add, contentDescription = null, tint = Fin.Green, modifier = Modifier.size(18.dp))
        Spacer(Modifier.width(4.dp))
        Text(text.removePrefix("+").trim(), color = Fin.White, fontWeight = FontWeight.Bold, fontSize = 14.sp, maxLines = 1)
    }
}

@Composable
fun FinLookMainAction(text: String, onClick: () -> Unit, modifier: Modifier, enabled: Boolean, compact: Boolean) {
    Row(
        modifier.heightIn(min = if (compact) 44.dp else 56.dp).clip(CircleShape).background(if (enabled) Fin.Green else Fin.Field)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier).padding(horizontal = if (compact) 14.dp else 22.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        Text(text, color = if (enabled) Fin.Ink else Fin.Muted, fontWeight = FontWeight.Bold, fontSize = if (compact) 14.sp else 16.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Spacer(Modifier.width(6.dp))
        Icon(Icons.AutoMirrored.Rounded.ArrowForward, contentDescription = null, tint = if (enabled) Fin.Ink else Fin.Muted, modifier = Modifier.size(18.dp))
    }
}

/** A list page's summary: the main number big on a white card (like Home's hero), then small figure cards. */
@Composable
fun FinLookSummary(value: String, label: String, icon: ImageVector, modifier: Modifier, action: (@Composable () -> Unit)?, stats: List<BentoStat>) {
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        FinCard(Modifier.fillMaxWidth()) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(label, color = Fin.Muted, fontSize = 14.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    Text(value, color = Fin.Ink, fontSize = if (value.length > 8) 28.sp else 36.sp, fontWeight = FontWeight.ExtraBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    if (action != null) {
                        Spacer(Modifier.size(12.dp))
                        action()
                    }
                }
                IconDisc(icon, 52.dp, fill = Fin.Green)
            }
        }
        if (stats.isNotEmpty()) {
            Row(Modifier.height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                stats.forEach { s -> FinLookMetric(s.value, s.label, s.icon, s.tone, Modifier.weight(1f).fillMaxHeight(), stats.size < 3, s.onClick) }
            }
        }
    }
}

@Composable
fun FinLookRoundAction(icon: ImageVector, description: String?, onClick: () -> Unit, tone: Pastel) {
    val (bg, fg) = tone.fin()
    Box(Modifier.size(42.dp).clip(CircleShape).background(bg).pressable(onClick), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = description, tint = fg, modifier = Modifier.size(20.dp))
    }
}

@Composable
fun FinLookStatusPill(text: String, tone: PillTone, dot: Boolean, big: Boolean, compact: Boolean) {
    val (bg, fg) = when (tone) {
        PillTone.Lime -> Fin.Green to Fin.Ink
        PillTone.Amber -> Fin.AmberSoft to Fin.Ink
        PillTone.Red -> Fin.RedSoft to Fin.Red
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
        Text(text, color = fg, fontWeight = FontWeight.Bold, fontSize = if (big) 16.sp else if (compact) 11.sp else 12.sp, maxLines = 1)
    }
}

@Composable
fun FinLookPuck(icon: ImageVector, size: Dp) = IconDisc(icon, size * 0.7f, fill = Fin.GreenSoft)

@Composable
fun FinLookSampleBadge(@Suppress("UNUSED_PARAMETER") text: String) = SampleTag()

@Composable
fun FinLookInkButton(text: String, onClick: () -> Unit, modifier: Modifier, enabled: Boolean) =
    FinButton(text, onClick, modifier, dark = true, enabled = enabled)

@Composable
fun FinLookHeader(title: String, subtitle: String) {
    Column(Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 10.dp)) {
        Text(title, style = MaterialTheme.typography.headlineSmall, color = Fin.Ink, fontWeight = FontWeight.Bold)
        if (subtitle.isNotBlank()) Text(subtitle, color = Fin.Muted, fontSize = 14.sp)
    }
}
