package com.zamzamint.ims.ui.investor

import com.zamzamint.ims.platform.*

import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.graphics.vector.addPathNodes
import androidx.compose.ui.unit.dp

/*
 * The investor side's own thin-line icon set (owner 2026-12-10: the bar icons must look like the
 * image — docs/mobile-app/references/investor-glass-reference.png — not like heavy Material icons).
 * 24-unit grid, 1.5 stroke, round caps and joins, soft rounded corners. Outline icons are drawn in
 * black so `Icon(tint = …)` colours them. The `…Fill` icons (the open bar tab) keep their own
 * colours — solid ink with white details — and are drawn with `Image`, not `Icon`.
 */
object FinIcons {
    private val Ink = Color(0xFF121212)

    private class P(val d: String, val fill: Boolean = false, val color: Color = Color.Black, val width: Float = 1.5f)

    private fun build(name: String, vararg paths: P, rotate: Float = 0f): ImageVector {
        val b = ImageVector.Builder(name, 24.dp, 24.dp, 24f, 24f)
        if (rotate != 0f) b.addGroup(rotate = rotate, pivotX = 12f, pivotY = 12f)
        paths.forEach { p ->
            if (p.fill) {
                b.addPath(addPathNodes(p.d), fill = SolidColor(p.color))
            } else {
                b.addPath(
                    addPathNodes(p.d), fill = null, stroke = SolidColor(p.color), strokeLineWidth = p.width,
                    strokeLineCap = StrokeCap.Round, strokeLineJoin = StrokeJoin.Round,
                )
            }
        }
        if (rotate != 0f) b.clearGroup()
        return b.build()
    }

    private const val HOUSE = "M9.02 2.84 L3.63 7.04 C2.73 7.74 2 9.23 2 10.36 v7.41 c0 2.32 1.89 4.22 4.21 4.22 h11.58 c2.32 0 4.21 -1.9 4.21 -4.21 V10.5 c0 -1.21 -.81 -2.76 -1.8 -3.45 l-6.18 -4.33 c-1.4 -.98 -3.65 -.93 -5 .12Z"
    private const val SQUARE = "M9 22 h6 c5 0 7 -2 7 -7 V9 c0 -5 -2 -7 -7 -7 H9 C4 2 2 4 2 9 v6 c0 5 2 7 7 7Z"
    private const val CHART_BARS = "M7.5 17.5 v-2.2 M12 17.5 v-4.2 M16.5 17.5 v-6.4"
    private const val CHART_LINE = "M7 10.2 l3.1 -3.1 2.4 2 L17 5.6 M14.6 5.6 H17 V8"
    private const val CARD = "M7 6.5h10a3 3 0 0 1 3 3v5a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3v-5a3 3 0 0 1 3-3Z"
    private const val CARD_STRIPE = "M4 10.5h16M7.5 14.5h3"
    private const val PULSE = "M6.3 12.6 h2.3 l1.7 -3.6 2.9 7 1.7 -3.4 h2.8"
    private const val GEAR = "M2 12.88 v-1.76 c0 -1.04 .85 -1.9 1.9 -1.9 1.81 0 2.55 -1.28 1.64 -2.85 -.52 -.9 -.21 -2.07 .7 -2.59 l1.73 -.99 c.79 -.47 1.81 -.19 2.28 .6 l.11 .19 c.9 1.57 2.38 1.57 3.29 0 l.11 -.19 c.47 -.79 1.49 -1.07 2.28 -.6 l1.73 .99 c.91 .52 1.22 1.69 .7 2.59 -.91 1.57 -.17 2.85 1.64 2.85 1.04 0 1.9 .85 1.9 1.9 v1.76 c0 1.04 -.85 1.9 -1.9 1.9 -1.81 0 -2.55 1.28 -1.64 2.85 .52 .91 .21 2.07 -.7 2.59 l-1.73 .99 c-.79 .47 -1.81 .19 -2.28 -.6 l-.11 -.19 c-.9 -1.57 -2.38 -1.57 -3.29 0 l-.11 .19 c-.47 .79 -1.49 1.07 -2.28 .6 l-1.73 -.99 a1.9 1.9 0 0 1 -.7 -2.59 c.91 -1.57 .17 -2.85 -1.64 -2.85 -1.05 0 -1.9 -.86 -1.9 -1.9Z"
    private const val GEAR_HOLE = "M12 15 a3 3 0 1 0 0 -6 3 3 0 0 0 0 6Z"
    private const val CIRCLE = "M12 22 c5.5 0 10 -4.5 10 -10 S17.5 2 12 2 2 6.5 2 12 s4.5 10 10 10Z"

    // ---- bar: outline (closed tab) and filled (open tab)
    val Home = build("Home", P(HOUSE), P("M12 17.99 v-3"))
    val HomeFill = build("HomeFill", P(HOUSE, fill = true, color = Ink), P(HOUSE, color = Ink), P("M12 17.6 v-2.6", color = Color.White, width = 1.7f))
    val Chart = build("Chart", P(SQUARE), P(CHART_BARS), P(CHART_LINE))
    val ChartFill = build("ChartFill", P(SQUARE, fill = true, color = Ink), P(SQUARE, color = Ink), P(CHART_BARS, color = Color.White), P(CHART_LINE, color = Color.White))
    val Cards = build("Cards", P(CARD), P(CARD_STRIPE), rotate = -42f)
    val CardsFill = build("CardsFill", P(CARD, fill = true, color = Ink), P(CARD, color = Ink), P(CARD_STRIPE, color = Color.White), rotate = -42f)
    val Activity = build("Activity", P(SQUARE), P(PULSE))
    val ActivityFill = build("ActivityFill", P(SQUARE, fill = true, color = Ink), P(SQUARE, color = Ink), P(PULSE, color = Color.White))
    val Setting = build("Setting", P(GEAR), P(GEAR_HOLE))
    val SettingFill = build("SettingFill", P(GEAR, fill = true, color = Ink), P(GEAR, color = Ink), P(GEAR_HOLE, color = Color.White))

    // ---- everyday icons
    val Bell = build(
        "Bell",
        P("M12.02 2.91 c-3.31 0 -6 2.69 -6 6 v2.89 c0 .61 -.26 1.54 -.57 2.06 L4.3 15.77 c-.71 1.18 -.22 2.49 1.08 2.93 4.31 1.44 8.96 1.44 13.27 0 1.21 -.4 1.74 -1.83 1.08 -2.93 l-1.15 -1.91 c-.3 -.52 -.56 -1.45 -.56 -2.06 V8.91 c0 -3.3 -2.7 -6 -6 -6Z"),
        P("M15.33 18.82 a3.01 3.01 0 0 1 -3 3 c-.82 0 -1.58 -.34 -2.12 -.88 a3 3 0 0 1 -.88 -2.12"),
    )
    val Search = build("Search", P("M11.5 21 a9.5 9.5 0 1 0 0 -19 9.5 9.5 0 0 0 0 19Z"), P("M22 22 l-2 -2"))
    val Filter = build(
        "Filter",
        P("M22 6.5 h-6 M6 6.5 H2 M22 17.5 h-4 M8 17.5 H2"),
        P("M10 10 a3.5 3.5 0 1 0 0 -7 3.5 3.5 0 0 0 0 7Z"),
        P("M14 21 a3.5 3.5 0 1 0 0 -7 3.5 3.5 0 0 0 0 7Z"),
    )
    private const val EYE = "M12 20.27 c3.53 0 6.82 -2.08 9.11 -5.68 .9 -1.41 .9 -3.78 0 -5.19 -2.29 -3.6 -5.58 -5.68 -9.11 -5.68 S5.18 5.8 2.89 9.4 c-.9 1.41 -.9 3.78 0 5.19 2.29 3.6 5.58 5.68 9.11 5.68Z"
    val Eye = build("Eye", P(EYE), P("M15.58 12 A3.58 3.58 0 1 1 12 8.42 3.58 3.58 0 0 1 15.58 12Z"))
    val EyeSlash = build("EyeSlash", P(EYE), P("M15.58 12 A3.58 3.58 0 1 1 12 8.42 3.58 3.58 0 0 1 15.58 12Z"), P("M3 21 L21 3"))
    val ArrowUpRight = build("ArrowUpRight", P("M6.5 17.5 l11 -11 M8.5 6.5 h9 v9"))
    val ArrowDownLeft = build("ArrowDownLeft", P("M17.5 6.5 l-11 11 M15.5 17.5 h-9 v-9"))
    val Plus = build("Plus", P("M6 12 h12 M12 18 V6"))
    val More = build(
        "More",
        P("M12 4.6 a1.4 1.4 0 1 1 0 2.8 1.4 1.4 0 0 1 0 -2.8Z", fill = true),
        P("M12 10.6 a1.4 1.4 0 1 1 0 2.8 1.4 1.4 0 0 1 0 -2.8Z", fill = true),
        P("M12 16.6 a1.4 1.4 0 1 1 0 2.8 1.4 1.4 0 0 1 0 -2.8Z", fill = true),
    )
    val Back = build("Back", P("M9.57 5.93 L3.5 12 l6.07 6.07 M20.5 12 H3.67"))
    val ChevronRight = build("ChevronRight", P("M8.91 19.92 l6.52 -6.52 c.77 -.77 .77 -2.03 0 -2.8 L8.91 4.08"))
    val ChevronDown = build("ChevronDown", P("M19.92 8.95 l-6.52 6.52 c-.77 .77 -2.03 .77 -2.8 0 L4.08 8.95"))
    // "i" (dot on top, line below), so it never reads as a warning "!" (INV-008/010).
    val Info = build("Info", P(CIRCLE), P("M12 11 v5.5"), P("M12 6.8 a1 1 0 1 1 0 2 1 1 0 0 1 0 -2Z", fill = true))
    val CheckCircle = build("CheckCircle", P(CIRCLE), P("M7.75 12 l2.83 2.83 5.67 -5.66"))
    val Check = build("Check", P("M5 12.5 l4.5 4.5 L19 7.5"))
    val Close = build("Close", P("M6.5 6.5 l11 11 M17.5 6.5 l-11 11"))
    val Document = build(
        "Document",
        P("M21 7 v10 c0 3 -1.5 5 -5 5 H8 c-3.5 0 -5 -2 -5 -5 V7 c0 -3 1.5 -5 5 -5 h8 c3.5 0 5 2 5 5Z"),
        P("M14.5 4.5 v2 c0 1.1 .9 2 2 2 h2 M8 13 h4 M8 17 h8"),
    )
    val Wallet = build(
        "Wallet",
        P("M18.04 13.55 c-.42 .41 -.66 1 -.6 1.63 .09 1.08 1.08 1.87 2.16 1.87 h1.9 v1.19 c0 2.07 -1.69 3.76 -3.76 3.76 H6.26 c-2.07 0 -3.76 -1.69 -3.76 -3.76 v-6.73 c0 -2.07 1.69 -3.76 3.76 -3.76 h11.48 c2.07 0 3.76 1.69 3.76 3.76 v1.44 h-2.02 c-.56 0 -1.07 .22 -1.44 .6Z"),
        P("M2.5 12.41 V7.84 c0 -1.19 .73 -2.25 1.84 -2.67 l7.94 -3 c1.24 -.47 2.57 .45 2.57 1.78 v3.8"),
        P("M22.56 13.97 v2.06 c0 .55 -.44 1 -1 1.02 H19.6 c-1.08 0 -2.07 -.79 -2.16 -1.87 -.06 -.63 .18 -1.22 .6 -1.63 .37 -.38 .88 -.6 1.44 -.6 h2.08 c.56 .02 1 .47 1 1.02Z"),
        P("M7 12 h7"),
    )
    val Money = build(
        "Money",
        P("M17 20.5 H7 c-3 0 -5 -1.5 -5 -5 v-7 c0 -3.5 2 -5 5 -5 h10 c3 0 5 1.5 5 5 v7 c0 3.5 -2 5 -5 5Z"),
        P(GEAR_HOLE),
        P("M5.5 9.5 v5 M18.5 9.5 v5"),
    )
    val TrendUp = build("TrendUp", P("M2.5 17.5 l6 -6 4 4 9 -9 M16 6.5 h5.5 V12"))
    val Receipt = build(
        "Receipt",
        P("M6.73 19.7 c.82 -.88 2.07 -.81 2.79 .15 l1.01 1.35 c.81 1.07 2.12 1.07 2.93 0 l1.01 -1.35 c.72 -.96 1.97 -1.03 2.79 -.15 1.78 1.9 3.23 1.27 3.23 -1.39 V7.04 C20.5 3.01 19.56 2 15.78 2 H8.22 C4.44 2 3.5 3.01 3.5 7.04 V18.3 c.01 2.67 1.47 3.29 3.23 1.4Z"),
        P("M8 7 h8 M9 11 h6"),
    )
    val Lock = build(
        "Lock",
        P("M6 10 V8 c0 -3.31 1 -6 6 -6 s6 2.69 6 6 v2"),
        P("M17 22 H7 c-4 0 -5 -1 -5 -5 v-2 c0 -4 1 -5 5 -5 h10 c4 0 5 1 5 5 v2 c0 4 -1 5 -5 5Z"),
        P("M12 14.5 v3"),
    )
    val Global = build(
        "Global",
        P(CIRCLE),
        P("M8 3 h1 a28.4 28.4 0 0 0 0 18 H8 M15 3 a28.4 28.4 0 0 1 0 18 M3 16 v-1 a28.4 28.4 0 0 0 18 0 v1 M3 9 a28.4 28.4 0 0 1 18 0"),
    )
    val Logout = build(
        "Logout",
        P("M8.9 7.56 c.31 -3.6 2.16 -5.07 6.21 -5.07 h.13 c4.47 0 6.26 1.79 6.26 6.26 v6.52 c0 4.47 -1.79 6.26 -6.26 6.26 h-.13 c-4.02 0 -5.87 -1.45 -6.2 -4.99"),
        P("M15 12 H3.62 M5.85 8.65 L2.5 12 l3.35 3.35"),
    )
    val Shield = build(
        "Shield",
        P("M10.49 2.23 L5.5 4.11 c-1.15 .43 -2.09 1.79 -2.09 3.01 v7.43 c0 1.18 .78 2.73 1.73 3.44 l4.3 3.21 c1.41 1.06 3.73 1.06 5.14 0 l4.3 -3.21 c.95 -.71 1.73 -2.26 1.73 -3.44 V7.12 c0 -1.23 -.94 -2.59 -2.09 -3.02 l-4.99 -1.87 c-.85 -.31 -2.21 -.31 -3.04 0Z"),
        P("M9.05 11.87 l1.61 1.61 4.3 -4.3"),
    )
    val Chat = build(
        "Chat",
        P("M8.5 19 H8 c-4 0 -6 -1 -6 -6 V8 c0 -4 2 -6 6 -6 h8 c4 0 6 2 6 6 v5 c0 4 -2 6 -6 6 h-.5 c-.31 0 -.61 .15 -.8 .4 l-1.5 2 c-.66 .88 -1.74 .88 -2.4 0 l-1.5 -2 c-.16 -.22 -.53 -.4 -.8 -.4Z"),
        P("M7 8 h10 M7 13 h6"),
    )
    val Feed = build("Feed", P(SQUARE), P("M2.5 9 h19 M8 14 h8 M8 17.5 h5"))
    val FeedFill = build("FeedFill", P(SQUARE, fill = true, color = Ink), P(SQUARE, color = Ink), P("M2.5 9 h19 M8 14 h8 M8 17.5 h5", color = Color.White))
    val Task = build(
        "Task",
        P(SQUARE),
        P("M12.37 8.88 h5.25 M6.38 8.88 l.75 .75 2.25 -2.25 M12.37 15.88 h5.25 M6.38 15.88 l.75 .75 2.25 -2.25"),
    )
    val Briefcase = build(
        "Briefcase",
        P("M8 22 h8 c4.02 0 4.74 -1.61 4.95 -3.57 l.75 -8 C21.97 7.99 21.27 6 17 6 H7 c-4.27 0 -4.97 1.99 -4.7 4.43 l.75 8 C3.26 20.39 3.98 22 8 22Z"),
        P("M8 6 v-.8 C8 3.43 8 2 11.2 2 h1.6 C16 2 16 3.43 16 5.2 V6 M21.65 11 A16.5 16.5 0 0 1 14 13.5 M2.62 11.27 c2.25 .77 4.53 1.22 6.88 1.48"),
    )
    val Building = build("Building", P("M2 22 h20 M3.5 22 V6 c0 -2 1 -3 3 -3 h5.5 c2 0 3 1 3 3 v16 M15 8.5 h3 c2 0 3 1 3 3 V22 M7.5 8 h3.5 M7.5 12 h3.5 M7.5 16 h3.5"))
    val Calendar = build(
        "Calendar",
        P("M8 2 v3 M16 2 v3 M3.5 9.09 h17"),
        P("M21 8.5 V17 c0 3 -1.5 5 -5 5 H8 c-3.5 0 -5 -2 -5 -5 V8.5 c0 -3 1.5 -5 5 -5 h8 c3.5 0 5 2 5 5Z"),
    )
    val User = build("User", P("M12 12 a5 5 0 1 0 0 -10 5 5 0 0 0 0 10Z"), P("M20.59 22 c0 -3.87 -3.85 -7 -8.59 -7 s-8.59 3.13 -8.59 7"))
}
