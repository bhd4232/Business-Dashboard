package com.zamzamint.ims.data

import java.math.BigDecimal
import java.math.RoundingMode

/** Money formatting for display only (no money maths happens in the app). */
object Money {
    private fun symbol(currency: String) = when (currency.uppercase()) {
        "BDT" -> "৳"
        "USD" -> "$"
        "CNY" -> "¥"
        else -> "$currency "
    }

    /** "৳25,00,000" — South Asian grouping (lakh / crore) for taka, thousands grouping otherwise. */
    fun full(amount: String, currency: String = "BDT"): String {
        val v = amount.toBigDecimalOrNull() ?: return amount
        val neg = v.signum() < 0
        val whole = v.abs().setScale(0, RoundingMode.HALF_UP).toPlainString()
        val grouped = when {
            whole.length <= 3 -> whole
            currency.uppercase() == "BDT" -> whole.dropLast(3).reversed().chunked(2).joinToString(",").reversed() + "," + whole.takeLast(3)
            else -> whole.reversed().chunked(3).joinToString(",").reversed()
        }
        return (if (neg) "-" else "") + symbol(currency) + grouped
    }

    /** "৳50L", "৳8.5Cr", "৳80K" — for small pills. */
    fun short(amount: String, currency: String = "BDT"): String {
        val v = amount.toBigDecimalOrNull() ?: return amount
        if (currency.uppercase() != "BDT") return full(amount, currency)
        val crore = BigDecimal("10000000")
        val lakh = BigDecimal("100000")
        val thousand = BigDecimal("1000")
        fun fmt(x: BigDecimal) = x.setScale(1, RoundingMode.HALF_UP).stripTrailingZeros().toPlainString()
        return when {
            v.abs() >= crore -> "৳" + fmt(v.divide(crore)) + "Cr"
            v.abs() >= lakh -> "৳" + fmt(v.divide(lakh)) + "L"
            v.abs() >= thousand -> "৳" + fmt(v.divide(thousand)) + "K"
            else -> full(amount, currency)
        }
    }
}
