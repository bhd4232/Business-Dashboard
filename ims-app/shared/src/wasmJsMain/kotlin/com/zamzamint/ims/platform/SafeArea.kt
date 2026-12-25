@file:OptIn(InternalComposeUiApi::class, ExperimentalWasmJsInterop::class)

package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.InternalComposeUiApi
import androidx.compose.ui.platform.LocalPlatformWindowInsets
import androidx.compose.ui.platform.PlatformInsets
import androidx.compose.ui.platform.PlatformWindowInsets
import kotlinx.browser.window

/*
 * The iPhone's notch / Dynamic Island and home bar for the web app (WEB-IPHONE-PLAN.md, Phase 3).
 * Compose on the web gives no window insets, so the app's own Android spacing (statusBarsPadding,
 * navigationBarsPadding, WindowInsets.systemBars …) would be zero. index.html lets the page fill the
 * screen (viewport-fit=cover); this reads the browser's safe-area values (CSS env(safe-area-inset-*))
 * and gives them to Compose as the status bar (top) and navigation bar (bottom), the same way Android
 * reports its bars, so every page keeps clear of them exactly as on an Android phone.
 */

/** "top,right,bottom,left" in device pixels; window.zzSafeAreaOverride ("t,r,b,l" in CSS px) is for testing on a computer. */
private fun jsSafeArea(): String = js(
    """(function(){
        var r = window.devicePixelRatio || 1;
        if (window.zzSafeAreaOverride) return window.zzSafeAreaOverride.split(',').map(function(v){return Math.round(parseFloat(v)*r);}).join(',');
        var d = document.getElementById('zz-safe-area');
        if (!d) {
            d = document.createElement('div');
            d.id = 'zz-safe-area';
            d.style.cssText = 'position:fixed;left:0;top:0;width:0;height:0;visibility:hidden;pointer-events:none;' +
                'padding:env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left)';
            document.body.appendChild(d);
        }
        var s = getComputedStyle(d);
        return [s.paddingTop, s.paddingRight, s.paddingBottom, s.paddingLeft].map(function(v){return Math.round((parseFloat(v)||0)*r);}).join(',');
    })()"""
)

private object SafeArea : PlatformWindowInsets {
    var top by mutableIntStateOf(0)
    var right by mutableIntStateOf(0)
    var bottom by mutableIntStateOf(0)
    var left by mutableIntStateOf(0)

    fun read() {
        val v = jsSafeArea().split(',').map { it.toIntOrNull() ?: 0 }
        if (v.size != 4) return
        top = v[0]; right = v[1]; bottom = v[2]; left = v[3]
    }

    override val statusBars: PlatformInsets = PlatformInsets(getTop = { top })
    override val navigationBars: PlatformInsets = PlatformInsets(getBottom = { bottom })
    override val systemBars: PlatformInsets = PlatformInsets(getTop = { top }, getBottom = { bottom })
    override val displayCutout: PlatformInsets = PlatformInsets(getLeft = { left }, getTop = { top }, getRight = { right })
    override val tappableElement: PlatformInsets = PlatformInsets(getTop = { top }, getBottom = { bottom })
}

private var listening = false

/** Gives [content] the phone's safe areas as window insets, and follows rotation / resizing. */
@Composable
fun ProvideSafeArea(content: @Composable () -> Unit) {
    if (!listening) {
        listening = true
        SafeArea.read()
        window.addEventListener("resize", { SafeArea.read() })
        window.addEventListener("orientationchange", { SafeArea.read() })
    }
    CompositionLocalProvider(LocalPlatformWindowInsets provides SafeArea, content = content)
}
