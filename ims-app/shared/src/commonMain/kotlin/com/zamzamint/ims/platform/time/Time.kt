package com.zamzamint.ims.platform.time

import com.zamzamint.ims.data.AppLanguage
import kotlinx.datetime.DatePeriod
import kotlinx.datetime.TimeZone
import kotlinx.datetime.UtcOffset
import kotlinx.datetime.number
import kotlinx.datetime.plus
import kotlinx.datetime.minus
import kotlinx.datetime.toInstant
import kotlinx.datetime.toLocalDateTime
import kotlinx.datetime.atStartOfDayIn
import kotlinx.datetime.daysUntil
import kotlin.time.Clock
import kotlin.time.Instant as KInstant

/*
 * The small part of java.time the screens use, written once for Android and the web
 * (WEB-IPHONE-PLAN.md §2), so the screens keep their java.time code: only the imports changed.
 * Dates are kotlinx-datetime underneath. Month names are CLDR's (the same as Android's).
 * AndroidHostTest JavaTimeParityTest checks every member against real java.time.
 */

/** java.util.Locale, only for choosing month names (Bangla or English). */
class Locale private constructor(val language: String) {
    override fun toString(): String = language
    override fun equals(other: Any?): Boolean = other is Locale && other.language == language
    override fun hashCode(): Int = language.hashCode()

    companion object {
        val US: Locale = Locale("en")
        val ENGLISH: Locale = US
        /** The app's language (the in-app বাংলা / English switch), like Locale.getDefault() on Android. */
        fun getDefault(): Locale = Locale(AppLanguage.activeTag)
        fun forLanguageTag(tag: String): Locale = Locale(if (tag.startsWith("bn")) "bn" else "en")
    }
}

enum class TextStyle { FULL, SHORT, NARROW }

enum class Month {
    JANUARY, FEBRUARY, MARCH, APRIL, MAY, JUNE, JULY, AUGUST, SEPTEMBER, OCTOBER, NOVEMBER, DECEMBER;

    val value: Int get() = ordinal + 1

    fun getDisplayName(style: TextStyle, locale: Locale): String = when (style) {
        TextStyle.FULL -> Names.full(locale)[ordinal]
        TextStyle.SHORT -> Names.short(locale)[ordinal]
        TextStyle.NARROW -> Names.short(locale)[ordinal].take(1)
    }

    companion object {
        fun of(month: Int): Month = entries[month - 1]
    }
}

internal object Names {
    private val enShort = listOf("Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec")
    private val enFull = listOf("January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December")
    private val bnShort = listOf("জানু", "ফেব", "মার্চ", "এপ্রি", "মে", "জুন", "জুল", "আগ", "সেপ", "অক্টো", "নভে", "ডিসে")
    private val bnFull = listOf("জানুয়ারী", "ফেব্রুয়ারী", "মার্চ", "এপ্রিল", "মে", "জুন", "জুলাই", "আগস্ট", "সেপ্টেম্বর", "অক্টোবর", "নভেম্বর", "ডিসেম্বর")
    fun short(l: Locale) = if (l.language == "bn") bnShort else enShort
    fun full(l: Locale) = if (l.language == "bn") bnFull else enFull
}

private fun two(n: Int) = n.toString().padStart(2, '0')
private fun four(n: Int) = n.toString().padStart(4, '0')

/** java.time.ZoneId: only the phone's / browser's own zone is used by the app. */
class ZoneId private constructor(internal val tz: TimeZone) {
    override fun toString(): String = tz.id
    companion object {
        fun systemDefault(): ZoneId = ZoneId(TimeZone.currentSystemDefault())
    }
}

class LocalTime internal constructor(val hour: Int, val minute: Int, val second: Int = 0) : Comparable<LocalTime> {
    /** ISO like java.time: "HH:mm", or "HH:mm:ss" when there are seconds. */
    override fun toString(): String = two(hour) + ":" + two(minute) + if (second != 0) ":" + two(second) else ""
    override fun compareTo(other: LocalTime): Int = compareValuesBy(this, other, { it.hour }, { it.minute }, { it.second })
    override fun equals(other: Any?): Boolean = other is LocalTime && compareTo(other) == 0
    override fun hashCode(): Int = (hour * 60 + minute) * 60 + second

    companion object {
        fun now(): LocalTime = LocalDateTime.now().toLocalTime()
        fun of(hour: Int, minute: Int): LocalTime = LocalTime(hour, minute)
    }
}

class LocalDate internal constructor(internal val d: kotlinx.datetime.LocalDate) : Comparable<LocalDate> {
    val year: Int get() = d.year
    val monthValue: Int get() = d.month.number
    val dayOfMonth: Int get() = d.day
    val month: Month get() = Month.of(monthValue)
    val dayOfYear: Int get() = d.dayOfYear
    fun lengthOfMonth(): Int = YearMonth(year, monthValue).lengthOfMonth()

    fun plusDays(days: Long): LocalDate = LocalDate(d.plus(DatePeriod(days = days.toInt())))
    fun minusDays(days: Long): LocalDate = plusDays(-days)
    fun plusMonths(months: Long): LocalDate = LocalDate(d.plus(DatePeriod(months = months.toInt())))
    fun minusMonths(months: Long): LocalDate = plusMonths(-months)
    fun plusYears(years: Long): LocalDate = LocalDate(d.plus(DatePeriod(years = years.toInt())))
    fun minusYears(years: Long): LocalDate = plusYears(-years)
    fun withDayOfMonth(day: Int): LocalDate = of(year, monthValue, day)
    fun withDayOfYear(day: Int): LocalDate = LocalDate(kotlinx.datetime.LocalDate(year, 1, 1).plus(DatePeriod(days = day - 1)))

    fun isBefore(other: LocalDate): Boolean = d < other.d
    /** Days since 1970-01-01 (java.time's toEpochDay). */
    fun toEpochDay(): Long = d.toEpochDays().toLong()
    fun isAfter(other: LocalDate): Boolean = d > other.d
    override fun compareTo(other: LocalDate): Int = d.compareTo(other.d)
    override fun equals(other: Any?): Boolean = other is LocalDate && other.d == d
    override fun hashCode(): Int = d.hashCode()
    /** ISO "2026-12-15", like java.time. */
    override fun toString(): String = four(year) + "-" + two(monthValue) + "-" + two(dayOfMonth)

    fun format(formatter: DateTimeFormatter): String = formatter.format(this, null)
    fun atStartOfDay(zone: ZoneId): ZonedDateTime = ZonedDateTime(d.atStartOfDayIn(zone.tz), zone)
    fun atTime(hour: Int, minute: Int): LocalDateTime = LocalDateTime(this, LocalTime(hour, minute))

    companion object {
        fun now(): LocalDate = LocalDateTime.now().toLocalDate()
        fun of(year: Int, month: Int, dayOfMonth: Int): LocalDate = LocalDate(kotlinx.datetime.LocalDate(year, month, dayOfMonth))
        fun ofEpochDay(day: Long): LocalDate = LocalDate(kotlinx.datetime.LocalDate.fromEpochDays(day.toInt()))
        /** Strict ISO "yyyy-MM-dd" (java.time's ISO_LOCAL_DATE); throws on anything else. */
        fun parse(text: CharSequence): LocalDate {
            val s = text.toString()
            require(Regex("^\\d{4}-\\d{2}-\\d{2}$").matches(s)) { "Text '$s' could not be parsed" }
            return of(s.substring(0, 4).toInt(), s.substring(5, 7).toInt(), s.substring(8, 10).toInt())
        }
    }
}

class LocalDateTime internal constructor(private val date: LocalDate, private val time: LocalTime) : Comparable<LocalDateTime> {
    val year: Int get() = date.year
    val hour: Int get() = time.hour
    val minute: Int get() = time.minute
    fun toLocalDate(): LocalDate = date
    fun toLocalTime(): LocalTime = time
    fun format(formatter: DateTimeFormatter): String = formatter.format(date, time)
    fun atZone(zone: ZoneId): ZonedDateTime = ZonedDateTime(toKotlin().toInstant(zone.tz), zone)
    internal fun toKotlin() = kotlinx.datetime.LocalDateTime(date.year, date.monthValue, date.dayOfMonth, time.hour, time.minute, time.second)
    override fun compareTo(other: LocalDateTime): Int = compareValuesBy(this, other, { it.date }, { it.time })
    override fun equals(other: Any?): Boolean = other is LocalDateTime && other.date == date && other.time == time
    override fun hashCode(): Int = date.hashCode() * 31 + time.hashCode()
    override fun toString(): String = "${date}T$time"

    companion object {
        fun now(): LocalDateTime = from(Clock.System.now().toLocalDateTime(TimeZone.currentSystemDefault()))
        internal fun from(k: kotlinx.datetime.LocalDateTime) = LocalDateTime(LocalDate(k.date), LocalTime(k.hour, k.minute, k.second))
        /** ISO "yyyy-MM-ddTHH:mm[:ss[.fraction]]". */
        fun parse(text: CharSequence): LocalDateTime = from(kotlinx.datetime.LocalDateTime.parse(text.toString()))
    }
}

/** A moment shown in the phone's zone (java.time.ZonedDateTime). */
class ZonedDateTime internal constructor(internal val instant: KInstant, val zone: ZoneId) : Comparable<ZonedDateTime> {
    private val local get() = LocalDateTime.from(instant.toLocalDateTime(zone.tz))
    fun toLocalDate(): LocalDate = local.toLocalDate()
    fun toLocalTime(): LocalTime = local.toLocalTime()
    fun toLocalDateTime(): LocalDateTime = local
    fun toInstant(): Instant = Instant(instant)
    fun format(formatter: DateTimeFormatter): String = local.format(formatter)
    override fun compareTo(other: ZonedDateTime): Int = instant.compareTo(other.instant)
    override fun equals(other: Any?): Boolean = other is ZonedDateTime && other.instant == instant
    override fun hashCode(): Int = instant.hashCode()

    companion object {
        fun now(zone: ZoneId): ZonedDateTime = ZonedDateTime(Clock.System.now(), zone)
    }
}

class Instant internal constructor(internal val i: KInstant) {
    fun toEpochMilli(): Long = i.toEpochMilliseconds()
}

/** java.time.OffsetDateTime: only parse() + atZoneSameInstant() are used ("2026-12-15T10:00:00+06:00"). */
class OffsetDateTime private constructor(private val instant: KInstant) {
    fun atZoneSameInstant(zone: ZoneId): ZonedDateTime = ZonedDateTime(instant, zone)

    companion object {
        fun parse(text: CharSequence): OffsetDateTime {
            val s = text.toString()
            // java.time needs an offset ("Z" or "+06:00"); without one it throws, as here.
            val m = Regex("^(\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}(?::\\d{2}(?:\\.\\d{1,9})?)?)(Z|[+-]\\d{2}:\\d{2})$").matchEntire(s)
                ?: throw IllegalArgumentException("Text '$s' could not be parsed")
            val local = kotlinx.datetime.LocalDateTime.parse(m.groupValues[1])
            val offset = UtcOffset.parse(m.groupValues[2])
            return OffsetDateTime(local.toInstant(offset))
        }
    }
}

class Duration private constructor(private val millis: Long) {
    fun toMinutes(): Long = millis / 60_000L
    fun toHours(): Long = millis / 3_600_000L
    fun toDays(): Long = millis / 86_400_000L

    companion object {
        fun between(start: ZonedDateTime, end: ZonedDateTime): Duration =
            Duration((end.instant - start.instant).inWholeMilliseconds)
    }
}

class YearMonth internal constructor(val year: Int, val monthValue: Int) : Comparable<YearMonth> {
    val month: Month get() = Month.of(monthValue)
    fun plusMonths(months: Long): YearMonth {
        val total = year * 12L + (monthValue - 1) + months
        return YearMonth(Math.floorDiv(total, 12L).toInt(), Math.floorMod(total, 12L).toInt() + 1)
    }
    fun minusMonths(months: Long): YearMonth = plusMonths(-months)
    fun lengthOfMonth(): Int {
        val first = kotlinx.datetime.LocalDate(year, monthValue, 1)
        return first.daysUntil(first.plus(DatePeriod(months = 1)))
    }
    fun atDay(day: Int): LocalDate = LocalDate.of(year, monthValue, day)
    fun atEndOfMonth(): LocalDate = atDay(lengthOfMonth())
    fun isBefore(other: YearMonth): Boolean = this < other
    fun isAfter(other: YearMonth): Boolean = this > other
    fun format(formatter: DateTimeFormatter): String = formatter.format(atDay(1), null)
    override fun compareTo(other: YearMonth): Int = compareValuesBy(this, other, { it.year }, { it.monthValue })
    override fun equals(other: Any?): Boolean = other is YearMonth && other.year == year && other.monthValue == monthValue
    override fun hashCode(): Int = year * 12 + monthValue
    override fun toString(): String = four(year) + "-" + two(monthValue)

    companion object {
        fun now(): YearMonth = from(LocalDate.now())
        fun from(date: LocalDate): YearMonth = YearMonth(date.year, date.monthValue)
        fun of(year: Int, month: Int): YearMonth = YearMonth(year, month)
    }
}

private object Math {
    fun floorDiv(a: Long, b: Long): Long = a.floorDiv(b)
    fun floorMod(a: Long, b: Long): Long = a.mod(b)
}

/** java.time.temporal.ChronoUnit: only DAYS.between(dates) is used. */
enum class ChronoUnit {
    DAYS;

    fun between(start: LocalDate, end: LocalDate): Long = start.d.daysUntil(end.d).toLong()
}

/**
 * java.time.format.DateTimeFormatter.ofPattern(): the letters the app uses —
 * d dd M MM MMM MMMM yy yyyy H HH h hh m mm s ss a, and 'quoted text'.
 * Digits stay ASCII (like java.time); screens turn them Bangla with Money.digits.
 */
class DateTimeFormatter private constructor(private val tokens: List<Pair<Char?, String>>, private val locale: Locale?) {

    internal fun format(date: LocalDate, time: LocalTime?): String {
        val l = locale ?: Locale.getDefault()
        val sb = StringBuilder()
        for ((letter, text) in tokens) {
            if (letter == null) { sb.append(text); continue }
            val n = text.length
            fun needTime(): LocalTime = time ?: throw IllegalArgumentException("Unsupported field: $letter")
            when (letter) {
                'd' -> sb.append(date.dayOfMonth.toString().padStart(n, '0'))
                'M', 'L' -> sb.append(
                    when {
                        n >= 4 -> Names.full(l)[date.monthValue - 1]
                        n == 3 -> Names.short(l)[date.monthValue - 1]
                        else -> date.monthValue.toString().padStart(n, '0')
                    },
                )
                'y', 'u' -> sb.append(if (n == 2) two(date.year % 100) else date.year.toString().padStart(n, '0'))
                'H' -> sb.append(needTime().hour.toString().padStart(n, '0'))
                'h' -> sb.append((needTime().hour % 12).let { if (it == 0) 12 else it }.toString().padStart(n, '0'))
                'm' -> sb.append(needTime().minute.toString().padStart(n, '0'))
                's' -> sb.append(needTime().second.toString().padStart(n, '0'))
                'a' -> sb.append(if (needTime().hour < 12) "AM" else "PM")
                else -> throw IllegalArgumentException("Unknown pattern letter: $letter")
            }
        }
        return sb.toString()
    }

    companion object {
        fun ofPattern(pattern: String): DateTimeFormatter = ofPattern(pattern, Locale.getDefault())

        fun ofPattern(pattern: String, locale: Locale): DateTimeFormatter = DateTimeFormatter(tokenize(pattern), locale)

        private fun tokenize(p: String): List<Pair<Char?, String>> {
            val out = mutableListOf<Pair<Char?, String>>()
            var i = 0
            while (i < p.length) {
                val c = p[i]
                when {
                    c == '\'' -> {
                        val end = p.indexOf('\'', i + 1).let { if (it < 0) p.length else it }
                        out += null to (if (end == i + 1) "'" else p.substring(i + 1, end))
                        i = end + 1
                    }
                    c.isLetter() -> {
                        var j = i
                        while (j < p.length && p[j] == c) j++
                        out += c to p.substring(i, j)
                        i = j
                    }
                    else -> { out += null to c.toString(); i++ }
                }
            }
            return out
        }
    }
}
