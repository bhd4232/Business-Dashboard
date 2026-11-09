<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The selling (market) price the admin suggests to resellers for a product
 * without variations. Empty keeps today's behaviour: the product's own selling
 * price is the suggestion (variations already have this column).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'reseller_suggested_price')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->decimal('reseller_suggested_price', 12, 2)->nullable()->after('sale_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'reseller_suggested_price')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropColumn('reseller_suggested_price');
            });
        }
    }
};
