<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The translation engine of the Bangla text (Google Cloud Translation, Microsoft Azure Translator, or an AI model),
 * the name of its AI model and the address of its API. The keys and the Azure region stay in the encrypted
 * translation_credentials column (2026_11_18_110000).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('storefront_settings', 'translation_engine')) {
            Schema::table('storefront_settings', function (Blueprint $blueprint): void {
                $blueprint->string('translation_engine', 20)->default('google');
            });
        }

        if (! Schema::hasColumn('storefront_settings', 'translation_model')) {
            Schema::table('storefront_settings', function (Blueprint $blueprint): void {
                $blueprint->string('translation_model', 120)->nullable();
            });
        }

        if (! Schema::hasColumn('storefront_settings', 'translation_base_url')) {
            Schema::table('storefront_settings', function (Blueprint $blueprint): void {
                $blueprint->string('translation_base_url', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['translation_base_url', 'translation_model', 'translation_engine'] as $column) {
            if (Schema::hasColumn('storefront_settings', $column)) {
                Schema::table('storefront_settings', function (Blueprint $blueprint) use ($column): void {
                    $blueprint->dropColumn($column);
                });
            }
        }
    }
};
