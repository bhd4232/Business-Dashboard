package com.zamzamint.ims.platform

/*
 * Exact decimal numbers for money shown and typed in the app (WEB-IPHONE-PLAN.md §2).
 * Android: exactly java.math.BigDecimal (a type alias), so nothing changes there.
 * Web: the same rules (scale, rounding, toPlainString) on an exact big integer.
 * Only the members the app uses are declared; add one here (and in the web class) when needed.
 */

expect enum class RoundingMode { UP, DOWN, CEILING, FLOOR, HALF_UP, HALF_DOWN, HALF_EVEN, UNNECESSARY }

expect class BigDecimal : Comparable<BigDecimal> {
    constructor(value: String)
    constructor(value: Int)
    constructor(value: Long)
    /** The double's exact binary value (like Java's `new BigDecimal(double)`). */
    constructor(value: Double)

    fun add(augend: BigDecimal): BigDecimal
    fun subtract(subtrahend: BigDecimal): BigDecimal
    fun multiply(multiplicand: BigDecimal): BigDecimal
    /** Exact division; throws ArithmeticException when the result does not end (like Java). */
    fun divide(divisor: BigDecimal): BigDecimal
    fun divide(divisor: BigDecimal, scale: Int, roundingMode: RoundingMode): BigDecimal
    fun negate(): BigDecimal
    fun abs(): BigDecimal
    fun signum(): Int
    fun scale(): Int
    fun setScale(newScale: Int, roundingMode: RoundingMode): BigDecimal
    /** Same number with [newScale] decimals; throws ArithmeticException when that would round (like Java). */
    fun setScale(newScale: Int): BigDecimal
    fun stripTrailingZeros(): BigDecimal
    fun toPlainString(): String
    fun toDouble(): Double
    fun toFloat(): Float
    /** Whole part, like java.math.BigDecimal.toLong() (drops decimals). */
    fun toLong(): Long
    fun toInt(): Int
    override fun compareTo(other: BigDecimal): Int
}

/** Same as Kotlin's JVM `String.toBigDecimalOrNull()`. */
expect fun String.toBigDecimalOrNull(): BigDecimal?

/** Same as Kotlin's JVM `String.toBigDecimal()`. */
fun String.toBigDecimal(): BigDecimal = toBigDecimalOrNull() ?: throw NumberFormatException("Not a number: $this")

fun Int.toBigDecimal(): BigDecimal = BigDecimal(this)
fun Long.toBigDecimal(): BigDecimal = BigDecimal(this)
fun Double.toBigDecimal(): BigDecimal = BigDecimal(this.toString())

/** java.math.BigDecimal.ZERO / ONE (static fields cannot be declared on an expect class). */
val DecimalZero: BigDecimal = BigDecimal(0)
val DecimalOne: BigDecimal = BigDecimal(1)

operator fun BigDecimal.plus(other: BigDecimal): BigDecimal = add(other)
operator fun BigDecimal.minus(other: BigDecimal): BigDecimal = subtract(other)
operator fun BigDecimal.times(other: BigDecimal): BigDecimal = multiply(other)
operator fun BigDecimal.unaryMinus(): BigDecimal = negate()

/** The sum of [selector] over the list (Kotlin's JVM `sumOf` for BigDecimal, on every platform). */
inline fun <T> Iterable<T>.sumOfDecimal(selector: (T) -> BigDecimal): BigDecimal {
    var sum = DecimalZero
    for (element in this) sum = sum.add(selector(element))
    return sum
}
