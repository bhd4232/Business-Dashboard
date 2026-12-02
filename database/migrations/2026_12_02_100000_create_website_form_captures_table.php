<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unfinished website forms (Noor Solar move: the website staff app's "unsubmitted form capture"). A visitor who types a
 * phone number or an e-mail address into a website form and leaves without sending it is kept here, so staff can ring
 * them. Only contact fields and page context are stored, never a password or a message.
 *
 * One row per browser tab and form (`capture_key` + `form_id`). Index names are written out: MySQL allows 64 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_form_captures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('capture_key', 64);
            // quote | contact | closing-cta | advisor | affiliate | register | footer (WebsiteFormCapture::FORMS)
            $table->string('form_id', 40);
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('name', 120)->nullable();
            $table->string('location', 150)->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name', 150)->nullable();
            $table->string('page_path', 190)->nullable();
            $table->string('locale', 5)->nullable();
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 120)->nullable();
            $table->string('ip_hash', 32)->nullable();
            $table->string('user_agent', 190)->nullable();
            // captured | abandoned | contacted | converted | dismissed | spam (WebsiteFormCapture::STATUSES)
            $table->string('status', 20)->default('captured');
            // The same phone or e-mail already belongs to a lead or a customer: staff are not alerted for it.
            $table->boolean('known_customer')->default(false);
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->string('contacted_by', 191)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'capture_key', 'form_id'], 'wfc_company_key_form_unique');
            $table->index(['company_id', 'status', 'created_at'], 'wfc_company_status_created_idx');
            $table->index(['company_id', 'phone'], 'wfc_company_phone_idx');
            $table->index(['company_id', 'email'], 'wfc_company_email_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_form_captures');
    }
};
