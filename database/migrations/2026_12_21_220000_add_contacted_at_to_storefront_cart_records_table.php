<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_cart_records', function (Blueprint $table): void {
            // Phase 1: when the reseller marked this incomplete order as
            // contacted from their portal. Null = not contacted yet. A later
            // cart update by the customer must not clear it (StorefrontCart
            // only touches items/status/reminded_at/last_activity_at).
            if (! Schema::hasColumn('storefront_cart_records', 'contacted_at')) {
                $table->timestamp('contacted_at')->nullable()->after('reminder_count');
            }

            // The reseller incomplete-order list: own records, by status,
            // newest activity first.
            $table->index(
                ['reseller_customer_id', 'status', 'last_activity_at'],
                'storefront_cart_records_reseller_status_activity_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('storefront_cart_records', function (Blueprint $table): void {
            $table->dropIndex('storefront_cart_records_reseller_status_activity_index');

            if (Schema::hasColumn('storefront_cart_records', 'contacted_at')) {
                $table->dropColumn('contacted_at');
            }
        });
    }
};
