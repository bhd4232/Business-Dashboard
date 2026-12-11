<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company facts the Tasneem Knit website kept in its code (COMPANY_INFO, lib/management.ts), now kept on the Next.js
 * site row and in a content list (Tasneem move, step 2a):
 *
 *  - `legal_name`: the registered name ("TASNEEM KNITTING INDUSTRY");
 *  - `offices`: the offices the site lists (name, line under it, address, short address, map link), each text with
 *    its Bangla version inside the item;
 *  - `registration_details`: registration numbers and memberships (BIN, e-TIN, trade licence, IRC, chamber …): a key
 *    the website can look for, a label, the number, a validity note and a link to the certificate;
 *  - `contact_emails`: e-mail addresses beyond the main one, each with a label;
 *  - `google_maps_embed_url`, `geo_latitude`, `geo_longitude`: the map on the Contact page and the place in the
 *    search engines' structured data;
 *  - `storefront_team_members`: the management team (name, role, short bio, photo, link to a profile page).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->string('legal_name', 191)->nullable();
            $table->json('offices')->nullable();
            $table->json('registration_details')->nullable();
            $table->json('contact_emails')->nullable();
            $table->string('google_maps_embed_url', 1000)->nullable();
            $table->decimal('geo_latitude', 10, 7)->nullable();
            $table->decimal('geo_longitude', 10, 7)->nullable();
        });

        Schema::create('storefront_team_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 191)->nullable();
            $table->string('role', 191);
            $table->text('bio')->nullable();
            $table->string('photo', 500)->nullable();
            $table->string('profile_url', 500)->nullable();
            $table->json('translations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active', 'sort_order'], 'sf_team_members_listing_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_team_members');

        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'legal_name',
                'offices',
                'registration_details',
                'contact_emails',
                'google_maps_embed_url',
                'geo_latitude',
                'geo_longitude',
            ]);
        });
    }
};
