package com.zamzamint.ims.platform

import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontWeight

/** The app's font files, loaded once before the app is drawn (main.kt). */
object WebFonts {
    val files = HashMap<String, ByteArray>()
}

actual fun appFont(file: String, weight: FontWeight, variable: Boolean): Font =
    androidx.compose.ui.text.platform.Font(
        identity = "$file-${weight.weight}",
        data = WebFonts.files[file] ?: error("Font $file was not loaded"),
        weight = weight,
    )
