<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * companies.storx_buyer_sms_enabled: while on, the customer of a reseller's store is texted about their order in the
 * store's name (owner 2027-01-01). Off until the company switches it on, because each message costs money.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('companies', 'storx_buyer_sms_enabled')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->boolean('storx_buyer_sms_enabled')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('companies', 'storx_buyer_sms_enabled')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->dropColumn('storx_buyer_sms_enabled');
            });
        }
    }
};
