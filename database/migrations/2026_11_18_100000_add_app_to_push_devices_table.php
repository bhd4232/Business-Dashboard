<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which Android app registered the phone: the ERP app (`erp`, every device that existed before) or ZamZam Mail
     * (`mail`, docs/mail-android-app-plan.md step 3). Mail devices get email alerts only.
     */
    public function up(): void
    {
        Schema::table('push_devices', function (Blueprint $table): void {
            $table->string('app', 16)->default('erp')->after('platform');
        });
    }

    public function down(): void
    {
        Schema::table('push_devices', function (Blueprint $table): void {
            $table->dropColumn('app');
        });
    }
};
