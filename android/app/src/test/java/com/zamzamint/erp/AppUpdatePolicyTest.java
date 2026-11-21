package com.zamzamint.erp;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class AppUpdatePolicyTest {

    private static final String SERVER = "https://app.zamzamint.com";
    private static final String GOOD = "https://app.zamzamint.com/android-app/download/5?expires=1&signature=abc";

    @Test
    public void acceptsTheSignedLinkOfTheErpTheAppPointsAt() {
        assertTrue(AppUpdatePolicy.isAllowedDownloadUrl(GOOD, SERVER));
        assertTrue(AppUpdatePolicy.isAllowedDownloadUrl("https://APP.zamzamint.com/android-app/download/5?signature=x", SERVER));
        assertTrue(AppUpdatePolicy.isAllowedDownloadUrl("https://app.zamzamint.com:443/android-app/download/5", SERVER));
    }

    @Test
    public void refusesAnotherHostOrPortOrScheme() {
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("https://evil.example/android-app/download/5?signature=x", SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("https://app.zamzamint.com.evil.example/android-app/download/5", SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("https://app.zamzamint.com:8443/android-app/download/5", SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("http://app.zamzamint.com/android-app/download/5", SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("ftp://app.zamzamint.com/android-app/download/5", SERVER));
    }

    @Test
    public void refusesCredentialsAndOtherPaths() {
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("https://user:pass@app.zamzamint.com/android-app/download/5", SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("https://app.zamzamint.com@evil.example/android-app/download/5", SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("https://app.zamzamint.com/admin/android-app", SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("https://app.zamzamint.com/android-app/download/../../etc/passwd", SERVER));
    }

    @Test
    public void refusesMissingOrBrokenValues() {
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl(null, SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl(GOOD, null));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("not a url", SERVER));
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl("", SERVER));
        // An app that is not pointed at an https ERP never downloads anything.
        assertFalse(AppUpdatePolicy.isAllowedDownloadUrl(GOOD, "http://app.zamzamint.com"));
    }

    @Test
    public void onlyAHigherVersionCodeIsAnUpdate() {
        assertTrue(AppUpdatePolicy.isNewer(409, 410));
        assertFalse(AppUpdatePolicy.isNewer(409, 409));
        assertFalse(AppUpdatePolicy.isNewer(409, 408));
    }

    @Test
    public void aDigestIs64HexCharacters() {
        assertTrue(AppUpdatePolicy.isValidSha256("a".repeat(64)));
        assertTrue(AppUpdatePolicy.isValidSha256("0123456789abcdefABCDEF0123456789abcdefABCDEF0123456789abcdefABCD"));
        assertFalse(AppUpdatePolicy.isValidSha256("a".repeat(63)));
        assertFalse(AppUpdatePolicy.isValidSha256("g".repeat(64)));
        assertFalse(AppUpdatePolicy.isValidSha256(null));
    }

    @Test
    public void digestsAreComparedWithoutRegardToCase() {
        String lower = "ab".repeat(32);
        String upper = "AB".repeat(32);

        assertTrue(AppUpdatePolicy.sameSha256(lower, upper));
        assertFalse(AppUpdatePolicy.sameSha256(lower, "cd".repeat(32)));
        assertFalse(AppUpdatePolicy.sameSha256(lower, "xyz"));
        assertFalse(AppUpdatePolicy.sameSha256(null, lower));
    }

    @Test
    public void theSizeIsCheckedOnlyWhenTheErpSaidWhatItIs() {
        assertTrue(AppUpdatePolicy.sizeMatches(4_700_000L, 4_700_000L));
        assertFalse(AppUpdatePolicy.sizeMatches(4_700_000L, 4_699_999L));
        assertTrue(AppUpdatePolicy.sizeMatches(0, 123));
        assertTrue(AppUpdatePolicy.sizeMatches(-1, 123));
    }

    @Test
    public void hexIsLowerCaseAndZeroPadded() {
        assertEquals("000fff10", AppUpdatePolicy.toHex(new byte[] {0x00, 0x0f, (byte) 0xff, 0x10}));
    }
}
