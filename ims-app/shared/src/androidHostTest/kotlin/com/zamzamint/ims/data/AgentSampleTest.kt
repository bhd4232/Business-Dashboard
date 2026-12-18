package com.zamzamint.ims.data

import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** The sample sign-in buttons are hidden from people; only an agent's switch shows them (owner 2026-12-17). */
class AgentSampleTest {
    @Test
    fun hiddenUntilAnAgentAsks() {
        assertFalse(AgentSample.unlocked)
    }

    @Test
    fun theWebSwitchIsTheExactQuery() {
        assertTrue(AgentSample.wantedBy("?agent=sample"))
        assertTrue(AgentSample.wantedBy("?lang=bn&agent=sample"))
        assertFalse(AgentSample.wantedBy(""))
        assertFalse(AgentSample.wantedBy("?agent=samples"))
        assertFalse(AgentSample.wantedBy("?agent=sample1&x=agent"))
        assertFalse(AgentSample.wantedBy("?sample"))
    }
}
