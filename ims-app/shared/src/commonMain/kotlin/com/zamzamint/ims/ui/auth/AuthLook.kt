package com.zamzamint.ims.ui.auth

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.ui.input.pointer.pointerHoverIcon
import androidx.compose.ui.input.pointer.PointerIcon
import androidx.compose.ui.input.key.Key
import androidx.compose.ui.input.key.KeyEventType
import androidx.compose.ui.input.key.key
import androidx.compose.ui.input.key.onPreviewKeyEvent
import androidx.compose.ui.input.key.type
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBars
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.GenericShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowLeft
import androidx.compose.material.icons.rounded.AlternateEmail
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.Language
import androidx.compose.material.icons.rounded.Link
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.Phone
import androidx.compose.material.icons.rounded.Pin
import androidx.compose.material.icons.rounded.Visibility
import androidx.compose.material.icons.rounded.VisibilityOff
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import org.jetbrains.compose.resources.painterResource
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Urbanist

/*
 * Sign-in look (owner, 2026-12-13, final; replaces the 2026-12-11 glass-card look): every
 * sign-in page is built like the owner's Login / Register image. The Log in page has a photo
 * at the top with a soft wave edge and the white "ZamZam One" logo in the middle, a bold "Welcome back" with
 * a small 3D accent beside it, light-grey fields, a right-aligned "Forgot password?" and one
 * full-width pill button. The other pages (SMS code, forgot password, invite join) follow the
 * image's Register screen: a round back button, a centred title + subtitle with the accent at
 * the top right, the same fields and button, and a quiet underlined link at the bottom.
 *
 * Colours come from the app logo (deep navy "ZM" + sky blue), not from any one side's look, so
 * the sign-in page does not hint at the CEO, Staff or Investor design. Pictures:
 * res/drawable-nodpi/auth_hero.webp (top photo) and auth_accent.webp (the 3D accent); their
 * prompts are in docs/mobile-app/IMAGE-PROMPTS.md. DESIGN.md §11.
 * The shared form pieces (ImsField, ErrorLine, SubmitButton, OtpBoxes) switch to this look
 * while LocalAuthLook is on; AuthFrame turns it on, so Profile and other pages keep theirs.
 */
internal val LocalAuthLook = staticCompositionLocalOf { false }

internal object Auth {
    val Ink = Color(0xFF1B3263)            // logo navy: titles and the button
    val Blue = Color(0xFF3D7BE0)           // logo sky blue: small accents
    val Text = Color(0xFF34405A)
    val Muted = Color(0xFF7A8499)
    val Faint = Color(0xFFA3ABBA)
    val Field = Color(0xFFF1F3F7)          // light-grey field, as in the image
    val Page = Color.White
    val ErrorFill = Color(0xFFFDECEE)
    val NoteFill = Color(0xFFEEF4FD)
    val FieldShape = RoundedCornerShape(12.dp)
}

/** The image's wave: the photo ends low on the left and rises to the right. */
private val WaveShape = GenericShape { size, _ ->
    val w = size.width
    val h = size.height
    moveTo(0f, 0f)
    lineTo(w, 0f)
    lineTo(w, h * 0.66f)
    cubicTo(w * 0.72f, h * 0.80f, w * 0.40f, h * 1.02f, 0f, h * 0.94f)
    close()
}

/** Top of the Log in page: the photo with the wave edge, the logo in the middle, the language switch. */
@Composable
internal fun AuthHero() {
    LightStatusIcons()
    Box(Modifier.fillMaxWidth().height(300.dp).clip(WaveShape).background(Auth.Ink)) {
        Image(
            painterResource(R.drawable.auth_hero),
            contentDescription = null,
            contentScale = ContentScale.Crop,
            modifier = Modifier.matchParentSize(),
        )
        // A soft navy veil so the logo and the switch read on any photo.
        Box(Modifier.matchParentSize().background(Brush.verticalGradient(listOf(Color(0x33101C3A), Color(0x14101C3A)))))
        Image(
            // The final logo and name, "ZamZam One" (owner 2026-12-13), white on the photo.
            painterResource(R.drawable.logo_zamzam_one_white),
            contentDescription = stringResource(R.string.brand_name),
            contentScale = ContentScale.Fit,
            modifier = Modifier.align(Alignment.Center).offset(y = (-18).dp).fillMaxWidth(0.62f),
        )
        LanguageSwitch(
            onDark = true,
            modifier = Modifier.align(Alignment.TopEnd).windowInsetsPadding(WindowInsets.statusBars).padding(top = 8.dp, end = 16.dp),
        )
    }
}

/** Top row of the other pages: the round back button on the left, the language switch on the right. */
@Composable
internal fun AuthTopRow(onBack: (() -> Unit)?) {
    Row(Modifier.fillMaxWidth().padding(top = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        if (onBack != null) {
            Box(
                Modifier.size(42.dp).clip(CircleShape).background(Auth.Field).pressable(onBack),
                contentAlignment = Alignment.Center,
            ) {
                Icon(Icons.AutoMirrored.Rounded.KeyboardArrowLeft, contentDescription = stringResource(R.string.back), tint = Auth.Text, modifier = Modifier.size(24.dp))
            }
        }
        Spacer(Modifier.weight(1f))
        LanguageSwitch(onDark = false)
    }
}

/**
 * The centred title and subtitle, with the small 3D accent (the leaf of the image) at the top
 * right. On the Log in page the accent sits higher, on the wave edge, as in the image.
 */
@Composable
internal fun AuthTitle(title: String, subtitle: String, onHero: Boolean) {
    Box(Modifier.fillMaxWidth()) {
        Column(
            Modifier.fillMaxWidth().padding(horizontal = 48.dp, vertical = if (onHero) 4.dp else 14.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Text(title, color = Auth.Ink, fontFamily = Urbanist, fontWeight = FontWeight.Bold, fontSize = 30.sp, lineHeight = 36.sp, textAlign = TextAlign.Center)
            if (subtitle.isNotBlank()) {
                Spacer(Modifier.height(4.dp))
                Text(subtitle, color = Auth.Muted, fontFamily = Urbanist, fontSize = 15.sp, lineHeight = 20.sp, textAlign = TextAlign.Center)
            }
        }
        Image(
            painterResource(R.drawable.auth_accent),
            contentDescription = null,
            modifier = Modifier.align(Alignment.TopEnd)
                .offset(x = 14.dp, y = if (onHero) (-30).dp else (-8).dp)
                .size(if (onHero) 76.dp else 64.dp)
                .rotate(-12f),
        )
    }
}

/** A light-grey field: grey icon on the left, the label as placeholder (small above once typed). */
@Composable
internal fun AuthField(
    value: String,
    onChange: (String) -> Unit,
    label: String,
    keyboard: KeyboardType,
    password: Boolean,
    trailing: (@Composable () -> Unit)?,
) {
    var visible by remember { mutableStateOf(false) }
    val icon: ImageVector = when {
        password -> Icons.Rounded.Lock
        keyboard == KeyboardType.Email -> Icons.Rounded.AlternateEmail
        keyboard == KeyboardType.Phone -> Icons.Rounded.Phone
        keyboard == KeyboardType.Number || keyboard == KeyboardType.NumberPassword -> Icons.Rounded.Pin
        keyboard == KeyboardType.Uri -> Icons.Rounded.Link
        else -> Icons.Rounded.Badge
    }
    BasicTextField(
        value = value,
        onValueChange = onChange,
        singleLine = true,
        textStyle = TextStyle(fontFamily = Urbanist, fontSize = 16.sp, color = Auth.Ink),
        cursorBrush = SolidColor(Auth.Ink),
        // No autocorrect on a password, e-mail, phone or code: iPhone Safari would change the text (a swapped word, an added
        // space) and the server would then refuse the sign-in as "password is wrong".
        keyboardOptions = KeyboardOptions(
            keyboardType = if (password) KeyboardType.Password else keyboard,
            autoCorrectEnabled = if (password || keyboard != KeyboardType.Text) false else null,
        ),
        visualTransformation = if (password && !visible) PasswordVisualTransformation() else VisualTransformation.None,
        modifier = Modifier.fillMaxWidth().semantics { contentDescription = label },
        decorationBox = { inner ->
            Row(
                Modifier.fillMaxWidth().heightIn(min = 54.dp).clip(Auth.FieldShape).background(Auth.Field)
                    .padding(start = 16.dp, end = 8.dp, top = 6.dp, bottom = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(icon, contentDescription = null, tint = Auth.Muted, modifier = Modifier.size(19.dp))
                Spacer(Modifier.width(14.dp))
                Box(Modifier.weight(1f)) {
                    if (value.isEmpty()) {
                        Text(label, color = Auth.Faint, fontFamily = Urbanist, fontSize = 15.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        inner()
                    } else {
                        Column {
                            Text(label, color = Auth.Muted, fontFamily = Urbanist, fontSize = 11.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            inner()
                        }
                    }
                }
                if (password) {
                    Box(
                        Modifier.size(40.dp).clip(CircleShape).pressable { visible = !visible },
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(
                            if (visible) Icons.Rounded.Visibility else Icons.Rounded.VisibilityOff,
                            contentDescription = stringResource(if (visible) R.string.action_hide_password else R.string.action_show_password),
                            tint = Auth.Muted,
                            modifier = Modifier.size(19.dp),
                        )
                    }
                }
                if (trailing != null) {
                    Spacer(Modifier.width(4.dp))
                    trailing()
                }
            }
        },
    )
}

/** A small navy text button ("Send again"). */
@Composable
internal fun AuthWhitePill(text: String, onClick: () -> Unit) {
    Box(
        Modifier.clip(CircleShape).pressable(onClick).padding(horizontal = 10.dp, vertical = 8.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, color = Auth.Ink, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = 14.sp, maxLines = 1)
    }
}

/** "Forgot password?" under the password field, on the right, as in the image. */
@Composable
internal fun AuthForgotLink(text: String, onClick: () -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
        Text(
            text,
            color = Auth.Ink,
            fontFamily = Urbanist,
            fontWeight = FontWeight.Medium,
            fontSize = 14.sp,
            modifier = Modifier.offset(y = (-4).dp).clip(CircleShape).pressable(onClick).padding(horizontal = 6.dp, vertical = 6.dp),
        )
    }
}

/** The one action: a full-width navy pill with a soft shadow (the image's "Login" / "Sign Up"). */
@Composable
internal fun AuthSubmit(text: String, busy: Boolean, onClick: () -> Unit, note: String? = null) {
    Column(Modifier.fillMaxWidth().padding(top = 8.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            Modifier.fillMaxWidth().height(54.dp)
                .shadow(10.dp, CircleShape, ambientColor = Auth.Ink.copy(alpha = 0.25f), spotColor = Auth.Ink.copy(alpha = 0.30f))
                .clip(CircleShape).background(Auth.Ink)
                .then(if (busy) Modifier else Modifier.pressable(onClick)),
            contentAlignment = Alignment.Center,
        ) {
            if (busy) {
                CircularProgressIndicator(color = Color.White, strokeWidth = 2.dp, modifier = Modifier.size(22.dp))
            } else {
                Text(text, color = Color.White, fontFamily = Urbanist, fontWeight = FontWeight.SemiBold, fontSize = 18.sp, maxLines = 1)
            }
        }
        if (note != null) {
            Spacer(Modifier.height(14.dp))
            Text(note, color = Auth.Muted, fontFamily = Urbanist, fontSize = 12.sp, lineHeight = 17.sp, textAlign = TextAlign.Center, modifier = Modifier.padding(horizontal = 12.dp))
        }
    }
}

/** A plain soft message (rose for a problem, pale blue for a note). */
@Composable
internal fun AuthNote(text: String, problem: Boolean = false) {
    Box(
        Modifier.fillMaxWidth().clip(Auth.FieldShape)
            .background(if (problem) Auth.ErrorFill else Auth.NoteFill)
            .padding(horizontal = 16.dp, vertical = 12.dp),
    ) {
        Text(text, color = Auth.Ink, fontFamily = Urbanist, fontSize = 14.sp, lineHeight = 19.sp)
    }
}

/** A quiet centred link, underlined and bold like the image's "Signup" / "Log in". */
@Composable
internal fun AuthLink(text: String, onClick: () -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.Center) {
        Text(
            buildAnnotatedString {
                withStyle(SpanStyle(color = Auth.Ink, fontWeight = FontWeight.Bold, textDecoration = TextDecoration.Underline)) { append(text) }
            },
            fontFamily = Urbanist,
            fontSize = 13.sp,
            textAlign = TextAlign.Center,
            modifier = Modifier.clip(CircleShape).pressable(onClick).padding(horizontal = 12.dp, vertical = 8.dp),
        )
    }
}

/**
 * "বাংলা / English": switches the app language on every Android version (AppLanguage:
 * per-app language on Android 13+, a saved choice on Android 8–12). Frosted on the photo,
 * light grey on white.
 */
@Composable
private fun LanguageSwitch(onDark: Boolean, modifier: Modifier = Modifier) {
    val toBangla = !AppLanguage.isBangla()
    val label = stringResource(if (toBangla) R.string.language_bangla else R.string.language_english)
    val language = stringResource(R.string.language)
    Row(
        modifier.clip(CircleShape)
            .background(if (onDark) Color.White.copy(alpha = 0.22f) else Auth.Field)
            .pressable { AppLanguage.set(if (toBangla) "bn" else "en") }
            .semantics { contentDescription = "$language: $label" }
            .padding(horizontal = 12.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        val tint = if (onDark) Color.White else Auth.Ink
        Icon(Icons.Rounded.Language, contentDescription = null, tint = tint, modifier = Modifier.size(16.dp))
        Spacer(Modifier.width(6.dp))
        Text(label, color = tint, fontFamily = Urbanist, fontWeight = FontWeight.Medium, fontSize = 13.sp, maxLines = 1)
    }
}

/**
 * Every sign-in page on a desktop (DESKTOP-WEB-PLAN.md): the hero photo with the navy veil and the
 * white ZamZam One logo fills the left side; the same title, form and links sit in a centred column
 * (max 440 dp) on the white right side, with the back button and the language switch above them.
 */
@Composable
internal fun AuthDesktopFrame(title: String, subtitle: String, onBack: (() -> Unit)?, onEnter: (() -> Unit)?, content: @Composable () -> Unit) {
    Row(Modifier.fillMaxSize().background(Auth.Page)) {
        Box(Modifier.weight(1.05f).fillMaxHeight().padding(14.dp).clip(RoundedCornerShape(28.dp)).background(Auth.Ink)) {
            Image(
                painterResource(R.drawable.auth_hero),
                contentDescription = null,
                contentScale = ContentScale.Crop,
                modifier = Modifier.matchParentSize(),
            )
            Box(Modifier.matchParentSize().background(Brush.verticalGradient(listOf(Color(0x33101C3A), Color(0x66101C3A)))))
            Image(
                painterResource(R.drawable.logo_zamzam_one_white),
                contentDescription = stringResource(R.string.brand_name),
                contentScale = ContentScale.Fit,
                modifier = Modifier.align(Alignment.Center).fillMaxWidth(0.64f).widthIn(max = 460.dp),
            )
        }
        Box(Modifier.weight(1f).fillMaxHeight()) {
            Row(Modifier.fillMaxWidth().padding(horizontal = 28.dp, vertical = 20.dp), verticalAlignment = Alignment.CenterVertically) {
                if (onBack != null) {
                    Box(
                        Modifier.size(42.dp).clip(CircleShape).background(Auth.Field).pressable(onBack).pointerHoverIcon(PointerIcon.Hand),
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(Icons.AutoMirrored.Rounded.KeyboardArrowLeft, contentDescription = stringResource(R.string.back), tint = Auth.Text, modifier = Modifier.size(24.dp))
                    }
                }
                Spacer(Modifier.weight(1f))
                LanguageSwitch(onDark = false)
            }
            Column(
                Modifier.align(Alignment.Center).widthIn(max = 440.dp).fillMaxWidth().padding(horizontal = 28.dp)
                    // Enter in any field sends the form, as on any desktop sign-in page.
                    .onPreviewKeyEvent { e ->
                        if (onEnter != null && e.type == KeyEventType.KeyDown && (e.key == Key.Enter || e.key == Key.NumPadEnter)) { onEnter(); true } else false
                    }
                    .verticalScroll(rememberScrollState()),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                Spacer(Modifier.height(72.dp))
                AuthTitle(title, subtitle, onHero = false)
                Spacer(Modifier.height(6.dp))
                content()
                Spacer(Modifier.height(40.dp))
            }
        }
    }
}
