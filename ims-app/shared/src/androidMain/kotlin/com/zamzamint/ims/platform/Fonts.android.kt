package com.zamzamint.ims.platform

import androidx.compose.ui.text.ExperimentalTextApi
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontVariation
import androidx.compose.ui.text.font.FontWeight

/** Where the shared module's fonts are in the app (its compose resources are packed as assets). */
private const val FONT_DIR = "composeResources/com.zamzamint.ims/font/"

@OptIn(ExperimentalTextApi::class)
actual fun appFont(file: String, weight: FontWeight, variable: Boolean): Font {
    val assets = AndroidPlatform.context.assets
    return if (variable) {
        Font("$FONT_DIR$file.ttf", assets, weight, FontStyle.Normal, FontVariation.Settings(FontVariation.weight(weight.weight)))
    } else {
        Font("$FONT_DIR$file.ttf", assets, weight)
    }
}
