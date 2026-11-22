<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The short lists of content a website shows on its pages, kept in the ERP instead of in the website's own database
 * (Noor Solar move, step 5a): customer testimonials, frequently asked questions, figures ("statistics"), certificates and
 * partner logos. Every row belongs to one company and has an "Active" switch and a sort order; the text of each also has a
 * Bangla version in `translations` (HasTranslations: the base column is English). A partner is a brand name and a logo, so
 * it has no Bangla version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_testimonials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->text('quote');
            $table->string('author_name', 191);
            $table->string('author_role', 191)->nullable();
            $table->string('author_company', 191)->nullable();
            // On the company's public disk, like a slide image.
            $table->string('photo', 500)->nullable();
            $table->json('translations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active', 'sort_order'], 'sf_testimonials_listing_idx');
        });

        Schema::create('storefront_faqs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('question', 500);
            $table->text('answer');
            $table->json('translations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active', 'sort_order'], 'sf_faqs_listing_idx');
        });

        Schema::create('storefront_stats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('label', 191);
            $table->decimal('value', 16, 2)->default(0);
            // Shown before and after the number, for example "৳" or "MW+"; they are symbols, so no Bangla version.
            $table->string('prefix', 20)->nullable();
            $table->string('suffix', 20)->nullable();
            $table->string('description', 500)->nullable();
            $table->json('translations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active', 'sort_order'], 'sf_stats_listing_idx');
        });

        Schema::create('storefront_certifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 191);
            $table->string('issuer', 191)->nullable();
            $table->text('description')->nullable();
            $table->string('image', 500)->nullable();
            $table->json('translations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active', 'sort_order'], 'sf_certifications_listing_idx');
        });

        Schema::create('storefront_partners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 191);
            $table->string('logo', 500)->nullable();
            $table->string('url', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active', 'sort_order'], 'sf_partners_listing_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_partners');
        Schema::dropIfExists('storefront_certifications');
        Schema::dropIfExists('storefront_stats');
        Schema::dropIfExists('storefront_faqs');
        Schema::dropIfExists('storefront_testimonials');
    }
};
