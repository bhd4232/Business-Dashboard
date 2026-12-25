package com.zamzamint.ims.ui.theme

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R

/*
 * The investor side's own look (owner, 2026-12-10): the owner's image
 * docs/mobile-app/references/investor-glass-reference.png is the design itself, not a
 * loose reference — a calm sky with clouds behind frosted-glass cards, a soft petal
 * glow on the main card, thin outline icons, black only for the one strong action,
 * white sheets for lists, and the Urbanist type. DESIGN.md §10.
 */
object Fin {
    val Ink = Color(0xFF121212)            // titles, figures, the black "+" / main pill
    val Text = Color(0xFF1C1D1F)
    val Muted = Color(0xFF8C9196)          // labels ("Capital at work", dates)
    val Faint = Color(0xFFB4B9BD)          // decimals, chart labels, inactive tab
    val Line = Color(0xFFE9ECED)
    val White = Color(0xFFFFFFFF)
    val Page = Color(0xFFF3F6F6)           // below the sky picture
    val Field = Color(0xFFF2F4F5)          // round icon fills on white
    val Glass = Color(0x8CFFFFFF)          // frosted card on the sky (white 55 %)
    val GlassStrong = Color(0xCCFFFFFF)
    val GlassRim = Color(0xD9FFFFFF)
    val Income = Color(0xFF22B24C)         // "Money in" label (green as in the image)
    val Transfer = Color(0xFFE5484D)       // "Money out" label (red as in the image)
    val Amber = Color(0xFFC08500)
    val AmberSoft = Color(0xFFFFF3D6)
    val RedSoft = Color(0xFFFFE6E7)
    val GreenSoft = Color(0xFFE3F6E8)
    val Shadow = Color(0xFF6E8792)
}

/** Urbanist (SIL Open Font License, ims-app/licenses/Urbanist-OFL.txt); Bangla falls back to the phone's font. */
val Urbanist: FontFamily by lazy {
    FontFamily(
        appFont("urbanist_light", FontWeight.Light),
        appFont("urbanist_regular", FontWeight.Normal),
        appFont("urbanist_medium", FontWeight.Medium),
        appFont("urbanist_semibold", FontWeight.SemiBold),
        appFont("urbanist_bold", FontWeight.Bold),
    )
}

private val finColors = lightColorScheme(
    primary = Fin.Ink,
    onPrimary = Fin.White,
    secondary = Fin.Ink,
    onSecondary = Fin.White,
    background = Fin.Page,
    onBackground = Fin.Text,
    surface = Fin.White,
    onSurface = Fin.Text,
    surfaceVariant = Fin.Field,
    onSurfaceVariant = Fin.Muted,
    outline = Fin.Line,
    error = Fin.Transfer,
)

private fun t(size: Int, weight: FontWeight, line: Float = size * 1.3f) =
    TextStyle(fontFamily = Urbanist, fontWeight = weight, fontSize = size.sp, lineHeight = line.sp)

private val finType: Typography by lazy {
    Typography(
        displaySmall = t(34, FontWeight.Medium),
        headlineLarge = t(30, FontWeight.Medium),
        headlineMedium = t(28, FontWeight.Medium),
        headlineSmall = t(24, FontWeight.Medium),
        titleLarge = t(22, FontWeight.Medium),
        titleMedium = t(17, FontWeight.Medium),
        titleSmall = t(15, FontWeight.SemiBold),
        bodyLarge = t(16, FontWeight.Normal),
        bodyMedium = t(14, FontWeight.Normal),
        bodySmall = t(12, FontWeight.Normal),
        labelLarge = t(15, FontWeight.Medium),
        labelMedium = t(13, FontWeight.Medium),
        labelSmall = t(11, FontWeight.Medium),
    )
}

/**
 * The investor colours and Urbanist type while [enabled] (an investor is signed in), else
 * the surrounding [ImsTheme] unchanged. Always the same call, so switching keeps state.
 */
@Composable
fun FinTheme(enabled: Boolean, content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = if (enabled) finColors else MaterialTheme.colorScheme,
        typography = if (enabled) finType else MaterialTheme.typography,
        content = content,
    )
}
