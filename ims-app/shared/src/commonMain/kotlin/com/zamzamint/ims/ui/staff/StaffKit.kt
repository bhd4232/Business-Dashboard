package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.NorthEast
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.clipPath
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.ExperimentalTextApi
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontVariation
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.ui.components.GlassTab
import com.zamzamint.ims.ui.components.pressable

/*
 * Staff portal look (owner 2026-12-08, docs/mobile-app/staff-design/STAFF-DESIGN-PLAN.md):
 * soft grey-green page, ONE pastel-lime highlight card per page, thin light numbers with
 * grey tail digits, line icons in pastel circles, floating pill navbar.
 * Staff-only: the CEO 3D home and the Investor side never use these pieces.
 */

object Staff {
    val Page = Color(0xFFF5F6F7)
    val PageSoft = Color(0xFFF4F6F1)
    val Lime = Color(0xFFDDF37E)
    val LimeStrong = Color(0xFFCDEB5C)
    val LimeLight = Color(0xFFE6F79A)
    val LimeSoft = Color(0xFFEEF8C9)
    val Ink = Color(0xFF151714)
    val Muted = Color(0xFF7C8279)
    val Faint = Color(0xFFA9AEA6)
    val Line = Color(0x0F151714)
    val Bar = Color(0xFFC9CEC5)
    val BarDark = Color(0xFFB9BEB4)
    val Shadow = Color(0xFF1E2814)
    val Red = Color(0xFFE5484D)
}

/** Pastel circle colours for line icons (sample 4). Pair = background, icon tint. */
enum class Tint(val bg: Color, val fg: Color) {
    Lime(Color(0xFFDDF37E), Color(0xFF151714)),
    Mint(Color(0xFFDDF3E8), Color(0xFF1F6B45)),
    Sky(Color(0xFFE3EEFB), Color(0xFF23558F)),
    Lavender(Color(0xFFECE6FA), Color(0xFF5B3FA0)),
    Peach(Color(0xFFFDE9DA), Color(0xFF9A4A16)),
    Amber(Color(0xFFFFF0C2), Color(0xFF8A6200)),
    Rose(Color(0xFFFFE1DF), Color(0xFFB4322C)),
    Plain(Color(0xFFF4F6F1), Color(0xFF151714)),
}

private fun jakarta(weight: FontWeight) = appFont("plus_jakarta_sans", weight, variable = true)

/** Plus Jakarta Sans with the Light weight the big numbers need (sample 1). */
val StaffFont: FontFamily by lazy {
    FontFamily(
        jakarta(FontWeight.Light),
        jakarta(FontWeight.Normal),
        jakarta(FontWeight.Medium),
        jakarta(FontWeight.SemiBold),
        jakarta(FontWeight.Bold),
    )
}

fun staffText(size: TextUnit, weight: FontWeight = FontWeight.Normal, color: Color = Staff.Ink) =
    TextStyle(fontFamily = StaffFont, fontSize = size, fontWeight = weight, color = color, letterSpacing = 0.sp)

private val CardShape = RoundedCornerShape(28.dp)

/** Page with a soft lime wash in the top-left and a white glow top-right. */
@Composable
fun StaffBackground(content: @Composable BoxScope.() -> Unit) {
    // Plain white on every page (owner 2026-12-10): no lime wash on the Staff side either.
    Box(
        Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Color(0xFFFAFAFB), Color(0xFFF3F4F5)))),
        content = content,
    )
}

/** Round white button (back, bell, customers …). */
@Composable
fun CircleButton(icon: ImageVector, description: String?, onClick: () -> Unit, size: Dp = 46.dp, dot: Boolean = false) {
    Box(
        Modifier
            .size(size)
            .shadow(8.dp, CircleShape, ambientColor = Staff.Shadow.copy(alpha = 0.18f), spotColor = Staff.Shadow.copy(alpha = 0.18f))
            .clip(CircleShape)
            .background(Color.White)
            .pressable(onClick),
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon, description, tint = Staff.Ink, modifier = Modifier.size(21.dp))
        if (dot) {
            Box(
                Modifier.align(Alignment.TopEnd).padding(top = 11.dp, end = 12.dp).size(8.dp)
                    .clip(CircleShape).background(Staff.Red).border(1.5.dp, Color.White, CircleShape),
            )
        }
    }
}

/** Line icon inside a pastel circle. */
@Composable
fun TintIcon(icon: ImageVector, tint: Tint, size: Dp = 44.dp, iconSize: Dp = 21.dp) {
    Box(Modifier.size(size).clip(CircleShape).background(tint.bg), contentAlignment = Alignment.Center) {
        Icon(icon, null, tint = tint.fg, modifier = Modifier.size(iconSize))
    }
}

/** Small "↗" round button used on cards and rows. */
@Composable
fun ArrowButton(onClick: (() -> Unit)?, onLime: Boolean = false) {
    Box(
        Modifier
            .size(34.dp)
            .clip(CircleShape)
            .background(if (onLime) Color.White.copy(alpha = 0.6f) else Color.White)
            .border(1.dp, if (onLime) Color.Transparent else Staff.Line, CircleShape)
            .then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier),
        contentAlignment = Alignment.Center,
    ) {
        Icon(Icons.Outlined.NorthEast, null, tint = Staff.Ink, modifier = Modifier.size(16.dp))
    }
}

/** Small rounded label. */
@Composable
fun StaffPill(text: String, tint: Tint = Tint.Plain, height: Dp = 26.dp, white: Boolean = false) {
    Box(
        Modifier.height(height).clip(CircleShape).background(if (white) Color.White else tint.bg).padding(horizontal = 11.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(text, style = staffText(11.5.sp, FontWeight.SemiBold, if (white) Staff.Ink else tint.fg), maxLines = 1)
    }
}

/** Filter chip: white, or black when chosen; optional count bubble. */
@Composable
fun StaffChip(text: String, selected: Boolean, count: Int? = null, onClick: () -> Unit) {
    Row(
        Modifier
            .height(44.dp)
            .shadow(if (selected) 0.dp else 6.dp, CircleShape, ambientColor = Staff.Shadow.copy(alpha = 0.12f), spotColor = Staff.Shadow.copy(alpha = 0.12f))
            .clip(CircleShape)
            .background(if (selected) Staff.Ink else Color.White)
            .clickable(onClick = onClick)
            .padding(horizontal = 16.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(7.dp),
    ) {
        Text(text, style = staffText(14.sp, FontWeight.Medium, if (selected) Color.White else Staff.Ink), maxLines = 1)
        if (count != null) {
            Box(
                Modifier.clip(CircleShape).background(if (selected) Color.White.copy(alpha = 0.18f) else Staff.Ink.copy(alpha = 0.07f))
                    .padding(horizontal = 7.dp, vertical = 2.dp),
            ) { Text(com.zamzamint.ims.data.Money.digits(count.toString()), style = staffText(11.sp, FontWeight.Bold, if (selected) Color.White else Staff.Ink)) }
        }
    }
}

/** Two-tone page title: first words ink, last word grey (sample 1). */
@Composable
fun TwoToneTitle(first: String, second: String, size: TextUnit = 31.sp) {
    Text(
        buildAnnotatedString {
            append(first)
            append(" ")
            withStyle(SpanStyle(color = Staff.Faint)) { append(second) }
        },
        style = staffText(size, FontWeight.Normal).copy(lineHeight = size * 1.1f, letterSpacing = (-0.5).sp),
    )
}

/**
 * A money or count in thin type, the digits after the last separator grey:
 * "৳1,24,560" → "৳1,24," ink + "560" grey.
 */
@Composable
fun BigNumber(text: String, size: TextUnit = 40.sp, tailColor: Color = Staff.Faint, modifier: Modifier = Modifier) {
    val cut = text.lastIndexOf(',')
    Text(
        buildAnnotatedString {
            if (cut in 1 until text.length - 1) {
                append(text.substring(0, cut + 1))
                withStyle(SpanStyle(color = tailColor)) { append(text.substring(cut + 1)) }
            } else append(text)
        },
        style = staffText(size, FontWeight.Light).copy(letterSpacing = (-1).sp),
        maxLines = 1,
        modifier = modifier,
    )
}

/** White frosted card. */
@Composable
fun StaffCard(modifier: Modifier = Modifier, onClick: (() -> Unit)? = null, content: @Composable ColumnScope.() -> Unit) {
    Column(
        modifier
            .fillMaxWidth()
            .shadow(14.dp, CardShape, ambientColor = Staff.Shadow.copy(alpha = 0.14f), spotColor = Staff.Shadow.copy(alpha = 0.14f))
            .clip(CardShape)
            .background(Color.White.copy(alpha = 0.88f))
            .border(1.dp, Color.White, CardShape)
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(16.dp),
        content = content,
    )
}

/** Card header: icon circle, title + small note, optional "↗". */
@Composable
fun CardHeader(icon: ImageVector, title: String, note: String? = null, onOpen: (() -> Unit)? = null, onLime: Boolean = false, extra: @Composable RowScope.() -> Unit = {}) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(
            Modifier.size(38.dp).clip(CircleShape)
                .background(if (onLime) Color.White.copy(alpha = 0.6f) else Staff.PageSoft)
                .border(1.dp, if (onLime) Color.Transparent else Staff.Line, CircleShape),
            contentAlignment = Alignment.Center,
        ) { Icon(icon, null, tint = Staff.Ink, modifier = Modifier.size(18.dp)) }
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            Text(title, style = staffText(15.sp, FontWeight.SemiBold), maxLines = 1, overflow = TextOverflow.Ellipsis)
            if (note != null) {
                Text(note, style = staffText(11.5.sp, FontWeight.Medium, if (onLime) Staff.Ink.copy(alpha = 0.55f) else Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        extra()
        if (onOpen != null) {
            Spacer(Modifier.width(6.dp))
            ArrowButton(onOpen, onLime)
        }
    }
}

/** One small tile inside the lime hero card. */
data class HeroTile(val label: String, val value: String, val icon: ImageVector)

/** The single pastel-lime highlight card of a page (sample 1, left phone). */
@Composable
fun LimeHeroCard(
    icon: ImageVector,
    title: String,
    note: String?,
    amount: String,
    tiles: List<HeroTile>,
    onOpen: (() -> Unit)? = null,
) {
    Column(
        Modifier
            .fillMaxWidth()
            .shadow(18.dp, RoundedCornerShape(30.dp), ambientColor = Color(0xFF5A7800).copy(alpha = 0.35f), spotColor = Color(0xFF5A7800).copy(alpha = 0.35f))
            .clip(RoundedCornerShape(30.dp))
            .background(Brush.linearGradient(listOf(Staff.LimeLight, Staff.Lime, Color(0xFFD2EE66))))
            .border(1.dp, Color.White.copy(alpha = 0.6f), RoundedCornerShape(30.dp))
            .padding(16.dp),
    ) {
        CardHeader(icon, title, note, onOpen, onLime = true)
        Spacer(Modifier.height(12.dp))
        BigNumber(amount, 40.sp, tailColor = Staff.Ink.copy(alpha = 0.38f))
        if (tiles.isNotEmpty()) {
            Spacer(Modifier.height(14.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                tiles.forEach { t ->
                    Column(
                        Modifier
                            .weight(1f)
                            .clip(RoundedCornerShape(22.dp))
                            .background(Color.White.copy(alpha = 0.42f))
                            .border(1.dp, Color.White.copy(alpha = 0.65f), RoundedCornerShape(22.dp))
                            .padding(12.dp),
                    ) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Box(Modifier.size(26.dp).border(1.dp, Staff.Ink.copy(alpha = 0.15f), CircleShape), contentAlignment = Alignment.Center) {
                                Icon(t.icon, null, tint = Staff.Ink, modifier = Modifier.size(14.dp))
                            }
                            Spacer(Modifier.width(6.dp))
                            Text(t.label, style = staffText(11.sp, FontWeight.SemiBold, Staff.Ink.copy(alpha = 0.65f)), maxLines = 1, overflow = TextOverflow.Ellipsis)
                        }
                        Spacer(Modifier.height(8.dp))
                        Text(t.value, style = staffText(21.sp, FontWeight.Normal).copy(letterSpacing = (-0.4).sp), maxLines = 1)
                    }
                }
            }
        }
    }
}

/** One column of the bar chart. */
data class BarItem(val label: String, val value: Float, val tip: String? = null)

/**
 * Rounded grey columns (sample 1, middle phone). The tallest column is drawn striped with
 * its value in a lime pill above it; [limeIndex] (optional) is filled lime.
 */
@Composable
fun StaffBarChart(items: List<BarItem>, height: Dp = 130.dp, limeIndex: Int? = null, highlightIndex: Int? = null) {
    if (items.isEmpty()) return
    val max = items.maxOf { it.value }.takeIf { it > 0f } ?: 1f
    val hi = highlightIndex ?: items.indices.maxByOrNull { if (it == limeIndex) -1f else items[it].value }
    Row(Modifier.fillMaxWidth().height(height + 22.dp), horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.Bottom) {
        items.forEachIndexed { i, item ->
            Column(Modifier.weight(1f).fillMaxHeight(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Bottom) {
                val fraction = (item.value / max).coerceIn(0.12f, 1f)
                val barH = (height - 26.dp) * fraction
                if (i == hi && item.tip != null) {
                    Box(Modifier.clip(CircleShape).background(Staff.Lime).padding(horizontal = 8.dp, vertical = 3.dp)) {
                        Text(item.tip, style = staffText(10.5.sp, FontWeight.Bold), maxLines = 1)
                    }
                    Spacer(Modifier.height(6.dp))
                }
                Canvas(Modifier.widthIn(max = 64.dp).fillMaxWidth().height(barH)) {
                    val r = CornerRadius(minOf(size.width / 2f, 14.dp.toPx()))
                    when (i) {
                        limeIndex -> drawRoundRect(Staff.LimeStrong, cornerRadius = r)
                        hi -> {
                            drawRoundRect(Color(0xFFE9ECE5), cornerRadius = r)
                            val clip = Path().apply { addRoundRect(androidx.compose.ui.geometry.RoundRect(0f, 0f, size.width, size.height, r)) }
                            clipPath(clip) {
                                val step = 7.dp.toPx()
                                var x = -size.height
                                while (x < size.width) {
                                    drawLine(Staff.BarDark, Offset(x, size.height), Offset(x + size.height, 0f), strokeWidth = 3.dp.toPx())
                                    x += step
                                }
                            }
                            drawRoundRect(Staff.BarDark, cornerRadius = r, style = Stroke(1.5.dp.toPx()))
                        }
                        else -> drawRoundRect(Staff.Bar, cornerRadius = r)
                    }
                    drawCircle(Color.White.copy(alpha = 0.75f), radius = 3.dp.toPx(), center = Offset(size.width / 2f, 10.dp.toPx()))
                }
                Spacer(Modifier.height(6.dp))
                Text(item.label, style = staffText(10.5.sp, FontWeight.Medium, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

/** Module tile of the home grid (sample 2 tiles, sample 4 icons). */
@Composable
fun ModuleTile(title: String, icon: ImageVector, tint: Tint, badge: Int?, featured: Boolean, onClick: () -> Unit, modifier: Modifier = Modifier, badgeRed: Boolean = false) {
    Box(modifier) {
        Column(
            Modifier
                .fillMaxWidth()
                .heightIn(min = 104.dp)
                .shadow(10.dp, RoundedCornerShape(22.dp), ambientColor = Staff.Shadow.copy(alpha = 0.12f), spotColor = Staff.Shadow.copy(alpha = 0.12f))
                .clip(RoundedCornerShape(22.dp))
                .background(if (featured) Staff.LimeSoft else Color.White.copy(alpha = 0.9f))
                .border(1.dp, Color.White, RoundedCornerShape(22.dp))
                .pressable(onClick)
                .padding(horizontal = 6.dp, vertical = 14.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(9.dp),
        ) {
            TintIcon(icon, tint)
            Text(title, style = staffText(12.5.sp, FontWeight.SemiBold).copy(lineHeight = 15.sp), maxLines = 2, overflow = TextOverflow.Ellipsis, textAlign = androidx.compose.ui.text.style.TextAlign.Center)
        }
        if (badge != null && badge > 0) {
            Box(
                Modifier.align(Alignment.TopEnd).padding(8.dp).heightIn(min = 20.dp).widthIn(min = 20.dp)
                    .clip(CircleShape).background(if (badgeRed) Staff.Red else Staff.Ink).padding(horizontal = 5.dp),
                contentAlignment = Alignment.Center,
            ) { Text(if (badge > 99) "99+" else badge.toString(), style = staffText(10.5.sp, FontWeight.Bold, Color.White)) }
        }
    }
}

/** List row (sample 2 "Today's tasks"): icon circle, title + note, trailing, "↗". */
@Composable
fun StaffRow(
    icon: ImageVector,
    tint: Tint,
    title: String,
    note: String? = null,
    onClick: (() -> Unit)?,
    showArrow: Boolean = true,
    titleMaxLines: Int = 1,
    trailing: @Composable RowScope.() -> Unit = {},
) {
    Row(
        Modifier
            .fillMaxWidth()
            .shadow(10.dp, RoundedCornerShape(24.dp), ambientColor = Staff.Shadow.copy(alpha = 0.10f), spotColor = Staff.Shadow.copy(alpha = 0.10f))
            .clip(RoundedCornerShape(24.dp))
            .background(Color.White.copy(alpha = 0.9f))
            .border(1.dp, Color.White, RoundedCornerShape(24.dp))
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        TintIcon(icon, tint, size = 42.dp, iconSize = 20.dp)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(title, style = staffText(14.sp, FontWeight.SemiBold), maxLines = titleMaxLines, overflow = TextOverflow.Ellipsis)
            if (note != null) {
                Text(note, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        trailing()
        if (showArrow && onClick != null) {
            Spacer(Modifier.width(8.dp))
            ArrowButton(null)
        }
    }
}

/** One cell of the 3-column KPI strip. */
data class Kpi(val label: String, val value: String, val icon: ImageVector, val tint: Tint)

@Composable
fun KpiStrip(items: List<Kpi>) {
    Row(
        Modifier
            .fillMaxWidth()
            .shadow(12.dp, RoundedCornerShape(26.dp), ambientColor = Staff.Shadow.copy(alpha = 0.10f), spotColor = Staff.Shadow.copy(alpha = 0.10f))
            .clip(RoundedCornerShape(26.dp))
            .background(Color.White.copy(alpha = 0.9f))
            .border(1.dp, Color.White, RoundedCornerShape(26.dp))
            .padding(vertical = 14.dp, horizontal = 4.dp),
    ) {
        items.forEachIndexed { i, k ->
            if (i > 0) Box(Modifier.width(1.dp).height(70.dp).background(Staff.Line).align(Alignment.CenterVertically))
            Column(Modifier.weight(1f), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(6.dp)) {
                TintIcon(k.icon, k.tint, size = 34.dp, iconSize = 17.dp)
                Text(k.label, style = staffText(11.sp, FontWeight.Medium, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.padding(horizontal = 4.dp))
                Text(k.value, style = staffText(16.sp, FontWeight.SemiBold), maxLines = 1)
            }
        }
    }
}

/** Section heading with an optional small note on the right. */
@Composable
fun SectionHead(title: String, note: String? = null, onNote: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth().padding(start = 4.dp, end = 4.dp, top = 8.dp), verticalAlignment = Alignment.Bottom) {
        Text(title, style = staffText(17.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
        if (note != null) {
            Text(
                note,
                style = staffText(12.sp, FontWeight.Medium, Staff.Muted),
                modifier = if (onNote != null) Modifier.clickable(onClick = onNote) else Modifier,
            )
        }
    }
}

/** Round search field. */
@Composable
fun StaffSearch(value: String, onChange: (String) -> Unit, hint: String, trailing: @Composable () -> Unit = {}) {
    Row(
        Modifier
            .fillMaxWidth()
            .height(50.dp)
            .clip(CircleShape)
            .background(Color.White.copy(alpha = 0.8f))
            .border(1.dp, Color.White, CircleShape)
            .padding(start = 18.dp, end = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(Icons.Outlined.Search, null, tint = Staff.Muted, modifier = Modifier.size(18.dp))
        Spacer(Modifier.width(10.dp))
        Box(Modifier.weight(1f)) {
            if (value.isEmpty()) Text(hint, style = staffText(14.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
            BasicTextField(
                value = value,
                onValueChange = onChange,
                singleLine = true,
                textStyle = staffText(14.sp, FontWeight.Medium),
                cursorBrush = SolidColor(Staff.Ink),
                modifier = Modifier.fillMaxWidth(),
            )
        }
        trailing()
    }
}

/** Black "+" floating button. */
@Composable
fun InkFab(icon: ImageVector, description: String, onClick: () -> Unit, modifier: Modifier = Modifier) {
    Box(
        modifier
            .size(54.dp)
            .shadow(14.dp, CircleShape, ambientColor = Color.Black.copy(alpha = 0.5f), spotColor = Color.Black.copy(alpha = 0.5f))
            .clip(CircleShape)
            .background(Staff.Ink)
            .pressable(onClick),
        contentAlignment = Alignment.Center,
    ) { Icon(icon, description, tint = Color.White, modifier = Modifier.size(24.dp)) }
}

/** Amber "SAMPLE" mark for sample mode. */
@Composable
fun StaffSampleMark(text: String) {
    Box(Modifier.clip(CircleShape).background(Tint.Amber.bg).padding(horizontal = 9.dp, vertical = 3.dp)) {
        Text(text.uppercase(), style = staffText(9.5.sp, FontWeight.Bold, Tint.Amber.fg).copy(letterSpacing = 0.8.sp))
    }
}

/**
 * Floating pill navbar (sample 2): a frosted capsule; the open tab is a black pill with a
 * white circle icon and its name, the others are white circles. Count shown in a lime dot.
 */
@Composable
fun StaffPillNav(tabs: List<GlassTab>, current: String?, onSelect: (String) -> Unit, modifier: Modifier = Modifier) {
    Box(modifier.fillMaxWidth().navigationBarsPadding().padding(bottom = 10.dp), contentAlignment = Alignment.Center) {
        Row(
            Modifier
                .shadow(22.dp, CircleShape, ambientColor = Staff.Shadow.copy(alpha = 0.35f), spotColor = Staff.Shadow.copy(alpha = 0.35f))
                .clip(CircleShape)
                .background(Brush.verticalGradient(listOf(Color.White.copy(alpha = 0.96f), Color(0xFFF1F4EC))))
                .border(1.dp, Color.White, CircleShape)
                .padding(6.dp),
            horizontalArrangement = Arrangement.spacedBy(6.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            tabs.forEach { tab -> StaffPillTab(tab, tab.route == current, onSelect) }
        }
    }
}

/**
 * One tab of [StaffPillNav]. The open tab is the black pill with the white icon circle and its name;
 * the others are white circles. Switching tabs morphs one into the other — the old pill folds its
 * name away while the new one unfolds — so the black pill seems to glide (Motion tokens, 2026-12-30).
 */
@Composable
private fun StaffPillTab(tab: GlassTab, active: Boolean, onSelect: (String) -> Unit) {
    val on by androidx.compose.animation.core.animateFloatAsState(if (active) 1f else 0f, com.zamzamint.ims.ui.theme.Motion.move(com.zamzamint.ims.ui.theme.Motion.Tab), label = "staffTab")
    val ink = Brush.verticalGradient(listOf(Color(0xFF2A2D28), Color(0xFF121411)))
    Row(
        Modifier
            .height(54.dp)
            .shadow(((1f - on) * 4f).dp, CircleShape, ambientColor = Staff.Shadow.copy(alpha = 0.15f), spotColor = Staff.Shadow.copy(alpha = 0.15f))
            .clip(CircleShape)
            .background(Color.White)
            .drawBehind { drawRect(ink, alpha = on) }
            .then(if (active) Modifier else Modifier.pressable { onSelect(tab.route) })
            .padding(horizontal = 5.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(44.dp).clip(CircleShape).background(Color.White), contentAlignment = Alignment.Center) {
            Icon(tab.icon, if (active) null else tab.label, tint = Staff.Ink, modifier = Modifier.size(if (active) 21.dp else 22.dp))
            if (tab.badge > 0 && !active) {
                Box(
                    Modifier.align(Alignment.TopEnd).offset(x = 1.dp, y = (-1).dp).size(18.dp)
                        .clip(CircleShape).background(Staff.LimeStrong).border(2.dp, Color.White, CircleShape),
                    contentAlignment = Alignment.Center,
                ) { Text(com.zamzamint.ims.data.Money.digits(if (tab.badge > 9) "9+" else tab.badge.toString()), style = staffText(9.sp, FontWeight.Bold).copy(lineHeight = 9.sp)) }
            }
        }
        androidx.compose.animation.AnimatedVisibility(
            active,
            enter = androidx.compose.animation.expandHorizontally(com.zamzamint.ims.ui.theme.Motion.move(com.zamzamint.ims.ui.theme.Motion.Tab), expandFrom = Alignment.Start) +
                androidx.compose.animation.fadeIn(com.zamzamint.ims.ui.theme.Motion.enter(com.zamzamint.ims.ui.theme.Motion.Tab, delay = 60)),
            exit = androidx.compose.animation.shrinkHorizontally(com.zamzamint.ims.ui.theme.Motion.move(com.zamzamint.ims.ui.theme.Motion.Tab), shrinkTowards = Alignment.Start) +
                androidx.compose.animation.fadeOut(com.zamzamint.ims.ui.theme.Motion.exit(com.zamzamint.ims.ui.theme.Motion.Quick)),
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Spacer(Modifier.width(10.dp))
                Text(tab.label, style = staffText(14.sp, FontWeight.SemiBold, Color.White), maxLines = 1)
                Spacer(Modifier.width(15.dp))
            }
        }
    }
}

/** Tappable action pill on a card (Approve, Reject, Sync, Adjust …). [strong] = black pill. */
@Composable
fun StaffActionPill(text: String, tint: Tint = Tint.Lime, strong: Boolean = false, enabled: Boolean = true, onClick: () -> Unit) {
    // In a dialog's button row it is the app's big dialog pill (ImsDialog.kt), like every other window.
    if (com.zamzamint.ims.ui.components.inDialogButtonRow()) {
        return com.zamzamint.ims.ui.components.DialogButtonPill(text, onClick, enabled, danger = tint == Tint.Rose)
    }
    Box(
        Modifier
            .height(36.dp)
            .clip(CircleShape)
            .background(
                when {
                    !enabled -> Staff.PageSoft
                    strong -> Staff.Ink
                    else -> tint.bg
                },
            )
            .then(if (enabled) Modifier.clickable(onClick = onClick) else Modifier)
            .padding(horizontal = 16.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(
            text,
            style = staffText(13.sp, FontWeight.SemiBold, if (!enabled) Staff.Faint else if (strong) Color.White else tint.fg),
            maxLines = 1,
        )
    }
}

/**
 * Half-width summary box for a list page: the lime one is the page's single highlight,
 * the other is white. Optional pill and tap.
 */
@Composable
fun StatBento(
    label: String,
    value: String,
    icon: ImageVector,
    lime: Boolean,
    modifier: Modifier = Modifier,
    pill: String? = null,
    pillTint: Tint = Tint.Mint,
    valueSize: TextUnit = 30.sp,
    onClick: (() -> Unit)? = null,
) {
    Column(
        modifier
            .clip(RoundedCornerShape(24.dp))
            .background(if (lime) Staff.Lime else Color.White.copy(alpha = 0.9f))
            .border(1.dp, Color.White.copy(alpha = if (lime) 0.6f else 1f), RoundedCornerShape(24.dp))
            .then(if (onClick != null) Modifier.pressable(onClick) else Modifier)
            .padding(14.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, null, tint = if (lime) Staff.Ink.copy(alpha = 0.65f) else Staff.Muted, modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(6.dp))
            Text(label, style = staffText(12.sp, FontWeight.Medium, if (lime) Staff.Ink.copy(alpha = 0.65f) else Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.height(6.dp))
        Text(value, style = staffText(valueSize, FontWeight.Light).copy(letterSpacing = (-0.6).sp), maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (pill != null) {
            Spacer(Modifier.height(8.dp))
            StaffPill(pill, if (lime) Tint.Plain else pillTint, white = lime)
        }
    }
}

/** Singular-aware item count label for order and purchase rows. */
@Composable
fun staffItemsLabel(count: Int): String =
    if (count == 1) stringResource(R.string.order_item_single)
    else stringResource(R.string.order_items_count, count)
