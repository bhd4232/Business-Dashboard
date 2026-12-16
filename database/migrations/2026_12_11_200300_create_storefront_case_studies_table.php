<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verified customer reviews with a story of their own (case studies) for the Next.js website (Tasneem move, step 2a):
 * who the customer is, the machine they bought, a rating, a headline, a summary and the story, a portrait, up to
 * twelve photos with a caption and a tag, and one video. The text columns hold the English text; `translations` holds
 * the Bangla version of each (HasTranslations). Only `approved` ones reach the website.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_case_studies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 120);
            $table->string('name', 191);
            $table->string('role', 191)->nullable();
            $table->string('customer_company', 191)->nullable();
            $table->string('location', 191)->nullable();
            $table->string('district', 120)->nullable();
            $table->string('machine_model', 191)->nullable();
            $table->unsignedTinyInteger('rating')->default(5);
            $table->string('headline', 255)->nullable();
            $table->text('summary')->nullable();
            $table->longText('story')->nullable();
            $table->text('excerpt')->nullable();
            $table->string('person_image', 500)->nullable();
            // [{ path, caption, tag }] — at most twelve (StorefrontCaseStudy::MAX_GALLERY).
            $table->json('gallery')->nullable();
            // youtube | drive | direct
            $table->string('video_type', 10)->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('video_path', 500)->nullable();
            $table->string('video_title', 191)->nullable();
            $table->string('video_thumbnail', 500)->nullable();
            // pending | approved | rejected
            $table->string('status', 10)->default('pending');
            $table->json('translations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'slug'], 'sf_case_studies_slug_unique');
            $table->index(['company_id', 'status', 'sort_order'], 'sf_case_studies_listing_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_case_studies');
    }
};
