package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleIn
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.ErrorOutline
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.WarningAmber
import androidx.compose.material3.ButtonColors
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.ButtonElevation
import androidx.compose.material3.Icon
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.LocalTextStyle
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ProvideTextStyle
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.scale
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalDensity
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.compose.ui.window.Popup
import androidx.compose.ui.window.PopupProperties
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.ui.investor.LocalFinLook
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.theme.Motion
import com.zamzamint.ims.ui.theme.Urbanist
import kotlinx.coroutines.delay

/*
 * Every pop-up of the app in one look (owner 2026-12-14): "the small pop-up messages must be
 * designed too — every section, not one". One place draws all of them:
 *
 * - [ImsAlertDialog] replaces Material's plain AlertDialog everywhere (files import it as
 *   `AlertDialog`, so every window of Warehouse, Purchasing, Stock, Investment, Website,
 *   Orders … gets it). A white 30 dp card with a feather-light shadow, a soft round icon that
 *   says at a glance what kind of message it is ([DialogTone]), a big clear title, a round ✕,
 *   and two big equal pill buttons at the bottom (48 dp touch, easy for the thumb).
 * - [ImsTextButton] is imported as `TextButton`: inside a dialog's button row it becomes the
 *   pill (lime = the main step, soft grey = cancel, soft red = delete / cancel for good);
 *   everywhere else it is Material's plain TextButton, unchanged.
 * - [AppToast] replaces Android's grey Toast: a floating white pill with a coloured icon.
 *
 * The look follows the side: CEO (lime on white), Staff (Staff lime), Investor (the Fin glass
 * look: black pill, Urbanist, petal glow — DESIGN.md §10).
 */

/** What a window is about; drawn as the round icon above its title. */
enum class DialogTone { Plain, Info, Success, Warning, Danger, Error }

/** Which button slot of a dialog a [ImsTextButton] is in (None = not in a dialog's button row). */
internal enum class DialogSlot { None, Confirm, Dismiss }

internal val LocalDialogSlot = compositionLocalOf { DialogSlot.None }

private data class ToneLook(val icon: ImageVector, val bg: Color, val fg: Color)

private fun toneLook(tone: DialogTone, fin: Boolean): ToneLook? = when (tone) {
    DialogTone.Plain -> null
    DialogTone.Info -> ToneLook(Icons.Rounded.Info, Color(0xFFE4EFFC), Color(0xFF2F6FB8))
    DialogTone.Success -> ToneLook(Icons.Rounded.CheckCircle, if (fin) Fin.GreenSoft else Ims.LimeSoft, if (fin) Fin.Income else Ims.LimeDeep)
    DialogTone.Warning -> ToneLook(Icons.Rounded.WarningAmber, Ims.AmberSoft, Color(0xFFB07D00))
    DialogTone.Danger -> ToneLook(Icons.Rounded.WarningAmber, Ims.RedSoft, Ims.Red)
    DialogTone.Error -> ToneLook(Icons.Rounded.ErrorOutline, Ims.RedSoft, Ims.Red)
}

/**
 * The app's one dialog. Same parameters as Material's AlertDialog (so existing windows only
 * swap the import), plus [tone] for the round icon and [showClose] for the ✕.
 * [containerColor], [shape], the content colours and [tonalElevation] are accepted for
 * compatibility and ignored: the look is the app's, not the caller's.
 */
@Composable
fun ImsAlertDialog(
    onDismissRequest: () -> Unit,
    confirmButton: @Composable () -> Unit,
    modifier: Modifier = Modifier,
    dismissButton: @Composable (() -> Unit)? = null,
    icon: @Composable (() -> Unit)? = null,
    title: @Composable (() -> Unit)? = null,
    text: @Composable (() -> Unit)? = null,
    @Suppress("UNUSED_PARAMETER") shape: Shape = RoundedCornerShape(30.dp),
    @Suppress("UNUSED_PARAMETER") containerColor: Color = Color.Unspecified,
    @Suppress("UNUSED_PARAMETER") iconContentColor: Color = Color.Unspecified,
    @Suppress("UNUSED_PARAMETER") titleContentColor: Color = Color.Unspecified,
    @Suppress("UNUSED_PARAMETER") textContentColor: Color = Color.Unspecified,
    @Suppress("UNUSED_PARAMETER") tonalElevation: Dp = 0.dp,
    properties: DialogProperties = DialogProperties(),
    tone: DialogTone = DialogTone.Plain,
    showClose: Boolean = true,
) {
    val fin = LocalFinLook.current
    val ink = if (fin) Fin.Ink else Ims.Ink
    val body = if (fin) Color(0xFF4A4F55) else Color(0xFF454A43)
    val cardShape = RoundedCornerShape(30.dp)
    val maxHeight = screenHeightDp() * 0.88f
    Dialog(
        onDismissRequest = onDismissRequest,
        properties = fullWidthDialog(properties),
    ) {
        val shown = remember { androidx.compose.animation.core.MutableTransitionState(false) }.apply { targetState = true }
        // Micro-interactions (owner 2026-12-30): an ease-out fade and a small rise in scale, no spring (Motion tokens).
        AnimatedVisibility(shown, enter = fadeIn(Motion.enter(Motion.Menu)) + scaleIn(Motion.enter(Motion.Modal), initialScale = 0.94f)) {
            Box(
                modifier
                    .padding(horizontal = 20.dp, vertical = 24.dp)
                    .imePadding()
                    .widthIn(max = 460.dp)
                    .fillMaxWidth()
                    .heightIn(max = maxHeight)
                    .shadow(28.dp, cardShape, ambientColor = if (fin) Fin.Shadow.copy(alpha = 0.35f) else Ims.Shadow.copy(alpha = 0.22f), spotColor = if (fin) Fin.Shadow.copy(alpha = 0.35f) else Ims.Shadow.copy(alpha = 0.22f))
                    .clip(cardShape)
                    .background(Color.White)
                    .background(dialogGlow(fin))
                    .border(1.dp, Color.White, cardShape),
            ) {
                Column(Modifier.padding(start = 22.dp, end = 22.dp, top = 20.dp, bottom = 20.dp)) {
                    val look = toneLook(tone, fin)
                    val hasTop = look != null || icon != null
                    val titleStyle = MaterialTheme.typography.titleLarge.copy(
                        fontSize = 21.sp, fontWeight = FontWeight.ExtraBold, lineHeight = 27.sp, color = ink,
                        fontFamily = if (fin) Urbanist else MaterialTheme.typography.titleLarge.fontFamily,
                    )
                    val drawTitle: @Composable () -> Unit = {
                        if (title != null) {
                            ProvideTextStyle(titleStyle) { CompositionLocalProvider(LocalContentColor provides ink) { title() } }
                        }
                    }
                    if (hasTop) {
                        // A round icon says at a glance what the window is about; the ✕ sits beside it.
                        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.Top) {
                            if (icon != null) {
                                Box(
                                    Modifier.size(52.dp).clip(CircleShape).background(look?.bg ?: Ims.LimeSoft),
                                    contentAlignment = Alignment.Center,
                                ) { CompositionLocalProvider(LocalContentColor provides (look?.fg ?: Ims.LimeDeep)) { icon() } }
                            } else if (look != null) {
                                ToneBadge(look)
                            }
                            Spacer(Modifier.weight(1f))
                            if (showClose) CloseDot(fin, onDismissRequest)
                        }
                        Spacer(Modifier.height(14.dp))
                        drawTitle()
                    } else if (title != null || showClose) {
                        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                            Box(Modifier.weight(1f)) { drawTitle() }
                            if (showClose) {
                                Spacer(Modifier.size(10.dp))
                                CloseDot(fin, onDismissRequest)
                            }
                        }
                    }
                    if (title != null || hasTop || showClose) Spacer(Modifier.height(10.dp))
                    if (text != null) {
                        Box(Modifier.weight(1f, fill = false)) {
                            ProvideTextStyle(
                                MaterialTheme.typography.bodyLarge.copy(
                                    fontSize = 15.sp, lineHeight = 22.sp, color = body,
                                    fontFamily = if (fin) Urbanist else MaterialTheme.typography.bodyLarge.fontFamily,
                                ),
                            ) {
                                // Text boxes in a window get the app's soft round corners (unless a screen gave its own).
                                MaterialTheme(
                                    colorScheme = MaterialTheme.colorScheme,
                                    typography = MaterialTheme.typography,
                                    shapes = MaterialTheme.shapes.copy(extraSmall = RoundedCornerShape(16.dp)),
                                ) {
                                    CompositionLocalProvider(LocalContentColor provides body) { text() }
                                }
                            }
                        }
                    }
                    Spacer(Modifier.height(20.dp))
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.CenterVertically) {
                        if (dismissButton != null) {
                            Box(Modifier.weight(1f), contentAlignment = Alignment.Center) {
                                CompositionLocalProvider(LocalDialogSlot provides DialogSlot.Dismiss) { dismissButton() }
                            }
                        }
                        Box(Modifier.weight(1f), contentAlignment = Alignment.Center) {
                            CompositionLocalProvider(LocalDialogSlot provides DialogSlot.Confirm) { confirmButton() }
                        }
                    }
                }
            }
        }
    }
}

/** The whisper of colour at the card's top corner: lime on the CEO / Staff side, the pink-orange petal on the Investor side. */
private fun dialogGlow(fin: Boolean): Brush = Brush.radialGradient(
    colors = if (fin) listOf(Color(0x33FF9A8B), Color(0x14FFC58A), Color.Transparent) else listOf(Color(0x26B8F23A), Color(0x0FCCFF4D), Color.Transparent),
    center = androidx.compose.ui.geometry.Offset(Float.POSITIVE_INFINITY, 0f),
    radius = 520f,
)

@Composable
private fun ToneBadge(look: ToneLook) {
    Box(
        Modifier
            .size(52.dp)
            .shadow(8.dp, CircleShape, ambientColor = look.fg.copy(alpha = 0.35f), spotColor = look.fg.copy(alpha = 0.3f))
            .clip(CircleShape)
            .background(Brush.linearGradient(listOf(Color.White, look.bg)))
            .border(1.5.dp, Color.White, CircleShape),
        contentAlignment = Alignment.Center,
    ) {
        Icon(look.icon, contentDescription = null, tint = look.fg, modifier = Modifier.size(28.dp))
    }
}

@Composable
private fun CloseDot(fin: Boolean, onClick: () -> Unit) {
    Box(
        Modifier
            .size(36.dp)
            .clip(CircleShape)
            .background(if (fin) Fin.Field else Color(0xFFF2F3EF))
            .clickable(role = Role.Button, onClick = onClick),
        contentAlignment = Alignment.Center,
    ) {
        Icon(Icons.Rounded.Close, contentDescription = stringResource(R.string.close), tint = if (fin) Fin.Ink else Ims.Ink, modifier = Modifier.size(18.dp))
    }
}

/**
 * Imported as `TextButton` in the screens. In a dialog's button row it is the big pill
 * ([danger] = soft red, for delete / cancel-for-good); anywhere else it is Material's TextButton.
 */
@Composable
fun ImsTextButton(
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    enabled: Boolean = true,
    shape: Shape = ButtonDefaults.textShape,
    colors: ButtonColors = ButtonDefaults.textButtonColors(),
    elevation: ButtonElevation? = null,
    border: BorderStroke? = null,
    contentPadding: PaddingValues = ButtonDefaults.TextButtonContentPadding,
    interactionSource: MutableInteractionSource? = null,
    danger: Boolean = false,
    content: @Composable RowScope.() -> Unit,
) {
    val slot = LocalDialogSlot.current
    if (slot == DialogSlot.None) {
        androidx.compose.material3.TextButton(onClick, modifier, enabled, shape, colors, elevation, border, contentPadding, interactionSource, content)
        return
    }
    DialogPill(onClick, enabled, primary = slot == DialogSlot.Confirm, danger = danger, modifier = modifier, content = content)
}

/** True inside a dialog's button row, so other pill helpers can draw the dialog pill there. */
@Composable
fun inDialogButtonRow(): Boolean = LocalDialogSlot.current != DialogSlot.None

/** The dialog pill with a plain label, for helpers that are not a TextButton (e.g. StaffActionPill). */
@Composable
fun DialogButtonPill(text: String, onClick: () -> Unit, enabled: Boolean = true, danger: Boolean = false) {
    DialogPill(onClick, enabled, primary = LocalDialogSlot.current == DialogSlot.Confirm, danger = danger, modifier = Modifier) {
        Text(text, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

/** The dialog pill outside a dialog's button row (the calendar's own Cancel / Choose). */
@Composable
fun StandalonePill(text: String, primary: Boolean, enabled: Boolean = true, onClick: () -> Unit) {
    DialogPill(onClick, enabled, primary = primary, danger = false, modifier = Modifier) {
        Text(text, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun DialogPill(onClick: () -> Unit, enabled: Boolean, primary: Boolean, danger: Boolean, modifier: Modifier, content: @Composable RowScope.() -> Unit) {
    val fin = LocalFinLook.current
    val staff = LocalStaffLook.current
    val source = remember { MutableInteractionSource() }
    val pressed by source.collectIsPressedAsState()
    val s by androidx.compose.animation.core.animateFloatAsState(if (pressed) Motion.PressScale else 1f, Motion.press(pressed), label = "pill")
    val (bg: Brush, fg: Color) = when {
        danger -> Brush.verticalGradient(listOf(Color(0xFFFFE9E9), Ims.RedSoft)) to Color(0xFFC62F35)
        !primary -> Brush.verticalGradient(listOf(if (fin) Fin.Field else Color(0xFFF3F4F0), if (fin) Fin.Field else Color(0xFFEEF0EA))) to (if (fin) Fin.Ink else Ims.Ink)
        fin -> Brush.verticalGradient(listOf(Color(0xFF2A2B2D), Fin.Ink)) to Color.White
        staff -> Brush.verticalGradient(listOf(Color(0xFFE6F79A), Color(0xFFDDF37E))) to Color(0xFF151714)
        else -> Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime)) to Ims.Ink
    }
    val pill = CircleShape
    Row(
        modifier
            .fillMaxWidth()
            .scale(s)
            .then(if (primary && enabled && !danger) Modifier.shadow(8.dp, pill, ambientColor = if (fin) Color.Black.copy(alpha = 0.25f) else Ims.Lime.copy(alpha = 0.55f), spotColor = if (fin) Color.Black.copy(alpha = 0.25f) else Ims.Lime.copy(alpha = 0.5f)) else Modifier)
            .clip(pill)
            .background(bg)
            .alpha(if (enabled) 1f else 0.45f)
            .heightIn(min = 50.dp)
            .clickable(interactionSource = source, indication = androidx.compose.material3.ripple(), enabled = enabled, role = Role.Button, onClick = onClick)
            .padding(horizontal = 16.dp, vertical = 12.dp),
        horizontalArrangement = Arrangement.Center,
        verticalAlignment = Alignment.CenterVertically,
    ) {
        CompositionLocalProvider(LocalContentColor provides fg, LocalDialogSlot provides DialogSlot.None) {
            ProvideTextStyle(LocalTextStyle.current.merge(MaterialTheme.typography.labelLarge.copy(fontSize = 15.sp, fontWeight = FontWeight.Bold, color = fg, fontFamily = if (fin) Urbanist else MaterialTheme.typography.labelLarge.fontFamily))) {
                content()
            }
        }
    }
}

// ================================================================ bottom sheets

/** Every bottom sheet: white, 32 dp round top, a soft grey handle (pass to ModalBottomSheet). */
val ImsSheetShape = RoundedCornerShape(topStart = 32.dp, topEnd = 32.dp)

@Composable
fun ImsSheetHandle() {
    Box(Modifier.padding(top = 10.dp, bottom = 6.dp).size(width = 42.dp, height = 5.dp).clip(CircleShape).background(Color(0xFFE2E5DF)))
}

// ================================================================ toasts

enum class ToastKind { Success, Info, Error }

/**
 * The app's own toast (replaces Android's grey Toast): call [show] from anywhere, the host in
 * MainActivity draws it as a floating white pill above everything, dialogs included.
 */
object AppToast {
    internal class Item(val text: String, val kind: ToastKind, val long: Boolean, val id: Long)

    private var counter = 0L
    internal var current by mutableStateOf<Item?>(null)

    fun show(text: String?, kind: ToastKind = ToastKind.Success, long: Boolean = false) {
        if (text.isNullOrBlank()) return
        current = Item(text, kind, long || kind == ToastKind.Error, ++counter)
    }

    fun error(text: String?) = show(text, ToastKind.Error, long = true)
    fun info(text: String?) = show(text, ToastKind.Info, long = true)
}

@Composable
fun AppToastHost() {
    val item = AppToast.current ?: return
    var visible by remember(item.id) { mutableStateOf(false) }
    LaunchedEffect(item.id) {
        visible = true
        delay(if (item.long) 4000 else 2600)
        visible = false
        delay(250)
        if (AppToast.current?.id == item.id) AppToast.current = null
    }
    val lift = with(LocalDensity.current) { 104.dp.roundToPx() }
    Popup(alignment = Alignment.BottomCenter, offset = IntOffset(0, -lift), properties = PopupProperties(focusable = false)) {
        AnimatedVisibility(
            visible,
            // Ease-out in, ease-in out (Motion tokens); a new toast takes the old one's place.
            enter = fadeIn(Motion.enter(Motion.Menu)) + slideInVertically(Motion.enter(Motion.Tab)) { it / 2 },
            exit = fadeOut(Motion.exit(Motion.Quick)) + slideOutVertically(Motion.exit(Motion.Menu)) { it / 2 },
        ) {
            ToastPill(item) { visible = false }
        }
    }
}

@Composable
private fun ToastPill(item: AppToast.Item, onTap: () -> Unit) {
    val (icon, bg, fg) = when (item.kind) {
        ToastKind.Success -> Triple(Icons.Rounded.CheckCircle, Ims.LimeSoft, Ims.LimeDeep)
        ToastKind.Info -> Triple(Icons.Rounded.Info, Color(0xFFE4EFFC), Color(0xFF2F6FB8))
        ToastKind.Error -> Triple(Icons.Rounded.ErrorOutline, Ims.RedSoft, Ims.Red)
    }
    val shape = RoundedCornerShape(26.dp)
    Row(
        Modifier
            .navigationBarsPadding()
            .padding(horizontal = 20.dp)
            .widthIn(max = 440.dp)
            .shadow(18.dp, shape, ambientColor = Ims.Shadow.copy(alpha = 0.25f), spotColor = Ims.Shadow.copy(alpha = 0.25f))
            .clip(shape)
            .background(Color.White.copy(alpha = 0.97f))
            .border(1.dp, Color(0xFFEDEFEA), shape)
            .clickable(onClick = onTap)
            // Read out by TalkBack / VoiceOver when it appears; a problem interrupts, the rest waits its turn.
            .semantics { liveRegion = if (item.kind == ToastKind.Error) LiveRegionMode.Assertive else LiveRegionMode.Polite }
            .padding(start = 8.dp, end = 18.dp, top = 8.dp, bottom = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(36.dp).clip(CircleShape).background(bg), contentAlignment = Alignment.Center) {
            Icon(icon, contentDescription = null, tint = fg, modifier = Modifier.size(21.dp))
        }
        Spacer(Modifier.size(10.dp))
        Text(item.text, color = Ims.Ink, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, lineHeight = 19.sp, maxLines = 4, overflow = TextOverflow.Ellipsis)
    }
}
