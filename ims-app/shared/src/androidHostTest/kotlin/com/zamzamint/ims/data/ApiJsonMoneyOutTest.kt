package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ApiJsonMoneyOutTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun confirmPageDecodesLiveLinesAndProjectAndSendsTheReport() {
        // Preview while typing: the figures and each investor's line (owner 2026-12-13).
        val preview = json.decodeFromString<FiguresReply>(
            """{"ok":true,"figures":{"net":"40000.00","pool":"16000.00","rate_per_lac":16000},
              "lines":[{"investor_id":7,"name":"Rahim Uddin","amount":"60000.00","lakhs":0.6,"profit":"9600.00"}]}""",
        )
        assertEquals("40000.00", preview.figures.net)
        assertEquals(16000, preview.figures.ratePerLac)
        assertEquals("9600.00", preview.lines.single().profit)

        // An older server sends no lines: still decodes.
        assertTrue(json.decodeFromString<FiguresReply>("""{"ok":true,"figures":{}}""").lines.isEmpty())

        // The settlement names its project, so a draft's Confirm can open the confirm page.
        val detail = json.decodeFromString<SettlementDetail>("""{"company_id":1,"id":3,"project_id":12,"status":"draft","can_confirm":true}""")
        assertEquals(12L, detail.projectId)

        // "Share" sends the corrected report with the day, in the server's field names.
        val body = json.encodeToString(
            ShareWithReportRequest.serializer(),
            ShareWithReportRequest("2026-12-13", null, listOf(ReportItem("Machine price", "90000")), "150000", emptyList()),
        )
        assertTrue(body.contains("\"settled_on\":\"2026-12-13\""))
        assertTrue(body.contains("\"selling_amount\":\"150000\""))
        assertTrue(body.contains("\"purchase_items\":[{\"label\":\"Machine price\",\"amount\":\"90000\"}]"))
        assertFalse(body.contains("machine_name"))
    }

    @Test
    fun decodesSettlementRowIncludingNullSettledAt() {
        val payload = """
            {
              "company_id": 1,
              "company": "ZamZam International",
              "currency": "BDT",
              "id": 14,
              "project": "Solar Fan Batch 4",
              "project_code": "SF-04",
              "net_profit": "185000.00",
              "investor_pool": "74000.00",
              "company_net": "92500.00",
              "outcome": "profit",
              "outcome_label": "Profit",
              "is_loss": false,
              "by_hand": true,
              "status": "draft",
              "status_label": "Draft",
              "settled_at": null,
              "pending_payouts": 3
            }
        """.trimIndent()

        val row = json.decodeFromString<SettlementRow>(payload)

        assertEquals(1L, row.companyId)
        assertEquals("ZamZam International", row.company)
        assertEquals(14L, row.id)
        assertEquals("Solar Fan Batch 4", row.project)
        assertEquals("SF-04", row.projectCode)
        assertEquals("185000.00", row.netProfit)
        assertEquals("74000.00", row.investorPool)
        assertEquals("92500.00", row.companyNet)
        assertEquals("Profit", row.outcomeLabel)
        assertFalse(row.isLoss)
        assertTrue(row.byHand)
        assertEquals("draft", row.status)
        assertEquals("Draft", row.statusLabel)
        assertNull(row.settledAt)
        assertEquals(3, row.pendingPayouts)
    }

    @Test
    fun decodesSettlementDetailWithPayoutsAndNullableInBatch() {
        val payload = """
            {
              "ok": true,
              "company_id": 1,
              "company": "ZamZam International",
              "currency": "BDT",
              "id": 15,
              "project": "Winter Import",
              "project_code": "WI-01",
              "net_profit": "120000.00",
              "investor_pool": "48000.00",
              "company_net": "60000.00",
              "outcome": "profit",
              "outcome_label": "Profit",
              "is_loss": false,
              "by_hand": false,
              "status": "confirmed",
              "status_label": "Confirmed",
              "settled_at": null,
              "pending_payouts": 2,
              "total_revenue": "500000.00",
              "total_cost": "380000.00",
              "channel_partner_amount": "12000.00",
              "loss_reason": null,
              "can_confirm": false,
              "payouts": [
                {
                  "id": 201,
                  "investor": "Rahim Mia",
                  "investment_amount": "100000.00",
                  "profit_share": "24000.00",
                  "capital_loss": "0.00",
                  "total_payout": "124000.00",
                  "status": "pending",
                  "paid_at": null,
                  "in_batch": null,
                  "can_mark_paid": true
                },
                {
                  "id": 202,
                  "investor": "Karim Uddin",
                  "investment_amount": "100000.00",
                  "profit_share": "24000.00",
                  "capital_loss": "0.00",
                  "total_payout": "124000.00",
                  "status": "pending",
                  "paid_at": null,
                  "in_batch": "Batch #7",
                  "can_mark_paid": false
                }
              ]
            }
        """.trimIndent()

        val detail = json.decodeFromString<SettlementDetail>(payload)

        assertEquals(15L, detail.id)
        assertEquals("500000.00", detail.totalRevenue)
        assertEquals("380000.00", detail.totalCost)
        assertEquals("12000.00", detail.channelPartnerAmount)
        assertNull(detail.settledAt)
        assertNull(detail.lossReason)
        assertFalse(detail.canConfirm)
        assertEquals(2, detail.payouts.size)

        val first = detail.payouts[0]
        assertEquals(201L, first.id)
        assertEquals("100000.00", first.investmentAmount)
        assertEquals("24000.00", first.profitShare)
        assertEquals("0.00", first.capitalLoss)
        assertEquals("124000.00", first.totalPayout)
        assertNull(first.inBatch)
        assertTrue(first.canMarkPaid)

        val second = detail.payouts[1]
        assertEquals(202L, second.id)
        assertEquals("Batch #7", second.inBatch)
        assertFalse(second.canMarkPaid)
    }

    @Test
    fun decodesCapitalReturnsDuePaidAccountsAndMethods() {
        val payload = """
            {
              "ok": true,
              "can_pay": true,
              "due": [
                {
                  "company_id": 1,
                  "company": "ZamZam International",
                  "currency": "BDT",
                  "target": "i:45",
                  "investor": "Salma Akter",
                  "place": "Solar Fan Batch 3",
                  "outstanding": "150000.00",
                  "maturity_date": "2026-12-15",
                  "overdue": false
                }
              ],
              "paid": [
                {
                  "company_id": 1,
                  "company": "ZamZam International",
                  "currency": "BDT",
                  "id": 31,
                  "investor": "Tariq Hasan",
                  "amount": "50000.00",
                  "returned_on": "2026-12-06",
                  "method": "Bank transfer",
                  "reference": "TXN-998",
                  "status": "paid",
                  "void_reason": null,
                  "has_proof": true,
                  "can_void": true
                }
              ],
              "accounts": [
                {"company_id": 1, "company": "ZamZam International", "currency": "BDT", "id": 5, "name": "City Bank Main"}
              ],
              "methods": [
                {"key": "bank", "label": "Bank transfer"},
                {"key": "cash", "label": "Cash"}
              ]
            }
        """.trimIndent()

        val data = json.decodeFromString<CapitalReturns>(payload)

        assertTrue(data.canPay)
        assertEquals(1, data.due.size)
        assertEquals("i:45", data.due[0].target)
        assertEquals("150000.00", data.due[0].outstanding)
        assertFalse(data.due[0].overdue)

        assertEquals(1, data.paid.size)
        assertEquals(31L, data.paid[0].id)
        assertEquals("50000.00", data.paid[0].amount)
        assertTrue(data.paid[0].hasProof)
        assertTrue(data.paid[0].canVoid)

        assertEquals(1, data.accounts.size)
        assertEquals(MoneyAccount(1L, 5L, "City Bank Main"), data.accounts[0])

        assertEquals(2, data.methods.size)
        assertEquals(Choice("bank", "Bank transfer"), data.methods[0])
    }

    @Test
    fun decodesBatchRowAndBatchDetailIncludingNullPayoutDate() {
        val rowPayload = """
            {
              "company_id": 2,
              "company": "Noor Solar",
              "currency": "BDT",
              "id": 9,
              "label": "Batch #9",
              "status": "draft",
              "status_label": "Draft",
              "live": true,
              "item_count": 2,
              "total": "248000.00",
              "payout_date": null,
              "made_by": "Accountant One",
              "approved_by": null,
              "made_at": "2026-12-08T11:00:00+06:00"
            }
        """.trimIndent()

        val detailPayload = """
            {
              "ok": true,
              "company_id": 2,
              "company": "Noor Solar",
              "currency": "BDT",
              "id": 9,
              "label": "Batch #9",
              "status": "draft",
              "status_label": "Draft",
              "live": true,
              "item_count": 1,
              "total": "124000.00",
              "payout_date": null,
              "made_by": "Accountant One",
              "approved_by": null,
              "made_at": "2026-12-08T11:00:00+06:00",
              "notes": "December cycle",
              "can_approve": false,
              "made_by_you": true,
              "can_complete": false,
              "can_cancel": true,
              "items": [
                {
                  "id": 501,
                  "payee": "Rahim Mia",
                  "kind": "Investor",
                  "project": "NS-02",
                  "account": "DBBL •••• 1234",
                  "amount": "124000.00",
                  "status": "pending",
                  "status_label": "Pending",
                  "failure_reason": null,
                  "can_mark_failed": false
                }
              ]
            }
        """.trimIndent()

        val row = json.decodeFromString<BatchRow>(rowPayload)
        assertEquals(9L, row.id)
        assertEquals("Batch #9", row.label)
        assertTrue(row.live)
        assertEquals(2, row.itemCount)
        assertEquals("248000.00", row.total)
        assertNull(row.payoutDate)
        assertEquals("Accountant One", row.madeBy)
        assertNull(row.approvedBy)

        val detail = json.decodeFromString<BatchDetail>(detailPayload)
        assertEquals(9L, detail.id)
        assertNull(detail.payoutDate)
        assertEquals("December cycle", detail.notes)
        assertFalse(detail.canApprove)
        assertTrue(detail.madeByYou)
        assertFalse(detail.canComplete)
        assertTrue(detail.canCancel)
        assertEquals(1, detail.items.size)
        assertEquals("124000.00", detail.items[0].amount)
        assertEquals("NS-02", detail.items[0].project)
    }
}
