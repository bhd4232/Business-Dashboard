<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Blog engagement (Noor Solar move, step 1b), the same as the Noor Solar website's own blog: like and view counters on
 * a post, visitors' comments (with replies and a like counter, shown at once unless staff hide them) and the
 * newsletter subscribers. Comments and subscribers are company-owned and go to Trash when staff delete them.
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
            $table->foreignId('storefront_blog_post_id')->constrained()->cascadeOnDelete();
            // A reply names the comment it answers; removing that comment for good removes its replies too.
            $table->foreignId('parent_id')->nullable()->constrained('storefront_blog_comments')->cascadeOnDelete();
            $table->string('author_name', 80);
            $table->string('author_email', 190)->nullable();
            $table->string('company_name', 100)->nullable();
            $table->text('content');
            $table->unsignedInteger('likes_count')->default(0);
            $table->string('status', 20)->default('approved');
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'storefront_blog_post_id', 'status'], 'sf_blog_comments_post_status_idx');
            $table->index(['company_id', 'status', 'created_at'], 'sf_blog_comments_status_idx');
        });

        Schema::create('storefront_blog_subscribers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('locale', 5)->default('en');
            $table->timestamps();
            $table->softDeletes();

            // A subscriber in Trash keeps the address: subscribing again brings the same row back.
            $table->unique(['company_id', 'email'], 'sf_blog_subscribers_email_unique');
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
