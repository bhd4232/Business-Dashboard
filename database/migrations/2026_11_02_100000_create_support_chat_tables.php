<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support chat on the website and on every dashboard (19_SUPPORT_CHAT_PLAN.md).
 * Every row belongs to one company AND one surface (website, reseller, investor,
 * ims_office, trade); owner_key says who may read the thread.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_chat_threads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('surface', 24);
            // "visitor:<sha256 of the browser token>" or "<guard>:<account id>".
            $table->string('owner_key', 100);
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('status', 12)->default('open');
            $table->timestamp('asked_person_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'surface', 'owner_key', 'status'], 'support_threads_owner_idx');
            $table->index(['company_id', 'surface', 'asked_person_at'], 'support_threads_person_idx');
        });

        Schema::create('support_chat_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('thread_id')->constrained('support_chat_threads')->cascadeOnDelete();
            $table->string('surface', 24);
            $table->string('role', 12);
            $table->text('body');
            // greeting | contact | saved_answer | guide | ai | fallback | visitor
            $table->string('source', 24)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['thread_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_chat_messages');
        Schema::dropIfExists('support_chat_threads');
    }
};
