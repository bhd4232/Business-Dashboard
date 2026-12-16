package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.graphics.vector.VectorPath
import androidx.compose.ui.unit.Dp
import kotlin.math.roundToInt

/*
 * Fine-tuning of the CEO line icons (icon pass, 2026-12-14). Two things the plain line icons in
 * CeoIcons.kt cannot do on their own:
 *
 *  - "solid" icons: the "on" half of a pair that Material told apart by filled vs outlined
 *    (liked heart vs not liked). The map marks them `solid`; the generator builds them with [solid].
 *  - optical sizing: Hugeicons draw a 1.5-unit stroke on a 24-unit grid. At 13–16dp that is under
 *    1dp and the icon goes faint on its pastel circle. [ceoSized] gives the same icon a heavier stroke
 *    at small sizes, so every CEO icon keeps at least [MIN_STROKE_DP] of real line. Only CEO line
 *    icons change: Material icons (Staff, Manager, Investor) are returned as they are.
 */

/** The thinnest real stroke a CEO line icon is drawn with, in dp. */
private const val MIN_STROKE_DP = 1.15f

/** A copy of [v] with every stroke scaled by [strokeScale]; [fill] (if given) also fills each shape. */
private fun rebuild(v: ImageVector, strokeScale: Float = 1f, fill: Brush? = null): ImageVector {
    val b = ImageVector.Builder(v.name, v.defaultWidth, v.defaultHeight, v.viewportWidth, v.viewportHeight)
    for (node in v.root) {
        if (node !is VectorPath) return v // line icons are flat lists of paths; anything else stays as it is
        b.addPath(
            pathData = node.pathData, pathFillType = node.pathFillType, name = node.name,
            fill = fill ?: node.fill, fillAlpha = node.fillAlpha,
            stroke = node.stroke, strokeAlpha = node.strokeAlpha, strokeLineWidth = node.strokeLineWidth * strokeScale,
            strokeLineCap = node.strokeLineCap, strokeLineJoin = node.strokeLineJoin, strokeLineMiter = node.strokeLineMiter,
        )
    }
    return b.build()
}

/** A line icon whose closed shapes are also filled: the "on" state of a pair (filled heart = liked). */
internal fun solid(name: String, vararg parts: Any): ImageVector = rebuild(line(name, *parts), fill = SolidColor(Color.Black))

private val heavier = HashMap<Pair<String, Int>, ImageVector>()

/**
 * This icon as it should be drawn at [size]: on the CEO side a line icon shown small gets a heavier
 * stroke (optical sizing) so it reads as clearly as the larger ones; everything else is unchanged.
 */
@Composable
fun ImageVector.ceoSized(size: Dp): ImageVector {
    if (!LocalCeoLook.current || !name.startsWith("Ceo.") || size.value <= 0f) return this
    val want = MIN_STROKE_DP * viewportWidth / size.value
    if (want <= CEO_STROKE * 1.04f) return this
    val step = (want / CEO_STROKE * 20).roundToInt() // 5 % steps keep the cache small
    return heavier.getOrPut(name to step) { rebuild(this, strokeScale = step / 20f) }
}
