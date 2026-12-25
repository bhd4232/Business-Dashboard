<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A reseller's TikTok pixel and how their store link looks when shared. The Google Analytics and Meta Pixel
     * ids come from 2026_12_22_160000_add_reseller_tracking_ids_to_customers_table.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('reseller_tiktok_pixel_id', 40)->nullable();
            $table->string('reseller_share_text', 200)->nullable();
            $table->string('reseller_share_image', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['reseller_tiktok_pixel_id', 'reseller_share_text', 'reseller_share_image']);
        });
    }
};
