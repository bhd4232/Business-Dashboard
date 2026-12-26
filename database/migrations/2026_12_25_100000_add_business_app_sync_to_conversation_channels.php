<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_channels', function (Blueprint $table) {
            // A WhatsApp Business App (Coexistence) connection: the number, when it was
            // connected, and which of Meta's one-time contact / history syncs were asked for.
            $table->json('business_app_sync')->nullable()->after('connection_type');
        });
    }

    public function down(): void
    {
        Schema::table('conversation_channels', function (Blueprint $table) {
            $table->dropColumn('business_app_sync');
        });
    }
};
