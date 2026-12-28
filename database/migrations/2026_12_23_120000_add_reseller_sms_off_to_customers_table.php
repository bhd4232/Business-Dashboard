<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A reseller may switch off the SMS about their orders and money; the portal's bell is not affected. */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->boolean('reseller_sms_off')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('reseller_sms_off');
        });
    }
};
