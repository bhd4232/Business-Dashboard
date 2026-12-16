<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the Tasneem Knit website's machine categories need beyond what the ERP held (Tasneem move, step 2a,
 * docs/website-admin-move/tasneem-mapping.md):
 *
 *  - `parent_id`: a category may sit under another one (the website's "Circular knitting" holds single jersey, double
 *    jersey, rib …). Empty = a top-level category, which is every category that existed before;
 *  - `key_fact`: one short fact the website prints on the category card (the old "typical gauge", for example
 *    "18G – 32G"), with a Bangla version in `translations`;
 *  - `tags`: short labels, comma separated (the old "common applications"), with a Bangla version in `translations`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->after('company_id')
                ->constrained('categories', indexName: 'categories_parent_id_foreign')->nullOnDelete();
            $table->string('key_fact', 120)->nullable();
            $table->text('tags')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropForeign('categories_parent_id_foreign');
            $table->dropColumn(['parent_id', 'key_fact', 'tags']);
        });
    }
};
