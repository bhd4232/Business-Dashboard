package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/**
 * "ক্রয় সামারি" (owner 2027-01-02): the app reads the server's answer as
 * tests/Feature/Api/MobileAppPurchaseSummaryTest.php gets it back, and says money the way people say it.
 */
class ApiJsonPurchaseSummaryTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun readsTheMonthGroupsItemsAndCosts() {
        val page = json.decodeFromString<PurchaseSummary>("""
{"ok":true,"investment_pool":"0.00","office_pending":0,"company_id":4,"company_name":"Noor","companies":[{"id":4,"name":"Noor"}],"currency":"BDT",
 "month":"2026-12","months":["2027-01","2026-12"],"total":"3484640.00","goods":"2798400.00","extra":"686240.00",
 "purchase_count":1,"on_the_way":1,"purchases":["PO-1"],
 "groups":[{"key":"c3","name":"Battery","kinds":2,"pieces":440,"goods":"2798400.00","extra":"686240.00","total":"3484640.00","image_url":null,
   "items":[{"name":"Lithium Battery EVE 314 AH","unit":"pcs","quantity":200,"amount":"1584000.00","image_url":null}],
   "costs":[{"label":"C&F","amount":"683740.00"},{"label":"Truck","amount":"2500.00"}]}]}
""")
        assertEquals("2026-12", page.month)
        assertEquals(1, page.onTheWay)
        val g = page.groups.single()
        assertEquals(440, g.pieces)
        assertNull(g.imageUrl)
        assertEquals(200, g.items.single().quantity)
        assertEquals("683740.00", g.costs.first().amount)
    }

    @Test
    fun saysMoneyInLakhAndThousand() {
        val before = AppLanguage.activeTag
        AppLanguage.activeTag = "en"
        try {
            assertEquals("53 lakh 16 thousand taka", Money.words("5316424.00", withTaka = true))
            assertEquals("34 lakh 85 thousand", Money.words("3484640.00"))
            assertEquals("89 thousand", Money.words("89039.00"))
            assertEquals("1 lakh", Money.words("99600.00"))
            assertEquals("2 crore 35 lakh", Money.words("23480000.00"))
            assertEquals("1 crore", Money.words("9960000.00"))
            assertEquals("750", Money.words("750.00"))
            AppLanguage.activeTag = "bn"
            assertEquals("৫৩ লাখ ১৬ হাজার টাকা", Money.words("5316424.00", withTaka = true))
        } finally {
            AppLanguage.activeTag = before
        }
    }

    @Test
    fun the_ceo_home_reads_the_purchase_card_and_works_without_it() {
        val home = json.decodeFromString<CeoHome>(
            """{"ok":true,"investment_pool":"0.00","office_pending":0,"currency":"BDT","purchases":{"month":"2027-01","total":"73000.00","purchase_count":3,"on_the_way":2,"companies":2}}""",
        )
        val card = requireNotNull(home.purchases)
        assertEquals("2027-01", card.month)
        assertEquals("73000.00", card.total)
        assertEquals(3, card.purchaseCount)
        assertEquals(2, card.onTheWay)
        assertEquals(2, card.companies)
        // Someone without cost prices, or an older server: no card.
        assertEquals(null, json.decodeFromString<CeoHome>("""{"ok":true,"investment_pool":"0.00","office_pending":0,"purchases":null}""").purchases)
        assertEquals(null, json.decodeFromString<CeoHome>("""{"ok":true,"investment_pool":"0.00","office_pending":0}""").purchases)
    }
}
