package com.zamzamint.ims.ui.auth

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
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
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.JoinCompleteRequest
import com.zamzamint.ims.data.JoinInfo
import com.zamzamint.ims.data.JoinLink
import com.zamzamint.ims.data.JoinNominee
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch

/**
 * C6 Joining with an office invite link: the web's three steps on the phone — (1) a code to the
 * invited phone or e-mail, (2) the code, (3) details, one nominee and a password. The account
 * opens at once and the person is signed in. A bad, used or expired link gets one plain answer.
 */
@Composable
fun JoinScreen(
    token: String,
    loadInfo: suspend (String) -> JoinInfo,
    sendCode: suspend (String) -> Unit,
    verify: suspend (token: String, code: String) -> String,
    complete: suspend (JoinCompleteRequest) -> Session,
    onSignedIn: (Session) -> Unit,
    onBack: () -> Unit,
) {
    var info by remember { mutableStateOf<JoinInfo?>(null) }
    var invalid by remember { mutableStateOf(false) }
    var joinOff by remember { mutableStateOf(false) }
    var loadError by remember { mutableStateOf<Throwable?>(null) }
    var step by rememberSaveable { mutableStateOf(1) }
    var code by rememberSaveable { mutableStateOf("") }
    var proof by rememberSaveable { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var problem by remember { mutableStateOf<Int?>(null) }

    var name by rememberSaveable { mutableStateOf("") }
    var phone by rememberSaveable { mutableStateOf("") }
    var email by rememberSaveable { mutableStateOf("") }
    var dob by rememberSaveable { mutableStateOf("") }
    var nid by rememberSaveable { mutableStateOf("") }
    var guardian by rememberSaveable { mutableStateOf("") }
    var address by rememberSaveable { mutableStateOf("") }
    var nomineeName by rememberSaveable { mutableStateOf("") }
    var nomineeRelation by rememberSaveable { mutableStateOf("") }
    var password by rememberSaveable { mutableStateOf("") }
    var confirm by rememberSaveable { mutableStateOf("") }
    val scope = rememberCoroutineScope()

    LaunchedEffect(token) {
        runCatching { loadInfo(token) }
            .onSuccess { i ->
                info = i
                if (name.isBlank()) name = i.name.orEmpty()
                if (phone.isBlank()) phone = i.phone.orEmpty()
                if (email.isBlank()) email = i.email.orEmpty()
            }
            .onFailure { e ->
                val err = (e as? com.zamzamint.ims.data.AppException)?.error
                when {
                    err == com.zamzamint.ims.data.AppError.InviteInvalid -> invalid = true
                    // The server answers 404 when "Joining by invite" is switched off in the office settings.
                    err is com.zamzamint.ims.data.AppError.Server && err.code == 404 -> joinOff = true
                    else -> loadError = e
                }
            }
    }

    fun run(block: suspend () -> Unit) {
        busy = true
        error = null
        problem = null
        scope.launch {
            runCatching { block() }.onFailure { error = it }
            busy = false
        }
    }

    AuthFrame(stringResource(R.string.join_title), info?.let { stringResource(R.string.join_subtitle, it.company) } ?: "") {
        val i = info
        when {
            joinOff -> {
                JoinNote(stringResource(R.string.join_off))
            }
            invalid -> {
                JoinNote(stringResource(R.string.join_invalid))
                TextButton(onClick = onBack) { Text(stringResource(R.string.back_to_sign_in), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
            }
            i == null && loadError == null -> SubmitButton("", busy = true) {}
            i == null -> {
                ErrorLine(loadError?.let { errorText(it) })
                TextButton(onClick = onBack) { Text(stringResource(R.string.back_to_sign_in), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
            }
            step == 1 -> {
                JoinNote(stringResource(R.string.join_send_note, i.contactMasked))
                ErrorLine(error?.let { errorText(it) })
                SubmitButton(stringResource(R.string.action_send_code), busy) { run { sendCode(token); step = 2 } }
            }
            step == 2 -> {
                JoinNote(stringResource(R.string.join_code_sent, i.contactMasked))
                OtpBoxes(code) { code = it }
                ErrorLine(error?.let { errorText(it) })
                SubmitButton(stringResource(R.string.join_next), busy) { run { proof = verify(token, code); step = 3 } }
                TextButton(onClick = { run { sendCode(token) } }) { Text(stringResource(R.string.join_send_again), color = Ims.Ink, style = MaterialTheme.typography.labelLarge) }
            }
            else -> {
                Box(Modifier.imePadding()) {
                    androidx.compose.foundation.layout.Column(verticalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(10.dp)) {
                        JoinNote(stringResource(R.string.join_details_note))
                        ImsField(name, { name = it }, stringResource(R.string.field_full_name_nid))
                        if (i.contactType == "phone") {
                            JoinNote(stringResource(R.string.join_phone_fixed, phone))
                        } else {
                            ImsField(phone, { phone = it }, stringResource(R.string.field_phone), KeyboardType.Phone)
                        }
                        if (i.contactType != "email") ImsField(email, { email = it }, stringResource(R.string.field_email_optional), KeyboardType.Email)
                        ImsField(dob, { dob = it }, stringResource(R.string.field_dob), KeyboardType.Number)
                        ImsField(nid, { nid = it }, stringResource(R.string.field_nid_number), KeyboardType.Number)
                        ImsField(guardian, { guardian = it }, stringResource(R.string.field_guardian))
                        ImsField(address, { address = it }, stringResource(R.string.field_address))
                        ImsField(nomineeName, { nomineeName = it }, stringResource(R.string.field_nominee_name))
                        ImsField(nomineeRelation, { nomineeRelation = it }, stringResource(R.string.field_nominee_relation))
                        ImsField(password, { password = it }, stringResource(R.string.field_password), password = true)
                        ImsField(confirm, { confirm = it }, stringResource(R.string.field_confirm_password), password = true)
                        JoinNote(stringResource(R.string.password_rule))
                        ErrorLine(problem?.let { stringResource(it) } ?: error?.let { errorText(it) })
                        SubmitButton(stringResource(R.string.join_open_account), busy) {
                            problem = when {
                                name.isBlank() || dob.isBlank() || nid.isBlank() || password.isBlank() || (i.contactType == "email" && phone.isBlank()) -> R.string.error_fill_all
                                password != confirm -> R.string.error_passwords_differ
                                else -> null
                            }
                            if (problem == null) run {
                                val nominees = if (nomineeName.isBlank()) emptyList() else listOf(JoinNominee(nomineeName.trim(), nomineeRelation.trim().ifBlank { null }, 100))
                                onSignedIn(
                                    complete(
                                        JoinCompleteRequest(
                                            token = token, proof = proof, name = name.trim(), phone = phone.trim(), email = email.trim().ifBlank { null },
                                            dateOfBirth = dob.trim(), nidNumber = nid.trim(), guardianName = guardian.trim().ifBlank { null },
                                            address = address.trim().ifBlank { null }, password = password, passwordConfirmation = confirm,
                                            deviceName = "", nominees = nominees,
                                        ),
                                    ),
                                )
                            }
                        }
                    }
                }
            }
        }
    }
}

/** The "I have an invite link" box of the Register screen: paste the link, open the join steps. */
@Composable
fun InviteLinkBox(onOpen: (token: String) -> Unit) {
    var text by rememberSaveable { mutableStateOf("") }
    var bad by remember { mutableStateOf(false) }
    ImsField(text, { text = it; bad = false }, stringResource(R.string.join_paste_hint), KeyboardType.Uri)
    ErrorLine(if (bad) stringResource(R.string.join_link_bad) else null)
    SubmitButton(stringResource(R.string.join_open_link), busy = false) {
        val token = JoinLink.tokenOf(text)
        if (token == null) bad = true else onOpen(token)
    }
}

@Composable
private fun JoinNote(text: String) {
    Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Ims.LimeSoft).padding(14.dp)) {
        Text(text, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
    }
}
