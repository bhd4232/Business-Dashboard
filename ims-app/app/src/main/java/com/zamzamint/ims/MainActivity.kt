package com.zamzamint.ims

import android.content.Context
import android.content.Intent
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import com.zamzamint.ims.platform.AndroidPlatform
import com.zamzamint.ims.platform.PlatformLanguage
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.platform.Strings
import kotlinx.coroutines.runBlocking

/**
 * The Android app's one screen. Everything drawn in it is the shared app (ImsApp, in :shared), the
 * same code the iPhone web app runs (WEB-IPHONE-PLAN.md); this class only does the Android parts:
 * the language of the window, edge-to-edge, the push channel and permission, and a tapped push.
 */
class MainActivity : ComponentActivity() {
    override fun attachBaseContext(newBase: Context) {
        super.attachBaseContext(PlatformLanguage.wrapContext(newBase))
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        AndroidPlatform.attach(this)
        PlatformLanguage.syncDefaultLocale()
        // The build's own choice: sample data in debug builds, the real ERP in release builds.
        BuildConfig.SAMPLE_MODE = com.zamzamint.ims.android.BuildConfig.SAMPLE_MODE
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        ImsPushService.createChannel(this)
        askNotificationPermission()
        takePushRoute(intent)
        // The texts are read before the first frame, so the app opens straight onto its page as before.
        runBlocking { Strings.load(AppLanguage.current()) }
        setContent { AppRoot() }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        takePushRoute(intent)
    }

    /** The page a tapped push asks for; the launch intent carries it while the app was closed. */
    private fun takePushRoute(intent: Intent?) {
        val route = intent?.getStringExtra(PushRoute.EXTRA) ?: return
        intent.removeExtra(PushRoute.EXTRA)
        PushRoute.pending = route
    }

    private val notificationPermission =
        registerForActivityResult(androidx.activity.result.contract.ActivityResultContracts.RequestPermission()) { }

    /** Android 13+ asks before an app may show notifications. */
    private fun askNotificationPermission() {
        if (android.os.Build.VERSION.SDK_INT >= 33 &&
            checkSelfPermission(android.Manifest.permission.POST_NOTIFICATIONS) != android.content.pm.PackageManager.PERMISSION_GRANTED
        ) notificationPermission.launch(android.Manifest.permission.POST_NOTIFICATIONS)
    }
}
