package com.zamzamint.ims.ui.theme

import androidx.compose.animation.core.CubicBezierEasing
import androidx.compose.animation.core.Easing
import androidx.compose.animation.core.FiniteAnimationSpec
import androidx.compose.animation.core.snap
import androidx.compose.animation.core.tween
import androidx.compose.runtime.Composable
import androidx.compose.runtime.SideEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.zamzamint.ims.platform.systemReducedMotion

/**
 * The app's motion tokens (micro-interactions, owner 2026-12-30; DESIGN.md §6): one place for how long
 * things move and how they ease, so every page of the app and the web app moves the same way.
 *
 * - Press / hover: 100–150 ms. Menus, tabs, small swaps: 150–250 ms. Windows and pages: 250–350 ms.
 * - Ease-out when something arrives ([Enter]), ease-in when it leaves ([Exit]), a soft in-out when it
 *   moves from one place to another ([Move]). No bounce.
 * - When the device asks for less motion ([reduced]), every spec built here jumps straight to its end.
 *   Android's own animations already follow "Remove animations"; the web app needs this.
 */
object Motion {
    /** A control pressed or released. */
    const val Press = 120

    /** Hover tints, small colour changes, a label swapped for a spinner. */
    const val Quick = 150

    /** Menus, toasts arriving, a value changing. */
    const val Menu = 200

    /** The active tab's pill gliding to the next tab; a section opening or closing. */
    const val Tab = 240

    /** Windows and sheets. */
    const val Modal = 300

    /** Page to page. */
    const val Page = 320

    /** How far a pressed control shrinks (about 0.98, owner 2026-12-30; was 0.96 with a springy bounce). */
    const val PressScale = 0.97f

    /** Ease-out: fast start, gentle stop — for things that arrive. */
    val Enter: Easing = CubicBezierEasing(0.2f, 0f, 0f, 1f)

    /** Ease-in: gentle start, quick finish — for things that leave. */
    val Exit: Easing = CubicBezierEasing(0.4f, 0f, 1f, 1f)

    /** Ease-in-out — for something moving from one place to another (a tab pill, a section's height). */
    val Move: Easing = CubicBezierEasing(0.4f, 0f, 0.2f, 1f)

    /** The device asked for less motion (kept current by [FollowSystemMotion]). */
    var reduced by mutableStateOf(false)
        internal set

    fun <T> enter(duration: Int = Menu, delay: Int = 0): FiniteAnimationSpec<T> =
        if (reduced) snap() else tween(duration, delay, Enter)

    fun <T> exit(duration: Int = Quick): FiniteAnimationSpec<T> =
        if (reduced) snap() else tween(duration, easing = Exit)

    fun <T> move(duration: Int = Tab): FiniteAnimationSpec<T> =
        if (reduced) snap() else tween(duration, easing = Move)

    /** A press: shrink quickly, settle back a touch slower; never springy. */
    fun press(pressed: Boolean): FiniteAnimationSpec<Float> =
        if (reduced) snap() else tween(if (pressed) Press - 30 else Press, easing = if (pressed) Enter else Move)
}

/** Keeps [Motion.reduced] in step with the device's setting. Called once, at the root of the app. */
@Composable
fun FollowSystemMotion() {
    val reduced = systemReducedMotion()
    SideEffect { Motion.reduced = reduced }
}
