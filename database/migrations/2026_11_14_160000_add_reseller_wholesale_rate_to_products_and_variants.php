<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner request 2026-11-11: a product or variation can carry an explicit
 * reseller wholesale rate. The portal uses it instead of deriving the rate
 * from a wholesale tier (a tier can be missing or not recognised even when
 * the owner has set a wholesale price). Empty keeps the old tier/sale-price
 * rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'reseller_wholesale_rate')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->decimal('reseller_wholesale_rate', 12, 2)->nullable()->after('sale_price');
            });
        }

        if (! Schema::hasColumn('product_variants', 'reseller_wholesale_rate')) {
            Schema::table('product_variants', function (Blueprint $table): void {
                $table->decimal('reseller_wholesale_rate', 12, 2)->nullable()->after('sale_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'reseller_wholesale_rate')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropColumn('reseller_wholesale_rate');
            });
        }

        if (Schema::hasColumn('product_variants', 'reseller_wholesale_rate')) {
            Schema::table('product_variants', function (Blueprint $table): void {
                $table->dropColumn('reseller_wholesale_rate');
            });
        }
    }
};
