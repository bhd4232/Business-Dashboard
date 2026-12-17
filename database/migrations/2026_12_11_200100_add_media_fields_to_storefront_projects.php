<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Tasneem Knit website's gallery of installations becomes the ERP's website projects (Tasneem move, step 2a,
 * docs/website-admin-move/tasneem-mapping.md): a gallery item is a project whose main medium is a picture or a video.
 *
 *  - `media_type`: `image` (every project that existed before) or `video`;
 *  - `video_path`: a video file on the company's public disk, or `video_url`: a link (YouTube, Google Drive, a file
 *    elsewhere). A file wins when both are filled;
 *  - `thumbnail`: the still picture shown before a video plays (a picture project uses `image`);
 *  - `category_id`: the machine category the installation belongs to ("Related category"); a deleted category leaves
 *    the project without one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_projects', function (Blueprint $table): void {
            $table->string('media_type', 10)->default('image');
            $table->string('video_path', 500)->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('thumbnail', 500)->nullable();
            $table->foreignId('category_id')->nullable()
                ->constrained('categories', indexName: 'sf_projects_category_fk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('storefront_projects', function (Blueprint $table): void {
            $table->dropForeign('sf_projects_category_fk');
            $table->dropColumn(['media_type', 'video_path', 'video_url', 'thumbnail', 'category_id']);
        });
    }
};
