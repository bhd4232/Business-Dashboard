package com.zamzamint.ims.data

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue

/**
 * The sample sign-in buttons ("Open as CEO / Staff / Investor / Manager", example figures, no
 * server) are hidden from people in every build (owner 2026-12-17: "hide, do not remove; an
 * agent must still be able to open it for testing"). An agent shows them for as long as the
 * app runs, never saved:
 *
 * - Android (ADB): `adb shell am start -n com.zamzamint.app/com.zamzamint.ims.MainActivity --ez agent_sample true`
 *   (`--ez agent_sample false` hides them again; closing the app also hides them).
 * - Web / iPhone: open the address with `?agent=sample`, e.g. `https://app.zamzamint.com/zamzam-one/?agent=sample`.
 *
 * A sample session only shows example figures and never reaches the server (Repository checks
 * `session.sample`), so the switch opens nothing real.
 */
object AgentSample {
    /** The Android launch extra (a boolean). */
    const val EXTRA = "agent_sample"

    /** The web address query: `?agent=sample`. */
    const val QUERY = "agent=sample"

    var unlocked by mutableStateOf(false)

    /** True when a web address query (the part after "?") asks for the sample buttons. */
    fun wantedBy(query: String): Boolean = query.removePrefix("?").split('&').any { it == QUERY }
}
