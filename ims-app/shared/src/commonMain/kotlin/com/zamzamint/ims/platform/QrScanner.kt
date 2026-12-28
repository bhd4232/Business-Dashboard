package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable

/**
 * Remembers "scan a QR code" (owner 2026-12-27: each lithium battery's own QR code, read into its line of a
 * quotation or a sale). Android: Google's code scanner (Google Play services; it shows its own camera screen and
 * needs no camera permission). Web / iPhone: a full-screen live camera with a frame, read by the browser's
 * BarcodeDetector where it has one, else by jsQR (vendor/jsQR-1.4.0.js, loaded only when needed).
 * [onCode] gets the code's text, or null when the person cancelled; [onUnavailable] runs when no camera can be used
 * (the person can still type the code).
 */
@Composable
expect fun rememberQrScanner(onCode: (String?) -> Unit, onUnavailable: () -> Unit): () -> Unit
