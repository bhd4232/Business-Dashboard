package com.zamzamint.erp;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class AttachmentDownloadsTest {

    private static final String SERVER = "https://app.zamzamint.com/admin/crm/email";

    @Test
    public void allowsAFileFromTheAppServerOverHttps() {
        assertTrue(AttachmentDownloads.isAllowedUrl("https://app.zamzamint.com/admin/email-attachments/5/download", SERVER));
        assertTrue(AttachmentDownloads.isAllowedUrl("https://APP.zamzamint.com/admin/email-attachments/5/download", SERVER));
    }

    @Test
    public void refusesAnotherHost() {
        assertFalse(AttachmentDownloads.isAllowedUrl("https://evil.example.com/a.pdf", SERVER));
        assertFalse(AttachmentDownloads.isAllowedUrl("https://app.zamzamint.com.evil.example.com/a.pdf", SERVER));
        assertFalse(AttachmentDownloads.isAllowedUrl("https://evil.example.com@x.example.net/a.pdf", SERVER));
    }

    @Test
    public void refusesPlainHttpAndOtherSchemes() {
        assertFalse(AttachmentDownloads.isAllowedUrl("http://app.zamzamint.com/admin/email-attachments/5/download", SERVER));
        assertFalse(AttachmentDownloads.isAllowedUrl("blob:https://app.zamzamint.com/1234", SERVER));
        assertFalse(AttachmentDownloads.isAllowedUrl("data:text/plain;base64,AAAA", SERVER));
        assertFalse(AttachmentDownloads.isAllowedUrl("file:///sdcard/a.pdf", SERVER));
    }

    @Test
    public void refusesBrokenInput() {
        assertFalse(AttachmentDownloads.isAllowedUrl(null, SERVER));
        assertFalse(AttachmentDownloads.isAllowedUrl("https://app.zamzamint.com/a b", SERVER));
        assertFalse(AttachmentDownloads.isAllowedUrl("https://app.zamzamint.com/a.pdf", null));
    }

    @Test
    public void opensDocumentsByTheirEndingAndNeverAnAppOrAWebPage() {
        assertEquals("application/pdf", AttachmentDownloads.openableType("Invoice.PDF"));
        assertEquals("application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", AttachmentDownloads.openableType("price.xlsx"));
        assertNull(AttachmentDownloads.openableType("update.apk"));
        assertNull(AttachmentDownloads.openableType("offer.html"));
        assertNull(AttachmentDownloads.openableType("noending"));
        assertNull(AttachmentDownloads.openableType(null));
    }

    @Test
    public void keepsAnOrdinaryFileName() {
        assertEquals("Invoice 2026-11.pdf", AttachmentDownloads.safeFileName("Invoice 2026-11.pdf"));
    }

    @Test
    public void removesPathPartsAndForbiddenCharacters() {
        assertEquals("_.._etc_passwd", AttachmentDownloads.safeFileName("../../etc/passwd"));
        assertEquals("a_b_c.txt", AttachmentDownloads.safeFileName("a:b*c.txt"));
    }

    @Test
    public void neverReturnsAnEmptyOrHiddenName() {
        assertEquals("attachment", AttachmentDownloads.safeFileName(null));
        assertEquals("attachment", AttachmentDownloads.safeFileName("   "));
        assertEquals("env", AttachmentDownloads.safeFileName(".env"));
    }
}
