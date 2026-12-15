package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.MutableTransitionState
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleIn
import androidx.compose.animation.scaleOut
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.scale
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.graphics.vector.addPathNodes
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.ui.theme.Ims
import kotlin.math.abs

/*
 * The Executive Command Center's bottom bar (owner 2026-12-14, the "More Options" image:
 * docs/mobile-app/references/ceo-more-options-reference.jpg). A floating frosted capsule tray holds
 * round white buttons with thin line icons; the active tab is a solid dark circle with a lime icon.
 * Our colours, the image's shape. CEO only: the Manager portal keeps GlassBottomBar, Staff its
 * StaffPillNav, the Investor FinBottomBar.
 *
 * Motion (light, never heavy): the dark circle slides from tab to tab on a soft spring; each icon
 * turns lime as the circle reaches it (and back to ink as it leaves); a pressed button shrinks a
 * little and springs back; a count bubble pops in.
 */

private val NavButton = 58.dp
private val NavActive = 64.dp
private val NavGap = 6.dp
private val NavTrayPad = 5.dp
private val NavPuckShadow = Color(0xFF1B2A00)

/** CEO bottom bar: no words under the icons, but every button reads its tab name out (contentDescription). */
@Composable
fun CeoNavBar(tabs: List<GlassTab>, current: String?, onSelect: (String) -> Unit, modifier: Modifier = Modifier) {
    if (tabs.isEmpty()) return
    val index = tabs.indexOfFirst { it.route == current }
    val slot = NavButton + NavGap
    // Where the dark circle is, in slots (0 = first tab): springs from the old tab to the new one.
    val puck by animateFloatAsState(
        index.coerceAtLeast(0).toFloat(),
        spring(dampingRatio = 0.78f, stiffness = Spring.StiffnessMediumLow),
        label = "ceoNavPuck",
    )
    val sources = remember(tabs.size) { List(tabs.size) { MutableInteractionSource() } }
    val scales = sources.mapIndexed { i, source ->
        val pressed by source.collectIsPressedAsState()
        animateFloatAsState(if (pressed) 0.92f else 1f, spring(dampingRatio = 0.5f, stiffness = 600f), label = "ceoNavPress$i").value
    }

    Box(modifier.fillMaxWidth().navigationBarsPadding().padding(bottom = 12.dp), contentAlignment = Alignment.Center) {
        Box {
            // The frosted tray: soft pearl (opaque, so text scrolling under it never shows through), white rim, feather shadow.
            Box(
                Modifier
                    .matchParentSize()
                    .shadow(22.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.30f), spotColor = Soft.Shadow.copy(alpha = 0.26f))
                    .background(Brush.verticalGradient(listOf(Color(0xFFF5F7F2), Color(0xFFE8EBE4))), CircleShape)
                    .border(1.dp, Color.White, CircleShape),
            )
            // The white buttons (under the dark circle, so it covers the active one).
            Row(Modifier.padding(NavTrayPad), horizontalArrangement = Arrangement.spacedBy(NavGap)) {
                tabs.indices.forEach { i ->
                    Box(
                        Modifier
                            .size(NavButton)
                            .scale(scales[i])
                            .shadow(5.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.18f), spotColor = Soft.Shadow.copy(alpha = 0.14f))
                            .background(Brush.verticalGradient(listOf(Color.White, Color(0xFFF9FAF7))), CircleShape)
                            .border(1.dp, Color(0xFFE6E9E2), CircleShape),
                    )
                }
            }
            // The dark active circle, a little larger than the white ones, sliding between them.
            if (index >= 0) {
                val grow = (NavActive - NavButton) / 2
                Box(
                    Modifier
                        .offset {
                            IntOffset(
                                (NavTrayPad - grow + slot * puck).roundToPx(),
                                (NavTrayPad - grow).roundToPx(),
                            )
                        }
                        .size(NavActive)
                        .scale(scales[index])
                        .shadow(14.dp, CircleShape, ambientColor = NavPuckShadow, spotColor = NavPuckShadow)
                        .background(Brush.verticalGradient(listOf(Color(0xFF3A3E35), Soft.ActivePill)), CircleShape)
                        .drawBehind {
                            // a faint liquid-glass sheen on the upper left
                            drawCircle(
                                Brush.radialGradient(
                                    listOf(Color.White.copy(alpha = 0.10f), Color.Transparent),
                                    center = Offset(size.width * 0.32f, size.height * 0.22f),
                                    radius = size.width * 0.55f,
                                ),
                            )
                        },
                )
            }
            // Icons, counts and the touch targets on top.
            Row(Modifier.padding(NavTrayPad).selectableGroup(), horizontalArrangement = Arrangement.spacedBy(NavGap)) {
                tabs.forEachIndexed { i, tab ->
                    val active = i == index
                    // 1 while the dark circle sits on this button, 0 once it is a slot away.
                    val cover = smooth((1f - abs(puck - i)).coerceIn(0f, 1f))
                    Box(
                        Modifier
                            .size(NavButton)
                            .scale(scales[i])
                            .selectable(
                                selected = active,
                                interactionSource = sources[i],
                                indication = null,
                                role = Role.Tab,
                                onClick = { if (!active) onSelect(tab.route) },
                            ),
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(
                            if (cover > 0.5f) activeIcon(tab.icon) else tab.icon,
                            contentDescription = tab.label,
                            tint = lerp(Ims.Ink.copy(alpha = 0.82f), Ims.Lime, cover),
                            modifier = Modifier.size(23.dp),
                        )
                        NavBadge(tab.badge, tab.badge > 0 && cover < 0.5f, Modifier.align(Alignment.TopEnd).offset(x = 2.dp, y = (-1).dp))
                    }
                }
            }
        }
    }
}

/** The count bubble on a button's top-right: lime with ink digits (Bangla digits in Bangla), "9+" over nine; pops in. */
@Composable
private fun NavBadge(count: Int, visible: Boolean, modifier: Modifier) {
    val shown = remember { MutableTransitionState(false) }
    shown.targetState = visible
    // keep the last count while the bubble shrinks away, so it never shows a 0
    val last = remember { mutableIntStateOf(count) }
    if (count > 0) last.intValue = count
    AnimatedVisibility(
        visibleState = shown,
        modifier = modifier,
        enter = scaleIn(spring(dampingRatio = 0.5f, stiffness = Spring.StiffnessMedium), initialScale = 0.3f) + fadeIn(),
        exit = scaleOut(targetScale = 0.3f) + fadeOut(),
    ) {
        Box(
            Modifier
                .size(19.dp)
                .background(Ims.Lime, CircleShape)
                .border(2.dp, Color.White, CircleShape),
            contentAlignment = Alignment.Center,
        ) {
            Text(
                Money.digits(if (last.intValue > 9) "9+" else last.intValue.toString()),
                fontSize = 9.sp, lineHeight = 9.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink,
            )
        }
    }
}

/** Eases the cover amount so an icon only turns lime once the circle is mostly over it. */
private fun smooth(x: Float): Float {
    val t = ((x - 0.25f) / 0.6f).coerceIn(0f, 1f)
    return t * t * (3f - 2f * t)
}

/** The icon drawn on the dark circle: the More grid gets its top-left square filled, as in the image. */
private fun activeIcon(icon: ImageVector): ImageVector = if (icon === CeoLine.NavMore) NavMoreActive else icon

/** CeoLine.NavMore with the top-left rounded square filled in. */
private val NavMoreActive: ImageVector by lazy {
    val square = { x: Float, y: Float ->
        // a 7-unit rounded square with its top-left corner at (x, y), the same shape as Hugeicons' DashboardSquare01
        "M${x} ${y + 3.5f}C${x} ${y + 2.57f} ${x} ${y + 2.1f} ${x + 0.12f} ${y + 1.73f}" +
            "C${x + 0.37f} ${y + 0.97f} ${x + 0.97f} ${y + 0.37f} ${x + 1.73f} ${y + 0.12f}" +
            "C${x + 2.1f} ${y} ${x + 2.57f} ${y} ${x + 3.5f} ${y}" +
            "C${x + 4.43f} ${y} ${x + 4.9f} ${y} ${x + 5.27f} ${y + 0.12f}" +
            "C${x + 6.03f} ${y + 0.37f} ${x + 6.63f} ${y + 0.97f} ${x + 6.88f} ${y + 1.73f}" +
            "C${x + 7f} ${y + 2.1f} ${x + 7f} ${y + 2.57f} ${x + 7f} ${y + 3.5f}" +
            "C${x + 7f} ${y + 4.43f} ${x + 7f} ${y + 4.9f} ${x + 6.88f} ${y + 5.27f}" +
            "C${x + 6.63f} ${y + 6.03f} ${x + 6.03f} ${y + 6.63f} ${x + 5.27f} ${y + 6.88f}" +
            "C${x + 4.9f} ${y + 7f} ${x + 4.43f} ${y + 7f} ${x + 3.5f} ${y + 7f}" +
            "C${x + 2.57f} ${y + 7f} ${x + 2.1f} ${y + 7f} ${x + 1.73f} ${y + 6.88f}" +
            "C${x + 0.97f} ${y + 6.63f} ${x + 0.37f} ${y + 6.03f} ${x + 0.12f} ${y + 5.27f}" +
            "C${x} ${y + 4.9f} ${x} ${y + 4.43f} ${x} ${y + 3.5f}Z"
    }
    val b = ImageVector.Builder("Ceo.NavMoreActive", 24.dp, 24.dp, 24f, 24f)
    listOf(3f to 3f, 14f to 3f, 3f to 14f, 14f to 14f).forEachIndexed { i, (x, y) ->
        b.addPath(
            addPathNodes(square(x, y)),
            fill = if (i == 0) SolidColor(Color.Black) else null,
            stroke = SolidColor(Color.Black), strokeLineWidth = CEO_STROKE,
            strokeLineCap = StrokeCap.Butt, strokeLineJoin = StrokeJoin.Round,
        )
    }
    b.build()
}
