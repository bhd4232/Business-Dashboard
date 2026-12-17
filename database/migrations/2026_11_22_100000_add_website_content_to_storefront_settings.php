<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The company-wide text, photos and links of the Next.js website that the old Noor Solar backend kept in its single
 * `site_config` setting and the ERP had no place for (Noor Solar move, step 2). Everything is nullable and empty by
 * default, so a site that does not use one of them sends nothing and looks as before.
 *
 * Texts with a Bangla version are plain columns with their Bangla text in `translations` (HasTranslations); the three
 * lists (`contact_lines`, `process_steps`, `business_photos`) are JSON, and a list item carries its own Bangla text
 * as `translations` inside the item.
 *
 * Short texts are `text` columns, not `string`: `storefront_settings` is already wide, and eight more utf8mb4
 * varchar columns pushed it over MySQL's 65535-byte row limit (SQLSTATE 1118), which blocked every later migration.
 * `text` is stored off-row, so it costs almost nothing against that limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->text('tagline')->nullable();
            $table->text('contact_address')->nullable();
            $table->json('contact_lines')->nullable();
            $table->text('hero_secondary_cta_label')->nullable();
            $table->text('process_headline')->nullable();
            $table->text('process_subheadline')->nullable();
            $table->json('process_steps')->nullable();
            $table->text('closing_cta_headline')->nullable();
            $table->text('closing_cta_subheadline')->nullable();
            $table->text('about_headline')->nullable();
            $table->text('about_body')->nullable();
            $table->json('business_photos')->nullable();
            $table->text('google_business_profile_url')->nullable();
            $table->text('google_review_url')->nullable();
            $table->text('google_maps_url')->nullable();
            $table->text('google_place_id')->nullable();
            $table->text('warranty_manufacturer_text')->nullable();
            $table->text('warranty_support_text')->nullable();
            $table->text('warranty_claim_text')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'tagline',
                'contact_address',
                'contact_lines',
                'hero_secondary_cta_label',
                'process_headline',
                'process_subheadline',
                'process_steps',
                'closing_cta_headline',
                'closing_cta_subheadline',
                'about_headline',
                'about_body',
                'business_photos',
                'google_business_profile_url',
                'google_review_url',
                'google_maps_url',
                'google_place_id',
                'warranty_manufacturer_text',
                'warranty_support_text',
                'warranty_claim_text',
            ]);
        });
    }
};
