package com.zamzamint.ims.platform

import kotlin.text.toBigDecimalOrNull as kotlinToBigDecimalOrNull

actual typealias RoundingMode = java.math.RoundingMode

actual typealias BigDecimal = java.math.BigDecimal

actual fun String.toBigDecimalOrNull(): BigDecimal? = kotlinToBigDecimalOrNull()
