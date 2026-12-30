package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*
import com.zamzamint.ims.*

import com.zamzamint.ims.ui.investor.FinLookBackground
import com.zamzamint.ims.ui.investor.FinLookHeader
import com.zamzamint.ims.ui.investor.FinLookInkButton
import com.zamzamint.ims.ui.investor.FinLookPanel
import com.zamzamint.ims.ui.investor.FinLookPuck
import com.zamzamint.ims.ui.investor.FinLookSampleBadge
import com.zamzamint.ims.ui.investor.FinLookStatusPill
import com.zamzamint.ims.ui.investor.LocalFinLook
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.Settings
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.input.pointer.pointerHoverIcon
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.drawWithCache
import androidx.compose.ui.draw.scale
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Outline
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.addOutline
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.translate
import androidx.compose.ui.graphics.vector.ImageVector
import org.jetbrains.compose.resources.painterResource
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.theme.Motion
import kotlin.math.min
import com.zamzamint.ims.ui.staff.StaffLookBackground
import com.zamzamint.ims.ui.staff.StaffLookPanel
import com.zamzamint.ims.ui.staff.StaffLookPuck
import com.zamzamint.ims.ui.staff.StaffLookHeader
import com.zamzamint.ims.ui.staff.StaffLookSampleBadge
import com.zamzamint.ims.ui.staff.StaffLookStatusPill
import com.zamzamint.ims.ui.components.LocalStaffLook
import com.zamzamint.ims.Res as R

/** Octagon with softly rounded corners — the tile shape from the final design. */
class RoundedOctagonShape(private val cut: Dp = 34.dp, private val round: Dp = 14.dp) : Shape {
    override fun createOutline(size: Size, layoutDirection: LayoutDirection, density: Density): Outline {
        val c = min(with(density) { cut.toPx() }, min(size.width, size.height) / 3f)
        val r = with(density) { round.toPx() }
        val w = size.width
        val h = size.height
        val pts = listOf(
            Offset(c, 0f), Offset(w - c, 0f), Offset(w, c), Offset(w, h - c),
            Offset(w - c, h), Offset(c, h), Offset(0f, h - c), Offset(0f, c),
        )
        val path = Path()
        fun towards(from: Offset, to: Offset, d: Float): Offset {
            val dx = to.x - from.x
            val dy = to.y - from.y
            val len = kotlin.math.sqrt(dx * dx + dy * dy)
            val t = if (len == 0f) 0f else min(d, len / 2f) / len
            return Offset(from.x + dx * t, from.y + dy * t)
        }
        pts.forEachIndexed { i, p ->
            val prev = pts[(i + pts.size - 1) % pts.size]
            val next = pts[(i + 1) % pts.size]
            val a = towards(p, prev, r)
            val b = towards(p, next, r)
            if (i == 0) path.moveTo(a.x, a.y) else path.lineTo(a.x, a.y)
            path.quadraticTo(p.x, p.y, b.x, b.y)
        }
        path.close()
        return Outline.Generic(path)
    }
}

/** Soft near-white page with faint lime glows in the corners. */
@Composable
fun ImsBackground(modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    if (LocalFinLook.current) return FinLookBackground(modifier, content)
    if (LocalStaffLook.current) return StaffLookBackground(modifier, content)
    // Plain white on every page (owner 2026-12-10, like references/ceo-four-tiles-final.png): no lime wash.
    Box(modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Ims.PageTop, Ims.PageBottom))), content = content)
}

/** Scales down a little while pressed: makes every card feel touchable. */
@Composable
fun Modifier.pressable(onClick: () -> Unit): Modifier {
    val source = remember { MutableInteractionSource() }
    val pressed by source.collectIsPressedAsState()
    // Micro-interactions (owner 2026-12-30): a short, calm press to about 0.98, no springy bounce (Motion tokens).
    val s by animateFloatAsState(if (pressed) Motion.PressScale else 1f, Motion.press(pressed), label = "press")
    return this
        .scale(s)
        // Web (desktop browser): the hand cursor over everything that can be pressed (DESKTOP-WEB-PLAN.md).
        .then(if (com.zamzamint.ims.platform.isWeb) Modifier.pointerHoverIcon(androidx.compose.ui.input.pointer.PointerIcon.Hand) else Modifier)
        .clickable(interactionSource = source, indication = null, role = Role.Button, onClick = onClick)
}

@Composable
fun ScreenHeader(
    title: String,
    subtitle: String,
    onAvatar: () -> Unit,
    onSettings: () -> Unit,
    settingsLabel: String,
    profileLabel: String,
    photo: androidx.compose.ui.graphics.ImageBitmap? = null,
) {
    if (LocalFinLook.current) return FinLookHeader(title, subtitle)
    if (LocalStaffLook.current) return StaffLookHeader(title, subtitle, onAvatar, onSettings, settingsLabel, profileLabel)
    Row(
        Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            Modifier
                .size(52.dp)
                .shadow(10.dp, CircleShape, ambientColor = Ims.Lime, spotColor = Ims.Lime)
                .clip(CircleShape)
                .background(Brush.linearGradient(listOf(Ims.LimeBright, Ims.Lime)))
                .pressable(onAvatar),
            contentAlignment = Alignment.Center,
        ) {
            if (photo != null) {
                androidx.compose.foundation.Image(
                    bitmap = photo,
                    contentDescription = profileLabel,
                    contentScale = androidx.compose.ui.layout.ContentScale.Crop,
                    modifier = Modifier.fillMaxSize(),
                )
            } else {
                Icon(CeoIcons.Person, contentDescription = profileLabel, tint = Ims.Ink, modifier = Modifier.size(28.dp))
            }
        }
        Box(Modifier.padding(horizontal = 14.dp).width(1.5.dp).height(40.dp).background(Ims.Outline))
        Column(Modifier.weight(1f)) {
            Text(title, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, maxLines = 2)
            Text(subtitle, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        }
        IconButton(onClick = onSettings) {
            Icon(CeoIcons.Settings, contentDescription = settingsLabel, tint = Ims.Ink, modifier = Modifier.size(28.dp))
        }
    }
}

enum class PillTone { Lime, Amber, Red, Neutral }

@Composable
fun StatusPill(text: String, tone: PillTone = PillTone.Lime, dot: Boolean = false, big: Boolean = false, compact: Boolean = false) {
    if (LocalFinLook.current) return FinLookStatusPill(text, tone, dot, big, compact)
    if (LocalStaffLook.current) return StaffLookStatusPill(text, tone, dot, big, compact)
    val (bg, dotColor) = when (tone) {
        PillTone.Lime -> listOf(Ims.LimeBright, Ims.Lime) to Ims.Green
        PillTone.Amber -> listOf(Color(0xFFFFF7D1), Ims.AmberSoft) to Ims.Amber
        PillTone.Red -> listOf(Color(0xFFFFEDED), Ims.RedSoft) to Ims.Red
        PillTone.Neutral -> listOf(Color(0xFFF7F8F4), Ims.SurfaceDim) to Ims.TextMuted
    }
    val glow = when (tone) {
        PillTone.Lime -> Ims.Lime
        PillTone.Amber -> Ims.Amber
        else -> Ims.Shadow
    }
    Row(
        Modifier
            .shadow(if (tone == PillTone.Neutral) 2.dp else 8.dp, CircleShape, ambientColor = glow, spotColor = glow)
            .clip(CircleShape)
            .background(Brush.verticalGradient(bg))
            // glossy light on the upper half, like the pills in the reference
            .drawBehind {
                val h = size.height
                if (size.width > h * 2.2f) drawRoundRect(
                    Brush.verticalGradient(listOf(Color.White.copy(alpha = 0.55f), Color.White.copy(alpha = 0f)), startY = 0f, endY = h * 0.55f),
                    topLeft = Offset(h * 0.35f, h * 0.06f), size = Size(size.width - h * 0.7f, h * 0.45f),
                    cornerRadius = androidx.compose.ui.geometry.CornerRadius(h * 0.25f),
                )
            }
            .padding(
                horizontal = if (big) 18.dp else if (compact) 8.dp else 10.dp,
                vertical = if (big) 7.dp else if (compact) 3.dp else 4.dp,
            ),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (dot) {
            Box(Modifier.size(if (compact) 7.dp else 8.dp).clip(CircleShape).background(dotColor))
            Spacer(Modifier.width(if (compact) 4.dp else 6.dp))
        }
        Text(
            text,
            color = Ims.Ink,
            fontWeight = FontWeight.Bold,
            fontSize = if (big) 17.sp else if (compact) 11.sp else 12.sp,
            maxLines = 1,
        )
    }
}

/** Black pill with a lime switch — the "ONLINE" control on the Website tile. */
@Composable
fun SwitchPill(text: String, on: Boolean) {
    Row(
        Modifier
            .shadow(8.dp, CircleShape, ambientColor = Ims.Shadow, spotColor = Ims.Shadow)
            .clip(CircleShape)
            .background(Brush.verticalGradient(listOf(Ims.InkSoft, Ims.Ink)))
            .padding(start = 13.dp, end = 3.dp, top = 3.dp, bottom = 3.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        // Sized like the ONLINE pill in references/ceo-four-tiles-final.png (2026-12-10).
        Text(text, color = if (on) Ims.Lime else Ims.Surface, fontWeight = FontWeight.Bold, fontSize = 13.sp)
        Spacer(Modifier.width(9.dp))
        Box(
            Modifier.width(38.dp).height(22.dp).clip(CircleShape).background(if (on) Ims.Lime else Ims.InkSoft).padding(3.dp),
            contentAlignment = if (on) Alignment.CenterEnd else Alignment.CenterStart,
        ) {
            Box(Modifier.size(16.dp).clip(CircleShape).background(Ims.Surface))
        }
    }
}

/** The main call to action: black pill, lime text, chevron. */
@Composable
fun InkButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true, compact: Boolean = false, busy: Boolean = false) {
    if (LocalFinLook.current) return FinLookInkButton(text, onClick, modifier, enabled, busy)
    Row(
        modifier
            .shadow(14.dp, CircleShape, ambientColor = Ims.Shadow, spotColor = Ims.Shadow)
            .clip(CircleShape)
            .background(Brush.verticalGradient(listOf(Color(0xFF3A3E39), Ims.Ink)))
            .drawBehind {
                // glossy light on the upper edge
                drawRoundRect(
                    Brush.verticalGradient(listOf(Color.White.copy(alpha = 0.07f), Color.Transparent), endY = size.height * 0.5f),
                    topLeft = Offset(size.height * 0.3f, 2f), size = Size(size.width - size.height * 0.6f, size.height * 0.45f),
                    cornerRadius = androidx.compose.ui.geometry.CornerRadius(size.height * 0.25f),
                )
            }
            .border(1.dp, Ims.Lime.copy(alpha = 0.25f), CircleShape)
            .then(if (enabled && !busy) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = if (compact) 14.dp else 22.dp, vertical = if (compact) 12.dp else 15.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        BusyContent(busy, Ims.Lime) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    text, color = if (enabled) Ims.Lime else Ims.TextMuted, style = MaterialTheme.typography.labelLarge,
                    fontSize = if (compact) 15.sp else 16.sp, maxLines = 1,
                )
                Spacer(Modifier.width(if (compact) 4.dp else 8.dp))
                Icon(CeoIcons.KeyboardArrowRight, contentDescription = null, tint = if (enabled) Ims.Lime else Ims.TextMuted)
            }
        }
    }
}

/**
 * A button's inside while it works (button to progress, Motion tokens 2026-12-30): the label fades out
 * and a small spinner fades in where it was. The label keeps its place (only hidden), so the button
 * never changes size, and a screen reader still reads its name, then "Loading…".
 */
@Composable
fun BusyContent(busy: Boolean, spinner: Color, spinnerSize: Dp = 20.dp, content: @Composable () -> Unit) {
    val shown by animateFloatAsState(if (busy) 0f else 1f, if (busy) Motion.exit(Motion.Quick) else Motion.enter(Motion.Quick), label = "busy")
    val loading = stringResource(R.string.loading_page)
    Box(
        Modifier.semantics { if (busy) stateDescription = loading },
        contentAlignment = Alignment.Center,
    ) {
        Box(Modifier.graphicsLayer { alpha = shown }) { content() }
        if (busy || shown < 1f) {
            androidx.compose.material3.CircularProgressIndicator(
                color = spinner, strokeWidth = 2.dp,
                modifier = Modifier.size(spinnerSize).graphicsLayer { alpha = 1f - shown },
            )
        }
    }
}

/**
 * A 3D illustration (`composeResources/drawable/ill_….webp`, names in
 * docs/mobile-app/IMAGE-PROMPTS.md), or null while that file is not in the app yet.
 * Looked up by name so each image appears as soon as its file is added, with no code change.
 */
@Composable
fun illustrationId(art: String?): org.jetbrains.compose.resources.DrawableResource? {
    if (LocalFinLook.current) return null
    if (LocalStaffLook.current) return null
    return remember(art) { art?.let { R.allDrawableResources[it] } }
}

/**
 * The 3D illustration [art] when its file is in the app; until then a glossy puck
 * with [icon] stands in for it (see CONTEXT.md §3).
 */
@Composable
fun IllustrationPuck(icon: ImageVector, size: Dp = 92.dp, art: String? = null) {
    if (LocalFinLook.current) return FinLookPuck(icon, size)
    if (LocalStaffLook.current) return StaffLookPuck(icon, size)
    val id = illustrationId(art)
    if (id != null) {
        Image(painterResource(id), contentDescription = null, modifier = Modifier.size(size * 1.18f))
        return
    }
    Box(contentAlignment = Alignment.Center) {
        Box(
            Modifier
                .size(size * 1.18f)
                .drawBehind {
                    drawCircle(Brush.radialGradient(listOf(Ims.Lime.copy(alpha = 0.35f), Color.Transparent)))
                },
        )
        Box(
            Modifier
                .size(size)
                .shadow(16.dp, RoundedCornerShape(30), ambientColor = Ims.Shadow, spotColor = Ims.Shadow)
                .clip(RoundedCornerShape(30))
                .background(Brush.linearGradient(listOf(Color(0xFF3A3E39), Ims.Ink), start = Offset.Zero, end = Offset.Infinite))
                .border(2.dp, Brush.linearGradient(listOf(Ims.LimeBright, Ims.Lime.copy(alpha = 0.2f))), RoundedCornerShape(30)),
            contentAlignment = Alignment.Center,
        ) {
            // glossy highlight
            Box(
                Modifier.fillMaxSize().drawBehind {
                    drawCircle(
                        Brush.radialGradient(listOf(Color.White.copy(alpha = 0.18f), Color.Transparent), center = Offset(size.toPx() * 0.25f, size.toPx() * 0.2f), radius = size.toPx() * 0.6f),
                    )
                },
            )
            Icon(icon, contentDescription = null, tint = Ims.Lime, modifier = Modifier.size(size * 0.5f))
        }
    }
}

/**
 * Octagon with its own cut on each corner (top-left, top-right, bottom-right, bottom-left).
 * The CEO home tiles cut the corner that faces the hub deeper, so the round hub sits in it,
 * as in final-ceo-home-lime.webp.
 */
class CutOctagonShape(
    private val tl: Dp,
    private val tr: Dp,
    private val br: Dp,
    private val bl: Dp,
    private val round: Dp = 12.dp,
) : Shape {
    override fun createOutline(size: Size, layoutDirection: LayoutDirection, density: Density): Outline {
        val limit = min(size.width, size.height) / 2.2f
        fun px(d: Dp) = min(with(density) { d.toPx() }, limit)
        val a = px(tl); val b = px(tr); val c = px(br); val d = px(bl)
        val r = with(density) { round.toPx() }
        val w = size.width
        val h = size.height
        val pts = listOf(
            Offset(a, 0f), Offset(w - b, 0f), Offset(w, b), Offset(w, h - c),
            Offset(w - c, h), Offset(d, h), Offset(0f, h - d), Offset(0f, a),
        )
        return Outline.Generic(roundedPolygon(pts, r))
    }
}

private fun roundedPolygon(pts: List<Offset>, r: Float): Path {
    val path = Path()
    fun towards(from: Offset, to: Offset, d: Float): Offset {
        val dx = to.x - from.x
        val dy = to.y - from.y
        val len = kotlin.math.sqrt(dx * dx + dy * dy)
        val t = if (len == 0f) 0f else min(d, len / 2f) / len
        return Offset(from.x + dx * t, from.y + dy * t)
    }
    pts.forEachIndexed { i, p ->
        val prev = pts[(i + pts.size - 1) % pts.size]
        val next = pts[(i + 1) % pts.size]
        val a = towards(p, prev, r)
        val b = towards(p, next, r)
        if (i == 0) path.moveTo(a.x, a.y) else path.lineTo(a.x, a.y)
        path.quadraticTo(p.x, p.y, b.x, b.y)
    }
    path.close()
    return path
}

private fun Outline.toPath(): Path = when (this) {
    is Outline.Generic -> path
    else -> Path().apply { addOutline(this@toPath) }
}

/**
 * A raised 3D plate, the surface of every tile and card in the final design: a white top
 * face lifted [depth] above a grey side band, a bright rim on the top edge, and a soft
 * shadow under it. Content sits on the face.
 */
@Composable
fun Plate3D(
    shape: Shape,
    modifier: Modifier = Modifier,
    depth: Dp = 9.dp,
    elevation: Dp = 20.dp,
    contentPadding: PaddingValues = PaddingValues(0.dp),
    content: @Composable BoxScope.() -> Unit,
) {
    Box(
        modifier
            .shadow(elevation, shape, ambientColor = Ims.Shadow.copy(alpha = 0.45f), spotColor = Ims.Shadow.copy(alpha = 0.40f))
            .drawBehind {
                val d = depth.toPx()
                val whole = shape.createOutline(size, layoutDirection, this).toPath()
                // the side band (seen below the face)
                drawPath(whole, Brush.verticalGradient(listOf(Color(0xFFE9ECE4), Color(0xFFC7CCBF)), startY = size.height * 0.4f, endY = size.height))
                // the top face
                val faceSize = Size(size.width, size.height - d)
                val face = shape.createOutline(faceSize, layoutDirection, this).toPath()
                drawPath(face, Brush.verticalGradient(listOf(Color.White, Color(0xFFFAFBF7), Color(0xFFF1F3EC)), endY = faceSize.height))
                // a soft light falling on the top of the face
                drawPath(
                    face,
                    Brush.radialGradient(
                        listOf(Color.White, Color.White.copy(alpha = 0f)),
                        center = Offset(size.width * 0.5f, 0f), radius = size.width * 0.8f,
                    ),
                )
                // bright rim on the top edge, darker rim at the bottom of the face
                drawPath(
                    face,
                    Brush.verticalGradient(listOf(Color.White, Color(0xFFDDE1D6)), endY = faceSize.height),
                    style = Stroke(1.6.dp.toPx()),
                )
            }
            .padding(bottom = depth)
            .padding(contentPadding),
        content = content,
    )
}

/** Points along the shorter arc around [c] from [from] to [to] (both at the same distance from [c]). */
internal fun arcPoints(c: Offset, from: Offset, to: Offset, n: Int = 14): List<Offset> {
    val r = (from - c).getDistance()
    val a0 = kotlin.math.atan2(from.y - c.y, from.x - c.x)
    var sweep = kotlin.math.atan2(to.y - c.y, to.x - c.x) - a0
    while (sweep > kotlin.math.PI) sweep -= (2 * kotlin.math.PI).toFloat()
    while (sweep < -kotlin.math.PI) sweep += (2 * kotlin.math.PI).toFloat()
    return (0..n).map { i ->
        val a = a0 + sweep * i / n
        Offset(c.x + r * kotlin.math.cos(a), c.y + r * kotlin.math.sin(a))
    }
}

/**
 * Where a straight plate edge meets the round hub recess through a rounded corner (fillet), as in
 * the owner's image: the edge runs along y = [edgeY] (the plate on the side of [plateBelow]) and the
 * recess is the circle ([c], [r]); the fillet has radius [f]. Returns (point on the edge, fillet
 * centre, point on the circle); [left] picks the meeting point left of the circle's centre.
 */
internal fun filletOnHorizontalEdge(c: Offset, r: Float, edgeY: Float, plateBelow: Boolean, f: Float, left: Boolean): Triple<Offset, Offset, Offset> {
    val fy = if (plateBelow) edgeY + f else edgeY - f
    val dy = kotlin.math.abs(fy - c.y)
    val dx = kotlin.math.sqrt(((r + f) * (r + f) - dy * dy).coerceAtLeast(0f))
    val fc = Offset(if (left) c.x - dx else c.x + dx, fy)
    val onCircle = c + (fc - c) * (r / (r + f))
    return Triple(Offset(fc.x, edgeY), fc, onCircle)
}

/** The same for a vertical plate edge x = [edgeX] (the plate on the side of [plateRight]); [above] picks the point above the centre. */
internal fun filletOnVerticalEdge(c: Offset, r: Float, edgeX: Float, plateRight: Boolean, f: Float, above: Boolean): Triple<Offset, Offset, Offset> {
    val fx = if (plateRight) edgeX + f else edgeX - f
    val dx = kotlin.math.abs(fx - c.x)
    val dy = kotlin.math.sqrt(((r + f) * (r + f) - dx * dx).coerceAtLeast(0f))
    val fc = Offset(fx, if (above) c.y - dy else c.y + dy)
    val onCircle = c + (fc - c) * (r / (r + f))
    return Triple(Offset(edgeX, fc.y), fc, onCircle)
}

/**
 * The CEO home tile plate, shaped like the owner's image (`references/ceo-four-tiles-final.png`,
 * 2026-12-10): cut outer corners — a bigger cut on the outer bottom corner — and, on the hub corner
 * ([hubCorner]: 0 top-left, 1 top-right, 2 bottom-right, 3 bottom-left), a round recess of
 * [hubRadius] around the hub whose centre lies [gapX] / [gapY] outside that corner (half the
 * channels between the tiles). Where the straight edges meet the recess the corner is rounded
 * ([fillet]), so the channels flow smoothly into the ring around the hub.
 */
class HubTileShape(
    private val hubCorner: Int,
    private val hubRadius: Dp,
    private val gapX: Dp,
    private val gapY: Dp,
    private val cut: Dp = 24.dp,
    private val bigCutX: Dp = 34.dp,
    private val bigCutY: Dp = 46.dp,
    private val fillet: Dp = 18.dp,
    private val round: Dp = 12.dp,
) : Shape {
    override fun createOutline(size: Size, layoutDirection: LayoutDirection, density: Density): Outline = with(density) {
        val w = size.width
        val h = size.height
        // Built with the hub at the bottom-right, then mirrored into place.
        val mirrorX = hubCorner == 0 || hubCorner == 3
        val mirrorY = hubCorner == 0 || hubCorner == 1
        val small = Offset(cut.toPx(), cut.toPx())
        val big = Offset(bigCutX.toPx(), min(bigCutY.toPx(), h / 3f))
        // The bigger cut is on the plate's outer bottom corner, wherever that lands after mirroring.
        val bigAtBottomLeft = !mirrorY // canonical bottom-left is the outer bottom corner only when not flipped vertically
        val cTL = if (!bigAtBottomLeft) big else small
        val cBL = if (bigAtBottomLeft) big else small
        val cTR = small
        val c = Offset(w + gapX.toPx(), h + gapY.toPx())
        val r = hubRadius.toPx()
        val f = fillet.toPx()
        val (t1, f1, h1) = filletOnVerticalEdge(c, r, w, plateRight = false, f = f, above = true)
        val (t2, f2, h2) = filletOnHorizontalEdge(c, r, h, plateBelow = false, f = f, left = true)
        val pts = mutableListOf<Pair<Offset, Boolean>>()
        pts += Offset(0f, cTL.y) to true
        pts += Offset(cTL.x, 0f) to true
        pts += Offset(w - cTR.x, 0f) to true
        pts += Offset(w, cTR.y) to true
        pts += t1 to false
        arcPoints(f1, t1, h1, 8).drop(1).forEach { pts += it to false }
        arcPoints(c, h1, h2, 18).drop(1).forEach { pts += it to false }
        arcPoints(f2, h2, t2, 8).drop(1).forEach { pts += it to false }
        pts += Offset(cBL.x, h) to true
        pts += Offset(0f, h - cBL.y) to true
        val placed = pts.map { (p, rnd) -> Offset(if (mirrorX) w - p.x else p.x, if (mirrorY) h - p.y else p.y) to rnd }
        Outline.Generic(roundedPath(placed, round.toPx()))
    }
}

/** A closed path through [pts]; the points marked true get a soft rounded corner of [r], the others are passed straight through. */
private fun roundedPath(pts: List<Pair<Offset, Boolean>>, r: Float): Path {
    val path = Path()
    fun towards(from: Offset, to: Offset, d: Float): Offset {
        val v = to - from
        val len = v.getDistance()
        val t = if (len == 0f) 0f else min(d, len / 2f) / len
        return from + v * t
    }
    pts.forEachIndexed { i, (p, round) ->
        if (!round) {
            if (i == 0) path.moveTo(p.x, p.y) else path.lineTo(p.x, p.y)
            return@forEachIndexed
        }
        val prev = pts[(i + pts.size - 1) % pts.size].first
        val next = pts[(i + 1) % pts.size].first
        val a = towards(p, prev, r)
        val b = towards(p, next, r)
        if (i == 0) path.moveTo(a.x, a.y) else path.lineTo(a.x, a.y)
        path.quadraticTo(p.x, p.y, b.x, b.y)
    }
    path.close()
    return path
}

/**
 * The lime light around the hub, as in the owner's image: it runs along the lower half of the ring
 * around the hub and flows out along the top edges of the two lower plates (Website, Office),
 * fading away, so the hub's light joins the tiles next to it. Drawn over the grid; [hubCenter] is the
 * hub's centre, [recess] the ring radius, [gapX] / [gapY] half the channels, [fillet] the plates'
 * rounded corner.
 */
@Composable
fun HubGlow(modifier: Modifier, hubCenter: androidx.compose.ui.unit.DpOffset, recess: Dp, gapX: Dp, gapY: Dp, fillet: Dp = 18.dp, reach: Dp = 64.dp) {
    Canvas(modifier) {
        val c = Offset(hubCenter.x.toPx(), hubCenter.y.toPx())
        val r = recess.toPx()
        val f = fillet.toPx()
        val edgeY = c.y + gapY.toPx()
        val (tl, fl, hl) = filletOnHorizontalEdge(c, r, edgeY, plateBelow = true, f = f, left = true)
        val (tr, fr, hr) = filletOnHorizontalEdge(c, r, edgeY, plateBelow = true, f = f, left = false)
        val far = reach.toPx()
        val pts = buildList {
            add(Offset(tl.x - far, edgeY))
            addAll(arcPoints(fl, tl, hl, 10))
            addAll(arcPoints(c, hl, hr, 30).drop(1))
            addAll(arcPoints(fr, hr, tr, 10).drop(1))
            add(Offset(tr.x + far, edgeY))
        }
        val path = Path().apply { pts.forEachIndexed { i, p -> if (i == 0) moveTo(p.x, p.y) else lineTo(p.x, p.y) } }
        val x0 = tl.x - far
        val x1 = tr.x + far
        val fadeL = (far / (x1 - x0)).coerceIn(0f, 0.5f)
        listOf(12.dp.toPx() to 0.16f, 6.dp.toPx() to 0.32f, 3.dp.toPx() to 0.7f, 1.4.dp.toPx() to 1f).forEach { (width, alpha) ->
            val lime = (if (width < 2.dp.toPx()) Ims.LimeBright else Ims.Lime).copy(alpha = alpha)
            drawPath(
                path,
                Brush.horizontalGradient(
                    0f to Color.Transparent, fadeL to lime, 1f - fadeL to lime, 1f to Color.Transparent,
                    startX = x0, endX = x1,
                ),
                style = Stroke(width, cap = androidx.compose.ui.graphics.StrokeCap.Round, join = androidx.compose.ui.graphics.StrokeJoin.Round),
            )
        }
    }
}

/**
 * The thick white 3D slab under each CEO tile (owner 2026-12-10: "the space the vault stands on is
 * full 3D"): a soft wide shadow, a white side of [depth] that follows every edge and chamfer of
 * [shape] (drawn as the face pushed down step by step), a pearl-white top face, a bright bevel on
 * its upper edge and a soft shade on its lower edge.
 */
@Composable
fun Slab3D(shape: Shape, modifier: Modifier = Modifier, depth: Dp = 12.dp) {
    Box(
        modifier
            .shadow(22.dp, shape, ambientColor = Color(0xFF2A3340).copy(alpha = 0.30f), spotColor = Color(0xFF2A3340).copy(alpha = 0.28f))
            // Cached: the outline, the side layers and the brushes are built once per size, not on
            // every frame, so the CEO home scrolls without rebuilding the four slabs (owner 2026-12-17).
            .drawWithCache {
                val d = depth.toPx()
                val faceSize = Size(size.width, size.height - d)
                val face = shape.createOutline(faceSize, layoutDirection, this).toPath()
                // One layer per dp of depth, not per pixel: on a sharp phone that is 12 instead of ~36 fills a tile,
                // and the side looks the same (owner 2026-12-17: the home must scroll smoothly).
                val steps = depth.value.toInt().coerceIn(1, 16)
                val sides = (steps downTo 1).map { i -> d * i / steps to androidx.compose.ui.graphics.lerp(Color(0xFFF1F3F5), Color(0xFFD5DAE0), i / steps.toFloat()) }
                val floorLine = Stroke(1.dp.toPx())
                val topFace = Brush.verticalGradient(listOf(Color.White, Color(0xFFFBFBFC), Color(0xFFF2F4F6)), endY = faceSize.height)
                val sheen = Brush.radialGradient(listOf(Color.White, Color.White.copy(alpha = 0f)), center = Offset(size.width * 0.35f, 0f), radius = size.width * 0.9f)
                val bevel = Brush.verticalGradient(listOf(Color.White, Color.White.copy(alpha = 0.6f), Color(0xFFDCE0E5)), endY = faceSize.height)
                val bevelLine = Stroke(2.5.dp.toPx())
                onDrawBehind {
                    // the white side: the face pushed down one pixel at a time, lighter at the top
                    sides.forEach { (top, side) -> translate(top = top) { drawPath(face, side) } }
                    // a thin darker line where the side meets the floor
                    translate(top = d) { drawPath(face, Color(0xFFC9CED5), style = floorLine) }
                    // the top face: pearl white
                    drawPath(face, topFace)
                    drawPath(face, sheen)
                    // bevel: bright on the upper edge, soft shade on the lower edge
                    drawPath(face, bevel, style = bevelLine)
                }
            },
    )
}

/** The small two-colour title icons of the four CEO tiles (black body, lime detail), as in the owner's image. */
enum class TileGlyph { Investment, Warehouse, Website, Office }

@Composable
fun TileGlyphIcon(glyph: TileGlyph, modifier: Modifier = Modifier) {
    val green = Color(0xFF7CC417)
    Canvas(modifier) {
        val w = size.width
        val h = size.height
        fun rr(x: Float, y: Float, rw: Float, rh: Float, color: Color, r: Float = w * 0.05f) =
            drawRoundRect(color, Offset(x * w, y * h), Size(rw * w, rh * h), androidx.compose.ui.geometry.CornerRadius(r))
        when (glyph) {
            TileGlyph.Investment -> {
                // three rising bars and a green arrow going up
                rr(0.04f, 0.66f, 0.24f, 0.30f, Ims.Ink)
                rr(0.36f, 0.52f, 0.24f, 0.44f, Ims.Ink)
                rr(0.68f, 0.36f, 0.24f, 0.60f, Ims.Ink)
                val line = Path().apply {
                    moveTo(0.04f * w, 0.50f * h); lineTo(0.36f * w, 0.28f * h); lineTo(0.54f * w, 0.36f * h); lineTo(0.82f * w, 0.12f * h)
                }
                drawPath(line, green, style = Stroke(w * 0.09f, cap = androidx.compose.ui.graphics.StrokeCap.Round, join = androidx.compose.ui.graphics.StrokeJoin.Round))
                drawPath(Path().apply { moveTo(0.98f * w, 0.0f); lineTo(0.96f * w, 0.30f * h); lineTo(0.68f * w, 0.04f * h); close() }, green)
            }
            TileGlyph.Warehouse -> {
                // house with a pitched roof and a lime roll-up door
                drawPath(Path().apply {
                    moveTo(0.5f * w, 0.04f * h); lineTo(0.99f * w, 0.44f * h); lineTo(0.88f * w, 0.44f * h); lineTo(0.88f * w, 0.96f * h)
                    lineTo(0.12f * w, 0.96f * h); lineTo(0.12f * w, 0.44f * h); lineTo(0.01f * w, 0.44f * h); close()
                }, Ims.Ink)
                rr(0.29f, 0.50f, 0.42f, 0.46f, Ims.Lime, w * 0.02f)
                rr(0.36f, 0.58f, 0.28f, 0.07f, Ims.Ink, w * 0.01f)
                rr(0.36f, 0.72f, 0.28f, 0.07f, Ims.Ink, w * 0.01f)
            }
            TileGlyph.Website -> {
                // shop front: awning, body, two lime windows
                drawPath(Path().apply {
                    moveTo(0.14f * w, 0.06f * h); lineTo(0.86f * w, 0.06f * h); lineTo(0.98f * w, 0.36f * h); lineTo(0.02f * w, 0.36f * h); close()
                }, Ims.Ink)
                rr(0.08f, 0.40f, 0.84f, 0.56f, Ims.Ink)
                rr(0.18f, 0.52f, 0.26f, 0.26f, Ims.Lime, w * 0.02f)
                rr(0.56f, 0.52f, 0.26f, 0.26f, Ims.Lime, w * 0.02f)
            }
            TileGlyph.Office -> {
                // a ticked box and three list lines
                rr(0.0f, 0.18f, 0.50f, 0.64f, Ims.Ink, w * 0.06f)
                drawPath(Path().apply { moveTo(0.10f * w, 0.50f * h); lineTo(0.22f * w, 0.64f * h); lineTo(0.42f * w, 0.34f * h) }, Ims.Lime,
                    style = Stroke(w * 0.08f, cap = androidx.compose.ui.graphics.StrokeCap.Round, join = androidx.compose.ui.graphics.StrokeJoin.Round))
                listOf(0.28f, 0.47f, 0.66f).forEach { y -> rr(0.60f, y, 0.40f, 0.08f, Ims.Ink, w * 0.02f) }
            }
        }
    }
}

/**
 * One big CEO tile, laid out like the owner's image (`references/ceo-four-tiles-final.png`):
 * the two-colour title icon and title on the side away from the hub, the big 3D art in the
 * middle, the status pill(s) centred under it. [plateFrom] (0..1) is where the raised plate
 * starts: the top row's plate starts lower, so the title floats above it and the art stands
 * half out of it; the bottom row's plate holds everything. The plate's hub corner has a round
 * recess of [hubRadius] for the hub ([gapX] / [gapY] = half the gaps between the tiles).
 */
@Composable
fun CommandTile(
    title: String,
    glyph: TileGlyph,
    illustration: ImageVector,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    art: String? = null,
    awayFromHub: Alignment.Horizontal = Alignment.CenterHorizontally,
    hubCorner: Int = -1,
    hubRadius: Dp = 0.dp,
    gapX: Dp = 0.dp,
    gapY: Dp = 0.dp,
    artShare: Float = 0.7f,
    plateFrom: Float = 0f,
    status: @Composable () -> Unit,
) {
    val shape = remember(hubCorner, hubRadius, gapX, gapY) { HubTileShape(hubCorner, hubRadius, gapX, gapY) }
    BoxWithConstraints(modifier.pressable(onClick)) {
        val plateTop = maxHeight * plateFrom
        Slab3D(shape, Modifier.fillMaxSize().padding(top = plateTop), depth = 12.dp)
        val artSize = maxWidth * artShare
        Column(
            // Top row: the pill sits well above the plate's lower edge, clear of the hub (as in the image).
            Modifier.fillMaxSize().padding(top = if (plateFrom > 0f) 2.dp else 20.dp, bottom = if (plateFrom > 0f) 50.dp else 26.dp, start = 12.dp, end = 12.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Row(Modifier.align(awayFromHub), verticalAlignment = Alignment.CenterVertically) {
                TileGlyphIcon(glyph, Modifier.size(24.dp))
                Spacer(Modifier.width(7.dp))
                Text(title, fontSize = 17.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            // The art fills what is left between the title and the pill, up to [artShare] of the width,
            // so the title and the pills always keep their full size.
            BoxWithConstraints(Modifier.weight(1f).fillMaxWidth(), contentAlignment = Alignment.Center) {
                IllustrationPuck(illustration, size = min(artSize.value, maxHeight.value).dp / 1.18f, art = art)
            }
            Box(Modifier.fillMaxWidth().padding(top = 4.dp), contentAlignment = Alignment.Center) { status() }
        }
    }
}

/**
 * The centre "Business Command" button, drawn as a raised glossy dome: a soft shadow,
 * a glowing lime rim under it, a pearl-white dome with a highlight, and a 3D crown.
 */
@Composable
fun CommandHub(line1: String, line2: String, modifier: Modifier = Modifier, size: Dp = 128.dp, onClick: () -> Unit = {}) {
    val domeShare = 0.36f
    Box(modifier.size(size), contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize()) {
            val c = center
            val r = this.size.minDimension * domeShare
            // a soft lime light spilling out under the dome (no solid green ring: the dome is pure white)
            drawOval(
                Brush.radialGradient(listOf(Ims.Lime.copy(alpha = 0.55f), Ims.Lime.copy(alpha = 0.12f), Color.Transparent), center = Offset(c.x, c.y + r * 0.62f), radius = r * 1.05f),
                topLeft = Offset(c.x - r * 1.15f, c.y + r * 0.05f), size = Size(r * 2.3f, r * 1.25f),
            )
            // soft grey drop shadow
            drawCircle(
                Brush.radialGradient(listOf(Color(0xFF2A3340).copy(alpha = 0.22f), Color.Transparent), center = Offset(c.x, c.y + r * 0.22f), radius = r * 1.28f),
                radius = r * 1.28f, center = Offset(c.x, c.y + r * 0.22f),
            )
            // the thin glowing lime line along the lower edge
            drawCircle(
                Brush.verticalGradient(listOf(Color.Transparent, Ims.LimeBright.copy(alpha = 0.9f), Ims.Lime), startY = c.y + r * 0.35f, endY = c.y + r * 1.04f),
                radius = r * 1.025f, center = Offset(c.x, c.y + r * 0.04f),
            )
            // the pure white dome, only a whisper of grey at its rim
            drawCircle(
                Brush.radialGradient(
                    listOf(Color.White, Color.White, Color(0xFFF4F5F6), Color(0xFFE6E9EC)),
                    center = Offset(c.x - r * 0.15f, c.y - r * 0.30f), radius = r * 1.45f,
                ),
                radius = r, center = c,
            )
            // glossy highlight on top
            drawOval(
                Brush.verticalGradient(listOf(Color.White, Color.White.copy(alpha = 0f)), startY = c.y - r * 0.95f, endY = c.y - r * 0.30f),
                topLeft = Offset(c.x - r * 0.62f, c.y - r * 0.95f), size = Size(r * 1.24f, r * 0.65f),
            )
            drawCircle(Color.White, radius = r, center = c, style = Stroke(1.5.dp.toPx()))
        }
        val dome = size * (domeShare * 2f)
        Box(Modifier.size(dome).clip(CircleShape).pressable(onClick), contentAlignment = Alignment.Center) {
            val hubText = if (size < 140.dp) 12.sp else if (size < 170.dp) 14.sp else 15.sp
            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Crown(Modifier.size(width = dome * 0.34f, height = dome * 0.24f))
                Spacer(Modifier.height(3.dp))
                Text(line1, fontWeight = FontWeight.ExtraBold, fontSize = hubText, color = Ims.Ink, textAlign = TextAlign.Center, lineHeight = hubText * 1.1f, maxLines = 1)
                Text(line2, fontWeight = FontWeight.ExtraBold, fontSize = hubText, color = Ims.Ink, textAlign = TextAlign.Center, lineHeight = hubText * 1.1f, maxLines = 1)
            }
        }
    }
}

/** A 3D lime crown: shaded body, balls on the points, a darker band and a highlight. */
@Composable
fun Crown(modifier: Modifier = Modifier) {
    Canvas(modifier) {
        val w = size.width
        val h = size.height
        val ball = w * 0.075f
        val body = Path().apply {
            moveTo(w * 0.10f, h * 0.78f)
            lineTo(w * 0.04f, h * 0.22f)
            lineTo(w * 0.31f, h * 0.48f)
            lineTo(w * 0.50f, h * 0.10f)
            lineTo(w * 0.69f, h * 0.48f)
            lineTo(w * 0.96f, h * 0.22f)
            lineTo(w * 0.90f, h * 0.78f)
            close()
        }
        // shadow
        drawOval(Ims.Shadow.copy(alpha = 0.18f), topLeft = Offset(w * 0.08f, h * 0.88f), size = Size(w * 0.84f, h * 0.12f))
        drawPath(body, Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime, Ims.LimeDeep), startY = 0f, endY = h * 0.8f))
        // left half a little darker: light comes from the right top
        drawPath(body, Brush.horizontalGradient(listOf(Ims.Shadow.copy(alpha = 0.12f), Color.Transparent), startX = 0f, endX = w * 0.5f))
        listOf(Offset(w * 0.04f, h * 0.20f), Offset(w * 0.50f, h * 0.08f), Offset(w * 0.96f, h * 0.20f)).forEach { p ->
            drawCircle(Brush.radialGradient(listOf(Ims.LimeBright, Ims.LimeDeep), center = Offset(p.x - ball * 0.3f, p.y - ball * 0.3f), radius = ball * 1.4f), radius = ball, center = p)
        }
        // band
        drawRoundRect(
            Brush.verticalGradient(listOf(Ims.Lime, Ims.LimeDeep), startY = h * 0.74f, endY = h * 0.92f),
            topLeft = Offset(w * 0.09f, h * 0.74f), size = Size(w * 0.82f, h * 0.17f),
            cornerRadius = androidx.compose.ui.geometry.CornerRadius(h * 0.05f),
        )
        // highlight
        drawLine(Color.White.copy(alpha = 0.7f), Offset(w * 0.16f, h * 0.77f), Offset(w * 0.84f, h * 0.77f), strokeWidth = h * 0.03f)
    }
}

/**
 * Glowing lime light in the gaps between the tiles, brightest at the hub and fading
 * outwards (the reference has no hard lines).
 */
@Composable
fun HubConnectors(modifier: Modifier = Modifier, hubSize: Dp = 128.dp) {
    Canvas(modifier) {
        val cx = size.width / 2f
        val cy = size.height / 2f
        val reach = hubSize.toPx() * 0.95f
        listOf(12.dp.toPx() to 0.30f, 5.dp.toPx() to 0.55f, 2.dp.toPx() to 1f).forEach { (wdt, alpha) ->
            val lime = Ims.Lime.copy(alpha = alpha)
            drawLine(
                Brush.horizontalGradient(listOf(Color.Transparent, lime, lime, Color.Transparent), startX = cx - reach, endX = cx + reach),
                Offset(cx - reach, cy), Offset(cx + reach, cy), strokeWidth = wdt, cap = androidx.compose.ui.graphics.StrokeCap.Round,
            )
        }
    }
}

/** White raised card (a lower Plate3D) used for summary rows and list rows. */
@Composable
fun SoftCard(modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    if (LocalFinLook.current) return FinLookPanel(modifier, content)
    if (LocalStaffLook.current) return StaffLookPanel(modifier, content)
    Plate3D(
        RoundedCornerShape(26.dp), modifier,
        depth = 5.dp, elevation = 12.dp, contentPadding = PaddingValues(18.dp), content = content,
    )
}

/** Small "SAMPLE DATA" tag shown on screens filled from the debug sample, never in release. */
@Composable
fun SampleBadge(text: String) {
    if (LocalFinLook.current) return FinLookSampleBadge(text)
    if (LocalStaffLook.current) return StaffLookSampleBadge(text)
    Box(
        Modifier.clip(CircleShape).background(Ims.AmberSoft).padding(horizontal = 10.dp, vertical = 3.dp),
    ) {
        Text(text, fontSize = 11.sp, fontWeight = FontWeight.Bold, color = Ims.Ink)
    }
}

/** Bar-chart glyph used in "Business Health". */
@Composable
fun HealthBars(modifier: Modifier = Modifier) {
    Canvas(modifier) {
        val n = 4
        val gap = size.width * 0.08f
        val bw = (size.width - gap * (n - 1)) / n
        repeat(n) { i ->
            val bh = size.height * (0.4f + 0.2f * i)
            drawRoundRect(
                Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime)),
                topLeft = Offset(i * (bw + gap), size.height - bh),
                size = Size(bw, bh),
                cornerRadius = androidx.compose.ui.geometry.CornerRadius(bw / 3f),
            )
        }
    }
}
