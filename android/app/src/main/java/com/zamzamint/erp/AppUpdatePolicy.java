package com.zamzamint.erp;

import java.net.URI;
import java.net.URISyntaxException;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.Locale;

/**
 * The rules of the in-app update that need no Android classes, so they run in plain JVM tests (AppUpdatePolicyTest).
 * AppUpdateBridge asks them before it downloads anything and before it hands a file to the installer. Owner request
 * 2026-11-16.
 */
final class AppUpdatePolicy {

    /** Path of the ERP's signed APK link (routes/web.php: android-app.download). */
    static final String DOWNLOAD_PATH_PREFIX = "/android-app/download/";

    private AppUpdatePolicy() {}

    /**
     * Only the ERP the app itself is pointed at may hand the app an update: https, the same host and port as the app's
     * server URL, no credentials in the link, and the download path.
     */
    static boolean isAllowedDownloadUrl(String url, String serverUrl) {
        if (url == null || serverUrl == null) {
            return false;
        }

        try {
            URI link = new URI(url);
            URI server = new URI(serverUrl);

            if (!"https".equalsIgnoreCase(link.getScheme()) || !"https".equalsIgnoreCase(server.getScheme())) {
                return false;
            }

            if (link.getUserInfo() != null || link.getHost() == null || server.getHost() == null) {
                return false;
            }

            if (!link.getHost().equalsIgnoreCase(server.getHost())) {
                return false;
            }

            if (effectivePort(link) != effectivePort(server)) {
                return false;
            }

            String path = link.getRawPath();

            return path != null && path.startsWith(DOWNLOAD_PATH_PREFIX) && !path.contains("..");
        } catch (URISyntaxException e) {
            return false;
        }
    }

    private static int effectivePort(URI uri) {
        return uri.getPort() == -1 ? 443 : uri.getPort();
    }

    /** Android installs an update only when its version code is not lower; the app also refuses an equal one (nothing to do). */
    static boolean isNewer(int installedVersionCode, int candidateVersionCode) {
        return candidateVersionCode > installedVersionCode;
    }

    static boolean isValidSha256(String hex) {
        return hex != null && hex.matches("[0-9a-fA-F]{64}");
    }

    /** Compares two hex digests without stopping at the first difference. */
    static boolean sameSha256(String expectedHex, String actualHex) {
        if (!isValidSha256(expectedHex) || !isValidSha256(actualHex)) {
            return false;
        }

        return MessageDigest.isEqual(
            expectedHex.toLowerCase(Locale.ROOT).getBytes(StandardCharsets.US_ASCII),
            actualHex.toLowerCase(Locale.ROOT).getBytes(StandardCharsets.US_ASCII)
        );
    }

    /** `expected` is what the ERP says the file is; 0 or less means it did not say, and only the hash decides. */
    static boolean sizeMatches(long expected, long actual) {
        return expected <= 0 || expected == actual;
    }

    static String toHex(byte[] bytes) {
        StringBuilder out = new StringBuilder(bytes.length * 2);

        for (byte value : bytes) {
            out.append(String.format(Locale.ROOT, "%02x", value));
        }

        return out.toString();
    }
}
