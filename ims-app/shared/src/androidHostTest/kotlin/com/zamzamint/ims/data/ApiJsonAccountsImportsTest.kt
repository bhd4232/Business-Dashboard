package com.zamzamint.ims.data

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Accounts → Import money: payloads are the server's real answers (MobileAppAccountsImportsTest). */
class ApiJsonAccountsImportsTest {
    private val json = ApiFactory.json

    @Test
    fun decodesTheImportList() {
        val list = json.decodeFromString<ImportMoneyList>(
            """
{
  "ok": true,
  "company_id": 2,
  "company_name": "Tasneem",
  "currency": "BDT",
  "companies": [
    {
      "id": 1,
      "name": "Main Company"
    },
    {
      "id": 2,
      "name": "Tasneem"
    }
  ],
  "filter": "open",
  "can": {
    "cost_price": true
  },
  "totals": {
    "open_count": 1,
    "open_total": "105000.00",
    "paid": "30000.00",
    "due": "75000.00",
    "due_count": 1
  },
  "items": [
    {
      "id": 1,
      "number": "PO-2026-041",
      "supplier": "Ningbo Machinery Co.",
      "date": "01 Dec 2026",
      "status": "chittagong_arrived",
      "status_label": "Chittagong arrived",
      "lc_stage_label": "On vessel",
      "total": "105000.00",
      "paid": "30000.00",
      "due": "75000.00"
    }
  ]
}
            """.trimIndent(),
        )
        assertEquals(2L, list.companyId)
        assertEquals("open", list.filter)
        assertTrue(list.can.costPrice)
        assertEquals(1, list.totals.openCount)
        assertEquals("105000.00", list.totals.openTotal)
        assertEquals("75000.00", list.totals.due)
        assertEquals("PO-2026-041", list.items[0].number)
        assertEquals("On vessel", list.items[0].lcStageLabel)
    }

    @Test
    fun decodesOneImport() {
        val d = json.decodeFromString<ImportMoneyDetail>(
            """
{
  "ok": true,
  "company_id": 2,
  "company_name": "Tasneem",
  "currency": "BDT",
  "can": {
    "cost_price": true
  },
  "id": 1,
  "number": "PO-2026-041",
  "supplier": "Ningbo Machinery Co.",
  "date": "01 Dec 2026",
  "status": "chittagong_arrived",
  "status_label": "Chittagong arrived",
  "lc_stage_label": "On vessel",
  "total": "105000.00",
  "paid": "30000.00",
  "due": "75000.00",
  "payment_method": null,
  "money": {
    "subtotal": "100000.00",
    "discount": "0.00",
    "vat": "0.00",
    "total": "105000.00",
    "paid": "30000.00",
    "due": "75000.00"
  },
  "costs": [
    {
      "label": "Duty",
      "amount": "5000.00"
    }
  ],
  "costs_total": "5000.00",
  "landed_total": "105000.00",
  "lc": {
    "id": 1,
    "stage": "on_vessel",
    "stage_label": "On vessel",
    "rate": 120,
    "goods_usd": "1000.00",
    "goods_bdt": "120000.00",
    "lines": [
      {
        "label": "Customs duty, AIT, ATV, RD",
        "paid_by": "C&F agent",
        "amount": "8000.00",
        "paid_on": ""
      }
    ],
    "costs": "8000.00",
    "total": "128000.00",
    "per_unit": "12800.00",
    "applied": false
  },
  "items": [
    {
      "id": 1,
      "product": "Circular Knitting Machine",
      "quantity": 10,
      "unit_cost": "10000.00",
      "landed_unit_cost": "10500.00",
      "lc_landed_unit": "12800.00",
      "selling_price": "25000.00"
    }
  ]
}
            """.trimIndent(),
        )
        assertEquals("100000.00", d.money.subtotal)
        assertEquals("105000.00", d.money.total)
        assertEquals("75000.00", d.money.due)
        assertEquals("Duty", d.costs[0].label)
        assertEquals(120.0, d.lc!!.rate!!, 0.001)
        assertEquals("12800.00", d.lc.perUnit)
        assertFalse(d.lc.applied)
        assertEquals("C&F agent", d.lc.lines[0].paidBy)
        assertEquals("10500.00", d.items[0].landedUnitCost)
        assertEquals("25000.00", d.items[0].sellingPrice)
    }

    @Test
    fun costFiguresMayBeMissing() {
        val d = json.decodeFromString<ImportMoneyDetail>(
            """{"company_id": 2, "company_name": "T", "id": 1, "number": "PO-1", "can": {"cost_price": false},
               "lc": {"id": 1, "per_unit": null}, "items": [{"id": 1, "product": "X", "quantity": 2, "unit_cost": null, "selling_price": "10.00"}]}""",
        )
        assertFalse(d.can.costPrice)
        assertNull(d.lc!!.perUnit)
        assertNull(d.items[0].unitCost)
        assertNull(d.items[0].landedUnitCost)
    }

    @Test
    fun samplePagesAddUp() {
        val open = ImportMoneySamples.list(null, "open")
        assertEquals(open.items.size, open.totals.openCount)
        assertTrue(ImportMoneySamples.list(null, "due").items.all { it.due.toDouble() > 0 })
        assertEquals(3, ImportMoneySamples.list(null, "all").items.size)
        assertTrue(ImportMoneySamples.list(2, "all").items.isEmpty())
    }
}
