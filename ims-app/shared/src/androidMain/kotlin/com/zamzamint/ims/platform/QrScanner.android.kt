package com.zamzamint.ims.platform

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.ui.platform.LocalContext
import com.google.mlkit.vision.codescanner.GmsBarcodeScannerOptions
import com.google.mlkit.vision.codescanner.GmsBarcodeScanning

/** Google's code scanner: its own camera screen, on the device, no camera permission (QrScanner.kt). */
@Composable
actual fun rememberQrScanner(onCode: (String?) -> Unit, onUnavailable: () -> Unit): () -> Unit {
    val context = LocalContext.current
    val code = rememberUpdatedState(onCode)
    val unavailable = rememberUpdatedState(onUnavailable)
    return remember(context) {
        {
            val activity = context.hostActivity()
            if (activity == null) {
                unavailable.value()
            } else {
                val options = GmsBarcodeScannerOptions.Builder()
                    .enableAutoZoom()
                    .build()
                GmsBarcodeScanning.getClient(activity, options).startScan()
                    .addOnSuccessListener { barcode -> code.value(barcode.rawValue?.trim()?.takeIf { it.isNotEmpty() }) }
                    .addOnCanceledListener { code.value(null) }
                    .addOnFailureListener { unavailable.value() }
            }
        }
    }
}

private tailrec fun Context.hostActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.hostActivity()
    else -> null
}
