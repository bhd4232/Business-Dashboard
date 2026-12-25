package com.zamzamint.ims.ui.auth

import org.junit.Assert.assertEquals
import org.junit.Test

/** A pop-up never shows raw HTML: the server's reason is plain words (owner 2026-12-14). */
class PlainReasonTest {
    @Test
    fun plainTextStaysAsItIs() {
        assertEquals("The investor's KYC is not verified yet.", plainReason("The investor's KYC is not verified yet."))
    }

    @Test
    fun tagsScriptsAndEntitiesAreTakenOut() {
        val html = "<html><head><style>body{color:red}</style><script>alert(1)</script></head>" +
            "<body><h1>Server&nbsp;Error</h1>\n<p>Stock &amp; godown &lt;Main&gt; is closed</p></body></html>"
        assertEquals("Server Error Stock & godown <Main> is closed", plainReason(html))
    }

    @Test
    fun onlyTagsMeansEmpty() {
        assertEquals("", plainReason("<div>  <br/> </div>"))
    }
}
