<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Address redirects of the company's Next.js website (Tasneem move, step 2a): an old address (`source`, a path such as
 * `/old-page`) sends the visitor on to `destination` (a path or a full link) with a permanent (301/308) or a temporary
 * (302/307) redirect. The website's middleware reads the active ones from `GET /api/v1/storefront/redirects`.
 * One source once per company; a redirect in Trash still holds its source.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_redirects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('source', 300);
            $table->string('destination', 500);
            $table->boolean('is_permanent')->default(true);
            $table->string('reason', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'source'], 'sf_redirects_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_redirects');
    }
};
