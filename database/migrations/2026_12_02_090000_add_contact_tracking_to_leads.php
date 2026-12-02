<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Reached out" tracking of a lead, as the Noor Solar website's staff app kept it on a quotation request (Noor Solar
 * move): when staff last reached the person and who did, and how many tries since then got no answer. The follow-up
 * date and its reminder already live in `next_follow_up_at` / `follow_up_reminded_at`. Nothing changes for a lead
 * nobody has recorded a contact on: the columns are empty and the counter is 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->timestamp('last_contacted_at')->nullable();
            $table->string('last_contacted_by', 191)->nullable();
            $table->unsignedSmallInteger('contact_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropColumn(['last_contacted_at', 'last_contacted_by', 'contact_attempts']);
        });
    }
};
