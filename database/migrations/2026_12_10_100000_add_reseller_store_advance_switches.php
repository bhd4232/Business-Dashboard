<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request (2026-12-10): the mandatory online advance (new-customer delivery charge, pre-order, courier
        // risk) is ZamZam International's own rule. In a reseller's store it is now a switch: the company turns it on
        // for reseller stores (off by default), and each reseller may switch it off for their own store.
        Schema::table('storefront_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('storefront_settings', 'reseller_store_advance_enabled')) {
                $table->boolean('reseller_store_advance_enabled')->default(false);
            }
        });

        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'reseller_advance_enabled')) {
                $table->boolean('reseller_advance_enabled')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            if (Schema::hasColumn('storefront_settings', 'reseller_store_advance_enabled')) {
                $table->dropColumn('reseller_store_advance_enabled');
            }
        });

        Schema::table('customers', function (Blueprint $table): void {
            if (Schema::hasColumn('customers', 'reseller_advance_enabled')) {
                $table->dropColumn('reseller_advance_enabled');
            }
        });
    }
};
