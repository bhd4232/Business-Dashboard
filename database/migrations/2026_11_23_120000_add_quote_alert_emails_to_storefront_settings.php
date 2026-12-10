<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who gets an e-mail when a new quotation request arrives from the website (Noor Solar move, step 4d): up to five
 * addresses, written by the owner on the Next.js site row. Empty (the default) means no staff e-mail; the bell
 * notification for CRM staff is separate and always on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->text('quote_alert_emails')->nullable(); // text: keeps the wide storefront_settings row under MySQL's limit
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn('quote_alert_emails');
        });
    }
};
