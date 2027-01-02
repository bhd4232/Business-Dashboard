package com.zamzamint.ims.data

import kotlinx.serialization.encodeToString
import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * "Money came in" (ERP audit A3): the app reads the server's answers as
 * tests/Feature/Api/MobileAppAccountsVouchersTest.php gets them back, and sends the body the server validates.
 */
class ApiJsonMoneyInTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun readsTheOptionsPermissionAndConfirmationWays() {
        val opts = json.decodeFromString<AccountsOptions>("""
{"ok":true,"company_id":3,"currency":"BDT","today":"2027-01-02","accounts":[],"suppliers":[],"cost_categories":[],
 "confirmation_sources":[{"key":"telegram","label":"Telegram"},{"key":"whatsapp","label":"WhatsApp"}],
 "can":{"move":false,"pay_supplier":false,"cost":false,"money_in":true,"export":false,"cost_price":false}}
""")
        assertTrue(opts.can.moneyIn)
        assertEquals("whatsapp", opts.confirmationSources[1].key)
        // An older server without the key: no button.
        assertFalse(json.decodeFromString<AccountsCan>("""{"move":true}""").moneyIn)
    }

    @Test
    fun readsCustomersInvoicesAndTheSavedVoucher() {
        val customers = json.decodeFromString<MoneyInCustomers>("""{"ok":true,"items":[{"id":7,"name":"Rahim Store","phone":null}]}""")
        assertEquals("Rahim Store", customers.items.single().name)
        val invoices = json.decodeFromString<MoneyInInvoices>("""{"ok":true,"items":[{"id":12,"number":"ZZ-1012","date":"2027-01-01","total":"18500.00","due":"8500.00"}]}""")
        assertEquals("8500.00", invoices.items.single().due)
        val done = json.decodeFromString<VoucherDone>("""
{"ok":true,"message":"Saved.","voucher":{"id":5,"number":"CV-0001","type":"credit","type_label":"Credit Voucher","status":"pending","status_label":"Pending",
 "transaction_type":"customer_payment","amount":"3000.00","account":"Cash box","party":"Rahim Store","attachments":0,"reseller_payout":false,
 "can":{"verify":false,"approve":false,"reject":false}}}
""")
        assertEquals("pending", done.voucher.status)
    }

    @Test
    fun sendsTheBodyTheServerValidates() {
        val body = json.encodeToString(MoneyInBody(accountId = 4, amount = "3000", customerId = 7, orderIds = listOf(12, 9), confirmationSource = "whatsapp"))
        assertTrue(body.contains("\"account_id\":4"))
        assertTrue(body.contains("\"order_ids\":[12,9]"))
        assertTrue(body.contains("\"confirmation_source\":\"whatsapp\""))
        assertFalse(body.contains("transaction_id"))
    }
}
