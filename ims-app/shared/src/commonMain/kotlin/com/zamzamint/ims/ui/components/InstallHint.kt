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
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.AddBox
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.IosShare
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Popup
import androidx.compose.ui.window.PopupProperties
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.delay
import com.zamzamint.ims.Res as R

/*
 * "Add to Home Screen" guide (WEB-IPHONE-PLAN.md, Phase 3): shown only when the app is open in
 * Safari on an iPhone / iPad and not yet added to the Home Screen (installHintWanted(); never on
 * Android). Two steps with Safari's own symbols (the Share square and "Add to Home Screen"), so the
 * person finds the same picture on their screen. Closed once, it stays closed on that phone.
 */

private const val PREFS = "web_app"
private const val KEY_CLOSED = "install_hint_closed"

@Composable
fun InstallHintHost() {
    if (!installHintWanted() || Prefs.get(PREFS, KEY_CLOSED) == "1") return
    var visible by remember { mutableStateOf(false) }
    LaunchedEffect(Unit) {
        delay(1200) // after the first page has settled
        visible = true
    }
    Popup(alignment = Alignment.BottomCenter, properties = PopupProperties(focusable = false)) {
        AnimatedVisibility(
            visible,
            // Same motion as the app's toast (Motion tokens): ease-out in, ease-in out.
            enter = fadeIn(com.zamzamint.ims.ui.theme.Motion.enter(com.zamzamint.ims.ui.theme.Motion.Menu)) + slideInVertically(com.zamzamint.ims.ui.theme.Motion.enter(com.zamzamint.ims.ui.theme.Motion.Tab)) { it / 2 },
            exit = fadeOut(com.zamzamint.ims.ui.theme.Motion.exit(com.zamzamint.ims.ui.theme.Motion.Quick)) + slideOutVertically(com.zamzamint.ims.ui.theme.Motion.exit(com.zamzamint.ims.ui.theme.Motion.Menu)) { it / 2 },
        ) {
            InstallHintCard(onClose = {
                visible = false
                Prefs.put(PREFS, KEY_CLOSED, "1")
            })
        }
    }
}

@Composable
private fun InstallHintCard(onClose: () -> Unit) {
    val shape = RoundedCornerShape(28.dp)
    Column(
        Modifier
            .navigationBarsPadding()
            .padding(horizontal = 16.dp, vertical = 16.dp)
            .widthIn(max = 440.dp)
            .fillMaxWidth()
            .shadow(22.dp, shape, ambientColor = Ims.Shadow.copy(alpha = 0.22f), spotColor = Ims.Shadow.copy(alpha = 0.22f))
            .clip(shape)
            .background(Color.White)
            .border(1.dp, Color(0xFFEDEFEA), shape)
            .padding(start = 20.dp, end = 12.dp, top = 14.dp, bottom = 18.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                stringResource(R.string.install_hint_title),
                color = Ims.Ink, fontSize = 17.sp, fontWeight = FontWeight.Bold,
                modifier = Modifier.weight(1f),
            )
            Box(
                Modifier.size(36.dp).clip(CircleShape).background(Color(0xFFF3F4F0)).clickable(onClick = onClose),
                contentAlignment = Alignment.Center,
            ) {
                Icon(Icons.Rounded.Close, contentDescription = stringResource(R.string.install_hint_close), tint = Ims.Ink, modifier = Modifier.size(18.dp))
            }
        }
        Spacer(Modifier.height(10.dp))
        Column(Modifier.padding(end = 8.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            HintStep(Icons.Rounded.IosShare, stringResource(R.string.install_hint_step_share))
            HintStep(Icons.Rounded.AddBox, stringResource(R.string.install_hint_step_add))
        }
        Spacer(Modifier.height(12.dp))
        Text(
            stringResource(R.string.install_hint_after),
            color = Ims.Ink.copy(alpha = 0.62f), fontSize = 13.sp, lineHeight = 18.sp,
            modifier = Modifier.padding(end = 8.dp),
        )
    }
}

@Composable
private fun HintStep(icon: ImageVector, text: String) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(38.dp).clip(CircleShape).background(Color(0xFFE4EFFC)), contentAlignment = Alignment.Center) {
            Icon(icon, contentDescription = null, tint = Color(0xFF2F6FB8), modifier = Modifier.size(21.dp))
        }
        Spacer(Modifier.size(12.dp))
        Text(text, color = Ims.Ink, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, lineHeight = 19.sp)
    }
}
