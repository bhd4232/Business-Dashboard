<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The builds of the IMS app's web version (ZamZam One for iPhone, "Add to Home Screen") that the ERP serves at
 * /zamzam-one/ (owner decisions 2026-12-15 and 2026-12-16, docs/mobile-app/WEB-IPHONE-PLAN.md Phase 4). One row per
 * build: CI uploads each one and it goes live at once; a super admin can switch back to an earlier kept build.
 * Global on purpose (one app for every company), like android_releases.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ims_web_releases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('build_number')->unique('ims_web_releases_build_number_unique');
            $table->string('version', 64);
            $table->string('path');
            $table->unsignedInteger('file_count');
            $table->unsignedBigInteger('total_size');
            $table->char('bundle_sha256', 64);
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('kept')->index('ims_web_releases_status_index');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 16)->default('ci');
            $table->string('git_commit', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ims_web_releases');
    }
};
