<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Replies from the ERP on a QR-linked WhatsApp number (owner decision 2026-12-23,
 * docs/whatsapp-web-rules.md): a per-channel switch with the accepted risk, the
 * AI's own switch, the sending limits, why sending is paused, and the chat of a
 * customer who asked to stop.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_channels', function (Blueprint $table): void {
            $table->boolean('web_send_enabled')->default(false);
            $table->boolean('web_ai_enabled')->default(false);
            $table->timestamp('web_send_accepted_at')->nullable();
            $table->foreignId('web_send_accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('web_send_limits')->nullable();
            $table->timestamp('web_send_paused_at')->nullable();
            $table->string('web_send_pause_reason', 40)->nullable();
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->timestamp('opted_out_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversation_channels', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('web_send_accepted_by');
            $table->dropColumn(['web_send_enabled', 'web_ai_enabled', 'web_send_accepted_at', 'web_send_limits', 'web_send_paused_at', 'web_send_pause_reason']);
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropColumn('opted_out_at');
        });
    }
};
