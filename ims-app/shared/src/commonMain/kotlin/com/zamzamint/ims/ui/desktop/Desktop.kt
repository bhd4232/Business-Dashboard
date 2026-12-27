package com.zamzamint.ims.ui.desktop

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.hoverable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsHoveredAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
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
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.wrapContentWidth
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.RectangleShape
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.input.pointer.PointerIcon
import androidx.compose.ui.input.pointer.pointerHoverIcon
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.platform.isWeb
import com.zamzamint.ims.logo_zamzam_one_white
import org.jetbrains.compose.resources.painterResource
import com.zamzamint.ims.Res as R

/*
 * ZamZam One on a desktop or laptop browser (owner 2026-12-27, docs/mobile-app/DESKTOP-WEB-PLAN.md).
 *
 * One address for everyone: the web app looks at the size of the browser window and picks the
 * layout. A phone (or a phone turned sideways) keeps the phone app exactly as it is; a wide
 * window gets the desktop layout — a side menu in place of the bottom bar, pages laid out in
 * columns. The Android app is always [WindowClass.Compact], so nothing changes on the phone app.
 */

/** How much room the app has: Compact = the phone app; Medium = tablet / narrow window; Expanded = desktop. */
enum class WindowClass { Compact, Medium, Expanded }

/** The window class of the whole app, set once at the top (ImsApp). */
val LocalWindowClass = staticCompositionLocalOf { WindowClass.Compact }

/** The width the page itself gets (window minus the side menu); 0 dp on the phone app. */
val LocalContentWidth = staticCompositionLocalOf { 0.dp }

/** Widest a page's content grows on a desktop; wider windows centre it. */
val DesktopMaxWidth = 1320.dp

/**
 * The window class for a window of [width] × [height]. Only the web app adapts. A phone held
 * sideways is wide but short, so it stays Compact (it has under 520 dp of height).
 */
fun windowClassFor(width: Dp, height: Dp): WindowClass = when {
    !isWeb -> WindowClass.Compact
    height < 520.dp -> WindowClass.Compact
    width >= 1100.dp -> WindowClass.Expanded
    width >= 760.dp -> WindowClass.Medium
    else -> WindowClass.Compact
}

/** True on a tablet or desktop window (the side menu is shown, no bottom bar). */
@Composable
fun isDesktop(): Boolean = LocalWindowClass.current != WindowClass.Compact

/** True only on a full desktop window. */
@Composable
fun isWideDesktop(): Boolean = LocalWindowClass.current == WindowClass.Expanded

/**
 * How many columns a grid of cards gets on this window: 1 on the phone app; on a desktop as
 * many cells of at least [minCell] as fit in the page, at most [max].
 */
@Composable
fun desktopColumns(minCell: Dp = 340.dp, max: Int = 3): Int {
    if (!isDesktop()) return 1
    val w = LocalContentWidth.current.coerceAtMost(DesktopMaxWidth) - 48.dp
    return (w / minCell).toInt().coerceIn(1, max)
}

/** Measures the window once and provides [LocalWindowClass] to [content]. */
@Composable
fun ProvideWindowClass(content: @Composable (WindowClass) -> Unit) {
    BoxWithConstraints(Modifier.fillMaxSize()) {
        val wc = windowClassFor(maxWidth, maxHeight)
        CompositionLocalProvider(LocalWindowClass provides wc) { content(wc) }
    }
}

/**
 * The page body on a desktop: centred, no wider than [maxWidth]; on the phone app it is
 * [content] as it is. Use it inside a page's own background so the background still fills the window.
 */
@Composable
fun DesktopBody(maxWidth: Dp = DesktopMaxWidth, modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    if (!isDesktop()) {
        Column(modifier.fillMaxSize(), content = content)
        return
    }
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
        Column(modifier.widthIn(max = maxWidth).fillMaxSize().padding(horizontal = 12.dp), content = content)
    }
}

/**
 * A comfortable reading width for a list of text rows (notifications, messages) on a desktop:
 * at most [max] wide, lined up with the page title. Nothing changes on the phone app. Put it after `fillMaxSize()`.
 */
@Composable
fun Modifier.desktopReading(max: Dp = 880.dp): Modifier =
    if (isDesktop()) this.wrapContentWidth(Alignment.Start).widthIn(max = max).fillMaxWidth() else this

/** A hand cursor over something clickable, on the desktop (no effect on a phone). */
fun Modifier.handCursor(): Modifier = pointerHoverIcon(PointerIcon.Hand)

// ---------------------------------------------------------------- the side menu

/** One button of the side menu: the same pages the bottom bar holds, plus a section's links. */
@Immutable
data class SideItem(
    val route: String,
    val label: String,
    val icon: ImageVector,
    val activeIcon: ImageVector = icon,
    val badge: Int = 0,
)

/** A titled group of side-menu buttons ("Menu", "Modules" …). A null title draws no heading. */
@Immutable
data class SideSection(val title: String?, val items: List<SideItem>)

/** The colours of the side menu, one per side of the app so it matches that side's look. */
@Immutable
data class SideLook(
    val background: Color,
    val border: Color,
    val text: Color,
    val muted: Color,
    val hover: Color,
    val activeBackground: Color,
    val activeText: Color,
    val activeIcon: Color,
    val badgeBackground: Color,
    val badgeText: Color,
    val logoBackground: Color,
    val font: FontFamily? = null,
)

/**
 * The desktop side menu. [expanded] = full menu with words (desktop); otherwise a narrow rail
 * with icons and small words (tablet). [current] is the route to show as active.
 */
@Composable
fun DesktopSideNav(
    sections: List<SideSection>,
    current: String?,
    onSelect: (String) -> Unit,
    look: SideLook,
    expanded: Boolean,
    modifier: Modifier = Modifier,
    footer: (@Composable ColumnScope.() -> Unit)? = null,
) {
    val width = if (expanded) 264.dp else 92.dp
    Column(
        modifier.width(width).fillMaxHeight()
            .shadow(18.dp, RectangleShape, ambientColor = Color.Black.copy(alpha = 0.04f), spotColor = Color.Black.copy(alpha = 0.06f))
            .background(look.background)
            .border(width = 0.5.dp, color = look.border, shape = RectangleShape),
    ) {
        // The ZamZam One logo (white artwork on the side's dark tile).
        Box(
            Modifier.padding(start = if (expanded) 20.dp else 14.dp, end = if (expanded) 20.dp else 14.dp, top = 22.dp, bottom = 18.dp)
                .fillMaxWidth().height(if (expanded) 52.dp else 48.dp)
                .clip(RoundedCornerShape(16.dp)).background(look.logoBackground),
            contentAlignment = Alignment.Center,
        ) {
            if (expanded) {
                Image(
                    painterResource(R.drawable.logo_zamzam_one_white), contentDescription = "ZamZam One",
                    contentScale = ContentScale.Fit,
                    modifier = Modifier.padding(horizontal = 18.dp, vertical = 10.dp).fillMaxSize(),
                )
            } else {
                // The narrow rail shows only the round "Z" mark: the left end of the logo artwork.
                Image(
                    painterResource(R.drawable.logo_zamzam_one_white), contentDescription = "ZamZam One",
                    contentScale = ContentScale.Crop, alignment = Alignment.CenterStart,
                    modifier = Modifier.size(30.dp),
                )
            }
        }
        Column(
            Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(horizontal = if (expanded) 14.dp else 10.dp),
            verticalArrangement = Arrangement.spacedBy(4.dp),
        ) {
            sections.forEachIndexed { i, section ->
                if (section.items.isEmpty()) return@forEachIndexed
                if (section.title != null && expanded) {
                    Text(
                        section.title.uppercase(), color = look.muted, fontFamily = look.font, fontSize = 11.sp, fontWeight = FontWeight.SemiBold,
                        letterSpacing = 0.8.sp, modifier = Modifier.padding(start = 12.dp, top = if (i == 0) 4.dp else 18.dp, bottom = 6.dp),
                    )
                } else if (i > 0) {
                    Spacer(Modifier.height(10.dp))
                    Box(Modifier.padding(horizontal = 12.dp).fillMaxWidth().height(1.dp).background(look.border))
                    Spacer(Modifier.height(10.dp))
                }
                section.items.forEach { item ->
                    SideButton(item, active = item.route == current, look = look, expanded = expanded) { onSelect(item.route) }
                }
            }
            Spacer(Modifier.height(16.dp))
        }
        if (footer != null) {
            Column(Modifier.fillMaxWidth().padding(if (expanded) 14.dp else 10.dp), content = footer)
        }
    }
}

@Composable
private fun SideButton(item: SideItem, active: Boolean, look: SideLook, expanded: Boolean, onClick: () -> Unit) {
    val interaction = remember { MutableInteractionSource() }
    val hovered by interaction.collectIsHoveredAsState()
    val bg by animateColorAsState(
        when {
            active -> look.activeBackground
            hovered -> look.hover
            else -> Color.Transparent
        },
        tween(160),
    )
    val fg = if (active) look.activeText else look.text
    val iconTint = if (active) look.activeIcon else look.text
    val base = Modifier.fillMaxWidth().clip(RoundedCornerShape(if (expanded) 14.dp else 16.dp)).background(bg)
        .hoverable(interaction).clickable(interactionSource = interaction, indication = null, onClick = onClick).handCursor()
    if (expanded) {
        Row(base.heightIn(min = 46.dp).padding(horizontal = 12.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(if (active) item.activeIcon else item.icon, contentDescription = null, tint = iconTint, modifier = Modifier.size(21.dp))
            Spacer(Modifier.width(12.dp))
            Text(
                item.label, color = fg, fontFamily = look.font, fontSize = 14.5.sp,
                fontWeight = if (active) FontWeight.SemiBold else FontWeight.Medium,
                maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
            )
            if (item.badge > 0) SideBadge(item.badge, look)
        }
    } else {
        Box(base.padding(vertical = 10.dp), contentAlignment = Alignment.Center) {
            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Icon(if (active) item.activeIcon else item.icon, contentDescription = item.label, tint = iconTint, modifier = Modifier.size(22.dp))
                Spacer(Modifier.height(4.dp))
                Text(item.label, color = fg, fontFamily = look.font, fontSize = 10.5.sp, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            if (item.badge > 0) Box(Modifier.align(Alignment.TopEnd).padding(end = 10.dp)) { SideBadge(item.badge, look) }
        }
    }
}

@Composable
private fun SideBadge(count: Int, look: SideLook) {
    Box(
        Modifier.heightIn(min = 20.dp).widthIn(min = 20.dp).clip(CircleShape).background(look.badgeBackground).padding(horizontal = 6.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(if (count > 99) "99+" else count.toString(), color = look.badgeText, fontFamily = look.font, fontSize = 11.sp, fontWeight = FontWeight.Bold)
    }
}

/**
 * The person at the foot of the side menu: initial (or photo), name and role. [onClick] opens Profile.
 */
@Composable
fun SideProfile(
    name: String,
    role: String,
    look: SideLook,
    expanded: Boolean,
    avatar: @Composable BoxScope.() -> Unit,
    onClick: () -> Unit,
) {
    val interaction = remember { MutableInteractionSource() }
    val hovered by interaction.collectIsHoveredAsState()
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(if (hovered) look.hover else Color.Transparent)
            .border(1.dp, look.border, RoundedCornerShape(16.dp))
            .hoverable(interaction).clickable(interactionSource = interaction, indication = null, onClick = onClick).handCursor()
            .padding(if (expanded) 10.dp else 8.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = if (expanded) Arrangement.Start else Arrangement.Center,
    ) {
        Box(Modifier.size(38.dp).clip(CircleShape), contentAlignment = Alignment.Center, content = avatar)
        if (expanded) {
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Text(name, color = look.text, fontFamily = look.font, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(role, color = look.muted, fontFamily = look.font, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}
