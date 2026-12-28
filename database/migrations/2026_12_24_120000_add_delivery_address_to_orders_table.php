<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The address typed on an order whose buyer's record may not be changed by an order form
 * (the phone belongs to an account that signs in). Empty = the customer's own address.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'delivery_address')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->text('delivery_address')->nullable()->after('customer_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'delivery_address')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->dropColumn('delivery_address');
            });
        }
    }
};
