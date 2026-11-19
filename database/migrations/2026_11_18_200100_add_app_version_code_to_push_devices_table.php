<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The installed Android versionCode of a registered device, so the "new app version" push goes only to phones that are
 * behind (owner request 2026-11-16). `app_version` stays the human version name.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('push_devices', 'app_version_code')) {
            Schema::table('push_devices', function (Blueprint $table): void {
                $table->unsignedInteger('app_version_code')->nullable()->after('app_version');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('push_devices', 'app_version_code')) {
            Schema::table('push_devices', function (Blueprint $table): void {
                $table->dropColumn('app_version_code');
            });
        }
    }
};
