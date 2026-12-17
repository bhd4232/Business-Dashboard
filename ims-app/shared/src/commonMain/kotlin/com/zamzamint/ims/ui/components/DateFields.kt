package com.zamzamint.ims.ui.components

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.*
import com.zamzamint.ims.platform.dayText
import com.zamzamint.ims.platform.rememberDatePicker
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.ui.investor.LocalFinLook
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.Ims

/**
 * A date box that opens the app's calendar (owner 2026-12-17: every date is picked, never typed).
 * [value] and [onChange] use "2026-12-10" (what the server reads); the box shows "10 Dec 2026".
 * [min] / [max] limit the days that can be chosen; [optional] adds "Clear date" under a chosen day.
 */
@Composable
fun PickDateField(
    value: String,
    onChange: (String) -> Unit,
    modifier: Modifier = Modifier.fillMaxWidth(),
    label: String? = null,
    /** The calendar's heading; the field's own name when the form shows it above the field. */
    title: String? = label,
    min: LocalDate? = null,
    max: LocalDate? = null,
    optional: Boolean = false,
    startOn: LocalDate? = null,
) {
    val pick = rememberDatePicker(title) { onChange(it.toString()) }
    val day = runCatching { LocalDate.parse(value.trim()) }.getOrNull()
    val fin = LocalFinLook.current
    Column(modifier) {
        Box(Modifier.fillMaxWidth()) {
            OutlinedTextField(
                value = day?.let { dayText(it) }.orEmpty(),
                onValueChange = {},
                readOnly = true,
                singleLine = true,
                label = label?.let { { Text(it) } },
                placeholder = { Text(stringResource(R.string.wh_pick_date)) },
                trailingIcon = { Icon(CeoIcons.CalendarMonth, contentDescription = null, tint = if (fin) Fin.Ink else Ims.LimeDeep, modifier = Modifier.size(22.dp)) },
                shape = MaterialTheme.shapes.large,
                modifier = Modifier.fillMaxWidth(),
            )
            // A clear layer on top takes the tap (a read-only field would swallow it).
            Box(
                Modifier.matchParentSize().padding(top = if (label != null) 8.dp else 0.dp).clip(RoundedCornerShape(16.dp))
                    .clickable(role = Role.Button) { pick(day ?: startOn ?: LocalDate.now(), min, max) },
            )
        }
        if (optional && day != null) {
            Text(
                stringResource(R.string.wh_clear_date),
                style = MaterialTheme.typography.labelMedium,
                color = Ims.TextMuted,
                modifier = Modifier.padding(top = 4.dp, start = 4.dp).clickable { onChange("") },
            )
        }
    }
}
