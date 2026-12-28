package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import kotlinx.serialization.json.jsonObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Noor Solar quotations (NOOR-SOLAR-PORTAL-PLAN.md §4): the server's JSON as the app reads and sends it. */
class ApiJsonQuotationsTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun signInCarriesTheQuotationCompanies() {
        val user = json.decodeFromString<AppUser>(
            """{"id":5,"name":"Noor Staff","role":"office","portal":"staff","permissions":["quotations.access","quotations.manage"],
               "companies":[{"id":3,"name":"Noor Solar"}],"quotation_companies":[{"id":3,"name":"Noor Solar"}]}""",
        )
        assertEquals(listOf(CompanyRef(3, "Noor Solar")), user.quotationCompanies)
        assertTrue(user.canOpenQuotations)

        // Older servers send no list; a person without the permission never sees the page.
        assertFalse(json.decodeFromString<AppUser>("""{"id":1,"name":"A","role":"office"}""").canOpenQuotations)
        assertFalse(
            json.decodeFromString<AppUser>("""{"id":1,"name":"A","role":"office","quotation_companies":[{"id":3,"name":"Noor Solar"}]}""").canOpenQuotations,
        )
    }

    @Test
    fun decodesTheListAndOneQuotation() {
        val list = json.decodeFromString<PortalQuoteList>(
            """{"ok":true,"company":{"company_id":3,"company_name":"Noor Solar","currency":"BDT"},"companies":[{"id":3,"name":"Noor Solar"}],
               "can_manage":true,"counts":{"all":2,"draft":1,"sent":1,"accepted":0,"rejected":0,"expired":0},
               "items":[{"id":9,"quotation_number":"QT-20261226-0001","status":"draft","status_label":"Draft","price_type":"wholesale",
               "price_type_label":"Wholesale","customer_name":"Rahim Uddin","customer_phone":"01711000111","referred_by":"Karim",
               "total_amount":"269000.00","valid_until":"2027-01-10","created_at":"2026-12-26","items_count":2}]}""",
        )
        assertEquals(3L, list.company.companyId)
        assertTrue(list.canManage)
        assertEquals(2, list.counts["all"])
        assertEquals("wholesale", list.items.single().priceType)
        assertEquals("269000.00", list.items.single().total)

        val detail = json.decodeFromString<QuoteResponse>(
            """{"ok":true,"quotation":{"id":9,"company_id":3,"company_name":"Noor Solar","currency":"BDT","quotation_number":"QT-20261226-0001",
               "status":"sent","status_label":"Sent","price_type":"retail","price_type_label":"Retail","customer_id":4,"customer_name":"Rahim Uddin",
               "customer_phone":"01711000111","customer_email":null,"customer_address":"Uttara","customer_source":"referral","customer_source_label":"Referral",
               "referred_by":"Karim","valid_until":"2027-01-10","created_at":"2026-12-26","required_by":"Within 1 week",
               "payment_terms":"As agreed","delivery_terms":null,"notes":"Roof top","prepared_by":"Noor Staff","is_editable":true,"is_converted":false,
               "items":[{"id":1,"product_id":7,"product_variant_id":null,"name":"Solar panel 550W","model":"LR5-72","unit":"pcs","quantity":20,
               "unit_price":"13000.00","amount":"260000.00"},{"id":2,"product_id":null,"name":"Mounting structure","model":null,"unit":"set",
               "quantity":2,"unit_price":"5000.00","amount":"10000.00"}],"subtotal":"270000.00","discount_amount":"1000.00","total_amount":"269000.00",
               "total_in_words":"Two Lakh Sixty Nine Thousand Taka Only","letterhead":{"name":"Noor Solar","website":"noorsolaren.com"},
               "pdf_path":"/api/v1/app/office/quotations/3/9/pdf"}}""",
        ).quotation
        assertEquals(4L, detail.customerId)
        assertNull(detail.customerEmail)
        assertEquals(2, detail.items.size)
        assertNull(detail.items[1].productId)
        assertEquals("set", detail.items[1].unit)
        assertEquals("1000.00", detail.discount)
        assertEquals("Two Lakh Sixty Nine Thousand Taka Only", detail.totalInWords)
        assertTrue(detail.isEditable)
    }

    @Test
    fun theFormSendsTheServerFieldNamesAndLeavesOutEmptyOnes() {
        val body = QuoteBody(
            customer = QuoteCustomerBody("Rahim Uddin", "01711000111", address = "Uttara"),
            customerSource = "referral",
            priceType = "wholesale",
            referredBy = "Karim",
            status = "draft",
            items = listOf(QuoteLineBody(productId = 7, quantity = 20), QuoteLineBody(name = "Mounting structure", unit = "set", quantity = 2, unitPrice = "5000")),
        )
        val sent = Json.parseToJsonElement(json.encodeToString(QuoteBody.serializer(), body)).jsonObject
        assertEquals("wholesale", sent["price_type"].toString().trim('"'))
        assertEquals("Karim", sent["referred_by"].toString().trim('"'))
        assertFalse(sent.containsKey("customer_id"))
        assertFalse(sent.containsKey("discount_amount"))
        val first = sent["items"].toString()
        assertTrue(first.contains("\"product_id\":7"))
        assertFalse(first.contains("\"unit_price\":null"))
        assertTrue(first.contains("\"unit_price\":\"5000\""))
    }
}
