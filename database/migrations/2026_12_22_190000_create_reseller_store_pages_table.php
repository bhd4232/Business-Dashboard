<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 CMS: pages a reseller writes for their own store only
 * (delivery info, return policy, FAQ...). Separate from the company's
 * storefront_pages so a reseller's page can never appear on the main
 * store or another reseller's store, and the same slug may be used by
 * different resellers.
 */
return new class extends Migration
{
    /** Laravel's own name for this index is 71 characters; MySQL stops at 64. */
    private const LIST_INDEX = 'reseller_store_pages_owner_list_index';

    public function up(): void
    {
        if (Schema::hasTable('reseller_store_pages')) {
            // A MySQL deploy stopped half way (error 1059): the table and its
            // unique key were made, the long-named list index was not.
            if (! Schema::hasIndex('reseller_store_pages', ['reseller_customer_id', 'is_published', 'sort_order'])) {
                Schema::table('reseller_store_pages', function (Blueprint $table): void {
                    $table->index(['reseller_customer_id', 'is_published', 'sort_order'], self::LIST_INDEX);
                });
            }

            return;
        }

        Schema::create('reseller_store_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reseller_customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->longText('content');
            $table->boolean('is_published')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['reseller_customer_id', 'slug']);
            $table->index(['reseller_customer_id', 'is_published', 'sort_order'], self::LIST_INDEX);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_store_pages');
    }
};
