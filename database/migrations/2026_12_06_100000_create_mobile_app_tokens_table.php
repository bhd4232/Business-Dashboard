<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-ins of the IMS Android app (docs/mobile-app/TRD.md §2). One row per
 * phone that is signed in; only the SHA-256 hash of the token is kept. A row
 * belongs to a staff user (office side) or to an investor portal account
 * (investor side), never both. Not company-owned: a staff member may open
 * several companies and an investor may invest in several.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_app_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('side', 16); // office | investor
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('investor_portal_account_id')->nullable()->constrained('investor_portal_accounts')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique('mobile_app_tokens_token_hash_unique');
            $table->string('device_name', 120)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['side', 'user_id'], 'mobile_app_tokens_side_user_index');
            $table->index(['side', 'investor_portal_account_id'], 'mobile_app_tokens_side_account_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_app_tokens');
    }
};
