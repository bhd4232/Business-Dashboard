<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Storefront redesign (docs/storefront-redesign/DESIGN.md §5.3): how a reseller picks the store colour
        // (theme / preset / custom / logo) and the colours found in their logo. The colour the store finally uses
        // stays in reseller_brand_color, so existing stores keep their look.
        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'reseller_color_mode')) {
                $table->string('reseller_color_mode', 16)->nullable();
            }

            if (! Schema::hasColumn('customers', 'reseller_logo_palette')) {
                $table->json('reseller_logo_palette')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            foreach (['reseller_color_mode', 'reseller_logo_palette'] as $column) {
                if (Schema::hasColumn('customers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
