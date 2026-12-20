<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Market Hub announcement bar (owner decisions 2026-12-20, docs/storefront-redesign/DESIGN.md §0): besides its
 * message (marketplace_utility_bar_text) the bar shows a small white label pill before the message and an underlined
 * link after it. Both are optional and admin-managed (Storefront Settings); their Bangla versions live in the row's
 * translations column like the message's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->string('marketplace_utility_bar_label', 30)->nullable()->after('marketplace_utility_bar_text');
            $table->string('marketplace_utility_bar_link_label', 40)->nullable()->after('marketplace_utility_bar_label');
            $table->string('marketplace_utility_bar_link_url', 255)->nullable()->after('marketplace_utility_bar_link_label');
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn(['marketplace_utility_bar_label', 'marketplace_utility_bar_link_label', 'marketplace_utility_bar_link_url']);
        });
    }
};
