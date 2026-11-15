<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'reseller_message_balance_taken',
        'reseller_message_balance_returned',
    ];

    public function up(): void
    {
        // Owner request (2026-11-15): SMS to a reseller when staff take the cost of an
        // order from their balance, and when that cost is given back. The wording is the
        // owner's; left empty the built-in text is sent.
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $after = 'reseller_message_payout_paid';

            foreach (self::COLUMNS as $column) {
                if (! Schema::hasColumn('storefront_settings', $column)) {
                    $table->text($column)->nullable()->after($after);
                }

                $after = $column;
            }
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            foreach (self::COLUMNS as $column) {
                if (Schema::hasColumn('storefront_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
