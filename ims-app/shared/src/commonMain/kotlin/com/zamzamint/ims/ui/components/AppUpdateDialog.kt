package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.data.AppUpdate
import com.zamzamint.ims.data.AppUpdate.State
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.theme.Urbanist
import com.zamzamint.ims.ui.investor.LocalFinLook
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton

/**
 * "A new version is ready — Update / Later" (owner 2026-12-17). Drawn over every page, sign-in
 * included, in the side's own window look (ImsAlertDialog: lime on CEO / Staff, the Fin look for
 * investors). Shows only when the Android app found a newer release (data/AppUpdate.kt).
 */
@Composable
fun AppUpdateHost() {
    if (!AppUpdate.visible) return
    val actions = AppUpdate.actions ?: return
    when (val state = AppUpdate.state) {
        is State.Available -> UpdateWindow(
            title = stringResource(R.string.update_available_title),
            body = stringResource(R.string.update_available_body, state.version.toInt()),
            confirm = stringResource(R.string.update_now) to actions::download,
            showIcon = true,
        )
        is State.Downloading -> UpdateWindow(
            title = stringResource(R.string.update_downloading_title),
            body = stringResource(R.string.update_downloading_body),
            confirm = stringResource(R.string.update_hide) to AppUpdate::later,
            showIcon = true,
            dismiss = false,
            progress = state.percent ?: -1,
        )
        is State.Ready -> UpdateWindow(
            title = stringResource(R.string.update_ready_title),
            body = stringResource(R.string.update_ready_body),
            confirm = stringResource(R.string.update_install) to actions::install,
            tone = DialogTone.Success,
        )
        is State.NeedsPermission -> UpdateWindow(
            title = stringResource(R.string.update_permission_title),
            body = stringResource(R.string.update_permission_body),
            confirm = stringResource(R.string.update_allow) to actions::allowInstalls,
            tone = DialogTone.Info,
        )
        is State.Failed -> UpdateWindow(
            title = stringResource(R.string.update_failed_title),
            body = stringResource(R.string.update_failed_body),
            confirm = stringResource(R.string.update_try_again) to actions::download,
            tone = DialogTone.Error,
        )
        State.None -> Unit
    }
}

/**
 * One window for every step. [progress]: null = no bar, -1 = moving bar (size not known yet),
 * 0..100 = percent.
 */
@Composable
private fun UpdateWindow(
    title: String,
    body: String,
    confirm: Pair<String, () -> Unit>,
    showIcon: Boolean = false,
    tone: DialogTone = DialogTone.Success,
    dismiss: Boolean = true,
    progress: Int? = null,
) {
    val fin = LocalFinLook.current
    AlertDialog(
        onDismissRequest = AppUpdate::later,
        tone = tone,
        icon = if (showIcon) ({ Icon(CeoIcons.Download, contentDescription = null, modifier = Modifier.size(26.dp)) }) else null,
        title = { Text(title) },
        text = {
            Column {
                Text(body)
                if (progress != null) {
                    Spacer(Modifier.height(16.dp))
                    UpdateProgress(progress, fin)
                }
            }
        },
        confirmButton = { TextButton(onClick = confirm.second) { Text(confirm.first) } },
        dismissButton = if (dismiss) ({ TextButton(onClick = AppUpdate::later) { Text(stringResource(R.string.update_later)) } }) else null,
    )
}

/** A thin round bar with the percent beside it (lime on CEO / Staff, black on the investor side). */
@Composable
private fun UpdateProgress(percent: Int, fin: Boolean) {
    val bar = if (fin) Fin.Ink else Ims.LimeDeep
    val track = if (fin) Fin.Line else Ims.LimeSoft
    val barModifier = Modifier.fillMaxWidth().height(8.dp).clip(RoundedCornerShape(4.dp))
    Row(verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            if (percent < 0) {
                LinearProgressIndicator(color = bar, trackColor = track, modifier = barModifier, strokeCap = StrokeCap.Round, gapSize = 0.dp)
            } else {
                LinearProgressIndicator(
                    progress = { percent / 100f }, modifier = barModifier, color = bar, trackColor = track,
                    strokeCap = StrokeCap.Round, gapSize = 0.dp, drawStopIndicator = {},
                )
            }
        }
        if (percent >= 0) {
            Spacer(Modifier.width(12.dp))
            Text(
                "$percent%",
                fontSize = 14.sp,
                fontWeight = FontWeight.Bold,
                color = if (fin) Fin.Ink else Color(0xFF111311),
                fontFamily = if (fin) Urbanist else null,
            )
        }
    }
}
