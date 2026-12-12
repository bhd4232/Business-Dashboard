package com.zamzamint.erp;

import android.webkit.WebSettings;
import android.webkit.WebView;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {

    private NetworkMonitor networkMonitor;
    private ResilientBridgeWebViewClient resilientWebViewClient;
    private AppLock appLock;

    @Override
    protected void load() {
        super.load();

        WebView webView = getBridge().getWebView();
        String targetUrl = getBridge().getConfig().getServerUrl();

        WebSettings settings = webView.getSettings();
        settings.setDomStorageEnabled(true);
        settings.setCacheMode(WebSettings.LOAD_DEFAULT);

        // ZamZam Mail only (BuildConfig.MAIL_APP): the inbox opens behind the
        // phone's unlock. See AppLock.
        if (BuildConfig.MAIL_APP) {
            appLock = new AppLock(this, webView);
        }

        // Both apps: an email attachment (or any file the server sends as a
        // download) is saved and offered to the phone's apps. Without a
        // listener the WebView drops the tap. See AttachmentDownloader.
        webView.setDownloadListener(new AttachmentDownloader(this, targetUrl));

        resilientWebViewClient = new ResilientBridgeWebViewClient(
            getBridge(),
            targetUrl,
            this::onRetryExhausted
        );
        getBridge().setWebViewClient(resilientWebViewClient);

        // Lets the web app check isPushNotificationsAvailable() before
        // calling the Capacitor Push Notifications plugin's register(),
        // which otherwise crashes the app when Firebase isn't configured
        // (no google-services.json) -- see PushAvailabilityBridge.
        webView.addJavascriptInterface(new PushAvailabilityBridge(this), "ZzNativeBridge");

        // Lets the invoice print pages trigger Android's native print
        // dialog -- the WebView has no window.print() of its own, so
        // without this, tapping Print inside the app silently does nothing
        // (it works fine in a real mobile browser). See PrintBridge.
        webView.addJavascriptInterface(new PrintBridge(this, webView), "ZzPrintBridge");

        // Lets the order summary card be sent as an image straight to
        // WhatsApp / WeChat / Messenger / Telegram and saved to the gallery
        // -- the WebView supports neither navigator.share nor blob
        // downloads. See ShareBridge.
        webView.addJavascriptInterface(new ShareBridge(this), "ZzShareBridge");

        // The ERP app updates itself from the ERP: the App update page asks which version is installed and, on Update,
        // downloads the APK, checks it and hands it to Android's installer. See AppUpdateBridge. ZamZam Mail has its own
        // signed release and no such bridge.
        if (!BuildConfig.MAIL_APP) {
            webView.addJavascriptInterface(new AppUpdateBridge(this, webView, targetUrl), "ZzAppUpdate");
        }

        networkMonitor = new NetworkMonitor(this, this::onNetworkAvailable);
        networkMonitor.register();

        // Uploads a crash saved by CrashReporter (installed in
        // ZamZamApplication) on a previous run, if any -- native networking,
        // independent of the WebView, so it isn't blocked by whatever the
        // WebView itself might be failing on.
        CrashReporter.uploadPendingReportIfAny(this, targetUrl);
    }

    private void onRetryExhausted() {
        // Local error.html is already showing (loaded by the WebViewClient
        // itself) — nothing else to do natively; NetworkMonitor below
        // handles bringing the app back once connectivity returns.
    }

    private void onNetworkAvailable() {
        WebView webView = getBridge().getWebView();
        String currentUrl = webView.getUrl();

        if (currentUrl != null && currentUrl.contains("error.html") && resilientWebViewClient != null) {
            resilientWebViewClient.resetAndReload(webView);
        }
    }

    @Override
    public void onStart() {
        super.onStart();

        if (appLock != null) {
            appLock.onStart();
        }
    }

    @Override
    public void onResume() {
        super.onResume();

        if (appLock != null) {
            appLock.onResume();
        }
    }

    @Override
    public void onStop() {
        if (appLock != null) {
            appLock.onStop();
        }

        super.onStop();
    }

    @Override
    public void onDestroy() {
        if (networkMonitor != null) {
            networkMonitor.unregister();
        }
        super.onDestroy();
    }
}
