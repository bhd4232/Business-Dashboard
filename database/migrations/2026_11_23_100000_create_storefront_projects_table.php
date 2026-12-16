<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The finished jobs the Next.js website shows as references (Noor Solar move, step 5b). One row per project; the text
 * columns hold the English text and `translations` holds the Bangla version of each (HasTranslations). `capacity` and
 * `completion_date` are free text on purpose ("350 kWp + 600 kWh", "Q3 2024").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 191);
            $table->string('slug', 120);
            $table->string('client_name', 191)->nullable();
            $table->string('location', 191)->nullable();
            $table->string('project_type', 120)->nullable();
            $table->text('products_supplied')->nullable();
            $table->string('capacity', 120)->nullable();
            $table->string('completion_date', 60)->nullable();
            $table->text('summary')->nullable();
            $table->string('image', 500)->nullable();
            $table->json('translations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // A project in Trash keeps its address, so it cannot be given to another project by accident.
            $table->unique(['company_id', 'slug'], 'sf_projects_slug_unique');
            $table->index(['company_id', 'is_active', 'sort_order'], 'sf_projects_listing_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_projects');
    }
};
