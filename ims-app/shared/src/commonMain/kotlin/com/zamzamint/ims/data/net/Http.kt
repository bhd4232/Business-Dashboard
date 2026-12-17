package com.zamzamint.ims.data.net

import com.zamzamint.ims.platform.*

/*
 * The few OkHttp / Retrofit types the Repository works with, kept with the same names and members
 * so the Repository did not change when the API moved to Ktor (WEB-IPHONE-PLAN.md §2).
 */

class MediaType internal constructor(private val value: String) {
    override fun toString(): String = value
}

fun String.toMediaType(): MediaType = MediaType(this)

/** A part's content: bytes + their type. */
class RequestBody internal constructor(val bytes: ByteArray, val contentType: MediaType?)

fun String.toRequestBody(contentType: MediaType? = null): RequestBody = RequestBody(encodeToByteArray(), contentType)
fun ByteArray.toRequestBody(contentType: MediaType? = null): RequestBody = RequestBody(this, contentType)

object MultipartBody {
    /** One file of a multipart upload (okhttp3.MultipartBody.Part). */
    class Part internal constructor(val name: String, val fileName: String?, val body: RequestBody) {
        companion object {
            fun createFormData(name: String, filename: String?, body: RequestBody): Part = Part(name, filename, body)
            fun createFormData(name: String, value: String): Part = Part(name, null, value.toRequestBody())
        }
    }
}

/** A response's bytes (okhttp3.ResponseBody). */
class ResponseBody @PublishedApi internal constructor(private val data: ByteArray, val contentType: String?) : AutoCloseable {
    fun bytes(): ByteArray = data
    fun string(): String = data.decodeToString()
    fun contentLength(): Long = data.size.toLong()
    override fun close() {}
}

/** Response headers, looked up without regard to case (okhttp3.Headers). */
class Headers internal constructor(private val values: Map<String, List<String>>) {
    operator fun get(name: String): String? =
        values.entries.firstOrNull { it.key.equals(name, ignoreCase = true) }?.value?.firstOrNull()
}

/** retrofit2.Response: the whole answer, also when it is not a success. */
class Response<T> @PublishedApi internal constructor(
    private val code: Int,
    private val body: T?,
    private val errorBody: ResponseBody?,
    private val headers: Headers,
) {
    val isSuccessful: Boolean get() = code in 200..299
    fun code(): Int = code
    fun body(): T? = body
    fun errorBody(): ResponseBody? = errorBody
    fun headers(): Headers = headers
}

/** retrofit2.HttpException: the server answered, but not with a success. */
class HttpException(private val response: Response<*>) : Exception("HTTP ${response.code()}") {
    fun code(): Int = response.code()
    fun response(): Response<*>? = response
}

/** java.io.IOException: the server could not be reached (no internet, time-out, broken connection). */
open class IOException(message: String? = null, cause: Throwable? = null) : Exception(message, cause)
