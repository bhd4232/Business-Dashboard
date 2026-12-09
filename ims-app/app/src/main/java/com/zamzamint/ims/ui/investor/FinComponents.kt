package com.zamzamint.ims.ui.investor

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.ErrorOutline
import androidx.compose.material.icons.rounded.Visibility
import androidx.compose.material.icons.rounded.VisibilityOff
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Fin

/*
 * Building blocks of the investor side's fintech look (FinTheme.kt). Office screens
 * never use these; they keep ui/components/Components.kt.
 */

/** Near-white page with one soft green glow in the top-right corner. */
@Composable
fun FinBackground(content: @Composable BoxScope.() -> Unit) {
    Box(
        Modifier
            .fillMaxSize()
            .background(Fin.Background)
            .drawBehind {
                drawCircle(
                    Brush.radialGradient(listOf(Fin.Green.copy(alpha = 0.16f), Color.Transparent), center = Offset(size.width, 0f), radius = size.width * 0.85f),
                    radius = size.width * 0.85f, center = Offset(size.width, 0f),
                )
            },
        content = content,
    )
}

/** A white round button holding one icon: back, search, menu, bell. */
@Composable
fun CircleIconButton(icon: ImageVector, label: String, onClick: () -> Unit, badge: Int = 0, dark: Boolean = false) {
    Box {
        Box(
            Modifier
                .size(48.dp)
                .shadow(6.dp, CircleShape, ambientColor = Fin.Shadow.copy(alpha = 0.25f), spotColor = Fin.Shadow.copy(alpha = 0.18f))
                .clip(CircleShape)
                .background(if (dark) Fin.InkSoft else Fin.White)
                .pressable(onClick)
                .semantics { contentDescription = label },
            contentAlignment = Alignment.Center,
        ) {
            Icon(icon, contentDescription = null, tint = if (dark) Fin.White else Fin.Ink, modifier = Modifier.size(22.dp))
        }
        if (badge > 0) CountBadge(badge, Modifier.align(Alignment.TopEnd).offset(x = 4.dp, y = (-4).dp))
    }
}

/** Small green count (unread notifications), ink number on green. */
@Composable
fun CountBadge(count: Int, modifier: Modifier = Modifier) {
    Box(
        modifier.widthIn(min = 20.dp).height(20.dp).clip(CircleShape).background(Fin.Green).padding(horizontal = 5.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(if (count > 99) "99+" else count.toString(), color = Fin.Ink, fontSize = 11.sp, fontWeight = FontWeight.Bold, maxLines = 1)
    }
}

/**
 * Page frame: round back button (none on a bottom-bar tab), centred title, an optional
 * round action on the right, then the body.
 */
@Composable
fun FinFrame(
    title: String,
    sample: Boolean,
    onBack: (() -> Unit)?,
    action: (@Composable () -> Unit)? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    FinBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            if (action == null) {
                Box(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp).height(52.dp)) {
                    if (onBack != null) {
                        Box(Modifier.align(Alignment.CenterStart)) {
                            CircleIconButton(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.back), onBack)
                        }
                    }
                    Text(
                        title,
                        style = MaterialTheme.typography.titleLarge,
                        color = Fin.Ink,
                        textAlign = TextAlign.Center,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.align(Alignment.Center).padding(horizontal = 60.dp),
                    )
                }
            } else {
                // With a page action (e.g. "+ New request") the title sits beside the back button so the two never overlap.
                Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp).height(52.dp), verticalAlignment = Alignment.CenterVertically) {
                    if (onBack != null) {
                        CircleIconButton(Icons.AutoMirrored.Rounded.ArrowBack, stringResource(R.string.back), onBack)
                        Spacer(Modifier.width(12.dp))
                    }
                    Text(title, style = MaterialTheme.typography.titleLarge, color = Fin.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                    Spacer(Modifier.width(8.dp))
                    action()
                }
            }
            if (sample) Box(Modifier.align(Alignment.CenterHorizontally).padding(bottom = 4.dp)) { SampleTag() }
            content()
        }
    }
}

@Composable
fun SampleTag() {
    Box(Modifier.clip(CircleShape).background(Fin.AmberSoft).padding(horizontal = 10.dp, vertical = 3.dp)) {
        Text(stringResource(R.string.sample_badge), fontSize = 11.sp, fontWeight = FontWeight.Bold, color = Fin.Ink)
    }
}

/** White card with large round corners and an almost invisible shadow. */
@Composable
fun FinCard(modifier: Modifier = Modifier, padding: Dp = 18.dp, dark: Boolean = false, content: @Composable ColumnScope.() -> Unit) {
    val shape = RoundedCornerShape(28.dp)
    Column(
        modifier
            .shadow(10.dp, shape, ambientColor = Fin.Shadow.copy(alpha = 0.18f), spotColor = Fin.Shadow.copy(alpha = 0.12f))
            .clip(shape)
            .background(if (dark) Fin.Ink else Fin.White)
            .padding(padding),
        content = content,
    )
}

/** Big bold money figure, the centre of attention on a screen. */
@Composable
fun HeroAmount(text: String, size: Int = 40, color: Color = Fin.Ink) {
    Text(text, fontSize = size.sp, fontWeight = FontWeight.ExtraBold, letterSpacing = (-1).sp, color = color, maxLines = 1, overflow = TextOverflow.Ellipsis)
}

/** Light pill with a short note under a hero figure ("+৳2,40,000 profit received"). */
@Composable
fun NotePill(text: String, icon: ImageVector? = null) {
    Row(
        Modifier.clip(CircleShape).background(Fin.GreenSoft).padding(horizontal = 14.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (icon != null) {
            Icon(icon, contentDescription = null, tint = Fin.GreenText, modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(6.dp))
        }
        Text(text, color = Fin.GreenText, fontWeight = FontWeight.SemiBold, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

enum class Tone { Green, Amber, Red, Neutral, Dark }

/** Status pill: green / amber / red / grey fill, ink text. */
@Composable
fun FinPill(text: String, tone: Tone = Tone.Green) {
    val (bg, fg) = when (tone) {
        Tone.Green -> Fin.Green to Fin.Ink
        Tone.Amber -> Fin.AmberSoft to Fin.Ink
        Tone.Red -> Fin.RedSoft to Fin.Ink
        Tone.Neutral -> Fin.Field to Fin.Muted
        Tone.Dark -> Fin.Ink to Fin.Green
    }
    Box(Modifier.clip(CircleShape).background(bg).padding(horizontal = 12.dp, vertical = 5.dp)) {
        Text(text, color = fg, fontWeight = FontWeight.Bold, fontSize = 12.sp, maxLines = 1)
    }
}

/** A filter chip: green when picked, outlined white otherwise. */
@Composable
fun FilterChip(text: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        Modifier
            .clip(CircleShape)
            .background(if (selected) Fin.Green else Fin.White)
            .border(1.dp, if (selected) Fin.Green else Fin.Line, CircleShape)
            .pressable(onClick)
            .padding(horizontal = 18.dp, vertical = 10.dp),
    ) {
        Text(text, color = Fin.Ink, fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium, fontSize = 15.sp, maxLines = 1)
    }
}

/** A row of [FilterChip]s that scrolls sideways when the words are long (Bangla). */
@Composable
fun ChipRow(options: List<String>, selected: Int, onSelect: (Int) -> Unit) {
    Row(
        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        options.forEachIndexed { i, o -> FilterChip(o, i == selected) { onSelect(i) } }
    }
}

/** One quick action under the hero: a big rounded button with an icon, the word under it. */
@Composable
fun RowScope.QuickAction(icon: ImageVector, label: String, highlighted: Boolean, onClick: () -> Unit) {
    Column(Modifier.weight(1f).pressable(onClick), horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            Modifier
                .fillMaxWidth()
                .height(54.dp)
                .clip(CircleShape)
                .background(if (highlighted) Fin.Green else Fin.White)
                .border(1.dp, if (highlighted) Fin.Green else Fin.Line, CircleShape),
            contentAlignment = Alignment.Center,
        ) {
            Icon(icon, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(24.dp))
        }
        Spacer(Modifier.height(8.dp))
        // One line: a long word ("Transactions") shrinks a little instead of breaking in the middle.
        Text(label, color = Fin.Ink, fontSize = if (label.length > 10) 11.5.sp else 13.sp, fontWeight = FontWeight.Medium, textAlign = TextAlign.Center, maxLines = 1, softWrap = false, overflow = TextOverflow.Ellipsis)
    }
}

/** "Title ........ View all ›" above a list. */
@Composable
fun SectionHeader(title: String, action: String? = null, onAction: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth().padding(top = 18.dp, bottom = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(title, style = MaterialTheme.typography.titleLarge, color = Fin.Ink, modifier = Modifier.weight(1f))
        if (action != null && onAction != null) {
            Row(Modifier.clip(CircleShape).pressable(onAction).padding(horizontal = 6.dp, vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                Text(action, color = Fin.Ink, fontSize = 15.sp, fontWeight = FontWeight.Medium)
                Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(18.dp))
            }
        }
    }
}

/** "TODAY ——————" date heading inside a list. */
@Composable
fun DateHeading(text: String) {
    Row(Modifier.fillMaxWidth().padding(top = 12.dp, bottom = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(text.uppercase(), color = Fin.Muted, fontSize = 12.sp, fontWeight = FontWeight.SemiBold, letterSpacing = 0.5.sp)
        Spacer(Modifier.width(10.dp))
        Box(Modifier.weight(1f).height(1.dp).background(Fin.Line))
    }
}

/** Round avatar with up to two letters; green for money in, black for money out. */
@Composable
fun Initials(text: String, positive: Boolean = true, size: Dp = 48.dp) {
    // "P-001 — Sample project" → "SP": the name after a project code, words before numbers.
    val words = text.substringAfter(" — ", text).split(' ', '-', '—').filter { it.isNotBlank() && it.first().isLetterOrDigit() }
    val letters = (words.filter { it.first().isLetter() }.ifEmpty { words })
        .take(2).joinToString("") { it.first().uppercase() }.ifBlank { "•" }
    Box(
        Modifier.size(size).clip(CircleShape).background(if (positive) Fin.Green else Fin.Ink),
        contentAlignment = Alignment.Center,
    ) {
        Text(letters, color = if (positive) Fin.Ink else Fin.White, fontWeight = FontWeight.Bold, fontSize = (size.value * 0.32f).sp, maxLines = 1)
    }
}

/** Round icon on a soft fill (lists, cards). */
@Composable
fun IconDisc(icon: ImageVector, size: Dp = 44.dp, fill: Color = Fin.GreenSoft, tint: Color = Fin.Ink) {
    Box(Modifier.size(size).clip(CircleShape).background(fill), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = null, tint = tint, modifier = Modifier.size(size * 0.48f))
    }
}

/**
 * One line of money in a list (the "Transaction History" row): avatar, title and a
 * small line under it on the left; the amount and a small word under it on the right.
 */
@Composable
fun MoneyLine(
    lead: @Composable () -> Unit,
    title: String,
    sub: String?,
    amount: String?,
    amountColor: Color = Fin.Ink,
    note: String? = null,
    noteColor: Color = Fin.Muted,
    onClick: (() -> Unit)? = null,
    trailing: (@Composable () -> Unit)? = null,
) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).let { if (onClick != null) it.pressable(onClick) else it }.padding(vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        lead()
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(title, color = Fin.Ink, fontSize = 17.sp, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
            if (!sub.isNullOrBlank()) Text(sub, color = Fin.Muted, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.width(8.dp))
        if (trailing != null) {
            trailing()
        } else {
            Column(horizontalAlignment = Alignment.End) {
                if (amount != null) Text(amount, color = amountColor, fontSize = 17.sp, fontWeight = FontWeight.Bold, maxLines = 1)
                if (note != null) Text(note, color = noteColor, fontSize = 13.sp, maxLines = 1)
            }
        }
    }
}

/** ⓘ button: the explanation opens in a small dialog instead of sitting on the screen as grey text. */
@Composable
fun InfoTip(text: String) {
    var open by remember { mutableStateOf(false) }
    val label = stringResource(R.string.fin_more_info)
    Box(
        Modifier.size(32.dp).clip(CircleShape).pressable { open = true }.semantics { contentDescription = label },
        contentAlignment = Alignment.Center,
    ) {
        Icon(Icons.Outlined.Info, contentDescription = null, tint = Fin.Muted, modifier = Modifier.size(20.dp))
    }
    if (open) {
        AlertDialog(
            onDismissRequest = { open = false },
            text = { Text(text, style = MaterialTheme.typography.bodyLarge, color = Fin.Ink) },
            confirmButton = { TextButton(onClick = { open = false }) { Text(stringResource(R.string.fin_ok), color = Fin.Ink, fontWeight = FontWeight.Bold) } },
            containerColor = Fin.White,
        )
    }
}

/** Password field in the investor look: soft grey pill, black border when typing, show/hide eye. */
@Composable
fun FinPasswordField(value: String, onChange: (String) -> Unit, label: String) {
    var visible by remember { mutableStateOf(false) }
    OutlinedTextField(
        value = value,
        onValueChange = onChange,
        label = { Text(label) },
        singleLine = true,
        shape = RoundedCornerShape(22.dp),
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
        visualTransformation = if (visible) VisualTransformation.None else PasswordVisualTransformation(),
        trailingIcon = {
            IconButton(onClick = { visible = !visible }) {
                Icon(
                    if (visible) Icons.Rounded.VisibilityOff else Icons.Rounded.Visibility,
                    contentDescription = stringResource(if (visible) R.string.action_hide_password else R.string.action_show_password),
                    tint = Fin.Muted,
                )
            }
        },
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor = Fin.Ink, unfocusedBorderColor = Color.Transparent,
            focusedLabelColor = Fin.Ink, unfocusedLabelColor = Fin.Muted, cursorColor = Fin.Ink,
            focusedContainerColor = Fin.White, unfocusedContainerColor = Fin.Field,
        ),
        modifier = Modifier.fillMaxWidth(),
    )
}

/** A short message in a soft box: red for an error, green for "done". */
@Composable
fun FinMessage(text: String, isError: Boolean) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(if (isError) Fin.RedSoft else Fin.GreenSoft).padding(14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(if (isError) Icons.Rounded.ErrorOutline else Icons.Rounded.CheckCircle, contentDescription = null, tint = if (isError) Fin.Red else Fin.GreenText, modifier = Modifier.size(20.dp))
        Spacer(Modifier.width(10.dp))
        Text(text, color = Fin.Ink, fontSize = 14.sp, lineHeight = 19.sp)
    }
}

/** Main action: a full-width pill. Green with ink text, or black with white text. */
@Composable
fun FinButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, dark: Boolean = false, enabled: Boolean = true, busy: Boolean = false) {
    Box(
        modifier
            .height(56.dp)
            .clip(CircleShape)
            .background(if (!enabled) Fin.Field else if (dark) Fin.Ink else Fin.Green)
            .then(if (enabled && !busy) Modifier.pressable(onClick) else Modifier),
        contentAlignment = Alignment.Center,
    ) {
        if (busy) {
            CircularProgressIndicator(color = if (dark) Fin.Green else Fin.Ink, strokeWidth = 3.dp, modifier = Modifier.size(24.dp))
        } else {
            Text(text, color = if (!enabled) Fin.Muted else if (dark) Fin.White else Fin.Ink, fontSize = 17.sp, fontWeight = FontWeight.SemiBold)
        }
    }
}

/** A ring that fills [part] of [whole] in green (the black "projects" card). */
@Composable
fun ProgressRing(part: Int, whole: Int, modifier: Modifier = Modifier, track: Color = Fin.InkLine, center: @Composable BoxScope.() -> Unit) {
    val sweep = if (whole <= 0) 0f else 360f * (part.coerceIn(0, whole).toFloat() / whole)
    Box(modifier, contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize()) {
            val stroke = size.minDimension * 0.11f
            val inset = stroke / 2f
            val arc = Size(size.minDimension - stroke, size.minDimension - stroke)
            drawArc(track, 0f, 360f, false, topLeft = Offset(inset, inset), size = arc, style = Stroke(stroke))
            if (sweep > 0f) {
                drawArc(Fin.Green.copy(alpha = 0.25f), -90f, sweep, false, topLeft = Offset(inset, inset), size = arc, style = Stroke(stroke * 1.4f, cap = StrokeCap.Round))
                drawArc(Fin.Green, -90f, sweep, false, topLeft = Offset(inset, inset), size = arc, style = Stroke(stroke, cap = StrokeCap.Round))
            }
        }
        center()
    }
}

// ---------------------------------------------------------------- bottom bar

/** One button of the investor bottom bar. */
data class FinTab(val route: String, val label: Int, val icon: ImageVector)

/**
 * The investor bottom bar (owner, 2026-12-09, reference image 2): white, rounded top,
 * two tabs, a big round green button in the middle, two tabs. The picked tab is black
 * with a bold word; the others grey.
 */
@Composable
fun FinBottomBar(left: List<FinTab>, centre: FinTab, right: List<FinTab>, current: String?, badges: Map<String, Int>, onSelect: (String) -> Unit) {
    val shape = RoundedCornerShape(topStart = 30.dp, topEnd = 30.dp)
    Box(
        Modifier
            .fillMaxWidth()
            .shadow(24.dp, shape, ambientColor = Fin.Shadow.copy(alpha = 0.35f), spotColor = Fin.Shadow.copy(alpha = 0.25f))
            .clip(shape)
            .background(Fin.White)
            .navigationBarsPadding(),
    ) {
        Row(Modifier.fillMaxWidth().height(80.dp).padding(horizontal = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            left.forEach { BarItem(it, current == it.route, badges[it.route] ?: 0, onSelect) }
            val centreLabel = stringResource(centre.label)
            Box(Modifier.weight(1f), contentAlignment = Alignment.Center) {
                Box(
                    Modifier
                        .size(64.dp)
                        .shadow(14.dp, CircleShape, ambientColor = Fin.Green, spotColor = Fin.Green)
                        .clip(CircleShape)
                        .background(Brush.linearGradient(listOf(Fin.GreenBright, Fin.Green)))
                        .then(if (current == centre.route) Modifier.border(3.dp, Fin.Ink, CircleShape) else Modifier)
                        .pressable { onSelect(centre.route) }
                        .semantics { contentDescription = centreLabel },
                    contentAlignment = Alignment.Center,
                ) {
                    Icon(centre.icon, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(28.dp))
                }
            }
            right.forEach { BarItem(it, current == it.route, badges[it.route] ?: 0, onSelect) }
        }
    }
}

@Composable
private fun RowScope.BarItem(tab: FinTab, selected: Boolean, badge: Int, onSelect: (String) -> Unit) {
    val label = stringResource(tab.label)
    Column(
        Modifier.weight(1f).clip(RoundedCornerShape(18.dp)).pressable { onSelect(tab.route) }.padding(vertical = 8.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Box {
            Icon(tab.icon, contentDescription = null, tint = if (selected) Fin.Ink else Fin.Muted, modifier = Modifier.size(26.dp))
            if (badge > 0) CountBadge(badge, Modifier.align(Alignment.TopEnd).offset(x = 10.dp, y = (-6).dp))
        }
        Spacer(Modifier.height(4.dp))
        Text(
            label,
            color = if (selected) Fin.Ink else Fin.Muted,
            fontSize = 12.sp,
            fontWeight = if (selected) FontWeight.Bold else FontWeight.Normal,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
    }
}
