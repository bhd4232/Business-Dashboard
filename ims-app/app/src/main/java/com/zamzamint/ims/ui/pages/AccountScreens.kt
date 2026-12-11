package com.zamzamint.ims.ui.pages

import android.app.LocaleManager
import android.os.Build
import android.os.LocaleList
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.material.icons.rounded.Face
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.produceState
import androidx.compose.material3.TextButton
import com.zamzamint.ims.data.Photo
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.heightIn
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
import androidx.compose.material.icons.rounded.Apartment
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.Dashboard
import androidx.compose.material.icons.rounded.Email
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Language
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.Phone
import androidx.compose.material.icons.rounded.SwapHoriz
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.sp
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
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.LimeAvatar
import com.zamzamint.ims.ui.components.LimeHighlightCard
import com.zamzamint.ims.ui.components.MetricTile
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftListRow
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

/**
 * C9: the "More" tab of the Executive Command Center (owner 2026-12-11: grouped like a clean
 * settings page — "something like" the owner's Profile Settings image, in the Soft Bento look).
 * A profile card on top, then Account · Preferences · Other as soft white group cards with
 * pastel badges, and the quiet corner switch between Owner 3D & Staff ERP at the very end.
 */
@Composable
fun MoreScreen(
    session: Session,
    officeMode: OfficeMode,
    onSwitchOfficeMode: (() -> Unit)?,
    onProfile: () -> Unit,
    onSignOut: () -> Unit,
    onBack: (() -> Unit)?,
    onNotifications: (() -> Unit)? = null,
    onCompanies: (() -> Unit)? = null,
    photo: androidx.compose.ui.graphics.ImageBitmap? = null,
) {
    val user = session.user
    PageFrame(stringResource(R.string.more_title), session, onBack) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom()),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            // Who is signed in: avatar, name and side, opens Profile.
            BentoCard(Modifier.fillMaxWidth(), onClick = onProfile, padding = PaddingValues(horizontal = 14.dp, vertical = 14.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    LimeAvatar(user.name, 56.dp, photo = photo)
                    Spacer(Modifier.width(14.dp))
                    Column(Modifier.weight(1f)) {
                        Text(user.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Spacer(Modifier.height(2.dp))
                        Text(sideLabel(user.role, user.erpRole, user.isOwner), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                    Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted)
                }
            }

            GroupLabel(stringResource(R.string.settings_group_account))
            GroupCard {
                SettingsRow(Icons.Rounded.Person, Pastel.Lavender, stringResource(R.string.settings_manage_profile), onClick = onProfile)
                GroupDivider()
                SettingsRow(Icons.Rounded.Lock, Pastel.Mint, stringResource(R.string.settings_password_security), onClick = onProfile)
                GroupDivider()
                SettingsRow(Icons.Rounded.Notifications, Pastel.Peach, stringResource(R.string.nav_notifications), onClick = onNotifications)
            }

            GroupLabel(stringResource(R.string.settings_group_preferences))
            GroupCard {
                LanguageRow()
                GroupDivider()
                // "1 Company" / "2 Companies"; opens the company boards (CEO-016).
                val companyCount = user.companies.size.coerceAtLeast(1)
                SettingsRow(
                    Icons.Rounded.Apartment, Pastel.Sky, stringResource(if (companyCount == 1) R.string.company_one else R.string.companies_title),
                    value = companyCount.toString(), onClick = onCompanies,
                )
                GroupDivider()
                SettingsRow(
                    Icons.Rounded.Dashboard, Pastel.Lime, stringResource(R.string.view_label),
                    value = stringResource(if (user.role == AppRole.Investor) R.string.view_portal else if (officeMode == OfficeMode.Owner) R.string.view_executive else R.string.view_staff),
                )
            }

            GroupLabel(stringResource(R.string.settings_group_other))
            GroupCard {
                SettingsRow(Icons.Rounded.Info, Pastel.Neutral, stringResource(R.string.settings_app_version), value = com.zamzamint.ims.BuildConfig.VERSION_NAME)
                GroupDivider()
                SettingsRow(Icons.AutoMirrored.Rounded.Logout, Pastel.Rose, stringResource(R.string.sign_out), onClick = onSignOut, danger = true)
            }

            if (onSwitchOfficeMode != null) {
                // Quiet, unhighlighted corner switch (owner, 2026-12-08).
                Row(Modifier.fillMaxWidth().padding(top = 8.dp), horizontalArrangement = Arrangement.End) {
                    Row(
                        Modifier
                            .clip(CircleShape)
                            .background(Color.White.copy(alpha = 0.7f))
                            .border(1.dp, Color.White, CircleShape)
                            .pressable(onSwitchOfficeMode)
                            .padding(horizontal = 14.dp, vertical = 9.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Icon(Icons.Rounded.SwapHoriz, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text(
                            stringResource(if (officeMode == OfficeMode.Owner) R.string.switch_to_staff_erp else R.string.switch_to_executive),
                            style = MaterialTheme.typography.labelMedium,
                            color = Ims.TextMuted,
                        )
                    }
                }
            }
        }
    }
}

/** Small grey heading above a group ("Account", "Preferences", "Other"). */
@Composable
private fun GroupLabel(text: String) {
    Text(text, style = MaterialTheme.typography.labelLarge, color = Ims.TextMuted, modifier = Modifier.padding(start = 6.dp, top = 10.dp, bottom = 0.dp))
}

/** One soft white card holding a group of rows. */
@Composable
private fun GroupCard(content: @Composable () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(vertical = 4.dp)) { content() }
}

@Composable
private fun GroupDivider() {
    Box(Modifier.fillMaxWidth().padding(start = 62.dp, end = 14.dp).height(1.dp).background(Ims.Outline.copy(alpha = 0.6f)))
}

/** A settings row: pastel badge, name, an optional value on the right, a chevron when it opens something. */
@Composable
private fun SettingsRow(
    icon: ImageVector,
    tone: Pastel,
    title: String,
    value: String? = null,
    onClick: (() -> Unit)? = null,
    danger: Boolean = false,
) {
    Row(
        Modifier.fillMaxWidth().heightIn(min = 56.dp)
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = 14.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        PastelBadge(icon, tone, 36.dp)
        Spacer(Modifier.width(12.dp))
        Text(
            title,
            style = MaterialTheme.typography.bodyLarge,
            fontWeight = FontWeight.SemiBold,
            color = if (danger) Pastel.Rose.fg else Ims.Ink,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier.weight(1f),
        )
        if (value != null) {
            Spacer(Modifier.width(8.dp))
            Text(value, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1)
        }
        if (onClick != null) {
            Spacer(Modifier.width(4.dp))
            Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
        }
    }
}

/**
 * Bangla / English for this app only (Android 13+ per-app language, no extra library), as a
 * row with a small two-way switch on the right. Older phones follow the phone's language.
 */
@Composable
private fun LanguageRow() {
    val context = LocalContext.current
    Row(
        Modifier.fillMaxWidth().heightIn(min = 56.dp).padding(horizontal = 14.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        PastelBadge(Icons.Rounded.Language, Pastel.Lime, 36.dp)
        Spacer(Modifier.width(12.dp))
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            Text(stringResource(R.string.language), style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, modifier = Modifier.weight(1f))
            val manager = context.getSystemService(LocaleManager::class.java)
            val current = manager.applicationLocales.takeIf { !it.isEmpty }?.get(0)?.language
                ?: context.resources.configuration.locales.get(0).language
            Row(Modifier.clip(CircleShape).background(Pastel.Neutral.bg).padding(3.dp)) {
                LanguageChip(stringResource(R.string.language_bangla), current == "bn") { manager.applicationLocales = LocaleList.forLanguageTags("bn") }
                LanguageChip(stringResource(R.string.language_english), current != "bn") { manager.applicationLocales = LocaleList.forLanguageTags("en") }
            }
        } else {
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.language), style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold, color = Ims.Ink, maxLines = 1)
                Text(stringResource(R.string.language_follows_phone), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
            }
        }
    }
}

@Composable
private fun LanguageChip(text: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        Modifier
            .clip(CircleShape)
            .background(if (selected) Color.White else Color.Transparent)
            .pressable(onClick)
            .padding(horizontal = 12.dp, vertical = 6.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, fontSize = 13.sp, fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.Medium, color = if (selected) Ims.Ink else Ims.TextMuted, maxLines = 1)
    }
}

@Composable
private fun sideLabel(role: AppRole, erpRole: String?, isOwner: Boolean): String =
    if (role == AppRole.Office) erpRoleLabel(erpRole, isOwner) else stringResource(R.string.side_investor)

/** C10: name, phone / e-mail (read-only) and a password change (current + new + again). */
@Composable
fun ProfileScreen(
    session: Session,
    load: suspend () -> ProfileInfo,
    changePassword: suspend (current: String, new: String, confirm: String) -> Session,
    saveUsername: suspend (username: String, password: String) -> String?,
    loadPhoto: suspend () -> androidx.compose.ui.graphics.ImageBitmap?,
    setPhoto: suspend (Photo) -> Unit,
    removePhoto: suspend () -> Unit,
    onPasswordChanged: (Session) -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    PageFrame(stringResource(R.string.profile), session, onBack) {
        Loadable(load, onSignedOut) { p ->
            var hasPhoto by remember(p) { mutableStateOf(p.hasPhoto) }
            var photoVersion by remember { mutableIntStateOf(0) }
            val picture by produceState<androidx.compose.ui.graphics.ImageBitmap?>(null, hasPhoto, photoVersion) {
                value = if (hasPhoto) runCatching { loadPhoto() }.getOrNull() else null
            }
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                // Hero: avatar, name and role on the soft lime card.
                LimeHighlightCard(Modifier.fillMaxWidth()) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        LimeAvatar(p.name, 72.dp, photo = picture)
                        Spacer(Modifier.width(14.dp))
                        Column(Modifier.weight(1f)) {
                            Text(p.name, style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
                            Spacer(Modifier.height(8.dp))
                            Box(Modifier.clip(CircleShape).background(Color.White).padding(horizontal = 14.dp, vertical = 6.dp)) {
                                Text(sideLabel(p.role, p.erpRole, p.isOwner), fontWeight = FontWeight.Bold, fontSize = 13.sp, color = Ims.Ink, maxLines = 1)
                            }
                        }
                    }
                }
                // Contact details as two soft Bento tiles.
                Row(Modifier.height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    DetailTile(Icons.Rounded.Phone, Pastel.Mint, stringResource(R.string.field_phone), p.phone ?: "—", Modifier.weight(1f).fillMaxHeight())
                    DetailTile(Icons.Rounded.Email, Pastel.Sky, stringResource(R.string.field_email), p.email ?: "—", Modifier.weight(1f).fillMaxHeight())
                }
                BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        PastelBadge(Icons.Rounded.Info, Pastel.Neutral, 36.dp)
                        Spacer(Modifier.width(10.dp))
                        Text(stringResource(R.string.profile_change_note), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                    }
                }
                PhotoCard(session, hasPhoto, setPhoto = { setPhoto(it); hasPhoto = true; photoVersion++ }, removePhoto = { removePhoto(); hasPhoto = false })
                UsernameCard(session, p.username, saveUsername)
                PasswordCard(session, p.role, changePassword, onPasswordChanged, onSignedOut)
            }
        }
    }
}

@Composable
private fun DetailTile(icon: ImageVector, tone: Pastel, label: String, value: String, modifier: Modifier) {
    BentoCard(modifier, padding = PaddingValues(14.dp)) {
        PastelBadge(icon, tone, 40.dp)
        Spacer(Modifier.height(10.dp))
        Text(label, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted, maxLines = 1)
        Text(value, style = MaterialTheme.typography.titleMedium, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun PhotoCard(session: Session, hasPhoto: Boolean, setPhoto: suspend (Photo) -> Unit, removePhoto: suspend () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var unreadable by remember { mutableStateOf(false) }
    var pending by remember { mutableStateOf<android.net.Uri?>(null) }

    fun send(uri: android.net.Uri) {
        busy = true
        error = null
        unreadable = false
        scope.launch {
            val photo = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) { readPhoto(context, uri, 512) }
            if (photo == null) unreadable = true else runCatching { setPhoto(photo) }.onFailure { error = it }
            busy = false
        }
    }

    val camera = androidx.activity.compose.rememberLauncherForActivityResult(androidx.activity.result.contract.ActivityResultContracts.TakePicture()) { ok ->
        pending?.let { if (ok) send(it) }
        pending = null
    }
    val gallery = androidx.activity.compose.rememberLauncherForActivityResult(androidx.activity.result.contract.ActivityResultContracts.GetContent()) { uri -> if (uri != null) send(uri) }

    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(18.dp)) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PastelBadge(Icons.Rounded.Face, Pastel.Mint, 40.dp)
                Spacer(Modifier.width(12.dp))
                Text(stringResource(R.string.photo_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
            }
            if (session.sample) {
                Text(stringResource(R.string.sample_no_change), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                return@Column
            }
            Row(verticalAlignment = Alignment.CenterVertically) {
                TextButton(
                    onClick = {
                        val dir = java.io.File(context.cacheDir, "photos").apply { mkdirs() }
                        val uri = androidx.core.content.FileProvider.getUriForFile(context, context.packageName + ".files", java.io.File(dir, "me-" + System.currentTimeMillis() + ".jpg"))
                        pending = uri
                        camera.launch(uri)
                    },
                    enabled = !busy,
                ) { Text(stringResource(R.string.photo_take), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
                TextButton(onClick = { gallery.launch("image/*") }, enabled = !busy) {
                    Text(stringResource(R.string.photo_gallery), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
                }
            }
            if (hasPhoto) {
                TextButton(
                    onClick = { busy = true; error = null; scope.launch { runCatching { removePhoto() }.onFailure { error = it }; busy = false } },
                    enabled = !busy,
                ) { Text(stringResource(R.string.photo_remove), color = Ims.Red, style = MaterialTheme.typography.labelLarge) }
            }
            ErrorLine(if (unreadable) stringResource(R.string.photo_unreadable) else error?.let { errorText(it) })
        }
    }
}

@Composable
private fun UsernameCard(session: Session, current: String?, save: suspend (String, String) -> String?) {
    var username by remember(current) { mutableStateOf(current.orEmpty()) }
    var password by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var done by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(18.dp)) {
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PastelBadge(Icons.Rounded.Person, Pastel.Sky, 40.dp)
                Spacer(Modifier.width(12.dp))
                Text(stringResource(R.string.username_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
            }
            if (session.sample) {
                Text(stringResource(R.string.sample_no_change), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                return@Column
            }
            Text(stringResource(R.string.username_note), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
            ImsField(username, { username = it; done = false }, stringResource(R.string.field_username))
            ImsField(password, { password = it; done = false }, stringResource(R.string.field_current_password), password = true)
            ErrorLine(error?.let { errorText(it) })
            if (done) {
                Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Pastel.Lime.bg).padding(12.dp)) {
                    Text(stringResource(R.string.username_saved_note), color = Ims.Ink, style = MaterialTheme.typography.bodyMedium)
                }
            }
            SubmitButton(stringResource(R.string.save), busy) {
                busy = true
                error = null
                scope.launch {
                    runCatching { save(username, password) }
                        .onSuccess { saved -> username = saved.orEmpty(); password = ""; done = true }
                        .onFailure { error = it }
                    busy = false
                }
            }
        }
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

    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(18.dp)) {
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PastelBadge(Icons.Rounded.Lock, Pastel.Lavender, 40.dp)
                Spacer(Modifier.width(12.dp))
                Text(stringResource(R.string.change_password), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
            }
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
                Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Pastel.Lime.bg).padding(12.dp)) {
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
