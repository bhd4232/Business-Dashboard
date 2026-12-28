<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `storefront_settings` was close to MySQL's 65535-byte row limit again (see 2026_12_11_200350): about 9 KB were left
 * after the columns added since, so the "MySQL migrations" check could no longer take 200350 back and a few more
 * varchar columns would have stopped a deploy.
 *
 * This turns the table's nullable, unindexed picture paths into `text`, which is stored off-row. The values stay as
 * they are. A new text column on this table should be `text`, not `string`.
 *
 * Only MySQL / MariaDB have the limit, so other databases (sqlite in the tests) are left alone.
 */
return new class extends Migration
{
    /** @var list<string> each a varchar(255) without a default */
    private const COLUMNS = ['logo', 'logo_dark', 'favicon', 'og_image', 'banner_image_mobile', 'reseller_banner_image'];

    public function up(): void
    {
        $this->change(fn (Blueprint $table, string $column) => $table->text($column)->nullable()->change());
    }

    public function down(): void
    {
        $this->change(fn (Blueprint $table, string $column) => $table->string($column)->nullable()->change());
    }

    private function change(Closure $definition): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        // Only the columns that exist, so a database that never had one of them still finishes the deploy.
        $columns = array_filter(self::COLUMNS, fn (string $column): bool => Schema::hasColumn('storefront_settings', $column));

        if ($columns === []) {
            return;
        }

        Schema::table('storefront_settings', function (Blueprint $table) use ($columns, $definition): void {
            foreach ($columns as $column) {
                $definition($table, $column);
            }
        });
    }
};
