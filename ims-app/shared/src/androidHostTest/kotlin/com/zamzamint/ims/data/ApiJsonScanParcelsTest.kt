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
}
