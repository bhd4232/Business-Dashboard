package com.zamzamint.ims.ui.components

import com.zamzamint.ims.ui.investor.FinLookBackground
import com.zamzamint.ims.ui.investor.FinLookHeader
import com.zamzamint.ims.ui.investor.FinLookInkButton
import com.zamzamint.ims.ui.investor.FinLookPanel
import com.zamzamint.ims.ui.investor.FinLookPuck
import com.zamzamint.ims.ui.investor.FinLookSampleBadge
import com.zamzamint.ims.ui.investor.FinLookStatusPill
import com.zamzamint.ims.ui.investor.LocalFinLook
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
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
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.ui.theme.Ims
import kotlin.math.min
import com.zamzamint.ims.ui.staff.StaffLookBackground
import com.zamzamint.ims.ui.staff.StaffLookPanel
import com.zamzamint.ims.ui.staff.StaffLookPuck
import com.zamzamint.ims.ui.staff.StaffLookHeader
import com.zamzamint.ims.ui.staff.StaffLookSampleBadge
import com.zamzamint.ims.ui.staff.StaffLookStatusPill
import com.zamzamint.ims.ui.components.LocalStaffLook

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
    Box(
        modifier
            .fillMaxSize()
            .background(Ims.Background)
            .drawBehind {
                drawCircle(
                    Brush.radialGradient(
                        listOf(Ims.Lime.copy(alpha = 0.22f), Color.Transparent),
                        center = Offset(0f, 0f), radius = size.width * 0.75f,
                    ),
                    radius = size.width * 0.75f, center = Offset(0f, 0f),
                )
                drawCircle(
                    Brush.radialGradient(
                        listOf(Ims.Lime.copy(alpha = 0.16f), Color.Transparent),
                        center = Offset(size.width, size.height), radius = size.width * 0.8f,
                    ),
                    radius = size.width * 0.8f, center = Offset(size.width, size.height),
                )
            },
        content = content,
    )
}

/** Scales down a little while pressed: makes every card feel touchable. */
@Composable
fun Modifier.pressable(onClick: () -> Unit): Modifier {
    val source = remember { MutableInteractionSource() }
    val pressed by source.collectIsPressedAsState()
    val s by animateFloatAsState(if (pressed) 0.96f else 1f, spring(dampingRatio = 0.55f, stiffness = 500f), label = "press")
    return this
        .scale(s)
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
                Icon(Icons.Rounded.Person, contentDescription = profileLabel, tint = Ims.Ink, modifier = Modifier.size(28.dp))
            }
        }
        Box(Modifier.padding(horizontal = 14.dp).width(1.5.dp).height(40.dp).background(Ims.Outline))
        Column(Modifier.weight(1f)) {
            Text(title, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, maxLines = 2)
            Text(subtitle, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        }
        IconButton(onClick = onSettings) {
            Icon(Icons.Rounded.Settings, contentDescription = settingsLabel, tint = Ims.Ink, modifier = Modifier.size(28.dp))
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
            .padding(start = 16.dp, end = 4.dp, top = 4.dp, bottom = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(text, color = if (on) Ims.Lime else Ims.Surface, fontWeight = FontWeight.Bold, fontSize = 14.sp)
        Spacer(Modifier.width(10.dp))
        Box(
            Modifier.width(46.dp).height(26.dp).clip(CircleShape).background(if (on) Ims.Lime else Ims.InkSoft).padding(3.dp),
            contentAlignment = if (on) Alignment.CenterEnd else Alignment.CenterStart,
        ) {
            Box(Modifier.size(20.dp).clip(CircleShape).background(Ims.Surface))
        }
    }
}

/** The main call to action: black pill, lime text, chevron. */
@Composable
fun InkButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true, compact: Boolean = false) {
    if (LocalFinLook.current) return FinLookInkButton(text, onClick, modifier, enabled)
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
            .then(if (enabled) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = if (compact) 14.dp else 22.dp, vertical = if (compact) 12.dp else 15.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        Text(
            text, color = if (enabled) Ims.Lime else Ims.TextMuted, style = MaterialTheme.typography.labelLarge,
            fontSize = if (compact) 15.sp else 16.sp, maxLines = 1,
        )
        Spacer(Modifier.width(if (compact) 4.dp else 8.dp))
        Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = if (enabled) Ims.Lime else Ims.TextMuted)
    }
}

/**
 * The drawable id of a 3D illustration (`res/drawable-nodpi/ill_*.webp`, names in
 * docs/mobile-app/IMAGE-PROMPTS.md), or 0 while that file is not in the app yet.
 * Looked up by name so each image appears as soon as its file is added, with no code change;
 * `res/raw/keep_illustrations.xml` keeps them from being stripped in release builds.
 */
@Composable
fun illustrationId(art: String?): Int {
    if (LocalFinLook.current) return 0
    if (LocalStaffLook.current) return 0
    val context = LocalContext.current
    return remember(art) {
        @Suppress("DiscouragedApi")
        if (art == null) 0 else context.resources.getIdentifier(art, "drawable", context.packageName)
    }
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
    if (id != 0) {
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

/**
 * One big octagon tile: title row, illustration, status line.
 * [hubCorner] (0 top-left, 1 top-right, 2 bottom-right, 3 bottom-left) is cut deeper so the
 * round hub nests in it; [awayFromHub] pushes the title and the status to the outer side.
 * The illustration takes [artShare] of the tile's width, big as in the reference.
 */
@Composable
fun CommandTile(
    title: String,
    titleIcon: ImageVector,
    illustration: ImageVector,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    art: String? = null,
    awayFromHub: Alignment.Horizontal = Alignment.CenterHorizontally,
    hubCorner: Int = -1,
    hubCut: Dp = 34.dp,
    artShare: Float = 0.6f,
    status: @Composable () -> Unit,
) {
    val cut = 34.dp
    val shape = remember(hubCorner, hubCut) {
        CutOctagonShape(
            tl = if (hubCorner == 0) hubCut else cut,
            tr = if (hubCorner == 1) hubCut else cut,
            br = if (hubCorner == 2) hubCut else cut,
            bl = if (hubCorner == 3) hubCut else cut,
        )
    }
    Plate3D(shape, modifier.pressable(onClick)) {
        BoxWithConstraints(Modifier.fillMaxSize()) {
            val artSize = maxWidth * artShare
            Column(
                Modifier.fillMaxSize().padding(top = 14.dp, bottom = 10.dp, start = 12.dp, end = 12.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.SpaceBetween,
            ) {
                Row(Modifier.align(awayFromHub), verticalAlignment = Alignment.CenterVertically) {
                    Icon(titleIcon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(22.dp))
                    Spacer(Modifier.width(6.dp))
                    Text(title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                IllustrationPuck(illustration, size = artSize / 1.18f, art = art)
                Box(Modifier.align(awayFromHub)) { status() }
            }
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
            // lime glow around and under the dome
            drawCircle(
                Brush.radialGradient(listOf(Ims.Lime.copy(alpha = 0.75f), Ims.Lime.copy(alpha = 0.25f), Color.Transparent), center = Offset(c.x, c.y + r * 0.2f), radius = this.size.minDimension / 2f),
                radius = this.size.minDimension / 2f, center = Offset(c.x, c.y + r * 0.2f),
            )
            // soft shadow under the dome
            drawCircle(
                Brush.radialGradient(listOf(Ims.Shadow.copy(alpha = 0.35f), Color.Transparent), center = Offset(c.x, c.y + r * 0.32f), radius = r * 1.25f),
                radius = r * 1.25f, center = Offset(c.x, c.y + r * 0.32f),
            )
            // glowing lime rim the dome stands on
            drawCircle(
                Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime, Ims.LimeDeep), startY = c.y - r, endY = c.y + r * 1.2f),
                radius = r * 1.07f, center = Offset(c.x, c.y + r * 0.11f),
            )
            // the pearl-white dome
            drawCircle(
                Brush.radialGradient(
                    listOf(Color.White, Color(0xFFF5F7F2), Color(0xFFDCE1D5)),
                    center = Offset(c.x - r * 0.25f, c.y - r * 0.45f), radius = r * 1.65f,
                ),
                radius = r, center = c,
            )
            // shade on the lower part of the dome
            drawCircle(
                Brush.verticalGradient(listOf(Color.Transparent, Ims.Shadow.copy(alpha = 0.10f)), startY = c.y + r * 0.2f, endY = c.y + r),
                radius = r, center = c,
            )
            // glossy highlight on top
            drawOval(
                Brush.verticalGradient(listOf(Color.White.copy(alpha = 0.95f), Color.White.copy(alpha = 0f)), startY = c.y - r * 0.92f, endY = c.y - r * 0.35f),
                topLeft = Offset(c.x - r * 0.58f, c.y - r * 0.92f), size = Size(r * 1.16f, r * 0.6f),
            )
            drawCircle(Color.White.copy(alpha = 0.9f), radius = r, center = c, style = Stroke(1.2.dp.toPx()))
        }
        val dome = size * (domeShare * 2f)
        Box(Modifier.size(dome).clip(CircleShape).pressable(onClick), contentAlignment = Alignment.Center) {
            val hubText = if (size < 140.dp) 12.sp else 14.sp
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
