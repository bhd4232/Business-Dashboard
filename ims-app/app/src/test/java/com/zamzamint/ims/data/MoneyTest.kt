package com.zamzamint.ims.data

import org.junit.Assert.assertEquals
import org.junit.Test

class MoneyTest {

    @Test
    fun full_formatsBdtWithSouthAsianGrouping() {
        assertEquals("৳25,00,000", Money.full("2500000"))
        assertEquals("৳1,00,00,000", Money.full("10000000"))
        assertEquals("৳1,25,000", Money.full("125000"))
        assertEquals("৳1,000", Money.full("1000"))
    }

    @Test
    fun full_formatsSmallNumbersWithoutCommas() {
        assertEquals("৳0", Money.full("0"))
        assertEquals("৳5", Money.full("5"))
        assertEquals("৳42", Money.full("42"))
        assertEquals("৳999", Money.full("999"))
    }

    @Test
    fun full_formatsNegativeAmounts() {
        assertEquals("-৳25,00,000", Money.full("-2500000"))
        assertEquals("-৳500", Money.full("-500"))
        assertEquals("-$1,250", Money.full("-1250", "USD"))
    }

    @Test
    fun full_roundsDecimalsHalfUp() {
        assertEquals("৳1,235", Money.full("1234.5"))
        assertEquals("৳1,234", Money.full("1234.4"))
        assertEquals("-৳1,235", Money.full("-1234.5"))
        assertEquals("৳1", Money.full("0.5"))
        assertEquals("৳1,000", Money.full("999.5"))
    }

    @Test
    fun full_formatsUsdAndCnyWithThousandsGrouping() {
        assertEquals("$2,500,000", Money.full("2500000", "USD"))
        assertEquals("¥2,500,000", Money.full("2500000", "CNY"))
        assertEquals("$1,234", Money.full("1234", "usd"))
        assertEquals("৳25,00,000", Money.full("2500000", "bdt"))
    }

    @Test
    fun full_formatsUnknownCurrencyWithPrefixAndThousandsGrouping() {
        assertEquals("EUR 2,500,000", Money.full("2500000", "EUR"))
        assertEquals("GBP 500", Money.full("500", "GBP"))
    }

    @Test
    fun full_returnsInvalidInputUnchanged() {
        assertEquals("abc", Money.full("abc"))
        assertEquals("", Money.full(""))
        assertEquals("12,345", Money.full("12,345"))
    }

    @Test
    fun short_formatsCroreLakhAndThousandForBdt() {
        assertEquals("৳1Cr", Money.short("10000000"))
        assertEquals("৳8.5Cr", Money.short("85000000"))
        assertEquals("৳50L", Money.short("5000000"))
        assertEquals("৳1.3L", Money.short("125000"))
        assertEquals("৳80K", Money.short("80000"))
        assertEquals("৳1.5K", Money.short("1500"))
        assertEquals("৳1K", Money.short("1000"))
    }

    @Test
    fun short_formatsNegativeBdtAmounts() {
        assertEquals("৳-2.5Cr", Money.short("-25000000"))
        assertEquals("৳-5L", Money.short("-500000"))
        assertEquals("৳-1.5K", Money.short("-1500"))
    }

    @Test
    fun short_delegatesBelowThousandToFull() {
        assertEquals("৳999", Money.short("999"))
        assertEquals("৳0", Money.short("0"))
        assertEquals("-৳500", Money.short("-500"))
    }

    @Test
    fun short_delegatesNonBdtCurrenciesToFull() {
        assertEquals("$2,500,000", Money.short("2500000", "USD"))
        assertEquals("¥1,500,000", Money.short("1500000", "CNY"))
        assertEquals("EUR 50,000", Money.short("50000", "EUR"))
    }

    @Test
    fun short_returnsInvalidInputUnchanged() {
        assertEquals("abc", Money.short("abc"))
        assertEquals("", Money.short(""))
    }

    @Test
    fun banglaLocale_formatsDigitsInBanglaWithoutChangingValue() {
        val prev = java.util.Locale.getDefault()
        try {
            java.util.Locale.setDefault(java.util.Locale.forLanguageTag("bn"))
            assertEquals("৳২৫,০০,০০০", Money.full("2500000"))
            assertEquals("-৳১,২৩৫", Money.full("-1234.5"))
            assertEquals("$1,234".replace('1', '১').replace('2', '২').replace('3', '৩').replace('4', '৪'), Money.full("1234", "USD"))
            assertEquals("৳৮.৫ কোটি", Money.short("85000000"))
            assertEquals("৳৫০ লাখ", Money.short("5000000"))
            assertEquals("৳৮০ হাজার", Money.short("80000"))
            assertEquals("৳৯৯৯", Money.short("999"))
            assertEquals("১২টি অর্ডার", Money.digits("12টি অর্ডার"))
        } finally {
            java.util.Locale.setDefault(prev)
        }
    }
}
