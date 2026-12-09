package com.zamzamint.ims.ui.theme

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

/**
 * The investor side's own look (owner, 2026-12-09): a clean minimal fintech style —
 * three colours (green #5ED21C, near-black #111411, white), big bold "hero" numbers,
 * pill chips and a bottom bar with a round green centre button.
 * References: docs/mobile-app/references/investor-fintech-*.{png,webp}.
 * The CEO / office side keeps [Ims] (Executive Command Center); never mix the two.
 *
 * Rules: green is a FILL (buttons, chips, badges, rings) with Ink text on it;
 * green as text on white only in its readable [Fin.GreenText] shade.
 */
object Fin {
    val Green = Color(0xFF5ED21C)
    val GreenBright = Color(0xFF8BE84F)
    val GreenSoft = Color(0xFFE8F8DD)
    val GreenText = Color(0xFF2B7F0C)      // green that is readable on white (amounts in, ticks)
    val Ink = Color(0xFF111411)
    val InkSoft = Color(0xFF262A25)
    val InkLine = Color(0xFF34392F)        // rings and lines on the black card
    val White = Color(0xFFFFFFFF)
    val Background = Color(0xFFF2F4F1)
    val Field = Color(0xFFF0F2EE)          // chip and button fill on white
    val Muted = Color(0xFF6B7068)
    val Line = Color(0xFFE6E9E3)
    val Amber = Color(0xFFB77900)          // "to be paid" as text (readable on white)
    val AmberSoft = Color(0xFFFFF1CC)
    val Red = Color(0xFFD93A3F)
    val RedSoft = Color(0xFFFFE3E3)
    val Shadow = Color(0xFF0B1A00)
}

private val finColors = lightColorScheme(
    primary = Fin.Ink,
    onPrimary = Fin.White,
    secondary = Fin.Green,
    onSecondary = Fin.Ink,
    background = Fin.Background,
    onBackground = Fin.Ink,
    surface = Fin.White,
    onSurface = Fin.Ink,
    surfaceVariant = Fin.Field,
    onSurfaceVariant = Fin.Muted,
    outline = Fin.Line,
    error = Fin.Red,
)

/**
 * The fintech colours while [enabled] (an investor is signed in), else the surrounding
 * [ImsTheme] unchanged. Always the same call, so switching side keeps the screen's state.
 */
@Composable
fun FinTheme(enabled: Boolean, content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = if (enabled) finColors else MaterialTheme.colorScheme, typography = MaterialTheme.typography, content = content)
}
