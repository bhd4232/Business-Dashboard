<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The articles of the Next.js website's blog (Noor Solar move, step 5c). The text columns hold the English text and
 * `translations` holds the Bangla version of each (HasTranslations). `content` is Markdown, the form the website's
 * own renderer and the daily article files already use. A post is on the website while `is_published` is on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_blog_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('slug', 200);
            $table->text('excerpt')->nullable();
            $table->longText('content');
            $table->string('cover_image', 500)->nullable();
            $table->string('cover_alt', 255)->nullable();
            $table->string('tags', 255)->nullable();
            $table->string('author_name', 100)->nullable();
            $table->string('meta_title', 255)->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->json('translations')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // A post in Trash keeps its address, so it cannot be given to another post by accident.
            $table->unique(['company_id', 'slug'], 'sf_blog_posts_slug_unique');
            $table->index(['company_id', 'is_published', 'published_at'], 'sf_blog_posts_listing_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_blog_posts');
    }
};
