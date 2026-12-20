<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A reseller's own store banners (owner decision 2026-12-20, item 11; docs/storefront-redesign DESIGN.md §0): the
 * company's Market Hub banners show in every reseller store, and a reseller may replace any of the nine with their own
 * from Portal → My Store. JSON keyed by banner position (1-9): image, heading, text, cta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->json('reseller_banners')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('reseller_banners');
        });
    }
};
