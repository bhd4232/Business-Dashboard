<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Firebase (FCM) token of the phone a sign-in of the IMS app runs on. It lives on the
 * sign-in itself, so signing out, an idle expiry or a revoked sign-in also ends the pushes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_app_tokens', function (Blueprint $table): void {
            $table->text('push_token')->nullable()->after('device_name');
            $table->string('push_token_hash', 64)->nullable()->after('push_token');
            $table->index('push_token_hash', 'mobile_app_tokens_push_hash_idx');
        });
    }

    public function down(): void
    {
        Schema::table('mobile_app_tokens', function (Blueprint $table): void {
            $table->dropIndex('mobile_app_tokens_push_hash_idx');
            $table->dropColumn(['push_token', 'push_token_hash']);
        });
    }
};
