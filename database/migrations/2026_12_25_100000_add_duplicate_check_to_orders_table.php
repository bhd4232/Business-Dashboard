<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two orders of the same buyer for the same product on the same day are marked as possible duplicates (owner request
 * 2026-12-25). When somebody has looked and says they are separate orders, this is when and by whom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->timestamp('duplicate_checked_at')->nullable();
            // Null when the reseller said so in their portal: they are not a staff user.
            $table->foreignId('duplicate_checked_by')->nullable()->constrained('users', indexName: 'orders_duplicate_checked_by_fk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropForeign('orders_duplicate_checked_by_fk');
            $table->dropColumn(['duplicate_checked_at', 'duplicate_checked_by']);
        });
    }
};
