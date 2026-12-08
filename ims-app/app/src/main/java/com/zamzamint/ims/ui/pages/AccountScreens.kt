package com.zamzamint.ims.ui.pages

import android.app.LocaleManager
import android.os.Build
import android.os.LocaleList
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.rounded.Language
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.SwapHoriz
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppRole
import com.zamzamint.ims.data.OfficeMode
import com.zamzamint.ims.data.ProfileInfo
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.auth.ImsField
import com.zamzamint.ims.ui.auth.SubmitButton
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftCard
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.home.erpRoleLabel
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch

/*
 * C9 "More" and C10 Profile (docs/mobile-app/ARCHITECTURE.md). The details are
 * read-only, as on the web; the password rules are the ERP's own (checked on
 * the server, its reason shown as it is).
 */

/** C9: the "More" tab — profile, language, sign out, and a quiet corner switch between Owner 3D & Staff ERP. */
@Composable
fun MoreScreen(
    session: Session,
    officeMode: OfficeMode,
    onSwitchOfficeMode: (() -> Unit)?,
    onProfile: () -> Unit,
    onSignOut: () -> Unit,
    onBack: (() -> Unit)?,
) {
    PageFrame(stringResource(R.string.more_title), session, onBack) {
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            MoreRow(Icons.Rounded.Person, stringResource(R.string.profile), stringResource(R.string.profile_and_password), onProfile)
            LanguageCard()
            MoreRow(Icons.AutoMirrored.Rounded.Logout, stringResource(R.string.sign_out), null, onSignOut)
            if (onSwitchOfficeMode != null) {
                Spacer(Modifier.height(12.dp))
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
                    TextButton(onClick = onSwitchOfficeMode) {
                        Icon(Icons.Rounded.SwapHoriz, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text(
                            stringResource(
                                if (officeMode == OfficeMode.Owner) R.string.switch_to_staff_erp else R.string.switch_to_executive,
                            ),
                            style = MaterialTheme.typography.labelMedium,
                            color = Ims.TextMuted,
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun MoreRow(icon: ImageVector, title: String, note: String?, onClick: () -> Unit) {
    SoftCard(Modifier.fillMaxWidth().pressable(onClick)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            RoundIcon(icon)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                if (note != null) Text(note, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
            }
            Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted)
        }
    }
}

@Composable
private fun RoundIcon(icon: ImageVector) {
    Box(Modifier.size(40.dp).clip(CircleShape).background(Ims.LimeSoft), contentAlignment = Alignment.Center) {
        Icon(icon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(21.dp))
    }
}

/**
 * Bangla / English for this app only (Android 13+ per-app language, no extra library).
 * Older phones follow the phone's own language.
 */
@Composable
private fun LanguageCard() {
    val context = LocalContext.current
    SoftCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            RoundIcon(Icons.Rounded.Language)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.language), style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                    val manager = context.getSystemService(LocaleManager::class.java)
                    val current = manager.applicationLocales.takeIf { !it.isEmpty }?.get(0)?.language
                        ?: context.resources.configuration.locales.get(0).language
                    Row(Modifier.padding(top = 8.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        LanguageChip(stringResource(R.string.language_bangla), current == "bn") { manager.applicationLocales = LocaleList.forLanguageTags("bn") }
                        LanguageChip(stringResource(R.string.language_english), current != "bn") { manager.applicationLocales = LocaleList.forLanguageTags("en") }
                    }
                } else {
                    Text(stringResource(R.string.language_follows_phone), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                }
            }
        }
    }
}

@Composable
private fun LanguageChip(text: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        Modifier.clip(RoundedCornerShape(50)).background(if (selected) Ims.Lime else Ims.SurfaceDim).pressable(onClick).padding(horizontal = 16.dp, vertical = 8.dp),
    ) {
        Text(text, style = MaterialTheme.typography.labelLarge, color = Ims.Ink)
    }
}

/** C10: name, phone / e-mail (read-only) and a password change (current + new + again). */
@Composable
fun ProfileScreen(
    session: Session,
    load: suspend () -> ProfileInfo,
    changePassword: suspend (current: String, new: String, confirm: String) -> Session,
    onPasswordChanged: (Session) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    PageFrame(stringResource(R.string.profile), session, onBack) {
        Loadable(load, onSignedOut) { p ->
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                SoftCard(Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(p.name, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, modifier = Modifier.weight(1f))
                            val badge = if (p.role == AppRole.Office) erpRoleLabel(p.erpRole, p.isOwner) else stringResource(R.string.side_investor)
                            StatusPill(badge, PillTone.Lime)
                        }
                        p.phone?.let { DetailLine(stringResource(R.string.field_phone), it) }
                        p.email?.let { DetailLine(stringResource(R.string.field_email), it) }
                        Text(stringResource(R.string.profile_change_note), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                    }
                }
                PasswordCard(session, p.role, changePassword, onPasswordChanged, onSignedOut)
                Spacer(Modifier.height(24.dp))
            }
        }
    }
}

@Composable
private fun DetailLine(label: String, value: String) {
    Column {
        Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
        Text(value, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
    }
}

@Composable
private fun PasswordCard(
    session: Session,
    role: AppRole,
    changePassword: suspend (String, String, String) -> Session,
    onPasswordChanged: (Session) -> Unit,
    onSignedOut: () -> Unit,
) {
    var current by remember { mutableStateOf("") }
    var new by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var localError by remember { mutableStateOf<Int?>(null) }
    var done by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    SoftCard(Modifier.fillMaxWidth()) {
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Text(stringResource(R.string.change_password), style = MaterialTheme.typography.titleLarge, color = Ims.Ink)
            if (session.sample) {
                Text(stringResource(R.string.sample_no_change), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                return@Column
            }
            ImsField(current, { current = it; done = false }, stringResource(R.string.field_current_password), password = true)
            ImsField(new, { new = it; done = false }, stringResource(R.string.field_new_password), password = true)
            ImsField(confirm, { confirm = it; done = false }, stringResource(R.string.field_confirm_new_password), password = true)
            // The investor portal's rule; staff follow the website's own password rule (the server says which is missing).
            if (role == AppRole.Investor) Text(stringResource(R.string.password_rule), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
            ErrorLine(localError?.let { stringResource(it) } ?: error?.let { errorText(it) })
            if (done) {
                Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Ims.LimeSoft).padding(12.dp)) {
                    Text(stringResource(R.string.password_changed_note), color = Ims.Ink, style = MaterialTheme.typography.bodyMedium)
                }
            }
            SubmitButton(stringResource(R.string.action_reset_password), busy) {
                localError = when {
                    current.isBlank() || new.isBlank() -> R.string.error_fill_all
                    new != confirm -> R.string.error_passwords_differ
                    else -> null
                }
                if (localError != null) return@SubmitButton
                busy = true
                error = null
                scope.launch {
                    runCatching { changePassword(current, new, confirm) }
                        .onSuccess { s ->
                            current = ""; new = ""; confirm = ""
                            done = true
                            onPasswordChanged(s)
                        }
                        .onFailure { e ->
                            if ((e as? com.zamzamint.ims.data.AppException)?.error == com.zamzamint.ims.data.AppError.SignedOut) onSignedOut() else error = e
                        }
                    busy = false
                }
            }
        }
    }
}
