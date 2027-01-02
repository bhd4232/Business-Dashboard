package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Test
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue

/** Warehouse → Purchasing → Suppliers → one supplier (ERP audit A6 + A9): the server's account, receipts and payments. */
class ApiJsonSupplierAccountTest {
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun the_supplier_account_decodes_with_its_receipts_and_payments() {
        val body = """
            {"ok":true,"company_id":3,"company_name":"Tasneem Trading","currency":"BDT","as_of":"2027-01-02",
             "supplier":{"id":9,"name":"Shahin Khan","company_label":null,"phone":"01700000000"},
             "balance":"7000.00","balance_note":"We still owe the supplier","is_final":true,
             "lines":[{"label":"Value of goods received","value":"12000.00","strong":false},{"label":"Supplier still gets from us","value":"7000.00","strong":true}],
             "products":[{"name":"Love Rose","received":150,"short":5,"damage":2,"sold":0,"outside":0,"taken":0,"stock":143,"value":"12000.00","difference":0}],
             "more_products":0,
             "receipts":[{"id":2,"number":"PR-2","date":"2026-12-20","reference":null,"lines":1,"pieces":50,"short":0,"damage":2,"value":"4000.00","opening":false}],
             "receipts_total":2,
             "payments":[{"id":1,"number":"SP-1","date":"2026-12-21","amount":"5000.00","method":"Cash","reference":null}]}
        """.trimIndent()
        val a = json.decodeFromString<SupplierAccount>(body)
        assertEquals("Shahin Khan", a.supplier.name)
        assertEquals("7000.00", a.balance)
        assertTrue(a.isFinal)
        assertEquals("Supplier still gets from us", a.lines.last().label)
        assertTrue(a.lines.last().strong)
        assertEquals(150, a.products.single().received)
        assertEquals(50, a.receipts.single().pieces)
        assertFalse(a.receipts.single().opening)
        assertEquals(2, a.receiptsTotal)
        assertEquals("5000.00", a.payments.single().amount)
    }

    @Test
    fun the_sample_balance_matches_the_supplier_list() {
        val row = SupplierRow(companyId = 1, id = 7, name = "Ningbo Machinery Co.", balance = "900000.00")
        val a = SupplierAccountSamples.of(row)
        assertEquals("900000.00", a.balance)
        assertEquals("900000.00", a.lines.last().value)
        assertEquals("1400000.00", a.lines.first().value)
    }
}
