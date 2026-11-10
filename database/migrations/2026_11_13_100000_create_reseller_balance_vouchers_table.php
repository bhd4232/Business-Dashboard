<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The voucher (payment receipt) staff create when they pay a reseller's
 * zero-condition order from the reseller's own balance: what was taken from
 * the deposit and from the earnings. It is also the ledger of the earnings
 * spent this way (the deposit has its own entries).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reseller_balance_vouchers')) {
            return;
        }

        Schema::create('reseller_balance_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('voucher_number', 40);
            $table->decimal('product_amount', 12, 2)->default(0);
            $table->decimal('delivery_charge', 12, 2)->default(0);
            $table->decimal('from_deposit', 12, 2)->default(0);
            $table->decimal('from_earnings', 12, 2)->default(0);
            $table->decimal('earnings_returned', 12, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'voucher_number'], 'rbv_company_number_unique');
            $table->index(['customer_id', 'created_at'], 'rbv_customer_created_idx');
            $table->index('order_id', 'rbv_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_balance_vouchers');
    }
};
