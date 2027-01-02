package com.zamzamint.ims.data

import kotlinx.serialization.encodeToString
import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** Orders → scan parcels (ERP audit A5): the answers of tests/Feature/Api/MobileAppScanParcelsTest.php. */
class ApiJsonScanParcelsTest {
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun the_lookup_and_the_move_decode() {
        val stagesOnly = json.decodeFromString<ScanParcelsFind>("""{"ok":true,"stages":[{"key":"shipping","label":"শিপিং"}],"order":null}""")
        assertEquals("shipping", stagesOnly.stages.single().key)
        assertNull(stagesOnly.order)

        val found = json.decodeFromString<ScanParcelsFind>(
            """{"ok":true,"stages":[],"order":{"id":5,"order_number":"INV-5","customer_name":"Rina","stage":"confirmed","stage_label":"Confirmed","total_amount":"1200.00"}}""",
        )
        assertEquals("INV-5", found.order?.orderNumber)
        assertEquals("Rina", found.order?.customerName)

        val moved = json.decodeFromString<ScanParcelsMoved>("""{"ok":true,"message":"2 order(s) moved to Shipping","moved":[5,6],"skipped":["INV-7: not yet"]}""")
        assertEquals(listOf(5L, 6L), moved.moved)
        assertEquals("INV-7: not yet", moved.skipped.single())

        assertEquals("""{"order_ids":[5,6],"stage":"shipping"}""", json.encodeToString(ScanParcelsMove(listOf(5, 6), "shipping")))
    }

    @Test
    fun a_returned_order_decodes_with_what_is_left_to_count() {
        val read = json.decodeFromString<ReturnScan>(
            """{"ok":true,"order":{"id":9,"order_number":"INV-9","customer_name":"Buyer","stage":"returned","stage_label":"Returned","total_amount":"1500.00"},
               "state":"check","lines":[{"item_id":31,"label":"Cap","sold":5,"back":3,"remaining":2}],"expected_parcels":1,"can_stock":true,
               "message":"2 pieces were added back to stock."}""",
        )
        assertEquals("check", read.state)
        assertEquals(2, read.lines.single().remaining)
        assertEquals(31L, read.lines.single().itemId)
        assertEquals(1, read.expectedParcels)
        assertEquals("2 pieces were added back to stock.", read.message)
        assertEquals(
            """{"lines":[{"item_id":31,"good":2,"damaged":0}]}""",
            json.encodeToString(ReturnScanCount(listOf(ReturnScanCounted(31, 2, 0)))),
        )
    }
}
