<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email inbox audit (owner request 2026-11-05): `email_messages.auth_failed` is true for a received message whose
 * sender check (SPF / DMARC, written in the mail by the receiving server) failed: the "From" may be forged. Staff see a
 * warning on it and the AI never answers it. A message with no check result in it is not marked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_messages', function (Blueprint $table): void {
            $table->boolean('auth_failed')->default(false)->after('is_automated');
        });
    }

    public function down(): void
    {
        Schema::table('email_messages', function (Blueprint $table): void {
            $table->dropColumn('auth_failed');
        });
    }
};
