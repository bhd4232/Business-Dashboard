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
        Schema::table('leads', function (Blueprint $table): void {
            $table->json('request_details')->nullable();
        });

        Schema::table('storefront_testimonials', function (Blueprint $table): void {
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('source', 10)->default('staff');
        });
    }

    public function down(): void
    {
        Schema::table('storefront_testimonials', function (Blueprint $table): void {
            $table->dropColumn(['rating', 'source']);
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->dropColumn('request_details');
        });
    }
};
