<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Bangla name of a variation ("সাইজ: M / রং: লাল"), shown by the website when the visitor reads Bangla
 * (`translations.label.bn`). The English name is still built from the options.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->json('translations')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn('translations');
        });
    }
};
