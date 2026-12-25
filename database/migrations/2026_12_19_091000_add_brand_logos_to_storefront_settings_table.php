<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The website's brand logos and "Top brands" order (`GET /api/v1/storefront/brands`): a list of
 * {brand, logo} on the site row, in the owner's order. The brands themselves come from the products' Brand field.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->json('brand_logos')->nullable()->after('og_image');
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn('brand_logos');
        });
    }
};
