<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What the company adds to the reseller landing page to win trust: all off or empty until it does. `text`, not `string`: this table is near MySQL's row limit. */
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->text('reseller_guide_video_url')->nullable()->after('reseller_guide_show_figures');
            $table->text('reseller_guide_payout_time')->nullable()->after('reseller_guide_video_url');
            $table->boolean('reseller_guide_show_counts')->default(false)->after('reseller_guide_payout_time');
            $table->boolean('reseller_guide_show_levels')->default(false)->after('reseller_guide_show_counts');
            $table->json('reseller_guide_reviews')->nullable()->after('reseller_guide_show_levels');
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'reseller_guide_video_url',
                'reseller_guide_payout_time',
                'reseller_guide_show_counts',
                'reseller_guide_show_levels',
                'reseller_guide_reviews',
            ]);
        });
    }
};
