<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Open portal as reseller" on StorX (2026-12-31): the StorX panel login that a staff member's one-time link made
 * carries that staff member, so what they do there is recorded under their name, as on the old portal. Empty for
 * every login a reseller makes themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('storefront_customer_tokens', 'staff_user_id')) {
            Schema::table('storefront_customer_tokens', function (Blueprint $table): void {
                $table->unsignedBigInteger('staff_user_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('storefront_customer_tokens', 'staff_user_id')) {
            Schema::table('storefront_customer_tokens', function (Blueprint $table): void {
                $table->dropColumn('staff_user_id');
            });
        }
    }
};
