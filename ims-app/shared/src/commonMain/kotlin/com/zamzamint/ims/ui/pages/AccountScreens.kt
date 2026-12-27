package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.layout.ContentScale
import com.zamzamint.ims.ui.components.CeoLine
import com.zamzamint.ims.ui.components.GlassIconButton
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.Soft
import com.zamzamint.ims.ui.components.SoftBackground
import com.zamzamint.ims.ui.components.CeoIcons
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.material.icons.rounded.Face
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.produceState
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import com.zamzamint.ims.data.Money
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
import androidx.compose.foundation.layout.widthIn
import com.zamzamint.ims.ui.desktop.DesktopBody
import com.zamzamint.ims.ui.desktop.DesktopSplit
import com.zamzamint.ims.ui.desktop.isDesktop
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
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppLanguage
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
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.home.erpRoleLabel
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.launch
import com.zamzamint.ims.platform.IoDispatcher
import com.zamzamint.ims.platform.nowMillis

/*
 * C9 "More" and C10 Profile (docs/mobile-app/ARCHITECTURE.md). The details are
 * read-only, as on the web; the password rules are the ERP's own (checked on
 * the server, its reason shown as it is).
 */

/**
 * C9: the "More" tab of the Executive Command Center, in the style of the owner's "More Options"
 * image (owner 2026-12-14, references/ceo-more-options-reference.jpg — style only, our colours):
 * a big left-aligned title with two round line-icon buttons, a white profile card with a large
 * round photo and a soft lime info panel overlapping it, a 2-column bento grid with real figures,
 * then the grouped settings rows with their icons (Account · Preferences · Other; the owner did not
 * want the image's plain-text settings list). CEO side only: Staff has StaffMoreScreen and the
 * investor InvestorMoreScreen.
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
    /** Waiting approvals (the bar's Approvals badge). */
    pending: Int = 0,
    /** Unread notifications (the bar's bell badge). */
    unread: Int = 0,
    onApprovals: (() -> Unit)? = null,
    /** The person's own phone / e-mail / username for the info panel; rows show once it has loaded. */
    loadProfile: (suspend () -> ProfileInfo)? = null,
) {
    val user = session.user
    val profile by produceState<ProfileInfo?>(null, loadProfile) {
        value = loadProfile?.let { load -> runCatching { load() }.getOrNull() }
    }
    val viewName = stringResource(if (user.role == AppRole.Investor) R.string.view_portal else if (officeMode == OfficeMode.Owner) R.string.view_executive else R.string.view_staff)
    val companyCount = user.companies.size.coerceAtLeast(1)
    // The page draws its own header (the image's big left-aligned title and two round buttons);
    // PageFrame only has the centred title. Back button and SAMPLE DATA tag are kept as there.
    val profileCard: @Composable () -> Unit = {
                MoreProfileCard(session, profile, photo, viewName, onProfile)

    }
    val bentoGrid: @Composable () -> Unit = {
                // The 2-column bento grid: real figures only, each card opens its page.
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    MoreBentoCard(stringResource(R.string.nav_approvals), Money.digits(pending.toString()), stringResource(R.string.more_unit_waiting), onApprovals, Modifier.weight(1f))
                    MoreBentoCard(stringResource(R.string.nav_notifications), Money.digits(unread.toString()), stringResource(R.string.more_unit_new), onNotifications, Modifier.weight(1f))
                }
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    MoreBentoCard(stringResource(R.string.companies_title), Money.digits(companyCount.toString()), stringResource(R.string.more_unit_total), onCompanies, Modifier.weight(1f))
                    MoreBentoCard(stringResource(R.string.settings_app_version), Money.digits(com.zamzamint.ims.BuildConfig.VERSION_NAME), null, null, Modifier.weight(1f))
                }

    }
    val accountGroups: @Composable () -> Unit = {
                GroupLabel(stringResource(R.string.settings_group_account))
                GroupCard {
                    SettingsRow(CeoLine.UserCircle, Pastel.Lavender, stringResource(R.string.settings_manage_profile), onClick = onProfile)
                    GroupDivider()
                    SettingsRow(CeoLine.Security, Pastel.Mint, stringResource(R.string.settings_password_security), onClick = onProfile)
                    GroupDivider()
                    SettingsRow(CeoLine.NavNotifications, Pastel.Peach, stringResource(R.string.nav_notifications), onClick = onNotifications)
                }

                GroupLabel(stringResource(R.string.settings_group_preferences))
                GroupCard {
                    LanguageRow()
                    GroupDivider()
                    // "1 Company" / "2 Companies"; opens the company boards (CEO-016).
                    SettingsRow(
                        CeoLine.Building, Pastel.Sky, stringResource(if (companyCount == 1) R.string.company_one else R.string.companies_title),
                        value = Money.digits(companyCount.toString()), onClick = onCompanies,
                    )
                    GroupDivider()
                    SettingsRow(CeoLine.Dashboard2, Pastel.Lime, stringResource(R.string.view_label), value = viewName)
                }

    }
    val switchRow: @Composable () -> Unit = {
                if (onSwitchOfficeMode != null) {
                    // Quiet, unhighlighted corner switch (owner, 2026-12-08). Above "Other" (CEO-033): below
                    // Sign out it sat under the floating bar until the page was scrolled.
                    Row(Modifier.fillMaxWidth().padding(top = 4.dp), horizontalArrangement = Arrangement.End) {
                        Row(
                            Modifier
                                .clip(CircleShape)
                                .background(Color.White)
                                .border(1.dp, Ims.Outline, CircleShape)
                                .pressable(onSwitchOfficeMode)
                                .padding(horizontal = 14.dp, vertical = 9.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Icon(CeoLine.SwapHorizontal, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(18.dp))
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
    val otherGroup: @Composable () -> Unit = {
                GroupLabel(stringResource(R.string.settings_group_other))
                GroupCard {
                    SettingsRow(CeoLine.InfoCircle, Pastel.Neutral, stringResource(R.string.settings_app_version), value = Money.digits(com.zamzamint.ims.BuildConfig.VERSION_NAME))
                    GroupDivider()
                    SettingsRow(CeoLine.Logout2, Pastel.Rose, stringResource(R.string.sign_out), onClick = onSignOut, danger = true)
                }
    }
    if (isDesktop()) {
        // Desktop (DESKTOP-WEB-PLAN.md): the profile card and figures on the left, the settings groups on the right.
        SoftBackground {
            DesktopBody(modifier = Modifier.safeDrawingPadding()) {
                MoreHeader(
                    title = stringResource(R.string.more_title),
                    onBack = onBack,
                    unread = unread,
                    onNotifications = onNotifications,
                    onProfile = onProfile,
                )
                if (session.sample) Box(Modifier.padding(start = 22.dp, bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
                Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom())) {
                    DesktopSplit(sideWidth = 520.dp, gap = 24.dp, main = {
                        profileCard()
                        bentoGrid()
                    }, side = {
                        accountGroups()
                        switchRow()
                        otherGroup()
                    })
                }
            }
        }
        return
    }
    SoftBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            MoreHeader(
                title = stringResource(R.string.more_title),
                onBack = onBack,
                unread = unread,
                onNotifications = onNotifications,
                onProfile = onProfile,
            )
            if (session.sample) Box(Modifier.padding(start = 22.dp, bottom = 4.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                profileCard()
                bentoGrid()
                accountGroups()
                switchRow()
                otherGroup()
            }
        }
    }
}

/** The image's header: a big bold left-aligned title, two round white line-icon buttons on the right. */
@Composable
private fun MoreHeader(title: String, onBack: (() -> Unit)?, unread: Int, onNotifications: (() -> Unit)?, onProfile: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().padding(start = 20.dp, end = 16.dp, top = 14.dp, bottom = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (onBack != null) {
            GlassIconButton(CeoLine.ArrowBack, stringResource(R.string.back), onBack)
            Spacer(Modifier.width(10.dp))
        }
        Text(
            title, fontSize = 34.sp, lineHeight = 40.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, letterSpacing = (-0.6).sp,
            maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
        )
        if (onNotifications != null) {
            RoundLineButton(CeoLine.NavNotifications, stringResource(R.string.nav_notifications), onNotifications, dot = unread > 0)
            Spacer(Modifier.width(10.dp))
        }
        RoundLineButton(CeoLine.UserCircle, stringResource(R.string.profile), onProfile)
    }
}

/** Round white button with a thin line icon (the image's scan / share / pencil buttons). */
@Composable
private fun RoundLineButton(icon: ImageVector, description: String?, onClick: () -> Unit, size: androidx.compose.ui.unit.Dp = 52.dp, dot: Boolean = false) {
    Box(Modifier.size(size)) {
        Box(
            Modifier
                .fillMaxSize()
                .shadow(8.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.16f), spotColor = Soft.Shadow.copy(alpha = 0.14f))
                .clip(CircleShape)
                .background(Color.White)
                .border(1.dp, Soft.Rim, CircleShape)
                .pressable(onClick),
            contentAlignment = Alignment.Center,
        ) {
            Icon(icon, contentDescription = description, tint = Ims.Ink, modifier = Modifier.size(size * 0.44f))
        }
        // a small lime dot when there is something unread
        if (dot) Box(Modifier.align(Alignment.TopEnd).padding(top = 9.dp, end = 10.dp).size(10.dp).clip(CircleShape).background(Ims.Lime).border(1.5.dp, Color.White, CircleShape))
    }
}

/**
 * The image's profile card: name and a small caption top-left, a large round photo on a soft lime
 * disc, a round pencil button top-right, and a soft lime panel overlapping the bottom of the photo
 * with "label : value" rows and three small white chips. Real data only.
 */
@Composable
private fun MoreProfileCard(session: Session, profile: ProfileInfo?, photo: androidx.compose.ui.graphics.ImageBitmap?, viewName: String, onProfile: () -> Unit) {
    val user = session.user
    val disc = 164.dp
    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(12.dp)) {
        Box(Modifier.fillMaxWidth()) {
            // The large round photo, a little right of the middle (as in the image).
            Box(
                Modifier
                    .align(Alignment.TopCenter)
                    .offset(x = 30.dp, y = 6.dp)
                    .size(disc)
                    .clip(CircleShape)
                    .background(Brush.verticalGradient(listOf(Color(0xFFF3FCE0), Pastel.Lime.bg, Color(0xFFD3F28F)))),
                contentAlignment = Alignment.Center,
            ) {
                if (photo != null) {
                    androidx.compose.foundation.Image(photo, contentDescription = user.name, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize())
                } else {
                    // No picture yet: the initial, a little high so the panel does not cover it.
                    Text(
                        user.name.trim().firstOrNull()?.uppercaseChar()?.toString() ?: "",
                        fontSize = 72.sp, fontWeight = FontWeight.ExtraBold, color = Ims.Ink.copy(alpha = 0.85f),
                        modifier = Modifier.offset(y = (-14).dp),
                    )
                }
            }
            // Name and side caption, top-left.
            Column(Modifier.padding(start = 10.dp, top = 12.dp).width(112.dp)) {
                Text(user.name, fontSize = 19.sp, lineHeight = 24.sp, fontWeight = FontWeight.SemiBold, color = Ims.Ink, maxLines = 3, overflow = TextOverflow.Ellipsis)
                Spacer(Modifier.height(6.dp))
                Text(sideLabel(user.role, user.erpRole, user.isOwner), fontSize = 12.sp, lineHeight = 15.sp, fontWeight = FontWeight.SemiBold, color = Ims.LimeDeep, maxLines = 2, overflow = TextOverflow.Ellipsis)
            }
            Box(Modifier.align(Alignment.TopEnd).padding(top = 4.dp, end = 4.dp)) {
                RoundLineButton(CeoLine.PencilEdit, stringResource(R.string.more_edit_profile), onProfile, size = 50.dp)
            }
            // The soft lime info panel, overlapping the bottom of the photo.
            Column(
                Modifier
                    .fillMaxWidth()
                    .padding(top = disc - 26.dp)
                    .clip(RoundedCornerShape(22.dp))
                    .background(Brush.verticalGradient(listOf(Color(0xFFEEF9D6).copy(alpha = 0.93f), Color(0xFFEAF7CF))))
                    .border(1.dp, Color.White.copy(alpha = 0.8f), RoundedCornerShape(22.dp))
                    .padding(start = 16.dp, end = 12.dp, top = 18.dp, bottom = 12.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                profile?.phone?.takeIf { it.isNotBlank() }?.let { InfoLine(stringResource(R.string.field_phone), it) }
                profile?.email?.takeIf { it.isNotBlank() }?.let { InfoLine(stringResource(R.string.field_email), it) }
                profile?.username?.takeIf { it.isNotBlank() }?.let { InfoLine(stringResource(R.string.field_username), it) }
                if (user.companies.isNotEmpty()) InfoLine(stringResource(R.string.companies_title), user.companies.joinToString(", ") { it.name })
                Spacer(Modifier.height(2.dp))
                Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    InfoChip(stringResource(R.string.more_id), Money.digits(user.id.toString()), Modifier.weight(1f).fillMaxHeight())
                    InfoChip(stringResource(R.string.view_label), viewName, Modifier.weight(1f).fillMaxHeight())
                    InfoChip(
                        stringResource(R.string.language),
                        stringResource(if (AppLanguage.current() == "bn") R.string.language_bangla else R.string.language_english),
                        Modifier.weight(1f).fillMaxHeight(),
                    )
                }
            }
        }
    }
}

/** "Label :  value" row of the info panel. */
@Composable
private fun InfoLine(label: String, value: String) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.Top) {
        Text("$label :", fontSize = 13.sp, lineHeight = 20.sp, color = Ims.TextMuted, maxLines = 2, modifier = Modifier.width(112.dp).padding(top = 1.dp))
        Spacer(Modifier.width(8.dp))
        Text(value, fontSize = 16.sp, lineHeight = 21.sp, fontWeight = FontWeight.SemiBold, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
    }
}

/** A small white chip of the info panel: grey label, bold value. */
@Composable
private fun InfoChip(label: String, value: String, modifier: Modifier) {
    Column(
        modifier.clip(RoundedCornerShape(16.dp)).background(Color.White).padding(horizontal = 12.dp, vertical = 10.dp),
        verticalArrangement = Arrangement.spacedBy(2.dp),
    ) {
        Text(label, fontSize = 12.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Text(value, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = Ims.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

/**
 * One card of the 2-column bento grid: title top-left, a round "↗" button top-right when it opens a
 * page, and a big figure with a small unit word at the bottom.
 */
@Composable
private fun MoreBentoCard(title: String, figure: String, unit: String?, onClick: (() -> Unit)?, modifier: Modifier) {
    BentoCard(modifier.height(172.dp), onClick = onClick, padding = PaddingValues(start = 18.dp, end = 12.dp, top = 14.dp, bottom = 16.dp)) {
        Row(verticalAlignment = Alignment.Top) {
            // One line, set a little smaller when a long word ("Notifications") would not fit beside the button.
            androidx.compose.foundation.text.BasicText(
                title,
                style = MaterialTheme.typography.bodyLarge.copy(fontSize = 16.sp, lineHeight = 21.sp, fontWeight = FontWeight.Medium, color = Ims.Ink),
                maxLines = 1, overflow = TextOverflow.Ellipsis,
                autoSize = androidx.compose.foundation.text.TextAutoSize.StepBased(minFontSize = 12.sp, maxFontSize = 16.sp, stepSize = 0.5.sp),
                modifier = Modifier.weight(1f).padding(top = 11.dp, end = 6.dp),
            )
            // "↗" on a card that opens a page; the quiet ⓘ-style badge on one that only shows a figure.
            Box(
                Modifier.size(44.dp).clip(CircleShape).background(if (onClick != null) Color.White else Pastel.Neutral.bg).border(1.dp, Soft.Rim, CircleShape),
                contentAlignment = Alignment.Center,
            ) {
                Icon(
                    if (onClick != null) CeoLine.ArrowUpRight else CeoLine.InfoCircle, contentDescription = null,
                    tint = if (onClick != null) Ims.Ink else Ims.TextMuted, modifier = Modifier.size(20.dp),
                )
            }
        }
        Spacer(Modifier.weight(1f))
        // A long figure (the version) is set smaller so it never runs off the card.
        val big = figure.length <= 4
        Row(verticalAlignment = Alignment.Bottom) {
            Text(
                figure, fontSize = if (big) 44.sp else 28.sp, lineHeight = if (big) 46.sp else 32.sp, fontWeight = FontWeight.Bold,
                color = Ims.Ink, maxLines = 1, modifier = Modifier.alignByBaseline(),
            )
            if (unit != null) {
                Spacer(Modifier.width(4.dp))
                Text(unit, fontSize = 14.sp, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.alignByBaseline())
            }
        }
    }
}

/** Small grey heading above a group ("Account", "Preferences", "Other"). */
@Composable
private fun GroupLabel(text: String) {
    Text(text, fontSize = 17.sp, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.padding(start = 6.dp, top = 12.dp, bottom = 0.dp))
}

/** One soft white card holding a group of rows. */
@Composable
private fun GroupCard(content: @Composable () -> Unit) {
    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(vertical = 6.dp)) { content() }
}

@Composable
private fun GroupDivider() {
    Box(Modifier.fillMaxWidth().padding(start = 70.dp, end = 16.dp).height(1.dp).background(Ims.Outline.copy(alpha = 0.6f)))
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
        Modifier.fillMaxWidth().heightIn(min = 62.dp)
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(horizontal = 16.dp, vertical = 9.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        PastelBadge(icon, tone, 40.dp)
        Spacer(Modifier.width(14.dp))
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
            Icon(CeoLine.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(20.dp))
        }
    }
}

/**
 * Bangla / English for this app only, on every Android version (AppLanguage: per-app language on
 * Android 13+, a saved choice on Android 8–12), as a row with a small two-way switch on the right.
 */
@Composable
private fun LanguageRow() {
    val current = AppLanguage.current()
    Row(
        Modifier.fillMaxWidth().heightIn(min = 62.dp).padding(horizontal = 16.dp, vertical = 9.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        PastelBadge(CeoLine.Globe, Pastel.Lime, 40.dp)
        Spacer(Modifier.width(14.dp))
        Text(stringResource(R.string.language), style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold, color = Ims.Ink, maxLines = 1, modifier = Modifier.weight(1f))
        Row(Modifier.clip(CircleShape).background(Pastel.Neutral.bg).padding(3.dp)) {
            LanguageChip(stringResource(R.string.language_bangla), current == "bn") { AppLanguage.set("bn") }
            LanguageChip(stringResource(R.string.language_english), current != "bn") { AppLanguage.set("en") }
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
    PageFrame(stringResource(R.string.profile), session, onBack, info = stringResource(R.string.profile_change_note)) {
        Loadable(load, onSignedOut) { p ->
            var hasPhoto by remember(p) { mutableStateOf(p.hasPhoto) }
            var photoVersion by remember { mutableIntStateOf(0) }
            val picture by produceState<androidx.compose.ui.graphics.ImageBitmap?>(null, hasPhoto, photoVersion) {
                value = if (hasPhoto) runCatching { loadPhoto() }.getOrNull() else null
            }
            val leftCards: @Composable () -> Unit = {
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
                    DetailTile(CeoIcons.Phone, Pastel.Mint, stringResource(R.string.field_phone), p.phone ?: "—", Modifier.weight(1f).fillMaxHeight())
                    DetailTile(CeoIcons.Email, Pastel.Sky, stringResource(R.string.field_email), p.email?.replace("@", "@\u200B") ?: "—", Modifier.weight(1f).fillMaxHeight())
                }
                PhotoCard(session, hasPhoto, setPhoto = { setPhoto(it); hasPhoto = true; photoVersion++ }, removePhoto = { removePhoto(); hasPhoto = false })
            }
            val rightCards: @Composable () -> Unit = {
                UsernameCard(session, p.username, saveUsername)
                PasswordCard(session, p.role, changePassword, onPasswordChanged, onSignedOut)
            }
            if (isDesktop()) {
                // Desktop (DESKTOP-WEB-PLAN.md): the person, contact and photo on the left; username and password on the right.
                Column(Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom())) {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(20.dp), verticalAlignment = Alignment.Top) {
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) { leftCards() }
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) { rightCards() }
                    }
                }
                return@Loadable
            }
            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                leftCards()
                rightCards()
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
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var unreadable by remember { mutableStateOf(false) }
    fun send(uri: com.zamzamint.ims.platform.PlatformFile) {
        busy = true
        error = null
        unreadable = false
        scope.launch {
            val photo = kotlinx.coroutines.withContext(IoDispatcher) { readPhoto(uri, 512) }
            if (photo == null) unreadable = true else runCatching { setPhoto(photo) }.onFailure { error = it }
            busy = false
        }
    }

    val camera = com.zamzamint.ims.platform.rememberCamera { file -> if (file != null) send(file) }
    val gallery = com.zamzamint.ims.platform.rememberGalleryPicker("image/*") { files -> files.firstOrNull()?.let { send(it) } }

    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(18.dp)) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PastelBadge(CeoIcons.Face, Pastel.Mint, 40.dp)
                Spacer(Modifier.width(12.dp))
                Text(stringResource(R.string.photo_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
            }
            if (session.sample) {
                Text(stringResource(R.string.sample_no_change), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                return@Column
            }
            // Real pill buttons, not bare words (DESIGN.md §9 rule 4).
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                TintPillButton(
                    stringResource(R.string.photo_take),
                    onClick = camera,
                    tone = Pastel.Lime, strong = true, enabled = !busy,
                )
                TintPillButton(stringResource(R.string.photo_gallery), onClick = gallery, tone = Pastel.Neutral, enabled = !busy)
            }
            if (hasPhoto) {
                TintPillButton(
                    stringResource(R.string.photo_remove),
                    onClick = { busy = true; error = null; scope.launch { runCatching { removePhoto() }.onFailure { error = it }; busy = false } },
                    tone = Pastel.Rose, enabled = !busy,
                )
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
                PastelBadge(CeoIcons.Person, Pastel.Sky, 40.dp)
                Spacer(Modifier.width(12.dp))
                Text(stringResource(R.string.username_title), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.weight(1f))
                if (!session.sample) com.zamzamint.ims.ui.components.InfoTipButton(stringResource(R.string.username_note), stringResource(R.string.username_title), 34.dp)
            }
            if (session.sample) {
                Text(stringResource(R.string.sample_no_change), style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted)
                return@Column
            }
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
    var localError by remember { mutableStateOf<org.jetbrains.compose.resources.StringResource?>(null) }
    var done by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    BentoCard(Modifier.fillMaxWidth(), padding = PaddingValues(18.dp)) {
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                PastelBadge(CeoIcons.Lock, Pastel.Lavender, 40.dp)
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
