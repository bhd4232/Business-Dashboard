package com.zamzamint.ims.platform

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.MutableTransitionState
import androidx.compose.animation.fadeIn
import androidx.compose.animation.scaleIn
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.Text
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.*
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.platform.time.DateTimeFormatter
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.time.Locale
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.StandalonePill
import com.zamzamint.ims.ui.investor.LocalFinLook
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.Ims

private const val DAY_MS = 86_400_000L

private class DateAsk(val start: LocalDate, val min: LocalDate?, val max: LocalDate?)

/**
 * Remembers "choose a day". Call the returned function with the day to start on and the earliest /
 * latest day allowed (null = no limit); [onPicked] gets the chosen day.
 *
 * One calendar on Android and on the web (owner 2026-12-17: every date in the app is picked on a
 * calendar, never typed): the app's white round card, a big "13 Dec 2026" on top, quick chips
 * (Today, Yesterday, Tomorrow — only those allowed), the month grid with the chosen day in lime
 * (black on the investor side), and two pills. Typing a date is switched off.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun rememberDatePicker(title: String? = null, onPicked: (LocalDate) -> Unit): (start: LocalDate, min: LocalDate?, max: LocalDate?) -> Unit {
    var ask by remember { mutableStateOf<DateAsk?>(null) }
    val picked by rememberUpdatedState(onPicked)
    ask?.let { a -> CalendarDialog(a, title, onDismiss = { ask = null }) { day -> ask = null; picked(day) } }
    return remember { { start, min, max -> ask = DateAsk(start, min, max) } }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun CalendarDialog(a: DateAsk, title: String?, onDismiss: () -> Unit, onChoose: (LocalDate) -> Unit) {
    val fin = LocalFinLook.current
    val ink = if (fin) Fin.Ink else Ims.Ink
    val accent = if (fin) Fin.Ink else Ims.Lime
    val onAccent = if (fin) Color.White else Ims.Ink
    val minDay = a.min?.toEpochDay()
    val maxDay = a.max?.toEpochDay()
    fun allowed(day: LocalDate): Boolean = (minDay == null || day.toEpochDay() >= minDay) && (maxDay == null || day.toEpochDay() <= maxDay)
    val first = a.start.takeIf(::allowed) ?: a.max?.takeIf { maxDay != null && a.start.toEpochDay() > maxDay } ?: a.min ?: a.start
    val state = rememberDatePickerState(
        initialSelectedDateMillis = first.toEpochDay() * DAY_MS,
        initialDisplayedMonthMillis = first.toEpochDay() * DAY_MS,
        yearRange = 1930..2100,
        selectableDates = object : SelectableDates {
            override fun isSelectableDate(utcTimeMillis: Long): Boolean {
                val day = utcTimeMillis.floorDiv(DAY_MS)
                return (minDay == null || day >= minDay) && (maxDay == null || day <= maxDay)
            }
            override fun isSelectableYear(year: Int): Boolean =
                (a.min == null || year >= a.min.year) && (a.max == null || year <= a.max.year)
        },
    )
    val chosen = state.selectedDateMillis?.let { LocalDate.ofEpochDay(it.floorDiv(DAY_MS)) }
    val shape = RoundedCornerShape(30.dp)

    Dialog(onDismissRequest = onDismiss, properties = fullWidthDialog(DialogProperties())) {
        val shown = remember { MutableTransitionState(false) }.apply { targetState = true }
        AnimatedVisibility(shown, enter = fadeIn(com.zamzamint.ims.ui.theme.Motion.enter(com.zamzamint.ims.ui.theme.Motion.Menu)) + scaleIn(com.zamzamint.ims.ui.theme.Motion.enter(com.zamzamint.ims.ui.theme.Motion.Modal), initialScale = 0.94f)) {
            Column(
                Modifier
                    .padding(horizontal = 14.dp, vertical = 20.dp)
                    .widthIn(max = 420.dp)
                    .fillMaxWidth()
                    .heightIn(max = screenHeightDp() * 0.92f)
                    .shadow(28.dp, shape, ambientColor = Ims.Shadow.copy(alpha = 0.22f), spotColor = Ims.Shadow.copy(alpha = 0.22f))
                    .clip(shape)
                    .background(Color.White)
                    .background(
                        Brush.radialGradient(
                            colors = if (fin) listOf(Color(0x33FF9A8B), Color(0x14FFC58A), Color.Transparent) else listOf(Color(0x33B8F23A), Color(0x12CCFF4D), Color.Transparent),
                            center = androidx.compose.ui.geometry.Offset(Float.POSITIVE_INFINITY, 0f),
                            radius = 560f,
                        ),
                    )
                    .verticalScroll(rememberScrollState())
                    .padding(top = 18.dp, bottom = 16.dp),
            ) {
                // Head: a round calendar badge, what is being chosen, the chosen day big, and ✕.
                Row(Modifier.fillMaxWidth().padding(horizontal = 20.dp), verticalAlignment = Alignment.CenterVertically) {
                    Box(
                        Modifier.size(46.dp).clip(CircleShape).background(if (fin) Fin.Field else Ims.LimeSoft),
                        contentAlignment = Alignment.Center,
                    ) { Icon(CeoIcons.CalendarMonth, contentDescription = null, tint = if (fin) Fin.Ink else Ims.LimeDeep, modifier = Modifier.size(24.dp)) }
                    Spacer(Modifier.size(12.dp))
                    Column(Modifier.weight(1f)) {
                        Text(title ?: stringResource(R.string.cal_choose_day), fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = Ims.TextMuted, maxLines = 1)
                        Text(
                            chosen?.let { dayText(it, "d MMMM yyyy") } ?: "—",
                            fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = ink, maxLines = 1,
                        )
                    }
                    Box(
                        Modifier.size(36.dp).clip(CircleShape).background(if (fin) Fin.Field else Color(0xFFF2F3EF)).clickable(role = Role.Button, onClick = onDismiss),
                        contentAlignment = Alignment.Center,
                    ) { Icon(CeoIcons.Close, contentDescription = stringResource(R.string.close), tint = ink, modifier = Modifier.size(18.dp)) }
                }
                // Quick days: one tap, no hunting in the grid.
                val today = LocalDate.now()
                val quick = listOf(
                    R.string.cal_today to today,
                    R.string.cal_yesterday to today.minusDays(1),
                    R.string.cal_tomorrow to today.plusDays(1),
                    R.string.cal_week_later to today.plusDays(7),
                    R.string.cal_month_later to today.plusMonths(1),
                ).filter { allowed(it.second) }.let { list ->
                    // Past-only fields get Today / Yesterday; future fields get Today and the later ones.
                    if (maxDay != null && maxDay <= today.toEpochDay()) list.take(2) else list.filter { it.first != R.string.cal_yesterday || minDay == null }.take(4)
                }
                if (quick.isNotEmpty()) {
                    Row(
                        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(start = 20.dp, end = 20.dp, top = 14.dp),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        quick.forEach { (label, day) ->
                            val on = chosen == day
                            Text(
                                stringResource(label), fontSize = 13.sp, fontWeight = if (on) FontWeight.Bold else FontWeight.SemiBold,
                                color = if (on) onAccent else ink,
                                modifier = Modifier.clip(CircleShape)
                                    .background(if (on) accent else Color.White)
                                    .border(1.dp, if (on) accent else Color(0xFFE6E8E2), CircleShape)
                                    .clickable(role = Role.Button) {
                                        state.selectedDateMillis = day.toEpochDay() * DAY_MS
                                        state.displayedMonthMillis = day.withDayOfMonth(1).toEpochDay() * DAY_MS
                                    }
                                    .padding(horizontal = 14.dp, vertical = 7.dp),
                            )
                        }
                    }
                }
                Spacer(Modifier.height(4.dp))
                DatePicker(
                    state = state,
                    title = null,
                    headline = null,
                    showModeToggle = false,
                    colors = DatePickerDefaults.colors(
                        containerColor = Color.Transparent,
                        weekdayContentColor = Ims.TextMuted,
                        navigationContentColor = ink,
                        yearContentColor = ink,
                        currentYearContentColor = ink,
                        selectedYearContentColor = onAccent,
                        selectedYearContainerColor = accent,
                        dayContentColor = ink,
                        disabledDayContentColor = Color(0xFFC9CCC5),
                        selectedDayContentColor = onAccent,
                        selectedDayContainerColor = accent,
                        todayContentColor = if (fin) Fin.Ink else Ims.LimeDeep,
                        todayDateBorderColor = if (fin) Fin.Ink else Ims.LimeDeep,
                        subheadContentColor = ink,
                        dividerColor = Color.Transparent,
                    ),
                    modifier = Modifier.fillMaxWidth(),
                )
                Row(Modifier.fillMaxWidth().padding(horizontal = 20.dp), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Box(Modifier.weight(1f)) { CalendarPill(stringResource(R.string.cancel), primary = false, enabled = true, onClick = onDismiss) }
                    Box(Modifier.weight(1f)) { CalendarPill(stringResource(R.string.cal_choose), primary = true, enabled = chosen != null) { chosen?.let(onChoose) } }
                }
            }
        }
    }
}

@Composable
private fun CalendarPill(text: String, primary: Boolean, enabled: Boolean, onClick: () -> Unit) {
    StandalonePill(text, primary = primary, enabled = enabled, onClick = onClick)
}

/** "13 Dec 2026" (or another [pattern]) in the phone's language and digits. */
fun dayText(day: LocalDate, pattern: String = "d MMM yyyy"): String =
    Money.digits(day.format(DateTimeFormatter.ofPattern(pattern, Locale.getDefault())))

/**
 * "From – to" on the calendar: the first calendar asks for the first day, the second for the last
 * day (not before the first, not after today). [onPicked] gets both. Used by report filters.
 */
@Composable
fun rememberDateRangePicker(onPicked: (from: LocalDate, to: LocalDate) -> Unit): (from: LocalDate?, to: LocalDate?) -> Unit {
    val picked by rememberUpdatedState(onPicked)
    var first by remember { mutableStateOf<LocalDate?>(null) }
    var lastStart by remember { mutableStateOf<LocalDate?>(null) }
    val askTo = rememberDatePicker(stringResource(R.string.cal_range_to)) { to -> first?.let { picked(it, to) } }
    val askFrom = rememberDatePicker(stringResource(R.string.cal_range_from)) { from ->
        first = from
        val today = LocalDate.now()
        askTo((lastStart?.takeIf { it >= from } ?: today).let { if (it > today) today else it }, from, today)
    }
    return remember { { from, to -> lastStart = to; askFrom(from ?: LocalDate.now().withDayOfMonth(1), null, LocalDate.now()) } }
}

/** A report period of "range:2026-12-01:2026-12-10" → the two days, else null. */
fun rangeOf(period: String): Pair<LocalDate, LocalDate>? {
    if (!period.startsWith("range:")) return null
    val parts = period.split(':')
    if (parts.size != 3) return null
    return runCatching { LocalDate.parse(parts[1]) to LocalDate.parse(parts[2]) }.getOrNull()
}

/** The chip text for a range: "1 Dec – 10 Dec" ("1 Dec 2025 – 10 Jan 2026" across years). */
fun rangeText(from: LocalDate, to: LocalDate): String {
    val sameYear = from.year == to.year && to.year == LocalDate.now().year
    val p = if (sameYear) "d MMM" else "d MMM yyyy"
    return if (from == to) dayText(from, p) else dayText(from, p) + " – " + dayText(to, p)
}
