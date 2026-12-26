package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * CEO Accounts Center (owner 2026-12-26): the app reads the server's own answers. Each payload is
 * what tests/Feature/Api/MobileAppAccountsTest.php's money test gets back from the server.
 */
class ApiJsonAccountsTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun decodesTheAccountsCenter() {
        val page = json.decodeFromString<AccountsCenter>("""
{
  "ok": true,
  "company_id": 2,
  "company_name": "Tasneem Trading",
  "currency": "BDT",
  "period": "today",
  "from": "2026-12-26",
  "to": "2026-12-26",
  "money": {
    "total": "78500.00",
    "cash": "38500.00",
    "bank": "40000.00",
    "in": "0.00",
    "out": "21500.00"
  },
  "position": {
    "receivable": "0.00",
    "payable": "30000.00",
    "stock": "0.00",
    "net": "48500.00"
  },
  "profit": "0.00",
  "kinds": [
    {
      "key": "supplier",
      "label": "Paid to suppliers",
      "in": "0.00",
      "out": "20000.00"
    },
    {
      "key": "cost",
      "label": "Costs",
      "in": "0.00",
      "out": "1500.00"
    }
  ],
  "costs": [
    {
      "label": "Truck fare",
      "amount": "1500.00",
      "share_percent": 100
    }
  ],
  "accounts": [
    {
      "id": 8,
      "name": "DBBL",
      "type": "bank",
      "type_label": "Bank",
      "balance": "40000.00"
    },
    {
      "id": 7,
      "name": "Cash box",
      "type": "cash",
      "type_label": "Cash",
      "balance": "38500.00"
    }
  ],
  "attention": {
    "below_zero": [],
    "vouchers": {
      "count": 0,
      "amount": "0.00",
      "oldest_days": null
    },
    "suppliers": {
      "count": 1,
      "amount": "30000.00"
    },
    "customers": {
      "count": 0,
      "amount": "0.00"
    }
  },
  "can": {
    "move": true,
    "pay_supplier": true,
    "cost": true,
    "export": true
  },
  "companies": [
    {
      "id": 2,
      "name": "Tasneem Trading",
      "currency": "BDT",
      "logo_url": null
    }
  ]
}
        """)
        assertEquals("Tasneem Trading", page.companyName)
        assertEquals("78500.00", page.money.total)
        assertEquals("0.00", page.money.moneyIn)
        assertEquals("21500.00", page.money.moneyOut)
        assertEquals("30000.00", page.position.payable)
        assertEquals(listOf("supplier", "cost"), page.kinds.map { it.key })
        assertEquals("20000.00", page.kinds.first().moneyOut)
        assertEquals(100.0, page.costs.single().sharePercent, 0.001)
        assertEquals(listOf("DBBL", "Cash box"), page.accounts.map { it.name })
        assertEquals("Bank", page.accounts.first().typeLabel)
        assertNull(page.attention.vouchers.oldestDays)
        assertEquals(1, page.attention.suppliers.count)
        assertTrue(page.can.paySupplier)
        assertEquals(listOf("Tasneem Trading"), page.companies.map { it.name })
    }

    @Test
    fun decodesOneAccountAndItsLines() {
        val one = json.decodeFromString<AccountPage>("""
{
  "ok": true,
  "company_id": 2,
  "company_name": "Tasneem Trading",
  "currency": "BDT",
  "period": "today",
  "from": "2026-12-26",
  "to": "2026-12-26",
  "account": {
    "id": 7,
    "name": "Cash box",
    "type": "cash",
    "type_label": "Cash",
    "balance": "38500.00"
  },
  "opening": "100000.00",
  "closing": "38500.00",
  "in": "0.00",
  "out": "61500.00",
  "lines": [
    {
      "kind": "cost",
      "label": "Truck fare",
      "detail": null,
      "account": "Cash box",
      "direction": "out",
      "amount": "1500.00",
      "date": "2026-12-26"
    },
    {
      "kind": "move",
      "label": "Moved to DBBL",
      "detail": "Slip 12",
      "account": "Cash box",
      "direction": "out",
      "amount": "60000.00",
      "date": "2026-12-26"
    }
  ],
  "more": 0
}
        """)
        assertEquals("Cash box", one.account.name)
        assertEquals("100000.00", one.opening)
        assertEquals("38500.00", one.closing)
        assertEquals("61500.00", one.moneyOut)
        assertEquals(listOf("cost", "move"), one.lines.map { it.kind })
        assertNull(one.lines.first().detail)
        assertEquals("out", one.lines.last().direction)
    }

    @Test
    fun decodesTheFormListsAndTheHomeCard() {
        val opts = json.decodeFromString<AccountsOptions>("""
{
  "ok": true,
  "company_id": 2,
  "currency": "BDT",
  "today": "2026-12-26",
  "accounts": [
    {
      "id": 7,
      "name": "Cash box",
      "type": "cash",
      "type_label": "Cash",
      "balance": "38500.00"
    },
    {
      "id": 8,
      "name": "DBBL",
      "type": "bank",
      "type_label": "Bank",
      "balance": "40000.00"
    }
  ],
  "suppliers": [
    {
      "id": 1,
      "label": "Hengli — owed ৳ 30,000"
    }
  ],
  "cost_categories": [
    {
      "id": 1,
      "name": "Truck fare"
    }
  ],
  "can": {
    "move": true,
    "pay_supplier": true,
    "cost": true,
    "export": true
  }
}
        """)
        assertEquals("2026-12-26", opts.today)
        assertEquals(2, opts.accounts.size)
        assertEquals(1L, opts.suppliers.single().id)
        assertEquals("Truck fare", opts.costCategories.single().name)

        val card = json.decodeFromString<AccountsCard>("""
{
  "companies": 1,
  "total": "78500.00",
  "in_today": "0.00",
  "out_today": "21500.00"
}
        """)
        assertEquals("78500.00", card.total)
        assertEquals("21500.00", card.outToday)
        // A CEO home without the card (no accounts permission) still reads.
        assertNull(json.decodeFromString<CeoHome>("""{"investment_pool": "0.00", "office_pending": 0, "accounts": null}""").accounts)
    }
}
