package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ApiJsonOrdersTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun decodesOrderListMatchingServerPayload() {
        val payload = """
            {
              "ok": true,
              "counts": {
                "all": 12,
                "confirmed": 3,
                "processing": 2,
                "shipping": 4,
                "completed": 3
              },
              "items": [
                {
                  "company_id": 1,
                  "company_name": "ZamZam International",
                  "currency": "BDT",
                  "id": 101,
                  "order_number": "ORD-2026-0101",
                  "customer_name": "Rahim Uddin",
                  "customer_phone": "01711000111",
                  "order_date": "2026-12-08",
                  "status": "confirmed",
                  "stage": "confirmed",
                  "stage_label": "Confirmed",
                  "delivery_method": "courier",
                  "delivery_status": "not_booked",
                  "tracking_code": "SF-99812",
                  "items_count": 2,
                  "total_amount": "4500.00",
                  "paid_amount": "1500.00",
                  "due_amount": "3000.00"
                }
              ]
            }
        """.trimIndent()

        val list = json.decodeFromString<OrderList>(payload)

        assertEquals(12, list.counts.all)
        assertEquals(3, list.counts.confirmed)
        assertEquals(2, list.counts.processing)
        assertEquals(4, list.counts.shipping)
        assertEquals(3, list.counts.completed)
        assertEquals(1, list.items.size)

        val row = list.items.first()
        assertEquals(101L, row.id)
        assertEquals("ORD-2026-0101", row.orderNumber)
        assertEquals("Rahim Uddin", row.customerName)
        assertEquals("SF-99812", row.trackingCode)
        assertEquals("4500.00", row.totalAmount)
        assertEquals("1500.00", row.paidAmount)
        assertEquals("3000.00", row.dueAmount)
    }

    @Test
    fun decodesOrderRowWithoutOptionalNullableFields() {
        val payload = """
            {
              "company_id": 2,
              "company_name": "ZamZam Gadget",
              "currency": "BDT",
              "id": 105,
              "order_number": "ORD-2026-0105",
              "customer_name": "Walk-in Buyer",
              "status": "completed",
              "stage": "completed",
              "stage_label": "Completed",
              "delivery_method": "pickup",
              "delivery_status": "delivered",
              "items_count": 1,
              "total_amount": "900.00",
              "paid_amount": "900.00",
              "due_amount": "0.00"
            }
        """.trimIndent()

        val row = json.decodeFromString<OrderRow>(payload)

        assertEquals(105L, row.id)
        assertNull(row.customerPhone)
        assertNull(row.orderDate)
        assertNull(row.trackingCode)
        assertEquals("900.00", row.totalAmount)
        assertEquals("0.00", row.dueAmount)
    }

    @Test
    fun decodesOrderDetailMatchingServerPayload() {
        val payload = """
            {
              "ok": true,
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 101,
              "order_number": "ORD-2026-0101",
              "order_date": "2026-12-08",
              "status": "processing",
              "stage": "shipping",
              "stage_label": "Shipping",
              "delivery_method": "courier",
              "delivery_status": "in_transit",
              "note": "Call before delivery",
              "customer_id": 15,
              "customer_name": "Rahim Uddin",
              "customer_phone": "01711000111",
              "customer_address": "Mirpur, Dhaka",
              "subtotal": "4600.00",
              "discount": "100.00",
              "shipping_fee": "120.00",
              "total_amount": "4620.00",
              "paid_amount": "1500.00",
              "due_amount": "3120.00",
              "courier": {
                "provider": "Steadfast",
                "tracking_code": "SF-99812",
                "status": "in_transit"
              },
              "can_update": true,
              "can_book_courier": false,
              "can_handover": false,
              "courier_providers": [
                {"id": 1, "name": "Steadfast", "driver": "steadfast"}
              ],
              "allowed_stages": [
                {"key": "completed", "label": "Completed", "reason_required": false},
                {"key": "cancelled", "label": "Cancelled", "reason_required": true}
              ],
              "payment_methods": [
                {"key": "cash", "label": "Cash"},
                {"key": "mobile_banking", "label": "Mobile Banking"}
              ],
              "items": [
                {
                  "id": 1,
                  "name": "Solar Table Fan",
                  "variant": "White",
                  "quantity": 2,
                  "unit_price": "1800.00",
                  "subtotal": "3600.00"
                }
              ],
              "payments": [
                {
                  "id": 7,
                  "amount": "1500.00",
                  "method": "Mobile Banking",
                  "type": "advance",
                  "paid_at": "2026-12-08",
                  "note": "bKash advance"
                }
              ]
            }
        """.trimIndent()

        val detail = json.decodeFromString<OrderDetail>(payload)

        assertEquals(101L, detail.id)
        assertEquals("ORD-2026-0101", detail.orderNumber)
        assertEquals("4620.00", detail.totalAmount)
        assertEquals("3120.00", detail.dueAmount)
        assertEquals("Steadfast", detail.courier?.provider)
        assertEquals("SF-99812", detail.courier?.trackingCode)
        assertTrue(detail.canUpdate)
        assertFalse(detail.canBookCourier)
        assertEquals(2, detail.allowedStages.size)
        assertTrue(detail.allowedStages[1].reasonRequired)
        assertEquals(1, detail.items.size)
        assertEquals("1800.00", detail.items[0].unitPrice)
        assertEquals(1, detail.payments.size)
        assertEquals("1500.00", detail.payments[0].amount)
    }

    @Test
    fun decodesCustomerRowAndIgnoresUnknownServerKeys() {
        val payload = """
            {
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 22,
              "name": "Karima Begum",
              "phone": "01722000222",
              "address": "Uttara, Dhaka",
              "customer_type": "wholesale",
              "orders_count": 9,
              "due_amount": "2200.00",
              "future_badge": "vip",
              "extra_meta": {"tier": 3}
            }
        """.trimIndent()

        val row = json.decodeFromString<CustomerRow>(payload)

        assertEquals(22L, row.id)
        assertEquals("Karima Begum", row.name)
        assertEquals("wholesale", row.customerType)
        assertEquals(9, row.ordersCount)
        assertEquals("2200.00", row.dueAmount)
    }

    @Test
    fun decodesCustomerDetailWithRecentOrdersAndMoneyStrings() {
        val payload = """
            {
              "ok": true,
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 15,
              "name": "Rahim Uddin",
              "phone": "01711000111",
              "email": null,
              "address": "House 12, Mirpur, Dhaka",
              "customer_type": "regular",
              "orders_count": 4,
              "total_purchased": "18500.00",
              "total_paid": "15500.00",
              "due_amount": "3000.00",
              "can_record_payment": true,
              "accounts": [
                {"id": 1, "name": "Cash Box"},
                {"id": 2, "name": "bKash Merchant"}
              ],
              "payment_methods": [
                {"key": "cash", "label": "Cash"}
              ],
              "recent_orders": [
                {
                  "id": 101,
                  "order_number": "ORD-2026-0101",
                  "order_date": "2026-12-08",
                  "stage": "confirmed",
                  "stage_label": "Confirmed",
                  "total_amount": "4500.00",
                  "due_amount": "3000.00"
                }
              ]
            }
        """.trimIndent()

        val detail = json.decodeFromString<CustomerDetail>(payload)

        assertEquals(15L, detail.id)
        assertNull(detail.email)
        assertEquals("18500.00", detail.totalPurchased)
        assertEquals("15500.00", detail.totalPaid)
        assertEquals("3000.00", detail.dueAmount)
        assertTrue(detail.canRecordPayment)
        assertEquals(2, detail.accounts.size)
        assertEquals(1, detail.recentOrders.size)
        assertEquals("ORD-2026-0101", detail.recentOrders[0].orderNumber)
        assertEquals("4500.00", detail.recentOrders[0].totalAmount)
    }
}
