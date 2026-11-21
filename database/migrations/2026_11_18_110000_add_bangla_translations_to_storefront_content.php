<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bangla versions of the storefront text the Next.js site shows (docs/i18n-bangla-english-plan.md, Phase 4).
 * `translations` holds {field: {bn: "..."}} next to the base column, which keeps the text as the admin typed it.
 * `translation_credentials` (storefront settings, encrypted) keeps the Translation API key that fills the Bangla
 * version automatically; it is never an environment variable.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TRANSLATED_TABLES = [
        'products',
        'categories',
        'offers',
        'storefront_pages',
        'storefront_slides',
        'storefront_settings',
    ];

    public function up(): void
    {
        foreach (self::TRANSLATED_TABLES as $tableName) {
            if (! Schema::hasColumn($tableName, 'translations')) {
                Schema::table($tableName, function (Blueprint $blueprint): void {
                    $blueprint->json('translations')->nullable();
                });
            }
        }

        if (! Schema::hasColumn('storefront_settings', 'translation_credentials')) {
            Schema::table('storefront_settings', function (Blueprint $blueprint): void {
                $blueprint->text('translation_credentials')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('storefront_settings', 'translation_credentials')) {
            Schema::table('storefront_settings', function (Blueprint $blueprint): void {
                $blueprint->dropColumn('translation_credentials');
            });
        }

        foreach (self::TRANSLATED_TABLES as $tableName) {
            if (Schema::hasColumn($tableName, 'translations')) {
                Schema::table($tableName, function (Blueprint $blueprint): void {
                    $blueprint->dropColumn('translations');
                });
            }
        }
    }
};
