package com.zamzamint.ims.platform

import com.ionspin.kotlin.bignum.integer.BigInteger

/*
 * java.math.BigDecimal's rules on the web: a value is an exact big integer ("unscaled") and a
 * scale, value = unscaled × 10^-scale. Same results as Android for every member the app uses.
 */

actual enum class RoundingMode { UP, DOWN, CEILING, FLOOR, HALF_UP, HALF_DOWN, HALF_EVEN, UNNECESSARY }

private val TEN = BigInteger.fromInt(10)
private fun tenPow(n: Int): BigInteger = if (n <= 0) BigInteger.ONE else TEN.pow(n.toLong())

/** n / d rounded to a whole number with [mode] (d != 0). */
private fun roundDiv(n: BigInteger, d: BigInteger, mode: RoundingMode): BigInteger {
    val qr = n.divrem(d)
    val q = qr.quotient
    val r = qr.remainder
    if (r.isZero()) return q
    val sign = n.signum() * d.signum()
    val half = (r.abs() * BigInteger.TWO).compareTo(d.abs())
    val awayFromZero = when (mode) {
        RoundingMode.UP -> true
        RoundingMode.DOWN -> false
        RoundingMode.CEILING -> sign > 0
        RoundingMode.FLOOR -> sign < 0
        RoundingMode.HALF_UP -> half >= 0
        RoundingMode.HALF_DOWN -> half > 0
        RoundingMode.HALF_EVEN -> half > 0 || (half == 0 && !(q.rem(BigInteger.TWO)).isZero())
        RoundingMode.UNNECESSARY -> throw ArithmeticException("Rounding necessary")
    }
    return if (awayFromZero) q + BigInteger.fromInt(sign) else q
}

actual class BigDecimal private constructor(
    private val unscaled: BigInteger,
    private val scale: Int,
) : Comparable<BigDecimal> {

    actual constructor(value: String) : this(parse(value))
    actual constructor(value: Int) : this(BigInteger.fromInt(value), 0)
    actual constructor(value: Long) : this(BigInteger.fromLong(value), 0)
    actual constructor(value: Double) : this(exact(value))
    private constructor(p: Pair<BigInteger, Int>) : this(p.first, p.second)

    private fun withScale(s: Int): BigInteger = if (s >= scale) unscaled * tenPow(s - scale) else error("scale down")

    actual fun add(augend: BigDecimal): BigDecimal {
        val s = maxOf(scale, augend.scale)
        return BigDecimal(withScale(s) + augend.withScale(s), s)
    }

    actual fun subtract(subtrahend: BigDecimal): BigDecimal {
        val s = maxOf(scale, subtrahend.scale)
        return BigDecimal(withScale(s) - subtrahend.withScale(s), s)
    }

    actual fun multiply(multiplicand: BigDecimal): BigDecimal =
        BigDecimal(unscaled * multiplicand.unscaled, scale + multiplicand.scale)

    actual fun divide(divisor: BigDecimal): BigDecimal {
        if (divisor.unscaled.isZero()) throw ArithmeticException(if (unscaled.isZero()) "Division undefined" else "Division by zero")
        val preferred = scale - divisor.scale
        if (unscaled.isZero()) return BigDecimal(BigInteger.ZERO, maxOf(preferred, 0).let { preferred })
        // The smallest scale >= preferred at which the quotient is exact (Java's rule).
        for (extra in 0..400) {
            val n = unscaled * tenPow(extra)
            val qr = n.divrem(divisor.unscaled)
            if (qr.remainder.isZero()) return BigDecimal(qr.quotient, preferred + extra)
        }
        throw ArithmeticException("Non-terminating decimal expansion; no exact representable decimal result.")
    }

    actual fun divide(divisor: BigDecimal, scale: Int, roundingMode: RoundingMode): BigDecimal {
        if (divisor.unscaled.isZero()) throw ArithmeticException("Division by zero")
        // result unscaled = this.unscaled * 10^(scale - this.scale + divisor.scale) / divisor.unscaled
        val k = scale - this.scale + divisor.scale
        val n = if (k >= 0) unscaled * tenPow(k) else unscaled
        val d = if (k >= 0) divisor.unscaled else divisor.unscaled * tenPow(-k)
        return BigDecimal(roundDiv(n, d, roundingMode), scale)
    }

    actual fun negate(): BigDecimal = BigDecimal(unscaled.negate(), scale)
    actual fun abs(): BigDecimal = if (unscaled.signum() < 0) negate() else this
    actual fun signum(): Int = unscaled.signum()
    actual fun scale(): Int = scale

    actual fun setScale(newScale: Int, roundingMode: RoundingMode): BigDecimal = when {
        newScale == scale -> this
        newScale > scale -> BigDecimal(unscaled * tenPow(newScale - scale), newScale)
        else -> BigDecimal(roundDiv(unscaled, tenPow(scale - newScale), roundingMode), newScale)
    }

    actual fun setScale(newScale: Int): BigDecimal = setScale(newScale, RoundingMode.UNNECESSARY)

    actual fun stripTrailingZeros(): BigDecimal {
        if (unscaled.isZero()) return BigDecimal(BigInteger.ZERO, 0)
        var u = unscaled
        var s = scale
        while (true) {
            val qr = u.divrem(TEN)
            if (!qr.remainder.isZero()) break
            u = qr.quotient
            s -= 1
        }
        return BigDecimal(u, s)
    }

    actual fun toPlainString(): String {
        val digits = unscaled.abs().toString(10)
        val neg = unscaled.signum() < 0
        val body = when {
            scale <= 0 -> if (unscaled.isZero()) "0" else digits + "0".repeat(-scale)
            digits.length > scale -> digits.substring(0, digits.length - scale) + "." + digits.substring(digits.length - scale)
            else -> "0." + "0".repeat(scale - digits.length) + digits
        }
        return if (neg) "-$body" else body
    }

    /** Java's BigDecimal.toString(): plain unless the exponent is large or small. */
    override fun toString(): String {
        val digits = unscaled.abs().toString(10)
        val adjusted = -scale.toLong() + (digits.length - 1)
        if (scale >= 0 && adjusted >= -6) return toPlainString()
        val neg = if (unscaled.signum() < 0) "-" else ""
        val mantissa = if (digits.length > 1) digits[0] + "." + digits.substring(1) else digits
        val exp = if (adjusted >= 0) "E+$adjusted" else "E$adjusted"
        return neg + mantissa + exp
    }

    actual override fun compareTo(other: BigDecimal): Int {
        val s = maxOf(scale, other.scale)
        return withScale(s).compareTo(other.withScale(s))
    }

    /** Like Java: equal only when value AND scale are equal (2.0 != 2.00). */
    override fun equals(other: Any?): Boolean =
        other is BigDecimal && other.scale == scale && other.unscaled == unscaled

    override fun hashCode(): Int = 31 * unscaled.hashCode() + scale

    private fun wholePart(): BigInteger = if (scale <= 0) unscaled * tenPow(-scale) else unscaled.divrem(tenPow(scale)).quotient

    actual fun toDouble(): Double = toString().toDouble()
    actual fun toFloat(): Float = toString().toFloat()
    actual fun toLong(): Long = wholePart().longValue(false)
    actual fun toInt(): Int = wholePart().intValue(false)

    private companion object {
        /** Java BigDecimal(String) grammar: sign, digits, optional fraction, optional exponent. */
        /** The exact value of a double: mantissa × 2^exponent written as a decimal (Java's BigDecimal(double)). */
        fun exact(value: Double): Pair<BigInteger, Int> {
            if (value.isNaN() || value.isInfinite()) throw NumberFormatException("Infinite or NaN")
            if (value == 0.0) return BigInteger.ZERO to 0
            val bits = value.toRawBits()
            val negative = bits < 0
            val exponentBits = ((bits shr 52) and 0x7FF).toInt()
            var mantissa = bits and 0xFFFFFFFFFFFFFL
            var exponent: Int
            if (exponentBits == 0) {
                exponent = -1074
            } else {
                mantissa = mantissa or (1L shl 52)
                exponent = exponentBits - 1075
            }
            while (mantissa != 0L && (mantissa and 1L) == 0L) { mantissa = mantissa shr 1; exponent++ }
            var unscaled = BigInteger.fromLong(mantissa)
            var scale = 0
            if (exponent >= 0) {
                unscaled *= BigInteger.TWO.pow(exponent)
            } else {
                // m / 2^k = m × 5^k / 10^k
                unscaled *= BigInteger.fromInt(5).pow(-exponent)
                scale = -exponent
            }
            return (if (negative) unscaled.negate() else unscaled) to scale
        }

        fun parse(text: String): Pair<BigInteger, Int> {
            val m = Regex("^([+-]?)(\\d*)(?:\\.(\\d*))?(?:[eE]([+-]?\\d+))?$").matchEntire(text)
                ?: throw NumberFormatException("Character array is missing \"exponent\" mark 'e' or 'E'.")
            val (sign, whole, frac, exp) = m.destructured
            if (whole.isEmpty() && frac.isEmpty()) throw NumberFormatException("No digits found.")
            val digits = (whole + frac).trimStart('0').ifEmpty { "0" }
            var u = BigInteger.parseString(digits, 10)
            if (sign == "-") u = u.negate()
            val s = frac.length - (exp.ifEmpty { "0" }.toInt())
            return u to s
        }
    }
}

/** Kotlin's JVM toBigDecimalOrNull() accepts the same texts as BigDecimal(String) (no spaces, no NaN). */
actual fun String.toBigDecimalOrNull(): BigDecimal? = runCatching { BigDecimal(this) }.getOrNull()
