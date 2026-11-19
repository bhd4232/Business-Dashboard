<?php

namespace App\Services;

use App\Models\AndroidRelease;
use App\Models\PushDevice;
use App\Support\FirebasePushResult;
use Throwable;

/**
 * Tells the phones that are behind that a new Android app version can be installed (owner request 2026-11-16). One
 * notification per device when a super admin publishes a build. The web deployment "Upgrade App" push
 * (AppUpdatePushService) is a different thing: it is about the website part, this one is about the app itself.
 */
class AndroidReleasePushService
{
    public function __construct(protected FirebaseHttpV1Sender $firebase) {}

    /**
     * @return array{configured: bool, sent: int, stale: int, failed: int}
     */
    public function send(AndroidRelease $release): array
    {
        $report = ['configured' => $this->firebase->isConfigured(), 'sent' => 0, 'stale' => 0, 'failed' => 0];

        if (! $report['configured'] || ! $release->isPublished()) {
            return $report;
        }

        PushDevice::query()
            ->where('is_active', true)
            ->where('platform', 'android')
            ->where('app', PushDevice::APP_ERP)
            ->where(function ($query) use ($release): void {
                // A phone that never told us its version is behind by definition (it was registered before this existed).
                $query->whereNull('app_version_code')->orWhere('app_version_code', '<', $release->version_code);
            })
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->orderBy('id')
            ->eachById(function (PushDevice $device) use ($release, &$report): void {
                try {
                    $result = $this->firebase->send(
                        (string) $device->token,
                        __('New app version :version', ['version' => $release->version_name]),
                        __('Open the app update page and tap Update to install it.'),
                        [
                            'kind' => 'android-app-update',
                            'version_code' => (string) $release->version_code,
                            'version_name' => $release->version_name,
                            'action_url' => '/admin/android-app',
                        ],
                    );
                } catch (Throwable $exception) {
                    $result = FirebasePushResult::failed('FIREBASE_SEND_EXCEPTION', $exception->getMessage());
                }

                if ($result->wasSent()) {
                    $report['sent']++;

                    return;
                }

                if ($result->isStale()) {
                    $device->forceFill(['is_active' => false, 'disabled_at' => now(), 'last_error_code' => $result->errorCode, 'last_error_at' => now()])->save();
                    $report['stale']++;

                    return;
                }

                $device->forceFill(['last_error_code' => $result->errorCode, 'last_error_at' => now()])->save();
                $report['failed']++;
            });

        return $report;
    }
}
