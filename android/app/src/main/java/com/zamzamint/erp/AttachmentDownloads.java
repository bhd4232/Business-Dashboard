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

    /**
     * The type to open a finished download with, by the file name's ending, or null for a file the app does not open by
     * itself (an APK, a web page, anything unknown): that one only stays in Downloads.
     */
    static String openableType(String fileName) {
        if (fileName == null) {
            return null;
        }

        switch (fileName.substring(fileName.lastIndexOf('.') + 1).toLowerCase(Locale.ROOT)) {
            case "pdf": return "application/pdf";
            case "jpg":
            case "jpeg": return "image/jpeg";
            case "png": return "image/png";
            case "gif": return "image/gif";
            case "webp": return "image/webp";
            case "txt": return "text/plain";
            case "csv": return "text/csv";
            case "rtf": return "application/rtf";
            case "doc": return "application/msword";
            case "docx": return "application/vnd.openxmlformats-officedocument.wordprocessingml.document";
            case "xls": return "application/vnd.ms-excel";
            case "xlsx": return "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet";
            case "ppt": return "application/vnd.ms-powerpoint";
            case "pptx": return "application/vnd.openxmlformats-officedocument.presentationml.presentation";
            case "odt": return "application/vnd.oasis.opendocument.text";
            case "ods": return "application/vnd.oasis.opendocument.spreadsheet";
            case "zip": return "application/zip";
            default: return null;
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
