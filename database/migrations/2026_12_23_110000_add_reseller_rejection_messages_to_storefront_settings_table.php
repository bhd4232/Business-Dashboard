<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The company's own wording for a turned-down application and a turned-down withdrawal (empty = built-in text). */
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->text('reseller_message_application_rejected')->nullable()->after('reseller_message_approved');
            $table->text('reseller_message_payout_rejected')->nullable()->after('reseller_message_payout_paid');
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn(['reseller_message_application_rejected', 'reseller_message_payout_rejected']);
        });
    }
};
