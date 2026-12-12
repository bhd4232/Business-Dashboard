<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two small additions for the Tasneem Knit website (Tasneem move, step 2a):
 *
 *  - `leads.request_details`: the extra answers of a website quote form that have no column of their own (machine
 *    type, gauge, cylinder diameter, feeders, production target, preferred brand, delivery …), as a list of
 *    `{ label, value }` in the order the form sent them;
 *  - `storefront_testimonials.rating` (1–5, empty for the owner's own quotes) and `source` (`staff`, or `visitor` for
 *    one sent through the website's review form, which starts switched off until staff approve it).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Each column only when missing, so a run that stopped half-way finishes instead of failing with
        // "Duplicate column" and blocking every later migration.
        if (! Schema::hasColumn('leads', 'request_details')) {
            Schema::table('leads', fn (Blueprint $table) => $table->json('request_details')->nullable());
        }

        if (! Schema::hasColumn('storefront_testimonials', 'rating')) {
            Schema::table('storefront_testimonials', fn (Blueprint $table) => $table->unsignedTinyInteger('rating')->nullable());
        }

        if (! Schema::hasColumn('storefront_testimonials', 'source')) {
            Schema::table('storefront_testimonials', fn (Blueprint $table) => $table->string('source', 10)->default('staff'));
        }
    }

    public function down(): void
    {
        $testimonialColumns = array_values(array_filter(
            ['rating', 'source'],
            fn (string $column): bool => Schema::hasColumn('storefront_testimonials', $column),
        ));

        if ($testimonialColumns !== []) {
            Schema::table('storefront_testimonials', fn (Blueprint $table) => $table->dropColumn($testimonialColumns));
        }

        if (Schema::hasColumn('leads', 'request_details')) {
            Schema::table('leads', fn (Blueprint $table) => $table->dropColumn('request_details'));
        }
    }
};
