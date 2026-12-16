package com.zamzamint.ims.data

import com.zamzamint.ims.platform.*

import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Deferred
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.async
import com.zamzamint.ims.platform.IoDispatcher
import com.zamzamint.ims.platform.locked
import com.zamzamint.ims.platform.nowMillis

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

    /** A counter that only grows (java.util.concurrent.atomic.AtomicLong, without the JVM). */
    private class Generation {
        private var value = 0L
        fun get(): Long = locked(this) { value }
        fun incrementAndGet(): Long = locked(this) { ++value }
    }

    /** Most recently used last; the oldest goes when [max] is passed (LinkedHashMap access order). */
    private class Lru<K, V>(private val max: Int) {
        private val map = LinkedHashMap<K, V>()
        operator fun get(key: K): V? = map.remove(key)?.also { map[key] = it }
        operator fun set(key: K, value: V) {
            map.remove(key)
            map[key] = value
            while (map.size > max) map.remove(map.keys.first())
        }
        fun clear() = map.clear()
    }

    private val generation = Generation()
    private val scope = CoroutineScope(SupervisorJob() + IoDispatcher)

    private val screens = Lru<Any, Entry>(MAX_SCREEN_ENTRIES)

    private val requests = Lru<String, Entry>(MAX_REQUEST_ENTRIES)

    private val inFlight = HashMap<String, Deferred<Any?>>()

    @Suppress("UNCHECKED_CAST")
    fun <T> peekScreen(key: Any): ScreenHit<T>? = locked(screens) {
        val entry = screens[key] ?: return null
        val fresh = entry.generation == generation.get() &&
            (nowMillis() - entry.savedAtMs) < FRESH_WINDOW_MS
        runCatching { ScreenHit(entry.value as T, fresh) }.getOrNull()
    }

    fun putScreen(key: Any, value: Any?) {
        val gen = generation.get()
        val now = nowMillis()
        locked(screens) {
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
        val now = nowMillis()
        locked(requests) {
            val cached = requests[key]
            if (cached != null && cached.generation == gen && (now - cached.savedAtMs) < ttlMs) {
                return cached.value as T
            }
        }

        val deferred = locked(inFlight) { inFlight.getOrPut(key) {
            val startGen = generation.get()
            scope.async {
                try {
                    val result = fetch()
                    // Only store if no sign-out / clear happened while the request was in flight.
                    if (generation.get() == startGen) {
                        locked(requests) {
                            requests[key] = Entry(result, nowMillis(), startGen)
                        }
                    }
                    result
                } finally {
                    locked(inFlight) { inFlight.remove(key) }
                }
            }
        } }
        return deferred.await() as T
    }

    /** Marks all cached entries stale (keeps last screen data visible for instant SWR render). */
    fun markStale() {
        generation.incrementAndGet()
        locked(requests) { requests.clear() }
    }

    /** Wipes every cached entry (called on sign-out, new sign-in, or language switch). */
    fun clear() {
        generation.incrementAndGet()
        locked(screens) { screens.clear() }
        locked(requests) { requests.clear() }
        locked(inFlight) { inFlight.clear() }
    }
}
