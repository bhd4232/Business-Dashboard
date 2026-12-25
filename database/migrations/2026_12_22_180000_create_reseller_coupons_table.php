<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reseller_coupons')) {
            Schema::create('reseller_coupons', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                // The reseller (a customers row) who owns this coupon. It only
                // ever works in that reseller's own store.
                $table->foreignId('reseller_customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('code', 40);
                // percent: value is a percentage of the reseller-priced lines.
                // fixed: value is a flat amount.
                $table->string('type', 20)->default('percent');
                $table->decimal('value', 14, 2);
                $table->boolean('is_active')->default(true);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                // Null = no limit. Counted from redemptions, never a cached
                // counter, so a cancelled order gives its use back.
                $table->unsignedInteger('usage_limit')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'reseller_customer_id', 'code'], 'reseller_coupons_owner_code_unique');
                $table->index(['reseller_customer_id', 'is_active'], 'reseller_coupons_owner_active_index');
            });
        }

        if (! Schema::hasTable('reseller_coupon_redemptions')) {
            Schema::create('reseller_coupon_redemptions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('reseller_coupon_id')->constrained()->cascadeOnDelete();
                $table->foreignId('reseller_customer_id')->constrained('customers')->cascadeOnDelete();
                // Set once the order exists; a reserved row (online payment
                // started, order not placed yet) carries the payment instead.
                $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('storefront_payment_id')->nullable()->constrained()->nullOnDelete();
                $table->decimal('amount', 14, 2);
                // reserved | applied | released
                $table->string('status', 20)->default('applied');
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->unique('order_id', 'reseller_coupon_redemptions_order_unique');
                $table->index(['reseller_coupon_id', 'status'], 'reseller_coupon_redemptions_coupon_status_index');
            });
        }

        if (! Schema::hasColumn('orders', 'reseller_coupon_id')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->foreignId('reseller_coupon_id')->nullable()->constrained()->nullOnDelete();
                // Snapshot of the code the customer used, so the order still
                // shows it if the reseller later deletes the coupon.
                $table->string('coupon_code', 40)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'reseller_coupon_id')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('reseller_coupon_id');
                $table->dropColumn('coupon_code');
            });
        }

        Schema::dropIfExists('reseller_coupon_redemptions');
        Schema::dropIfExists('reseller_coupons');
    }
};
