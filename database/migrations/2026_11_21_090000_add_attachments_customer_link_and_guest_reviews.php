<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Three things the Next.js website's visitors need after the quotation request itself:
 *
 *  - a file sent with a quotation request (a BOQ or datasheet): `lead_attachments`, on the company's
 *    private storage, never a public URL;
 *  - the signed-in customer behind a request, so "my quotation requests" can be listed:
 *    `leads.submitted_by_customer_id`;
 *  - a product review from a visitor who is not a customer (no order, no account), moderated like every
 *    other review: three optional text columns on `product_reviews` and the site's on/off switch
 *    `storefront_settings.guest_reviews_enabled` (off by default: nothing changes until the owner turns it on).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            // The name the buyer's file had, cleaned. The stored file itself has a random name.
            $table->string('filename');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->string('path', 500);
            $table->timestamps();

            $table->index('lead_id');
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->foreignId('submitted_by_customer_id')->nullable()->after('converted_customer_id')
                ->constrained('customers')->nullOnDelete();
        });

        Schema::table('product_reviews', function (Blueprint $table): void {
            $table->string('title', 150)->nullable()->after('customer_name');
            $table->string('author_role', 100)->nullable()->after('title');
            $table->string('company_name', 100)->nullable()->after('author_role');
        });

        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->boolean('guest_reviews_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn('guest_reviews_enabled');
        });

        Schema::table('product_reviews', function (Blueprint $table): void {
            $table->dropColumn(['title', 'author_role', 'company_name']);
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('submitted_by_customer_id');
        });

        Schema::dropIfExists('lead_attachments');
    }
};
