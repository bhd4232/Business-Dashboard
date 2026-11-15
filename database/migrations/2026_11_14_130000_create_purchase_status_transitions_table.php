<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_status_transitions')) {
            return;
        }

        Schema::create('purchase_status_transitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('source', 30)->default('workflow');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'purchase_id', 'created_at'], 'purchase_status_history_index');
            $table->index(['company_id', 'to_status', 'created_at'], 'purchase_status_target_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_status_transitions');
    }
};
