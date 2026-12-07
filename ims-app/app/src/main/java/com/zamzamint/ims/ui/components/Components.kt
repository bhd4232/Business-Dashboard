package com.zamzamint.ims.ui.components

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
) {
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
            Icon(Icons.Rounded.Person, contentDescription = profileLabel, tint = Ims.Ink, modifier = Modifier.size(28.dp))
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
    val (bg, dotColor) = when (tone) {
        PillTone.Lime -> Ims.Lime to Ims.Green
        PillTone.Amber -> Ims.AmberSoft to Ims.Amber
        PillTone.Red -> Ims.RedSoft to Ims.Red
        PillTone.Neutral -> Ims.SurfaceDim to Ims.TextMuted
    }
    Row(
        Modifier
            .shadow(if (tone == PillTone.Lime) 8.dp else 0.dp, CircleShape, ambientColor = Ims.Lime, spotColor = Ims.Lime)
            .clip(CircleShape)
            .background(bg)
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
            .clip(CircleShape)
            .background(Ims.Ink)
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
fun InkButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true) {
    Row(
        modifier
            .shadow(14.dp, CircleShape, ambientColor = Ims.Shadow, spotColor = Ims.Shadow)
            .clip(CircleShape)
            .background(Brush.verticalGradient(listOf(Ims.InkSoft, Ims.Ink)))
            .border(1.dp, Ims.Lime.copy(alpha = 0.25f), CircleShape)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = 22.dp, vertical = 15.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        Text(text, color = if (enabled) Ims.Lime else Ims.TextMuted, style = MaterialTheme.typography.labelLarge)
        Spacer(Modifier.width(8.dp))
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
 * One big octagon tile: title row, illustration, status line.
 * [awayFromHub] pushes the title and the status to the tile's outer side, so the
 * round centre hub never covers them on a narrow (360 dp) phone.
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
    illustrationSize: Dp = 78.dp,
    status: @Composable () -> Unit,
) {
    val shape = remember { RoundedOctagonShape() }
    Box(
        modifier
            .pressable(onClick)
            .shadow(18.dp, shape, ambientColor = Ims.Shadow.copy(alpha = 0.5f), spotColor = Ims.Shadow.copy(alpha = 0.35f))
            .clip(shape)
            .background(Brush.verticalGradient(listOf(Ims.Surface, Color(0xFFF7F8F4))))
            .border(1.dp, Ims.Outline, shape),
    ) {
        Column(
            Modifier.fillMaxSize().padding(vertical = 16.dp, horizontal = 10.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.SpaceBetween,
        ) {
            Row(Modifier.align(awayFromHub).padding(horizontal = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                Icon(titleIcon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(24.dp))
                Spacer(Modifier.width(6.dp))
                Text(title, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            IllustrationPuck(illustration, size = illustrationSize, art = art)
            Box(Modifier.align(awayFromHub).padding(horizontal = 2.dp)) { status() }
        }
    }
}

/** The round centre hub with a lime glow ring and a crown. */
@Composable
fun CommandHub(line1: String, line2: String, modifier: Modifier = Modifier, size: Dp = 128.dp, onClick: () -> Unit = {}) {
    Box(modifier.size(size), contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize()) {
            drawCircle(Brush.radialGradient(listOf(Ims.Lime.copy(alpha = 0.55f), Color.Transparent)), radius = this.size.minDimension / 2f)
        }
        Box(
            Modifier
                .size(size * 0.875f)
                .shadow(14.dp, CircleShape, ambientColor = Ims.Shadow, spotColor = Ims.Shadow)
                .clip(CircleShape)
                .background(Brush.verticalGradient(listOf(Ims.Surface, Ims.SurfaceDim)))
                .border(3.dp, Brush.verticalGradient(listOf(Ims.Surface, Ims.Lime)), CircleShape)
                .pressable(onClick),
            contentAlignment = Alignment.Center,
        ) {
            val hubText = if (size < 120.dp) 12.sp else 14.sp
            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Crown(Modifier.size(width = 34.dp, height = 24.dp))
                Spacer(Modifier.height(4.dp))
                Text(line1, fontWeight = FontWeight.ExtraBold, fontSize = hubText, color = Ims.Ink, textAlign = TextAlign.Center, lineHeight = hubText * 1.08f, maxLines = 1)
                Text(line2, fontWeight = FontWeight.ExtraBold, fontSize = hubText, color = Ims.Ink, textAlign = TextAlign.Center, lineHeight = hubText * 1.08f, maxLines = 1)
            }
        }
    }
}

@Composable
fun Crown(modifier: Modifier = Modifier) {
    Canvas(modifier) {
        val w = size.width
        val h = size.height
        val p = Path().apply {
            moveTo(w * 0.08f, h * 0.80f)
            lineTo(0f, h * 0.15f)
            lineTo(w * 0.30f, h * 0.45f)
            lineTo(w * 0.50f, 0f)
            lineTo(w * 0.70f, h * 0.45f)
            lineTo(w, h * 0.15f)
            lineTo(w * 0.92f, h * 0.80f)
            close()
        }
        drawPath(p, Brush.verticalGradient(listOf(Ims.LimeBright, Ims.LimeDeep)))
        drawRect(Ims.Lime, topLeft = Offset(w * 0.08f, h * 0.86f), size = Size(w * 0.84f, h * 0.14f))
    }
}

/** Glowing lime connectors drawn behind the 2×2 tile grid, meeting at the hub. */
@Composable
fun HubConnectors(modifier: Modifier = Modifier, ringRadius: Dp = 66.dp) {
    Canvas(modifier) {
        val cx = size.width / 2f
        val cy = size.height / 2f
        val glow = Ims.Lime.copy(alpha = 0.35f)
        listOf(14.dp.toPx() to glow, 3.dp.toPx() to Ims.Lime).forEach { (wdt, col) ->
            drawLine(col, Offset(cx - size.width * 0.3f, cy), Offset(cx + size.width * 0.3f, cy), strokeWidth = wdt)
            drawLine(col, Offset(cx, cy - size.height * 0.25f), Offset(cx, cy + size.height * 0.25f), strokeWidth = wdt)
        }
        drawCircle(Ims.Lime.copy(alpha = 0.5f), radius = ringRadius.toPx(), center = Offset(cx, cy), style = Stroke(2.dp.toPx()))
    }
}

/** White rounded card used for summary rows. */
@Composable
fun SoftCard(modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    val shape = RoundedCornerShape(28.dp)
    Box(
        modifier
            .shadow(16.dp, shape, ambientColor = Ims.Shadow.copy(alpha = 0.4f), spotColor = Ims.Shadow.copy(alpha = 0.3f))
            .clip(shape)
            .background(Ims.Surface)
            .border(1.dp, Ims.Outline, shape)
            .padding(18.dp),
        content = content,
    )
}

/** Small "SAMPLE DATA" tag shown on screens filled from the debug sample, never in release. */
@Composable
fun SampleBadge(text: String) {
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
