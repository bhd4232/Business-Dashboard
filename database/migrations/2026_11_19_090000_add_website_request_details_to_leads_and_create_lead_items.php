<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A quotation request sent from a connected website (the Next.js site's quote form) is a Lead
 * with what the buyer asked for: the company and place, the quantity in their own words, where
 * on the site they sent it from, the campaign that brought them, and the products they listed.
 *
 * `reference` is the human-readable number the buyer sees ("Q-2026-000123"); it is unique per
 * company. Every column is nullable: leads that came from chat, the phone or the older website
 * API carry none of this.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->string('reference', 40)->nullable()->after('external_reference');
            $table->string('company_name')->nullable()->after('email');
            $table->string('location')->nullable()->after('company_name');
            $table->string('quantity_note')->nullable()->after('location');
            $table->string('source_page', 300)->nullable();
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 120)->nullable();

            $table->unique(['company_id', 'reference'], 'leads_company_reference_unique');
        });

        Schema::create('lead_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            // The product the buyer picked, when it is one of ours. The name is copied so the
            // request still reads the same if the product is renamed or removed later.
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('model')->nullable();
            $table->string('quantity', 60)->nullable();
            $table->string('unit_note', 60)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['lead_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_items');

        Schema::table('leads', function (Blueprint $table): void {
            $table->dropUnique('leads_company_reference_unique');
            $table->dropColumn([
                'reference', 'company_name', 'location', 'quantity_note',
                'source_page', 'utm_source', 'utm_medium', 'utm_campaign',
            ]);
        });
    }
};
