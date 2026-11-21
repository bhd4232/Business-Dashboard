<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request (2026-11-20): a reseller's withdrawal request makes a payout voucher for the person who pays
        // the resellers. Reseller Settings names that person; empty means the first super admin.
        Schema::table('storefront_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('storefront_settings', 'reseller_payout_user_id')) {
                $table->foreignId('reseller_payout_user_id')->nullable()->after('reseller_min_withdrawal')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            if (Schema::hasColumn('storefront_settings', 'reseller_payout_user_id')) {
                $table->dropConstrainedForeignId('reseller_payout_user_id');
            }
        });
    }
};
