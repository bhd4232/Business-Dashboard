package com.zamzamint.ims.data

import kotlinx.coroutines.async
import kotlinx.coroutines.delay
import kotlinx.coroutines.runBlocking
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import java.util.concurrent.atomic.AtomicInteger

class AppCacheTest {

    @Before
    fun setUp() {
        AppCache.clear()
    }

    @Test
    fun screenCacheReturnsFreshHitThenMarksStaleOnMutation() {
        AppCache.putScreen("ceo", "v1")

        val fresh = AppCache.peekScreen<String>("ceo")
        assertNotNull(fresh)
        assertEquals("v1", fresh!!.value)
        assertTrue(fresh.isFresh)

        // Mutation marks existing screen entries stale while keeping data for instant SWR display.
        AppCache.markStale()
        val stale = AppCache.peekScreen<String>("ceo")
        assertNotNull(stale)
        assertEquals("v1", stale!!.value)
        assertFalse(stale.isFresh)

        // Clear (sign-out / language switch) removes all entries completely.
        AppCache.clear()
        assertNull(AppCache.peekScreen<String>("ceo"))
    }

    @Test
    fun requestCacheDeduplicatesConcurrentCallsAndInvalidatesOnMutation() = runBlocking {
        val calls = AtomicInteger(0)

        val a = async {
            AppCache.getOrFetch("ceoHome:all") {
                calls.incrementAndGet()
                delay(40)
                "payload-1"
            }
        }
        val b = async {
            AppCache.getOrFetch("ceoHome:all") {
                calls.incrementAndGet()
                delay(40)
                "payload-1"
            }
        }

        assertEquals("payload-1", a.await())
        assertEquals("payload-1", b.await())
        assertEquals(1, calls.get())

        // Second call within TTL hits cache without calling fetch again.
        val cached = AppCache.getOrFetch("ceoHome:all") {
            calls.incrementAndGet()
            "payload-2"
        }
        assertEquals("payload-1", cached)
        assertEquals(1, calls.get())

        // After a mutation, request cache is invalidated and fetches fresh data.
        AppCache.markStale()
        val refreshed = AppCache.getOrFetch("ceoHome:all") {
            calls.incrementAndGet()
            "payload-2"
        }
        assertEquals("payload-2", refreshed)
        assertEquals(2, calls.get())
    }
}
