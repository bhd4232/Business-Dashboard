package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ApiJsonTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun decodesProposalListMatchingServerPayload() {
        val payload = """
            {
              "ok": true,
              "items": [
                {
                  "company_id": 1,
                  "company": "ZamZam International",
                  "currency": "BDT",
                  "id": 42,
                  "project": "Solar Fan Batch 3",
                  "period_start": "2026-10-01",
                  "period_end": "2026-11-30",
                  "revenue": "250000.00",
                  "costs": "130000.00",
                  "net_profit": "120000.00",
                  "is_loss": false,
                  "shared_products": 2,
                  "status": "pending",
                  "status_label": "Pending",
                  "made_at": "2026-12-07T10:15:00+06:00",
                  "can_decide": true
                }
              ],
              "outcomes": [
                {"key": "loss_investor_borne", "label": "Investor bears the loss"},
                {"key": "loss_manager_borne", "label": "Manager bears the loss"}
              ]
            }
        """.trimIndent()

        val list = json.decodeFromString<ProposalList>(payload)

        assertEquals(1, list.items.size)
        val item = list.items.first()
        assertEquals(1L, item.companyId)
        assertEquals("ZamZam International", item.company)
        assertEquals("BDT", item.currency)
        assertEquals(42L, item.id)
        assertEquals("Solar Fan Batch 3", item.project)
        assertEquals("2026-10-01", item.periodStart)
        assertEquals("2026-11-30", item.periodEnd)
        assertEquals("250000.00", item.revenue)
        assertEquals("130000.00", item.costs)
        assertEquals("120000.00", item.netProfit)
        assertFalse(item.isLoss)
        assertEquals(2, item.sharedProducts)
        assertTrue(item.canDecide)

        assertEquals(2, list.outcomes.size)
        assertEquals(Choice("loss_investor_borne", "Investor bears the loss"), list.outcomes[0])
        assertEquals(Choice("loss_manager_borne", "Manager bears the loss"), list.outcomes[1])
    }

    @Test
    fun decodesThreadDetailMatchingServerPayload() {
        val payload = """
            {
              "ok": true,
              "company_id": 2,
              "company": "Noor Solar",
              "id": 19,
              "subject": "Profit payout timing",
              "investor": "Karim Uddin",
              "phone": "01711000222",
              "project": "Winter Import",
              "status": "open",
              "unread": false,
              "last_message_at": "2026-12-08T09:00:00+06:00",
              "can_reply": true,
              "can_close": true,
              "messages": [
                {
                  "id": 101,
                  "from_staff": false,
                  "by": "Investor",
                  "body": "When will this month's payout arrive?",
                  "sent_at": "2026-12-08T08:30:00+06:00"
                },
                {
                  "id": 102,
                  "from_staff": true,
                  "by": "Office Manager",
                  "body": "By Thursday afternoon.",
                  "sent_at": "2026-12-08T09:00:00+06:00"
                }
              ]
            }
        """.trimIndent()

        val detail = json.decodeFromString<ThreadDetail>(payload)

        assertEquals(2L, detail.companyId)
        assertEquals(19L, detail.id)
        assertEquals("Profit payout timing", detail.subject)
        assertEquals("Karim Uddin", detail.investor)
        assertEquals("open", detail.status)
        assertTrue(detail.canReply)
        assertTrue(detail.canClose)
        assertEquals(2, detail.messages.size)
        assertFalse(detail.messages[0].fromStaff)
        assertEquals("Investor", detail.messages[0].by)
        assertTrue(detail.messages[1].fromStaff)
        assertEquals("Office Manager", detail.messages[1].by)
        assertEquals("By Thursday afternoon.", detail.messages[1].body)
    }

    @Test
    fun decodesKycDetailWithTriStateChecks() {
        val payload = """
            {
              "ok": true,
              "company_id": 1,
              "company": "ZamZam International",
              "id": 77,
              "name": "Rahim Mia",
              "phone": "01711000333",
              "date_of_birth": "1990-05-12",
              "nid": "1990123456789",
              "kyc_status": "pending",
              "kyc_label": "Pending review",
              "note": null,
              "sent_at": "2026-12-07T14:20:00+06:00",
              "can_review": true,
              "pictures": [
                {"type": "nid_front", "label": "NID Front", "id": 501},
                {"type": "nid_back", "label": "NID Back", "id": 502},
                {"type": "selfie", "label": "Selfie", "id": null}
              ],
              "checks": [
                {"key": "nid_match", "ok": true, "label": "NID number matches"},
                {"key": "dob_match", "ok": false, "label": "Date of birth differs"},
                {"key": "face_match", "ok": null, "label": "Check selfie by eye"}
              ]
            }
        """.trimIndent()

        val detail = json.decodeFromString<KycDetail>(payload)

        assertEquals(77L, detail.id)
        assertEquals("Rahim Mia", detail.name)
        assertEquals("1990-05-12", detail.dateOfBirth)
        assertEquals("1990123456789", detail.nid)
        assertTrue(detail.canReview)
        assertEquals(3, detail.pictures.size)
        assertEquals(501L, detail.pictures[0].id)
        assertNull(detail.pictures[2].id)

        assertEquals(3, detail.checks.size)
        assertEquals(true, detail.checks[0].ok)
        assertEquals(false, detail.checks[1].ok)
        assertNull(detail.checks[2].ok)
    }

    @Test
    fun decodesRequestRowAndDraftRowMatchingServerPayloads() {
        val requestPayload = """
            {
              "company_id": 1,
              "company": "ZamZam International",
              "currency": "BDT",
              "id": 88,
              "type": "withdrawal",
              "type_label": "Withdrawal",
              "investor": "Salma Akter",
              "phone": "01811000444",
              "details": "Full capital return",
              "message": "Need funds next week",
              "amount": "12000.00",
              "status": "pending",
              "sent_at": "2026-12-08T08:00:00+06:00",
              "can_decide": true,
              "app_can_approve": true,
              "note_required": false
            }
        """.trimIndent()

        val draftPayload = """
            {
              "company_id": 1,
              "company": "ZamZam International",
              "currency": "BDT",
              "id": 91,
              "name": "Tariq Hasan",
              "phone": "01911000555",
              "existing_investor": null,
              "source": "portal",
              "source_label": "Portal application",
              "is_application": true,
              "ready": false,
              "issues": ["Missing nominee name", "Project not selected"],
              "notes": ["Invited by Partner A"],
              "target": "PRJ-01",
              "amount": "50000.00",
              "created_at": "2026-12-08T07:45:00+06:00"
            }
        """.trimIndent()

        val req = json.decodeFromString<RequestRow>(requestPayload)
        assertEquals(88L, req.id)
        assertEquals("withdrawal", req.type)
        assertEquals("Withdrawal", req.typeLabel)
        assertEquals("12000.00", req.amount)
        assertTrue(req.canDecide)
        assertTrue(req.appCanApprove)
        assertFalse(req.noteRequired)

        val draft = json.decodeFromString<DraftRow>(draftPayload)
        assertEquals(91L, draft.id)
        assertEquals("Tariq Hasan", draft.name)
        assertTrue(draft.isApplication)
        assertFalse(draft.ready)
        assertEquals(listOf("Missing nominee name", "Project not selected"), draft.issues)
        assertEquals(listOf("Invited by Partner A"), draft.notes)
        assertEquals("50000.00", draft.amount)
    }

    @Test
    fun ignoresUnknownServerKeysAndPreservesMoneyStrings() {
        val payload = """
            {
              "company_id": 3,
              "company": "Commerce Co",
              "currency": "BDT",
              "id": 15,
              "type": "top_up",
              "type_label": "Top-up",
              "investor": "Nadia Islam",
              "amount": "12000.00",
              "future_server_field": {"nested": [1, 2, 3]},
              "extra_flag": true
            }
        """.trimIndent()

        val row = json.decodeFromString<RequestRow>(payload)

        assertEquals(15L, row.id)
        assertEquals("12000.00", row.amount)
    }

    @Test
    fun decodesSignInWithTheKnownDeviceToken() {
        val payload = """{"ok": true, "token": "abc", "device_token": "v1.7.1765.sig", "user": {"id": 7, "name": "Rahim", "role": "investor"}}"""
        val r = ApiFactory.json.decodeFromString<AuthResponse>(payload)
        assertEquals("v1.7.1765.sig", r.deviceToken)

        // Older servers send no device token: still a sign-in.
        val old = ApiFactory.json.decodeFromString<AuthResponse>("""{"ok": true, "token": "abc", "user": {"id": 7, "name": "Rahim", "role": "investor"}}""")
        assertNull(old.deviceToken)
    }
}
