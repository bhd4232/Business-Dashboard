<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request (2026-11-24): some investors may ask for an emergency withdrawal (full capital, no 60-day notice).
        Schema::table('investors', function (Blueprint $table): void {
            if (! Schema::hasColumn('investors', 'emergency_withdrawal_allowed')) {
                $table->boolean('emergency_withdrawal_allowed')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('investors', function (Blueprint $table): void {
            if (Schema::hasColumn('investors', 'emergency_withdrawal_allowed')) {
                $table->dropColumn('emergency_withdrawal_allowed');
            }
        });
    }
};
