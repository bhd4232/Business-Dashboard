package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import com.zamzamint.ims.platform.time.LocalDate

/**
 * Remembers "choose a day" (WEB-IPHONE-PLAN.md §2). Android: the phone's own calendar dialog, as
 * before; web: the Material calendar in a dialog. Call the returned function with the day to start on
 * and the earliest / latest day allowed (null = no limit); [onPicked] gets the chosen day.
 */
@Composable
expect fun rememberDatePicker(onPicked: (LocalDate) -> Unit): (start: LocalDate, min: LocalDate?, max: LocalDate?) -> Unit
