package com.zamzamint.ims.ui.pages

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.LocalDate

/** The KYC page's NID number and date-of-birth checks (the "Send for checking" button waits on them). */
class KycInputTest {
    @Test
    fun bangla_digits_become_ascii() {
        assertEquals("1990123456", asciiDigits("১৯৯০১২৩৪৫৬"))
        assertEquals("12-ab", asciiDigits("১2-ab"))
    }

    @Test
    fun birth_date_needs_a_real_day_and_eighteen_years() {
        assertTrue(isBirthDate("1990-01-31"))
        assertTrue(isBirthDate(LocalDate.now().minusYears(18).toString()))
        assertFalse(isBirthDate(LocalDate.now().minusYears(18).plusDays(1).toString()))
        assertFalse(isBirthDate("1990-02-30"))
        assertFalse(isBirthDate("31/01/1990"))
        assertFalse(isBirthDate(""))
    }
}
