package com.zamzamint.erp;

import android.app.Activity;
import android.app.PendingIntent;
import android.content.Intent;
import android.content.pm.PackageInfo;
import android.content.pm.PackageInstaller;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.provider.Settings;
import android.webkit.JavascriptInterface;
import android.webkit.WebView;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.lang.ref.WeakReference;
import java.net.HttpURLConnection;
import java.net.URL;
import java.security.MessageDigest;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.atomic.AtomicBoolean;
import org.json.JSONException;
import org.json.JSONObject;

/**
 * "Update" in the app (owner request 2026-11-16), exposed to the ERP pages as window.ZzAppUpdate. The page asks which
 * version is installed, and when the person presses Update it hands over the ERP's signed link: this class downloads the
 * APK into the app's own cache, checks size, SHA-256 and that it is this app and a newer version, and gives it to
 * Android's PackageInstaller. The person confirms in Android's own window (Android never lets an app install silently),
 * and the first time must allow this app to install updates.
 *
 * It reports back to the page with a `zz:app-update` event: downloading (percent), verifying, permission-needed,
 * installing, error (code). The error codes are the ones resources/js/android-app-update.js and
 * App\Filament\Pages\AndroidAppUpdate::scriptConfig() know.
 *
 * ZamZam Mail (BuildConfig.MAIL_APP) does not get this bridge: it has its own signed release.
 */
public class AppUpdateBridge {

    private static final String EVENT = "zz:app-update";
    private static final int CONNECT_TIMEOUT_MS = 15_000;
    private static final int READ_TIMEOUT_MS = 30_000;
    private static final long MAX_APK_BYTES = 60L * 1024 * 1024;

    private static WeakReference<AppUpdateBridge> active = new WeakReference<>(null);

    private final Activity activity;
    private final WebView webView;
    private final String serverUrl;
    private final ExecutorService executor = Executors.newSingleThreadExecutor();
    private final AtomicBoolean busy = new AtomicBoolean(false);

    public AppUpdateBridge(Activity activity, WebView webView, String serverUrl) {
        this.activity = activity;
        this.webView = webView;
        this.serverUrl = serverUrl;
        active = new WeakReference<>(this);
    }

    /** {"versionCode":409,"versionName":"1.0","packageName":"com.zamzamint.erp","canInstall":true} */
    @JavascriptInterface
    public String getInstalledVersion() {
        try {
            PackageInfo info = activity.getPackageManager().getPackageInfo(activity.getPackageName(), 0);

            return new JSONObject()
                .put("versionCode", info.versionCode)
                .put("versionName", info.versionName == null ? "" : info.versionName)
                .put("packageName", activity.getPackageName())
                .put("canInstall", canInstallPackages())
                .toString();
        } catch (PackageManager.NameNotFoundException | JSONException e) {
            return "{}";
        }
    }

    /**
     * Starts the update. Returns "started", or at once a code the page shows: bad-url, bad-version, busy. Everything after
     * that is reported through the zz:app-update event.
     */
    @JavascriptInterface
    public String downloadAndInstall(String url, String sha256, int versionCode, long size) {
        if (!AppUpdatePolicy.isAllowedDownloadUrl(url, serverUrl) || !AppUpdatePolicy.isValidSha256(sha256)) {
            return "bad-url";
        }

        if (!AppUpdatePolicy.isNewer(installedVersionCode(), versionCode)) {
            return "bad-version";
        }

        if (!canInstallPackages()) {
            emit("permission-needed", null, null);

            return "started";
        }

        if (!busy.compareAndSet(false, true)) {
            return "busy";
        }

        executor.execute(() -> run(url, sha256, versionCode, size));

        return "started";
    }

    /** Opens Android's "Install unknown apps" screen for this app (the person allows it there, then presses Update again). */
    @JavascriptInterface
    public void openInstallPermissionSettings() {
        activity.runOnUiThread(() -> {
            Intent intent = new Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:" + activity.getPackageName()));
            intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            activity.startActivity(intent);
        });
    }

    private void run(String url, String sha256, int versionCode, long expectedSize) {
        File apk = new File(updateDirectory(), "update.apk");

        try {
            download(url, sha256, expectedSize, apk);
            emit("verifying", null, null);
            verifyPackage(apk, versionCode);
            emit("installing", null, null);
            install(apk);
        } catch (UpdateException e) {
            apk.delete();
            finish(e.code);
        } catch (IOException | RuntimeException e) {
            apk.delete();
            finish("download-failed");
        }
    }

    private void download(String url, String sha256, long expectedSize, File target) throws IOException, UpdateException {
        File directory = target.getParentFile();

        if (directory != null && !directory.exists() && !directory.mkdirs()) {
            throw new IOException("No cache folder");
        }

        target.delete();

        HttpURLConnection connection = (HttpURLConnection) new URL(url).openConnection();
        connection.setConnectTimeout(CONNECT_TIMEOUT_MS);
        connection.setReadTimeout(READ_TIMEOUT_MS);
        // A redirect could lead off the ERP's own host, which the URL check above already ruled out.
        connection.setInstanceFollowRedirects(false);

        try {
            if (connection.getResponseCode() != HttpURLConnection.HTTP_OK) {
                throw new UpdateException("download-failed");
            }

            long total = connection.getContentLengthLong();

            if (total > MAX_APK_BYTES || (total > 0 && !AppUpdatePolicy.sizeMatches(expectedSize, total))) {
                throw new UpdateException("size-mismatch");
            }

            MessageDigest digest = MessageDigest.getInstance("SHA-256");
            long received = 0;
            int lastPercent = -1;
            byte[] buffer = new byte[16 * 1024];

            try (InputStream in = connection.getInputStream(); OutputStream out = new FileOutputStream(target)) {
                int read;

                while ((read = in.read(buffer)) != -1) {
                    received += read;

                    if (received > MAX_APK_BYTES) {
                        throw new UpdateException("size-mismatch");
                    }

                    digest.update(buffer, 0, read);
                    out.write(buffer, 0, read);

                    long reference = total > 0 ? total : expectedSize;

                    if (reference > 0) {
                        int percent = (int) Math.min(100, (received * 100) / reference);

                        if (percent != lastPercent) {
                            lastPercent = percent;
                            emit("downloading", percent, null);
                        }
                    }
                }
            }

            if (!AppUpdatePolicy.sizeMatches(expectedSize, received)) {
                throw new UpdateException("size-mismatch");
            }

            if (!AppUpdatePolicy.sameSha256(sha256, AppUpdatePolicy.toHex(digest.digest()))) {
                throw new UpdateException("hash-mismatch");
            }
        } catch (java.security.NoSuchAlgorithmException e) {
            throw new IOException(e);
        } finally {
            connection.disconnect();
        }
    }

    /** The file must be this app and the version the ERP announced; Android itself checks the signature when it installs. */
    private void verifyPackage(File apk, int versionCode) throws UpdateException {
        PackageInfo archive = activity.getPackageManager().getPackageArchiveInfo(apk.getAbsolutePath(), 0);

        if (archive == null || !activity.getPackageName().equals(archive.packageName)) {
            throw new UpdateException("not-our-app");
        }

        if (archive.versionCode != versionCode || !AppUpdatePolicy.isNewer(installedVersionCode(), archive.versionCode)) {
            throw new UpdateException("bad-version");
        }
    }

    private void install(File apk) throws IOException, UpdateException {
        PackageInstaller installer = activity.getPackageManager().getPackageInstaller();
        PackageInstaller.SessionParams params = new PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL);
        params.setAppPackageName(activity.getPackageName());

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            // Where Android allows it (an update of an app this app installed before), no confirmation window is needed.
            params.setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED);
        }

        int sessionId = installer.createSession(params);

        try (PackageInstaller.Session session = installer.openSession(sessionId)) {
            try (InputStream in = new FileInputStream(apk); OutputStream out = session.openWrite("zamzam-update", 0, apk.length())) {
                byte[] buffer = new byte[64 * 1024];
                int read;

                while ((read = in.read(buffer)) != -1) {
                    out.write(buffer, 0, read);
                }

                session.fsync(out);
            }

            Intent result = new Intent(activity, AppUpdateReceiver.class).setAction(AppUpdateReceiver.ACTION);
            int flags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S ? PendingIntent.FLAG_MUTABLE : 0);
            PendingIntent pending = PendingIntent.getBroadcast(activity, sessionId, result, flags);

            session.commit(pending.getIntentSender());
        } catch (IOException | RuntimeException e) {
            installer.abandonSession(sessionId);
            throw new UpdateException("install-failed");
        }
    }

    private boolean canInstallPackages() {
        return Build.VERSION.SDK_INT < Build.VERSION_CODES.O || activity.getPackageManager().canRequestPackageInstalls();
    }

    private int installedVersionCode() {
        try {
            return activity.getPackageManager().getPackageInfo(activity.getPackageName(), 0).versionCode;
        } catch (PackageManager.NameNotFoundException e) {
            return Integer.MAX_VALUE;
        }
    }

    private File updateDirectory() {
        return new File(activity.getCacheDir(), "app-update");
    }

    private void finish(String errorCode) {
        busy.set(false);
        emit("error", null, errorCode);
    }

    /** Called by AppUpdateReceiver with what Android says about the installation. */
    static void onInstallerResult(int status, Intent confirmation) {
        AppUpdateBridge bridge = active.get();

        if (bridge == null) {
            return;
        }

        if (status == PackageInstaller.STATUS_PENDING_USER_ACTION && confirmation != null) {
            // The person confirms in Android's own window.
            confirmation.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            bridge.activity.startActivity(confirmation);
            bridge.emit("installing", null, null);

            return;
        }

        new File(bridge.updateDirectory(), "update.apk").delete();
        bridge.busy.set(false);

        if (status == PackageInstaller.STATUS_SUCCESS) {
            return; // The app is replaced and restarted by Android.
        }

        bridge.emit("error", null, status == PackageInstaller.STATUS_FAILURE_ABORTED ? "install-cancelled" : "install-failed");
    }

    private void emit(String state, Integer percent, String code) {
        try {
            JSONObject detail = new JSONObject().put("state", state);

            if (percent != null) {
                detail.put("percent", percent);
            }

            if (code != null) {
                detail.put("code", code);
            }

            String script = "window.dispatchEvent(new CustomEvent('" + EVENT + "',{detail:" + detail + "}));";

            webView.post(() -> webView.evaluateJavascript(script, null));
        } catch (JSONException e) {
            // A state name and a number cannot break JSON.
        }
    }

    private static final class UpdateException extends Exception {
        final String code;

        UpdateException(String code) {
            super(code);
            this.code = code;
        }
    }
}
