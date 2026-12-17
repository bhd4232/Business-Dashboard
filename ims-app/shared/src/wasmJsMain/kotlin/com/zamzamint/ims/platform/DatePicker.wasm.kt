package com.zamzamint.ims.platform

import com.zamzamint.ims.*
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.Res as R

private const val DAY_MS = 86_400_000L

private class DateAsk(val start: LocalDate, val min: LocalDate?, val max: LocalDate?)

@OptIn(ExperimentalMaterial3Api::class)
@Composable
actual fun rememberDatePicker(onPicked: (LocalDate) -> Unit): (start: LocalDate, min: LocalDate?, max: LocalDate?) -> Unit {
    var ask by remember { mutableStateOf<DateAsk?>(null) }
    val picked by rememberUpdatedState(onPicked)
    ask?.let { a ->
        val minDay = a.min?.toEpochDay()
        val maxDay = a.max?.toEpochDay()
        val state = rememberDatePickerState(
            initialSelectedDateMillis = a.start.toEpochDay() * DAY_MS,
            selectableDates = object : SelectableDates {
                override fun isSelectableDate(utcTimeMillis: Long): Boolean {
                    val day = utcTimeMillis.floorDiv(DAY_MS)
                    return (minDay == null || day >= minDay) && (maxDay == null || day <= maxDay)
                }
                override fun isSelectableYear(year: Int): Boolean =
                    (a.min == null || year >= a.min.year) && (a.max == null || year <= a.max.year)
            },
        )
        DatePickerDialog(
            onDismissRequest = { ask = null },
            confirmButton = {
                TextButton(onClick = {
                    state.selectedDateMillis?.let { picked(LocalDate.ofEpochDay(it.floorDiv(DAY_MS))) }
                    ask = null
                }) { Text(stringResource(R.string.confirm)) }
            },
            dismissButton = {
                TextButton(onClick = { ask = null }) { Text(stringResource(R.string.cancel)) }
            },
        ) { DatePicker(state) }
    }
    return remember { { start, min, max -> ask = DateAsk(start, min, max) } }
}
