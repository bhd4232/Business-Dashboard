<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per call to an AI service (and per call a monthly budget stopped): what it was for, the model, whether it
 * worked, how much it used and what it probably cost. No prompt and no answer are stored here. Index names are
 * written out: MySQL allows 64 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('feature', 40);
            $table->string('provider', 120)->nullable();
            $table->string('model', 190)->nullable();
            // ok | cut_off | refused | failed | blocked
            $table->string('status', 20);
            $table->string('error', 500)->nullable();
            $table->unsignedBigInteger('input_tokens')->nullable();
            $table->unsignedBigInteger('output_tokens')->nullable();
            // Pictures or videos made.
            $table->unsignedInteger('units')->nullable();
            // Null when no price is known for it.
            $table->decimal('cost_usd', 14, 6)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at'], 'ai_usage_company_created_index');
            $table->index(['company_id', 'feature', 'created_at'], 'ai_usage_company_feature_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};
