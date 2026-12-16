<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Outreach on leads (Noor Solar move, step 1b): staff log each call, WhatsApp, e-mail or visit with its outcome.
 * "Reached" stamps `last_contacted_at` / `last_contacted_by` and resets `contact_attempts`; "No answer" adds one to
 * `contact_attempts`. The attempt itself is a `lead_activities` row whose `type` is the channel and `outcome` the answer.
 * The follow-up date stays `leads.next_follow_up_at` (with its reminder command).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->unsignedSmallInteger('contact_attempts')->default(0);
            $table->timestamp('last_contacted_at')->nullable();
            $table->foreignId('last_contacted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['company_id', 'last_contacted_at'], 'leads_last_contacted_idx');
        });

        Schema::table('lead_activities', function (Blueprint $table): void {
            $table->string('outcome', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lead_activities', function (Blueprint $table): void {
            $table->dropColumn('outcome');
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->dropIndex('leads_last_contacted_idx');
            $table->dropConstrainedForeignId('last_contacted_by');
            $table->dropColumn(['contact_attempts', 'last_contacted_at']);
        });
    }
};
