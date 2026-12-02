<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What visitors do with the website's blog (Noor Solar move: the website's blog engagement of 2026-12-01): likes and
 * views on a post, comments (with replies and likes), and newsletter subscribers. Nothing changes for a post nobody
 * has liked or opened: the counters start at 0.
 *
 * Index names are written out: MySQL allows 64 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_blog_posts', function (Blueprint $table): void {
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('views_count')->default(0);
        });

        Schema::create('storefront_blog_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('storefront_blog_post_id')->constrained('storefront_blog_posts', indexName: 'sbc_post_foreign')->cascadeOnDelete();
            // A reply points at the comment it answers (the comment is kept when the one it answered is hidden).
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('author_name', 80);
            // Kept for staff, never sent to the website.
            $table->string('author_email', 190)->nullable();
            $table->string('company_name', 100)->nullable();
            $table->text('content');
            $table->unsignedInteger('likes_count')->default(0);
            // approved | pending | hidden (StorefrontBlogComment::STATUSES)
            $table->string('status', 10)->default('approved');
            $table->timestamps();

            $table->index(['storefront_blog_post_id', 'status', 'created_at'], 'sbc_post_status_created_idx');
            $table->index(['company_id', 'status', 'created_at'], 'sbc_company_status_created_idx');
        });

        Schema::create('storefront_blog_subscribers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('locale', 2)->default('en');
            // Staff mark a person who asked to stop; subscribing again clears it. The row is kept (no Delete).
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'email'], 'sbs_company_email_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_blog_subscribers');
        Schema::dropIfExists('storefront_blog_comments');

        Schema::table('storefront_blog_posts', function (Blueprint $table): void {
            $table->dropColumn(['likes_count', 'views_count']);
        });
    }
};
