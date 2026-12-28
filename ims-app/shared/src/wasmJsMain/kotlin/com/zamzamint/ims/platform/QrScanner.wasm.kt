package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import com.zamzamint.ims.*
import com.zamzamint.ims.Res as R

/**
 * The live camera in the page (QrScanner.kt): a full-screen layer with the back camera, a lime frame and a Cancel
 * pill, drawn by the browser so the video stays smooth. The browser's BarcodeDetector reads the code where it exists
 * (Chrome on Android); elsewhere (Safari on iPhone) jsQR does, loaded from vendor/ only then. The camera stops as soon
 * as a code is read or the person cancels.
 */
@Composable
actual fun rememberQrScanner(onCode: (String?) -> Unit, onUnavailable: () -> Unit): () -> Unit {
    val code = rememberUpdatedState(onCode)
    val unavailable = rememberUpdatedState(onUnavailable)
    val title = stringResource(R.string.qr_scan_title)
    val hint = stringResource(R.string.qr_scan_hint)
    val cancel = stringResource(R.string.qr_scan_cancel)
    return remember(title, hint, cancel) {
        {
            jsScanQr(title, hint, cancel, { text -> code.value(text?.trim()?.takeIf { it.isNotEmpty() }) }, { unavailable.value() })
        }
    }
}

private fun jsScanQr(title: String, hint: String, cancel: String, onCode: (String?) -> Unit, onFail: () -> Unit) {
    js(
        """(function(){
            var done = false, stream = null, timer = 0;
            var root = document.createElement('div');
            root.style.cssText = 'position:fixed;left:0;top:0;right:0;bottom:0;z-index:2147483000;background:#000;display:flex;align-items:center;justify-content:center;font-family:-apple-system,BlinkMacSystemFont,system-ui,sans-serif;-webkit-user-select:none;user-select:none;';
            var video = document.createElement('video');
            video.setAttribute('playsinline', ''); video.setAttribute('muted', ''); video.muted = true; video.autoplay = true;
            video.style.cssText = 'position:absolute;left:0;top:0;width:100%;height:100%;object-fit:cover;';
            var frame = document.createElement('div');
            frame.style.cssText = 'position:relative;width:66vmin;height:66vmin;max-width:340px;max-height:340px;border-radius:28px;box-shadow:0 0 0 9999px rgba(0,0,0,0.55);border:3px solid #C6F432;';
            var head = document.createElement('div');
            head.textContent = title;
            head.style.cssText = 'position:absolute;top:calc(env(safe-area-inset-top) + 28px);left:24px;right:24px;text-align:center;color:#fff;font-size:19px;font-weight:600;';
            var tip = document.createElement('div');
            tip.textContent = hint;
            tip.style.cssText = 'position:absolute;top:calc(env(safe-area-inset-top) + 60px);left:24px;right:24px;text-align:center;color:rgba(255,255,255,0.82);font-size:14px;line-height:1.4;';
            var btn = document.createElement('button');
            btn.type = 'button'; btn.textContent = cancel;
            btn.style.cssText = 'position:absolute;bottom:calc(env(safe-area-inset-bottom) + 36px);left:50%;transform:translateX(-50%);padding:14px 36px;border-radius:999px;border:none;background:#fff;color:#111;font-size:16px;font-weight:600;';
            root.appendChild(video); root.appendChild(frame); root.appendChild(head); root.appendChild(tip); root.appendChild(btn);
            // On <html>, not <body>: the app draws inside a shadow root on <body>, which hides <body>'s own children.
            document.documentElement.appendChild(root);
            function stop(){ clearTimeout(timer); if (stream) { stream.getTracks().forEach(function(t){ t.stop(); }); } root.remove(); }
            function finish(value){ if (done) return; done = true; stop(); onCode(value); }
            function fail(){ if (done) return; done = true; stop(); onFail(); }
            btn.addEventListener('click', function(){ finish(null); });
            var canvas = document.createElement('canvas');
            var ctx = canvas.getContext('2d', { willReadFrequently: true });
            var detector = null;
            try { if ('BarcodeDetector' in window) detector = new window.BarcodeDetector(); } catch (e) { detector = null; }
            function loadJsQr(cb){
                if (window.jsQR) { cb(); return; }
                var s = document.createElement('script');
                s.src = 'vendor/jsQR-1.4.0.js'; s.onload = cb; s.onerror = cb;
                document.head.appendChild(s);
            }
            function later(){ timer = setTimeout(tick, 140); }
            function tick(){
                if (done) return;
                if (video.readyState >= 2 && video.videoWidth > 0) {
                    if (detector) {
                        detector.detect(video).then(function(codes){
                            if (codes && codes.length && codes[0].rawValue) finish(codes[0].rawValue); else later();
                        }).catch(function(){ detector = null; loadJsQr(later); });
                        return;
                    }
                    if (window.jsQR && ctx) {
                        var w = video.videoWidth, h = video.videoHeight, scale = Math.min(1, 800 / Math.max(w, h));
                        canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
                        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                        var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                        var found = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'attemptBoth' });
                        if (found && found.data) { finish(found.data); return; }
                    }
                }
                later();
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { fail(); return; }
            navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false })
                .then(function(s){
                    if (done) { s.getTracks().forEach(function(t){ t.stop(); }); return; }
                    stream = s; video.srcObject = s;
                    var p = video.play(); if (p && p.catch) p.catch(function(){});
                    if (!detector) loadJsQr(function(){});
                    tick();
                })
                .catch(function(){ fail(); });
        })()"""
    )
}
