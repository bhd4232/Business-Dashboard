package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Stock card on the product page (ERP audit 2027-01): the app reads the server's own answer, shaped as
 * tests/Feature/Api/MobileAppInventoryApiTest.php's stock-card test gets it back. The buying price of a
 * product is null for someone without "See product cost price".
 */
class ApiJsonStockCardTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun decodesTheStockCard() {
        val card = json.decodeFromString<StockCard>("""
{
  "ok": true,
  "company_id": 1,
  "company_name": "ZamZam",
  "currency": "BDT",
  "product": {"id": 7, "name": "Solar Fan", "sku": "SF-200", "unit": "pcs", "stock": 18, "reorder_level": 5, "is_low_stock": false},
  "pooled": false,
  "has_balance": true,
  "warehouse_id": null,
  "warehouses": [{"id": 1, "name": "Main Warehouse", "stock": 13}, {"id": 2, "name": "Chittagong", "stock": 5}],
  "movements": [
    {"id": 4, "date": "2027-01-02", "time": "10:15 AM", "type": "transfer", "type_label": "Internal Transfer (shared stock)", "quantity": 5, "balance_after": 18, "warehouse": "Chittagong", "variant": null, "reason": null, "note": null, "damage_source": null, "reference": null, "by": null},
    {"id": 2, "date": "2027-01-02", "time": "10:14 AM", "type": "damage", "type_label": "Damage", "quantity": -2, "balance_after": 18, "warehouse": "Main Warehouse", "variant": null, "reason": "Broken blade", "note": null, "damage_source": "Warehouse damage", "reference": null, "by": "Rahim"}
  ],
  "more": 0
}
        """.trimIndent())

        assertEquals(18, card.product.stock)
        assertTrue(card.hasBalance)
        assertNull(card.warehouseId)
        assertEquals(listOf(13, 5), card.warehouses.map { it.stock })
        assertEquals(-2, card.movements[1].quantity)
        assertEquals(18, card.movements[1].balanceAfter)
        assertEquals("Broken blade", card.movements[1].reason)
        assertEquals("Warehouse damage", card.movements[1].damageSource)
    }

    @Test
    fun aPooledProductHasNoBalance() {
        val card = json.decodeFromString<StockCard>("""
{"ok": true, "company_id": 1, "product": {"id": 7, "name": "Pool item", "stock": 40}, "pooled": true, "has_balance": false,
 "warehouses": [], "movements": [{"id": 1, "date": "2027-01-01", "type": "sale", "type_label": "Sale", "quantity": -1, "balance_after": null}], "more": 12}
        """.trimIndent())

        assertTrue(card.pooled)
        assertFalse(card.hasBalance)
        assertNull(card.movements.single().balanceAfter)
        assertEquals(12, card.more)
    }

    @Test
    fun aHiddenBuyingPriceStaysNull() {
        val detail = json.decodeFromString<ProductDetail>("""
{"company_id": 1, "id": 7, "name": "Solar Fan", "cost_price": null, "can_see_cost_price": false, "sale_price": "1200.00"}
        """.trimIndent())
        assertNull(detail.costPrice)

        val options = json.decodeFromString<ProductCategoriesResponse>("""{"companies": [], "categories": [], "statuses": [], "can_see_cost_price": false}""")
        assertFalse(options.canSeeCostPrice)
        // An older server that does not send the flag keeps asking for the buying price, as before.
        assertTrue(json.decodeFromString<ProductCategoriesResponse>("""{"companies": []}""").canSeeCostPrice)
    }
}
