<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A reseller's own tracking pixel ids and how their store link looks when shared. */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('reseller_meta_pixel_id', 30)->nullable();
            $table->string('reseller_ga4_id', 30)->nullable();
            $table->string('reseller_tiktok_pixel_id', 40)->nullable();
            $table->string('reseller_share_text', 200)->nullable();
            $table->string('reseller_share_image', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['reseller_meta_pixel_id', 'reseller_ga4_id', 'reseller_tiktok_pixel_id', 'reseller_share_text', 'reseller_share_image']);
        });
    }
};
