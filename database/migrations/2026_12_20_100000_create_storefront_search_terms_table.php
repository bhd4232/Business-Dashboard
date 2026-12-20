<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trending searches on the Market Hub home (owner decision 2026-12-20, design item 6; docs/storefront-redesign
 * DESIGN.md §0): every catalog search of the Blade storefront and the reseller stores is counted per company, one row
 * per word. Staff can hide a word; nothing is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_search_terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('term', 80);
            $table->unsignedInteger('searches')->default(0);
            $table->timestamp('last_searched_at')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'term'], 'storefront_search_terms_company_term_unique');
            $table->index(['company_id', 'is_hidden', 'searches'], 'storefront_search_terms_trending_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_search_terms');
    }
};
