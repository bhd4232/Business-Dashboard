<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email inbox, Phase 2 step 13 (docs/email-inbox-plan.md): the AI answering mail by itself.
 *
 * - `email_messages.generated_by`: 'ai' on a message the AI sent on its own (shown as "Sent by AI"); empty for a person's.
 * - `email_messages.is_automated`: a received message that is itself machine mail (Auto-Submitted, bulk, list mail), which
 *   the AI never answers, so two machines cannot write to each other for ever.
 * - `email_ai_runs.kind`: 'suggest' (a person pressed Suggest reply) or 'auto'; `message_id` is the received message an
 *   automatic run was about and `contact` its sender. One automatic run per message, so a job that runs twice answers once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_messages', function (Blueprint $table): void {
            $table->string('generated_by', 10)->nullable()->after('user_id');
            $table->boolean('is_automated')->default(false)->after('generated_by');
        });

        Schema::table('email_ai_runs', function (Blueprint $table): void {
            $table->string('kind', 10)->default('suggest')->after('user_id');
            $table->foreignId('message_id')->nullable()->after('thread_id')->constrained('email_messages')->nullOnDelete();
            // The customer the run was about (automatic runs): the per-sender daily cap counts these.
            $table->string('contact', 190)->nullable()->after('subject');
            $table->unique(['message_id', 'kind'], 'email_ai_runs_once_unique');
            $table->index(['mailbox_id', 'contact', 'created_at'], 'email_ai_runs_contact_index');
        });
    }

    public function down(): void
    {
        Schema::table('email_ai_runs', function (Blueprint $table): void {
            $table->dropIndex('email_ai_runs_contact_index');
            $table->dropUnique('email_ai_runs_once_unique');
            $table->dropConstrainedForeignId('message_id');
            $table->dropColumn(['kind', 'contact']);
        });

        Schema::table('email_messages', function (Blueprint $table): void {
            $table->dropColumn(['generated_by', 'is_automated']);
        });
    }
};
