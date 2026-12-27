package com.zamzamint.ims.ui.auth

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Visibility
import androidx.compose.material.icons.rounded.VisibilityOff
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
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
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.graphics.Color
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Urbanist
import com.zamzamint.ims.BuildConfig
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CodeOptions
import com.zamzamint.ims.data.SampleSide
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.InkButton
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import com.zamzamint.ims.platform.Strings

@Composable
fun errorText(e: Throwable): String {
    // Read the language so the words follow a language switch.
    com.zamzamint.ims.data.AppLanguage.activeTag
    return errorMessage(e)
}

/** The same plain words as [errorText], for toasts and other places outside a composable. */
fun errorMessage(e: Throwable): String = when (val err = (e as? AppException)?.error) {
    AppError.NoServer -> Strings.get(R.string.error_no_server)
    AppError.BadCredentials -> Strings.get(R.string.error_sign_in_failed)
    AppError.TwoFactorRequired -> Strings.get(R.string.error_two_factor_required)
    AppError.TwoFactorInvalid -> Strings.get(R.string.error_two_factor_invalid)
    AppError.TwoFactorSetup -> Strings.get(R.string.error_two_factor_setup)
    AppError.NoOfficeAccess -> Strings.get(R.string.error_no_office_access)
    AppError.SignedOut -> Strings.get(R.string.error_signed_out)
    AppError.NoPermission -> Strings.get(R.string.error_no_permission)
    AppError.CodeInvalid -> Strings.get(R.string.error_code_invalid)
    // The ERP's own reason, as plain words: any HTML a proxy or the server may wrap round it is taken out.
    is AppError.Refused -> plainReason(err.message).ifBlank { Strings.get(R.string.error_server, 422) }
    is AppError.TooMany -> Strings.get(R.string.error_too_many, err.seconds)
    is AppError.Server -> Strings.get(R.string.error_server, err.code)
    else -> Strings.get(R.string.error_network)
}

/** Tags and entities out, spaces tidied: a pop-up never shows raw HTML. */
internal fun plainReason(raw: String): String = raw
    .replace(Regex("(?is)<(script|style)[^>]*>.*?</\\1>"), " ")
    .replace(Regex("<[^>]+>"), " ")
    .replace("&nbsp;", " ").replace("&amp;", "&").replace("&lt;", "<").replace("&gt;", ">").replace("&quot;", "\"").replace("&#39;", "'")
    .replace(Regex("\\s+"), " ")
    .trim()

/**
 * Every sign-in page (owner 2026-12-13, AuthLook.kt), built like the owner's Login / Register
 * image on a white page. [hero] = the Log in page: the photo with the wave and the logo on top.
 * Otherwise the Register layout: a round back button ([onBack]) and the language switch on top.
 * Then the centred [title] / [subtitle] with the 3D accent, and the form.
 */
@Composable
internal fun AuthFrame(title: String, subtitle: String, hero: Boolean = false, onBack: (() -> Unit)? = null, onEnter: (() -> Unit)? = null, content: @Composable () -> Unit) {
    // Desktop (DESKTOP-WEB-PLAN.md): the photo and logo fill the left half, the form sits on the right.
    if (com.zamzamint.ims.ui.desktop.isDesktop()) {
        CompositionLocalProvider(LocalAuthLook provides true) { AuthDesktopFrame(title, subtitle, onBack, onEnter, content) }
        return
    }
    CompositionLocalProvider(LocalAuthLook provides true) {
        Column(
            Modifier.fillMaxSize().background(Auth.Page)
                .then(if (hero) Modifier.navigationBarsPadding() else Modifier.safeDrawingPadding())
                .imePadding().verticalScroll(rememberScrollState()),
        ) {
            if (hero) {
                AuthHero()
            } else {
                Box(Modifier.padding(horizontal = 24.dp)) { AuthTopRow(onBack) }
                Spacer(Modifier.height(12.dp))
            }
            Column(
                Modifier.fillMaxWidth().padding(horizontal = 28.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                AuthTitle(title, subtitle, onHero = hero)
                Spacer(Modifier.height(if (hero) 10.dp else 6.dp))
                content()
            }
            Spacer(Modifier.height(28.dp))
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
    trailing: (@Composable () -> Unit)? = null,
) {
    if (LocalAuthLook.current) return AuthField(value, onChange, label, keyboard, password, trailing)
    var visible by remember { mutableStateOf(false) }
    OutlinedTextField(
        value = value,
        onValueChange = onChange,
        label = { Text(label) },
        singleLine = true,
        shape = RoundedCornerShape(18.dp),
        // No autocorrect on a password, e-mail, phone or code: iPhone Safari would change the text (a swapped word, an added
        // space) and the server would then refuse the sign-in as "password is wrong".
        keyboardOptions = KeyboardOptions(
            keyboardType = if (password) KeyboardType.Password else keyboard,
            autoCorrectEnabled = if (password || keyboard != KeyboardType.Text) false else null,
        ),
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
        if (LocalAuthLook.current) return AuthNote(text, problem = true)
        Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Ims.RedSoft).padding(12.dp)) {
            Text(text, color = Ims.Ink, style = MaterialTheme.typography.bodyMedium)
        }
    }
}

@Composable
internal fun SubmitButton(text: String, busy: Boolean, onClick: () -> Unit) {
    if (LocalAuthLook.current) return AuthSubmit(text, busy, onClick)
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

    fun submit() {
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

    // Owner decision 2026-12-09 still holds: no public sign-up, so the image's "Signup" line
    // becomes the "authorized only" note and the SMS-code sign-in link.
    // On a desktop the Enter key logs in (DESKTOP-WEB-PLAN.md); the phone keeps its own keyboard.
    AuthFrame(stringResource(R.string.login_title), stringResource(R.string.login_subtitle), hero = true, onEnter = { if (!busy) submit() }) {
        ImsField(login, { login = it; askCode = false }, stringResource(R.string.field_phone_or_email), KeyboardType.Email)
        ImsField(password, { password = it }, stringResource(R.string.field_password), password = true)
        AuthForgotLink(stringResource(R.string.action_forgot_password), onForgot)
        if (askCode) {
            ImsField(code, { v -> code = v.filter { it.isDigit() }.take(8) }, stringResource(R.string.field_two_factor_code), KeyboardType.NumberPassword)
        }
        ErrorLine(if (fillAll) stringResource(R.string.error_fill_all) else error?.let { errorText(it) })
        AuthSubmit(stringResource(R.string.action_log_in), busy, ::submit, note = stringResource(R.string.login_authorized_note))
        if (smsCodes) AuthLink(stringResource(R.string.action_sign_in_with_code), onCodeSignIn)
        // Hidden from people (owner 2026-12-17); an agent shows them with its switch (data/AgentSample.kt).
        if (com.zamzamint.ims.data.AgentSample.unlocked) {
            Text(stringResource(R.string.sample_mode_title), fontFamily = Urbanist, fontSize = 12.sp, color = Auth.Muted)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                SampleChip(stringResource(R.string.sample_as_ceo), Modifier.weight(1f)) { onSample(SampleSide.Ceo) }
                SampleChip(stringResource(R.string.sample_as_staff), Modifier.weight(1f)) { onSample(SampleSide.Staff) }
                SampleChip(stringResource(R.string.sample_as_investor), Modifier.weight(1f)) { onSample(SampleSide.Investor) }
            }
            // Manager portal sample (MANAGER-PORTAL-PLAN.md §5), on its own row so the chips stay readable.
            SampleChip(stringResource(R.string.mgr_sample_open), Modifier.fillMaxWidth()) { onSample(SampleSide.Manager) }
        }
    }
}

/** Agents only (AgentSample): open the screens with example numbers (light-grey pill, like the fields). */
@Composable
private fun SampleChip(text: String, modifier: Modifier, onClick: () -> Unit) {
    Box(
        modifier.heightIn(min = 40.dp).clip(CircleShape).background(Auth.Field).pressable(onClick).padding(horizontal = 8.dp, vertical = 8.dp),
        contentAlignment = Alignment.Center,
    ) { Text(text, color = Auth.Ink, fontFamily = Urbanist, fontSize = 12.sp, textAlign = TextAlign.Center, maxLines = 2) }
}
