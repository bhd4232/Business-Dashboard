package com.zamzamint.ims.data

import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class AppUpdateTest {
    private val noActions = object : AppUpdate.Actions {
        override fun download() = Unit
        override fun install() = Unit
        override fun allowInstalls() = Unit
    }

    @After
    fun reset() {
        AppUpdate.state = AppUpdate.State.None
        AppUpdate.actions = null
        AppUpdate.showAgain()
    }

    @Test
    fun nothing_shows_without_a_newer_release_or_without_the_android_updater() {
        assertFalse(AppUpdate.visible)
        AppUpdate.state = AppUpdate.State.Available(4)
        assertFalse("the web app has no updater, so no window", AppUpdate.visible)
        AppUpdate.actions = noActions
        assertTrue(AppUpdate.visible)
    }

    @Test
    fun later_hides_that_version_until_a_step_needs_the_person_again() {
        AppUpdate.actions = noActions
        AppUpdate.state = AppUpdate.State.Downloading(4, 30)
        AppUpdate.later()
        assertFalse(AppUpdate.visible)
        AppUpdate.state = AppUpdate.State.Downloading(4, 60)
        assertFalse("still hidden while it downloads", AppUpdate.visible)
        AppUpdate.state = AppUpdate.State.Available(5)
        assertTrue("a newer version asks again", AppUpdate.visible)
        AppUpdate.later()
        AppUpdate.state = AppUpdate.State.NeedsPermission(5)
        AppUpdate.showAgain()
        assertTrue(AppUpdate.visible)
    }

    @Test
    fun percent_is_whole_and_unknown_until_the_size_is_known() {
        assertNull(AppUpdate.percent(100, -1))
        assertNull(AppUpdate.percent(0, 0))
        assertEquals(0, AppUpdate.percent(0, 5_523_050))
        assertEquals(50, AppUpdate.percent(2_761_525, 5_523_050))
        assertEquals(100, AppUpdate.percent(6_000_000, 5_523_050))
    }

    @Test
    fun the_release_number_is_read_from_the_latest_release_page_address() {
        assertEquals(5L, AppUpdate.versionFromReleaseUrl("https://github.com/bhd4232/zamzam-one-releases/releases/tag/5"))
        assertEquals(12L, AppUpdate.versionFromReleaseUrl("https://github.com/o/r/releases/tag/12/"))
        assertNull(AppUpdate.versionFromReleaseUrl("https://github.com/o/r/releases"))
        assertNull(AppUpdate.versionFromReleaseUrl("https://github.com/o/r/releases/tag/test-123"))
        assertNull(AppUpdate.versionFromReleaseUrl(null))
    }

    @Test
    fun the_agent_switch_is_read_from_the_address() {
        assertTrue(AppUpdate.wantedBy("?agent=update"))
        assertTrue(AppUpdate.wantedBy("?x=1&agent=update"))
        assertFalse(AppUpdate.wantedBy("?agent=sample"))
        assertFalse(AppUpdate.wantedBy(""))
    }
}
