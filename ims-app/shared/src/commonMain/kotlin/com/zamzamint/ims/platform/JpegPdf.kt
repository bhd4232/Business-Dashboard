package com.zamzamint.ims.platform

/**
 * Builds a PDF with one JPEG picture per page (the web app's document scanner, WEB-IPHONE-PLAN.md §2).
 * Each page is as wide as A4 (595 pt) and as tall as the picture needs, so nothing is cropped.
 * The JPEG bytes go in unchanged (DCTDecode), so the PDF is barely bigger than the photos.
 */
object JpegPdf {
    private const val PAGE_WIDTH = 595.0

    /** Width and height of a JPEG from its SOF marker, or null when [jpeg] is not a JPEG. */
    fun size(jpeg: ByteArray): Pair<Int, Int>? {
        if (jpeg.size < 4 || jpeg[0] != 0xFF.toByte() || jpeg[1] != 0xD8.toByte()) return null
        var i = 2
        while (i + 9 < jpeg.size) {
            if (jpeg[i] != 0xFF.toByte()) { i++; continue }
            val marker = jpeg[i + 1].toInt() and 0xFF
            val length = ((jpeg[i + 2].toInt() and 0xFF) shl 8) or (jpeg[i + 3].toInt() and 0xFF)
            // SOF0..SOF15, except DHT (C4), JPG (C8) and DAC (CC).
            if (marker in 0xC0..0xCF && marker != 0xC4 && marker != 0xC8 && marker != 0xCC) {
                val height = ((jpeg[i + 5].toInt() and 0xFF) shl 8) or (jpeg[i + 6].toInt() and 0xFF)
                val width = ((jpeg[i + 7].toInt() and 0xFF) shl 8) or (jpeg[i + 8].toInt() and 0xFF)
                return if (width > 0 && height > 0) width to height else null
            }
            i += 2 + length
        }
        return null
    }

    fun build(pages: List<ByteArray>): ByteArray {
        val sized = pages.mapNotNull { jpeg -> size(jpeg)?.let { jpeg to it } }
        val out = Out()
        val offsets = mutableListOf<Int>()
        fun obj(text: String) { offsets += out.size; out.text(text) }

        out.text("%PDF-1.4\n%âãÏÓ\n")
        // 1: catalog, 2: page tree, then per page: page, image, contents.
        obj("1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n")
        val kids = sized.indices.joinToString(" ") { "${3 + it * 3} 0 R" }
        obj("2 0 obj\n<< /Type /Pages /Kids [$kids] /Count ${sized.size} >>\nendobj\n")
        sized.forEachIndexed { index, (jpeg, dims) ->
            val (w, h) = dims
            val page = 3 + index * 3
            val pageHeight = PAGE_WIDTH * h / w
            val pw = fmt(PAGE_WIDTH)
            val ph = fmt(pageHeight)
            obj("$page 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $pw $ph] /Resources << /XObject << /Im0 ${page + 1} 0 R >> >> /Contents ${page + 2} 0 R >>\nendobj\n")
            offsets += out.size
            out.text("${page + 1} 0 obj\n<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.size} >>\nstream\n")
            out.bytes(jpeg)
            out.text("\nendstream\nendobj\n")
            val draw = "q $pw 0 0 $ph 0 0 cm /Im0 Do Q"
            obj("${page + 2} 0 obj\n<< /Length ${draw.length} >>\nstream\n$draw\nendstream\nendobj\n")
        }
        val xref = out.size
        val count = offsets.size + 1
        out.text("xref\n0 $count\n0000000000 65535 f \n")
        offsets.forEach { out.text(it.toString().padStart(10, '0') + " 00000 n \n") }
        out.text("trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n")
        return out.toByteArray()
    }

    private fun fmt(v: Double): String {
        val r = kotlin.math.round(v * 100) / 100
        return if (r == kotlin.math.floor(r)) r.toLong().toString() else r.toString()
    }

    private class Out {
        private val chunks = ArrayList<ByteArray>()
        var size = 0; private set
        /** Latin-1 text (the PDF syntax is ASCII; the header's 4 high bytes mark it binary). */
        fun text(s: String) = bytes(ByteArray(s.length) { s[it].code.toByte() })
        fun bytes(b: ByteArray) { chunks += b; size += b.size }
        fun toByteArray(): ByteArray {
            val all = ByteArray(size)
            var at = 0
            for (c in chunks) { c.copyInto(all, at); at += c.size }
            return all
        }
    }
}
