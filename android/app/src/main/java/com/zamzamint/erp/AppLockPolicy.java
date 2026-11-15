package com.zamzamint.erp;

/**
 * When ZamZam Mail asks for the phone's unlock again. Kept free of Android
 * classes so it can be unit-tested on a plain JVM (AppLockPolicyTest).
 */
final class AppLockPolicy {

    /**
     * How long staff can leave the app (answer a call, pick a file to attach,
     * look at another app) and come back without being asked again.
     */
    static final long GRACE_MS = 60_000L;

    private AppLockPolicy() {}

    /**
     * @param alreadyLocked the app is locked now and has not been unlocked
     * @param stoppedAtMs   SystemClock.elapsedRealtime() when the app left the
     *                      foreground, or -1 if it has not left since the last unlock
     * @param nowMs         SystemClock.elapsedRealtime() now
     * @param graceMs       time away that is still allowed
     */
    static boolean mustLock(boolean alreadyLocked, long stoppedAtMs, long nowMs, long graceMs) {
        if (alreadyLocked) {
            return true;
        }

        if (stoppedAtMs < 0) {
            return false;
        }

        long away = nowMs - stoppedAtMs;

        // A clock that went backwards cannot prove the app was away briefly.
        return away < 0 || away > graceMs;
    }
}
