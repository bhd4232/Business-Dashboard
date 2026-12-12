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
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->boolean('portal_is_open')->default(false);
            $table->unsignedTinyInteger('portal_domain_rating')->nullable();
            $table->date('portal_dr_checked_at')->nullable();
            $table->string('portal_contact_phone', 40)->nullable();
            $table->string('portal_contact_whatsapp', 40)->nullable();
            $table->string('portal_contact_email', 191)->nullable();
            $table->string('portal_niches', 500)->nullable();
        });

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
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_portal_requests');

        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'portal_is_open',
                'portal_domain_rating',
                'portal_dr_checked_at',
                'portal_contact_phone',
                'portal_contact_whatsapp',
                'portal_contact_email',
                'portal_niches',
            ]);
        });
    }
};
