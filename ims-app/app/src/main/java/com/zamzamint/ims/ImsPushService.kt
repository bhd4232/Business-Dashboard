package com.zamzamint.ims

import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import com.zamzamint.ims.android.R
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.platform.AndroidPlatform
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch

/**
 * Pushes from the ERP (Firebase, same project as the ERP app). The ERP sends a notification message, so while the
 * app is closed Android shows it by itself in the "ims-news" channel; this service shows it when the app is open,
 * and hands a renewed Firebase token to the ERP.
 */
class ImsPushService : FirebaseMessagingService() {
    override fun onCreate() {
        super.onCreate()
        AndroidPlatform.init(applicationContext)
    }

    override fun onNewToken(token: String) {
        CoroutineScope(Dispatchers.IO).launch { Repository().registerPush() }
    }

    override fun onMessageReceived(message: RemoteMessage) {
        val n = message.notification ?: return
        createChannel(this)
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(android.Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return
        val id = (System.currentTimeMillis() % Int.MAX_VALUE).toInt()
        // A tap opens the page the ERP named (e.g. "proposals"); MainActivity reads it from the "route" extra.
        val launch = Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP)
        message.data["route"]?.let { launch.putExtra(PushRoute.EXTRA, it) }
        val open = PendingIntent.getActivity(this, id, launch, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        val built = NotificationCompat.Builder(this, CHANNEL)
            .setSmallIcon(R.drawable.ic_launcher_monochrome)
            .setContentTitle(n.title)
            .setContentText(n.body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(n.body))
            .setAutoCancel(true)
            .setContentIntent(open)
            .build()
        getSystemService(NotificationManager::class.java).notify(id, built)
    }

    companion object {
        const val CHANNEL = "ims-news"

        fun createChannel(context: Context) {
            if (Build.VERSION.SDK_INT < 26) return
            val manager = context.getSystemService(NotificationManager::class.java)
            manager.createNotificationChannel(
                NotificationChannel(CHANNEL, context.getString(R.string.push_channel_name), NotificationManager.IMPORTANCE_HIGH),
            )
        }
    }
}
