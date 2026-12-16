package com.zamzamint.ims.platform

import android.app.DatePickerDialog
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.ui.platform.LocalContext
import com.zamzamint.ims.platform.time.LocalDate

@Composable
actual fun rememberDatePicker(onPicked: (LocalDate) -> Unit): (start: LocalDate, min: LocalDate?, max: LocalDate?) -> Unit {
    val context = LocalContext.current
    val picked = rememberUpdatedState(onPicked)
    return remember(context) {
        { start, min, max ->
            DatePickerDialog(context, { _, y, m, d -> picked.value(LocalDate.of(y, m + 1, d)) }, start.year, start.monthValue - 1, start.dayOfMonth)
                .apply {
                    // The same limits as before: the end of the latest day / the start of the earliest.
                    if (max != null) datePicker.maxDate = if (max.toEpochDay() >= LocalDate.now().toEpochDay()) nowMillis() else dayMillis(max)
                    if (min != null) datePicker.minDate = if (min.toEpochDay() == LocalDate.now().toEpochDay()) nowMillis() - 1000 else dayMillis(min)
                }
                .show()
        }
    }
}

private fun dayMillis(day: LocalDate): Long =
    day.atStartOfDay(com.zamzamint.ims.platform.time.ZoneId.systemDefault()).toInstant().toEpochMilli()
