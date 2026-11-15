package com.zamzamint.erp;

import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class AppLockPolicyTest {

    private static final long GRACE = 60_000L;

    @Test
    public void staysLockedUntilUnlocked() {
        assertTrue(AppLockPolicy.mustLock(true, -1, 5_000, GRACE));
        assertTrue(AppLockPolicy.mustLock(true, 4_000, 5_000, GRACE));
    }

    @Test
    public void doesNotLockBeforeTheAppEverLeftTheForeground() {
        assertFalse(AppLockPolicy.mustLock(false, -1, 9_000_000, GRACE));
    }

    @Test
    public void doesNotLockForABriefAbsence() {
        assertFalse(AppLockPolicy.mustLock(false, 100_000, 130_000, GRACE));
        assertFalse(AppLockPolicy.mustLock(false, 100_000, 160_000, GRACE));
    }

    @Test
    public void locksAfterTheGracePeriod() {
        assertTrue(AppLockPolicy.mustLock(false, 100_000, 160_001, GRACE));
    }

    @Test
    public void locksWhenTheClockWentBackwards() {
        assertTrue(AppLockPolicy.mustLock(false, 100_000, 90_000, GRACE));
    }
}
