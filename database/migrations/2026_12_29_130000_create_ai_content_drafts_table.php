<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_content_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->string('language', 10);
            $table->text('brief')->nullable();
            $table->string('headline')->nullable();
            $table->text('content');
            $table->string('status', 20)->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('generated_image_id')->nullable()->constrained('generated_images')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'created_at'], 'ai_content_company_created_index');
        });

        // The product a picture was made for, before anyone attaches it (nightly drafts and Content Creation).
        Schema::table('generated_images', function (Blueprint $table) {
            $table->foreignId('for_product_id')->nullable()->constrained('products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('generated_images', function (Blueprint $table) {
            $table->dropConstrainedForeignId('for_product_id');
        });

        Schema::dropIfExists('ai_content_drafts');
    }
};
