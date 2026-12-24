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
}
