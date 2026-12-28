package com.zamzamint.ims.data

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** CEO Quotations: payloads are the server's real answers (MobileAppCeoQuotationsTest), names made neutral. */
class ApiJsonCeoQuotationsTest {
    private val json = ApiFactory.json

    @Test
    fun decodesTheQuotationsPage() {
        val page = json.decodeFromString<CeoQuotations>(
            """
{
  "ok": true,
  "company_id": 2,
  "company_name": "Noor Solar",
  "currency": "BDT",
  "companies": [
    {
      "id": 1,
      "name": "Main Company",
      "open_count": 0,
      "can_create": false
    },
    {
      "id": 2,
      "name": "Noor Solar",
      "open_count": 2,
      "can_create": true
    },
    {
      "id": 3,
      "name": "Other Co",
      "open_count": 1,
      "can_create": false
    }
  ],
  "period": "month",
  "from": "2026-12-01",
  "to": "2026-12-26",
  "status": "all",
  "can": {
    "view": true,
    "create": true,
    "orders": true
  },
  "totals": {
    "count": 4,
    "amount": "16500.00",
    "waiting_count": 2,
    "waiting_amount": "4500.00",
    "accepted_count": 0,
    "won_count": 1,
    "won_amount": "10000.00",
    "lost_count": 1,
    "sold_amount": "10000.00",
    "win_percent": 50
  },
  "by_price_type": [
    {
      "key": "retail",
      "label": "Retail",
      "count": 3,
      "amount": "13500.00",
      "won_count": 1,
      "sold_amount": "10000.00"
    },
    {
      "key": "wholesale",
      "label": "Wholesale",
      "count": 1,
      "amount": "3000.00",
      "won_count": 0,
      "sold_amount": "0.00"
    }
  ],
  "by_staff": [
    {
      "id": 2,
      "name": "Sumaiya",
      "count": 3,
      "amount": "15000.00",
      "won_count": 1
    },
    {
      "id": null,
      "name": "Unknown",
      "count": 1,
      "amount": "1500.00",
      "won_count": 0
    }
  ],
  "items": [
    {
      "id": 4,
      "number": "QT-20261226-0004",
      "status": "draft",
      "status_label": "Draft",
      "customer_name": "Lead person",
      "phone": "01811000004",
      "reference": null,
      "price_type": "retail",
      "price_type_label": "Retail",
      "total": "1500.00",
      "created_at": "2026-12-26T11:54:50+06:00",
      "created_on": "26 Dec 2026",
      "valid_until": "05 Jan 2027",
      "created_by": null,
      "order": null
    },
    {
      "id": 3,
      "number": "QT-20261226-0003",
      "status": "rejected",
      "status_label": "Rejected",
      "customer_name": "Salma",
      "phone": "01711000003",
      "reference": null,
      "price_type": "retail",
      "price_type_label": "Retail",
      "total": "2000.00",
      "created_at": "2026-12-26T11:54:50+06:00",
      "created_on": "26 Dec 2026",
      "valid_until": "05 Jan 2027",
      "created_by": "Sumaiya",
      "order": null
    },
    {
      "id": 2,
      "number": "QT-20261226-0002",
      "status": "sent",
      "status_label": "Sent",
      "customer_name": "Rahim Traders",
      "phone": "01711000002",
      "reference": "Engineer Kamal",
      "price_type": "wholesale",
      "price_type_label": "Wholesale",
      "total": "3000.00",
      "created_at": "2026-12-26T11:54:50+06:00",
      "created_on": "26 Dec 2026",
      "valid_until": "05 Jan 2027",
      "created_by": "Sumaiya",
      "order": null
    },
    {
      "id": 1,
      "number": "QT-20261226-0001",
      "status": "won",
      "status_label": "Became a sale",
      "customer_name": "Karim",
      "phone": "01711000001",
      "reference": null,
      "price_type": "retail",
      "price_type_label": "Retail",
      "total": "10000.00",
      "created_at": "2026-12-26T11:54:50+06:00",
      "created_on": "26 Dec 2026",
      "valid_until": "05 Jan 2027",
      "created_by": "Sumaiya",
      "order": {
        "id": 1,
        "number": "Q1-20261226-01",
        "status": "confirmed",
        "total": "10000.00"
      }
    }
  ]
}
            """.trimIndent(),
        )
        assertEquals(2L, page.companyId)
        assertEquals("Noor Solar", page.companyName)
        assertEquals(3, page.companies.size)
        assertEquals(2, page.companies.first { it.id == 2L }.openCount)
        assertTrue(page.can.create)
        assertEquals(4, page.totals.count)
        assertEquals("16500.00", page.totals.amount)
        assertEquals(2, page.totals.waitingCount)
        assertEquals(1, page.totals.wonCount)
        assertEquals("10000.00", page.totals.soldAmount)
        assertEquals(50.0, page.totals.winPercent!!, 0.001)
        assertEquals(2, page.byStaff.size)
        assertNull(page.byStaff[1].id)
        val won = page.items.first { it.status == "won" }
        assertEquals("01711000001", won.phone)
        assertEquals("confirmed", won.order!!.status)
        assertNull(page.items.first { it.status == "draft" }.createdBy)
        val rahim = page.items.first { it.customerName == "Rahim Traders" }
        assertEquals("wholesale", rahim.priceType)
        assertEquals("Engineer Kamal", rahim.reference)
        assertEquals(listOf("retail", "wholesale"), page.byPriceType.map { it.key })
        assertEquals("10000.00", page.byPriceType[0].soldAmount)
        assertTrue(page.companies.first { it.id == 2L }.canCreate)
        assertFalse(page.companies.first { it.id == 1L }.canCreate)
    }

    @Test
    fun decodesOneQuotationAndTheHomeCard() {
        val detail = json.decodeFromString<CeoQuotationDetail>(
            """
{
  "ok": true,
  "company_id": 2,
  "company_name": "Noor Solar",
  "currency": "BDT",
  "can": {
    "view": true,
    "create": true,
    "orders": true
  },
  "id": 2,
  "number": "QT-20261226-0002",
  "status": "sent",
  "status_label": "Sent",
  "customer_name": "Rahim Traders",
  "phone": "01711000002",
  "reference": "Engineer Kamal",
  "price_type": "wholesale",
  "price_type_label": "Wholesale",
  "total": "3000.00",
  "created_at": "2026-12-26T11:54:50+06:00",
  "created_on": "26 Dec 2026",
  "valid_until": "05 Jan 2027",
  "created_by": "Sumaiya",
  "order": null,
  "email": null,
  "customer_company": null,
  "customer_address": null,
  "customer_source": null,
  "customer_source_label": null,
  "required_by": null,
  "payment_terms": null,
  "delivery_terms": null,
  "notes": null,
  "sent_on": "26 Dec 2026",
  "discount": "0.00",
  "subtotal": "3000.00",
  "lines": [
    {
      "id": 2,
      "product": "Solar Panel 200W",
      "sku": "SP-200",
      "model": null,
      "unit": null,
      "variant": null,
      "quantity": 1,
      "unit_price": "3000.00",
      "subtotal": "3000.00"
    }
  ]
}
            """.trimIndent(),
        )
        assertEquals("sent", detail.status)
        assertEquals("Rahim Traders", detail.customerName)
        assertEquals("Engineer Kamal", detail.reference)
        assertEquals("wholesale", detail.priceType)
        assertEquals(1, detail.lines.size)
        assertEquals(1, detail.lines[0].quantity)
        assertEquals("3000.00", detail.lines[0].unitPrice)
        assertNull(detail.order)
        assertNull(detail.paymentTerms)
        assertEquals("26 Dec 2026", detail.sentOn)

        val home = json.decodeFromString<CeoQuotationsHome>("""{"open_count": 2, "month_count": 1, "month_won_count": 0, "month_won_amount": "0.00", "currency": "BDT"}""")
        assertEquals(2, home.openCount)
        assertEquals(1, home.monthCount)
        assertEquals("0.00", home.monthWonAmount)
    }

    @Test
    fun anOlderServerHasNoQuotationsCard() {
        val ceo = json.decodeFromString<CeoHome>("""{"investment_pool": "0.00", "office_pending": 0}""")
        assertNull(ceo.quotations)
    }

    @Test
    fun theDaysChipBecomesTheServerQuery() {
        assertEquals(listOf("period" to "month"), quotationPeriodQuery("month"))
        assertEquals(
            listOf("period" to "range", "from" to "2026-12-01", "to" to "2026-12-26"),
            quotationPeriodQuery("range:2026-12-01:2026-12-26"),
        )
        assertEquals(listOf("period" to "month"), quotationPeriodQuery("range:bad"))
    }

    @Test
    fun samplePagesFollowTheServerRules() {
        val page = CeoQuotationSamples.page(null, "month", "all", "")
        assertEquals(page.items.size, page.totals.count)
        assertEquals(page.totals.count, page.totals.waitingCount + page.totals.acceptedCount + page.totals.wonCount + page.totals.lostCount)
        assertTrue(CeoQuotationSamples.page(null, "month", "won", "").items.all { it.order != null })
        assertEquals(1, CeoQuotationSamples.page(null, "month", "all", "01911000003").items.size)
        assertFalse(CeoQuotationSamples.page(1, "month", "all", "").items.isEmpty())
    }
}
