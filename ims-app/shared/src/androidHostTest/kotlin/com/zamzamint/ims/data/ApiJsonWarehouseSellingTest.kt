package com.zamzamint.ims.data

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Warehouse → Selling (owner 2026-12-24): the app reads the server's answers as they are sent. */
class ApiJsonWarehouseSellingTest {
    private val json = ApiFactory.json

    @Test
    fun decodesTheSellingCenter() {
        val center = json.decodeFromString<SellingCenter>(
            """
            {
              "ok": true,
              "company_id": 1,
              "company_name": "Tasnim Net Industry",
              "currency": "BDT",
              "period": "range",
              "from": "2026-12-01",
              "to": "2026-12-24",
              "totals": {"sales": "5500.00", "orders": 3, "paid": "1500.00", "due": "4000.00", "average": "1833.33"},
              "sources": [
                {"key": "admin:0", "source": "admin", "storefront_setting_id": null, "label": "Admin", "site": null, "orders": 2, "sales": "4500.00", "share_percent": 81.8},
                {"key": "storefront:7", "source": "storefront", "storefront_setting_id": 7, "label": "Storefront", "site": "shop.example", "orders": 1, "sales": "1000.00", "share_percent": 18.2}
              ],
              "trend": {"unit": "day", "points": [{"date": "2026-12-23", "sales": "0.00", "orders": 0}, {"date": "2026-12-24", "sales": "5500.00", "orders": 3}]},
              "products": [{"product_id": 9, "name": "Fan", "image_url": null, "quantity": 3, "revenue": "4500.00"}],
              "stages": {"waiting": 1, "confirmed": 1, "processing": 0, "shipping": 0},
              "can": {"orders": true, "customers": true, "create_order": false}
            }
            """.trimIndent(),
        )
        assertEquals("5500.00", center.totals.sales)
        assertEquals(2, center.sources.size)
        assertNull(center.sources.first().storefrontSettingId)
        assertEquals(7L, center.sources[1].storefrontSettingId)
        assertEquals(18.2, center.sources[1].sharePercent, 0.001)
        assertEquals(2, center.trend.points.size)
        assertEquals(3, center.products.first().quantity)
        assertEquals(1, center.stages?.waiting)
        assertTrue(center.can.orders)
        assertFalse(center.can.createOrder)

        // Someone with the reports but not the orders: no stages.
        val figuresOnly = json.decodeFromString<SellingCenter>("""{"ok": true, "company_id": 1, "stages": null, "can": {"orders": false}}""")
        assertNull(figuresOnly.stages)
        assertFalse(figuresOnly.can.orders)
    }

    @Test
    fun decodesTheSellingDoorAndNarrowedOrders() {
        val home = json.decodeFromString<WarehouseHome>(
            """{"ok": true, "can_selling": true, "can_orders": false, "selling": {"currency": "BDT", "sales_today": "4000.00", "orders_today": 2, "waiting": 1}}""",
        )
        assertTrue(home.canSelling)
        assertFalse(home.canOrders)
        assertEquals("4000.00", home.selling?.salesToday)
        assertEquals(2, home.selling?.ordersToday)

        val list = json.decodeFromString<OrderList>(
            """
            {"ok": true, "counts": {"all": 1, "waiting": 0, "confirmed": 1, "processing": 0, "shipping": 0, "completed": 0}, "items": [],
             "narrowed": {"source": "storefront", "source_label": "Storefront", "site": "shop.example", "from": "2026-12-24", "to": "2026-12-24", "counted": true}}
            """.trimIndent(),
        )
        assertEquals("Storefront", list.narrowed?.sourceLabel)
        assertTrue(list.narrowed?.counted == true)
        assertNull(json.decodeFromString<OrderList>("""{"ok": true, "counts": {"all": 0}, "items": [], "narrowed": null}""").narrowed)
    }

    @Test
    fun sampleSellingAddsUp() {
        val sample = SampleData.warehouseSelling(1, "week")
        assertEquals(sample.sources.sumOf { it.orders }, sample.totals.orders)
        assertEquals(7, sample.trend.points.size)
        assertEquals(100.0, sample.sources.sumOf { it.sharePercent }, 0.001)
    }

    @Test
    fun decodesProfitCollectedTheDaysBeforeAndLostOrders() {
        val center = json.decodeFromString<SellingCenter>(
            """
            {"ok": true, "company_id": 1, "company_name": "Alpha", "currency": "BDT", "period": "today", "from": "2026-12-24", "to": "2026-12-24",
             "totals": {"sales": "4000.00", "orders": 2, "paid": "0.00", "due": "4000.00", "average": "2000.00", "profit": "2470.00", "margin_percent": 61.8, "collected": "700.00"},
             "previous": {"from": "2026-12-23", "to": "2026-12-23", "sales": "1500.00", "change_percent": 166.7},
             "cancelled": {"orders": 1, "amount": "1500.00"}, "returned": {"orders": 1, "amount": "2000.00"},
             "customer_due": {"total": "900.00", "count": 1},
             "sources": [], "trend": {"unit": "day", "points": []},
             "products": [{"product_id": 7, "name": "Fan", "sku": "FA-1", "image_url": null, "quantity": 2, "orders": 1, "revenue": "3000.00", "profit": "2000.00", "sold": true}],
             "customers": [{"customer_id": 3, "name": "Rahim", "phone": "017", "orders": 1, "sales": "3000.00", "due": "900.00"}],
             "resellers": [{"id": 11, "name": "Owner Shop", "orders": 1, "cancelled": 0, "returned": 0, "sales": "3000.00", "profit": "600.00", "payable": "0.00"}],
             "stages": null,
             "can": {"orders": true, "customers": true, "create_order": true, "export": true, "resellers": true}}
            """.trimIndent(),
        )
        assertEquals("2470.00", center.totals.profit)
        assertEquals(61.8, center.totals.marginPercent ?: 0.0, 0.001)
        assertEquals("700.00", center.totals.collected)
        assertEquals(166.7, center.previous.changePercent ?: 0.0, 0.001)
        assertEquals(1, center.cancelled.orders)
        assertEquals("2000.00", center.returned.amount)
        assertEquals(1, center.customerDue.count)
        assertEquals("2000.00", center.products.first().profit)
        assertTrue(center.products.first().sold)
        assertEquals(3L, center.customers.first().customerId)
        assertEquals("600.00", center.resellers?.first()?.profit)
        assertTrue(center.can.export)

        // Nothing sold before, and no resellers for this person.
        val bare = json.decodeFromString<SellingCenter>("""{"ok": true, "company_id": 1, "previous": {"from": "", "to": "", "sales": "0.00", "change_percent": null}, "resellers": null}""")
        assertNull(bare.previous.changePercent)
        assertNull(bare.resellers)
        assertFalse(bare.can.export)
    }

    @Test
    fun decodesOneProductTheProductListAndTheDues() {
        val detail = json.decodeFromString<SellingProductDetail>(
            """
            {"ok": true, "company_id": 1, "currency": "BDT", "period": "today", "from": "2026-12-24", "to": "2026-12-24",
             "product": {"product_id": 5, "name": "Rice Cooker", "sku": "RC-1", "image_url": null, "stock": 97, "last_sold": "2026-12-24"},
             "totals": {"quantity": 3, "orders": 2, "revenue": "3900.00", "cost": "1500.00", "profit": "2400.00", "average_price": "1300.00", "lowest_price": "1200.00", "highest_price": "1500.00"},
             "sources": [{"key": "admin:0", "source": "admin", "storefront_setting_id": null, "label": "Admin", "site": null, "quantity": 3, "revenue": "3900.00", "share_percent": 100.0}],
             "trend": {"unit": "day", "points": [{"date": "2026-12-24", "sales": "3900.00", "orders": 2, "quantity": 3}]},
             "recent": [{"company_id": 1, "order_id": 9, "order_number": "ORD-9", "order_date": "2026-12-24", "customer_name": "Karim", "quantity": 1, "unit_price": "1500.00", "total": "1500.00"}],
             "can": {"orders": true}}
            """.trimIndent(),
        )
        assertEquals("Rice Cooker", detail.product.name)
        assertEquals("2026-12-24", detail.product.lastSold)
        assertEquals("1200.00", detail.totals.lowestPrice)
        assertEquals(3, detail.sources.first().quantity)
        assertEquals(3, detail.trend.points.first().quantity)
        assertEquals(9L, detail.recent.first().orderId)

        val list = json.decodeFromString<SellingProductList>(
            """{"ok": true, "company_id": 1, "items": [{"product_id": 8, "name": "Kettle", "sku": "KE-1", "image_url": null, "quantity": 0, "orders": 0, "revenue": "0.00", "profit": "0.00", "sold": false}]}""",
        )
        assertFalse(list.items.first().sold)

        val dues = json.decodeFromString<SellingDues>(
            """{"ok": true, "company_id": 1, "currency": "BDT", "total": "900.00", "count": 1, "items": [{"company_id": 1, "customer_id": 3, "name": "Rahim", "phone": null, "due": "900.00"}], "can": {"customers": true, "export": true}}""",
        )
        assertEquals("900.00", dues.items.first().due)
        assertTrue(dues.can.customers)

        val counts = json.decodeFromString<OrderList>("""{"ok": true, "counts": {"all": 3, "cancelled": 1, "returned": 2}, "items": []}""").counts
        assertEquals(1, counts.cancelled)
        assertEquals(2, counts.returned)
    }

    @Test
    fun sampleProductsFindOneThatDidNotSell() {
        val all = SampleData.warehouseSellingProducts(1, "today", "")
        assertTrue(all.items.all { it.sold })
        val kettle = SampleData.warehouseSellingProducts(1, "today", "kett")
        assertEquals(1, kettle.items.size)
        assertFalse(kettle.items.first().sold)
        val detail = SampleData.warehouseSellingProduct(1, 1, "week")
        assertEquals("Solar Panel 200W", detail.product.name)
        assertEquals(100.0, detail.sources.sumOf { it.sharePercent }, 0.001)
    }

    @Test
    fun decodesWhatWantsALookTheSortAndOneProductAgainstTheDaysBefore() {
        val center = json.decodeFromString<SellingCenter>(
            """
            {"ok": true, "company_id": 1, "attention": {
              "loss": [{"product_id": 4, "name": "Lamp", "sku": null, "image_url": null, "quantity": 3, "revenue": "1200.00", "profit": "-300.00", "stock": 97, "reorder_level": 100}],
              "low_stock": [{"product_id": 4, "name": "Lamp", "sku": null, "image_url": null, "quantity": 3, "revenue": "1200.00", "profit": "-300.00", "stock": 97, "reorder_level": 100}]}}
            """.trimIndent(),
        )
        assertEquals("-300.00", center.attention.loss.first().profit)
        assertEquals(100, center.attention.lowStock.first().reorderLevel)
        assertTrue(json.decodeFromString<SellingCenter>("""{"ok": true, "company_id": 1}""").attention.loss.isEmpty())

        assertEquals("profit", json.decodeFromString<SellingProductList>("""{"ok": true, "sort": "profit", "items": []}""").sort)

        val detail = json.decodeFromString<SellingProductDetail>(
            """
            {"ok": true, "company_id": 1, "product": {"product_id": 4, "name": "Lamp", "stock": 97, "reorder_level": 100, "low_stock": true, "last_sold": null},
             "previous": {"from": "2026-12-23", "to": "2026-12-23", "quantity": 1, "revenue": "1500.00", "change_percent": 100}}
            """.trimIndent(),
        )
        assertTrue(detail.product.lowStock)
        assertEquals(100.0, detail.previous.changePercent ?: 0.0, 0.001)
        assertEquals(1, detail.previous.quantity)
    }

    @Test
    fun sampleProductsSortByProfit() {
        val byProfit = SampleData.warehouseSellingProducts(1, "today", "", "profit").items
        assertEquals(byProfit.sortedByDescending { it.profit?.toDouble() ?: 0.0 }, byProfit)
        assertTrue(SampleData.warehouseSelling(1, "today").attention.loss.isNotEmpty())
    }

    @Test
    fun withoutCostPricesProfitAndCostComeAsNothing() {
        // Someone without "see cost price" (the web's rule): profit, margin, cost and the loss list are left out.
        val center = json.decodeFromString<SellingCenter>(
            """
            {"ok": true, "company_id": 1, "currency": "BDT", "period": "today", "from": "2026-12-24", "to": "2026-12-24",
             "totals": {"sales": "4000.00", "orders": 2, "paid": "0.00", "due": "4000.00", "average": "2000.00", "profit": null, "margin_percent": null, "collected": "0.00"},
             "products": [{"product_id": 1, "name": "Rice Cooker", "quantity": 2, "orders": 2, "revenue": "4000.00", "profit": null, "sold": true}],
             "attention": {"loss": [], "low_stock": []},
             "can": {"orders": true, "export": true, "cost_price": false}}
            """.trimIndent(),
        )
        assertNull(center.totals.profit)
        assertNull(center.totals.marginPercent)
        assertNull(center.products.first().profit)
        assertFalse(center.can.costPrice)
        val product = json.decodeFromString<SellingProductTotals>("""{"quantity": 2, "revenue": "4000.00", "cost": null, "profit": null}""")
        assertNull(product.cost)
        assertNull(product.profit)
        val accounts = json.decodeFromString<AccountsCan>("""{"export": true, "cost_price": false}""")
        assertFalse(accounts.costPrice)
    }
}
