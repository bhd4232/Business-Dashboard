package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import androidx.compose.runtime.Composable
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.graphics.vector.addPathNodes
import androidx.compose.ui.unit.dp

/*
 * The Executive Command Center's own line icons (owner 2026-12-14, the "More Options" image:
 * docs/mobile-app/references/ceo-more-options-reference.jpg). Thin rounded strokes on a 24-unit grid,
 * from the free Hugeicons "stroke rounded" set — the same family as the image's bar icons
 * (house with a line, heart with a pulse, four rounded squares).
 *
 * CEO only: Staff, Manager and Investor keep the icons they had. Shared pages ask for CeoIcons.X,
 * which gives the line icon only while LocalCeoLook is on (MainActivity turns it on for the Executive
 * Command Center: office user, Owner mode, not a Manager). The icon list is in ims-app/tools/ceo-icons.map;
 * CeoIcons.kt is generated from it by ims-app/tools/gen-ceo-icons.mjs.
 */

/** True while the Executive Command Center (CEO side) is on screen. */
val LocalCeoLook = staticCompositionLocalOf { false }

/** The CEO line icon on the CEO side, the earlier icon everywhere else. */
@Composable
fun ceoOr(line: ImageVector, other: ImageVector): ImageVector = if (LocalCeoLook.current) line else other

/** The icon set for the side on screen, for code that cannot call [CeoIcons] (enums, lists, plain lambdas). */
val ceoIconSet: CeoIconSet
    @Composable get() = if (LocalCeoLook.current) CeoIconSet.Ceo else CeoIconSet.Other

/** Stroke width of every CEO line icon, as in Hugeicons (24-unit grid). */
internal const val CEO_STROKE = 1.5f

/** One stroke whose cap / join are not both round: code = cap (R, S, B) + join (R, M) [+ width]. */
internal class LinePart(val code: String, val d: String)

internal fun p(code: String, d: String) = LinePart(code, d)

/** Builds a line icon: each part is path data (round caps and joins) or a [LinePart]. Drawn black so `Icon(tint = …)` colours it. */
internal fun line(name: String, vararg parts: Any): ImageVector {
    val b = ImageVector.Builder("Ceo.$name", 24.dp, 24.dp, 24f, 24f)
    parts.forEach { part ->
        val (code, d) = when (part) {
            is LinePart -> part.code to part.d
            else -> "RR" to part as String
        }
        val cap = when (code[0]) { 'R' -> StrokeCap.Round; 'S' -> StrokeCap.Square; else -> StrokeCap.Butt }
        val join = if (code[1] == 'R') StrokeJoin.Round else StrokeJoin.Miter
        val width = code.drop(2).toFloatOrNull() ?: CEO_STROKE
        b.addPath(
            addPathNodes(d), fill = null, stroke = SolidColor(Color.Black), strokeLineWidth = width,
            strokeLineCap = cap, strokeLineJoin = join,
        )
    }
    return b.build()
}
