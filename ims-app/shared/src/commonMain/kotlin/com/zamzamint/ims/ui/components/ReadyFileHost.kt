package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Description
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Popup
import androidx.compose.ui.window.PopupProperties
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.delay
import com.zamzamint.ims.Res as R

/**
 * "<file> is ready" with a Share / Open button (ReadyFile.kt; web on iPhone only). Same white pill
 * family as AppToast, lifted above the bottom bar; goes away by itself after a while.
 */
@Composable
fun ReadyFileHost() {
    val item = ReadyFile.current
    LaunchedEffect(item?.id) {
        if (item == null) return@LaunchedEffect
        delay(30_000)
        if (ReadyFile.current?.id == item.id) ReadyFile.dismiss()
    }
    val lift = with(LocalDensity.current) { 104.dp.roundToPx() }
    Popup(alignment = Alignment.BottomCenter, offset = IntOffset(0, -lift), properties = PopupProperties(focusable = false)) {
        AnimatedVisibility(
            item != null,
            // Same motion as the app's toast (Motion tokens): ease-out in, ease-in out.
            enter = fadeIn(com.zamzamint.ims.ui.theme.Motion.enter(com.zamzamint.ims.ui.theme.Motion.Menu)) + slideInVertically(com.zamzamint.ims.ui.theme.Motion.enter(com.zamzamint.ims.ui.theme.Motion.Tab)) { it / 2 },
            exit = fadeOut(com.zamzamint.ims.ui.theme.Motion.exit(com.zamzamint.ims.ui.theme.Motion.Quick)) + slideOutVertically(com.zamzamint.ims.ui.theme.Motion.exit(com.zamzamint.ims.ui.theme.Motion.Menu)) { it / 2 },
        ) {
            if (item != null) ReadyPill(item)
        }
    }
}

@Composable
private fun ReadyPill(item: ReadyFile.Item) {
    val shape = RoundedCornerShape(26.dp)
    Row(
        Modifier
            .navigationBarsPadding()
            .padding(horizontal = 16.dp)
            .widthIn(max = 440.dp)
            .shadow(18.dp, shape, ambientColor = Ims.Shadow.copy(alpha = 0.25f), spotColor = Ims.Shadow.copy(alpha = 0.25f))
            .clip(shape)
            .background(Color.White)
            .border(1.dp, Color(0xFFEDEFEA), shape)
            .padding(start = 8.dp, end = 8.dp, top = 8.dp, bottom = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(36.dp).clip(CircleShape).background(Color(0xFFE4EFFC)), contentAlignment = Alignment.Center) {
            Icon(Icons.Rounded.Description, contentDescription = null, tint = Color(0xFF2F6FB8), modifier = Modifier.size(20.dp))
        }
        Spacer(Modifier.size(10.dp))
        Text(
            stringResource(R.string.file_ready, item.fileName),
            color = Ims.Ink, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, lineHeight = 19.sp,
            maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false),
        )
        Spacer(Modifier.size(10.dp))
        // The tap itself shares / opens the file: Safari allows that only inside a tap.
        Box(
            Modifier
                .heightIn(min = 40.dp)
                .clip(RoundedCornerShape(50))
                .background(Brush.verticalGradient(listOf(Ims.LimeBright, Ims.Lime)))
                .clickable {
                    item.action()
                    ReadyFile.dismiss()
                }
                .padding(horizontal = 16.dp, vertical = 10.dp),
            contentAlignment = Alignment.Center,
        ) {
            Text(
                stringResource(if (item.kind == ReadyFile.Kind.Share) R.string.file_ready_share else R.string.file_ready_open),
                color = Ims.Ink, fontSize = 14.sp, fontWeight = FontWeight.Bold,
            )
        }
        Box(
            Modifier.padding(start = 4.dp).size(36.dp).clip(CircleShape).clickable { ReadyFile.dismiss() },
            contentAlignment = Alignment.Center,
        ) {
            Icon(Icons.Rounded.Close, contentDescription = stringResource(R.string.install_hint_close), tint = Ims.Ink.copy(alpha = 0.55f), modifier = Modifier.size(18.dp))
        }
    }
}
