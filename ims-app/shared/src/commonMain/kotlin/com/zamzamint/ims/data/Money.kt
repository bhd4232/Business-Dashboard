package com.zamzamint.ims.data

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.platform.BigDecimal
import com.zamzamint.ims.platform.RoundingMode
import com.zamzamint.ims.platform.time.Locale
import com.zamzamint.ims.platform.toBigDecimalOrNull

/** Money formatting for display only (no money maths happens in the app). */
object Money {
    private val banglaDigits = charArrayOf('০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯')

    private fun isBangla(): Boolean = Locale.getDefault().language == "bn"

    /** Converts ASCII digits 0-9 to Bangla digits ০-৯ when the app is in Bangla mode. */
    fun digits(text: String): String {
        if (!isBangla()) return text
        val out = StringBuilder(text.length)
        for (ch in text) {
            out.append(if (ch in '0'..'9') banglaDigits[ch - '0'] else ch)
        }
        return out.toString()
    }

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
        return digits((if (neg) "-" else "") + symbol(currency) + grouped)
    }

    /**
     * "৫৩ লাখ ১৬ হাজার" / "53 lakh 16 thousand" — money said the way people say it (owner 2027-01-02, the
     * purchase report the CEO liked). Rounded to the thousand from one lakh up, to the lakh from one crore up;
     * below a thousand the plain figure. [withTaka] adds "টাকা" / "taka".
     */
    fun words(amount: String, withTaka: Boolean = false): String {
        val v = amount.toBigDecimalOrNull() ?: return amount
        val neg = v.signum() < 0
        val whole = v.abs().setScale(0, RoundingMode.HALF_UP).toPlainString().toLongOrNull() ?: return amount
        val bn = isBangla()
        val crore = if (bn) "কোটি" else "crore"
        val lakh = if (bn) "লাখ" else "lakh"
        val thousand = if (bn) "হাজার" else "thousand"
        fun round(x: Long, unit: Long) = (x + unit / 2) / unit
        val text = when {
            whole >= 9_950_000L -> {
                val lakhs = round(whole, 100_000L)
                val c = lakhs / 100
                val l = lakhs % 100
                "$c $crore" + if (l > 0) " $l $lakh" else ""
            }
            whole >= 99_500L -> {
                val thousands = round(whole, 1_000L)
                val l = thousands / 100
                val t = thousands % 100
                "$l $lakh" + if (t > 0) " $t $thousand" else ""
            }
            whole >= 1_000L -> "${round(whole, 1_000L)} $thousand"
            else -> whole.toString()
        }
        val taka = if (withTaka) (if (bn) " টাকা" else " taka") else ""
        return digits((if (neg) "-" else "") + text + taka)
    }

    /** "৳50L", "৳8.5Cr", "৳80K" (or Bangla "৳৫০ লাখ", "৳৮.৫ কোটি", "৳৮০ হাজার") — for small pills. */
    fun short(amount: String, currency: String = "BDT"): String {
        val v = amount.toBigDecimalOrNull() ?: return amount
        if (currency.uppercase() != "BDT") return full(amount, currency)
        val crore = BigDecimal("10000000")
        val lakh = BigDecimal("100000")
        val thousand = BigDecimal("1000")
        fun fmt(x: BigDecimal) = x.setScale(1, RoundingMode.HALF_UP).stripTrailingZeros().toPlainString()
        val bn = isBangla()
        return when {
            v.abs() >= crore -> digits("৳" + fmt(v.divide(crore)) + if (bn) " কোটি" else "Cr")
            v.abs() >= lakh -> digits("৳" + fmt(v.divide(lakh)) + if (bn) " লাখ" else "L")
            v.abs() >= thousand -> digits("৳" + fmt(v.divide(thousand)) + if (bn) " হাজার" else "K")
            else -> full(amount, currency)
        }
    }
}
