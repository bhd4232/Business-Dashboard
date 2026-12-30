package com.zamzamint.ims.ui.investor

import com.zamzamint.ims.platform.*

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.clipRect
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.IntSize
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.Urbanist
import kotlin.math.max
import kotlin.math.roundToInt

/*
 * The two charts of the image's Analytics page. They only draw figures the server sent
 * (one bar per payout, one point per statement line): the app adds nothing up.
 */

/** One point of a chart: its label under the axis, its height, and the text of its tooltip. */
data class ChartPoint(val label: String, val value: Double, val tooltip: String)

/**
 * The thin-line bar chart ("My Income"): a silhouette of fine vertical lines and the chosen
 * point as a solid black bar with a black tooltip. Tap a column to choose it.
 */
@Composable
fun LineBarChart(points: List<ChartPoint>, modifier: Modifier = Modifier) {
    if (points.isEmpty()) return
    var chosen by remember(points) { mutableIntStateOf(points.lastIndex) }
    val grow = remember(points) { Animatable(0f) }
    LaunchedEffect(points) { if (com.zamzamint.ims.ui.theme.Motion.reduced) grow.snapTo(1f) else grow.animateTo(1f, tween(900, easing = FastOutSlowInEasing)) }
    val peak = points.maxOf { it.value }.takeIf { it > 0 } ?: 1.0
    val n = points.size
    val chosenX by animateFloatAsState((chosen + 0.5f) / n, com.zamzamint.ims.ui.theme.Motion.move(350), label = "bar")
    var box by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(IntSize.Zero) }
    var tipW by remember { mutableIntStateOf(0) }
    val density = LocalDensity.current
    val chartH = 120.dp

    Column(modifier.fillMaxWidth()) {
        Box(Modifier.fillMaxWidth().height(chartH + 44.dp).onSizeChanged { box = it }) {
            Canvas(
                Modifier.fillMaxWidth().height(chartH).offset(y = 44.dp).pointerInput(points) {
                    detectTapGestures { o -> chosen = (o.x / size.width * n).toInt().coerceIn(0, n - 1) }
                },
            ) {
                val w = size.width; val h = size.height
                fun heightAt(fx: Float): Float {
                    // smooth curve through the column centres
                    val pos = fx * n - 0.5f
                    val i = pos.toInt().coerceIn(0, n - 1)
                    val j = (i + 1).coerceAtMost(n - 1)
                    val t = (pos - i).coerceIn(0f, 1f)
                    val s = t * t * (3 - 2 * t)
                    val v = points[i].value * (1 - s) + points[j].value * s
                    return (0.10f + 0.90f * (v / peak).toFloat()) * h * grow.value
                }
                val step = 5.dp.toPx()
                var x = step / 2
                while (x < w) {
                    val hh = heightAt(x / w)
                    drawLine(Fin.Faint.copy(alpha = 0.9f), Offset(x, h), Offset(x, h - hh), strokeWidth = 1.1.dp.toPx(), cap = StrokeCap.Round)
                    x += step
                }
                val bw = minOf(w / n * 0.55f, 30.dp.toPx())
                val cx = chosenX * w
                val bh = heightAt(chosenX)
                drawRect(Fin.Ink, topLeft = Offset(cx - bw / 2, h - bh), size = Size(bw, bh))
            }
            // tooltip
            val p = points[chosen]
            val cxPx = chosenX * box.width
            val halfW = if (tipW > 0) tipW / 2f else with(density) { 46.dp.toPx() }
            val fullW = if (tipW > 0) tipW else with(density) { 92.dp.toPx() }.roundToInt()
            val barTop = with(density) { 44.dp.toPx() + chartH.toPx() - (0.10f + 0.90f * (p.value / peak).toFloat()) * chartH.toPx() * grow.value }
            Tooltip(
                p.tooltip,
                Modifier
                    .offset { IntOffset((cxPx - halfW).roundToInt().coerceIn(0, max(0, box.width - fullW)), (barTop - with(density) { 40.dp.toPx() }).roundToInt().coerceAtLeast(0)) }
                    .onSizeChanged { tipW = it.width },
            )
        }
        AxisLabels(points.map { it.label }, chosen)
    }
}

/**
 * The wave chart ("My Expenses"): smooth thin curves, the first one bolder, a black dot on
 * a thin stem at the chosen point and its tooltip. Tap near a point of the bold curve to choose it.
 */
@Composable
fun WaveChart(series: List<List<Double>>, labels: List<String>, tooltips: List<String>, modifier: Modifier = Modifier) {
    val main = series.firstOrNull().orEmpty()
    if (main.isEmpty()) return
    var chosen by remember(series) { mutableIntStateOf(main.lastIndex) }
    val draw = remember(series) { Animatable(0f) }
    LaunchedEffect(series) { if (com.zamzamint.ims.ui.theme.Motion.reduced) draw.snapTo(1f) else draw.animateTo(1f, tween(1100, easing = FastOutSlowInEasing)) }
    var box by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(IntSize.Zero) }
    var tipW by remember { mutableIntStateOf(0) }
    val density = LocalDensity.current
    val chartH = 130.dp
    val top = 44.dp

    fun xs(count: Int): List<Float> = if (count == 1) listOf(0.5f) else List(count) { it / (count - 1f) }

    Column(modifier.fillMaxWidth()) {
        Box(Modifier.fillMaxWidth().height(chartH + top).onSizeChanged { box = it }) {
            Canvas(
                Modifier.fillMaxWidth().height(chartH).offset(y = top).pointerInput(series) {
                    detectTapGestures { o ->
                        val px = xs(main.size)
                        chosen = px.indices.minByOrNull { kotlin.math.abs(px[it] * size.width - o.x) } ?: chosen
                    }
                },
            ) {
                val w = size.width; val h = size.height
                clipRect(right = w * draw.value) {
                    series.forEachIndexed { si, values ->
                        if (values.isEmpty()) return@forEachIndexed
                        val peak = values.maxOrNull()?.takeIf { it > 0 } ?: 1.0
                        val px = xs(values.size)
                        val pts = values.mapIndexed { i, v -> Offset(px[i] * w, h - (0.12f + 0.76f * (v / peak).toFloat()) * h) }
                        val path = Path().apply {
                            moveTo(0f, pts.first().y)
                            lineTo(pts.first().x, pts.first().y)
                            for (i in 0 until pts.size - 1) {
                                val a = pts[i]; val b = pts[i + 1]; val mx = (a.x + b.x) / 2
                                cubicTo(mx, a.y, mx, b.y, b.x, b.y)
                            }
                            lineTo(w, pts.last().y)
                        }
                        drawPath(
                            path,
                            color = when (si) { 0 -> Fin.Ink; 1 -> Fin.Income.copy(alpha = 0.75f); else -> Fin.Muted.copy(alpha = 0.55f) },
                            style = Stroke(width = if (si == 0) 2.4.dp.toPx() else 1.2.dp.toPx(), cap = StrokeCap.Round),
                        )
                    }
                }
                val peak = main.maxOrNull()?.takeIf { it > 0 } ?: 1.0
                val px = xs(main.size)
                val p = Offset(px[chosen] * w, h - (0.12f + 0.76f * (main[chosen] / peak).toFloat()) * h)
                if (draw.value > 0.98f) {
                    drawLine(Fin.Ink, Offset(p.x, 0f), Offset(p.x, h), strokeWidth = 1.6.dp.toPx())
                    drawCircle(Fin.Ink, radius = 5.dp.toPx(), center = Offset(p.x, 0f))
                }
            }
            if (draw.value > 0.98f) {
                val px = xs(main.size)
                val cxPx = px[chosen] * box.width
                val fullW = if (tipW > 0) tipW else with(density) { 100.dp.toPx() }.roundToInt()
                Tooltip(
                    tooltips.getOrElse(chosen) { "" },
                    Modifier
                        .offset { IntOffset((cxPx - fullW / 2f).roundToInt().coerceIn(0, max(0, box.width - fullW)), with(density) { 2.dp.toPx() }.roundToInt()) }
                        .onSizeChanged { tipW = it.width },
                )
            }
        }
        AxisLabels(labels, -1)
    }
}

@Composable
private fun Tooltip(text: String, modifier: Modifier) {
    Box(modifier.rotate(-4f).clip(CircleShape).background(Fin.Ink).padding(horizontal = 12.dp, vertical = 7.dp)) {
        Text(text, color = Fin.White, fontFamily = Urbanist, fontSize = 12.sp, fontWeight = FontWeight.Medium, maxLines = 1)
    }
}

@Composable
private fun AxisLabels(labels: List<String>, chosen: Int) {
    Row(Modifier.fillMaxWidth().padding(top = 10.dp)) {
        labels.forEachIndexed { i, l ->
            Text(
                l, modifier = Modifier.weight(1f), textAlign = TextAlign.Center, fontFamily = Urbanist, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis,
                fontWeight = if (i == chosen) FontWeight.SemiBold else FontWeight.Normal,
                color = if (i == chosen) Fin.Ink else Fin.Faint,
            )
        }
    }
}
