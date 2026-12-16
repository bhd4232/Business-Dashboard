package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** Owner 2026-12-15: stock pictures from the website, the e-mail company logo and the feed's "Post as" companies. */
class ApiJsonPictureLogoTest {
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun readsTheStockPictureAndShortText() {
        val r = json.decodeFromString<StockRow>(
            """{"company_id": 1, "id": 5, "name": "Gift box", "image_url": "https://zamzamint.com/storage/p/box.webp", "short_description": "A red box"}""",
        )
        assertEquals("https://zamzamint.com/storage/p/box.webp", r.imageUrl)
        assertEquals("A red box", r.shortDescription)
        assertNull(json.decodeFromString<StockRow>("""{"company_id": 1, "id": 6, "name": "Old"}""").imageUrl)
    }

    @Test
    fun readsTheMailboxCompanyLogo() {
        val r = json.decodeFromString<MailboxOption>(
            """{"company_id": 2, "company_name": "ZamZam Gadget", "id": 9, "name": "Sales", "address": "sales@x.com", "company_logo_url": "https://x/logo.png"}""",
        )
        assertEquals("https://x/logo.png", r.companyLogoUrl)
        assertNull(json.decodeFromString<MailboxOption>("""{"company_id": 2, "id": 9, "name": "S", "address": "a@b.c"}""").companyLogoUrl)
    }

    @Test
    fun readsTheFeedCompanies() {
        val r = json.decodeFromString<FeedList>("""{"can_write": true, "companies": [{"id": 1, "name": "ZamZam International", "logo_url": null}], "items": []}""")
        assertEquals(listOf(FeedCompany(1, "ZamZam International", null)), r.companies)
        assertEquals(emptyList<FeedCompany>(), json.decodeFromString<FeedList>("""{"items": []}""").companies)
    }
}
