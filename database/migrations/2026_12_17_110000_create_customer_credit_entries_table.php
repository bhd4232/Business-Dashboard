<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A customer's credit (owner request 2026-12-17): money paid above an order's total stays with the customer and pays
 * later orders. One row per movement: + when an order is paid above its total (`overpayment`, kept up to date from
 * the order's Payments History), - when the credit pays an order (`used`, tied to that Payments History row).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_credit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_payment_id')->nullable()->constrained('order_payments', indexName: 'customer_credit_entries_payment_fk')->cascadeOnDelete();
            $table->string('type', 30);
            $table->decimal('amount', 14, 2);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'type'], 'customer_credit_entries_customer_type_idx');
            $table->index(['order_id', 'type'], 'customer_credit_entries_order_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_credit_entries');
    }
};
