package com.zamzamint.erp;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageInstaller;

/**
 * Android's answer to the update AppUpdateBridge handed to the PackageInstaller: "needs the person's confirmation", then
 * success or the reason it failed. Not exported: only the system's PendingIntent reaches it.
 */
public class AppUpdateReceiver extends BroadcastReceiver {

    public static final String ACTION = "com.zamzamint.erp.APP_UPDATE_RESULT";

    @Override
    public void onReceive(Context context, Intent intent) {
        int status = intent.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE);
        Intent confirmation = null;

        if (status == PackageInstaller.STATUS_PENDING_USER_ACTION) {
            confirmation = intent.getParcelableExtra(Intent.EXTRA_INTENT);
        }

        AppUpdateBridge.onInstallerResult(status, confirmation);
    }
}
