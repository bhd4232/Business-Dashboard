package com.zamzamint.ims.ui.investor

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.ui.graphics.RectangleShape
import androidx.compose.animation.Crossfade
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.slideInVertically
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
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.wrapContentWidth
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowBack
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowRight
import androidx.compose.material.icons.outlined.KeyboardArrowDown
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Visibility
import androidx.compose.material.icons.outlined.VisibilityOff
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import org.jetbrains.compose.resources.painterResource
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.Urbanist

/*
 * The pieces of the investor look (owner, 2026-12-10, DESIGN.md §10): the owner's image
 * docs/mobile-app/references/investor-glass-reference.png drawn in Compose. Sky picture
 * behind everything, frosted-glass cards with a white rim, the petal glow on the main
 * card, outline pills, one black circle / pill for the strong action, white sheets for
 * lists and a plain white bottom bar whose active tab is filled black.
 */

// ---------------------------------------------------------------- page

/** The calm sky with clouds (res/drawable-nodpi/inv_sky.webp, drawn for this app) fading into the page colour. */
@Composable
fun SkyBackground(modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    Box(modifier.fillMaxSize().background(Fin.Page)) {
        Image(
            painterResource(R.drawable.inv_sky), contentDescription = null,
            contentScale = ContentScale.FillWidth, alignment = Alignment.TopCenter,
            modifier = Modifier.fillMaxWidth().align(Alignment.TopCenter),
        )
        content()
    }
}

/** Kept name for older callers: the sky page. */
@Composable
fun FinBackground(content: @Composable BoxScope.() -> Unit) = SkyBackground(content = content)

/**
 * An inner page: round glass back button, the title on the left (as "Cards" in the image)
 * and the page's white pill action on the right.
 */
@Composable
fun FinFrame(
    title: String,
    sample: Boolean,
    onBack: (() -> Unit)?,
    action: (@Composable () -> Unit)? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    SkyBackground {
        com.zamzamint.ims.ui.desktop.DesktopBody(modifier = Modifier.safeDrawingPadding()) {
            Row(
                Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, top = 10.dp, bottom = 8.dp).heightIn(min = 52.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                if (onBack != null) {
                    RoundGlassButton(FinIcons.Back, stringResource(R.string.back), onBack)
                    Spacer(Modifier.width(12.dp))
                }
                // Two lines before it is cut, so a long title beside the SAMPLE tag stays readable (INV-010).
                Text(title, style = MaterialTheme.typography.headlineMedium, color = Fin.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                if (sample) { SampleTag(); Spacer(Modifier.width(8.dp)) }
                if (action != null) action()
            }
            content()
        }
    }
}

/** A tab page's header: big title on the left, the bell (red dot when unread) and the avatar on the right. */
@Composable
fun TabHeader(title: String, name: String, sample: Boolean, unread: Int, onBell: () -> Unit, onAvatar: () -> Unit, onBack: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, top = 10.dp, bottom = 6.dp), verticalAlignment = Alignment.CenterVertically) {
        // A page that left the bottom bar (Activity, owner 2026-12-15) keeps its header, with a way back.
        if (onBack != null) {
            RoundGlassButton(FinIcons.Back, stringResource(R.string.back), onBack)
            Spacer(Modifier.width(12.dp))
        }
        Text(title, style = MaterialTheme.typography.headlineMedium, color = Fin.Ink, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (sample) { SampleTag(); Spacer(Modifier.width(8.dp)) }
        BellAndAvatar(name, unread, onBell, onAvatar)
    }
}

@Composable
fun BellAndAvatar(name: String, unread: Int, onBell: () -> Unit, onAvatar: () -> Unit) {
    RoundGlassButton(FinIcons.Bell, stringResource(R.string.nav_notifications), onBell, dot = unread > 0)
    Spacer(Modifier.width(10.dp))
    Box(Modifier.pressable(onAvatar)) { Avatar(name, 48.dp) }
}

/** Small "SAMPLE DATA" tag (debug sample only). */
@Composable
fun SampleTag() {
    Box(Modifier.clip(CircleShape).background(Fin.AmberSoft).padding(horizontal = 10.dp, vertical = 3.dp)) {
        Text(stringResource(R.string.sample_badge), fontSize = 10.sp, fontWeight = FontWeight.SemiBold, color = Fin.Ink, fontFamily = Urbanist)
    }
}

// ---------------------------------------------------------------- surfaces

private val Card26 = RoundedCornerShape(26.dp)

/** Frosted glass on the sky: translucent white with a bright rim, as the balance card in the image. */
@Composable
fun GlassCard(
    modifier: Modifier = Modifier,
    padding: Dp = 18.dp,
    strong: Boolean = false,
    onClick: (() -> Unit)? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    Column(
        modifier
            .shadow(14.dp, Card26, ambientColor = Fin.Shadow.copy(alpha = 0.10f), spotColor = Fin.Shadow.copy(alpha = 0.14f))
            .clip(Card26)
            .background(if (strong) Fin.GlassStrong else Fin.Glass)
            .border(1.dp, Fin.GlassRim, Card26)
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(padding),
        content = content,
    )
}

/** White card for lists and forms (the "Food / Healthcare" card of the image). */
@Composable
fun FinCard(modifier: Modifier = Modifier, padding: Dp = 18.dp, dark: Boolean = false, content: @Composable ColumnScope.() -> Unit) {
    Column(
        modifier
            .shadow(10.dp, Card26, ambientColor = Fin.Shadow.copy(alpha = 0.08f), spotColor = Fin.Shadow.copy(alpha = 0.10f))
            .clip(Card26)
            .background(if (dark) Fin.Ink else Fin.White.copy(alpha = 0.94f))
            .padding(padding),
        content = content,
    )
}

/**
 * The main glass card with the soft petal glow (res/drawable-nodpi/inv_petals.webp) in its
 * lower right, like the balance card and the front card of the image.
 */
@Composable
fun PetalCard(modifier: Modifier = Modifier, padding: Dp = 20.dp, solid: Boolean = false, content: @Composable BoxScope.() -> Unit) {
    Box(
        modifier
            .shadow(18.dp, Card26, ambientColor = Fin.Shadow.copy(alpha = 0.14f), spotColor = Fin.Shadow.copy(alpha = 0.20f))
            .clip(Card26)
            .then(if (solid) Modifier.background(Color(0xFFEEF2F4)) else Modifier) // stacked cards: nothing behind shows through
            .background(Brush.linearGradient(listOf(Color(0xE6FFFFFF), Color(0xA6E9EEF3), Color(0xB3F4F2F4)), start = Offset.Zero, end = Offset.Infinite))
            .border(1.dp, Fin.GlassRim, Card26),
    ) {
        Image(
            painterResource(R.drawable.inv_petals), contentDescription = null, contentScale = ContentScale.Crop,
            alignment = Alignment.BottomEnd, modifier = Modifier.matchParentSize(),
        )
        // a soft white sheen over the top left, like light on glass
        Box(Modifier.matchParentSize().drawBehind {
            drawCircle(Brush.radialGradient(listOf(Color.White.copy(alpha = 0.55f), Color.Transparent), center = Offset(0f, 0f), radius = size.width * 0.75f), radius = size.width * 0.75f, center = Offset(0f, 0f))
        })
        Box(Modifier.padding(padding), content = content)
    }
}

/** White sheet that rises over the sky (Transactions in the image): top corners rounded, a small handle. */
@Composable
fun WhiteSheet(modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    var shown by rememberSaveable { mutableStateOf(false) }
    LaunchedEffect(Unit) { shown = true }
    AnimatedVisibility(shown, enter = slideInVertically(tween(420)) { it / 4 } + fadeIn(tween(420))) {
        Column(
            modifier
                .fillMaxWidth()
                .shadow(20.dp, RoundedCornerShape(topStart = 30.dp, topEnd = 30.dp), ambientColor = Fin.Shadow.copy(alpha = 0.12f), spotColor = Fin.Shadow.copy(alpha = 0.16f))
                .clip(RoundedCornerShape(topStart = 30.dp, topEnd = 30.dp))
                .background(Fin.White)
                .padding(horizontal = 18.dp),
        ) {
            Box(Modifier.align(Alignment.CenterHorizontally).padding(top = 10.dp).size(width = 38.dp, height = 4.dp).clip(CircleShape).background(Fin.Line))
            content()
        }
    }
}

/** The sheet's head: round icon left, centred title, round icon right. */
@Composable
fun SheetHeader(title: String, left: ImageVector?, onLeft: () -> Unit, right: ImageVector?, onRight: () -> Unit, leftOn: Boolean = false, rightOn: Boolean = false) {
    Box(Modifier.fillMaxWidth().padding(top = 12.dp, bottom = 8.dp).height(44.dp)) {
        if (left != null) Box(Modifier.align(Alignment.CenterStart)) { RoundIcon(left, onLeft, on = leftOn) }
        Text(title, color = Fin.Ink, fontFamily = Urbanist, fontSize = 19.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.align(Alignment.Center).padding(horizontal = 52.dp))
        if (right != null) Box(Modifier.align(Alignment.CenterEnd)) { RoundIcon(right, onRight, on = rightOn) }
    }
}

@Composable
private fun RoundIcon(icon: ImageVector, onClick: () -> Unit, on: Boolean) {
    Box(Modifier.size(42.dp).clip(CircleShape).background(if (on) Fin.Ink else Fin.Field).pressable(onClick), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = null, tint = if (on) Fin.White else Fin.Ink, modifier = Modifier.size(20.dp))
    }
}

// ---------------------------------------------------------------- buttons

/** Round frosted button (bell, back) with an optional red dot. */
@Composable
fun RoundGlassButton(icon: ImageVector, label: String?, onClick: () -> Unit, dot: Boolean = false, size: Dp = 48.dp) {
    Box(Modifier.size(size)) {
        Box(
            Modifier.matchParentSize().clip(CircleShape).background(Fin.Glass).border(1.dp, Fin.GlassRim, CircleShape).pressable(onClick),
            contentAlignment = Alignment.Center,
        ) { Icon(icon, contentDescription = label, tint = Fin.Ink, modifier = Modifier.size(size * 0.44f)) }
        if (dot) Box(Modifier.align(Alignment.TopEnd).offset(x = (-12).dp, y = 12.dp).size(7.dp).clip(CircleShape).background(Fin.Transfer))
    }
}

/** Kept name for older callers. */
@Composable
fun CircleIconButton(icon: ImageVector, label: String, onClick: () -> Unit, badge: Int = 0, dark: Boolean = false) =
    RoundGlassButton(icon, label, onClick, dot = badge > 0)

/** Outline glass pill with a small icon after the text ("Send ↗" in the image). */
@Composable
fun OutlinePill(text: String, onClick: () -> Unit, icon: ImageVector? = null, modifier: Modifier = Modifier) {
    Row(
        modifier.height(42.dp).clip(CircleShape).background(Fin.Glass).border(1.dp, Fin.GlassRim, CircleShape).pressable(onClick).padding(horizontal = 14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(text, color = Fin.Ink, fontFamily = Urbanist, fontSize = 15.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (icon != null) {
            Spacer(Modifier.width(6.dp))
            Icon(icon, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(16.dp))
        }
    }
}

/** Round outline glass button (the "⋮" of the image). */
@Composable
fun OutlineCircle(icon: ImageVector, label: String?, onClick: () -> Unit, size: Dp = 42.dp) {
    Box(Modifier.size(size).clip(CircleShape).background(Fin.Glass).border(1.dp, Fin.GlassRim, CircleShape).pressable(onClick), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = label, tint = Fin.Ink, modifier = Modifier.size(18.dp))
    }
}

/** The one black round button (the "+" of the image). */
@Composable
fun BlackCircle(icon: ImageVector, label: String?, onClick: () -> Unit, size: Dp = 44.dp) {
    Box(Modifier.size(size).clip(CircleShape).background(Fin.Ink).pressable(onClick), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = label, tint = Fin.White, modifier = Modifier.size(22.dp))
    }
}

/** Full-width black pill ("Add to Apple Wallet" in the image): the page's main action. */
@Composable
fun BlackPill(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, leading: ImageVector? = null, enabled: Boolean = true, busy: Boolean = false) {
    Row(
        modifier.height(56.dp).clip(CircleShape).background(if (enabled) Fin.Ink else Fin.Faint)
            .then(if (enabled && !busy) Modifier.pressable(onClick) else Modifier).padding(horizontal = 22.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        // The label stays in place (hidden) while the spinner shows, so the pill never changes size.
        com.zamzamint.ims.ui.components.BusyContent(busy, Fin.White) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                if (leading != null) {
                    Icon(leading, contentDescription = null, tint = Fin.White, modifier = Modifier.size(20.dp))
                    Spacer(Modifier.width(10.dp))
                }
                Text(text, color = Fin.White, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

/** Full-width white pill ("Activate Card" in the image): the second action. */
@Composable
fun WhitePill(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, leading: ImageVector? = null) {
    Row(
        modifier.height(56.dp).shadow(6.dp, CircleShape, ambientColor = Fin.Shadow.copy(alpha = 0.08f), spotColor = Fin.Shadow.copy(alpha = 0.10f))
            .clip(CircleShape).background(Fin.White).pressable(onClick).padding(horizontal = 22.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        if (leading != null) {
            Icon(leading, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(20.dp))
            Spacer(Modifier.width(10.dp))
        }
        Text(text, color = Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

/** Small white pill at the top right of a page ("Order a card" in the image). */
@Composable
fun SmallWhitePill(text: String, onClick: () -> Unit) {
    Box(Modifier.height(42.dp).clip(CircleShape).background(Fin.White).pressable(onClick).padding(horizontal = 14.dp), contentAlignment = Alignment.Center) {
        Text(text, color = Fin.Ink, fontFamily = Urbanist, fontSize = 14.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

/** Kept name: the main button of a form or a retry. Always the black pill. */
@Composable
fun FinButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, dark: Boolean = false, enabled: Boolean = true, busy: Boolean = false) =
    BlackPill(text, onClick, modifier, enabled = enabled, busy = busy)

/** Small white pill with a chevron ("This week ⌄"); opens a small menu. */
@Composable
fun DropPill(text: String, onClick: () -> Unit) {
    Row(
        Modifier.height(36.dp).clip(CircleShape).background(Fin.White.copy(alpha = 0.85f)).pressable(onClick).padding(horizontal = 14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(text, color = Fin.Ink, fontFamily = Urbanist, fontSize = 13.sp, fontWeight = FontWeight.Medium)
        Spacer(Modifier.width(6.dp))
        Icon(FinIcons.ChevronDown, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(16.dp))
    }
}

/** A white circle with an outline icon and a word under it ("Show PIN" in the image). */
@Composable
fun CircleAction(icon: ImageVector, label: String, onClick: () -> Unit, modifier: Modifier = Modifier) {
    Column(modifier.pressable(onClick), horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            Modifier.size(68.dp).shadow(8.dp, CircleShape, ambientColor = Fin.Shadow.copy(alpha = 0.08f), spotColor = Fin.Shadow.copy(alpha = 0.12f)).clip(CircleShape).background(Fin.White),
            contentAlignment = Alignment.Center,
        ) { Icon(icon, contentDescription = null, tint = Fin.Ink, modifier = Modifier.size(24.dp)) }
        Spacer(Modifier.height(10.dp))
        Text(label, color = Fin.Ink, fontFamily = Urbanist, fontSize = 15.sp, fontWeight = FontWeight.Medium, textAlign = TextAlign.Center, maxLines = 2)
    }
}

// ---------------------------------------------------------------- chips

/** A glass pill chip; the chosen one is black. */
@Composable
fun FilterChip(text: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        Modifier.height(40.dp).clip(CircleShape).background(if (selected) Fin.Ink else Fin.Glass)
            .then(if (selected) Modifier else Modifier.border(1.dp, Fin.GlassRim, CircleShape))
            .pressable(onClick).padding(horizontal = 18.dp),
        contentAlignment = Alignment.Center,
    ) { Text(text, color = if (selected) Fin.White else Fin.Ink, fontFamily = Urbanist, fontSize = 14.sp, fontWeight = FontWeight.Medium, maxLines = 1) }
}

@Composable
fun ChipRow(options: List<String>, selected: Int, onSelect: (Int) -> Unit) {
    Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 20.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        options.forEachIndexed { i, o -> FilterChip(o, i == selected) { onSelect(i) } }
    }
}

// ---------------------------------------------------------------- text

/**
 * A money figure as in the image: the currency sign a little lighter, the whole part dark,
 * the decimals ("·80") in the faint grey. The text itself comes from Money; nothing is added up.
 */
@Composable
fun AmountText(raw: String, size: TextUnit, color: Color = Fin.Ink, modifier: Modifier = Modifier, weight: FontWeight = FontWeight.Medium) {
    val text = localDigits(raw)
    val dot = text.lastIndexOf('.')
    val hasDecimals = dot > 0 && dot < text.length - 1 && text.substring(dot + 1).all { it.isDigit() }
    val head = if (hasDecimals) text.substring(0, dot) else text
    val tail = if (hasDecimals) text.substring(dot) else ""
    val symbolEnd = head.indexOfFirst { it.isDigit() }.let { if (it < 0) 0 else it }
    Text(
        buildAnnotatedString {
            withStyle(SpanStyle(color = color.copy(alpha = 0.7f), fontWeight = FontWeight.Normal)) { append(head.substring(0, symbolEnd)) }
            append(head.substring(symbolEnd))
            withStyle(SpanStyle(color = Fin.Faint)) { append(tail) }
        },
        color = color, fontFamily = Urbanist, fontSize = size, fontWeight = weight, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = modifier,
    )
}

/** Kept name: a big figure. */
@Composable
fun HeroAmount(text: String, size: Int = 40, color: Color = Fin.Ink) = AmountText(text, size.sp, color)

/** Small grey label above a group ("Yesterday"). */
@Composable
fun DateHeading(text: String) {
    Text(text, color = Fin.Muted, fontFamily = Urbanist, fontSize = 13.sp, modifier = Modifier.padding(top = 10.dp, bottom = 4.dp))
}

/** Section title with an optional small action on the right. */
@Composable
fun SectionHeader(title: String, action: String? = null, onAction: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth().padding(top = 18.dp, bottom = 10.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(title, style = MaterialTheme.typography.titleLarge, color = Fin.Ink, modifier = Modifier.weight(1f))
        if (action != null && onAction != null) Text(action, color = Fin.Muted, fontFamily = Urbanist, fontSize = 14.sp, modifier = Modifier.pressable(onAction))
    }
}

// ---------------------------------------------------------------- people and icons

/** Round avatar: the person's initials on a warm soft gradient with a white ring. */
@Composable
fun Avatar(name: String, size: Dp = 48.dp) {
    val initials = name.split(' ', '—', '-').filter { w -> w.firstOrNull()?.isLetter() == true }.take(2).joinToString("") { it.first().uppercase() }.ifBlank { "•" }
    Box(
        Modifier.size(size).clip(CircleShape)
            .background(Brush.linearGradient(listOf(Color(0xFFF6E3D3), Color(0xFFD9E5EC))))
            .border(2.dp, Fin.White, CircleShape),
        contentAlignment = Alignment.Center,
    ) { Text(initials, color = Fin.Ink, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = (size.value * 0.36f).sp) }
}

/** Kept name. */
@Composable
fun Initials(text: String, positive: Boolean = true, size: Dp = 48.dp) = Avatar(text.substringAfter(" — ", text), size)

/** A round light disc with an outline icon (list rows). */
@Composable
fun IconDisc(icon: ImageVector, size: Dp = 44.dp, fill: Color = Fin.Field, tint: Color = Fin.Ink) {
    Box(Modifier.size(size).clip(CircleShape).background(fill), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = null, tint = tint, modifier = Modifier.size(size * 0.46f))
    }
}

/** The brand at the top of Home: a bold mark and the company's name. */
@Composable
fun BrandMark() {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(26.dp).clip(RoundedCornerShape(8.dp)).background(Fin.Ink), contentAlignment = Alignment.Center) {
            Text("Z", color = Fin.White, fontFamily = Urbanist, fontWeight = FontWeight.Bold, fontSize = 16.sp)
        }
        Spacer(Modifier.width(8.dp))
        Text(stringResource(R.string.inv_brand), color = Fin.Ink, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = 15.sp, lineHeight = 18.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
    }
}

// ---------------------------------------------------------------- rows

/**
 * A transaction-style row (the image's Starbucks row): round icon, title, a grey line
 * ("category · ⟳ date"), the amount on the right and a coloured word under it.
 */
@Composable
fun MoneyRow(
    icon: ImageVector,
    title: String,
    sub: String?,
    date: String?,
    amount: String?,
    note: String? = null,
    noteColor: Color = Fin.Muted,
    onClick: (() -> Unit)? = null,
    trailing: (@Composable () -> Unit)? = null,
) {
    Row(
        Modifier.fillMaxWidth().then(if (onClick != null) Modifier.pressable(onClick) else Modifier).padding(vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        IconDisc(icon, 42.dp)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(title, color = Fin.Ink, fontFamily = Urbanist, fontSize = 15.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
            val line = listOfNotNull(sub?.takeIf { it.isNotBlank() }, date?.takeIf { it.isNotBlank() }).joinToString("  ·  ")
            if (line.isNotBlank()) Text(line, color = Fin.Muted, fontFamily = Urbanist, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        if (amount != null || note != null) {
            Spacer(Modifier.width(10.dp))
            Column(horizontalAlignment = Alignment.End) {
                if (amount != null) AmountText(amount, 16.sp, modifier = Modifier.wrapContentWidth())
                if (note != null) Text(note, color = noteColor, fontFamily = Urbanist, fontSize = 12.sp, fontWeight = FontWeight.Medium)
            }
        }
        if (trailing != null) {
            Spacer(Modifier.width(10.dp))
            trailing()
        }
    }
}

/** Bangla digits when the app is in Bangla (INV-009), so figures, dates and counts read alike. */
fun localDigits(text: String): String =
    if (com.zamzamint.ims.platform.time.Locale.getDefault().language != "bn") text
    else buildString(text.length) { text.forEach { c -> append(if (c in '0'..'9') '০' + (c - '0') else c) } }

/** A plain menu row on a white card: outline icon in a light disc, the word, a chevron. */
@Composable
fun MenuLine(icon: ImageVector, title: String, value: String? = null, danger: Boolean = false, onClick: () -> Unit) {
    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).pressable(onClick).padding(vertical = 10.dp, horizontal = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        IconDisc(icon, 42.dp, fill = if (danger) Fin.RedSoft else Fin.Field, tint = if (danger) Fin.Transfer else Fin.Ink)
        Spacer(Modifier.width(14.dp))
        Text(title, color = if (danger) Fin.Transfer else Fin.Ink, fontFamily = Urbanist, fontSize = 16.sp, fontWeight = FontWeight.Medium, modifier = Modifier.weight(1f))
        if (value != null) AmountText(value, 16.sp)
        else if (!danger) Icon(FinIcons.ChevronRight, contentDescription = null, tint = Fin.Faint)
    }
}

/** A small soft status word in a pill. */
enum class Tone { Green, Amber, Red, Neutral, Dark }

@Composable
fun FinPill(text: String, tone: Tone = Tone.Green) {
    val (bg, fg) = when (tone) {
        Tone.Green -> Fin.GreenSoft to Fin.Income
        Tone.Amber -> Fin.AmberSoft to Fin.Amber
        Tone.Red -> Fin.RedSoft to Fin.Transfer
        Tone.Neutral -> Fin.Field to Fin.Muted
        Tone.Dark -> Fin.Ink to Fin.White
    }
    Box(Modifier.clip(CircleShape).background(bg).padding(horizontal = 12.dp, vertical = 5.dp)) {
        Text(text, color = fg, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = 12.sp, maxLines = 1)
    }
}

// ---------------------------------------------------------------- help and forms

/** ⓘ: help text opens in a small dialog, never as a grey line on the page. */
@Composable
fun InfoTip(text: String) {
    var open by remember { mutableStateOf(false) }
    Box(Modifier.size(34.dp).clip(CircleShape).pressable { open = true }, contentAlignment = Alignment.Center) {
        Icon(FinIcons.Info, contentDescription = stringResource(R.string.fin_more_info), tint = Fin.Muted, modifier = Modifier.size(20.dp))
    }
    if (open) {
        AlertDialog(
            onDismissRequest = { open = false },
            confirmButton = { TextButton({ open = false }) { Text(stringResource(R.string.fin_ok)) } },
            text = { Text(text, color = Fin.Text, fontFamily = Urbanist, fontSize = 15.sp) },
            containerColor = Fin.White,
            shape = RoundedCornerShape(26.dp),
        )
    }
}

@Composable
fun FinPasswordField(value: String, onChange: (String) -> Unit, label: String) {
    var show by remember { mutableStateOf(false) }
    OutlinedTextField(
        value = value,
        onValueChange = onChange,
        label = { Text(label, fontFamily = Urbanist) },
        singleLine = true,
        visualTransformation = if (show) VisualTransformation.None else PasswordVisualTransformation(),
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, autoCorrectEnabled = false),
        trailingIcon = {
            Icon(
                if (show) FinIcons.EyeSlash else FinIcons.Eye, contentDescription = null, tint = Fin.Muted,
                modifier = Modifier.clip(CircleShape).pressable { show = !show }.padding(8.dp),
            )
        },
        shape = RoundedCornerShape(20.dp),
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor = Fin.Ink, unfocusedBorderColor = Fin.Line,
            focusedContainerColor = Fin.White, unfocusedContainerColor = Fin.Field,
            focusedLabelColor = Fin.Ink, unfocusedLabelColor = Fin.Muted, cursorColor = Fin.Ink,
        ),
        modifier = Modifier.fillMaxWidth(),
    )
}

@Composable
fun FinMessage(text: String, isError: Boolean) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(if (isError) Fin.RedSoft else Fin.GreenSoft).padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(if (isError) FinIcons.Info else FinIcons.CheckCircle, contentDescription = null, tint = if (isError) Fin.Transfer else Fin.Income, modifier = Modifier.size(20.dp))
        Spacer(Modifier.width(10.dp))
        Text(text, color = Fin.Text, fontFamily = Urbanist, fontSize = 14.sp)
    }
}

// ---------------------------------------------------------------- bottom bar

/** One tab: outline icon when idle, filled icon when it is the open page. */
data class FinTab(val route: String, val label: org.jetbrains.compose.resources.StringResource, val icon: ImageVector, val activeIcon: ImageVector)

/**
 * The plain white bar of the image: five equal tabs with thin line icons (FinIcons) and small light
 * labels; the open tab shows its solid black icon and a black label. A soft shadow, no hard line.
 */
@Composable
fun FinBottomBar(tabs: List<FinTab>, current: String?, badges: Map<String, Int>, onSelect: (String) -> Unit) {
    Box(
        Modifier.fillMaxWidth()
            .shadow(24.dp, RectangleShape, ambientColor = Fin.Shadow.copy(alpha = 0.10f), spotColor = Fin.Shadow.copy(alpha = 0.12f))
            .background(Fin.White),
    ) {
        Row(Modifier.fillMaxWidth().navigationBarsPadding().padding(start = 6.dp, end = 6.dp, top = 10.dp, bottom = 8.dp)) {
            tabs.forEach { tab ->
                val on = tab.route == current
                Column(
                    Modifier.weight(1f).clip(RoundedCornerShape(14.dp)).pressable { onSelect(tab.route) }.padding(vertical = 3.dp),
                    horizontalAlignment = Alignment.CenterHorizontally,
                ) {
                    Box(Modifier.size(22.dp)) {
                        Crossfade(on, animationSpec = tween(220), label = "tab") { active ->
                            if (active) {
                                Image(tab.activeIcon, contentDescription = null, modifier = Modifier.size(22.dp))
                            } else {
                                Icon(tab.icon, contentDescription = null, tint = BarGrey, modifier = Modifier.size(22.dp))
                            }
                        }
                        if ((badges[tab.route] ?: 0) > 0 && !on) Box(Modifier.align(Alignment.TopEnd).offset(x = 2.dp, y = (-1).dp).size(6.dp).clip(CircleShape).background(Fin.Transfer))
                    }
                    Spacer(Modifier.height(5.dp))
                    Text(
                        stringResource(tab.label), fontFamily = Urbanist, fontSize = 10.5.sp, letterSpacing = 0.1.sp,
                        fontWeight = if (on) FontWeight.SemiBold else FontWeight.Normal,
                        color = if (on) Fin.Ink else BarGrey, maxLines = 1, overflow = TextOverflow.Ellipsis,
                    )
                }
            }
        }
    }
}

/** The light grey of the closed tabs in the image. */
private val BarGrey = Color(0xFFA2A7AC)

/** Padding for a page's scrolling column. */
val PagePadding = PaddingValues(horizontal = 20.dp)
