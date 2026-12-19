<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The site's default share picture (1200×630): the preview Facebook / WhatsApp show for the home page and the category
 * pages of the Next.js site (`GET /site` → `seo.og_image_url`). One per site row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->string('og_image')->nullable()->after('favicon');
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn('og_image');
        });
    }
};
