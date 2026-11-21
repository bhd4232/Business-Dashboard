<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NOTES = [
        'Paid from the reseller\'s deposit.',
        'Paid from the reseller\'s earnings.',
    ];

    public function up(): void
    {
        // Owner request (2026-11-18): the Payments History showed "Other" for an order paid from a reseller's
        // balance. Payments recorded so far get the new method; only their label changes, never an amount or an account.
        if (! Schema::hasTable('order_payments')) {
            return;
        }

        DB::table('order_payments')
            ->where('method', 'other')
            ->whereIn('note', self::NOTES)
            ->update(['method' => 'reseller_balance']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('order_payments')) {
            return;
        }

        DB::table('order_payments')
            ->where('method', 'reseller_balance')
            ->whereIn('note', self::NOTES)
            ->update(['method' => 'other']);
    }
};
