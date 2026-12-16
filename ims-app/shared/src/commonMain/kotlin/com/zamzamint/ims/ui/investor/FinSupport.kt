package com.zamzamint.ims.ui.investor

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.theme.Fin
import kotlinx.coroutines.launch

/*
 * Small helpers the investor pages need, kept in the investor package so the shared
 * office / staff files stay as they are (owner 2026-12-09: never overlap with the
 * Staff redesign). Same behaviour as the office versions in ui/pages.
 */

/** The app's language ("bn" / "en"). */
internal fun appLanguage(): String = AppLanguage.current()

internal fun setAppLanguage(tag: String) {
    AppLanguage.set(tag)
}

/** Opens a downloaded file with something on the device that can show it. */
internal suspend fun openFile(file: com.zamzamint.ims.data.DocFile, noApp: String) = com.zamzamint.ims.ui.components.openDoc(file, noApp)

/**
 * The password change (current + new + again), with the same checks as the office's
 * Profile page: both filled, the two new ones equal; the server applies the portal's rule.
 */
@Composable
internal fun FinPasswordForm(
    session: Session,
    changePassword: suspend (String, String, String) -> Session,
    onPasswordChanged: (Session) -> Unit,
    onSignedOut: () -> Unit,
    title: @Composable () -> Unit,
) {
    var current by remember { mutableStateOf("") }
    var new by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var localError by remember { mutableStateOf<org.jetbrains.compose.resources.StringResource?>(null) }
    var done by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        title()
        if (session.sample) {
            Text(stringResource(R.string.sample_no_change), color = Fin.Muted, fontSize = 14.sp)
            return@Column
        }
        FinPasswordField(current, { current = it; done = false }, stringResource(R.string.field_current_password))
        FinPasswordField(new, { new = it; done = false }, stringResource(R.string.field_new_password))
        FinPasswordField(confirm, { confirm = it; done = false }, stringResource(R.string.field_confirm_new_password))
        (localError?.let { stringResource(it) } ?: error?.let { errorText(it) })?.let { FinMessage(it, true) }
        if (done) FinMessage(stringResource(R.string.password_changed_note), false)
        FinButton(stringResource(R.string.action_reset_password), onClick = {
            localError = when {
                current.isBlank() || new.isBlank() -> R.string.error_fill_all
                new != confirm -> R.string.error_passwords_differ
                else -> null
            }
            if (localError == null) {
                busy = true
                error = null
                scope.launch {
                    runCatching { changePassword(current, new, confirm) }
                        .onSuccess { s ->
                            current = ""; new = ""; confirm = ""
                            done = true
                            onPasswordChanged(s)
                        }
                        .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
                    busy = false
                }
            }
        }, modifier = Modifier.fillMaxWidth(), busy = busy)
    }
}
