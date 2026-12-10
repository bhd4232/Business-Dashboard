package com.zamzamint.ims.ui.components

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Call
import androidx.compose.material.icons.rounded.Chat
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.R

/**
 * One-tap Call and WhatsApp next to a phone number (CEO-026). Call opens the phone's dialler
 * with the number filled in (nothing is dialled without the user); WhatsApp opens a chat.
 * Bangladeshi numbers (01…) get the 880 country code for WhatsApp.
 */
@Composable
fun PhoneActions(phone: String?, modifier: Modifier = Modifier) {
    val number = phone?.filter { it.isDigit() || it == '+' }?.takeIf { it.length >= 6 } ?: return
    val context = LocalContext.current
    val open: (Intent) -> Unit = { intent -> runCatching { context.startActivity(intent) } }
    Row(modifier, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        GlassIconButton(Icons.Rounded.Call, stringResource(R.string.call), { open(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$number"))) }, 40.dp)
        GlassIconButton(Icons.Rounded.Chat, stringResource(R.string.whatsapp), {
            val digits = number.trimStart('+').let { if (it.startsWith("01")) "88$it" else it }
            open(Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/$digits")))
        }, 40.dp)
    }
}
