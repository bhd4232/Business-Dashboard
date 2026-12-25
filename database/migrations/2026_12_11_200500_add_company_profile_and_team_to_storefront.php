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
        // Each column is added on its own and only when missing, and the table only when missing: on MySQL each
        // added column is its own ALTER, so a run that stopped half-way (row-size limit, memory, a killed process)
        // left some of them behind, and adding them again failed with "Duplicate column" and blocked the deploy.
        $columns = [
            'legal_name' => fn (Blueprint $table) => $table->text('legal_name')->nullable(),
            'offices' => fn (Blueprint $table) => $table->json('offices')->nullable(),
            'registration_details' => fn (Blueprint $table) => $table->json('registration_details')->nullable(),
            'contact_emails' => fn (Blueprint $table) => $table->json('contact_emails')->nullable(),
            'google_maps_embed_url' => fn (Blueprint $table) => $table->text('google_maps_embed_url')->nullable(),
            'geo_latitude' => fn (Blueprint $table) => $table->decimal('geo_latitude', 10, 7)->nullable(),
            'geo_longitude' => fn (Blueprint $table) => $table->decimal('geo_longitude', 10, 7)->nullable(),
        ];

        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn('storefront_settings', $column)) {
                Schema::table('storefront_settings', fn (Blueprint $table) => $add($table));
            }
        }

        if (! Schema::hasTable('storefront_team_members')) {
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

            return;
        }

        // On MySQL the foreign key and the index are separate statements after CREATE TABLE, so a stopped run can
        // leave the table without them.
        if (! collect(Schema::getForeignKeys('storefront_team_members'))->contains(fn (array $key): bool => $key['columns'] === ['company_id'])) {
            Schema::table('storefront_team_members', fn (Blueprint $table) => $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete());
        }

        if (! Schema::hasIndex('storefront_team_members', 'sf_team_members_listing_idx')) {
            Schema::table('storefront_team_members', function (Blueprint $table): void {
                $table->index(['company_id', 'is_active', 'sort_order'], 'sf_team_members_listing_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_team_members');

        $columns = array_values(array_filter(
            ['legal_name', 'offices', 'registration_details', 'contact_emails', 'google_maps_embed_url', 'geo_latitude', 'geo_longitude'],
            fn (string $column): bool => Schema::hasColumn('storefront_settings', $column),
        ));

        if ($columns !== []) {
            Schema::table('storefront_settings', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
