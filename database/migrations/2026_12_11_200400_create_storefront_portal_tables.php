<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The website's guest-post / backlink portal (Tasneem move, step 2a):
 *
 *  - on the Next.js site row of Storefront Settings: whether the portal takes requests, the site's own domain rating
 *    (0–100, the least a backlink-exchange partner must have) and when it was checked, the contacts the portal page
 *    shows and the niches it accepts. Closed by default, so nothing changes for a site that never uses it;
 *  - `storefront_portal_requests`: what a visitor sent (backlink exchange, guest post, page or ad), its status and the
 *    staff's own notes.
 *
 * The settings' texts are `text` columns, not `string`: `storefront_settings` is at MySQL's 65535-byte row limit
 * (SQLSTATE 1118, see 2026_11_22_100000); `text` is stored off-row. The lengths are checked by the forms and the API.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Each column is added on its own and only when missing: on MySQL a run that stopped half-way (the row-size
        // failure fixed by 2026_12_11_200350) left the first columns behind, and adding them again would fail.
        $columns = [
            'portal_is_open' => fn (Blueprint $table) => $table->boolean('portal_is_open')->default(false),
            'portal_domain_rating' => fn (Blueprint $table) => $table->unsignedTinyInteger('portal_domain_rating')->nullable(),
            'portal_dr_checked_at' => fn (Blueprint $table) => $table->date('portal_dr_checked_at')->nullable(),
            'portal_contact_phone' => fn (Blueprint $table) => $table->text('portal_contact_phone')->nullable(),
            'portal_contact_whatsapp' => fn (Blueprint $table) => $table->text('portal_contact_whatsapp')->nullable(),
            'portal_contact_email' => fn (Blueprint $table) => $table->text('portal_contact_email')->nullable(),
            'portal_niches' => fn (Blueprint $table) => $table->text('portal_niches')->nullable(),
        ];

        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn('storefront_settings', $column)) {
                Schema::table('storefront_settings', fn (Blueprint $table) => $add($table));
            }
        }

        // The table, its foreign key and its index are separate statements on MySQL; each is added only when missing,
        // so a run stopped between them is completed rather than failing on what is already there.
        if (! Schema::hasTable('storefront_portal_requests')) {
            Schema::create('storefront_portal_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                // backlink_exchange | guest_post | page | ad
                $table->string('service', 30);
                $table->string('name', 100);
                $table->string('email', 190);
                $table->string('phone', 40);
                $table->string('site_url', 500);
                $table->unsignedTinyInteger('site_dr')->nullable();
                $table->string('niche', 120)->nullable();
                $table->string('target_url', 500)->nullable();
                $table->string('anchor_text', 150)->nullable();
                $table->text('message');
                // new | reviewing | accepted | rejected
                $table->string('status', 20)->default('new');
                $table->text('admin_notes')->nullable();
                $table->string('ip_hash', 64)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'status', 'created_at'], 'sf_portal_requests_status_idx');
            });

            return;
        }

        if (! collect(Schema::getForeignKeys('storefront_portal_requests'))->contains(fn (array $key): bool => $key['columns'] === ['company_id'])) {
            Schema::table('storefront_portal_requests', fn (Blueprint $table) => $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete());
        }

        if (! Schema::hasIndex('storefront_portal_requests', 'sf_portal_requests_status_idx')) {
            Schema::table('storefront_portal_requests', function (Blueprint $table): void {
                $table->index(['company_id', 'status', 'created_at'], 'sf_portal_requests_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_portal_requests');

        $columns = array_values(array_filter(
            ['portal_is_open', 'portal_domain_rating', 'portal_dr_checked_at', 'portal_contact_phone', 'portal_contact_whatsapp', 'portal_contact_email', 'portal_niches'],
            fn (string $column): bool => Schema::hasColumn('storefront_settings', $column),
        ));

        if ($columns !== []) {
            Schema::table('storefront_settings', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
