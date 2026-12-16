package com.zamzamint.erp;

import android.app.DownloadManager;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.webkit.CookieManager;
import android.webkit.DownloadListener;
import android.webkit.URLUtil;
import android.widget.Toast;
import androidx.core.content.ContextCompat;

/**
 * Saves a file the page links with Content-Disposition: attachment (an email
 * attachment) to the phone's Downloads folder with Android's DownloadManager,
 * and when it has arrived offers the phone's apps that can open it (Drive, a
 * PDF reader, an office app).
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

            String type = AttachmentDownloads.openableType(fileName);
            if (type != null) {
                request.setMimeType(type);
            }

            long id = manager.enqueue(request);
            if (type != null) {
                openWhenDone(manager, id, type);
            }
            toast(R.string.zz_download_started);
        } catch (RuntimeException e) {
            toast(R.string.zz_download_failed);
        }
    }

    private void openWhenDone(DownloadManager manager, long id, String type) {
        Context app = context.getApplicationContext();
        BroadcastReceiver receiver = new BroadcastReceiver() {
            @Override
            public void onReceive(Context ignored, Intent intent) {
                if (intent.getLongExtra(DownloadManager.EXTRA_DOWNLOAD_ID, -1) != id) {
                    return;
                }

                app.unregisterReceiver(this);

                // Null when the download failed; the system notification says so.
                Uri file = manager.getUriForDownloadedFile(id);
                if (file == null) {
                    return;
                }

                Intent view = new Intent(Intent.ACTION_VIEW);
                view.setDataAndType(file, type);
                view.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);

                try {
                    context.startActivity(Intent.createChooser(view, null).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION));
                } catch (RuntimeException e) {
                    toast(R.string.zz_download_open_failed);
                }
            }
        };

        // Exported: the "download complete" message comes from Android's download app, not from this one.
        ContextCompat.registerReceiver(app, receiver, new IntentFilter(DownloadManager.ACTION_DOWNLOAD_COMPLETE), ContextCompat.RECEIVER_EXPORTED);
    }

    private void toast(int message) {
        Toast.makeText(context, message, Toast.LENGTH_LONG).show();
    }
}
