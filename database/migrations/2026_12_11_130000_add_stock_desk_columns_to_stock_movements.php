<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The stock desk (Noor Solar move, step 1b part 2): staff record goods in, a sale, a return or a count correction in a
 * few taps, as on the Noor Solar website. The movement itself stays a row of the existing ledger; these columns keep
 * what the website's StockMovement also kept: the price of one piece, the buyer's name and phone, the lead the sale
 * belongs to and who recorded it. All are optional, so every existing movement is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['company_id', 'type', 'created_at'], 'stock_movements_company_type_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex('stock_movements_company_type_created_idx');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('lead_id');
            $table->dropColumn(['unit_price', 'customer_name', 'customer_phone']);
        });
    }
};
