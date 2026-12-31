<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * customers.reseller_hero_slides: the pictures a reseller puts at the top of their StorX store (owner 2026-12-31),
 * in order, each with where a tap goes. See App\Support\ResellerHeroSlides.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'reseller_hero_slides')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->json('reseller_hero_slides')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'reseller_hero_slides')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->dropColumn('reseller_hero_slides');
            });
        }
    }
};
