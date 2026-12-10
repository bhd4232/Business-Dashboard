<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request (2026-11-28): an investor is a person or a company. A company is identified by its trade
        // licence and TIN (both required) and acts through an authorised representative.
        Schema::table('investors', function (Blueprint $table): void {
            if (! Schema::hasColumn('investors', 'investor_type')) {
                $table->string('investor_type', 20)->default('individual');
            }

            foreach ([
                'trade_licence_number' => fn () => $table->string('trade_licence_number', 80)->nullable(),
                'tin_number' => fn () => $table->string('tin_number', 40)->nullable(),
                'representative_name' => fn () => $table->string('representative_name')->nullable(),
                'representative_designation' => fn () => $table->string('representative_designation', 120)->nullable(),
                'representative_nid' => fn () => $table->text('representative_nid')->nullable(),
                'representative_phone' => fn () => $table->string('representative_phone', 40)->nullable(),
            ] as $column => $add) {
                if (! Schema::hasColumn('investors', $column)) {
                    $add();
                }
            }
        });

        // Owner request (2026-11-28): one investment can be held by two investors. One amount, one payout to the
        // main investor; the second (joint) investor is named beside them.
        foreach (['investments', 'investor_group_members'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                if (! Schema::hasColumn($name, 'co_investor_id')) {
                    $table->foreignId('co_investor_id')->nullable()->constrained('investors')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['investments', 'investor_group_members'] as $name) {
            if (Schema::hasColumn($name, 'co_investor_id')) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('co_investor_id');
                });
            }
        }

        Schema::table('investors', function (Blueprint $table): void {
            foreach (['investor_type', 'trade_licence_number', 'tin_number', 'representative_name', 'representative_designation', 'representative_nid', 'representative_phone'] as $column) {
                if (Schema::hasColumn('investors', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
