package com.zamzamint.ims.ui.components

import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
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
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.scale
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.*
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.investor.LocalFinLook
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.theme.Motion

/*
 * Waiting, made pleasant (owner 2026-12-17: "the delay between pages is natural; turn the loading
 * into an animation"). Instead of a bare spinner on an empty page, the page's own shape appears at
 * once — a summary card, chips and list rows — with a soft light sweeping across it, and the real
 * page fades up into its place (Loadable). Light by design: one shared animation clock, plain
 * shapes, nothing heavy (DESIGN.md §6).
 */

/** The moving light: a soft white band that sweeps left to right every 1.2 s. */
@Composable
fun shimmerBrush(base: Color = Color(0xFFEEF0EA), light: Color = Color(0xFFF9FAF7)): Brush {
    // "Reduce motion" on the device: the same shapes, standing still.
    if (Motion.reduced) return SolidColor(base)
    val t = rememberInfiniteTransition(label = "shimmer")
    val x by t.animateFloat(
        initialValue = -1f, targetValue = 2f,
        animationSpec = infiniteRepeatable(tween(1200, easing = LinearEasing), RepeatMode.Restart),
        label = "shimmerX",
    )
    return Brush.linearGradient(
        colors = listOf(base, light, base),
        start = Offset(x * 600f - 300f, 0f),
        end = Offset(x * 600f + 300f, 260f),
    )
}

/** A shimmering block (a photo or a line that is still coming). */
@Composable
fun ShimmerBox(modifier: Modifier = Modifier, shape: Shape = RoundedCornerShape(0.dp)) {
    val fin = LocalFinLook.current
    val brush = if (fin) shimmerBrush(Color(0x66FFFFFF), Color(0xCCFFFFFF)) else shimmerBrush()
    Box(modifier.clip(shape).background(brush))
}

/**
 * The page's shape while its figures come: a big summary card with three stat tiles, a row of
 * chips and five list rows, all with the moving light. Shown by [com.zamzamint.ims.ui.home.Loadable].
 */
@Composable
fun PageSkeleton(modifier: Modifier = Modifier) {
    val fin = LocalFinLook.current
    val base = if (fin) Color(0x59FFFFFF) else Color(0xFFEEF0EA)
    val light = if (fin) Color(0xD9FFFFFF) else Color(0xFFFAFBF8)
    val brush = shimmerBrush(base, light)
    val card = if (fin) Color(0x40FFFFFF) else Color.White
    val rim = if (fin) Color(0x66FFFFFF) else Color(0xFFF0F1EC)
    val loading = stringResource(R.string.loading_page)
    // A gentle breathing of the whole page, so it feels alive even on a slow line (still with "reduce motion").
    val breath = if (Motion.reduced) 1f else {
        val t = rememberInfiniteTransition(label = "breath")
        t.animateFloat(0.82f, 1f, infiniteRepeatable(tween(900, easing = FastOutSlowInEasing), RepeatMode.Reverse), label = "breathA").value
    }
    Column(
        modifier.fillMaxSize().padding(horizontal = 16.dp, vertical = 8.dp).graphicsLayer { alpha = breath }.semantics { contentDescription = loading },
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        // Summary card.
        Column(
            Modifier.fillMaxWidth().clip(RoundedCornerShape(28.dp)).background(card).border(1.dp, rim, RoundedCornerShape(28.dp)).padding(18.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(44.dp).clip(CircleShape).background(brush))
                Spacer(Modifier.width(12.dp))
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Box(Modifier.width(150.dp).height(22.dp).clip(RoundedCornerShape(11.dp)).background(brush))
                    Box(Modifier.width(96.dp).height(12.dp).clip(RoundedCornerShape(6.dp)).background(brush))
                }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                repeat(3) { Box(Modifier.weight(1f).height(64.dp).clip(RoundedCornerShape(20.dp)).background(brush)) }
            }
        }
        // Chips.
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            listOf(58.dp, 84.dp, 72.dp, 66.dp).forEach { w -> Box(Modifier.width(w).height(32.dp).clip(CircleShape).background(brush)) }
        }
        // List rows.
        repeat(5) { i ->
            Row(
                Modifier.fillMaxWidth().clip(RoundedCornerShape(24.dp)).background(card).border(1.dp, rim, RoundedCornerShape(24.dp)).padding(14.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(Modifier.size(42.dp).clip(CircleShape).background(brush))
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Box(Modifier.fillMaxWidth(if (i % 2 == 0) 0.72f else 0.56f).height(14.dp).clip(RoundedCornerShape(7.dp)).background(brush))
                    Box(Modifier.fillMaxWidth(if (i % 2 == 0) 0.44f else 0.6f).height(10.dp).clip(RoundedCornerShape(5.dp)).background(brush))
                }
                Spacer(Modifier.width(10.dp))
                Box(Modifier.width(54.dp).height(24.dp).clip(CircleShape).background(brush))
            }
        }
    }
}

/**
 * The app's own loader for places with no page shape (the start screen, a short wait in a card):
 * a lime ring that sweeps round a soft white disc while three dots breathe under it.
 */
@Composable
fun ImsLoader(modifier: Modifier = Modifier, size: Dp = 64.dp) {
    val fin = LocalFinLook.current
    val accent = if (fin) Color(0xFF121212) else Ims.Lime
    val t = rememberInfiniteTransition(label = "loader")
    val turn by t.animateFloat(0f, 360f, infiniteRepeatable(tween(1100, easing = LinearEasing)), label = "turn")
    val sweep by t.animateFloat(40f, 250f, infiniteRepeatable(tween(900, easing = FastOutSlowInEasing), RepeatMode.Reverse), label = "sweep")
    val loading = stringResource(R.string.loading_page)
    Column(modifier.semantics { contentDescription = loading }, horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            Modifier.size(size).clip(CircleShape).background(Color.White)
                .drawBehind {
                    val stroke = this.size.minDimension * 0.09f
                    drawArc(
                        color = Color(0xFFEEF0EA), startAngle = 0f, sweepAngle = 360f, useCenter = false,
                        topLeft = Offset(stroke, stroke), size = androidx.compose.ui.geometry.Size(this.size.width - stroke * 2, this.size.height - stroke * 2),
                        style = Stroke(stroke),
                    )
                    drawArc(
                        color = accent, startAngle = turn, sweepAngle = sweep, useCenter = false,
                        topLeft = Offset(stroke, stroke), size = androidx.compose.ui.geometry.Size(this.size.width - stroke * 2, this.size.height - stroke * 2),
                        style = Stroke(stroke, cap = StrokeCap.Round),
                    )
                },
        )
        Spacer(Modifier.height(14.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            repeat(3) { i ->
                val s by t.animateFloat(
                    0.55f, 1f,
                    infiniteRepeatable(tween(520, delayMillis = i * 140, easing = FastOutSlowInEasing), RepeatMode.Reverse),
                    label = "dot$i",
                )
                Box(Modifier.size(8.dp).scale(s).clip(CircleShape).background(if (fin) Color(0xFF121212) else Ims.LimeDeep))
            }
        }
    }
}

/** Centres [ImsLoader] in the space it is given. */
@Composable
fun CenteredLoader(modifier: Modifier = Modifier) {
    BoxWithConstraints(modifier.fillMaxSize(), contentAlignment = Alignment.Center) { ImsLoader() }
}
