<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The minimum order as the owner words it on the website ("31 pcs (1 Pallet)", "1 unit (Ready Stock)"), Noor Solar
 * move, step 8. `moq` stays the one whole number the cart enforces; this is only the text the website prints, with its
 * Bangla version in `translations` (HasTranslations). Nullable: a product without text looks as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('moq_text', 191)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('moq_text');
        });
    }
};
