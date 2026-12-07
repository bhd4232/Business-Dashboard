package com.zamzamint.ims.ui.theme

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp

/**
 * Final design tokens (owner, 2026-12-06): lime accent, black ink, soft near-white.
 * Lime is a FILL colour (pills, glow, avatar) with Ink text on it; lime text only on Ink.
 * Reference: docs/mobile-app/references/final-ceo-home-lime.webp
 */
object Ims {
    val Lime = Color(0xFFB8F23A)
    val LimeBright = Color(0xFFCCFF4D)
    val LimeSoft = Color(0xFFE6FBB8)
    val LimeDeep = Color(0xFF5C8A00)      // lime that is readable on white (small icons, arrows)
    val Ink = Color(0xFF111311)
    val InkSoft = Color(0xFF2A2D2A)
    val Background = Color(0xFFF5F6F2)
    val Surface = Color(0xFFFFFFFF)
    val SurfaceDim = Color(0xFFF0F1EC)
    val TextMuted = Color(0xFF5E625C)
    val Outline = Color(0xFFE3E5DE)
    val AmberSoft = Color(0xFFFFF1B8)
    val Amber = Color(0xFFF2B600)
    val Green = Color(0xFF2FB344)
    val Red = Color(0xFFE5484D)
    val RedSoft = Color(0xFFFFE2E2)
    val Shadow = Color(0xFF1B2A00)
}

private val colors = lightColorScheme(
    primary = Ims.Ink,
    onPrimary = Ims.Lime,
    secondary = Ims.Lime,
    onSecondary = Ims.Ink,
    background = Ims.Background,
    onBackground = Ims.Ink,
    surface = Ims.Surface,
    onSurface = Ims.Ink,
    surfaceVariant = Ims.SurfaceDim,
    onSurfaceVariant = Ims.TextMuted,
    outline = Ims.Outline,
    error = Ims.Red,
)

private val typography = Typography(
    headlineLarge = TextStyle(fontSize = 30.sp, fontWeight = FontWeight.ExtraBold, letterSpacing = (-0.5).sp, lineHeight = 36.sp),
    headlineSmall = TextStyle(fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, letterSpacing = (-0.3).sp, lineHeight = 28.sp),
    titleLarge = TextStyle(fontSize = 20.sp, fontWeight = FontWeight.Bold, letterSpacing = (-0.2).sp),
    titleMedium = TextStyle(fontSize = 17.sp, fontWeight = FontWeight.Bold),
    bodyLarge = TextStyle(fontSize = 16.sp, fontWeight = FontWeight.Normal, lineHeight = 22.sp),
    bodyMedium = TextStyle(fontSize = 14.sp, fontWeight = FontWeight.Normal, lineHeight = 20.sp),
    labelLarge = TextStyle(fontSize = 16.sp, fontWeight = FontWeight.Bold),
    labelMedium = TextStyle(fontSize = 13.sp, fontWeight = FontWeight.SemiBold),
)

@Composable
fun ImsTheme(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = colors, typography = typography, content = content)
}
