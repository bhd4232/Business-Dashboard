@file:OptIn(ExperimentalWasmJsInterop::class)

package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember

/** The browser's "reduce motion" setting (iPhone: Settings → Accessibility → Motion → Reduce Motion). */
private fun jsPrefersReducedMotion(): Boolean =
    js("!!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)")

/** Calls [onChange] whenever the setting changes; returns the function that stops listening. */
private fun jsWatchReducedMotion(onChange: (Boolean) -> Unit): JsAny = js(
    """(function () {
        if (!window.matchMedia) return function () {};
        var q = window.matchMedia('(prefers-reduced-motion: reduce)');
        var h = function (e) { onChange(!!e.matches); };
        if (q.addEventListener) q.addEventListener('change', h); else if (q.addListener) q.addListener(h);
        return function () { if (q.removeEventListener) q.removeEventListener('change', h); else if (q.removeListener) q.removeListener(h); };
    })()""",
)

private fun jsCall(stop: JsAny) {
    js("stop()")
}

@Composable
actual fun systemReducedMotion(): Boolean {
    val reduced = remember { mutableStateOf(runCatching { jsPrefersReducedMotion() }.getOrDefault(false)) }
    DisposableEffect(Unit) {
        val stop = runCatching { jsWatchReducedMotion { reduced.value = it } }.getOrNull()
        onDispose { if (stop != null) runCatching { jsCall(stop) } }
    }
    return reduced.value
}
