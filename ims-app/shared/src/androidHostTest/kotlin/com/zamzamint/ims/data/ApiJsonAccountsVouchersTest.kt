package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Accounts Center phase 3: the waiting vouchers as OfficeAccountsVouchersController sends them. */
class ApiJsonAccountsVouchersTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun decodesTheWaitingList() {
        val list = json.decodeFromString<WaitingVouchers>(
            """{"ok":true,"company_id":4,"company_name":"Tasneem Trading","currency":"BDT","count":2,"amount":"25000.00",
               "items":[{"id":7,"number":"CV-0007","type":"credit","type_label":"Credit Voucher","status":"pending","status_label":"Pending",
               "transaction_type":"capital_investment","transaction_type_label":"Capital Investment","amount":"20000.00","account":"Cash box",
               "party":null,"expense_category":null,"purpose":"Capital","remarks":null,"payment_method":"cash","transaction_id":null,
               "submitted_by":"Rahim","verified_by":null,"created_at":"2026-12-27","attachments":1,"rejection_reason":null,
               "reseller_payout":false,"can":{"verify":true,"approve":false,"reject":true}},
               {"id":8,"number":"DV-0008","type":"debit","status":"verified","amount":"5000.00","reseller_payout":true,
               "can":{"verify":false,"approve":false,"reject":true}}]}""",
        )
        assertEquals(4L, list.companyId)
        assertEquals("25000.00", list.amount)
        val credit = list.items[0]
        assertTrue(credit.isCredit)
        assertTrue(credit.isOpen)
        assertEquals(VoucherCan(verify = true, approve = false, reject = true), credit.can)
        assertNull(credit.party)
        assertEquals(1, credit.attachments)
        val payout = list.items[1]
        assertFalse(payout.isCredit)
        assertTrue(payout.resellerPayout)
        assertFalse(payout.can.approve)
    }

    @Test
    fun decodesTheAnswerOfAnAction() {
        val done = json.decodeFromString<VoucherDone>(
            """{"ok":true,"message":"Voucher approved.","voucher":{"id":7,"type":"credit","status":"approved","amount":"20000.00","can":{"verify":false,"approve":false,"reject":false}}}""",
        )
        assertEquals("Voucher approved.", done.message)
        assertFalse(done.voucher.isOpen)
        assertEquals("""{"reason":"Wrong amount"}""", json.encodeToString(VoucherRejectBody.serializer(), VoucherRejectBody("Wrong amount")))
    }
}
