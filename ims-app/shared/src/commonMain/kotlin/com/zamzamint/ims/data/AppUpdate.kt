package com.zamzamint.ims.data

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import kotlinx.coroutines.MainScope
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/**
 * The "new version" window (owner 2026-12-17): when a newer app release is out, the app says so in
 * its own window (ui/components/AppUpdateDialog.kt) instead of downloading silently.
 *
 * The Android app's Updater fills [state] and [actions]; the web app never does (it is always the
 * newest version), so nothing shows there. "Later" hides the window for that version until the app
 * is started again.
 */
object AppUpdate {
    sealed interface State {
        /** The release number (equal to the APK's versionCode); 0 when there is nothing. */
        val version: Long

        data object None : State { override val version = 0L }
        data class Available(override val version: Long) : State
        /** [percent] is null while the size is not known yet. */
        data class Downloading(override val version: Long, val percent: Int?) : State
        data class Ready(override val version: Long) : State
        /** Android asks once whether this app may install apps. */
        data class NeedsPermission(override val version: Long) : State
        data class Failed(override val version: Long) : State
    }

    /** What the window's buttons do; given by the Android app. */
    interface Actions {
        fun download()
        fun install()
        fun allowInstalls()
    }

    var state: State by mutableStateOf(State.None)
    var actions: Actions? = null

    /** The version the person put off with "Later" (or hid while it downloads). */
    private var hiddenVersion by mutableStateOf(0L)

    val visible: Boolean
        get() = state !is State.None && state.version > hiddenVersion && actions != null

    fun later() {
        hiddenVersion = state.version
    }

    /** A step the person must see (the file is ready, or Android needs the permission): show again. */
    fun showAgain() {
        hiddenVersion = 0L
    }

    /**
     * The release number from GitHub's "latest release" page address (".../releases/tag/5" → 5), the
     * fallback when GitHub's API does not answer (its hourly limit is shared by everyone on one mobile
     * or office network). Null for anything else.
     */
    fun versionFromReleaseUrl(url: String?): Long? =
        url?.substringAfterLast("/releases/tag/", "")?.trim('/')?.takeIf { it.isNotEmpty() && it.all(Char::isDigit) }?.toLongOrNull()

    /** Download progress in whole percent, or null while the size is unknown. */
    fun percent(done: Long, total: Long): Int? =
        if (total <= 0L) null else (done.coerceIn(0L, total) * 100 / total).toInt()

    // ---- An agent's look at the window, without a real release (like AgentSample) ----

    const val EXTRA = "agent_update"
    const val QUERY = "agent=update"

    fun wantedBy(query: String): Boolean = query.removePrefix("?").split('&').any { it == QUERY }

    /**
     * Shows the window as "version 99" and walks through every step with no real download:
     * Update -> moving percent -> Install -> permission -> Allow -> failed -> Try again.
     * Android: `adb shell am start -n com.zamzamint.app/com.zamzamint.ims.MainActivity --ez agent_update true`;
     * web: `?agent=update`. Never saved; gone when the app restarts.
     */
    /** True while an agent's preview runs; the real Updater then leaves the window alone. */
    var previewing = false
        private set

    fun preview() {
        previewing = true
        val scope = MainScope()
        val version = 99L
        actions = object : Actions {
            override fun download() {
                scope.launch {
                    state = State.Downloading(version, null)
                    delay(600)
                    for (p in 0..100 step 4) {
                        state = State.Downloading(version, p)
                        delay(120)
                    }
                    state = State.Ready(version)
                }
            }
            override fun install() { state = State.NeedsPermission(version) }
            override fun allowInstalls() { state = State.Failed(version) }
        }
        hiddenVersion = 0L
        state = State.Available(version)
    }
}
