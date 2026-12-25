package com.zamzamint.ims.data.net

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.data.AppCache
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.data.DeviceIdentity
import com.zamzamint.ims.platform.createHttpClient
import com.zamzamint.ims.platform.isWeb
import io.ktor.client.HttpClient
import io.ktor.client.request.forms.MultiPartFormDataContent
import io.ktor.client.request.forms.formData
import io.ktor.client.request.header
import io.ktor.client.request.parameter
import io.ktor.client.request.request
import io.ktor.client.request.setBody
import io.ktor.client.statement.bodyAsBytes
import io.ktor.http.ContentType
import io.ktor.http.HttpHeaders
import io.ktor.http.HttpMethod
import io.ktor.http.content.OutgoingContent
import io.ktor.http.content.TextContent
import io.ktor.http.encodeURLPathPart
import kotlinx.coroutines.CancellationException
import kotlinx.serialization.SerializationException
import kotlinx.serialization.json.Json
import kotlin.reflect.typeOf

/**
 * The ERP calls (ImsApi) over Ktor, the same on Android (OkHttp underneath) and on the web (fetch).
 * Behaves like the Retrofit client it replaced: same headers, a non-success answer throws
 * [HttpException], an unreachable server throws [IOException], and a successful change
 * (POST/PATCH/DELETE) marks the screen cache stale.
 */
class ApiHttp internal constructor(
    private val baseUrl: String,
    @PublishedApi internal val json: Json,
    private val device: DeviceIdentity?,
    private val token: () -> String?,
) {
    private val client: HttpClient = createHttpClient()

    /** A path segment, encoded like Retrofit's @Path. */
    fun path(value: Any): String = value.toString().encodeURLPathPart()

    /** A JSON body (Retrofit's @Body with the kotlinx converter). */
    inline fun <reified B> json(body: B): OutgoingContent =
        TextContent(json.encodeToString(body), ContentType.Application.Json.withParameter("charset", "UTF-8"))

    /** A multipart body: text fields (@PartMap / @Part("name")) and files (@Part). */
    fun multipart(
        fields: Map<String, RequestBody> = emptyMap(),
        named: List<Pair<String, RequestBody?>> = emptyList(),
        parts: List<MultipartBody.Part> = emptyList(),
    ): OutgoingContent = MultiPartFormDataContent(
        formData {
            fun add(name: String, body: RequestBody, fileName: String?) {
                val headers = io.ktor.http.Headers.build {
                    val disposition = if (fileName != null) "form-data; name=\"$name\"; filename=\"${fileName.replace("\"", "")}\"" else "form-data; name=\"$name\""
                    append(HttpHeaders.ContentDisposition, disposition)
                    body.contentType?.let { append(HttpHeaders.ContentType, it.toString()) }
                }
                append(name, body.bytes, headers)
            }
            fields.forEach { (k, v) -> add(k, v, null) }
            named.forEach { (k, v) -> if (v != null) add(k, v, null) }
            parts.forEach { add(it.name, it.body, it.fileName ?: "file") }
        },
    )

    class Raw(val code: Int, val bytes: ByteArray, val contentType: String?, val headers: Headers)

    @PublishedApi
    internal suspend fun exchange(method: String, url: String, query: List<Pair<String, Any?>>, body: OutgoingContent?): Raw {
        val full = if (url.startsWith("http://") || url.startsWith("https://")) url else baseUrl + url
        val response = try {
            client.request(full) {
                this.method = HttpMethod.parse(method)
                query.forEach { (k, v) -> if (v != null) parameter(k, v) }
                header(HttpHeaders.Accept, "application/json")
                header(HttpHeaders.AcceptLanguage, AppLanguage.activeTag)
                token()?.let { header(HttpHeaders.Authorization, "Bearer $it") }
                device?.let { d ->
                    // A browser sends its own User-Agent (a page may not change it).
                    if (!isWeb) header(HttpHeaders.UserAgent, d.userAgent)
                    header("X-App-Install", d.installId)
                    // The known-device token goes only to the sign-in calls.
                    if (full.contains("/auth/")) d.deviceToken()?.let { header("X-Device-Token", it) }
                }
                if (body != null) setBody(body)
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: Throwable) {
            throw IOException(e.message, e)
        }
        val bytes = try {
            response.bodyAsBytes()
        } catch (e: CancellationException) {
            throw e
        } catch (e: Throwable) {
            throw IOException(e.message, e)
        }
        val code = response.status.value
        if (code in 200..299 && method != "GET" && method != "HEAD" && method != "OPTIONS") AppCache.markStale()
        val headers = Headers(response.headers.entries().associate { it.key to it.value })
        return Raw(code, bytes, response.headers[HttpHeaders.ContentType], headers)
    }

    @PublishedApi
    internal inline fun <reified T> decode(raw: Raw): T = when {
        typeOf<T>() == typeOf<Unit>() -> Unit as T
        typeOf<T>() == typeOf<ResponseBody>() || typeOf<T>() == typeOf<ResponseBody?>() -> ResponseBody(raw.bytes, raw.contentType) as T
        else -> try {
            json.decodeFromString<T>(raw.bytes.decodeToString())
        } catch (e: SerializationException) {
            throw e
        } catch (e: IllegalArgumentException) {
            throw SerializationException(e.message, e)
        }
    }

    /** A call whose answer is decoded into [T]; anything but a success throws [HttpException]. */
    suspend inline fun <reified T> call(method: String, url: String, query: List<Pair<String, Any?>> = emptyList(), body: OutgoingContent? = null): T {
        val raw = exchange(method, url, query, body)
        if (raw.code !in 200..299) throw HttpException(Response<T>(raw.code, null, ResponseBody(raw.bytes, raw.contentType), raw.headers))
        return decodeOffMain(raw)
    }

    /**
     * A big answer (a stock list, a statement) is read off the main thread, so the page and its
     * animations never stall while the JSON is turned into objects (owner 2026-12-17, lightweight).
     * Pages call the ERP from the screen's own coroutine, which runs on the main thread.
     */
    @PublishedApi
    internal suspend inline fun <reified T> decodeOffMain(raw: Raw): T =
        if (raw.bytes.size < 8 * 1024) decode(raw) else kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.Default) { decode<T>(raw) }

    /** A call that returns the whole [Response] (Retrofit's Response<T>), success or not. */
    suspend inline fun <reified T> response(method: String, url: String, query: List<Pair<String, Any?>> = emptyList(), body: OutgoingContent? = null): Response<T> {
        val raw = exchange(method, url, query, body)
        return if (raw.code in 200..299) Response(raw.code, decodeOffMain<T>(raw), null, raw.headers)
        else Response(raw.code, null, ResponseBody(raw.bytes, raw.contentType), raw.headers)
    }
}
