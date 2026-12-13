package com.zamzamint.ims.ui.auth

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.AlternateEmail
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.Key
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
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Urbanist
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import com.zamzamint.ims.data.Money
import java.util.Locale

/*
 * Sign-in look (owner, 2026-12-11): every sign-in page — Log in, SMS-code sign-in, forgot
 * password, invite join — is built like the owner's image (a frosted glass log-in card on a
 * soft blurred photo, a black card under it, a white date card with a pink glow, thin
 * Urbanist type, black pill + round black arrow as the one action). The picture behind is our
 * own (res/drawable-nodpi/auth_backdrop.webp), not the reference photo. DESIGN.md §11.
 * The shared form pieces (ImsField, ErrorLine, SubmitButton, OtpBoxes) switch to this look
 * while LocalAuthLook is on; AuthFrame turns it on, so Profile and other pages keep theirs.
 */
internal val LocalAuthLook = staticCompositionLocalOf { false }

internal object Auth {
    val Ink = Color(0xFF1E1E1E)
    val Text = Color(0xFF2B2B2B)
    val Muted = Color(0xFF6F6E73)
    val Faint = Color(0xFF9C9BA1)
    val Glass = Color(0x6BFFFFFF)          // the log-in card (white 42 %)
    val GlassRim = Color(0x99FFFFFF)
    val Field = Color(0x8CFFFFFF)          // a field inside the card (white 55 %)
    val DatePanel = Color(0xFFEFEFEF)
    val Pink = Color(0xFFF4BFCD)
    val ErrorFill = Color(0xB3FFE1E5)
    val Shadow = Color(0xFF4A4A5A)
    val Card = RoundedCornerShape(30.dp)
}

/** The blurred picture behind every sign-in page. */
@Composable
internal fun AuthBackdrop(content: @Composable BoxScope.() -> Unit) {
    Box(Modifier.fillMaxSize().background(Color(0xFFCBCED8))) {
        Image(
            painterResource(R.drawable.auth_backdrop),
            contentDescription = null,
            contentScale = ContentScale.Crop,
            modifier = Modifier.fillMaxSize(),
        )
        content()
    }
}

/** The frosted log-in card: faint brand on the left, a small word on the right, a big light title with a chip. */
@Composable
internal fun GlassAuthCard(title: String, chip: String?, content: @Composable ColumnScope.() -> Unit) {
    Column(
        Modifier.fillMaxWidth()
            .shadow(18.dp, Auth.Card, ambientColor = Auth.Shadow.copy(alpha = 0.10f), spotColor = Auth.Shadow.copy(alpha = 0.16f))
            .clip(Auth.Card)
            .background(Brush.verticalGradient(listOf(Color(0x80FFFFFF), Auth.Glass)))
            .border(1.dp, Auth.GlassRim, Auth.Card)
            .padding(horizontal = 20.dp, vertical = 22.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp),
    ) {
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Text(stringResource(R.string.auth_brand), color = Auth.Faint, fontFamily = Urbanist, fontWeight = FontWeight.Normal, fontSize = 15.sp, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(stringResource(R.string.auth_corner), color = Auth.Text, fontFamily = Urbanist, fontWeight = FontWeight.Medium, fontSize = 16.sp)
        }
        Row(Modifier.fillMaxWidth().padding(top = 18.dp, bottom = 4.dp), verticalAlignment = Alignment.CenterVertically) {
            Text(title, color = Auth.Ink, fontFamily = Urbanist, fontWeight = FontWeight.Normal, fontSize = 30.sp, lineHeight = 36.sp, modifier = Modifier.weight(1f))
            if (chip != null) {
                Spacer(Modifier.width(8.dp))
                Row(
                    Modifier.clip(CircleShape).border(1.dp, Color.White.copy(alpha = 0.85f), CircleShape)
                        .background(Color.White.copy(alpha = 0.25f)).padding(horizontal = 12.dp, vertical = 7.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Box(Modifier.size(16.dp).clip(CircleShape).background(Auth.Ink), contentAlignment = Alignment.Center) {
                        Icon(Icons.Rounded.Lock, contentDescription = null, tint = Color.White, modifier = Modifier.size(10.dp))
                    }
                    Spacer(Modifier.width(6.dp))
                    Text(chip, color = Auth.Text, fontFamily = Urbanist, fontSize = 12.sp, maxLines = 1)
                }
            }
        }
        content()
    }
}

/** A pill field: white round icon on the left, the label as placeholder (small above once typed). */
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
        password -> Icons.Rounded.Key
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
        keyboardOptions = KeyboardOptions(keyboardType = if (password) KeyboardType.Password else keyboard),
        visualTransformation = if (password && !visible) PasswordVisualTransformation() else VisualTransformation.None,
        modifier = Modifier.fillMaxWidth().semantics { contentDescription = label },
        decorationBox = { inner ->
            Row(
                Modifier.fillMaxWidth().heightIn(min = 56.dp).clip(CircleShape).background(Auth.Field)
                    .padding(start = 8.dp, end = 8.dp, top = 6.dp, bottom = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(Modifier.size(40.dp).clip(CircleShape).background(Color.White), contentAlignment = Alignment.Center) {
                    Icon(icon, contentDescription = null, tint = Auth.Ink, modifier = Modifier.size(19.dp))
                }
                Spacer(Modifier.width(14.dp))
                Box(Modifier.weight(1f)) {
                    if (value.isEmpty()) {
                        Text(label, color = Auth.Text, fontFamily = Urbanist, fontSize = 16.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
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
                        Modifier.size(36.dp).clip(CircleShape).pressable { visible = !visible },
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(
                            if (visible) Icons.Rounded.VisibilityOff else Icons.Rounded.Visibility,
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

/** The small white pill inside a field ("I forgot"). */
@Composable
internal fun AuthWhitePill(text: String, onClick: () -> Unit) {
    Box(
        Modifier.clip(CircleShape).background(Color.White).pressable(onClick).padding(horizontal = 14.dp, vertical = 9.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, color = Auth.Ink, fontFamily = Urbanist, fontSize = 13.sp, maxLines = 1)
    }
}

/** The one action: a black pill with its word and a round black arrow beside it (as in the image). */
@Composable
internal fun AuthSubmit(text: String, busy: Boolean, onClick: () -> Unit, note: String? = null) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        if (note != null) {
            Text(note, color = Auth.Text, fontFamily = Urbanist, fontSize = 12.sp, lineHeight = 16.sp, modifier = Modifier.weight(1f).padding(end = 12.dp))
        } else {
            Spacer(Modifier.weight(1f))
        }
        // The pill runs under the round arrow, which sits on its right end.
        Box(Modifier.heightIn(min = 50.dp).then(if (busy) Modifier else Modifier.pressable(onClick)), contentAlignment = Alignment.CenterEnd) {
            if (text.isNotEmpty()) {
                Box(
                    Modifier.padding(end = 34.dp).height(46.dp).clip(CircleShape).background(Auth.Ink).padding(start = 20.dp, end = 26.dp),
                    contentAlignment = Alignment.Center,
                ) {
                    Text(text, color = Color.White, fontFamily = Urbanist, fontWeight = FontWeight.Medium, fontSize = 15.sp, maxLines = 1)
                }
            }
            Box(
                Modifier.size(50.dp)
                    .shadow(8.dp, CircleShape, ambientColor = Auth.Shadow.copy(alpha = 0.3f), spotColor = Auth.Shadow.copy(alpha = 0.3f))
                    .clip(CircleShape).background(Auth.Ink).border(2.dp, Color.White.copy(alpha = 0.14f), CircleShape),
                contentAlignment = Alignment.Center,
            ) {
                if (busy) {
                    CircularProgressIndicator(color = Color.White, strokeWidth = 2.dp, modifier = Modifier.size(20.dp))
                } else {
                    Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = text.ifEmpty { null }, tint = Color.White, modifier = Modifier.size(24.dp))
                }
            }
        }
    }
}

/** A plain soft message inside the glass card (rose for a problem, white for a note). */
@Composable
internal fun AuthNote(text: String, problem: Boolean = false) {
    Box(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp))
            .background(if (problem) Auth.ErrorFill else Color.White.copy(alpha = 0.55f))
            .padding(horizontal = 16.dp, vertical = 12.dp),
    ) {
        Text(text, color = Auth.Ink, fontFamily = Urbanist, fontSize = 14.sp, lineHeight = 19.sp)
    }
}

/** A quiet text link (centred), like "Click here for more info." in the image. */
@Composable
internal fun AuthLink(text: String, onClick: () -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.Center) {
        Text(
            text,
            color = Auth.Text,
            fontFamily = Urbanist,
            fontSize = 13.sp,
            modifier = Modifier.clip(CircleShape).pressable(onClick).padding(horizontal = 12.dp, vertical = 8.dp),
        )
    }
}

/**
 * Under the glass card: the black card (name of the business) beside the white date card
 * with the pink glow and the language pill, as the two cards of the owner's image.
 */
@Composable
internal fun AuthFooterCards() {
    Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        BlackNameCard(Modifier.weight(1f).fillMaxHeight())
        DateCard(Modifier.weight(1f).fillMaxHeight())
    }
}

@Composable
private fun BlackNameCard(modifier: Modifier) {
    Column(
        modifier.heightIn(min = 196.dp).clip(Auth.Card).background(Color(0xFF1F1F1F)).padding(horizontal = 18.dp, vertical = 18.dp),
    ) {
        Text(stringResource(R.string.auth_black_title), color = Color.White, fontFamily = Urbanist, fontWeight = FontWeight.Normal, fontSize = 28.sp, lineHeight = 32.sp)
        Text(stringResource(R.string.auth_black_subtitle), color = Color(0xFFBDBDBD), fontFamily = Urbanist, fontSize = 16.sp, lineHeight = 20.sp)
        Spacer(Modifier.weight(1f))
        Text(
            stringResource(R.string.auth_black_footer),
            color = Color.White,
            fontFamily = Urbanist,
            fontSize = 15.sp,
            modifier = Modifier.align(Alignment.End).padding(top = 16.dp),
        )
    }
}

@Composable
private fun DateCard(modifier: Modifier) {
    val context = LocalContext.current
    val locale = context.resources.configuration.locales.get(0) ?: Locale.getDefault()
    val today = remember { LocalDate.now() }
    Box(
        modifier.heightIn(min = 196.dp).clip(Auth.Card).background(Color.White).padding(6.dp),
    ) {
        // The pink circle on the white side; the see-through grey panel softens the part under it.
        Canvas(Modifier.matchParentSize()) {
            val c = Offset(size.width * 0.70f, size.height * 0.50f)
            val r = size.minDimension * 0.34f
            drawCircle(Auth.Pink, r, c)
        }
        // The light grey panel on the left with the month and year.
        Column(Modifier.fillMaxHeight().fillMaxWidth(0.62f).clip(RoundedCornerShape(24.dp)).background(Auth.DatePanel.copy(alpha = 0.86f)).padding(12.dp)) {
            // CEO-034: Bangla has no short month ("ডিসেম্বর" is the short form too), so a long
            // month gets a smaller size instead of being cut; every digit follows the language.
            val month = today.format(DateTimeFormatter.ofPattern("MMM", locale))
            val monthSize = when { month.length <= 4 -> 30.sp; month.length <= 6 -> 24.sp; else -> 19.sp }
            Text(month, color = Auth.Ink, fontFamily = Urbanist, fontSize = monthSize, lineHeight = 32.sp, maxLines = 1, softWrap = false)
            Text(Money.digits(today.format(DateTimeFormatter.ofPattern("yyyy", locale))), color = Auth.Faint, fontFamily = Urbanist, fontSize = 26.sp, lineHeight = 30.sp, maxLines = 1)
        }
        Column(Modifier.align(Alignment.BottomStart).padding(start = 12.dp, bottom = 58.dp)) {
            Text(Money.digits(today.format(DateTimeFormatter.ofPattern("EEEE d", locale))), color = Auth.Text, fontFamily = Urbanist, fontSize = 12.sp, maxLines = 1)
            Text(Money.digits(today.format(DateTimeFormatter.ofPattern("MMMM yyyy", locale))), color = Auth.Text, fontFamily = Urbanist, fontSize = 12.sp, maxLines = 1)
        }
        LanguagePill(Modifier.align(Alignment.BottomEnd).padding(end = 4.dp, bottom = 4.dp))
    }
}

/**
 * The image's "Click Here ›" pill: switches the app between Bangla and English on every Android
 * version (AppLanguage: per-app language on Android 13+, a saved choice on Android 8–12).
 */
@Composable
private fun LanguagePill(modifier: Modifier) {
    val context = LocalContext.current
    val toBangla = !AppLanguage.isBangla(context)
    Row(modifier.pressable { AppLanguage.set(context, if (toBangla) "bn" else "en") }, verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.height(38.dp).clip(CircleShape).background(Auth.Ink).padding(start = 14.dp, end = 18.dp), contentAlignment = Alignment.Center) {
            Text(stringResource(if (toBangla) R.string.language_bangla else R.string.language_english), color = Color.White, fontFamily = Urbanist, fontSize = 13.sp, maxLines = 1)
        }
        Box(Modifier.size(38.dp).clip(CircleShape).background(Auth.Ink).border(2.dp, Color.White.copy(alpha = 0.12f), CircleShape), contentAlignment = Alignment.Center) {
            Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = stringResource(R.string.language), tint = Color.White, modifier = Modifier.size(20.dp))
        }
    }
}
