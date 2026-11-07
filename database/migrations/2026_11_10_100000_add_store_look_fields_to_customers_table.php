<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A reseller's own store look (owner request 2026-11-07): banner, welcome text, brand colour and the footer's contact
// details, all set by the reseller on the portal's My Store page. NULL = not set (the store shows a plain default).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('reseller_banner_image')->nullable();
            $table->string('reseller_welcome_text', 300)->nullable();
            $table->string('reseller_brand_color', 7)->nullable();
            $table->string('reseller_about', 500)->nullable();
            $table->string('reseller_whatsapp', 40)->nullable();
            $table->string('reseller_phone', 40)->nullable();
            $table->string('reseller_facebook')->nullable();
            // "Remind me later" on the store set-up reminder.
            $table->timestamp('reseller_setup_snoozed_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['reseller_banner_image', 'reseller_welcome_text', 'reseller_brand_color', 'reseller_about', 'reseller_whatsapp', 'reseller_phone', 'reseller_facebook', 'reseller_setup_snoozed_until']);
        });
    }
};
