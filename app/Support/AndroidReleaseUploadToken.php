<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The secret the CI job uses to hand a freshly built APK to the ERP (POST /api/android-releases). Per CLAUDE.md an external
 * credential is an admin-managed settings field, not deployment config: a super admin generates it on the App releases
 * page, sees it once, and puts it into the GitHub secret ERP_APK_UPLOAD_TOKEN. Only its SHA-256 is stored, so the stored
 * value cannot be used to upload anything. Global (one app for every company), like FirebaseSettings.
 */
class AndroidReleaseUploadToken
{
    public const SETTING_KEY = 'android_release.upload_token_hash';

    public const SETTING_CREATED_AT = 'android_release.upload_token_created_at';

    public static function schemaIsReady(): bool
    {
        return Schema::hasTable('app_settings');
    }

    public static function exists(): bool
    {
        return self::schemaIsReady() && filled(AppSetting::getValue(self::SETTING_KEY));
    }

    public static function createdAt(): ?string
    {
        return self::schemaIsReady() ? AppSetting::getValue(self::SETTING_CREATED_AT) : null;
    }

    /** Makes a new token (the old one stops working at once) and returns it: the only time it can be read. */
    public static function generate(): string
    {
        $token = 'zzapk_'.Str::random(48);

        AppSetting::setValue(self::SETTING_KEY, hash('sha256', $token));
        AppSetting::setValue(self::SETTING_CREATED_AT, now()->toIso8601String());

        return $token;
    }

    public static function revoke(): void
    {
        AppSetting::setValue(self::SETTING_KEY, '');
        AppSetting::setValue(self::SETTING_CREATED_AT, '');
    }

    public static function matches(?string $token): bool
    {
        if (! self::schemaIsReady() || blank($token)) {
            return false;
        }

        $stored = (string) AppSetting::getValue(self::SETTING_KEY);

        return $stored !== '' && hash_equals($stored, hash('sha256', $token));
    }
}
