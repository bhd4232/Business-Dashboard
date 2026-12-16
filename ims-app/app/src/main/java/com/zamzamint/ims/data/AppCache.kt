package com.zamzamint.ims.data

import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Deferred
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.async
import java.util.concurrent.ConcurrentHashMap
import java.util.concurrent.atomic.AtomicLong

/**
 * Process-local in-memory cache for fast page transitions:
 * - [peekScreen] / [putScreen]: Stale-While-Revalidate cache used by `Loadable` and home screens
 *   so navigating back or switching tabs renders immediately instead of showing a full-screen spinner.
 * - [getOrFetch]: Short-lived shared response cache + in-flight request deduplication for hot
 *   endpoints (`ceoHome`, `investorHome`, `statement`, `notifications`, `salesReport`, etc.).
 * - [markStale]: Called automatically after any successful non-GET API call so the next view
 *   refreshes silently in the background without flashing a blank spinner.
 * - [clear]: Called on sign-out, account switch, or language switch so zero stale data leaks.
 */
object AppCache {
    const val FRESH_WINDOW_MS: Long = 15_000L
    private const val MAX_SCREEN_ENTRIES: Int = 80
    private const val MAX_REQUEST_ENTRIES: Int = 60

    private data class Entry(val value: Any?, val savedAtMs: Long, val generation: Long)
    data class ScreenHit<T>(val value: T, val isFresh: Boolean)

    private val generation = AtomicLong(0L)
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    private val screens = object : LinkedHashMap<Any, Entry>(32, 0.75f, true) {
        override fun removeEldestEntry(eldest: MutableMap.MutableEntry<Any, Entry>?): Boolean =
            size > MAX_SCREEN_ENTRIES
    }

    private val requests = object : LinkedHashMap<String, Entry>(32, 0.75f, true) {
        override fun removeEldestEntry(eldest: MutableMap.MutableEntry<String, Entry>?): Boolean =
            size > MAX_REQUEST_ENTRIES
    }

    private val inFlight = ConcurrentHashMap<String, Deferred<Any?>>()

    @Suppress("UNCHECKED_CAST")
    fun <T> peekScreen(key: Any): ScreenHit<T>? = synchronized(screens) {
        val entry = screens[key] ?: return null
        val fresh = entry.generation == generation.get() &&
            (System.currentTimeMillis() - entry.savedAtMs) < FRESH_WINDOW_MS
        runCatching { ScreenHit(entry.value as T, fresh) }.getOrNull()
    }

    fun putScreen(key: Any, value: Any?) {
        val gen = generation.get()
        val now = System.currentTimeMillis()
        synchronized(screens) {
            screens[key] = Entry(value, now, gen)
        }
    }

    /**
     * Returns a cached response when fresh and still on the current mutation [generation],
     * otherwise deduplicates concurrent calls for [key] and caches the successful result.
     */
    @Suppress("UNCHECKED_CAST")
    suspend fun <T> getOrFetch(
        key: String,
        ttlMs: Long = FRESH_WINDOW_MS,
        fetch: suspend () -> T,
    ): T {
        val gen = generation.get()
        val now = System.currentTimeMillis()
        synchronized(requests) {
            val cached = requests[key]
            if (cached != null && cached.generation == gen && (now - cached.savedAtMs) < ttlMs) {
                return cached.value as T
            }
        }

        val deferred = inFlight.computeIfAbsent(key) {
            val startGen = generation.get()
            scope.async {
                try {
                    val result = fetch()
                    // Only store if no sign-out / clear happened while the request was in flight.
                    if (generation.get() == startGen) {
                        synchronized(requests) {
                            requests[key] = Entry(result, System.currentTimeMillis(), startGen)
                        }
                    }
                    result
                } finally {
                    inFlight.remove(key)
                }
            }
        }
        return deferred.await() as T
    }

    /** Marks all cached entries stale (keeps last screen data visible for instant SWR render). */
    fun markStale() {
        generation.incrementAndGet()
        synchronized(requests) { requests.clear() }
    }

    /** Wipes every cached entry (called on sign-out, new sign-in, or language switch). */
    fun clear() {
        generation.incrementAndGet()
        synchronized(screens) { screens.clear() }
        synchronized(requests) { requests.clear() }
        inFlight.clear()
    }
}
