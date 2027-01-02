package com.zamzamint.ims.data

import kotlinx.serialization.encodeToString
import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** "Record a cost" read from a receipt photo (ERP audit A4): the answers of tests/Feature/Api/MobileAppCostScanTest.php. */
class ApiJsonCostScanTest {
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun a_read_receipt_decodes_and_says_whether_it_is_done() {
        val ready = json.decodeFromString<CostScan>(
            """{"ok":true,"id":7,"status":"ready","error":null,"lines":[{"date":"2026-12-20","description":"CNG fare","amount":"350.00","category_id":4,"new_category":null,"reference":null,"note":null}]}""",
        )
        assertTrue(ready.ready)
        assertFalse(ready.reading)
        assertEquals("350.00", ready.lines.single().amount)
        assertEquals(4L, ready.lines.single().categoryId)

        val waiting = json.decodeFromString<CostScan>("""{"ok":true,"id":7,"status":"processing","error":null,"lines":[]}""")
        assertTrue(waiting.reading)
        assertFalse(waiting.ready)

        // Read, but nothing found: not ready, with the server's reason.
        val empty = json.decodeFromString<CostScan>("""{"ok":true,"id":8,"status":"ready","error":"AI found nothing","lines":[]}""")
        assertFalse(empty.ready)
        assertEquals("AI found nothing", empty.error)
    }

    @Test
    fun saving_several_lines_sends_only_the_account() {
        val body = json.encodeToString(CostScanSave(accountId = 3))
        assertEquals("""{"account_id":3}""", body)
        val one = json.encodeToString(CostScanSave(3, "300", "2026-12-20", 4, null, "CNG"))
        assertTrue(one.contains("\"expense_category_id\":4"))
        assertTrue(one.contains("\"amount\":\"300\""))
    }

    @Test
    fun the_options_say_whether_the_photo_row_shows() {
        val options = json.decodeFromString<AccountsOptions>("""{"ok":true,"company_id":1,"can_scan":true}""")
        assertTrue(options.canScan)
        assertFalse(json.decodeFromString<AccountsOptions>("""{"ok":true,"company_id":1}""").canScan)
    }
}
