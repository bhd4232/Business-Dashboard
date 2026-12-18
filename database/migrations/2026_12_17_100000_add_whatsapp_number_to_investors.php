<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner 2026-12-17: an investor's own WhatsApp number, kept apart from the phone (it is often a
        // different number). The app's investor page opens WhatsApp with it; empty = not given.
        Schema::table('investors', function (Blueprint $table): void {
            if (! Schema::hasColumn('investors', 'whatsapp_number')) {
                $table->string('whatsapp_number', 40)->nullable()->after('phone');
            }
        });
    }

    public function down(): void
    {
        Schema::table('investors', function (Blueprint $table): void {
            if (Schema::hasColumn('investors', 'whatsapp_number')) {
                $table->dropColumn('whatsapp_number');
            }
        });
    }
};
