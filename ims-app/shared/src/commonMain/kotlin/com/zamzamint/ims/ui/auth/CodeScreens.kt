package com.zamzamint.ims.ui.auth

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.graphics.Color
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.shape.CircleShape
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Urbanist
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.CodeOptions
import com.zamzamint.ims.data.CodeSent
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/** The ERP keeps the code it already sent for a minute, so "send again" waits that long. */
private const val RESEND_SECONDS = 60

private const val CODE_LENGTH = 6

/**
 * C4: six boxes for the one-time code. One hidden text field takes the typing (and the
 * keyboard's SMS-code suggestion); the boxes only show it.
 */
@Composable
fun OtpBoxes(code: String, onChange: (String) -> Unit) {
    val focus = remember { FocusRequester() }
    val label = stringResource(R.string.otp_title)
    LaunchedEffect(Unit) { runCatching { focus.requestFocus() } }
    BasicTextField(
        value = code,
        onValueChange = { v -> onChange(v.filter { it.isDigit() }.take(CODE_LENGTH)) },
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword, autoCorrectEnabled = false),
        singleLine = true,
        modifier = Modifier.fillMaxWidth().focusRequester(focus).semantics { contentDescription = label },
        decorationBox = {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                repeat(CODE_LENGTH) { i ->
                    val digit = code.getOrNull(i)?.toString().orEmpty()
                    val current = i == code.length
                    Box(
                        Modifier.weight(1f).height(56.dp).clip(Auth.FieldShape)
                            .background(if (digit.isNotEmpty()) Color.White else Auth.Field)
                            .border(if (current) 2.dp else 1.dp, if (current) Auth.Ink else if (digit.isNotEmpty()) Auth.Faint else Auth.Field, Auth.FieldShape),
                        contentAlignment = Alignment.Center,
                    ) {
                        Text(digit, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = 24.sp, color = Auth.Ink, textAlign = TextAlign.Center)
                    }
                }
            }
        },
    )
}

/** "Send again" with a countdown; [restartKey] changes every time a code is sent. */
@Composable
private fun ResendRow(restartKey: Int, busy: Boolean, onResend: () -> Unit, onStartOver: () -> Unit) {
    var left by remember(restartKey) { mutableIntStateOf(RESEND_SECONDS) }
    LaunchedEffect(restartKey) {
        while (left > 0) { delay(1000); left-- }
    }
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
        TextButton(onClick = onStartOver) { Text(stringResource(R.string.action_start_over), color = Auth.Muted, fontFamily = Urbanist, fontSize = 14.sp) }
        if (left > 0 || busy) {
            Text(stringResource(R.string.otp_resend_in, left), color = Auth.Muted, fontFamily = Urbanist, fontSize = 13.sp, modifier = Modifier.padding(end = 8.dp))
        } else {
            AuthWhitePill(stringResource(R.string.otp_resend), onResend)
        }
    }
}

@Composable
private fun SentNote(sent: CodeSent, to: String) {
    AuthNote(stringResource(R.string.otp_sent_to, to, sent.validMinutes))
}

/** C4 for investors: phone → SMS code → signed in. */
@Composable
fun CodeSignInScreen(
    sendCode: suspend (String) -> CodeSent,
    signIn: suspend (String, String) -> Session,
    onSignedIn: (Session) -> Unit,
    onBack: () -> Unit,
) {
    var phone by rememberSaveable { mutableStateOf("") }
    var code by rememberSaveable { mutableStateOf("") }
    var sent by remember { mutableStateOf<CodeSent?>(null) }
    var sends by remember { mutableIntStateOf(0) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var fillAll by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    fun send() {
        fillAll = phone.isBlank()
        error = null
        if (!fillAll) scope.launch {
            busy = true
            runCatching { sendCode(phone) }.onSuccess { sent = it; code = ""; sends++ }.onFailure { error = it }
            busy = false
        }
    }

    AuthFrame(stringResource(R.string.code_sign_in_title), stringResource(R.string.code_sign_in_subtitle), onBack = onBack) {
        val s = sent
        if (s == null) {
            ImsField(phone, { phone = it }, stringResource(R.string.field_phone), KeyboardType.Phone)
            ErrorLine(if (fillAll) stringResource(R.string.error_fill_all) else error?.let { errorText(it) })
            SubmitButton(stringResource(R.string.action_send_code), busy, ::send)
        } else {
            SentNote(s, phone)
            OtpBoxes(code) { code = it }
            ErrorLine(error?.let { errorText(it) })
            SubmitButton(stringResource(R.string.action_sign_in), busy) {
                error = null
                if (code.length == CODE_LENGTH) scope.launch {
                    busy = true
                    runCatching { signIn(phone, code) }.onSuccess(onSignedIn).onFailure { error = it; code = "" }
                    busy = false
                }
            }
            ResendRow(sends, busy, onResend = ::send, onStartOver = { sent = null; code = ""; error = null })
        }
        BackLink(onBack)
    }
}

/** C5 for investors: SMS or e-mail → code → new password → signed in (as on the web portal). */
@Composable
fun ForgotPasswordScreen(
    loadOptions: suspend () -> CodeOptions,
    sendCode: suspend (by: String, contact: String) -> CodeSent,
    reset: suspend (by: String, contact: String, code: String, password: String, confirm: String) -> Session,
    onSignedIn: (Session) -> Unit,
    onBack: () -> Unit,
) {
    var options by remember { mutableStateOf<CodeOptions?>(null) }
    var by by rememberSaveable { mutableStateOf("sms") }
    var contact by rememberSaveable { mutableStateOf("") }
    var code by rememberSaveable { mutableStateOf("") }
    var password by rememberSaveable { mutableStateOf("") }
    var confirm by rememberSaveable { mutableStateOf("") }
    var sent by remember { mutableStateOf<CodeSent?>(null) }
    var sends by remember { mutableIntStateOf(0) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var problem by remember { mutableStateOf<org.jetbrains.compose.resources.StringResource?>(null) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) {
        runCatching { loadOptions() }
            .onSuccess { o -> options = o; if (!o.sms && o.email) by = "email" }
            .onFailure { error = it }
    }

    fun send() {
        problem = if (contact.isBlank()) R.string.error_fill_all else null
        error = null
        if (problem == null) scope.launch {
            busy = true
            runCatching { sendCode(by, contact) }.onSuccess { sent = it; code = ""; sends++ }.onFailure { error = it }
            busy = false
        }
    }

    AuthFrame(stringResource(R.string.reset_title), stringResource(R.string.reset_subtitle), onBack = onBack) {
        val o = options
        val s = sent
        when {
            o == null && error == null -> SubmitButton("", busy = true) {}
            o != null && !o.sms && !o.email -> InfoBox(stringResource(R.string.codes_unavailable))
            s == null -> {
                if (o != null && o.sms && o.email) {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        ChoiceChip(stringResource(R.string.reset_by_sms), by == "sms", Modifier.weight(1f)) { by = "sms"; contact = "" }
                        ChoiceChip(stringResource(R.string.reset_by_email), by == "email", Modifier.weight(1f)) { by = "email"; contact = "" }
                    }
                }
                if (by == "email") {
                    ImsField(contact, { contact = it }, stringResource(R.string.field_email), KeyboardType.Email)
                } else {
                    ImsField(contact, { contact = it }, stringResource(R.string.field_phone), KeyboardType.Phone)
                }
                ErrorLine(problem?.let { stringResource(it) } ?: error?.let { errorText(it) })
                if (o != null) SubmitButton(stringResource(R.string.action_send_code), busy, ::send)
            }
            else -> {
                SentNote(s, contact)
                OtpBoxes(code) { code = it }
                ImsField(password, { password = it }, stringResource(R.string.field_new_password), password = true)
                ImsField(confirm, { confirm = it }, stringResource(R.string.field_confirm_new_password), password = true)
                Text(stringResource(R.string.password_rule), color = Auth.Muted, fontFamily = Urbanist, fontSize = 12.sp)
                ErrorLine(problem?.let { stringResource(it) } ?: error?.let { errorText(it) })
                SubmitButton(stringResource(R.string.action_reset_password), busy) {
                    error = null
                    problem = when {
                        code.length != CODE_LENGTH || password.isBlank() || confirm.isBlank() -> R.string.error_fill_all
                        password != confirm -> R.string.error_passwords_differ
                        else -> null
                    }
                    if (problem == null) scope.launch {
                        busy = true
                        runCatching { reset(by, contact, code, password, confirm) }
                            .onSuccess(onSignedIn)
                            .onFailure { error = it; if ((it as? AppException)?.error == AppError.CodeInvalid) code = "" }
                        busy = false
                    }
                }
                ResendRow(sends, busy, onResend = ::send, onStartOver = { sent = null; code = ""; error = null; problem = null })
            }
        }
        Text(stringResource(R.string.reset_staff_note), color = Auth.Muted, fontFamily = Urbanist, fontSize = 12.sp)
        BackLink(onBack)
    }
}

@Composable
private fun InfoBox(text: String) {
    AuthNote(text)
}

@Composable
private fun ChoiceChip(text: String, selected: Boolean, modifier: Modifier, onClick: () -> Unit) {
    Box(
        modifier.heightIn(min = 44.dp).clip(CircleShape).background(if (selected) Auth.Ink else Auth.Field).pressable(onClick).padding(horizontal = 12.dp, vertical = 10.dp),
        contentAlignment = Alignment.Center,
    ) { Text(text, color = if (selected) Color.White else Auth.Ink, fontFamily = Urbanist, fontSize = 15.sp, maxLines = 1) }
}

@Composable
private fun BackLink(onBack: () -> Unit) {
    AuthLink(stringResource(R.string.back_to_sign_in), onBack)
}
