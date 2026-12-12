<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-mail inbox mapping (Noor Solar move, step 1b part 2): the website's EmailThread could belong to a quotation request
 * (in the ERP: `lead_id`, already there) or to an unfinished form (`formLeadId`). This adds the second link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_threads', function (Blueprint $table): void {
            $table->foreignId('form_lead_id')->nullable()->constrained('form_leads')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('email_threads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('form_lead_id');
        });
    }
};
