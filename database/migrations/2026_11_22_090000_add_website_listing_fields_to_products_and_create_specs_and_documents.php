<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a product page on the Next.js website needs beyond what the ERP already held (Noor Solar move, step 3).
 * Every column is nullable or has a default that keeps today's behaviour, so nothing changes for a product the
 * owner does not touch:
 *
 *  - `model_number`, `short_description`, `lead_time`, `meta_title`, `meta_description`: plain text; the last four
 *    also have a Bangla version in `translations` (HasTranslations);
 *  - `availability_mode`: `auto` (the default) keeps the stock-ledger rule; `in_stock` / `incoming` / `on_request`
 *    are the owner's own label and keep a product on the website with no stock (a quotation-only product);
 *  - `show_price`: on by default; off hides every price of the product from the website and makes it
 *    quotation-only;
 *  - `product_specs`: the specification table (label / value rows, each with a Bangla version);
 *  - `product_documents`: datasheet, manual, warranty and other files a visitor can download.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('model_number', 120)->nullable();
            $table->text('short_description')->nullable();
            $table->string('lead_time', 191)->nullable();
            $table->string('availability_mode', 20)->default('auto');
            $table->boolean('show_price')->default(true);
            $table->string('meta_title', 191)->nullable();
            $table->text('meta_description')->nullable();
        });

        Schema::create('product_specs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('label', 191);
            $table->text('value');
            $table->json('translations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('product_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // datasheet | manual | warranty | certificate | test_report | packing_sheet | other (ProductDocument::KINDS)
            $table->string('kind', 20)->default('datasheet');
            // What the visitor sees on the download link; empty = the kind's own name.
            $table->string('title', 191)->nullable();
            $table->json('translations')->nullable();
            // On the company's public disk, like a product image.
            $table->string('path', 500);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_documents');
        Schema::dropIfExists('product_specs');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn([
                'model_number',
                'short_description',
                'lead_time',
                'availability_mode',
                'show_price',
                'meta_title',
                'meta_description',
            ]);
        });
    }
};
