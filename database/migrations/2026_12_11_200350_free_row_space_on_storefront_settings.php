<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `storefront_settings` reached MySQL's 65535-byte row limit: its varchar columns alone took about 64,700 bytes, so the
 * portal and company-profile migrations after this one failed with SQLSTATE 1118 ("Row size too large"), even for
 * `text` columns, which still cost a few bytes in the row. That stopped every later migration on MySQL.
 *
 * This turns twelve nullable, unindexed varchar texts without a default into `text`. `text` is stored off-row, so this
 * frees about 12 KB of the row; the values are kept as they are (a varchar fits in a text). The forms keep their own
 * length limits.
 *
 * Only MySQL / MariaDB have the limit, so other databases (sqlite in the tests) are left alone.
 */
return new class extends Migration
{
    /** @var array<string, int> column => the varchar length it had */
    private const COLUMNS = [
        'meta_consent_message' => 500,
        'contact_hours' => 255,
        'trust_strip_payment' => 255,
        'trust_strip_return' => 255,
        'trust_strip_delivery' => 255,
        'offer_title' => 255,
        'hero_heading' => 255,
        'hero_cta_label' => 255,
        'meta_title' => 255,
        'whatsapp_group_url' => 255,
        'translation_base_url' => 255,
        'woocommerce_base_url' => 255,
    ];

    public function up(): void
    {
        if (! $this->hasRowLimit()) {
            return;
        }

        // Only the columns that exist, so a database that never had one of them still finishes the deploy.
        $columns = array_values(array_filter(
            array_keys(self::COLUMNS),
            fn (string $column): bool => Schema::hasColumn('storefront_settings', $column),
        ));

        if ($columns === []) {
            return;
        }

        Schema::table('storefront_settings', function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                $table->text($column)->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        if (! $this->hasRowLimit()) {
            return;
        }

        Schema::table('storefront_settings', function (Blueprint $table): void {
            foreach (self::COLUMNS as $column => $length) {
                $table->string($column, $length)->nullable()->change();
            }
        });
    }

    private function hasRowLimit(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
