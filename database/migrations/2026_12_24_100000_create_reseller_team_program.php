<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reseller team program (21_RESELLER_TEAM_REFERRAL_PLAN.md): an approved leader brings resellers in by referral;
 * a member buys at the company's wholesale price plus the leader's share, which the leader earns on delivered orders.
 * Everything is off (reseller_team_enabled) until the company turns it on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            // The leader side.
            $table->string('referral_code', 60)->nullable();
            $table->string('team_leader_status', 20)->default('none');
            $table->timestamp('team_leader_approved_at')->nullable();
            $table->timestamp('team_leader_blocked_at')->nullable();
            $table->text('team_leader_block_reason')->nullable();
            // The member side: who brought them in. Written once, when they apply (Customer model).
            $table->foreignId('referred_by_customer_id')->nullable()->constrained('customers', indexName: 'customers_referred_by_fk')->nullOnDelete();
            $table->timestamp('referred_at')->nullable();
            $table->string('referral_source', 10)->nullable();

            $table->unique(['company_id', 'referral_code'], 'customers_company_referral_code_unique');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            // Of what one unit costs the reseller, the part that is their team leader's. NULL: no leader.
            $table->decimal('reseller_team_share', 12, 2)->nullable();
        });

        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->boolean('reseller_team_enabled')->default(false);
            $table->decimal('reseller_team_rate', 5, 2)->default(10);
            $table->unsignedInteger('reseller_team_min_delivered_orders')->default(50);
            $table->unsignedSmallInteger('reseller_team_reapply_days')->default(30);
            $table->unsignedSmallInteger('reseller_team_cookie_days')->default(30);
            // What a member who becomes a leader adds on their own purchases (for the leader who brought them in).
            // NULL: the company has not decided, so such an application cannot be approved.
            $table->decimal('reseller_team_leader_own_premium', 5, 2)->nullable();
            $table->longText('reseller_team_rules')->nullable();
            $table->unsignedInteger('reseller_team_rules_version')->default(1);
        });

        Schema::create('reseller_team_commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('leader_id')->constrained('customers', indexName: 'reseller_team_comm_leader_fk')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('customers', indexName: 'reseller_team_comm_member_fk')->nullOnDelete();
            // What the member pays for the products = company_amount + amount, to the paisa.
            $table->decimal('company_amount', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            // Of the amount: on hold while the leader is blocked / given up by a staff decision.
            $table->decimal('held_amount', 12, 2)->default(0);
            $table->decimal('forfeited_amount', 12, 2)->default(0);
            // What staff decided about a held row: released or forfeited. NULL: nothing decided.
            $table->string('hold_decision', 20)->nullable();
            // Follows the order like reseller_commissions.status: pending, payable, cancelled.
            $table->string('status', 20)->default('pending');
            $table->timestamp('payable_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'leader_id', 'status'], 'reseller_team_comm_leader_index');
            $table->index(['company_id', 'member_id'], 'reseller_team_comm_member_index');
        });

        Schema::create('reseller_team_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained(indexName: 'reseller_team_app_customer_fk')->cascadeOnDelete();
            $table->unsignedInteger('delivered_orders');
            $table->unsignedInteger('rules_version');
            $table->longText('rules_text')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users', indexName: 'reseller_team_app_user_fk')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status'], 'reseller_team_app_status_index');
        });

        Schema::create('reseller_referral_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leader_id')->constrained('customers', indexName: 'reseller_ref_visit_leader_fk')->cascadeOnDelete();
            $table->string('ip_hash', 64);
            $table->string('browser', 120)->nullable();
            $table->date('visited_on');
            $table->timestamps();

            // One click a day per visitor and leader.
            $table->unique(['leader_id', 'ip_hash', 'visited_on'], 'reseller_ref_visit_once_unique');
            $table->index(['company_id', 'leader_id'], 'reseller_ref_visit_leader_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_referral_visits');
        Schema::dropIfExists('reseller_team_applications');
        Schema::dropIfExists('reseller_team_commissions');

        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'reseller_team_enabled', 'reseller_team_rate', 'reseller_team_min_delivered_orders', 'reseller_team_reapply_days',
                'reseller_team_cookie_days', 'reseller_team_leader_own_premium', 'reseller_team_rules', 'reseller_team_rules_version',
            ]);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('reseller_team_share');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique('customers_company_referral_code_unique');
            $table->dropForeign('customers_referred_by_fk');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn([
                'referral_code', 'team_leader_status', 'team_leader_approved_at', 'team_leader_blocked_at', 'team_leader_block_reason',
                'referred_by_customer_id', 'referred_at', 'referral_source',
            ]);
        });
    }
};
