package com.zamzamint.erp;

import java.net.URI;
import java.net.URISyntaxException;
import java.util.Locale;

/**
 * The rules for which downloads the WebView may hand to Android's
 * DownloadManager, and what the saved file is called. Free of Android classes
 * so AttachmentDownloadsTest can run on a plain JVM.
 */
final class AttachmentDownloads {

    private AttachmentDownloads() {}

    /**
     * Only a file from the app's own server, over https. The download is sent
     * with the staff member's login cookie, so a link to any other host must
     * never get it.
     */
    static boolean isAllowedUrl(String url, String serverUrl) {
        try {
            URI target = new URI(url);
            URI server = new URI(serverUrl);

            return target.getScheme() != null
                && "https".equals(target.getScheme().toLowerCase(Locale.ROOT))
                && target.getHost() != null
                && server.getHost() != null
                && target.getHost().equalsIgnoreCase(server.getHost());
        } catch (URISyntaxException | NullPointerException e) {
            return false;
        }
    }

    /** A file name safe to create in the Downloads folder: no path parts, no characters Android refuses. */
    static String safeFileName(String name) {
        String cleaned = name == null ? "" : name.replaceAll("[\\\\/:*?\"<>|\\p{Cntrl}]", "_").trim();

        while (cleaned.startsWith(".")) {
            cleaned = cleaned.substring(1);
        }

        return cleaned.isEmpty() ? "attachment" : cleaned;
    }
}
