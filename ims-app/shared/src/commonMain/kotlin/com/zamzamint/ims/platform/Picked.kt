package com.zamzamint.ims.platform

/**
 * Reads a chosen file for sending: its name, type and bytes. Null when it cannot be read, is empty or
 * is over [maxBytes]. [fallbackName] when the platform gives no name; [guessType] fills a missing type
 * from the name (".png" → image/png …), else [defaultMime].
 */
suspend fun PlatformFile.readPicked(
    maxBytes: Long,
    fallbackName: String,
    defaultMime: String = "application/octet-stream",
    guessType: Boolean = false,
): Triple<String, String, ByteArray>? {
    val bytes = runCatching { readBytes(maxBytes) }.getOrNull() ?: return null
    if (bytes.isEmpty() || bytes.size > maxBytes) return null
    val fileName = name.orEmpty().ifBlank { fallbackName }
    val type = mime.orEmpty().ifBlank {
        val guessed = if (guessType) mimeFor(fileName) else "application/octet-stream"
        if (guessed == "application/octet-stream") defaultMime else guessed
    }
    return Triple(fileName, type, bytes)
}
