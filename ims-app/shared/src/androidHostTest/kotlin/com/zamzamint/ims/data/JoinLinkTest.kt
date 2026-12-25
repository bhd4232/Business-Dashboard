package com.zamzamint.ims.data

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class JoinLinkTest {
    private val token = "AbCdEfGhIjKlMnOpQrStUvWxYz0123456789AbCdEfGhIjKl"

    @Test
    fun takesTheTokenFromAnInviteLink() {
        assertEquals(token, JoinLink.tokenOf("https://ims.example.test/investor/join/$token"))
        assertEquals(token, JoinLink.tokenOf("  https://ims.example.test/investor/join/$token?business=3#x  "))
    }

    @Test
    fun acceptsABareToken() {
        assertEquals(token, JoinLink.tokenOf(token))
    }

    @Test
    fun refusesAnythingElse() {
        assertNull(JoinLink.tokenOf(""))
        assertNull(JoinLink.tokenOf("https://example.test/investor/login"))
        assertNull(JoinLink.tokenOf("short"))
        assertNull(JoinLink.tokenOf("https://example.test/join/has space and symbols!"))
    }
}
