package com.zamzamint.ims.platform

import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontWeight

/**
 * One of the app's own fonts (composeResources/font/[file].ttf) at [weight] (WEB-IPHONE-PLAN.md §2).
 * [variable]: one file for every weight (Plus Jakarta Sans), told which weight to draw.
 * Android: read from the app's files, as before; web: from the bytes loaded before the app starts
 * (WebFonts), since a page cannot wait for a font in the middle of drawing.
 */
expect fun appFont(file: String, weight: FontWeight, variable: Boolean = false): Font
