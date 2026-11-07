<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email inbox, Phase 2 step 11 (docs/email-inbox-plan.md): the log of "Suggest reply". One row each time a person asked
 * the AI for a draft (and each time the limits said no): who, which conversation, which model, how much text went
 * out, how many tokens, and the answer. Index names are written out: MySQL allows 64 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_ai_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mailbox_id')->constrained('email_mailboxes')->cascadeOnDelete();
            $table->foreignId('thread_id')->nullable()->constrained('email_threads')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // ok | empty | failed | blocked_person | blocked_day
            $table->string('status', 20);
            $table->string('error', 190)->nullable();
            $table->string('subject', 255)->nullable();
            $table->string('model', 120)->nullable();
            $table->unsignedInteger('prompt_chars')->default(0);
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->text('answer')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'mailbox_id', 'created_at'], 'email_ai_runs_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_ai_runs');
    }
};
