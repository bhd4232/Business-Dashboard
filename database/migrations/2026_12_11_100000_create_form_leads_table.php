<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unfinished website forms ("form leads", Noor Solar move, step 1b): the phone or e-mail a visitor typed into a form of
 * the Next.js site before sending it. One row per browser tab (`capture_key`) and form (`form_id`). A row nobody sent
 * becomes "abandoned" after 15 minutes and the sales team is told; a row whose visitor did send the form (a quotation
 * request, a registration) is "converted". Rows that were never converted are removed after 90 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('capture_key', 64);
            $table->string('form_id', 40);
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('name', 120)->nullable();
            $table->string('location', 150)->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name', 150)->nullable();
            $table->string('page_path', 300)->nullable();
            $table->string('locale', 5)->nullable();
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 120)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 190)->nullable();
            $table->string('status', 20)->default('captured');
            $table->boolean('known_customer')->default(false);
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('contacted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('contacted_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // A row in Trash keeps its key, so a late beacon of the same tab does not bring it back as a new row.
            $table->unique(['company_id', 'capture_key', 'form_id'], 'form_leads_capture_unique');
            $table->index(['company_id', 'status', 'updated_at'], 'form_leads_status_idx');
            $table->index(['company_id', 'phone'], 'form_leads_phone_idx');
            $table->index(['company_id', 'email'], 'form_leads_email_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_leads');
    }
};
