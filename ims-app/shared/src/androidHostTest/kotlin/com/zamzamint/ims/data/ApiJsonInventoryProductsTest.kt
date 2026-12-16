package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ApiJsonInventoryProductsTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun decodesStockListAndStockRowMatchingServerPayload() {
        val payload = """
            {
              "ok": true,
              "in_stock_count": 40,
              "low_stock_count": 3,
              "can_update": true,
              "warehouses": [
                {"company_id": 1, "id": 1, "name": "Main Warehouse"},
                {"company_id": 1, "id": 2, "name": "Chittagong"}
              ],
              "damage_sources": [
                {"key": "other", "label": "Warehouse damage"},
                {"key": "shipment", "label": "Shipment damage"}
              ],
              "items": [
                {
                  "company_id": 1,
                  "company_name": "ZamZam International",
                  "currency": "BDT",
                  "id": 5,
                  "name": "Solar Table Fan",
                  "sku": "SF-001",
                  "stock": 25,
                  "reorder_level": 10,
                  "is_low_stock": false,
                  "price": "1800.00",
                  "can_update": true
                },
                {
                  "company_id": 1,
                  "company_name": "ZamZam International",
                  "currency": "BDT",
                  "id": 6,
                  "name": "Mini Quran Lamp",
                  "stock": 2,
                  "reorder_level": 10,
                  "is_low_stock": true,
                  "price": "750.00",
                  "can_update": false
                }
              ]
            }
        """.trimIndent()

        val list = json.decodeFromString<StockList>(payload)

        assertEquals(40, list.inStockCount)
        assertEquals(3, list.lowStockCount)
        assertTrue(list.canUpdate)
        assertEquals(2, list.warehouses.size)
        assertEquals(2, list.damageSources.size)
        assertEquals(2, list.items.size)

        val first = list.items[0]
        assertEquals("SF-001", first.sku)
        assertEquals("1800.00", first.price)
        assertFalse(first.isLowStock)

        val second = list.items[1]
        assertNull(second.sku)
        assertTrue(second.isLowStock)
        assertEquals("750.00", second.price)
    }

    @Test
    fun decodesPurchaseRowAndPurchaseDetailMatchingServerPayload() {
        val rowPayload = """
            {
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 11,
              "purchase_number": "PUR-2026-0011",
              "supplier_name": "Shenzhen Solar Co.",
              "purchase_date": "2026-11-25",
              "status": "in_transit_to_warehouse",
              "status_label": "On the way to warehouse",
              "in_transit": true,
              "items_count": 3,
              "total_amount": "450000.00",
              "due_amount": "150000.00",
              "unknown_extra": 99
            }
        """.trimIndent()

        val detailPayload = """
            {
              "ok": true,
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 11,
              "purchase_number": "PUR-2026-0011",
              "purchase_date": "2026-11-25",
              "supplier_name": "Shenzhen Solar Co.",
              "supplier_phone": null,
              "warehouse_name": "Main Warehouse",
              "status": "in_transit_to_warehouse",
              "status_label": "On the way to warehouse",
              "total_amount": "450000.00",
              "paid_amount": "300000.00",
              "due_amount": "150000.00",
              "can_update": true,
              "allowed_transitions": [
                {"key": "warehouse_unloaded", "label": "Warehouse unloaded"}
              ],
              "flow": [
                {"key": "china_purchased", "label": "China purchased", "done": true},
                {"key": "received", "label": "Received", "done": false}
              ],
              "items": [
                {"id": 1, "name": "Solar Table Fan", "quantity": 200, "unit_cost": "950.00"}
              ],
              "shipments": [
                {
                  "id": 4,
                  "tracking_number": "CONT-8891",
                  "carrier": "Sea Cargo",
                  "status": "in_transit",
                  "estimated_arrival": "2026-12-10"
                }
              ]
            }
        """.trimIndent()

        val row = json.decodeFromString<PurchaseRow>(rowPayload)
        assertEquals(11L, row.id)
        assertTrue(row.inTransit)
        assertEquals("450000.00", row.totalAmount)
        assertEquals("150000.00", row.dueAmount)

        val detail = json.decodeFromString<PurchaseDetail>(detailPayload)
        assertNull(detail.supplierPhone)
        assertEquals("300000.00", detail.paidAmount)
        assertTrue(detail.canUpdate)
        assertEquals(2, detail.flow.size)
        assertTrue(detail.flow[0].done)
        assertFalse(detail.flow[1].done)
        assertEquals("950.00", detail.items[0].unitCost)
        assertEquals("CONT-8891", detail.shipments[0].trackingNumber)
    }

    @Test
    fun decodesSupplierRowWithOptionalFieldsMissing() {
        val payload = """
            {
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 9,
              "name": "Guangzhou Electronics",
              "balance": "125000.50"
            }
        """.trimIndent()

        val supplier = json.decodeFromString<SupplierRow>(payload)

        assertEquals(9L, supplier.id)
        assertEquals("Guangzhou Electronics", supplier.name)
        assertNull(supplier.companyLabel)
        assertNull(supplier.phone)
        assertNull(supplier.email)
        assertEquals("125000.50", supplier.balance)
    }

    @Test
    fun decodesProductListAndProductRowMatchingServerPayload() {
        val payload = """
            {
              "ok": true,
              "can_create": true,
              "can_update": true,
              "items": [
                {
                  "company_id": 1,
                  "company_name": "ZamZam International",
                  "currency": "BDT",
                  "id": 1,
                  "name": "Solar Table Fan",
                  "sku": "SF-001",
                  "category_name": "Solar Fans",
                  "cost_price": "950.00",
                  "sale_price": "1800.00",
                  "stock": 25,
                  "reorder_level": 10,
                  "is_low_stock": false,
                  "status": "available",
                  "is_active": true,
                  "image_url": null
                }
              ]
            }
        """.trimIndent()

        val list = json.decodeFromString<ProductList>(payload)

        assertTrue(list.canCreate)
        assertTrue(list.canUpdate)
        assertEquals(1, list.items.size)
        val p = list.items.first()
        assertEquals("950.00", p.costPrice)
        assertEquals("1800.00", p.salePrice)
        assertNull(p.imageUrl)
        assertTrue(p.isActive)
    }

    @Test
    fun decodesProductDetailWithVariantsAndUnknownKeys() {
        val payload = """
            {
              "ok": true,
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 1,
              "name": "Solar Table Fan",
              "name_bn": "সোলার টেবিল ফ্যান",
              "sku": "SF-001",
              "barcode": null,
              "unit": "pcs",
              "category_id": 3,
              "category_name": "Solar Fans",
              "cost_price": "950.00",
              "sale_price": "1800.00",
              "stock": 25,
              "reorder_level": 10,
              "status": "available",
              "status_label": "Available",
              "is_active": true,
              "description": "Rechargeable 12-inch fan",
              "image_url": "https://zamzamint.com/img/fan.jpg",
              "can_update": true,
              "variants": [
                {"id": 10, "name": "White", "sku": "SF-001-W", "price": "1800.00", "stock": 15},
                {"id": 11, "name": "Black", "sku": null, "price": "1850.00", "stock": 10}
              ],
              "server_extra_flag": true
            }
        """.trimIndent()

        val detail = json.decodeFromString<ProductDetail>(payload)

        assertEquals(1L, detail.id)
        assertEquals("সোলার টেবিল ফ্যান", detail.nameBn)
        assertNull(detail.barcode)
        assertEquals("950.00", detail.costPrice)
        assertEquals("1800.00", detail.salePrice)
        assertEquals(2, detail.variants.size)
        assertEquals("1850.00", detail.variants[1].price)
        assertNull(detail.variants[1].sku)
    }
}
