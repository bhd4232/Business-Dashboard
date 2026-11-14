package com.zamzamint.erp;

import android.app.KeyguardManager;
import android.content.Context;
import android.content.Intent;
import android.os.Build;
import android.os.SystemClock;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.WebView;
import androidx.activity.OnBackPressedCallback;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.biometric.BiometricManager;
import androidx.biometric.BiometricPrompt;
import androidx.core.content.ContextCompat;
import androidx.fragment.app.FragmentActivity;

/**
 * Locks ZamZam Mail behind the phone's own unlock (fingerprint or face the
 * phone counts as strong, else the screen PIN / pattern / password). Only the
 * "mail" flavor turns it on (BuildConfig.APP_LOCK): mail is private, and a
 * lost or borrowed phone must not open the inbox.
 *
 * It asks on every cold start, and again when staff come back after more than
 * AppLockPolicy.GRACE_MS away. While locked a plain cover hides the page, and
 * the page keeps loading underneath so the inbox is ready after unlock.
 *
 * A phone with no screen lock at all cannot be asked anything, so the app
 * opens there; the owner decides whether to refuse such phones instead.
 */
class AppLock {

    private final FragmentActivity activity;
    private final WebView webView;
    private final View cover;
    private final ActivityResultLauncher<Intent> credentialLauncher;
    private final OnBackPressedCallback backWhileLocked;

    private boolean locked;
    private boolean asking;
    private long stoppedAt = -1;

    /** Call from MainActivity.load(): the activity is still being created, which is when launchers must be registered. */
    AppLock(FragmentActivity activity, WebView webView) {
        this.activity = activity;
        this.webView = webView;

        this.credentialLauncher = activity.registerForActivityResult(
            new ActivityResultContracts.StartActivityForResult(),
            result -> {
                asking = false;

                if (result.getResultCode() == android.app.Activity.RESULT_OK) {
                    unlock();
                }
            }
        );

        this.cover = LayoutInflater.from(activity).inflate(R.layout.zz_lock_cover, null);
        this.cover.findViewById(R.id.zz_lock_button).setOnClickListener(v -> authenticate());
        activity.addContentView(
            cover,
            new ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
        );

        // Back must not walk the hidden page's history; it just sends the app away.
        this.backWhileLocked = new OnBackPressedCallback(false) {
            @Override
            public void handleOnBackPressed() {
                activity.moveTaskToBack(true);
            }
        };
        activity.getOnBackPressedDispatcher().addCallback(activity, backWhileLocked);

        lockNow();
    }

    void onStart() {
        if (AppLockPolicy.mustLock(locked, stoppedAt, SystemClock.elapsedRealtime(), AppLockPolicy.GRACE_MS)) {
            lockNow();
        }
    }

    void onStop() {
        if (!locked) {
            stoppedAt = SystemClock.elapsedRealtime();
        }
    }

    void onResume() {
        if (locked) {
            authenticate();
        }
    }

    private void lockNow() {
        locked = true;
        cover.setVisibility(View.VISIBLE);
        webView.setVisibility(View.INVISIBLE);
        backWhileLocked.setEnabled(true);
    }

    private void unlock() {
        locked = false;
        asking = false;
        stoppedAt = -1;
        cover.setVisibility(View.GONE);
        webView.setVisibility(View.VISIBLE);
        backWhileLocked.setEnabled(false);
    }

    private void authenticate() {
        if (asking) {
            return;
        }

        KeyguardManager keyguard = (KeyguardManager) activity.getSystemService(Context.KEYGUARD_SERVICE);

        if (keyguard == null || !keyguard.isDeviceSecure()) {
            unlock();

            return;
        }

        asking = true;

        // Strong biometrics together with the screen lock in one prompt needs
        // Android 11 (API 30). Older phones get the system PIN screen.
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R && biometricPromptAvailable()) {
            promptBiometric();
        } else {
            promptCredential(keyguard);
        }
    }

    private boolean biometricPromptAvailable() {
        return BiometricManager.from(activity).canAuthenticate(allowed()) == BiometricManager.BIOMETRIC_SUCCESS;
    }

    private static int allowed() {
        return BiometricManager.Authenticators.BIOMETRIC_STRONG | BiometricManager.Authenticators.DEVICE_CREDENTIAL;
    }

    private void promptBiometric() {
        BiometricPrompt.PromptInfo info = new BiometricPrompt.PromptInfo.Builder()
            .setTitle(activity.getString(R.string.zz_lock_title))
            .setSubtitle(activity.getString(R.string.zz_lock_message))
            .setAllowedAuthenticators(allowed())
            .build();

        new BiometricPrompt(
            activity,
            ContextCompat.getMainExecutor(activity),
            new BiometricPrompt.AuthenticationCallback() {
                @Override
                public void onAuthenticationSucceeded(BiometricPrompt.AuthenticationResult result) {
                    unlock();
                }

                @Override
                public void onAuthenticationError(int errorCode, CharSequence errString) {
                    // Cancelled or too many tries: stay locked, the Unlock button asks again.
                    asking = false;
                }
            }
        ).authenticate(info);
    }

    private void promptCredential(KeyguardManager keyguard) {
        Intent intent = keyguard.createConfirmDeviceCredentialIntent(
            activity.getString(R.string.zz_lock_title),
            activity.getString(R.string.zz_lock_message)
        );

        if (intent == null) {
            unlock();

            return;
        }

        credentialLauncher.launch(intent);
    }
}
