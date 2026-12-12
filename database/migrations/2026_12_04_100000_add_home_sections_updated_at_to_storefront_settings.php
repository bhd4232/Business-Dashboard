<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request (2026-12-04): "code provides the default, ERP overrides". The website shows the design
        // pictures it ships with until the Home Page Builder is saved after that design's release; this is the
        // time the builder's sections were last changed (not any other save of the row).
        if (! Schema::hasColumn('storefront_settings', 'home_sections_updated_at')) {
            Schema::table('storefront_settings', function (Blueprint $table): void {
                $table->timestamp('home_sections_updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('storefront_settings', 'home_sections_updated_at')) {
            Schema::table('storefront_settings', function (Blueprint $table): void {
                $table->dropColumn('home_sections_updated_at');
            });
        }
    }
};
