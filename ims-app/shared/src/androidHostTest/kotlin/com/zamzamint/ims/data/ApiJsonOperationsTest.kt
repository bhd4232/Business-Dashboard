package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ApiJsonOperationsTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun decodesCompanySalesReportMatchingServerPayload() {
        val payload = """
            {
              "ok": true,
              "period": "today",
              "from": "2026-12-08",
              "to": "2026-12-08",
              "companies": [
                {
                  "company_id": 1,
                  "company_name": "ZamZam International",
                  "currency": "BDT",
                  "period_sales": "48500.00",
                  "period_orders": 14,
                  "sales_today": "48500.00",
                  "collections_today": "36000.00",
                  "expenses_today": "4200.00",
                  "customer_due": "125000.00",
                  "supplier_due": "150000.00",
                  "account_balance": "890000.00",
                  "low_stock_count": 3,
                  "purchases_in_progress": 2,
                  "storefront_pending": 5,
                  "top_products": [
                    {"name": "Solar Table Fan", "quantity": 42, "revenue": "75600.00"}
                  ]
                }
              ]
            }
        """.trimIndent()

        val report = json.decodeFromString<SalesReportResponse>(payload)

        assertEquals("today", report.period)
        assertEquals(1, report.companies.size)
        val c: CompanySalesReport = report.companies.first()
        assertEquals("48500.00", c.periodSales)
        assertEquals("36000.00", c.collectionsToday)
        assertEquals("890000.00", c.accountBalance)
        assertEquals(14, c.periodOrders)
        assertEquals(1, c.topProducts.size)
        assertEquals("75600.00", c.topProducts[0].revenue)
    }

    @Test
    fun decodesCourierBookingAndReturnRowsWithNullableFields() {
        val bookingPayload = """
            {
              "company_id": 1,
              "company_name": "ZamZam Gadget",
              "currency": "BDT",
              "id": 55,
              "order_id": 102,
              "order_number": "ORD-2026-0102",
              "provider": "Steadfast",
              "tracking_id": "SF-99812",
              "recipient_name": "Karima Begum",
              "recipient_phone": null,
              "cod_amount": "2200.00",
              "status": "in_transit",
              "status_label": "In Transit",
              "booked_at": "2026-12-07",
              "can_sync": true
            }
        """.trimIndent()

        val returnPayload = """
            {
              "company_id": 1,
              "company_name": "ZamZam Gadget",
              "id": 9,
              "order_number": "ORD-2026-0094",
              "provider": "Steadfast",
              "status": "requested",
              "status_label": "Requested",
              "can_complete": true
            }
        """.trimIndent()

        val booking = json.decodeFromString<CourierBookingRow>(bookingPayload)
        assertEquals(55L, booking.id)
        assertEquals("SF-99812", booking.trackingId)
        assertNull(booking.recipientPhone)
        assertEquals("2200.00", booking.codAmount)
        assertTrue(booking.canSync)

        val ret = json.decodeFromString<CourierReturnRow>(returnPayload)
        assertEquals(9L, ret.id)
        assertNull(ret.trackingId)
        assertNull(ret.reason)
        assertNull(ret.requestedAt)
        assertTrue(ret.canComplete)
    }

    @Test
    fun decodesFraudCheckResponseWithAndWithoutRatio() {
        val payload = """
            {
              "ok": true,
              "phone": "01711000111",
              "overall_ratio": 87.5,
              "couriers": [
                {"name": "Steadfast", "total": 6, "delivered": 5, "cancelled": 1, "ratio": 83.3},
                {"name": "Pathao", "total": 2, "delivered": 2, "cancelled": 0, "ratio": null}
              ],
              "local_orders": {
                "total": 3,
                "completed": 3,
                "cancelled": 0,
                "returned": 0
              },
              "extra_provider_debug": "ignored"
            }
        """.trimIndent()

        val fraud = json.decodeFromString<FraudCheckResponse>(payload)

        assertEquals("01711000111", fraud.phone)
        assertEquals(87.5, fraud.overallRatio!!, 0.001)
        assertEquals(2, fraud.couriers.size)
        assertNull(fraud.couriers[1].ratio)
        assertEquals(3, fraud.localOrders.completed)
    }

    @Test
    fun decodesEmailThreadListAndSmsSummaryMatchingServerPayload() {
        val emailPayload = """
            {
              "ok": true,
              "can_send": true,
              "unread_total": 2,
              "mailboxes": [
                {
                  "company_id": 1,
                  "company_name": "ZamZam International",
                  "id": 4,
                  "name": "Sales Inbox",
                  "address": "sales@zamzamint.com"
                }
              ],
              "items": [
                {
                  "company_id": 1,
                  "company_name": "ZamZam International",
                  "id": 77,
                  "mailbox_name": "Sales Inbox",
                  "subject": "Wholesale quote",
                  "snippet": "Need 50 units",
                  "contact_name": "Hasan Traders",
                  "contact_email": "hasan@example.com",
                  "unread_count": 2,
                  "last_message_at": "2026-12-08T10:00:00+06:00"
                }
              ]
            }
        """.trimIndent()

        val smsPayload = """
            {
              "ok": true,
              "sent_today": 18,
              "failed_today": 1,
              "logs": [
                {
                  "company_name": "ZamZam International",
                  "id": 301,
                  "phone": "01711000111",
                  "kind": "order_placed",
                  "status": "sent",
                  "created_at": "2026-12-08T11:30:00+06:00"
                }
              ],
              "broadcasts": [
                {
                  "company_name": "ZamZam International",
                  "id": 12,
                  "name": "Winter Offer",
                  "channel": "sms",
                  "status": "sent",
                  "sent_count": 120
                }
              ]
            }
        """.trimIndent()

        val email = json.decodeFromString<EmailThreadList>(emailPayload)
        assertTrue(email.canSend)
        assertEquals(2, email.unreadTotal)
        assertEquals(1, email.mailboxes.size)
        assertEquals("sales@zamzamint.com", email.mailboxes[0].address)
        assertEquals("Wholesale quote", email.items[0].subject)

        val sms = json.decodeFromString<SmsSummaryResponse>(smsPayload)
        assertEquals(18, sms.sentToday)
        assertEquals(1, sms.failedToday)
        assertEquals("order_placed", sms.logs[0].kind)
        assertEquals(120, sms.broadcasts[0].sentCount)
    }

    @Test
    fun decodesResellerRowAndResellerPayoutRowWithMoneyStrings() {
        val resellerPayload = """
            {
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 8,
              "name": "Rina Akter",
              "business_name": "Rina Gadget Shop",
              "phone": "01788000222",
              "status": "approved",
              "status_label": "Approved",
              "orders_count": 14,
              "deposit_balance": "12000.00",
              "can_approve": false,
              "can_reject": true,
              "future_key": "ok"
            }
        """.trimIndent()

        val payoutPayload = """
            {
              "company_id": 1,
              "company_name": "ZamZam International",
              "currency": "BDT",
              "id": 4,
              "reseller_name": "Rina Gadget Shop",
              "amount": "3500.00",
              "method": "bKash",
              "account_details": "01788000222 (Personal)",
              "status": "requested",
              "status_label": "Requested",
              "requested_at": "2026-12-08",
              "can_approve": true,
              "can_reject": true
            }
        """.trimIndent()

        val reseller = json.decodeFromString<ResellerRow>(resellerPayload)
        assertEquals(8L, reseller.id)
        assertEquals("12000.00", reseller.depositBalance)
        assertFalse(reseller.canApprove)
        assertTrue(reseller.canReject)

        val payout = json.decodeFromString<ResellerPayoutRow>(payoutPayload)
        assertEquals(4L, payout.id)
        assertNull(payout.resellerPhone)
        assertEquals("3500.00", payout.amount)
        assertTrue(payout.canApprove)
    }
}
