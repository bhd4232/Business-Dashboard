<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_extra_shipments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 30);
            $table->string('charge_paid_by', 20)->default('none');
            $table->decimal('delivery_charge', 12, 2)->default(0);
            $table->string('courier_name')->nullable();
            $table->string('tracking_id')->nullable();
            $table->string('tracking_link', 1000)->nullable();
            $table->date('sent_on');
            $table->text('note')->nullable();
            $table->json('proofs')->nullable();
            $table->decimal('reseller_charged', 12, 2)->default(0);
            $table->foreignId('order_cost_id')->nullable()->constrained('order_costs')->nullOnDelete();
            $table->foreignId('reseller_deposit_entry_id')->nullable()->constrained('reseller_deposit_entries', indexName: 'oes_deposit_entry_fk')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->timestamps();

            $table->index(['order_id', 'sent_on'], 'oes_order_sent_idx');
        });

        Schema::create('order_extra_shipment_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_extra_shipment_id')->constrained('order_extra_shipments')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_extra_shipment_items');
        Schema::dropIfExists('order_extra_shipments');
    }
};
