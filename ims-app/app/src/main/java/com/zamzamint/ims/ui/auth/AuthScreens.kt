package com.zamzamint.ims.ui.auth

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Language
import androidx.compose.material.icons.rounded.Visibility
import androidx.compose.material.icons.rounded.VisibilityOff
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.BuildConfig
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.data.CodeOptions
import com.zamzamint.ims.data.SampleSide
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.CommandHub
import com.zamzamint.ims.ui.components.ImsBackground
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.components.SoftCard
import com.zamzamint.ims.ui.components.illustrationId
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch

@Composable
fun errorText(e: Throwable): String = when (val err = (e as? AppException)?.error) {
    AppError.NoServer -> stringResource(R.string.error_no_server)
    AppError.BadCredentials -> stringResource(R.string.error_sign_in_failed)
    AppError.TwoFactorRequired -> stringResource(R.string.error_two_factor_required)
    AppError.TwoFactorInvalid -> stringResource(R.string.error_two_factor_invalid)
    AppError.TwoFactorSetup -> stringResource(R.string.error_two_factor_setup)
    AppError.NoOfficeAccess -> stringResource(R.string.error_no_office_access)
    AppError.SignedOut -> stringResource(R.string.error_signed_out)
    AppError.NoPermission -> stringResource(R.string.error_no_permission)
    AppError.CodeInvalid -> stringResource(R.string.error_code_invalid)
    is AppError.Refused -> err.message.ifBlank { stringResource(R.string.error_server, 422) }
    is AppError.TooMany -> stringResource(R.string.error_too_many, err.seconds)
    is AppError.Server -> stringResource(R.string.error_server, err.code)
    else -> stringResource(R.string.error_network)
}

@Composable
internal fun AuthFrame(title: String, subtitle: String, content: @Composable () -> Unit) {
    ImsBackground {
        Column(
            Modifier.fillMaxSize().safeDrawingPadding().imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 22.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Spacer(Modifier.height(12.dp))
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
                AuthLanguagePill()
            }
            Spacer(Modifier.height(12.dp))
            // The login hero illustration once its file is in the app; the command hub until then.
            val hero = illustrationId("ill_login_hero")
            if (hero != 0) {
                Image(painterResource(hero), contentDescription = null, modifier = Modifier.size(140.dp))
            } else {
                CommandHub(stringResource(R.string.hub_line1), stringResource(R.string.hub_line2))
            }
            Spacer(Modifier.height(18.dp))
            Text(title, style = MaterialTheme.typography.headlineLarge, color = Ims.Ink, textAlign = TextAlign.Center)
            Spacer(Modifier.height(4.dp))
            Text(subtitle, style = MaterialTheme.typography.bodyLarge, color = Ims.TextMuted, textAlign = TextAlign.Center)
            Spacer(Modifier.height(22.dp))
            SoftCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(14.dp)) { content() }
            }
            Spacer(Modifier.height(24.dp))
        }
    }
}

@Composable
internal fun ImsField(
    value: String,
    onChange: (String) -> Unit,
    label: String,
    keyboard: KeyboardType = KeyboardType.Text,
    password: Boolean = false,
) {
    var visible by remember { mutableStateOf(false) }
    OutlinedTextField(
        value = value,
        onValueChange = onChange,
        label = { Text(label) },
        singleLine = true,
        shape = RoundedCornerShape(18.dp),
        keyboardOptions = KeyboardOptions(keyboardType = if (password) KeyboardType.Password else keyboard),
        visualTransformation = if (password && !visible) PasswordVisualTransformation() else VisualTransformation.None,
        trailingIcon = if (password) {
            {
                IconButton(onClick = { visible = !visible }) {
                    Icon(
                        if (visible) Icons.Rounded.VisibilityOff else Icons.Rounded.Visibility,
                        contentDescription = stringResource(if (visible) R.string.action_hide_password else R.string.action_show_password),
                    )
                }
            }
        } else null,
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor = Ims.Ink,
            unfocusedBorderColor = Ims.Outline,
            focusedLabelColor = Ims.Ink,
            cursorColor = Ims.Ink,
            focusedContainerColor = Ims.Surface,
            unfocusedContainerColor = Ims.SurfaceDim,
        ),
        modifier = Modifier.fillMaxWidth(),
    )
}

@Composable
internal fun ErrorLine(text: String?) {
    if (text != null) {
        Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Ims.RedSoft).padding(12.dp)) {
            Text(text, color = Ims.Ink, style = MaterialTheme.typography.bodyMedium)
        }
    }
}

@Composable
internal fun SubmitButton(text: String, busy: Boolean, onClick: () -> Unit) {
    if (busy) {
        Box(Modifier.fillMaxWidth().height(54.dp), contentAlignment = Alignment.Center) {
            CircularProgressIndicator(color = Ims.Ink, strokeWidth = 3.dp, modifier = Modifier.size(28.dp))
        }
    } else {
        InkButton(text, onClick, Modifier.fillMaxWidth())
    }
}

@Composable
fun LoginScreen(
    onLogin: suspend (String, String, String?) -> Session,
    onSignedIn: (Session) -> Unit,
    onForgot: () -> Unit,
    onCodeSignIn: () -> Unit,
    loadOptions: suspend () -> CodeOptions,
    onSample: (SampleSide) -> Unit,
) {
    // "Sign in with an SMS code" is offered only when the ERP can send SMS, as on the web.
    var smsCodes by remember { mutableStateOf(false) }
    LaunchedEffect(Unit) { smsCodes = runCatching { loadOptions().sms }.getOrDefault(false) }
    var login by rememberSaveable { mutableStateOf("") }
    var password by rememberSaveable { mutableStateOf("") }
    var code by rememberSaveable { mutableStateOf("") }
    // Staff with two-factor sign-in: the code box appears once the server asks for it.
    var askCode by rememberSaveable { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var fillAll by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    AuthFrame(stringResource(R.string.welcome_title), stringResource(R.string.welcome_subtitle)) {
        ImsField(login, { login = it; askCode = false }, stringResource(R.string.field_phone_or_email), KeyboardType.Email)
        ImsField(password, { password = it }, stringResource(R.string.field_password), password = true)
        if (askCode) {
            ImsField(code, { v -> code = v.filter { it.isDigit() }.take(8) }, stringResource(R.string.field_two_factor_code), KeyboardType.NumberPassword)
        }
        ErrorLine(if (fillAll) stringResource(R.string.error_fill_all) else error?.let { errorText(it) })
        SubmitButton(stringResource(R.string.action_sign_in), busy) {
            fillAll = login.isBlank() || password.isBlank()
            error = null
            if (!fillAll) scope.launch {
                busy = true
                runCatching { onLogin(login, password, if (askCode) code else null) }
                    .onSuccess(onSignedIn)
                    .onFailure {
                        error = it
                        val e = (it as? AppException)?.error
                        if (e == AppError.TwoFactorRequired || e == AppError.TwoFactorInvalid) askCode = true
                    }
                busy = false
            }
        }
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            TextButton(onClick = onForgot) { Text(stringResource(R.string.action_forgot_password), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
            if (smsCodes) {
                TextButton(onClick = onCodeSignIn) { Text(stringResource(R.string.action_sign_in_with_code), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
            }
        }
        // Owner decision 2026-12-09: single login page only (no public registration in the app).
        Box(
            Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Ims.SurfaceDim).padding(horizontal = 14.dp, vertical = 12.dp),
            contentAlignment = Alignment.Center,
        ) {
            Text(
                stringResource(R.string.login_authorized_note),
                color = Ims.TextMuted,
                style = MaterialTheme.typography.bodySmall,
                textAlign = TextAlign.Center,
            )
        }
        if (BuildConfig.SAMPLE_MODE) {
            Text(stringResource(R.string.sample_mode_title), style = MaterialTheme.typography.labelMedium, color = Ims.TextMuted)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                SampleChip(stringResource(R.string.sample_as_ceo), Modifier.weight(1f)) { onSample(SampleSide.Ceo) }
                SampleChip(stringResource(R.string.sample_as_staff), Modifier.weight(1f)) { onSample(SampleSide.Staff) }
                SampleChip(stringResource(R.string.sample_as_investor), Modifier.weight(1f)) { onSample(SampleSide.Investor) }
            }
        }
    }
}

@Composable
private fun AuthLanguagePill() {
    val context = LocalContext.current
    val isBn = AppLanguage.isBangla(context)
    Row(
        Modifier
            .clip(CircleShape)
            .background(Color.White.copy(alpha = 0.85f))
            .border(1.dp, Ims.Outline, CircleShape)
            .padding(3.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(
            Icons.Rounded.Language,
            contentDescription = stringResource(R.string.language),
            tint = Ims.Ink,
            modifier = Modifier.padding(start = 8.dp, end = 4.dp).size(16.dp),
        )
        AuthLangOption(stringResource(R.string.language_bangla), isBn) { AppLanguage.set(context, "bn") }
        Spacer(Modifier.width(2.dp))
        AuthLangOption(stringResource(R.string.language_english), !isBn) { AppLanguage.set(context, "en") }
    }
}

@Composable
private fun AuthLangOption(label: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        Modifier
            .clip(CircleShape)
            .background(if (selected) Ims.Lime else Color.Transparent)
            .clickable(onClick = onClick)
            .padding(horizontal = 12.dp, vertical = 6.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(
            label,
            style = MaterialTheme.typography.labelMedium,
            fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
            color = if (selected) Ims.Ink else Ims.TextMuted,
        )
    }
}

@Composable
private fun SampleChip(text: String, modifier: Modifier, onClick: () -> Unit) {
    TextButton(
        onClick = onClick,
        modifier = modifier.shadow(6.dp, RoundedCornerShape(16.dp), ambientColor = Ims.Lime, spotColor = Ims.Lime)
            .clip(RoundedCornerShape(16.dp)).background(Ims.LimeSoft),
    ) { Text(text, color = Ims.Ink, style = MaterialTheme.typography.labelMedium, textAlign = TextAlign.Center) }
}
