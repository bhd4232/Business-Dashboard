package com.zamzamint.ims.data

import org.junit.Assert.assertEquals
import org.junit.Test

/** The CEO home kept on the phone (Repository.savedCeoHome, owner 2026-12-17) reads back exactly as it was saved. */
class SavedCeoHomeTest {
    @Test
    fun theSavedHomeReadsBackTheSame() {
        val home = SampleData.ceoHome
        val text = ApiFactory.json.encodeToString(CeoHome.serializer(), home)
        assertEquals(home, ApiFactory.json.decodeFromString(CeoHome.serializer(), text))
    }
}
