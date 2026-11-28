<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A sample a wholesale customer took (or was sent) with an order, recorded under that order (owner request
        // 2026-11-28). What was given is kept as lines in `items` ({product_id, name, quantity}); the name is always
        // written down, so the record still reads right when a product is renamed or removed.
        Schema::create('order_samples', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->date('given_on');
            $table->string('handed_over', 20)->default('office');
            $table->string('taken_by')->nullable();
            $table->json('items');
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['order_id', 'given_on'], 'order_samples_order_given_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_samples');
    }
};
