<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Android app (APK) builds the ERP keeps for the in-app update (owner request 2026-11-16). One row per build:
 * CI uploads each one as a draft, a super admin publishes it, and the app downloads the latest published one.
 * Global on purpose (one app for every company), like push_devices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('android_releases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('version_code')->unique('android_releases_version_code_unique');
            $table->string('version_name', 32);
            $table->string('apk_path');
            $table->unsignedBigInteger('apk_size');
            $table->char('apk_sha256', 64);
            $table->text('release_notes')->nullable();
            $table->string('status', 16)->default('draft')->index('android_releases_status_index');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 16)->default('ci');
            $table->string('git_commit', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('android_releases');
    }
};
