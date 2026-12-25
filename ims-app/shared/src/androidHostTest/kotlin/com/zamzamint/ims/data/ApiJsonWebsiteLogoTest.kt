package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** The Website page's company logo (owner 2026-12-14): `logo_url` from the server, null when the company has none. */
class ApiJsonWebsiteLogoTest {
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun readsEachCompanysLogo() {
        val payload = """
            {"ok": true, "companies": [
              {"company_id": 1, "company_name": "ZamZam International", "logo_url": "https://zamzaminv.app/storage/companies/1/company/logo.webp",
               "currency": "BDT", "sites": [{"type": "store", "domain": "zamzamint.com", "online": true, "reachable": true}],
               "orders_today": 2, "orders_today_amount": "2000.00", "pending_orders": 1, "pending_amount": "1200.00"},
              {"company_id": 2, "company_name": "ZamZam Gadget", "logo_url": null, "currency": "BDT", "sites": []}
            ]}
        """.trimIndent()
        val r = json.decodeFromString<WebsiteResponse>(payload)
        assertEquals("https://zamzaminv.app/storage/companies/1/company/logo.webp", r.companies[0].logoUrl)
        assertNull(r.companies[1].logoUrl)
    }

    @Test
    fun anOlderServerWithoutTheFieldStillWorks() {
        val r = json.decodeFromString<WebsiteResponse>("""{"companies": [{"company_id": 3, "company_name": "Old"}]}""")
        assertNull(r.companies[0].logoUrl)
    }
}
