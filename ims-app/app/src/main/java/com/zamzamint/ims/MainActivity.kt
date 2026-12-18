package com.zamzamint.ims

import android.content.Context
import android.content.Intent
import android.os.Bundle
import androidx.lifecycle.lifecycleScope
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import com.zamzamint.ims.platform.AndroidPlatform
import com.zamzamint.ims.platform.PlatformLanguage
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.platform.Strings
import kotlinx.coroutines.launch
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
        takeAgentSample(intent)
        // Pictures used to be kept in the app's files for ever; they now live in the cache (2026-12-16).
        Thread { runCatching { java.io.File(filesDir, "logos").takeIf { it.exists() }?.deleteRecursively() } }.start()
        // The texts are read before the first frame, so the app opens straight onto its page as before.
        runBlocking { Strings.load(AppLanguage.current()) }
        takeAgentUpdate(intent)
        setContent { AppRoot() }
    }

    /**
     * Self-update from GitHub Releases (Updater.kt): on start and on every return to the app (at most every
     * 30 minutes) it looks for a newer release and the app's own window asks the person (owner 2026-12-17).
     * Release builds only: a debug build is signed with the debug key and could not install a release APK
     * over itself. runCatching: no error ever crashes the app.
     */
    override fun onResume() {
        super.onResume()
        if (!com.zamzamint.ims.android.BuildConfig.DEBUG) {
            lifecycleScope.launch {
                runCatching { Updater.onResume(this@MainActivity) }
            }
        }
    }

    /**
     * One press of the phone's Back always goes back (owner 2026-12-16: "the page loads once and
     * stays, the second press leaves"). Compose turns a Back key into "move focus out" while a
     * field or card holds focus (a search box typed in, a text field after the keyboard closed),
     * and that used up the first press. Back is now handled here, before Compose sees it: the press
     * goes straight to the back dispatcher (the Feed's emoji panel, the e-mail drawer, then the page
     * stack). Sheets and windows are their own windows and close themselves. The keyboard still closes first,
     * because Android gives the Back key to an open keyboard before the activity.
     */
    private var backDown = false

    override fun dispatchKeyEvent(event: android.view.KeyEvent): Boolean {
        if (event.keyCode == android.view.KeyEvent.KEYCODE_BACK) {
            when (event.action) {
                android.view.KeyEvent.ACTION_DOWN -> {
                    if (event.repeatCount == 0) backDown = true
                    return true
                }
                android.view.KeyEvent.ACTION_UP -> {
                    val pressed = backDown && !event.isCanceled
                    backDown = false
                    if (pressed) onBackPressedDispatcher.onBackPressed()
                    return true
                }
            }
        }
        return super.dispatchKeyEvent(event)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        takePushRoute(intent)
        takeAgentSample(intent)
        takeAgentUpdate(intent)
    }

    /** An agent's look at the update window (AppUpdate.preview), from `adb shell am start ... --ez agent_update true`. */
    private fun takeAgentUpdate(intent: Intent?) {
        if (intent?.getBooleanExtra(com.zamzamint.ims.data.AppUpdate.EXTRA, false) != true) return
        intent.removeExtra(com.zamzamint.ims.data.AppUpdate.EXTRA)
        com.zamzamint.ims.data.AppUpdate.preview()
    }

    /** An agent's switch for the hidden sample sign-in buttons (AgentSample), from `adb shell am start ... --ez agent_sample true`. */
    private fun takeAgentSample(intent: Intent?) {
        if (intent?.hasExtra(com.zamzamint.ims.data.AgentSample.EXTRA) != true) return
        com.zamzamint.ims.data.AgentSample.unlocked = intent.getBooleanExtra(com.zamzamint.ims.data.AgentSample.EXTRA, false)
        intent.removeExtra(com.zamzamint.ims.data.AgentSample.EXTRA)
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
