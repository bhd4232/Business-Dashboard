package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowBack
import androidx.compose.material.icons.automirrored.outlined.ArrowForward
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.Typography
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.LocalStaffLook
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.pressable
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.automirrored.outlined.OpenInNew
import androidx.compose.material.icons.automirrored.outlined.Send
import androidx.compose.material.icons.automirrored.outlined.ShowChart
import androidx.compose.material.icons.automirrored.outlined.TrendingUp
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.automirrored.rounded.ArrowForward
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.automirrored.rounded.OpenInNew
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.automirrored.rounded.ShowChart
import androidx.compose.material.icons.automirrored.rounded.TrendingUp
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Apartment
import androidx.compose.material.icons.outlined.AssignmentReturn
import androidx.compose.material.icons.outlined.Badge
import androidx.compose.material.icons.outlined.BrokenImage
import androidx.compose.material.icons.outlined.Business
import androidx.compose.material.icons.outlined.Calculate
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Campaign
import androidx.compose.material.icons.outlined.Cancel
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Checklist
import androidx.compose.material.icons.outlined.CreditCard
import androidx.compose.material.icons.outlined.Dashboard
import androidx.compose.material.icons.outlined.DeleteOutline
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.DoneAll
import androidx.compose.material.icons.outlined.DynamicFeed
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.Email
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Face
import androidx.compose.material.icons.outlined.FactCheck
import androidx.compose.material.icons.outlined.Favorite
import androidx.compose.material.icons.outlined.FavoriteBorder
import androidx.compose.material.icons.outlined.Flag
import androidx.compose.material.icons.outlined.Forum
import androidx.compose.material.icons.outlined.Groups
import androidx.compose.material.icons.outlined.Handshake
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Language
import androidx.compose.material.icons.outlined.Layers
import androidx.compose.material.icons.outlined.Lightbulb
import androidx.compose.material.icons.outlined.Link
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.MarkEmailUnread
import androidx.compose.material.icons.outlined.MeetingRoom
import androidx.compose.material.icons.outlined.NoteAdd
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.NotificationsActive
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.PersonAdd
import androidx.compose.material.icons.outlined.Phone
import androidx.compose.material.icons.outlined.PhoneAndroid
import androidx.compose.material.icons.outlined.PhotoCamera
import androidx.compose.material.icons.outlined.PictureAsPdf
import androidx.compose.material.icons.outlined.PlayCircle
import androidx.compose.material.icons.outlined.PushPin
import androidx.compose.material.icons.outlined.QrCode2
import androidx.compose.material.icons.outlined.RadioButtonUnchecked
import androidx.compose.material.icons.outlined.Receipt
import androidx.compose.material.icons.outlined.Remove
import androidx.compose.material.icons.outlined.RemoveCircleOutline
import androidx.compose.material.icons.outlined.Savings
import androidx.compose.material.icons.outlined.Send
import androidx.compose.material.icons.outlined.Settings
import androidx.compose.material.icons.outlined.ShoppingBag
import androidx.compose.material.icons.outlined.ShoppingCart
import androidx.compose.material.icons.outlined.Sms
import androidx.compose.material.icons.outlined.Store
import androidx.compose.material.icons.outlined.Storefront
import androidx.compose.material.icons.outlined.SupportAgent
import androidx.compose.material.icons.outlined.SwapHoriz
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material.icons.outlined.TrendingUp
import androidx.compose.material.icons.outlined.VerifiedUser
import androidx.compose.material.icons.outlined.Warehouse
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material.icons.outlined.Work
import androidx.compose.material.icons.outlined.Workspaces
import androidx.compose.material.icons.rounded.AccountBalance
import androidx.compose.material.icons.rounded.AccountBalanceWallet
import androidx.compose.material.icons.rounded.Add
import androidx.compose.material.icons.rounded.Apartment
import androidx.compose.material.icons.rounded.AssignmentReturn
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.BrokenImage
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.Calculate
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.Campaign
import androidx.compose.material.icons.rounded.Cancel
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.Checklist
import androidx.compose.material.icons.rounded.CreditCard
import androidx.compose.material.icons.rounded.Dashboard
import androidx.compose.material.icons.rounded.DeleteOutline
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material.icons.rounded.DoneAll
import androidx.compose.material.icons.rounded.DynamicFeed
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material.icons.rounded.Email
import androidx.compose.material.icons.rounded.ErrorOutline
import androidx.compose.material.icons.rounded.Face
import androidx.compose.material.icons.rounded.FactCheck
import androidx.compose.material.icons.rounded.Favorite
import androidx.compose.material.icons.rounded.FavoriteBorder
import androidx.compose.material.icons.rounded.Flag
import androidx.compose.material.icons.rounded.Forum
import androidx.compose.material.icons.rounded.Groups
import androidx.compose.material.icons.rounded.Handshake
import androidx.compose.material.icons.rounded.HourglassTop
import androidx.compose.material.icons.rounded.Inbox
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.Language
import androidx.compose.material.icons.rounded.Layers
import androidx.compose.material.icons.rounded.Lightbulb
import androidx.compose.material.icons.rounded.Link
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.MarkEmailUnread
import androidx.compose.material.icons.rounded.MeetingRoom
import androidx.compose.material.icons.rounded.NoteAdd
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.NotificationsActive
import androidx.compose.material.icons.rounded.Payments
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.PersonAdd
import androidx.compose.material.icons.rounded.Phone
import androidx.compose.material.icons.rounded.PhoneAndroid
import androidx.compose.material.icons.rounded.PhotoCamera
import androidx.compose.material.icons.rounded.PictureAsPdf
import androidx.compose.material.icons.rounded.PlayCircle
import androidx.compose.material.icons.rounded.PushPin
import androidx.compose.material.icons.rounded.QrCode2
import androidx.compose.material.icons.rounded.RadioButtonUnchecked
import androidx.compose.material.icons.rounded.Receipt
import androidx.compose.material.icons.rounded.Remove
import androidx.compose.material.icons.rounded.RemoveCircleOutline
import androidx.compose.material.icons.rounded.Savings
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Send
import androidx.compose.material.icons.rounded.Settings
import androidx.compose.material.icons.rounded.ShoppingBag
import androidx.compose.material.icons.rounded.ShoppingCart
import androidx.compose.material.icons.rounded.Sms
import androidx.compose.material.icons.rounded.Store
import androidx.compose.material.icons.rounded.Storefront
import androidx.compose.material.icons.rounded.SupportAgent
import androidx.compose.material.icons.rounded.SwapHoriz
import androidx.compose.material.icons.rounded.TaskAlt
import androidx.compose.material.icons.rounded.TrendingUp
import androidx.compose.material.icons.rounded.VerifiedUser
import androidx.compose.material.icons.rounded.Warehouse
import androidx.compose.material.icons.rounded.WarningAmber
import androidx.compose.material.icons.rounded.Work
import androidx.compose.material.icons.rounded.Workspaces

/*
 * The Staff look for the SHARED page pieces (owner 2026-12-09: "every Staff page, not only
 * Home"; owner chose a small switch in the shared pieces). MainActivity turns it on with
 * [StaffLookProvider] only when the office mode is Staff; each shared piece in
 * ui/components (SoftBento.kt, Components.kt) and ui/pages/Pages.kt asks LocalStaffLook first
 * and draws itself from here. Off (CEO, Investor) = nothing changes. Only the look changes:
 * every page keeps its own loaders, actions and permission checks.
 */

/** Turns the Staff look on for everything inside (fonts too). */
@Composable
fun StaffLookProvider(enabled: Boolean, content: @Composable () -> Unit) {
    if (!enabled) {
        content()
        return
    }
    CompositionLocalProvider(LocalStaffLook provides true) {
        MaterialTheme(colorScheme = MaterialTheme.colorScheme, typography = StaffTypography, content = content)
    }
}

private fun t(size: Int, weight: FontWeight, line: Int? = null, spacing: Float = 0f) =
    TextStyle(fontFamily = StaffFont, fontSize = size.sp, fontWeight = weight, letterSpacing = spacing.sp, lineHeight = line?.sp ?: androidx.compose.ui.unit.TextUnit.Unspecified)

/** Lighter type than the executive side: thin headlines, medium titles. */
private val StaffTypography: Typography by lazy {
    Typography(
        displayLarge = t(48, FontWeight.Light), displayMedium = t(40, FontWeight.Light), displaySmall = t(34, FontWeight.Light),
        headlineLarge = t(30, FontWeight.Normal, 36, -0.5f), headlineMedium = t(26, FontWeight.Normal, 32, -0.4f), headlineSmall = t(22, FontWeight.Normal, 28, -0.3f),
        titleLarge = t(19, FontWeight.Medium), titleMedium = t(16, FontWeight.SemiBold), titleSmall = t(14, FontWeight.SemiBold),
        bodyLarge = t(15, FontWeight.Normal, 21), bodyMedium = t(13, FontWeight.Normal, 19), bodySmall = t(12, FontWeight.Normal, 17),
        labelLarge = t(15, FontWeight.SemiBold), labelMedium = t(12, FontWeight.Medium), labelSmall = t(11, FontWeight.Medium),
    )
}

fun Pastel.toTint(): Tint = when (this) {
    Pastel.Lime -> Tint.Lime
    Pastel.Mint -> Tint.Mint
    Pastel.Sky -> Tint.Sky
    Pastel.Lavender -> Tint.Lavender
    Pastel.Peach -> Tint.Peach
    Pastel.Rose -> Tint.Rose
    Pastel.Amber -> Tint.Amber
    Pastel.Neutral -> Tint.Plain
}

/** The line (Outlined) twin of a Rounded icon used by the shared pages; unknown icons stay as they are. */
fun lineIcon(icon: ImageVector): ImageVector = LineIcons[icon.name] ?: icon

private val LineIcons: Map<String, ImageVector> by lazy {
    mapOf(
        Icons.AutoMirrored.Rounded.ArrowBack.name to Icons.AutoMirrored.Outlined.ArrowBack,
        Icons.AutoMirrored.Rounded.ArrowForward.name to Icons.AutoMirrored.Outlined.ArrowForward,
        Icons.AutoMirrored.Rounded.KeyboardArrowRight.name to Icons.AutoMirrored.Outlined.KeyboardArrowRight,
        Icons.AutoMirrored.Rounded.Logout.name to Icons.AutoMirrored.Outlined.Logout,
        Icons.AutoMirrored.Rounded.OpenInNew.name to Icons.AutoMirrored.Outlined.OpenInNew,
        Icons.AutoMirrored.Rounded.Send.name to Icons.AutoMirrored.Outlined.Send,
        Icons.AutoMirrored.Rounded.ShowChart.name to Icons.AutoMirrored.Outlined.ShowChart,
        Icons.AutoMirrored.Rounded.TrendingUp.name to Icons.AutoMirrored.Outlined.TrendingUp,
        Icons.Rounded.AccountBalance.name to Icons.Outlined.AccountBalance,
        Icons.Rounded.AccountBalanceWallet.name to Icons.Outlined.AccountBalanceWallet,
        Icons.Rounded.Add.name to Icons.Outlined.Add,
        Icons.Rounded.Apartment.name to Icons.Outlined.Apartment,
        Icons.Rounded.AssignmentReturn.name to Icons.Outlined.AssignmentReturn,
        Icons.Rounded.Badge.name to Icons.Outlined.Badge,
        Icons.Rounded.BrokenImage.name to Icons.Outlined.BrokenImage,
        Icons.Rounded.Business.name to Icons.Outlined.Business,
        Icons.Rounded.Calculate.name to Icons.Outlined.Calculate,
        Icons.Rounded.Call.name to Icons.Outlined.Call,
        Icons.Rounded.Campaign.name to Icons.Outlined.Campaign,
        Icons.Rounded.Cancel.name to Icons.Outlined.Cancel,
        Icons.Rounded.Check.name to Icons.Outlined.Check,
        Icons.Rounded.CheckCircle.name to Icons.Outlined.CheckCircle,
        Icons.Rounded.Checklist.name to Icons.Outlined.Checklist,
        Icons.Rounded.CreditCard.name to Icons.Outlined.CreditCard,
        Icons.Rounded.Dashboard.name to Icons.Outlined.Dashboard,
        Icons.Rounded.DeleteOutline.name to Icons.Outlined.DeleteOutline,
        Icons.Rounded.Description.name to Icons.Outlined.Description,
        Icons.Rounded.DoneAll.name to Icons.Outlined.DoneAll,
        Icons.Rounded.DynamicFeed.name to Icons.Outlined.DynamicFeed,
        Icons.Rounded.Edit.name to Icons.Outlined.Edit,
        Icons.Rounded.Email.name to Icons.Outlined.Email,
        Icons.Rounded.ErrorOutline.name to Icons.Outlined.ErrorOutline,
        Icons.Rounded.Face.name to Icons.Outlined.Face,
        Icons.Rounded.FactCheck.name to Icons.Outlined.FactCheck,
        Icons.Rounded.Favorite.name to Icons.Outlined.Favorite,
        Icons.Rounded.FavoriteBorder.name to Icons.Outlined.FavoriteBorder,
        Icons.Rounded.Flag.name to Icons.Outlined.Flag,
        Icons.Rounded.Forum.name to Icons.Outlined.Forum,
        Icons.Rounded.Groups.name to Icons.Outlined.Groups,
        Icons.Rounded.Handshake.name to Icons.Outlined.Handshake,
        Icons.Rounded.HourglassTop.name to Icons.Outlined.HourglassTop,
        Icons.Rounded.Inbox.name to Icons.Outlined.Inbox,
        Icons.Rounded.Info.name to Icons.Outlined.Info,
        Icons.Rounded.Inventory2.name to Icons.Outlined.Inventory2,
        Icons.Rounded.Language.name to Icons.Outlined.Language,
        Icons.Rounded.Layers.name to Icons.Outlined.Layers,
        Icons.Rounded.Lightbulb.name to Icons.Outlined.Lightbulb,
        Icons.Rounded.Link.name to Icons.Outlined.Link,
        Icons.Rounded.LocalShipping.name to Icons.Outlined.LocalShipping,
        Icons.Rounded.Lock.name to Icons.Outlined.Lock,
        Icons.Rounded.MarkEmailUnread.name to Icons.Outlined.MarkEmailUnread,
        Icons.Rounded.MeetingRoom.name to Icons.Outlined.MeetingRoom,
        Icons.Rounded.NoteAdd.name to Icons.Outlined.NoteAdd,
        Icons.Rounded.Notifications.name to Icons.Outlined.Notifications,
        Icons.Rounded.NotificationsActive.name to Icons.Outlined.NotificationsActive,
        Icons.Rounded.Payments.name to Icons.Outlined.Payments,
        Icons.Rounded.Person.name to Icons.Outlined.Person,
        Icons.Rounded.PersonAdd.name to Icons.Outlined.PersonAdd,
        Icons.Rounded.Phone.name to Icons.Outlined.Phone,
        Icons.Rounded.PhoneAndroid.name to Icons.Outlined.PhoneAndroid,
        Icons.Rounded.PhotoCamera.name to Icons.Outlined.PhotoCamera,
        Icons.Rounded.PictureAsPdf.name to Icons.Outlined.PictureAsPdf,
        Icons.Rounded.PlayCircle.name to Icons.Outlined.PlayCircle,
        Icons.Rounded.PushPin.name to Icons.Outlined.PushPin,
        Icons.Rounded.QrCode2.name to Icons.Outlined.QrCode2,
        Icons.Rounded.RadioButtonUnchecked.name to Icons.Outlined.RadioButtonUnchecked,
        Icons.Rounded.Receipt.name to Icons.Outlined.Receipt,
        Icons.Rounded.Remove.name to Icons.Outlined.Remove,
        Icons.Rounded.RemoveCircleOutline.name to Icons.Outlined.RemoveCircleOutline,
        Icons.Rounded.Savings.name to Icons.Outlined.Savings,
        Icons.Rounded.Search.name to Icons.Outlined.Search,
        Icons.Rounded.Send.name to Icons.Outlined.Send,
        Icons.Rounded.Settings.name to Icons.Outlined.Settings,
        Icons.Rounded.ShoppingBag.name to Icons.Outlined.ShoppingBag,
        Icons.Rounded.ShoppingCart.name to Icons.Outlined.ShoppingCart,
        Icons.Rounded.Sms.name to Icons.Outlined.Sms,
        Icons.Rounded.Store.name to Icons.Outlined.Store,
        Icons.Rounded.Storefront.name to Icons.Outlined.Storefront,
        Icons.Rounded.SupportAgent.name to Icons.Outlined.SupportAgent,
        Icons.Rounded.SwapHoriz.name to Icons.Outlined.SwapHoriz,
        Icons.Rounded.TaskAlt.name to Icons.Outlined.TaskAlt,
        Icons.Rounded.TrendingUp.name to Icons.Outlined.TrendingUp,
        Icons.Rounded.VerifiedUser.name to Icons.Outlined.VerifiedUser,
        Icons.Rounded.Warehouse.name to Icons.Outlined.Warehouse,
        Icons.Rounded.WarningAmber.name to Icons.Outlined.WarningAmber,
        Icons.Rounded.Work.name to Icons.Outlined.Work,
        Icons.Rounded.Workspaces.name to Icons.Outlined.Workspaces,    )
}

private val Card = RoundedCornerShape(26.dp)

// ---------------------------------------------------------------- frame

@Composable
fun StaffLookFrame(title: String, session: Session, onBack: (() -> Unit)?, action: (@Composable () -> Unit)?, content: @Composable () -> Unit) {
    StaffBackground {
        com.zamzamint.ims.ui.desktop.DesktopBody(modifier = Modifier.safeDrawingPadding()) {
            Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                if (onBack != null) {
                    CircleButton(Icons.AutoMirrored.Outlined.ArrowBack, stringResource(R.string.back), onBack)
                } else {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(Modifier.size(10.dp).clip(CircleShape).background(Staff.Ink))
                        Spacer(Modifier.width(4.dp))
                        Box(Modifier.size(10.dp).clip(CircleShape).background(Staff.LimeStrong))
                    }
                }
                Spacer(Modifier.weight(1f))
                if (session.sample) {
                    StaffSampleMark(stringResource(R.string.sample_badge))
                    Spacer(Modifier.width(8.dp))
                }
                if (action != null) action()
            }
            Text(
                title,
                style = staffText(30.sp, FontWeight.Normal).copy(lineHeight = 34.sp, letterSpacing = (-0.5).sp),
                maxLines = 2, overflow = TextOverflow.Ellipsis,
                modifier = Modifier.padding(start = 18.dp, end = 18.dp, top = 14.dp, bottom = 6.dp),
            )
            content()
        }
    }
}

@Composable
fun StaffLookBackground(modifier: Modifier, content: @Composable BoxScope.() -> Unit) {
    Box(modifier.fillMaxSize()) { StaffBackground(content) }
}

@Composable
fun StaffLookIconButton(icon: ImageVector, description: String?, onClick: () -> Unit, size: Dp) =
    CircleButton(lineIcon(icon), description, onClick, size)

@Composable
fun StaffLookSampleBadge(text: String) = StaffSampleMark(text)

// ---------------------------------------------------------------- cards

@Composable
private fun Modifier.staffCard(onClick: (() -> Unit)?) = this
    .shadow(12.dp, Card, ambientColor = Staff.Shadow.copy(alpha = 0.12f), spotColor = Staff.Shadow.copy(alpha = 0.12f))
    .clip(Card)
    .background(Color.White.copy(alpha = 0.9f))
    .border(1.dp, Color.White, Card)
    .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)

@Composable
fun StaffLookCard(modifier: Modifier, onClick: (() -> Unit)?, padding: PaddingValues, content: @Composable ColumnScope.() -> Unit) =
    Column(modifier.staffCard(onClick).padding(padding), content = content)

@Composable
fun StaffLookSurface(modifier: Modifier, content: @Composable () -> Unit) = Box(modifier.staffCard(null)) { content() }

@Composable
fun StaffLookPanel(modifier: Modifier, content: @Composable BoxScope.() -> Unit) =
    Box(modifier.staffCard(null).padding(18.dp), content = content)

@Composable
fun StaffLookLimeCard(modifier: Modifier, padding: PaddingValues, content: @Composable BoxScope.() -> Unit) =
    Box(modifier.clip(RoundedCornerShape(30.dp)).background(Staff.Lime).padding(padding), content = content)

// ---------------------------------------------------------------- small pieces

@Composable
fun StaffLookBadge(icon: ImageVector, tone: Pastel, size: Dp) = TintIcon(lineIcon(icon), tone.toTint(), size, size * 0.48f)

@Composable
fun StaffLookAvatar(name: String, size: Dp, icon: ImageVector?) {
    val letters = name.split(' ').filter { it.isNotBlank() }.take(2).joinToString("") { it.first().uppercase() }
    Box(Modifier.size(size).clip(CircleShape).background(Staff.Ink), contentAlignment = Alignment.Center) {
        if (icon != null || letters.isEmpty()) {
            Icon(lineIcon(icon ?: Icons.Outlined.Inbox), null, tint = Staff.Lime, modifier = Modifier.size(size * 0.5f))
        } else {
            Text(letters, style = staffText((size.value / 2.6f).sp, FontWeight.SemiBold, Staff.Lime))
        }
    }
}

@Composable
fun StaffLookStatusPill(text: String, tone: PillTone, dot: Boolean, big: Boolean, compact: Boolean) {
    val tint = when (tone) {
        PillTone.Lime -> Tint.Lime
        PillTone.Amber -> Tint.Amber
        PillTone.Red -> Tint.Rose
        PillTone.Neutral -> Tint.Plain
    }
    Row(
        Modifier.clip(CircleShape).background(tint.bg)
            .padding(horizontal = if (big) 16.dp else if (compact) 8.dp else 11.dp, vertical = if (big) 7.dp else if (compact) 3.dp else 5.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (dot) {
            Box(Modifier.size(6.dp).clip(CircleShape).background(tint.fg))
            Spacer(Modifier.width(5.dp))
        }
        Text(text, style = staffText(if (big) 15.sp else if (compact) 10.5.sp else 11.5.sp, FontWeight.SemiBold, tint.fg), maxLines = 1)
    }
}

@Composable
fun StaffLookCount(count: Int, danger: Boolean) =
    StaffPill(if (count > 99) "99+" else count.toString(), when { count == 0 -> Tint.Plain; danger -> Tint.Rose; else -> Tint.Lime }, height = 26.dp)

@Composable
fun StaffLookSection(text: String, modifier: Modifier) =
    Text(text, style = staffText(17.sp, FontWeight.Medium), modifier = modifier.padding(top = 12.dp, bottom = 2.dp, start = 4.dp))

@Composable
fun StaffLookEmpty(text: String) {
    Column(
        Modifier.fillMaxWidth().staffCard(null).padding(vertical = 26.dp, horizontal = 20.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        TintIcon(Icons.Outlined.Inbox, Tint.Plain, size = 56.dp, iconSize = 26.dp)
        Spacer(Modifier.height(10.dp))
        Text(text, style = staffText(14.sp, FontWeight.Medium, Staff.Muted), textAlign = TextAlign.Center)
    }
}

// ---------------------------------------------------------------- buttons and chips

@Composable
fun StaffLookChip(text: String, selected: Boolean, onClick: () -> Unit, modifier: Modifier) {
    Box(
        modifier
            .heightIn(min = 40.dp)
            .shadow(if (selected) 0.dp else 5.dp, CircleShape, ambientColor = Staff.Shadow.copy(alpha = 0.12f), spotColor = Staff.Shadow.copy(alpha = 0.12f))
            .clip(CircleShape)
            .background(if (selected) Staff.Ink else Color.White)
            .pressable(onClick)
            .padding(horizontal = 16.dp, vertical = 9.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, style = staffText(14.sp, FontWeight.Medium, if (selected) Color.White else Staff.Ink), maxLines = 1)
    }
}

@Composable
private fun Pill(text: String, bg: Color, fg: Color, modifier: Modifier, enabled: Boolean, onClick: () -> Unit, height: Dp = 42.dp, icon: ImageVector? = null) {
    Row(
        modifier
            .heightIn(min = height)
            .clip(CircleShape)
            .background(if (enabled) bg else Staff.PageSoft)
            .then(if (enabled) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = 18.dp, vertical = 9.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center,
    ) {
        Text(text, style = staffText(14.sp, FontWeight.SemiBold, if (enabled) fg else Staff.Faint), maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (icon != null) {
            Spacer(Modifier.width(6.dp))
            Icon(icon, null, tint = if (enabled) fg else Staff.Faint, modifier = Modifier.size(17.dp))
        }
    }
}

@Composable
fun StaffLookWhitePill(text: String, onClick: () -> Unit, modifier: Modifier, icon: ImageVector?, enabled: Boolean) =
    Pill(text, Color.White, Staff.Ink, modifier, enabled, onClick, icon = icon?.let { Icons.AutoMirrored.Outlined.ArrowForward })

@Composable
fun StaffLookTintPill(text: String, onClick: () -> Unit, modifier: Modifier, tone: Pastel, strong: Boolean, enabled: Boolean) =
    if (strong) Pill(text, Staff.Ink, Color.White, modifier, enabled, onClick, height = 40.dp)
    else Pill(text, tone.toTint().bg, tone.toTint().fg, modifier, enabled, onClick, height = 40.dp)

/** The main action of an inner page: the black Staff pill. */
@Composable
fun StaffLookMainAction(text: String, onClick: () -> Unit, modifier: Modifier, enabled: Boolean, compact: Boolean) =
    Pill(text, Staff.Ink, Color.White, modifier, enabled, onClick, height = if (compact) 44.dp else 52.dp, icon = Icons.AutoMirrored.Outlined.ArrowForward)

@Composable
fun StaffLookNewPill(text: String, onClick: () -> Unit, modifier: Modifier) {
    Row(
        modifier.heightIn(min = 38.dp).clip(CircleShape).background(Staff.Ink).pressable(onClick).padding(horizontal = 14.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(Icons.Outlined.Add, null, tint = Staff.Lime, modifier = Modifier.size(18.dp))
        Spacer(Modifier.width(4.dp))
        Text(text.removePrefix("+").trim(), style = staffText(13.sp, FontWeight.SemiBold, Color.White), maxLines = 1)
    }
}

@Composable
fun StaffLookRoundAction(icon: ImageVector, description: String?, onClick: () -> Unit, tone: Pastel) {
    val tint = tone.toTint()
    Box(Modifier.size(42.dp).clip(CircleShape).background(tint.bg).pressable(onClick), contentAlignment = Alignment.Center) {
        Icon(lineIcon(icon), description, tint = tint.fg, modifier = Modifier.size(20.dp))
    }
}

@Composable
fun StaffLookSearch(value: String, onValueChange: (String) -> Unit, hint: String, modifier: Modifier) {
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        placeholder = { Text(hint, style = staffText(14.sp, FontWeight.Normal, Staff.Muted)) },
        leadingIcon = { Icon(Icons.Outlined.Search, null, tint = Staff.Muted) },
        singleLine = true,
        shape = CircleShape,
        textStyle = staffText(14.sp, FontWeight.Normal),
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor = Staff.Ink.copy(alpha = 0.25f),
            unfocusedBorderColor = Color.White,
            focusedContainerColor = Color.White,
            unfocusedContainerColor = Color.White,
            cursorColor = Staff.Ink,
        ),
        modifier = modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp),
    )
}

// ---------------------------------------------------------------- rows and tiles

@Composable
fun StaffLookListRow(
    icon: ImageVector,
    tone: Pastel,
    title: String,
    modifier: Modifier,
    subtitle: String?,
    onClick: (() -> Unit)?,
    trailing: (@Composable () -> Unit)?,
    subtitleLines: Int,
) {
    Row(modifier.fillMaxWidth().staffCard(onClick).padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
        TintIcon(lineIcon(icon), tone.toTint(), size = 42.dp, iconSize = 20.dp)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(title, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (!subtitle.isNullOrBlank()) Text(subtitle, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = subtitleLines, overflow = TextOverflow.Ellipsis)
        }
        if (trailing != null) {
            Spacer(Modifier.width(8.dp))
            trailing()
        }
        if (onClick != null) {
            Spacer(Modifier.width(8.dp))
            ArrowButton(null)
        }
    }
}

@Composable
fun StaffLookMetric(value: String, label: String, icon: ImageVector, tone: Pastel, modifier: Modifier, inline: Boolean, onClick: (() -> Unit)?) {
    Column(modifier.staffCard(onClick).padding(horizontal = 14.dp, vertical = 14.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(lineIcon(icon), null, tint = tone.toTint().fg.copy(alpha = 0.8f), modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(6.dp))
            Text(label, style = staffText(11.5.sp, FontWeight.Medium, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.height(6.dp))
        com.zamzamint.ims.ui.components.FigureText(value) { v ->
            Text(
                v,
                style = staffText(if (v.length > 7 || !inline) 19.sp else 26.sp, FontWeight.Light).copy(letterSpacing = (-0.4).sp),
                maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
        }
    }
}

@Composable
fun StaffLookSummary(value: String, label: String, icon: ImageVector, modifier: Modifier, action: (@Composable () -> Unit)?, stats: List<BentoStat>) {
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(30.dp)).background(Staff.Lime).padding(18.dp)) {
            CardHeader(lineIcon(icon), label, null, onLime = true)
            Spacer(Modifier.height(10.dp))
            com.zamzamint.ims.ui.components.FigureText(value) { v -> BigNumber(v, if (v.length > 9) 30.sp else 40.sp, tailColor = Staff.Ink.copy(alpha = 0.4f)) }
            if (action != null) {
                Spacer(Modifier.height(12.dp))
                action()
            }
        }
        if (stats.isNotEmpty()) {
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                stats.forEach { s -> StaffLookMetric(s.value, s.label, s.icon, s.tone, Modifier.weight(1f), stats.size < 3, s.onClick) }
            }
        }
    }
}

// ---------------------------------------------------------------- pages built like a home (Investment center)

@Composable
fun StaffLookHeader(title: String, subtitle: String, onAvatar: () -> Unit, onSettings: () -> Unit, settingsLabel: String, profileLabel: String) {
    Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(10.dp).clip(CircleShape).background(Staff.Ink))
                Spacer(Modifier.width(4.dp))
                Box(Modifier.size(10.dp).clip(CircleShape).background(Staff.LimeStrong))
            }
            Spacer(Modifier.weight(1f))
            CircleButton(Icons.Outlined.Settings, settingsLabel, onSettings)
            Spacer(Modifier.width(8.dp))
            CircleButton(Icons.Outlined.Person, profileLabel, onAvatar)
        }
        Text(title, style = staffText(30.sp, FontWeight.Normal).copy(lineHeight = 34.sp, letterSpacing = (-0.5).sp), maxLines = 2, modifier = Modifier.padding(top = 14.dp))
        Text(subtitle, style = staffText(13.sp, FontWeight.Normal, Staff.Muted))
    }
}

/** No 3D illustration in the Staff look: a line icon in a lime circle. */
@Composable
fun StaffLookPuck(icon: ImageVector, size: Dp) = TintIcon(lineIcon(icon), Tint.Lime, size * 0.7f, size * 0.32f)
