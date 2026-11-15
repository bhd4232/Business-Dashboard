package com.zamzamint.erp;

import android.app.DownloadManager;
import android.content.Context;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.webkit.CookieManager;
import android.webkit.DownloadListener;
import android.webkit.URLUtil;
import android.widget.Toast;

/**
 * Saves a file the page links with Content-Disposition: attachment (an email
 * attachment) to the phone's Downloads folder with Android's DownloadManager.
 *
 * Why this exists: a WebView with no DownloadListener drops such a tap
 * silently. The download is sent with the WebView's login cookie, because the
 * attachment address is behind the staff sign-in; AttachmentDownloads keeps
 * that cookie to the app's own server.
 */
class AttachmentDownloader implements DownloadListener {

    private final Context context;
    private final String serverUrl;

    AttachmentDownloader(Context context, String serverUrl) {
        this.context = context;
        this.serverUrl = serverUrl;
    }

    @Override
    public void onDownloadStart(String url, String userAgent, String contentDisposition, String mimeType, long contentLength) {
        if (!AttachmentDownloads.isAllowedUrl(url, serverUrl)) {
            toast(R.string.zz_download_blocked);

            return;
        }

        try {
            String fileName = AttachmentDownloads.safeFileName(URLUtil.guessFileName(url, contentDisposition, mimeType));

            DownloadManager.Request request = new DownloadManager.Request(Uri.parse(url));
            request.setTitle(fileName);
            request.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            request.addRequestHeader("User-Agent", userAgent);

            String cookies = CookieManager.getInstance().getCookie(url);
            if (cookies != null) {
                request.addRequestHeader("Cookie", cookies);
            }

            // Public Downloads needs no permission from Android 10 on. Older
            // phones would need storage permission for it, so they save in the
            // app's own folder (the finished-download notification still opens it).
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, fileName);
            } else {
                request.setDestinationInExternalFilesDir(context, Environment.DIRECTORY_DOWNLOADS, fileName);
            }

            DownloadManager manager = (DownloadManager) context.getSystemService(Context.DOWNLOAD_SERVICE);

            if (manager == null) {
                toast(R.string.zz_download_failed);

                return;
            }

            manager.enqueue(request);
            toast(R.string.zz_download_started);
        } catch (RuntimeException e) {
            toast(R.string.zz_download_failed);
        }
    }

    private void toast(int message) {
        Toast.makeText(context, message, Toast.LENGTH_LONG).show();
    }
}
