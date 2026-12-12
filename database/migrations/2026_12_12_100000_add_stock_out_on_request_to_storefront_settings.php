<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Next.js site can keep a product that follows the stock on the website with an "On request" label when its stock
 * runs out, instead of hiding it (the Noor Solar website's rule: src/lib/inventory.ts AUTO_EMPTY_STATUS, "B2B: still
 * orderable"). Off by default, so zamzamint.com keeps hiding sold-out products (owner request 2026-11-05).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('storefront_settings') || Schema::hasColumn('storefront_settings', 'stock_out_on_request')) {
            return;
        }

        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->boolean('stock_out_on_request')->default(false);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('storefront_settings', 'stock_out_on_request')) {
            Schema::table('storefront_settings', function (Blueprint $table): void {
                $table->dropColumn('stock_out_on_request');
            });
        }
    }
};
